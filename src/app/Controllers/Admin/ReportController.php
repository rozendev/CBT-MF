<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\GroupModel;
use App\Models\UserModel;
use App\Models\TestAttemptModel;
use App\Models\SettingModel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReportController extends BaseController
{
    protected $testModel;
    protected $groupModel;
    protected $userModel;
    protected $attemptModel;
    protected ?array $schoolIdentityCache = null;

    public function __construct()
    {
        $this->testModel    = new TestModel();
        $this->groupModel   = new GroupModel();
        $this->userModel    = new UserModel();
        $this->attemptModel = new TestAttemptModel();
    }

    public function index()
    {
        $db = \Config\Database::connect();

        if ($this->isGuruRole()) {
            $actorId = $this->actorUserId();

            $tests = $db->query("
                SELECT t.id, t.name, COUNT(ta.id) as attempt_count
                FROM tests t
                LEFT JOIN test_attempts ta ON ta.test_id = t.id AND ta.status = 3
                WHERE t.deleted_at IS NULL AND t.user_id = ?
                GROUP BY t.id
                ORDER BY t.created_at DESC
            ", [$actorId])->getResult();

            $groups = $db->query("
                SELECT g.*
                FROM groups g
                WHERE EXISTS (
                    SELECT 1 FROM test_groups tg
                    JOIN tests t ON t.id = tg.test_id
                    WHERE tg.group_id = g.id AND t.user_id = ? AND t.deleted_at IS NULL
                ) OR EXISTS (
                    SELECT 1 FROM user_groups gu
                    JOIN test_attempts ta ON ta.user_id = gu.user_id AND ta.status = 3
                    JOIN tests t ON t.id = ta.test_id
                    WHERE gu.group_id = g.id AND t.user_id = ? AND t.deleted_at IS NULL
                )
                ORDER BY g.name ASC
            ", [$actorId, $actorId])->getResult();

            $students = $db->query("
                SELECT u.*
                FROM users u
                WHERE u.role = 'siswa' AND u.deleted_at IS NULL
                  AND (
                      EXISTS (
                          SELECT 1 FROM user_groups gu
                          JOIN test_groups tg ON tg.group_id = gu.group_id
                          JOIN tests t ON t.id = tg.test_id
                          WHERE gu.user_id = u.id AND t.user_id = ? AND t.deleted_at IS NULL
                      )
                      OR EXISTS (
                          SELECT 1 FROM test_attempts ta
                          JOIN tests t ON t.id = ta.test_id
                          WHERE ta.user_id = u.id AND ta.status = 3 AND t.user_id = ? AND t.deleted_at IS NULL
                      )
                  )
                ORDER BY u.firstname ASC
            ", [$actorId, $actorId])->getResult();
        } else {
            $students = $this->userModel->where('role', 'siswa')->orderBy('firstname', 'ASC')->findAll();
            $groups   = $this->groupModel->getAllCached();

            $tests = $db->query("
                SELECT t.id, t.name, COUNT(ta.id) as attempt_count
                FROM tests t
                LEFT JOIN test_attempts ta ON ta.test_id = t.id AND ta.status = 3
                WHERE t.deleted_at IS NULL
                GROUP BY t.id
                ORDER BY t.created_at DESC
            ")->getResult();
        }

        return view('admin/reports/index', [
            'students' => $students,
            'groups'   => $groups,
            'tests'    => $tests,
        ]);
    }

    /**
     * Unified export router
     */
    public function export()
    {
        $reportType = $this->request->getPost('report_type');

        switch ($reportType) {
            case 'student':
                return $this->exportStudentReport();
            case 'group':
                return $this->exportGroupReport();
            case 'test':
                return $this->exportTestReport();
            case 'test_detail':
                return $this->exportTestDetailReport();
            default:
                return redirect()->back()->with('error', 'Tipe laporan tidak valid.');
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // Standar Kop Instansi Sekolah / Madrasah & Helpers
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Ambil identitas instansi pendidikan (Sekolah Umum SD/SMP/SMA/SMK, Madrasah,
     * Perguruan Tinggi, maupun Lembaga Pendidikan umum) secara adaptif dari settings.
     */
    private function getSchoolIdentity(): array
    {
        if ($this->schoolIdentityCache !== null) {
            return $this->schoolIdentityCache;
        }

        $settingModel = new SettingModel();
        $schoolName   = trim((string) ($settingModel->getValue('site_author', '') ?: $settingModel->getValue('school_name', '')));
        if ($schoolName === '' || strcasecmp($schoolName, 'Sekolah/Lembaga') === 0 || strcasecmp($schoolName, 'Sistem Ujian Online') === 0) {
            $schoolName = 'SATUAN PENDIDIKAN';
        }

        $appName        = trim((string) $settingModel->getValue('app_name', 'CBT-MF'));
        $appDescription = trim((string) $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)'));
        $logoRel        = trim((string) ($settingModel->getValue('app_logo', '') ?: $settingModel->getValue('kiosk_logo', '')));
        $customHeader   = trim((string) $settingModel->getValue('report_institution_header', ''));

        $logoPath = null;
        if ($logoRel !== '') {
            $candidate = rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . ltrim($logoRel, '/\\');
            if (is_file($candidate) && is_readable($candidate)) {
                $ext = strtolower((string) pathinfo($candidate, PATHINFO_EXTENSION));
                // PhpSpreadsheet Drawing mendukung format raster standar (png, jpg, jpeg, gif, bmp)
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'bmp'], true)) {
                    $logoPath = $candidate;
                }
            }
        }

        // Deteksi jenis satuan pendidikan secara fleksibel (Madrasah, Sekolah Umum, Kampus, atau Lembaga Umum)
        $isMadrasah  = (bool) preg_match('/\b(MIN|MTsN?|MAN?|MIS|MTsS|MAS|MI|MTs|MA|MADRASAH|RA|RAUDHATUL)\b/i', $schoolName);
        $isHigherEd  = !$isMadrasah && (bool) preg_match('/\b(UNIVERSITAS|INSTITUT|POLITEKNIK|SEKOLAH\s+TINGGI|AKADEMI|STMIK|STIKES|STAI|UIN|IAIN)\b/i', $schoolName);
        $isSchool    = !$isMadrasah && !$isHigherEd && (bool) preg_match('/\b(SDN?|SMPN?|SMAN?|SMKN?|SLBN?|SDS|SMPS|SMAS|SMKS|TK|PAUD|SEKOLAH|SMA|SMP|SMK|SD)\b/i', $schoolName);
        $isPublicGov = (bool) preg_match('/\b(MIN|MTsN|MAN|SDN|SMPN|SMAN|SMKN|SLBN|UIN|IAIN|NEGERI)\b/i', $schoolName);

        if ($customHeader !== '') {
            $ministryHeader = $customHeader;
        } elseif ($isMadrasah) {
            $ministryHeader = 'KEMENTERIAN AGAMA REPUBLIK INDONESIA';
        } elseif ($isHigherEd) {
            $ministryHeader = 'KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI';
        } elseif ($isSchool) {
            $ministryHeader = 'PEMERINTAH DAERAH / DINAS PENDIDIKAN DAN KEBUDAYAAN';
        } else {
            $ministryHeader = 'LAPORAN EVALUASI AKADEMIK SATUAN PENDIDIKAN';
        }

        if ($isMadrasah) {
            $headTitle = 'Kepala Madrasah';
        } elseif ($isHigherEd) {
            $headTitle = 'Pimpinan Akademik';
        } elseif ($isSchool) {
            $headTitle = 'Kepala Sekolah';
        } else {
            $headTitle = 'Kepala / Pimpinan Instansi';
        }

        // Ekstrak nama kota/kabupaten dari nama satuan pendidikan secara generik
        // Contoh: "SMA Negeri 1 Bandung" -> "Bandung", "MIN 1 Pringsewu" -> "Pringsewu", "SMKN 2 Kota Metro" -> "Kota Metro"
        $cityName = '';
        $cleanedForCity = preg_replace(
            '/^(?:UPT\s+|YAYASAN\s+)?(?:SDN|SMPN|SMAN|SMKN|SLBN|SDS|SMPS|SMAS|SMKS|SD|SMP|SMA|SMK|SLB|MIN|MTsN|MAN|MIS|MTsS|MAS|MI|MTs|MA|MADRASAH\s+(?:IBTIDAIYAH|TSANAWIYAH|ALIYAH)|SEKOLAH\s+MENENGAH\s+(?:PERTAMA|ATAS|KEJURUAN)|SEKOLAH\s+DASAR)\s*(?:NEGERI|SWASTA|ISLAM|TERPADU|MUHAMMADIYAH|MA\'?ARIF|NU|KATOLIK|KRISTEN)?\s*\d*\s*/iu',
            '',
            $schoolName
        );
        $cleanedForCity = trim((string) $cleanedForCity, " \t\n\r\0\x0B-—,.()");
        if ($cleanedForCity !== '' && strcasecmp($cleanedForCity, $schoolName) !== 0 && mb_strlen($cleanedForCity) >= 3 && mb_strlen($cleanedForCity) <= 35) {
            $cityName = ucwords(mb_strtolower($cleanedForCity));
        } elseif (preg_match('/\b((?:Kota|Kab\.?|Kabupaten)\s+[A-Za-z]+|[A-Za-z]{4,})$/u', $schoolName, $m)) {
            $candidateCity = trim($m[1]);
            if (!preg_match('/^(Pendidikan|Sekolah|Madrasah|Lembaga|Online|Terpadu|Negeri|Swasta)$/i', $candidateCity)) {
                $cityName = ucwords(mb_strtolower($candidateCity));
            }
        }

        // Palet warna formal adaptif: Hijau Tua untuk Madrasah, Biru Navy Akademik untuk Sekolah Umum / Instansi Lainnya
        $themeHeaderBg  = $isMadrasah ? 'FF1B4332' : 'FF1E3A5F';
        $themeBorderCol = $isMadrasah ? 'FF0F291E' : 'FF0F172A';
        $themeSubBg     = $isMadrasah ? 'FFD8F3DC' : 'FFDBEAFE';
        $themeSubBorder = $isMadrasah ? 'FF95D5B2' : 'FF93C5FD';

        $this->schoolIdentityCache = [
            'ministry_header'  => $ministryHeader,
            'school_name'      => $schoolName,
            'app_name'         => $appName,
            'app_description'  => $appDescription,
            'logo_path'        => $logoPath,
            'city_name'        => $cityName,
            'head_title'       => $headTitle,
            'id_number_prefix' => $isPublicGov ? 'NIP.' : 'NIP / NIY.',
            'theme_header_bg'  => $themeHeaderBg,
            'theme_border_col' => $themeBorderCol,
            'theme_sub_bg'     => $themeSubBg,
            'theme_sub_border' => $themeSubBorder,
        ];

        return $this->schoolIdentityCache;
    }

    /**
     * Format tanggal ke bahasa Indonesia resmi (mis. "09 November 2026" atau "09 November 2026, 14:30").
     */
    private function formatIndonesianDate(?string $dateStr = null, bool $withTime = false): string
    {
        if ($dateStr !== null && trim($dateStr) === '') {
            return '-';
        }
        $ts = $dateStr !== null ? strtotime($dateStr) : time();
        if ($ts === false || $ts <= 0) {
            return $dateStr ?? '-';
        }

        $bulan = [
            1  => 'Januari',
            2  => 'Februari',
            3  => 'Maret',
            4  => 'April',
            5  => 'Mei',
            6  => 'Juni',
            7  => 'Juli',
            8  => 'Agustus',
            9  => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $d = date('d', $ts);
        $m = $bulan[(int) date('n', $ts)] ?? date('F', $ts);
        $y = date('Y', $ts);

        if ($withTime) {
            return "{$d} {$m} {$y}, " . date('H:i', $ts);
        }

        return "{$d} {$m} {$y}";
    }

    /**
     * Konversi nilai ke Predikat Akademik standar sekolah/madrasah (A/B/C/D).
     */
    private function resolveGradePredicate(float $normalizedScore, float $normalizedKkm = 70.0): string
    {
        if ($normalizedScore >= 90) {
            return 'A (Sangat Baik)';
        }
        if ($normalizedScore >= 80) {
            return 'B (Baik)';
        }
        if ($normalizedScore >= $normalizedKkm) {
            return 'C (Cukup)';
        }
        return 'D (Perlu Bimbingan)';
    }

    /**
     * Terapkan Kop Surat Resmi Sekolah/Madrasah + Blok Identitas Dokumen pada Worksheet.
     * Mengembalikan nomor baris tempat Header Tabel dimulai.
     *
     * @param array<int, array{0: string, 1: string}> $metaLeft  Pasangan [Label, Nilai] sisi kiri
     * @param array<int, array{0: string, 1: string}> $metaRight Pasangan [Label, Nilai] sisi kanan
     */
    private function applyOfficialKopHeader(
        Worksheet $sheet,
        string $docTitle,
        string $lastCol,
        array $metaLeft = [],
        array $metaRight = [],
        string $orientation = PageSetup::ORIENTATION_LANDSCAPE
    ): int {
        $identity  = $this->getSchoolIdentity();
        $totalCols = Coordinate::columnIndexFromString($lastCol);

        // Pengaturan halaman cetak standar A4
        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setOrientation($orientation)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setHorizontalCentered(true);

        $sheet->getPageMargins()
            ->setTop(0.5)
            ->setRight(0.4)
            ->setLeft(0.4)
            ->setBottom(0.5);

        $sheet->setShowGridlines(true);

        // Baris 1: Kementerian / Instansi Induk
        $sheet->setCellValue('A1', mb_strtoupper($identity['ministry_header']));
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 10, 'color' => ['argb' => 'FF1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(16);

        // Baris 2: Nama Satuan Pendidikan (Sekolah / Madrasah / Instansi)
        $sheet->setCellValue('A2', mb_strtoupper($identity['school_name']));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 15, 'color' => ['argb' => $identity['theme_border_col']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(22);

        // Baris 3: Unit CBT / Subjudul Sistem
        $unitLine = trim($identity['app_description'] . ' — ' . $identity['app_name'], ' —');
        $sheet->setCellValue('A3', $unitLine);
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle("A3:{$lastCol}3")->applyFromArray([
            'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9, 'color' => ['argb' => 'FF475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(15);

        // Baris 4: Judul Dokumen Resmi + Garis Kop Surat Ganda (Double Border)
        $sheet->setCellValue('A4', mb_strtoupper($docTitle));
        $sheet->mergeCells("A4:{$lastCol}4");
        $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 11, 'color' => ['argb' => 'FF0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_DOUBLE,
                    'color'       => ['argb' => $identity['theme_border_col']],
                ],
            ],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(22);

        // Baris 5: Spasi pemisah setelah garis kop
        $sheet->getRowDimension(5)->setRowHeight(8);

        $currentRow = 6;
        $metaRows   = max(count($metaLeft), count($metaRight));

        if ($metaRows > 0) {
            // Tentukan pembagian kolom untuk blok metadata kiri & kanan
            $rightStartIdx = $totalCols >= 8 ? max(5, (int) floor($totalCols / 2) + 1) : ($totalCols >= 5 ? 4 : 3);
            $leftEndIdx    = max(2, $rightStartIdx - 1);

            $leftEndCol    = Coordinate::stringFromColumnIndex($leftEndIdx);
            $rightStartCol = Coordinate::stringFromColumnIndex($rightStartIdx);

            for ($i = 0; $i < $metaRows; $i++) {
                $r = $currentRow + $i;
                $sheet->getRowDimension($r)->setRowHeight(17);

                if (isset($metaLeft[$i])) {
                    [$lKey, $lVal] = $metaLeft[$i];
                    $sheet->setCellValue("A{$r}", $lKey . ' : ' . $lVal);
                    if ($leftEndIdx >= 2) {
                        $sheet->mergeCells("A{$r}:{$leftEndCol}{$r}");
                    }
                    $sheet->getStyle("A{$r}")->applyFromArray([
                        'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF1E293B']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                }

                if (isset($metaRight[$i]) && $totalCols >= 3) {
                    [$rKey, $rVal] = $metaRight[$i];
                    $sheet->setCellValue("{$rightStartCol}{$r}", $rKey . ' : ' . $rVal);
                    if ($rightStartIdx < $totalCols) {
                        $sheet->mergeCells("{$rightStartCol}{$r}:{$lastCol}{$r}");
                    }
                    $sheet->getStyle("{$rightStartCol}{$r}")->applyFromArray([
                        'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF1E293B']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                }
            }

            $metaEndRow = $currentRow + $metaRows - 1;
            $sheet->getStyle("A{$currentRow}:{$lastCol}{$metaEndRow}")->applyFromArray([
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF8FAFC'],
                ],
                'borders' => [
                    'outline' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['argb' => 'FFCBD5E1'],
                    ],
                ],
            ]);

            $currentRow = $metaEndRow + 1;
            $sheet->getRowDimension($currentRow)->setRowHeight(8);
            $currentRow++;
        }

        return $currentRow;
    }

    /**
     * Sematkan logo sekolah/madrasah di sudut kiri atas Kop Surat.
     * Dipanggil setelah lebar kolom dihitung agar rasio gambar tidak terdistorsi.
     */
    private function attachLogoDrawing(Worksheet $sheet): void
    {
        $identity = $this->getSchoolIdentity();
        if (empty($identity['logo_path'])) {
            return;
        }

        // Pastikan kolom A cukup proporsional untuk menampung titik jangkar logo
        $colADim = $sheet->getColumnDimension('A');
        if ($colADim->getWidth() > 0 && $colADim->getWidth() < 6) {
            $colADim->setWidth(6.5);
        }

        try {
            $drawing = new Drawing();
            $drawing->setName('Logo ' . $identity['school_name']);
            $drawing->setDescription('Logo Instansi ' . $identity['school_name']);
            $drawing->setPath($identity['logo_path']);
            $drawing->setCoordinates('A1');
            $drawing->setResizeProportional(true);
            $drawing->setHeight(62);
            $drawing->setOffsetX(8);
            $drawing->setOffsetY(4);
            $drawing->setWorksheet($sheet);
        } catch (\Throwable $e) {
            log_message('warning', '[ReportController] Gagal menyematkan logo pada laporan: ' . $e->getMessage());
        }
    }

    /**
     * Tambahkan Blok Pengesahan / Tanda Tangan Resmi di bagian bawah lembar laporan.
     */
    private function appendOfficialSignatureBlock(
        Worksheet $sheet,
        int $afterRow,
        int $totalCols,
        string $rightRoleTitle = 'Guru Mata Pelajaran / Panitia Ujian'
    ): void {
        $identity = $this->getSchoolIdentity();
        $startRow = $afterRow + 2;

        $leftStartIdx  = $totalCols >= 6 ? 2 : 1;
        $leftEndIdx    = min($totalCols, $leftStartIdx + 2);
        $rightStartIdx = max($leftEndIdx + 1, $totalCols - ($totalCols >= 8 ? 3 : 2));
        $rightEndIdx   = $totalCols;

        $leftStartCol  = Coordinate::stringFromColumnIndex($leftStartIdx);
        $leftEndCol    = Coordinate::stringFromColumnIndex($leftEndIdx);
        $rightStartCol = Coordinate::stringFromColumnIndex($rightStartIdx);
        $rightEndCol   = Coordinate::stringFromColumnIndex($rightEndIdx);

        $cityPrefix = $identity['city_name'] !== '' ? ($identity['city_name'] . ', ') : '........................, ';
        $dateLine   = $cityPrefix . $this->formatIndonesianDate(null, false);
        $idPrefix   = $identity['id_number_prefix'] ?? 'NIP.';

        // Baris 1 Tanda Tangan: Mengetahui & Tempat, Tanggal
        $sheet->setCellValue("{$leftStartCol}{$startRow}", 'Mengetahui,');
        $sheet->setCellValue("{$rightStartCol}{$startRow}", $dateLine);

        // Baris 2 Tanda Tangan: Jabatan
        $roleRow = $startRow + 1;
        $sheet->setCellValue("{$leftStartCol}{$roleRow}", $identity['head_title'] . ' ' . $identity['school_name']);
        $sheet->setCellValue("{$rightStartCol}{$roleRow}", $rightRoleTitle);

        // Ruang tanda tangan basah & stempel (3 baris)
        for ($r = $startRow + 2; $r <= $startRow + 4; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(18);
        }

        // Baris Nama Terang & Garis Bawah
        $nameRow = $startRow + 5;
        $sheet->setCellValue("{$leftStartCol}{$nameRow}", '( ............................................................ )');
        $sheet->setCellValue("{$rightStartCol}{$nameRow}", '( ............................................................ )');

        // Baris NIP / NIY
        $nipRow = $startRow + 6;
        $sheet->setCellValue("{$leftStartCol}{$nipRow}", $idPrefix . ' ....................................................');
        $sheet->setCellValue("{$rightStartCol}{$nipRow}", $idPrefix . ' ....................................................');

        for ($r = $startRow; $r <= $nipRow; $r++) {
            if ($leftEndIdx > $leftStartIdx) {
                $sheet->mergeCells("{$leftStartCol}{$r}:{$leftEndCol}{$r}");
            }
            if ($rightEndIdx > $rightStartIdx && $rightStartIdx > $leftEndIdx) {
                $sheet->mergeCells("{$rightStartCol}{$r}:{$rightEndCol}{$r}");
            }
        }

        $sheet->getStyle("{$leftStartCol}{$startRow}:{$rightEndCol}{$nipRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("{$leftStartCol}{$roleRow}:{$rightEndCol}{$roleRow}")->getFont()->setBold(true);
        $sheet->getStyle("{$leftStartCol}{$nameRow}:{$rightEndCol}{$nameRow}")->getFont()->setBold(true);
    }

    private function headerStyle(): array
    {
        $identity = $this->getSchoolIdentity();
        return [
            'font' => [
                'name'  => 'Arial',
                'bold'  => true,
                'color' => ['argb' => 'FFFFFFFF'],
                'size'  => 10,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => $identity['theme_header_bg']],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['argb' => $identity['theme_border_col']],
                ],
            ],
        ];
    }

    private function subHeaderStyle(): array
    {
        $identity = $this->getSchoolIdentity();
        return [
            'font' => [
                'name'  => 'Arial',
                'bold'  => true,
                'color' => ['argb' => $identity['theme_border_col']],
                'size'  => 10,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => $identity['theme_sub_bg']],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['argb' => $identity['theme_sub_border']],
                ],
            ],
        ];
    }

    private function summaryFooterStyle(): array
    {
        return [
            'font' => [
                'name'  => 'Arial',
                'bold'  => true,
                'color' => ['argb' => 'FF0F172A'],
                'size'  => 9.5,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFE2E8F0'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['argb' => 'FF94A3B8'],
                ],
            ],
        ];
    }

    private function applyBorders(Worksheet $sheet, string $range, int $rowIndex = 0): void
    {
        $style = [
            'font' => [
                'name' => 'Arial',
                'size' => 9.5,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['argb' => 'FFCBD5E1'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];

        // Zebra striping halus untuk baris genap
        if ($rowIndex > 0 && $rowIndex % 2 === 0) {
            $style['fill'] = [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFF8FAFC'],
            ];
        }

        $sheet->getStyle($range)->applyFromArray($style);
    }

    private function applyStatusBadgeStyle(Worksheet $sheet, string $cellCoordinate, bool $passed): void
    {
        if ($passed) {
            $sheet->getStyle($cellCoordinate)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF065F46']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFD1FAE5']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        } else {
            $sheet->getStyle($cellCoordinate)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF991B1B']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEE2E2']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        }
    }

    private function applyPassFailConditional(Worksheet $sheet, string $range, float $passingScore): void
    {
        $passCondition = new Conditional();
        $passCondition->setConditionType(Conditional::CONDITION_CELLIS);
        $passCondition->setOperatorType(Conditional::OPERATOR_GREATERTHANOREQUAL);
        $passCondition->addCondition($passingScore);
        $passCondition->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD1FAE5');
        $passCondition->getStyle()->getFont()->getColor()->setARGB('FF065F46');
        $passCondition->getStyle()->getFont()->setBold(true);

        $failCondition = new Conditional();
        $failCondition->setConditionType(Conditional::CONDITION_CELLIS);
        $failCondition->setOperatorType(Conditional::OPERATOR_LESSTHAN);
        $failCondition->addCondition($passingScore);
        $failCondition->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEE2E2');
        $failCondition->getStyle()->getFont()->getColor()->setARGB('FF991B1B');
        $failCondition->getStyle()->getFont()->setBold(true);

        $sheet->getStyle($range)->setConditionalStyles([$passCondition, $failCondition]);
    }

    private function autoSizeColumns(Worksheet $sheet, int $startCol, int $endCol, int $headerRow = 10, int $lastRow = 10): void
    {
        // Hitung lebar kolom optimal berdasarkan isi tabel saja (mengabaikan baris Kop yang di-merge)
        for ($i = $startCol; $i <= $endCol; $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $maxLen    = 6;

            for ($r = $headerRow; $r <= $lastRow; $r++) {
                $val = (string) $sheet->getCell($colLetter . $r)->getValue();
                if (str_starts_with($val, '=')) {
                    continue;
                }
                $len = mb_strlen($val);
                if ($len > $maxLen) {
                    $maxLen = $len;
                }
            }

            $width = min(42, max(7, $maxLen + 4));
            if ($i === 1 && $maxLen <= 5) {
                $width = 6.5; // Kolom No.
            }
            $sheet->getColumnDimension($colLetter)->setWidth($width);
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 1. LAPORAN PER SISWA
    // ═══════════════════════════════════════════════════════════════════════

    private function guruCanAccessStudent(int $studentId): bool
    {
        if (!$this->isGuruRole()) {
            return true;
        }
        $actorId = $this->actorUserId();
        $db      = \Config\Database::connect();
        $row     = $db->query("
            SELECT 1 AS allowed
            FROM users u
            WHERE u.id = ? AND u.deleted_at IS NULL
              AND (
                  EXISTS (
                      SELECT 1 FROM user_groups gu
                      JOIN test_groups tg ON tg.group_id = gu.group_id
                      JOIN tests t ON t.id = tg.test_id
                      WHERE gu.user_id = u.id AND t.user_id = ? AND t.deleted_at IS NULL
                  )
                  OR EXISTS (
                      SELECT 1 FROM test_attempts ta
                      JOIN tests t ON t.id = ta.test_id
                      WHERE ta.user_id = u.id AND ta.status = 3 AND t.user_id = ? AND t.deleted_at IS NULL
                  )
              )
            LIMIT 1
        ", [$studentId, $actorId, $actorId])->getRow();

        return $row !== null;
    }

    private function guruCanAccessGroup(int $groupId): bool
    {
        if (!$this->isGuruRole()) {
            return true;
        }
        $actorId = $this->actorUserId();
        $db      = \Config\Database::connect();
        $row     = $db->query("
            SELECT 1 AS allowed
            FROM groups g
            WHERE g.id = ?
              AND (
                  EXISTS (
                      SELECT 1 FROM test_groups tg
                      JOIN tests t ON t.id = tg.test_id
                      WHERE tg.group_id = g.id AND t.user_id = ? AND t.deleted_at IS NULL
                  )
                  OR EXISTS (
                      SELECT 1 FROM user_groups gu
                      JOIN test_attempts ta ON ta.user_id = gu.user_id AND ta.status = 3
                      JOIN tests t ON t.id = ta.test_id
                      WHERE gu.group_id = g.id AND t.user_id = ? AND t.deleted_at IS NULL
                  )
              )
            LIMIT 1
        ", [$groupId, $actorId, $actorId])->getRow();

        return $row !== null;
    }

    private function exportStudentReport()
    {
        $userId  = $this->request->getPost('user_id');
        $student = $this->userModel->find($userId);

        if (!$student) {
            return redirect()->back()->with('error', 'Siswa tidak ditemukan.');
        }
        if (!$this->guruCanAccessStudent((int) $userId)) {
            return $this->denyOwnershipRedirect('/admin/reports', 'Anda tidak memiliki akses ke laporan peserta didik ini.');
        }

        $db = \Config\Database::connect();

        $groupRow = $db->table('user_groups gu')
            ->select('g.name')
            ->join('groups g', 'g.id = gu.group_id')
            ->where('gu.user_id', $userId)
            ->get()->getRow();
        $groupName = $groupRow ? $groupRow->name : '-';

        $ownerWhere = '';
        $params     = [$userId];
        if ($this->isGuruRole()) {
            $ownerWhere = 'AND t.user_id = ? AND t.deleted_at IS NULL';
            $params[]   = $this->actorUserId();
        }

        $attempts = $db->query("
            SELECT
                ta.id as attempt_id,
                ta.test_id,
                ta.started_at,
                ta.finished_at,
                ta.score,
                t.name as test_name,
                t.max_score,
                t.passing_score,
                t.score_right,
                t.duration_minutes,
                COUNT(tl.id) as total_questions,
                SUM(CASE WHEN tl.score IS NOT NULL AND tl.score > 0 THEN 1 ELSE 0 END) as correct_count,
                SUM(CASE WHEN tl.score IS NOT NULL AND tl.score <= 0 AND ((tl.answer_text IS NOT NULL AND TRIM(tl.answer_text) <> '' AND TRIM(tl.answer_text) NOT IN ('{}', '[]')) OR EXISTS(SELECT 1 FROM test_log_answers tla WHERE tla.test_log_id = tl.id AND tla.is_selected = 1)) THEN 1 ELSE 0 END) as wrong_count,
                SUM(CASE WHEN (tl.answer_text IS NULL OR TRIM(tl.answer_text) = '' OR TRIM(tl.answer_text) IN ('{}', '[]')) AND NOT EXISTS(SELECT 1 FROM test_log_answers tla WHERE tla.test_log_id = tl.id AND tla.is_selected = 1) THEN 1 ELSE 0 END) as unanswered_count
            FROM test_attempts ta
            JOIN tests t ON t.id = ta.test_id
            LEFT JOIN test_logs tl ON tl.test_attempt_id = ta.id
            WHERE ta.user_id = ? AND ta.status = 3 {$ownerWhere}
            GROUP BY ta.id
            ORDER BY ta.finished_at DESC
        ", $params)->getResult();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($this->getSchoolIdentity()['school_name'])
            ->setTitle('Laporan Hasil Evaluasi Peserta Didik - ' . trim($student->firstname . ' ' . $student->lastname));

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Siswa');

        $fullName    = trim($student->firstname . ' ' . $student->lastname);
        $totalExams  = count($attempts);
        $passedExams = 0;
        $scoreSum    = 0.0;
        foreach ($attempts as $a) {
            $scoreSum += (float) $a->score;
            if ((float) $a->score >= (float) $a->passing_score) {
                $passedExams++;
            }
        }
        $avgScore = $totalExams > 0 ? round($scoreSum / $totalExams, 2) : 0;

        $headerRow = $this->applyOfficialKopHeader(
            $sheet,
            'LAPORAN CAPAIAN HASIL EVALUASI BELAJAR PESERTA DIDIK',
            'N',
            [
                ['Nama Peserta Didik', $fullName],
                ['NIS / Username', (string) $student->username],
                ['Rombongan Belajar', $groupName],
            ],
            [
                ['Jumlah Ujian Diikuti', $totalExams . ' Ujian (Tuntas: ' . $passedExams . ')'],
                ['Rata-rata Nilai', number_format($avgScore, 2)],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, true)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $headers = [
            'No.', 'Mata Ujian / Evaluasi', 'Waktu Mulai', 'Waktu Selesai', 'Durasi (Menit)',
            'Jml Soal', 'Benar', 'Salah', 'Kosong',
            'Nilai Akhir', 'Nilai Maks', 'KKM', 'Predikat', 'Ketuntasan'
        ];
        foreach ($headers as $colIdx => $h) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue($colLetter . $headerRow, $h);
        }
        $sheet->getStyle("A{$headerRow}:N{$headerRow}")->applyFromArray($this->headerStyle());
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, $headerRow);

        $dataStartRow = $headerRow + 1;
        $row          = $dataStartRow;
        $no           = 1;

        foreach ($attempts as $idx => $a) {
            $duration = ($a->started_at && $a->finished_at)
                ? round((strtotime($a->finished_at) - strtotime($a->started_at)) / 60, 1)
                : '-';
            $passed    = (float) $a->score >= (float) $a->passing_score;
            $normScore = (float) $a->max_score > 0 ? ((float) $a->score / (float) $a->max_score) * 100.0 : (float) $a->score;
            $normKkm   = (float) $a->max_score > 0 ? ((float) $a->passing_score / (float) $a->max_score) * 100.0 : (float) $a->passing_score;

            $sheet->setCellValue('A' . $row, $no++);
            $sheet->setCellValue('B' . $row, $a->test_name);
            $sheet->setCellValue('C' . $row, $a->started_at ? date('d/m/Y H:i', strtotime($a->started_at)) : '-');
            $sheet->setCellValue('D' . $row, $a->finished_at ? date('d/m/Y H:i', strtotime($a->finished_at)) : '-');
            $sheet->setCellValue('E' . $row, $duration);
            $sheet->setCellValue('F' . $row, (int) $a->total_questions);
            $sheet->setCellValue('G' . $row, (int) $a->correct_count);
            $sheet->setCellValue('H' . $row, (int) $a->wrong_count);
            $sheet->setCellValue('I' . $row, (int) $a->unanswered_count);
            $sheet->setCellValue('J' . $row, round((float) $a->score, 2));
            $sheet->setCellValue('K' . $row, (float) $a->max_score);
            $sheet->setCellValue('L' . $row, (float) $a->passing_score);
            $sheet->setCellValue('M' . $row, $this->resolveGradePredicate($normScore, $normKkm));
            $sheet->setCellValue('N' . $row, $passed ? 'TUNTAS' : 'BELUM TUNTAS');

            $sheet->getRowDimension($row)->setRowHeight(20);
            $this->applyBorders($sheet, "A{$row}:N{$row}", $idx + 1);
            $this->applyStatusBadgeStyle($sheet, "N{$row}", $passed);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'] as $c) {
                $sheet->getStyle($c . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle('J' . $row)->getFont()->setBold(true);
            $row++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $dataStartRow) {
            // Baris Ringkasan di bawah tabel
            $sheet->setCellValue("A{$row}", 'RATA-RATA CAPAIAN NILAI');
            $sheet->mergeCells("A{$row}:I{$row}");
            $sheet->setCellValue("J{$row}", "=ROUND(AVERAGE(J{$dataStartRow}:J{$lastDataRow}), 2)");
            $sheet->setCellValue("K{$row}", '');
            $sheet->setCellValue("L{$row}", '');
            $sheet->setCellValue("M{$row}", 'Ketuntasan:');
            $passPct = $totalExams > 0 ? round(($passedExams / $totalExams) * 100, 1) : 0;
            $sheet->setCellValue("N{$row}", $passPct . '% (' . $passedExams . '/' . $totalExams . ')');

            $sheet->getRowDimension($row)->setRowHeight(22);
            $sheet->getStyle("A{$row}:N{$row}")->applyFromArray($this->summaryFooterStyle());
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$row}:N{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $this->autoSizeColumns($sheet, 1, 14, $headerRow, max($headerRow, $row - 1));
        $this->appendOfficialSignatureBlock($sheet, $row, 14, 'Wali Kelas / Guru Pembimbing');
        $this->attachLogoDrawing($sheet);

        // Sheet 2: Statistik Ringkasan
        $this->buildStudentStatsSheet($spreadsheet, $fullName, (string) $student->username, $groupName, $attempts, $dataStartRow, $lastDataRow);

        $filename = 'Laporan_Siswa_' . preg_replace('/[^a-zA-Z0-9]+/', '_', $student->username) . '_' . date('Ymd_His') . '.xlsx';
        $this->downloadSpreadsheet($spreadsheet, $filename);
        exit;
    }

    private function buildStudentStatsSheet(
        Spreadsheet $spreadsheet,
        string $fullName,
        string $username,
        string $groupName,
        array $attempts,
        int $dataStartRow,
        int $lastDataRow
    ): void {
        $statsSheet = $spreadsheet->createSheet();
        $statsSheet->setTitle('Ringkasan Statistik');

        $headerRow = $this->applyOfficialKopHeader(
            $statsSheet,
            'RINGKASAN STATISTIK CAPAIAN EVALUASI PESERTA DIDIK',
            'D',
            [
                ['Nama Peserta Didik', $fullName],
                ['NIS / Username', $username],
            ],
            [
                ['Rombongan Belajar', $groupName],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, false)],
            ],
            PageSetup::ORIENTATION_PORTRAIT
        );

        $statsSheet->setCellValue("A{$headerRow}", 'No.');
        $statsSheet->setCellValue("B{$headerRow}", 'Indikator Evaluasi Akademik');
        $statsSheet->mergeCells("B{$headerRow}:C{$headerRow}");
        $statsSheet->setCellValue("D{$headerRow}", 'Nilai / Capaian');
        $statsSheet->getStyle("A{$headerRow}:D{$headerRow}")->applyFromArray($this->headerStyle());
        $statsSheet->getRowDimension($headerRow)->setRowHeight(24);

        $totalExams = count($attempts);
        $passed     = 0;
        foreach ($attempts as $a) {
            if ((float) $a->score >= (float) $a->passing_score) {
                $passed++;
            }
        }
        $failed = $totalExams - $passed;

        $hasData = $lastDataRow >= $dataStartRow;
        $metrics = [
            ['Total Ujian Diikuti', $totalExams . ' Ujian'],
            ['Rata-rata Nilai Akhir', $hasData ? "=ROUND(AVERAGE('Laporan Siswa'!J{$dataStartRow}:J{$lastDataRow}), 2)" : 0],
            ['Nilai Tertinggi', $hasData ? "=MAX('Laporan Siswa'!J{$dataStartRow}:J{$lastDataRow})" : 0],
            ['Nilai Terendah', $hasData ? "=MIN('Laporan Siswa'!J{$dataStartRow}:J{$lastDataRow})" : 0],
            ['Total Butir Soal Dijawab Benar', $hasData ? "=SUM('Laporan Siswa'!G{$dataStartRow}:G{$lastDataRow})" : 0],
            ['Total Butir Soal Dijawab Salah', $hasData ? "=SUM('Laporan Siswa'!H{$dataStartRow}:H{$lastDataRow})" : 0],
            ['Total Butir Soal Tidak Dijawab (Kosong)', $hasData ? "=SUM('Laporan Siswa'!I{$dataStartRow}:I{$lastDataRow})" : 0],
            ['Jumlah Ujian Tuntas (>= KKM)', $passed],
            ['Jumlah Ujian Belum Tuntas (< KKM)', $failed],
            ['Persentase Ketuntasan Belajar', ($totalExams > 0 ? round(($passed / $totalExams) * 100, 1) : 0) . '%'],
            ['Rata-rata Durasi Pengerjaan (Menit)', $hasData ? "=ROUND(AVERAGE('Laporan Siswa'!E{$dataStartRow}:E{$lastDataRow}), 1)" : 0],
        ];

        $r = $headerRow + 1;
        foreach ($metrics as $idx => [$label, $val]) {
            $statsSheet->setCellValue("A{$r}", $idx + 1);
            $statsSheet->setCellValue("B{$r}", $label);
            $statsSheet->mergeCells("B{$r}:C{$r}");
            $statsSheet->setCellValue("D{$r}", $val);

            $statsSheet->getRowDimension($r)->setRowHeight(20);
            $this->applyBorders($statsSheet, "A{$r}:D{$r}", $idx + 1);
            $statsSheet->getStyle("A{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $statsSheet->getStyle("D{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $statsSheet->getStyle("D{$r}")->getFont()->setBold(true);
            $r++;
        }

        $statsSheet->getColumnDimension('A')->setWidth(7);
        $statsSheet->getColumnDimension('B')->setWidth(24);
        $statsSheet->getColumnDimension('C')->setWidth(20);
        $statsSheet->getColumnDimension('D')->setWidth(24);

        $this->appendOfficialSignatureBlock($statsSheet, $r, 4, 'Wali Kelas / Guru Pembimbing');
        $this->attachLogoDrawing($statsSheet);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 2. LAPORAN PER KELAS / ROMBEL (MATRIKS NILAI LINTAS UJIAN)
    // ═══════════════════════════════════════════════════════════════════════

    private function exportGroupReport()
    {
        $groupId = $this->request->getPost('group_id');
        if (!$groupId) {
            return redirect()->back()->with('error', 'Pilih grup/kelas terlebih dahulu.');
        }

        $group = $this->groupModel->find($groupId);
        if (!$group) {
            return redirect()->back()->with('error', 'Kelas tidak ditemukan.');
        }
        if (!$this->guruCanAccessGroup((int) $groupId)) {
            return $this->denyOwnershipRedirect('/admin/reports', 'Anda tidak memiliki akses ke laporan kelas ini.');
        }

        $students = $this->userModel->getUsersInGroup($groupId);
        if (empty($students)) {
            return redirect()->back()->with('error', 'Kelas ini tidak memiliki peserta didik.');
        }

        $studentIds = array_column($students, 'id');
        $db         = \Config\Database::connect();

        $ownerWhere   = '';
        $testParams   = [$studentIds];
        $attemptParams = [$studentIds];
        if ($this->isGuruRole()) {
            $actorId         = $this->actorUserId();
            $ownerWhere      = 'AND t.user_id = ?';
            $testParams[]    = $actorId;
            $attemptParams[] = $actorId;
        }

        $tests = $db->query("
            SELECT DISTINCT t.id, t.name, t.max_score, t.passing_score, t.created_at
            FROM tests t
            JOIN test_attempts ta ON ta.test_id = t.id
            WHERE ta.user_id IN ? AND ta.status = 3 AND t.deleted_at IS NULL {$ownerWhere}
            ORDER BY t.created_at ASC
        ", $testParams)->getResult();

        if (empty($tests)) {
            return redirect()->back()->with('error', 'Peserta didik di kelas ini belum menyelesaikan ujian apa pun.');
        }

        $attempts = $db->query("
            SELECT ta.user_id, ta.test_id, MAX(ta.score) as best_score
            FROM test_attempts ta
            JOIN tests t ON t.id = ta.test_id
            WHERE ta.user_id IN ? AND ta.status = 3 AND t.deleted_at IS NULL {$ownerWhere}
            GROUP BY ta.user_id, ta.test_id
        ", $attemptParams)->getResult();

        $scoreMap = [];
        foreach ($attempts as $att) {
            $scoreMap[$att->user_id][$att->test_id] = round((float) $att->best_score, 2);
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($this->getSchoolIdentity()['school_name'])
            ->setTitle('Rekapitulasi Matriks Nilai Kelas - ' . $group->name);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Matriks Kelas');

        // Kolom: No (1), NIS/Username (2), Nama Peserta Didik (3), [Ujian 1..N], Rata-rata (N+4), Predikat (N+5)
        $testCount     = count($tests);
        $avgColIdx     = 3 + $testCount + 1;
        $predColIdx    = 3 + $testCount + 2;
        $totalCols     = $predColIdx;
        $avgColLetter  = Coordinate::stringFromColumnIndex($avgColIdx);
        $predColLetter = Coordinate::stringFromColumnIndex($predColIdx);
        $lastColLetter = $predColLetter;

        $headerRow = $this->applyOfficialKopHeader(
            $sheet,
            'REKAPITULASI MATRIKS NILAI EVALUASI BELAJAR ROMBONGAN BELAJAR',
            $lastColLetter,
            [
                ['Rombongan Belajar / Kelas', $group->name],
                ['Jumlah Peserta Didik', count($students) . ' Siswa'],
            ],
            [
                ['Jumlah Mata Ujian Tercatat', $testCount . ' Mata Ujian'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, true)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $sheet->setCellValue('A' . $headerRow, 'No.');
        $sheet->setCellValue('B' . $headerRow, 'NIS / Username');
        $sheet->setCellValue('C' . $headerRow, 'Nama Peserta Didik');

        $colIndex = 4;
        foreach ($tests as $test) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter . $headerRow, $test->name);
            $colIndex++;
        }
        $sheet->setCellValue($avgColLetter . $headerRow, 'Rata-rata');
        $sheet->setCellValue($predColLetter . $headerRow, 'Predikat');

        $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$headerRow}")->applyFromArray($this->headerStyle());
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, $headerRow);

        $dataStartRow = $headerRow + 1;
        $row          = $dataStartRow;
        $no           = 1;

        foreach ($students as $idx => $student) {
            $sheet->setCellValue('A' . $row, $no++);
            $sheet->setCellValueExplicit('B' . $row, (string) $student->username, DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, trim($student->firstname . ' ' . $student->lastname));

            $colIndex      = 4;
            $studentScores = [];
            foreach ($tests as $test) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                if (isset($scoreMap[$student->id][$test->id])) {
                    $sc = $scoreMap[$student->id][$test->id];
                    $sheet->setCellValue($colLetter . $row, $sc);
                    $studentScores[] = $sc;
                } else {
                    $sheet->setCellValue($colLetter . $row, '-');
                }
                $sheet->getStyle($colLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $colIndex++;
            }

            $avgStudent = count($studentScores) > 0 ? round(array_sum($studentScores) / count($studentScores), 2) : 0.0;
            $sheet->setCellValue($avgColLetter . $row, count($studentScores) > 0 ? $avgStudent : '-');
            $sheet->setCellValue($predColLetter . $row, count($studentScores) > 0 ? $this->resolveGradePredicate($avgStudent, 70.0) : '-');

            $sheet->getRowDimension($row)->setRowHeight(20);
            $this->applyBorders($sheet, "A{$row}:{$lastColLetter}{$row}", $idx + 1);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle($avgColLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle($avgColLetter . $row)->getFont()->setBold(true);
            $sheet->getStyle($predColLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $lastDataRow = $row - 1;

        // Conditional formatting per kolom ujian
        $colIndex = 4;
        foreach ($tests as $test) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            if ($lastDataRow >= $dataStartRow) {
                $this->applyPassFailConditional($sheet, "{$colLetter}{$dataStartRow}:{$colLetter}{$lastDataRow}", (float) $test->passing_score);
            }
            $colIndex++;
        }

        // Baris Statistik di bawah tabel matriks
        if ($lastDataRow >= $dataStartRow) {
            $statDefs = [
                ['RATA-RATA KELAS', 'AVERAGE'],
                ['NILAI TERTINGGI', 'MAX'],
                ['NILAI TERENDAH', 'MIN'],
            ];

            foreach ($statDefs as [$sLabel, $fnName]) {
                $sheet->setCellValue("A{$row}", $sLabel);
                $sheet->mergeCells("A{$row}:C{$row}");

                $colIndex = 4;
                foreach ($tests as $test) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $sheet->setCellValue($colLetter . $row, "=IFERROR(ROUND({$fnName}({$colLetter}{$dataStartRow}:{$colLetter}{$lastDataRow}), 2), \"-\")");
                    $sheet->getStyle($colLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $colIndex++;
                }
                $sheet->setCellValue($avgColLetter . $row, "=IFERROR(ROUND({$fnName}({$avgColLetter}{$dataStartRow}:{$avgColLetter}{$lastDataRow}), 2), \"-\")");
                $sheet->setCellValue($predColLetter . $row, '');

                $sheet->getRowDimension($row)->setRowHeight(20);
                $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->applyFromArray($this->summaryFooterStyle());
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle($avgColLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $row++;
            }
        }

        $this->autoSizeColumns($sheet, 1, $totalCols, $headerRow, max($headerRow, $row - 1));
        $this->appendOfficialSignatureBlock($sheet, $row, $totalCols, 'Wali Kelas / Guru Pembimbing');
        $this->attachLogoDrawing($sheet);

        // Sheet 2: Statistik Per Mata Ujian di Kelas Ini
        $this->buildGroupStatsSheet($spreadsheet, $group->name, $tests, $students, $scoreMap);

        $filename = 'Laporan_Grup_' . preg_replace('/[^a-zA-Z0-9]+/', '_', $group->name) . '_' . date('Ymd_His') . '.xlsx';
        $this->downloadSpreadsheet($spreadsheet, $filename);
        exit;
    }

    private function buildGroupStatsSheet(
        Spreadsheet $spreadsheet,
        string $groupName,
        array $tests,
        array $students,
        array $scoreMap
    ): void {
        $statsSheet = $spreadsheet->createSheet();
        $statsSheet->setTitle('Statistik Kelas');

        $headerRow = $this->applyOfficialKopHeader(
            $statsSheet,
            'ANALISIS STATISTIK CAPAIAN UJIAN ROMBONGAN BELAJAR',
            'I',
            [
                ['Rombongan Belajar', $groupName],
                ['Jumlah Peserta Didik', count($students) . ' Siswa'],
            ],
            [
                ['Jumlah Mata Ujian', count($tests) . ' Ujian'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, false)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $headers = [
            'No.', 'Mata Ujian / Evaluasi', 'Jml Peserta', 'Rata-rata',
            'Tertinggi', 'Terendah', 'Simpangan Baku', 'Tuntas / Belum', 'Ketuntasan (%)'
        ];
        foreach ($headers as $i => $h) {
            $statsSheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . $headerRow, $h);
        }
        $statsSheet->getStyle("A{$headerRow}:I{$headerRow}")->applyFromArray($this->headerStyle());
        $statsSheet->getRowDimension($headerRow)->setRowHeight(25);

        $r = $headerRow + 1;
        foreach ($tests as $idx => $test) {
            $scores    = [];
            $passCount = 0;
            $failCount = 0;

            foreach ($students as $student) {
                if (isset($scoreMap[$student->id][$test->id])) {
                    $sc       = (float) $scoreMap[$student->id][$test->id];
                    $scores[] = $sc;
                    if ($sc >= (float) $test->passing_score) {
                        $passCount++;
                    } else {
                        $failCount++;
                    }
                }
            }

            $total    = $passCount + $failCount;
            $passRate = $total > 0 ? round(($passCount / $total) * 100, 1) : 0.0;

            $statsSheet->setCellValue('A' . $r, $idx + 1);
            $statsSheet->setCellValue('B' . $r, $test->name);
            $statsSheet->setCellValue('C' . $r, count($scores));
            $statsSheet->setCellValue('D' . $r, count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : '-');
            $statsSheet->setCellValue('E' . $r, count($scores) > 0 ? max($scores) : '-');
            $statsSheet->setCellValue('F' . $r, count($scores) > 0 ? min($scores) : '-');
            $statsSheet->setCellValue('G' . $r, count($scores) > 1 ? round($this->calculateStdDev($scores), 2) : '-');
            $statsSheet->setCellValue('H' . $r, "{$passCount} / {$failCount}");
            $statsSheet->setCellValue('I' . $r, $passRate . '%');

            $statsSheet->getRowDimension($r)->setRowHeight(20);
            $this->applyBorders($statsSheet, "A{$r}:I{$r}", $idx + 1);
            $this->applyStatusBadgeStyle($statsSheet, "I{$r}", $passRate >= 70.0);

            $statsSheet->getStyle('A' . $r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (range('C', 'I') as $col) {
                $statsSheet->getStyle($col . $r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $statsSheet->getStyle('D' . $r)->getFont()->setBold(true);
            $r++;
        }

        $this->autoSizeColumns($statsSheet, 1, 9, $headerRow, max($headerRow, $r - 1));
        $this->appendOfficialSignatureBlock($statsSheet, $r, 9, 'Wali Kelas / Guru Pembimbing');
        $this->attachLogoDrawing($statsSheet);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 3. LAPORAN PER UJIAN (LEGER NILAI UJIAN)
    // ═══════════════════════════════════════════════════════════════════════

    private function exportTestReport()
    {
        $testId  = $this->request->getPost('test_id');
        $groupId = $this->request->getPost('group_id');
        $scale   = (int) ($this->request->getPost('score_scale') ?: 100);

        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/reports', 'Anda tidak memiliki akses ke laporan ujian ini.');
        }

        $db = \Config\Database::connect();

        $groupJoin  = '';
        $groupWhere = '';
        $params     = [$testId];
        $groupObj   = null;
        if (!empty($groupId)) {
            $groupJoin  = 'JOIN user_groups guf ON guf.user_id = u.id';
            $groupWhere = 'AND guf.group_id = ?';
            $params[]   = $groupId;
            $groupObj   = $this->groupModel->find($groupId);
        }

        $rows = $db->query("
            SELECT
                u.id as user_id,
                u.username,
                u.firstname,
                u.lastname,
                (SELECT g.name FROM user_groups gu2 JOIN groups g ON g.id = gu2.group_id WHERE gu2.user_id = u.id LIMIT 1) as group_name,
                ta.id as attempt_id,
                ta.started_at,
                ta.finished_at,
                ta.score,
                COUNT(tl.id) as total_questions,
                SUM(CASE WHEN tl.score IS NOT NULL AND tl.score > 0 THEN 1 ELSE 0 END) as correct_count,
                SUM(CASE WHEN tl.score IS NOT NULL AND tl.score <= 0 AND ((tl.answer_text IS NOT NULL AND TRIM(tl.answer_text) <> '' AND TRIM(tl.answer_text) NOT IN ('{}', '[]')) OR EXISTS(SELECT 1 FROM test_log_answers tla WHERE tla.test_log_id = tl.id AND tla.is_selected = 1)) THEN 1 ELSE 0 END) as wrong_count,
                SUM(CASE WHEN (tl.answer_text IS NULL OR TRIM(tl.answer_text) = '' OR TRIM(tl.answer_text) IN ('{}', '[]')) AND NOT EXISTS(SELECT 1 FROM test_log_answers tla WHERE tla.test_log_id = tl.id AND tla.is_selected = 1) THEN 1 ELSE 0 END) as unanswered_count
            FROM test_attempts ta
            JOIN users u ON u.id = ta.user_id
            {$groupJoin}
            LEFT JOIN test_logs tl ON tl.test_attempt_id = ta.id
            WHERE ta.test_id = ? AND ta.status = 3 {$groupWhere}
            GROUP BY ta.id
            ORDER BY ta.score DESC, u.firstname ASC
        ", $params)->getResult();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($this->getSchoolIdentity()['school_name'])
            ->setTitle('Daftar Kolektif Nilai Ujian - ' . $test->name);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Leger Nilai Ujian');

        $maxRaw       = (float) $test->max_score > 0 ? (float) $test->max_score : 100.0;
        $scaledPass   = round(((float) $test->passing_score / $maxRaw) * $scale, 2);
        $totalPeserta = count($rows);
        $passedCount  = count(array_filter($rows, fn($r) => (float) $r->score >= (float) $test->passing_score));
        $failedCount  = $totalPeserta - $passedCount;
        $passRate     = $totalPeserta > 0 ? round(($passedCount / $totalPeserta) * 100, 1) : 0;

        $headerRow = $this->applyOfficialKopHeader(
            $sheet,
            'DAFTAR KOLEKTIF NILAI HASIL EVALUASI / UJIAN (LEGER NILAI)',
            'P',
            [
                ['Mata Ujian / Evaluasi', $test->name],
                ['Rombongan Belajar', $groupObj ? $groupObj->name : 'Seluruh Kelas / Rombel'],
                ['Durasi & Soal', $test->duration_minutes . ' Menit | Skor Maks: ' . $test->max_score],
            ],
            [
                ['KKM / Batas Ketuntasan', $test->passing_score . ' (Skala ' . $scale . ': ' . $scaledPass . ')'],
                ['Jumlah Peserta Selesai', $totalPeserta . ' Siswa (Tuntas: ' . $passedCount . ' | Belum: ' . $failedCount . ')'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, true)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $headers = [
            'Peringkat', 'NIS / Username', 'Nama Peserta Didik', 'Rombel / Kelas',
            'Waktu Mulai', 'Waktu Selesai', 'Durasi (Menit)',
            'Jml Soal', 'Benar', 'Salah', 'Kosong',
            'Skor Mentah', "Nilai (Skala {$scale})", 'KKM', 'Predikat', 'Ketuntasan'
        ];
        foreach ($headers as $colIdx => $h) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue($colLetter . $headerRow, $h);
        }
        $sheet->getStyle("A{$headerRow}:P{$headerRow}")->applyFromArray($this->headerStyle());
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, $headerRow);

        $dataStartRow = $headerRow + 1;
        $row          = $dataStartRow;
        $rank         = 1;

        foreach ($rows as $idx => $r) {
            $duration = ($r->started_at && $r->finished_at)
                ? round((strtotime($r->finished_at) - strtotime($r->started_at)) / 60, 1)
                : '-';
            $scaledScore = round(((float) $r->score / $maxRaw) * $scale, 2);
            $normScore   = round(((float) $r->score / $maxRaw) * 100.0, 2);
            $normKkm     = round(((float) $test->passing_score / $maxRaw) * 100.0, 2);
            $passed      = (float) $r->score >= (float) $test->passing_score;

            $sheet->setCellValue('A' . $row, $rank++);
            $sheet->setCellValueExplicit('B' . $row, (string) $r->username, DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, trim($r->firstname . ' ' . $r->lastname));
            $sheet->setCellValue('D' . $row, $r->group_name ?? '-');
            $sheet->setCellValue('E' . $row, $r->started_at ? date('d/m/Y H:i', strtotime($r->started_at)) : '-');
            $sheet->setCellValue('F' . $row, $r->finished_at ? date('d/m/Y H:i', strtotime($r->finished_at)) : '-');
            $sheet->setCellValue('G' . $row, $duration);
            $sheet->setCellValue('H' . $row, (int) $r->total_questions);
            $sheet->setCellValue('I' . $row, (int) $r->correct_count);
            $sheet->setCellValue('J' . $row, (int) $r->wrong_count);
            $sheet->setCellValue('K' . $row, (int) $r->unanswered_count);
            $sheet->setCellValue('L' . $row, round((float) $r->score, 2));
            $sheet->setCellValue('M' . $row, $scaledScore);
            $sheet->setCellValue('N' . $row, $scaledPass);
            $sheet->setCellValue('O' . $row, $this->resolveGradePredicate($normScore, $normKkm));
            $sheet->setCellValue('P' . $row, $passed ? 'TUNTAS' : 'BELUM TUNTAS');

            $sheet->getRowDimension($row)->setRowHeight(20);
            $this->applyBorders($sheet, "A{$row}:P{$row}", $idx + 1);
            $this->applyStatusBadgeStyle($sheet, "P{$row}", $passed);

            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $c) {
                $sheet->getStyle($c . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle('M' . $row)->getFont()->setBold(true);
            $row++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $dataStartRow) {
            $this->applyPassFailConditional($sheet, "M{$dataStartRow}:M{$lastDataRow}", $scaledPass);

            // Baris Ringkasan Statistik di Bawah Tabel Leger
            $summaryRows = [
                ['RATA-RATA NILAI KELAS', "=ROUND(AVERAGE(L{$dataStartRow}:L{$lastDataRow}), 2)", "=ROUND(AVERAGE(M{$dataStartRow}:M{$lastDataRow}), 2)", 'Ketuntasan Klasikal:', $passRate . '% (' . $passedCount . '/' . $totalPeserta . ')'],
                ['NILAI TERTINGGI (MAKSIMUM)', "=MAX(L{$dataStartRow}:L{$lastDataRow})", "=MAX(M{$dataStartRow}:M{$lastDataRow})", 'Peserta Tuntas:', $passedCount . ' Siswa'],
                ['NILAI TERENDAH (MINIMUM)', "=MIN(L{$dataStartRow}:L{$lastDataRow})", "=MIN(M{$dataStartRow}:M{$lastDataRow})", 'Belum Tuntas:', $failedCount . ' Siswa'],
            ];

            foreach ($summaryRows as [$sLabel, $rawFormula, $scaledFormula, $infoLabel, $infoVal]) {
                $sheet->setCellValue("A{$row}", $sLabel);
                $sheet->mergeCells("A{$row}:K{$row}");
                $sheet->setCellValue("L{$row}", $rawFormula);
                $sheet->setCellValue("M{$row}", $scaledFormula);
                $sheet->setCellValue("N{$row}", '');
                $sheet->setCellValue("O{$row}", $infoLabel);
                $sheet->setCellValue("P{$row}", $infoVal);

                $sheet->getRowDimension($row)->setRowHeight(20);
                $sheet->getStyle("A{$row}:P{$row}")->applyFromArray($this->summaryFooterStyle());
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("L{$row}:P{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $row++;
            }
        }

        $this->autoSizeColumns($sheet, 1, 16, $headerRow, max($headerRow, $row - 1));
        $this->appendOfficialSignatureBlock($sheet, $row, 16, 'Guru Mata Pelajaran / Panitia Ujian');
        $this->attachLogoDrawing($sheet);

        // Sheet 2: Analisis Statistik & Distribusi
        $this->buildTestStatsSheet($spreadsheet, $test, $rows, $scale, $maxRaw, $scaledPass, $dataStartRow, $lastDataRow);

        $filename = 'Rekap_Ujian_' . preg_replace('/[^a-zA-Z0-9]+/', '_', $test->name) . '_' . date('Ymd_His') . '.xlsx';
        $this->downloadSpreadsheet($spreadsheet, $filename);
        exit;
    }

    private function buildTestStatsSheet(
        Spreadsheet $spreadsheet,
        $test,
        array $rows,
        int $scale,
        float $maxRaw,
        float $scaledPass,
        int $dataStartRow,
        int $lastDataRow
    ): void {
        $statsSheet = $spreadsheet->createSheet();
        $statsSheet->setTitle('Statistik & Distribusi');

        $scaledScores = array_map(fn($r) => round(((float) $r->score / $maxRaw) * $scale, 2), $rows);
        $passed       = count(array_filter($rows, fn($r) => (float) $r->score >= (float) $test->passing_score));
        $failed       = count($rows) - $passed;
        $totalCount   = count($rows);
        $stdDev       = $this->calculateStdDev($scaledScores);
        $hasData      = $lastDataRow >= $dataStartRow;

        $headerRow = $this->applyOfficialKopHeader(
            $statsSheet,
            'ANALISIS STATISTIK & DISTRIBUSI FREKUENSI NILAI UJIAN',
            'D',
            [
                ['Mata Ujian / Evaluasi', $test->name],
                ['Skala Penilaian', 'Skala ' . $scale . ' (KKM: ' . $scaledPass . ')'],
            ],
            [
                ['Jumlah Peserta', $totalCount . ' Siswa'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, false)],
            ],
            PageSetup::ORIENTATION_PORTRAIT
        );

        $statsSheet->setCellValue("A{$headerRow}", 'No.');
        $statsSheet->setCellValue("B{$headerRow}", 'Indikator Statistik Ujian');
        $statsSheet->mergeCells("B{$headerRow}:C{$headerRow}");
        $statsSheet->setCellValue("D{$headerRow}", 'Nilai / Capaian');
        $statsSheet->getStyle("A{$headerRow}:D{$headerRow}")->applyFromArray($this->headerStyle());
        $statsSheet->getRowDimension($headerRow)->setRowHeight(24);

        $metrics = [
            ['Jumlah Peserta Selesai', $totalCount . ' Siswa'],
            ['Skala Penilaian', $scale],
            ['Batas Lulus / KKM (Skala ' . $scale . ')', $scaledPass],
            ['Rata-rata Nilai (Mean)', $hasData ? "=ROUND(AVERAGE('Leger Nilai Ujian'!M{$dataStartRow}:M{$lastDataRow}), 2)" : 0],
            ['Nilai Tengah (Median)', $hasData ? "=ROUND(MEDIAN('Leger Nilai Ujian'!M{$dataStartRow}:M{$lastDataRow}), 2)" : 0],
            ['Nilai Tertinggi (Maksimum)', $hasData ? "=MAX('Leger Nilai Ujian'!M{$dataStartRow}:M{$lastDataRow})" : 0],
            ['Nilai Terendah (Minimum)', $hasData ? "=MIN('Leger Nilai Ujian'!M{$dataStartRow}:M{$lastDataRow})" : 0],
            ['Simpangan Baku (Standar Deviasi)', round($stdDev, 2)],
            ['Jumlah Peserta Tuntas (>= KKM)', $passed],
            ['Jumlah Peserta Belum Tuntas (< KKM)', $failed],
            ['Persentase Ketuntasan Klasikal', ($totalCount > 0 ? round(($passed / $totalCount) * 100, 1) : 0) . '%'],
            ['Rata-rata Durasi Pengerjaan (Menit)', $hasData ? "=ROUND(AVERAGE('Leger Nilai Ujian'!G{$dataStartRow}:G{$lastDataRow}), 1)" : 0],
            ['Rata-rata Butir Dijawab Benar', $hasData ? "=ROUND(AVERAGE('Leger Nilai Ujian'!I{$dataStartRow}:I{$lastDataRow}), 1)" : 0],
            ['Rata-rata Butir Dijawab Salah', $hasData ? "=ROUND(AVERAGE('Leger Nilai Ujian'!J{$dataStartRow}:J{$lastDataRow}), 1)" : 0],
        ];

        $r = $headerRow + 1;
        foreach ($metrics as $idx => [$label, $val]) {
            $statsSheet->setCellValue("A{$r}", $idx + 1);
            $statsSheet->setCellValue("B{$r}", $label);
            $statsSheet->mergeCells("B{$r}:C{$r}");
            $statsSheet->setCellValue("D{$r}", $val);

            $statsSheet->getRowDimension($r)->setRowHeight(20);
            $this->applyBorders($statsSheet, "A{$r}:D{$r}", $idx + 1);
            $statsSheet->getStyle("A{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $statsSheet->getStyle("D{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $statsSheet->getStyle("D{$r}")->getFont()->setBold(true);
            $r++;
        }

        // Tabel Distribusi Nilai
        $r += 2;
        $statsSheet->setCellValue("A{$r}", 'TABEL DISTRIBUSI FREKUENSI NILAI');
        $statsSheet->mergeCells("A{$r}:D{$r}");
        $statsSheet->getStyle("A{$r}:D{$r}")->applyFromArray($this->subHeaderStyle());
        $statsSheet->getRowDimension($r)->setRowHeight(22);
        $r++;

        $statsSheet->setCellValue("A{$r}", 'No.');
        $statsSheet->setCellValue("B{$r}", 'Rentang Nilai');
        $statsSheet->setCellValue("C{$r}", 'Frekuensi (Siswa)');
        $statsSheet->setCellValue("D{$r}", 'Persentase (%)');
        $statsSheet->getStyle("A{$r}:D{$r}")->applyFromArray($this->headerStyle());
        $statsSheet->getRowDimension($r)->setRowHeight(24);
        $r++;

        $step = $scale / 10;
        for ($bucket = 0; $bucket < 10; $bucket++) {
            $low   = round($bucket * $step, 1);
            $high  = round(($bucket + 1) * $step, 1);
            $label = ($bucket === 0 ? $low : ($low + 0.01)) . ' - ' . $high;
            if ($bucket === 0) {
                $label = '0 - ' . $high;
            }

            $count = count(array_filter($scaledScores, function ($s) use ($low, $high, $bucket) {
                return $bucket === 0 ? ($s >= $low && $s <= $high) : ($s > $low && $s <= $high);
            }));

            $pct = $totalCount > 0 ? round(($count / $totalCount) * 100, 1) : 0;

            $statsSheet->setCellValue('A' . $r, $bucket + 1);
            $statsSheet->setCellValue('B' . $r, $label);
            $statsSheet->setCellValue('C' . $r, $count);
            $statsSheet->setCellValue('D' . $r, $pct . '%');

            $statsSheet->getRowDimension($r)->setRowHeight(19);
            $this->applyBorders($statsSheet, "A{$r}:D{$r}", $bucket + 1);
            $statsSheet->getStyle("A{$r}:D{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $r++;
        }

        $statsSheet->getColumnDimension('A')->setWidth(8);
        $statsSheet->getColumnDimension('B')->setWidth(26);
        $statsSheet->getColumnDimension('C')->setWidth(20);
        $statsSheet->getColumnDimension('D')->setWidth(22);

        $this->appendOfficialSignatureBlock($statsSheet, $r, 4, 'Guru Mata Pelajaran / Panitia Ujian');
        $this->attachLogoDrawing($statsSheet);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 4. LAPORAN DETAIL JAWABAN PER SOAL
    // ═══════════════════════════════════════════════════════════════════════

    private function exportTestDetailReport()
    {
        $testId  = $this->request->getPost('test_id');
        $groupId = $this->request->getPost('group_id');

        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/reports', 'Anda tidak memiliki akses ke laporan ujian ini.');
        }

        $db = \Config\Database::connect();

        $groupJoin  = '';
        $groupWhere = '';
        $params     = [$testId];
        $groupObj   = null;
        if (!empty($groupId)) {
            $groupJoin  = 'JOIN user_groups guf ON guf.user_id = u.id';
            $groupWhere = 'AND guf.group_id = ?';
            $params[]   = $groupId;
            $groupObj   = $this->groupModel->find($groupId);
        }

        $attempts = $db->query("
            SELECT
                ta.id as attempt_id,
                ta.score,
                ta.started_at,
                ta.finished_at,
                u.username,
                u.firstname,
                u.lastname,
                (SELECT g.name FROM user_groups gu2 JOIN groups g ON g.id = gu2.group_id WHERE gu2.user_id = u.id LIMIT 1) as group_name
            FROM test_attempts ta
            JOIN users u ON u.id = ta.user_id
            {$groupJoin}
            WHERE ta.test_id = ? AND ta.status = 3 {$groupWhere}
            ORDER BY u.firstname ASC
        ", $params)->getResult();

        if (empty($attempts)) {
            return redirect()->back()->with('error', 'Belum ada peserta yang menyelesaikan ujian ini.');
        }

        $attemptIds = array_map(fn($a) => $a->attempt_id, $attempts);
        $inClause   = implode(',', array_fill(0, count($attemptIds), '?'));

        $hasSnapSchema = \App\Libraries\SnapshotHydrator::hasSnapshotSchema($db);
        $qSnapCol      = $hasSnapSchema ? ', tl.question_snapshot_id' : '';
        $allLogs = $db->query("
            SELECT
                tl.id as log_id,
                tl.test_attempt_id,
                tl.question_id,
                tl.display_order,
                tl.question_type,
                tl.question_text{$qSnapCol},
                tl.answer_text,
                tl.score
            FROM test_logs tl
            WHERE tl.test_attempt_id IN ({$inClause})
            ORDER BY tl.display_order ASC
        ", $attemptIds)->getResult();
        $allLogs = \App\Libraries\SnapshotHydrator::hydrateTestLogs($db, $allLogs);

        $logIds         = array_map(fn($l) => $l->log_id, $allLogs);
        $selectedAnsMap = [];
        if (!empty($logIds)) {
            $logInClause = implode(',', array_fill(0, count($logIds), '?'));
            $ansSnapCol  = $hasSnapSchema ? ', answer_snapshot_id' : '';
            $selectedAns = $db->query("
                SELECT test_log_id, answer_text{$ansSnapCol}, is_correct, is_selected
                FROM test_log_answers
                WHERE test_log_id IN ({$logInClause}) AND is_selected = 1
            ", $logIds)->getResult();
            $selectedAns = \App\Libraries\SnapshotHydrator::hydrateTestLogAnswers($db, $selectedAns);

            foreach ($selectedAns as $sa) {
                $selectedAnsMap[$sa->test_log_id][] = $sa;
            }
        }

        $logsByAttempt    = [];
        $questionTemplate = [];
        foreach ($allLogs as $log) {
            $qid = (int) $log->question_id;
            $logsByAttempt[$log->test_attempt_id][$qid] = $log;
            if (!isset($questionTemplate[$qid])) {
                $questionTemplate[$qid] = $log;
            } elseif ((int) $log->display_order < (int) $questionTemplate[$qid]->display_order) {
                $questionTemplate[$qid]->display_order = $log->display_order;
            }
        }
        uasort($questionTemplate, static function ($a, $b): int {
            $cmp = ((int) $a->display_order) <=> ((int) $b->display_order);
            return $cmp !== 0 ? $cmp : (((int) $a->question_id) <=> ((int) $b->question_id));
        });

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($this->getSchoolIdentity()['school_name'])
            ->setTitle('Matriks Detail Jawaban Peserta - ' . $test->name);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Matriks Jawaban');

        $fixedCols      = ['No.', 'NIS / Username', 'Nama Peserta Didik', 'Rombel / Kelas'];
        $colIdx         = count($fixedCols) + 1 + count($questionTemplate);
        $scoreColLetter = Coordinate::stringFromColumnIndex($colIdx);
        $ketColLetter   = Coordinate::stringFromColumnIndex($colIdx + 1);
        $lastColLetter  = $ketColLetter;

        $headerRow = $this->applyOfficialKopHeader(
            $sheet,
            'MATRIKS DETAIL JAWABAN & SKOR BUTIR SOAL PESERTA DIDIK',
            $lastColLetter,
            [
                ['Mata Ujian / Evaluasi', $test->name],
                ['Rombongan Belajar', $groupObj ? $groupObj->name : 'Seluruh Kelas / Rombel'],
                ['Jumlah Butir Soal', count($questionTemplate) . ' Butir Soal'],
            ],
            [
                ['Aturan Penskoran', 'Benar: +' . $test->score_right . ' | Salah: ' . $test->score_wrong . ' | Kosong: ' . $test->score_unanswered],
                ['Jumlah Peserta', count($attempts) . ' Siswa (KKM: ' . $test->passing_score . ')'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, true)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $subHeaderRow = $headerRow + 1;

        foreach ($fixedCols as $i => $h) {
            $colLetter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue($colLetter . $headerRow, $h);
            $sheet->mergeCells("{$colLetter}{$headerRow}:{$colLetter}{$subHeaderRow}");
        }

        $typeLabels = [1 => 'PG', 2 => 'PGK', 3 => 'Esai', 4 => 'Jodoh', 5 => 'B/S'];
        $qIdx       = count($fixedCols) + 1;
        $seq        = 1;
        foreach ($questionTemplate as $qid => $qTpl) {
            $colLetter = Coordinate::stringFromColumnIndex($qIdx);
            $sheet->setCellValue($colLetter . $headerRow, 'S' . $seq);
            $tLabel = $typeLabels[(int) $qTpl->question_type] ?? '?';
            $sheet->setCellValue($colLetter . $subHeaderRow, $tLabel);
            $qIdx++;
            $seq++;
        }

        $sheet->setCellValue($scoreColLetter . $headerRow, 'Total Skor');
        $sheet->mergeCells("{$scoreColLetter}{$headerRow}:{$scoreColLetter}{$subHeaderRow}");

        $sheet->setCellValue($ketColLetter . $headerRow, 'Ketuntasan');
        $sheet->mergeCells("{$ketColLetter}{$headerRow}:{$ketColLetter}{$subHeaderRow}");

        $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$subHeaderRow}")->applyFromArray($this->headerStyle());
        $sheet->getRowDimension($headerRow)->setRowHeight(20);
        $sheet->getRowDimension($subHeaderRow)->setRowHeight(18);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, $subHeaderRow);

        $dataStartRow       = $subHeaderRow + 1;
        $row                = $dataStartRow;
        $no                 = 1;
        $analysisCorrect    = array_fill_keys(array_keys($questionTemplate), 0);
        $analysisWrong      = array_fill_keys(array_keys($questionTemplate), 0);
        $analysisUnanswered = array_fill_keys(array_keys($questionTemplate), 0);

        foreach ($attempts as $idx => $attempt) {
            $sheet->setCellValue('A' . $row, $no++);
            $sheet->setCellValueExplicit('B' . $row, (string) $attempt->username, DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, trim($attempt->firstname . ' ' . $attempt->lastname));
            $sheet->setCellValue('D' . $row, $attempt->group_name ?? '-');

            $studentLogs = $logsByAttempt[$attempt->attempt_id] ?? [];

            $qIdx = count($fixedCols) + 1;
            foreach ($questionTemplate as $qid => $qTpl) {
                $colLetter = Coordinate::stringFromColumnIndex($qIdx);
                $qIdx++;

                if (isset($studentLogs[$qid])) {
                    $log        = $studentLogs[$qid];
                    $sel        = $selectedAnsMap[$log->log_id] ?? [];
                    $scoreState = \App\Libraries\QuestionScoreState::classify($log, $sel);
                    $scoreLabel = $log->score === null ? 'Menunggu' : (string) ((float) $log->score);
                    $cellDisplay = '';

                    if (in_array((int) $log->question_type, [1, 2], true)) {
                        if (!empty($sel)) {
                            $texts = array_map(fn($s) => mb_substr(strip_tags((string) $s->answer_text), 0, 15), $sel);
                            $cellDisplay = implode(', ', $texts) . " ({$scoreLabel})";
                        }
                    } elseif ($scoreState !== 'unanswered') {
                        $cellDisplay = mb_substr(strip_tags((string) $log->answer_text), 0, 20) . " ({$scoreLabel})";
                    }

                    if ($scoreState === 'unanswered') {
                        $cellDisplay = '-';
                        $analysisUnanswered[$qid]++;
                    } elseif ($scoreState === 'correct') {
                        $analysisCorrect[$qid]++;
                    } elseif ($scoreState === 'wrong') {
                        $analysisWrong[$qid]++;
                    }

                    $sheet->setCellValue($colLetter . $row, $cellDisplay);

                    $score = $log->score === null ? null : (float) $log->score;
                    if ($score === null) {
                        $sheet->getStyle($colLetter . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
                    } elseif ($score >= $test->score_right && $test->score_right > 0) {
                        $sheet->getStyle($colLetter . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD1FAE5');
                    } elseif ($score > 0) {
                        $sheet->getStyle($colLetter . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
                    } else {
                        $sheet->getStyle($colLetter . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEE2E2');
                    }
                } else {
                    $sheet->setCellValue($colLetter . $row, '-');
                    $analysisUnanswered[$qid]++;
                }

                $sheet->getStyle($colLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            $passed = (float) $attempt->score >= (float) $test->passing_score;
            $sheet->setCellValue($scoreColLetter . $row, round((float) $attempt->score, 2));
            $sheet->getStyle($scoreColLetter . $row)->getFont()->setBold(true);
            $sheet->getStyle($scoreColLetter . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->setCellValue($ketColLetter . $row, $passed ? 'TUNTAS' : 'BELUM TUNTAS');

            $sheet->getRowDimension($row)->setRowHeight(20);
            $this->applyBorders($sheet, "A{$row}:{$lastColLetter}{$row}", $idx + 1);
            $this->applyStatusBadgeStyle($sheet, $ketColLetter . $row, $passed);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $dataStartRow) {
            $this->applyPassFailConditional($sheet, "{$scoreColLetter}{$dataStartRow}:{$scoreColLetter}{$lastDataRow}", (float) $test->passing_score);
        }

        $totalCols = Coordinate::columnIndexFromString($lastColLetter);
        $this->autoSizeColumns($sheet, 1, $totalCols, $headerRow, max($subHeaderRow, $lastDataRow));
        $this->appendOfficialSignatureBlock($sheet, $row, $totalCols, 'Guru Mata Pelajaran / Panitia Ujian');
        $this->attachLogoDrawing($sheet);

        // Sheet 2: Analisis Soal
        $this->buildQuestionAnalysisSheet($spreadsheet, $questionTemplate, $typeLabels, $analysisCorrect, $analysisWrong, $analysisUnanswered, count($attempts), $test);

        $filename = 'Detail_Jawaban_' . preg_replace('/[^a-zA-Z0-9]+/', '_', $test->name) . '_' . date('Ymd_His') . '.xlsx';
        $this->downloadSpreadsheet($spreadsheet, $filename);
        exit;
    }

    private function buildQuestionAnalysisSheet(
        Spreadsheet $spreadsheet,
        array $questions,
        array $typeLabels,
        array $correct,
        array $wrong,
        array $unanswered,
        int $totalStudents,
        $test
    ): void {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Analisis Butir Soal');

        $headerRow = $this->applyOfficialKopHeader(
            $sheet,
            'LAPORAN ANALISIS KETUNTASAN BUTIR SOAL UJIAN',
            'I',
            [
                ['Mata Ujian / Evaluasi', $test->name],
                ['Jumlah Butir Soal', count($questions) . ' Butir'],
            ],
            [
                ['Jumlah Peserta Dianalisis', $totalStudents . ' Siswa'],
                ['Tanggal Cetak', $this->formatIndonesianDate(null, false)],
            ],
            PageSetup::ORIENTATION_LANDSCAPE
        );

        $headers = [
            'No. Soal', 'Tipe Soal', 'Tingkat Kesulitan', 'Jml Benar', 'Jml Salah',
            'Tidak Dijawab', 'Total Peserta', 'Daya Serap / Ketuntasan (%)', 'Klasifikasi Butir'
        ];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . $headerRow, $h);
        }
        $sheet->getStyle("A{$headerRow}:I{$headerRow}")->applyFromArray($this->headerStyle());
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        $row = $headerRow + 1;
        $i   = 0;
        foreach ($questions as $qid => $q) {
            $c       = $correct[$qid] ?? 0;
            $w       = $wrong[$qid] ?? 0;
            $u       = $unanswered[$qid] ?? 0;
            $mastery = $totalStudents > 0 ? round(($c / $totalStudents) * 100, 1) : 0;

            if ($mastery >= 75) {
                $classification = 'Tuntas Baik (Mudah/Dikuasai)';
            } elseif ($mastery >= 50) {
                $classification = 'Cukup (Sedang)';
            } else {
                $classification = 'Perlu Evaluasi / Remedial (Sukar)';
            }

            $sheet->setCellValue('A' . $row, 'Butir ' . ($i + 1));
            $sheet->setCellValue('B' . $row, $typeLabels[$q->question_type] ?? '?');
            $sheet->setCellValue('C' . $row, 'Level ' . ($q->question_difficulty ?? 1));
            $sheet->setCellValue('D' . $row, $c);
            $sheet->setCellValue('E' . $row, $w);
            $sheet->setCellValue('F' . $row, $u);
            $sheet->setCellValue('G' . $row, $totalStudents);
            $sheet->setCellValue('H' . $row, $mastery . '%');
            $sheet->setCellValue('I' . $row, $classification);

            $sheet->getRowDimension($row)->setRowHeight(20);
            $this->applyBorders($sheet, "A{$row}:I{$row}", $i + 1);
            $i++;

            if ($mastery >= 75) {
                $sheet->getStyle("H{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD1FAE5');
                $sheet->getStyle("H{$row}:I{$row}")->getFont()->getColor()->setARGB('FF065F46');
            } elseif ($mastery >= 50) {
                $sheet->getStyle("H{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
                $sheet->getStyle("H{$row}:I{$row}")->getFont()->getColor()->setARGB('FF92400E');
            } else {
                $sheet->getStyle("H{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEE2E2');
                $sheet->getStyle("H{$row}:I{$row}")->getFont()->getColor()->setARGB('FF991B1B');
            }
            $sheet->getStyle("H{$row}:I{$row}")->getFont()->setBold(true);

            foreach (range('A', 'I') as $col) {
                $sheet->getStyle($col . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $row++;
        }

        $this->autoSizeColumns($sheet, 1, 9, $headerRow, max($headerRow, $row - 1));
        $this->appendOfficialSignatureBlock($sheet, $row, 9, 'Guru Mata Pelajaran / Panitia Ujian');
        $this->attachLogoDrawing($sheet);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // Helpers Numerik & Output
    // ═══════════════════════════════════════════════════════════════════════

    private function calculateStdDev(array $values): float
    {
        $count = count($values);
        if ($count < 2) {
            return 0;
        }

        $mean     = array_sum($values) / $count;
        $variance = 0;
        foreach ($values as $v) {
            $variance += ($v - $mean) ** 2;
        }
        return sqrt($variance / ($count - 1));
    }

    private function downloadSpreadsheet($spreadsheet, $filename)
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Cache-Control: max-age=1');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
    }
}
