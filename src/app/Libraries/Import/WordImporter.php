<?php
namespace App\Libraries\Import;

use App\Models\ModuleModel;
use App\Models\SubjectModel;
use App\Models\QuestionModel;
use App\Models\AnswerModel;
use App\Libraries\WordImport\WordBlockExtractor;
use App\Libraries\WordImport\RichContent\MathTokenVault;
use App\Libraries\WordImport\WordQuestionParser;
use App\Libraries\WordImport\WordImportDiagnostics;
use App\Libraries\WordImport\WordImportValidator;
use App\Libraries\WordImport\WordImportException;
use App\Libraries\WordImport\WordImportTriage;

final class WordImporter
{
    private int $actorId;
    private string $actorRole = '';
    private array $insertedIds = [];
    /** Sepanjang kolom name di tabel modules maupun subjects. */
    private const MAX_NAME_LENGTH = 255;

    /**
     * Banyaknya soal per rombongan penulisan jawaban batch.
     */
    private const BATCH_SIZE = 100;

    /** Batas jumlah baris yang dikirim ke modal hasil, supaya responsnya wajar. */
    private const MAX_REPORTED_ROWS = 100;

    public const FONT_SIZES = ['12', '14', '16', '18', '20', '24', '28', '32', '40', '48'];

    protected $moduleModel;
    protected $subjectModel;
    protected $questionModel;
    protected $answerModel;

    public function __construct()
    {
        $this->moduleModel = new ModuleModel();
        $this->subjectModel = new SubjectModel();
        $this->questionModel = new QuestionModel();
        $this->answerModel = new AnswerModel();
    }

    public function process(array $job, callable $checkpoint): array
    {
        $db = \Config\Database::connect();
        $db->resetTransStatus();
        // Written BEFORE commit: a replay can distinguish rollback from a committed
        // import even for image-only questions, without changing normal triage/schema.
        $receipt = $job['progress']['_word_receipt'] ?? null;
        if ($receipt) {
            $found = 0;
            foreach (array_chunk($receipt['ids'], 100) as $ids) $found += $db->table('questions')->whereIn('id', $ids)->countAllResults();
            if ($found === count($receipt['ids'])) return $receipt['result'];
            if ($found !== 0) throw new ImportFailure('Hasil impor sebelumnya telah berubah. Periksa bank soal sebelum mengunggah ulang.');
            $this->discardImages($receipt['images']);
        }
        $this->insertedIds = [];
        $this->actorId = (int) $job['owner'];
        $this->actorRole = (string) ($job['options']['owner_role'] ?? '');
        $moduleId = (string) ($job['options']['module_id'] ?? '');
        $newModuleName = trim((string) ($job['options']['new_module_name'] ?? ''));
        $subjectName = trim((string) ($job['options']['subject_name'] ?? ''));
        $fontSize = (string) ($job['options']['font_size'] ?? '');
        $dryRun = !empty($job['options']['dry_run']);
        if ($fontSize !== '' && !in_array($fontSize, self::FONT_SIZES, true)) {
            return $this->validationError(['Ukuran font tidak valid. Pilih ukuran yang tersedia.']);
        }
        if ($subjectName === '') return $this->validationError(['Nama subjek wajib diisi.']);
        $errors = $this->validateTarget($moduleId, $newModuleName, $subjectName);
        if ($errors !== []) return $this->validationError($errors);
        ImportUpload::checkArchive($job['source']);
        $checkpoint(['phase' => 'parsing', 'processed' => 0]);
        $extractor = new WordBlockExtractor();
        $lastBeat  = 0.0;
        $beatFn    = static function () use ($checkpoint, &$lastBeat): void {
            $now = microtime(true);
            if (($now - $lastBeat) >= 5.0) {
                $lastBeat = $now;
                $checkpoint(['phase' => 'parsing', 'processed' => 0]);
            }
        };
        try {
            $readResult = $this->readQuestions($job['source'], $extractor, $beatFn);
            $parsed = $readResult['questions'];
            $orphanWarnings = $readResult['orphan_warnings'];
            $parserDiagnostics = $readResult['parser_diagnostics'];
            $orphanLines = $readResult['orphan_lines'];
            foreach ($parsed as &$question) {
                $question['question'] = $this->formatText($this->stripBase64Images($question['question']), $fontSize);
                foreach ($question['options'] as &$option) {
                    $option = $this->formatText($this->stripBase64Images($option), $fontSize);
                }
                unset($option);
            }
            unset($question);
        } catch (WordImportException $error) {
            throw new ImportFailure($error->getMessage());
        } catch (\Throwable $error) {
            throw new ImportFailure('File Word tidak bisa dibaca. Periksa format dan isi dokumen.');
        }

        // Fail-closed ala rustc: seluruh error delimiter (E001/E002/E010), tipe/opsi
        // (E004..E009), atau dokumen kosong (E003) MENOLAK seluruh file sebelum
        // menulis gambar atau menyentuh database.
        $analysis = (new WordImportDiagnostics())->analyze($parsed, $parserDiagnostics, $orphanLines);
        if ($analysis['errors'] !== []) {
            return $this->validationError(
                $analysis['error_messages'],
                $analysis['errors'],
                $analysis['anomalies']
            );
        }

        $targetSubjectId = $this->findTargetSubjectId($moduleId, $newModuleName, $subjectName);
        $triage = (new WordImportTriage())->classify($parsed, $this->existingQuestions($targetSubjectId));
        $warnings = $this->collectImageWarnings($triage['accepted'], $orphanWarnings);
        if ($extractor->getRichContentState()->isDisabled()) {
            array_unshift($warnings, [
                'soal'   => '(Konfigurasi Server · CBT_WORD_RICH_CONTENT=0)',
                'alasan' => ['Konversi rumus Word (OMML -> MathML) & span tabel kompleks sedang dinonaktifkan; dokumen diproses dalam mode teks datar legacy. Pemeriksaan error merge cell tabel pasangan (E008) tetap aktif.'],
            ]);
        }

        if ($dryRun) {
            $checkpoint(['phase' => 'completed', 'processed' => count($parsed), 'total' => count($parsed)]);
            return $this->previewSummary($subjectName, $triage, $warnings, $analysis['anomalies'], $extractor->getRichContentState()->isDisabled());
        }

        if ($triage['accepted'] === []) return $this->summary($subjectName, 0, $triage, $warnings, $analysis['anomalies']);
        $checkpoint(['phase' => 'saving', 'processed' => 0, 'total' => count($parsed)]);
        $writtenImages = [];
        $started = false;
        $committing = false;
        try {
            $writtenImages = $extractor->flushImages($this->referencedImages($triage['accepted']));
            $db->transException(true);
            if (!$db->transBegin()) throw new ImportFailure('Database sementara tidak tersedia.', true);
            $started = true;
            $moduleId = $moduleId === 'new' ? $this->resolveNewModule($newModuleName) : (int) $moduleId;
            $subjectId = $this->resolveSubject($moduleId, $subjectName);
            $inserted = $this->insertQuestions($subjectId, $triage['accepted']);
            $resultSummary = $this->summary($subjectName, $inserted, $triage, $warnings, $analysis['anomalies']);
            $receipt = ['ids' => $this->insertedIds, 'images' => $writtenImages, 'result' => $resultSummary];
            $checkpoint(['phase' => 'committing', 'processed' => 0, 'total' => count($parsed), '_word_receipt' => $receipt]);
            $committing = true;
            if (!$db->transStatus() || !$db->transCommit()) throw new ImportFailure('Transaksi soal belum berhasil disimpan.', true);
            $started = false;
        } catch (\Throwable $error) {
            if ($started) { try { $db->transRollback(); } catch (\Throwable $ignored) {} }
            if (!$committing) $this->discardImages($writtenImages);
            if ($error instanceof WordImportException) return $this->failure($error->getMessage());
            throw $error;
        }
        $checkpoint(['phase' => 'completed', 'processed' => count($parsed), 'total' => count($parsed), '_word_receipt' => $receipt]);
        return $resultSummary;
    }

    /**
     * Ringkasan hasil impor untuk modal: berapa yang masuk, kembar, dan ditolak,
     * lengkap dengan daftarnya serta peringatan gambar (bila ada).
     *
     * @param array{duplicates: array, rejected: array} $triage
     * @param array<int, array{soal: string, alasan: string[]}> $warnings
     */
    private function summary(string $subjectName, int $inserted, array $triage, array $warnings = [], array $anomalies = [])
    {
        $duplicates = $triage['duplicates'];
        $rejected = $triage['rejected'];

        return [
            'status'  => 'success',
            'subject' => $subjectName,
            'summary' => [
                'total'    => $inserted + count($duplicates) + count($rejected),
                'masuk'    => $inserted,
                'duplikat' => count($duplicates),
                'ditolak'  => count($rejected),
            ],
            'duplicates'      => array_slice($duplicates, 0, self::MAX_REPORTED_ROWS),
            'rejected'        => array_slice($rejected, 0, self::MAX_REPORTED_ROWS),
            'warnings'        => array_slice($warnings, 0, self::MAX_REPORTED_ROWS),
            'anomalies'       => array_slice($anomalies, 0, self::MAX_REPORTED_ROWS),
            'duplicates_more' => max(0, count($duplicates) - self::MAX_REPORTED_ROWS),
            'rejected_more'   => max(0, count($rejected) - self::MAX_REPORTED_ROWS),
            'warnings_more'   => max(0, count($warnings) - self::MAX_REPORTED_ROWS),
            'anomalies_more'  => max(0, count($anomalies) - self::MAX_REPORTED_ROWS),
        ];
    }

    /**
     * Ringkasan pratinjau (dry-run) untuk gerbang konfirmasi sebelum soal
     * benar-benar disimpan ke database.
     *
     * @param array{accepted: array, duplicates: array, rejected: array} $triage
     * @param array<int, array{soal: string, alasan: string[]}>          $warnings
     * @param array<int, array<string, mixed>>                           $anomalies
     */
    private function previewSummary(string $subjectName, array $triage, array $warnings = [], array $anomalies = [], bool $richContentDisabled = false): array
    {
        $validator = new WordImportValidator();
        $accepted = $triage['accepted'];
        $duplicates = $triage['duplicates'];

        $byType = [
            'pg'          => 0,
            'pg_kompleks' => 0,
            'esai'        => 0,
            'menjodohkan' => 0,
            'benar_salah' => 0,
        ];
        $typeLabels = [
            1 => 'PG',
            2 => 'PG Kompleks',
            3 => 'Esai',
            4 => 'Menjodohkan',
            5 => 'Benar/Salah',
        ];

        $items = [];
        foreach ($accepted as $idx => $q) {
            $type = (int) ($q['type'] ?? 1);
            if ($type === 1) {
                $byType['pg']++;
            } elseif ($type === 2) {
                $byType['pg_kompleks']++;
            } elseif ($type === 3) {
                $byType['esai']++;
            } elseif ($type === 4) {
                $byType['menjodohkan']++;
            } elseif ($type === 5) {
                $byType['benar_salah']++;
            }

            if (count($items) < self::MAX_REPORTED_ROWS) {
                $items[] = [
                    'no'           => $idx + 1,
                    'type'         => $type,
                    'type_label'   => $typeLabels[$type] ?? 'Lainnya',
                    'snippet'      => $validator->snippet((string) ($q['question'] ?? '')),
                    'option_count' => count($q['options'] ?? []),
                    'delimited'    => !empty($q['is_delimited']),
                ];
            }
        }

        return [
            'status'  => 'preview',
            'subject' => $subjectName,
            'summary' => [
                'total'      => count($accepted) + count($duplicates),
                'siap_masuk' => count($accepted),
                'duplikat'   => count($duplicates),
                'anomali'    => count($anomalies),
                'by_type'    => $byType,
            ],
            'preview_items'      => $items,
            'preview_items_more' => max(0, count($accepted) - self::MAX_REPORTED_ROWS),
            'duplicates'         => array_slice($duplicates, 0, self::MAX_REPORTED_ROWS),
            'duplicates_more'    => max(0, count($duplicates) - self::MAX_REPORTED_ROWS),
            'warnings'           => array_slice($warnings, 0, self::MAX_REPORTED_ROWS),
            'warnings_more'         => max(0, count($warnings) - self::MAX_REPORTED_ROWS),
            'anomalies'             => array_slice($anomalies, 0, self::MAX_REPORTED_ROWS),
            'anomalies_more'        => max(0, count($anomalies) - self::MAX_REPORTED_ROWS),
            'rich_content_disabled' => $richContentDisabled,
        ];
    }

    /**
     * Mengumpulkan daftar peringatan gambar yang perlu dicek guru (gambar korup
     * atau format vektor lama EMF/WMF/SVG yang dilewati).
     *
     * @param array<int, array<string, mixed>> $acceptedQuestions
     * @param string[]                         $orphanWarnings
     *
     * @return array<int, array{soal: string, alasan: string[]}>
     */
    private function collectImageWarnings(array $acceptedQuestions, array $orphanWarnings): array
    {
        $validator = new WordImportValidator();
        $rows = [];

        if ($orphanWarnings !== []) {
            $rows[] = [
                'soal'   => '(Bagian awal dokumen sebelum soal pertama)',
                'alasan' => array_values(array_unique($orphanWarnings)),
            ];
        }

        foreach ($acceptedQuestions as $q) {
            $qWarnings = $q['image_warnings'] ?? [];
            if (!is_array($qWarnings) || $qWarnings === []) {
                continue;
            }
            $rows[] = [
                'soal'   => $validator->snippet((string) $q['question']),
                'alasan' => array_values(array_unique($qWarnings)),
            ];
        }

        return $rows;
    }

    /**
     * Id subjek yang akan diisi, kalau subjeknya memang sudah ada. Termasuk saat
     * guru memilih "buat modul baru" tapi nama modulnya ternyata sudah dipakai:
     * impornya mendarat di modul yang sama, jadi soal kembarnya harus tetap
     * ketahuan.
     *
     * Modul atau subjek yang sudah dihapus sengaja tidak dihitung -- soal di
     * dalamnya ikut terhapus dan tidak kelihatan lagi oleh guru, jadi
     * mengunggahnya ulang bukan penggandaan.
     */
    private function findTargetSubjectId($moduleId, string $newModuleName, string $subjectName): ?int
    {
        if ($moduleId === 'new') {
            $module = $this->moduleModel->where('name', $newModuleName)->first();
            if ($module === null) {
                return null;
            }
            $moduleId = (int) $module->id;
        }

        $subject = $this->subjectModel->where('module_id', (int) $moduleId)->where('name', $subjectName)->first();

        return $subject === null ? null : (int) $subject->id;
    }

    /**
     * Memuat soal yang sudah ada di subjek tujuan beserta pilihan jawaban,
     * kunci, atau pasangannya untuk perbandingan sidik jari komposit.
     *
     * @return array<int, array<string, mixed>>
     */
    private function existingQuestions(?int $subjectId): array
    {
        if ($subjectId === null) {
            return [];
        }

        $questionRows = $this->questionModel
            ->select('id, type, answer_mode, description')
            ->where('subject_id', $subjectId)
            ->findAll();

        if ($questionRows === []) {
            return [];
        }

        $questionIds = array_map(static fn ($q): int => (int) $q->id, $questionRows);
        $answersByQuestion = [];
        $db = \Config\Database::connect();

        foreach (array_chunk($questionIds, 500) as $idChunk) {
            $ansRows = $db->table('answers')
                ->select('question_id, description, is_correct, position')
                ->whereIn('question_id', $idChunk)
                ->orderBy('position', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->getResult();

            foreach ($ansRows as $ans) {
                $answersByQuestion[(int) $ans->question_id][] = $ans;
            }
        }

        $existing = [];
        foreach ($questionRows as $q) {
            $qid = (int) $q->id;
            $type = (int) $q->type;
            $ansList = $answersByQuestion[$qid] ?? [];

            $item = [
                'type'        => $type,
                'answer_mode' => (string) ($q->answer_mode ?? 'exact'),
                'question'    => (string) $q->description,
                'options'     => [],
                'correct'     => [],
                'answer_key'  => '',
                'matches'     => null,
            ];

            if ($type === 1 || $type === 2) {
                foreach ($ansList as $idx => $ans) {
                    $key = (string) $idx;
                    $item['options'][$key] = (string) $ans->description;
                    if ((int) $ans->is_correct === 1) {
                        $item['correct'][] = $key;
                    }
                }
            } elseif ($type === 3) {
                $item['answer_key'] = (string) ($ansList[0]->description ?? '');
            } elseif ($type === 4 || $type === 5) {
                $pairs = [];
                foreach ($ansList as $ans) {
                    $parts = explode('|::|', (string) $ans->description, 2);
                    $pairs[] = [
                        'left'  => $parts[0] ?? '',
                        'right' => $parts[1] ?? '',
                    ];
                }
                $item['matches'] = $pairs;
            }

            $existing[] = $item;
        }

        return $existing;
    }

    /**
     * Memeriksa modul/subjek tujuan tanpa menulis apa pun ke database.
     *
     * @return string[]
     */
    private function validateTarget($moduleId, string $newModuleName, string $subjectName): array
    {
        if (mb_strlen($subjectName) > self::MAX_NAME_LENGTH) {
            return ['Nama subjek maksimal ' . self::MAX_NAME_LENGTH . ' karakter.'];
        }

        if ($moduleId === 'new') {
            if ($newModuleName === '') {
                return ['Nama modul baru harus diisi.'];
            }
            if (mb_strlen($newModuleName) > self::MAX_NAME_LENGTH) {
                return ['Nama modul baru maksimal ' . self::MAX_NAME_LENGTH . ' karakter.'];
            }
            if ($this->actorRole === 'guru') {
                $existing = $this->moduleModel->withDeleted()->where('name', $newModuleName)->first();
                if ($existing !== null && (int) $existing->user_id !== $this->actorId) {
                    return ['Modul dengan nama tersebut dimiliki pengguna lain.'];
                }
            }
            return [];
        }

        if (!is_string($moduleId) || !ctype_digit($moduleId) || (int) $moduleId < 1) {
            return ['Modul yang dipilih tidak valid.'];
        }
        $module = $this->moduleModel->find((int) $moduleId);
        if ($module === null) {
            return ['Modul yang dipilih tidak ditemukan atau sudah dihapus.'];
        }
        if ($this->actorRole === 'guru' && (int) $module->user_id !== $this->actorId) {
            return ['Anda tidak memiliki akses ke modul tujuan tersebut.'];
        }

        return [];
    }

    /**
     * @return array{
     *     questions: array<int, array<string, mixed>>,
     *     orphan_warnings: string[],
     *     parser_diagnostics: array<int, array<string, mixed>>,
     *     orphan_lines: array<int, array{paragraph: int, text: string}>
     * }
     */
    private function readQuestions(string $filepath, WordBlockExtractor $extractor, ?callable $heartbeat = null): array
    {
        $vault  = new MathTokenVault();
        $blocks = $extractor->extractFromDocx($filepath, $vault, $heartbeat);

        $parser    = new WordQuestionParser();
        $questions = $vault->resolveQuestions($parser->parse($blocks));

        return [
            'questions'          => $questions,
            'orphan_warnings'    => $parser->getOrphanWarnings(),
            'parser_diagnostics' => array_merge($extractor->getDiagnostics(), $parser->getDiagnostics()),
            'orphan_lines'       => $parser->getOrphanLines(),
        ];
    }

    /**
     * Defense-in-depth: pastikan HTML hasil impor Word tidak pernah membawa
     * data URI gambar base64 ke database.
     */
    private function stripBase64Images(string $html): string
    {
        if ($html === '' || stripos($html, 'data:image/') === false) {
            return $html;
        }

        return (string) preg_replace('/<img\b[^>]*\bsrc\s*=\s*(?:"data:image\/[^"]*"|\'data:image\/[^\']*\')[^>]*>/i', '', $html);
    }

    private function formatText(string $html, string $fontSize): string
    {
        $styles = $fontSize === '' ? [] : ['font-size: ' . $fontSize . 'px'];
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $rtl = preg_match('/^[^\p{L}]*\p{Arabic}/u', $plain) === 1;
        if ($rtl) {
            // Direction/align style dikenali Quill dan ikut tersimpan saat
            // diedit. dir="auto" saja hilang karena whitelist Quill hanya rtl.
            $styles[] = 'direction: rtl';
            $styles[] = 'text-align: right';
        }
        $attributes = $styles === [] ? '' : ' style="' . implode('; ', $styles) . ';"';
        if ($rtl) $attributes .= ' dir="rtl"';

        // Inline style ikut tersimpan dan tampil di preview/ujian tanpa
        // membutuhkan CSS Quill. Kunci isian dan pasangan tetap teks biasa.
        return $attributes === '' ? $html : '<div' . $attributes . '>' . $html . '</div>';
    }

    /**
     * Nama file gambar aman yang benar-benar diacu soal yang akan disimpan.
     * Gambar milik soal yang ditolak atau kembar tidak ikut ditulis ke disk.
     *
     * @param array<int, array<string, mixed>> $questions
     *
     * @return string[]
     */
    private function referencedImages(array $questions): array
    {
        $names = [];
        foreach ($questions as $q) {
            $html = $q['question'] . ' ' . implode(' ', $q['options'] ?? []);
            if (preg_match_all('/<img\b[^>]*\bsrc\s*=\s*"[^"]*\/([^\/"]+)"/i', $html, $matches)) {
                foreach ($matches[1] as $name) {
                    $base = basename($name);
                    if (preg_match(WordBlockExtractor::SAFE_FILENAME_RE, $base) === 1) {
                        $names[$base] = true;
                    }
                }
            }
        }

        return array_keys($names);
    }

    /**
     * Membuang gambar yang BARU ditulis saat impornya batal, supaya folder
     * upload tidak menyimpan berkas yatim tanpa pernah menghapus gambar lama.
     *
     * @param string[] $paths
     */
    private function discardImages(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
    }

    private function resolveNewModule(string $name): int
    {
        $existing = $this->moduleModel->withDeleted()->where('name', $name)->first();
        if ($existing) {
            if ($this->actorRole === 'guru' && (int) $existing->user_id !== $this->actorId) {
                throw new WordImportException('Anda tidak memiliki akses ke modul tujuan tersebut.');
            }
            if ($existing->deleted_at !== null) {
                $this->moduleModel->reuseDeletedModule($existing->id, [
                    'user_id'    => $this->actorId,
                    'is_enabled' => 1
                ]);
            }
            return (int) $existing->id;
        }

        $id = $this->moduleModel->insert([
            'name'       => $name,
            'is_enabled' => 1,
            'user_id'    => $this->actorId
        ]);

        if ($id === false) {
            throw new WordImportException('Gagal membuat modul baru: ' . implode(', ', $this->moduleModel->errors()));
        }

        return (int) $id;
    }

    private function resolveSubject(int $moduleId, string $name): int
    {
        $existing = $this->subjectModel->withDeleted()->where('module_id', $moduleId)->where('name', $name)->first();
        if ($existing) {
            if ($this->actorRole === 'guru' && (int) $existing->user_id !== $this->actorId) {
                throw new WordImportException('Anda tidak memiliki akses ke subjek tujuan tersebut.');
            }
            if ($existing->deleted_at !== null) {
                // Restore soft-deleted subject
                $this->subjectModel->reuseDeletedSubject($existing->id, [
                    'user_id'    => $this->actorId,
                    'is_enabled' => 1
                ]);
            }
            return (int) $existing->id;
        }

        $id = $this->subjectModel->insert([
            'module_id'  => $moduleId,
            'name'       => $name,
            'is_enabled' => 1,
            'user_id'    => $this->actorId
        ]);

        if ($id === false) {
            throw new WordImportException('Gagal membuat subjek: ' . implode(', ', $this->subjectModel->errors()));
        }

        return (int) $id;
    }

    /**
     * Menyimpan soal per rombongan BATCH_SIZE dalam transaksi aktif.
     *
     * @param array<int, array<string, mixed>> $questions
     */
    private function insertQuestions(int $subjectId, array $questions): int
    {
        $insertedCount = 0;
        foreach (array_chunk($questions, self::BATCH_SIZE) as $chunk) {
            $insertedCount += $this->insertChunk($subjectId, $chunk);
        }

        return $insertedCount;
    }

    /**
     * Menyimpan soal satu per satu di dalam transaksi untuk mendapatkan ID eksak
     * (LAST_INSERT_ID) tanpa pernah mengandalkan keunikan kolom description,
     * lalu menyimpan seluruh jawabannya lewat satu statement insertBatch.
     *
     * @param array<int, array<string, mixed>> $chunk
     */
    private function insertChunk(int $subjectId, array $chunk): int
    {
        $answers = [];
        foreach ($chunk as $q) {
            $row = [
                'subject_id'  => $subjectId,
                'type'        => $q['type'],
                'answer_mode' => $q['answer_mode'] ?? 'exact',
                'description' => $q['question'],
                'difficulty'  => 1,
                'is_enabled'  => 1,
            ];

            $questionId = $this->questionModel->insert($row, true);
            if ($questionId === false || (int) $questionId < 1) {
                throw new WordImportException(
                    'Gagal menyimpan soal ke database: ' . implode(', ', $this->questionModel->errors())
                );
            }

            $qid = (int) $questionId;
            $this->insertedIds[] = $qid;
            foreach ($this->answerRows($qid, $q) as $answer) {
                $answers[] = $answer;
            }
        }

        if ($answers !== [] && $this->answerModel->skipValidation(true)->insertBatch($answers, null, self::BATCH_SIZE) === false) {
            throw new WordImportException('Gagal menyimpan pilihan jawaban ke database.');
        }

        return count($chunk);
    }

    /**
     * Baris tabel answers untuk satu soal, sesuai tipenya.
     *
     * @param array<string, mixed> $q
     *
     * @return array<int, array<string, mixed>>
     */
    private function answerRows(int $questionId, array $q): array
    {
        $rows = [];
        $position = 1;

        if ($q['type'] == 1 || $q['type'] == 2) {
            foreach ($q['options'] as $letter => $text) {
                $rows[] = [
                    'question_id' => $questionId,
                    'description' => $text,
                    'is_correct'  => in_array($letter, $q['correct'], true) ? 1 : 0,
                    'is_enabled'  => 1,
                    'position'    => $position
                ];
                $position++;
            }
        } elseif ($q['type'] == 3) {
            $rows[] = [
                'question_id' => $questionId,
                'description' => $q['answer_key'],
                'is_correct'  => 1,
                'is_enabled'  => 1,
                'position'    => 1
            ];
        } elseif ($q['type'] == 4 || $q['type'] == 5) {
            foreach ($q['matches'] as $pair) {
                $rows[] = [
                    'question_id' => $questionId,
                    'description' => $pair['left'] . '|::|' . $pair['right'],
                    'is_correct'  => 1,
                    'is_enabled'  => 1,
                    'position'    => $position
                ];
                $position++;
            }
        }

        return $rows;
    }

    /**
     * @param string[]                          $errors
     * @param array<int, array<string, mixed>>  $diagnostics
     * @param array<int, array<string, mixed>>  $anomalies
     */
    private function validationError(array $errors, array $diagnostics = [], array $anomalies = [])
    {
        return [
            'status'      => 'validation_error',
            'errors'      => array_values($errors),
            'diagnostics' => array_slice($diagnostics, 0, self::MAX_REPORTED_ROWS),
            'anomalies'   => array_slice($anomalies, 0, self::MAX_REPORTED_ROWS),
        ];
    }

    private function failure(string $message)
    {
        return [
            'status'  => 'error',
            'message' => $message
        ];
    }

}
