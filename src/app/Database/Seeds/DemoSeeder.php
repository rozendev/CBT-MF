<?php

namespace App\Database\Seeds;

use App\Libraries\DemoMode;
use CodeIgniter\Database\Seeder;

/**
 * Data contoh untuk instans DEMO publik (docker/demo/reset.sh).
 *
 * Hanya dijalankan eksplisit lewat `php spark db:seed DemoSeeder` pada
 * database kosong yang baru dimigrasi. JANGAN dijalankan di produksi:
 * kredensialnya publik dan sengaja standar untuk uji coba.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = DemoMode::DEFAULT_PASSWORD;

    private string $now;

    public function run(): void
    {
        $this->now = date('Y-m-d H:i:s');
        $hash      = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 8]);

        $this->seedSettings();

        // ── Pengguna (ID #1 wajib Admin utama untuk kunci DemoMode) ──
        $adminId = $this->insert('users', [
            'username'  => 'admin',
            'email'     => 'admin@demo.cbt-mf.id',
            'password'  => $hash,
            'role'      => 'admin',
            'firstname' => 'Admin',
            'lastname'  => 'Demo',
            'is_active' => 1,
        ]);

        $guruId = $this->insert('users', [
            'username'  => 'guru',
            'email'     => 'guru@demo.cbt-mf.id',
            'password'  => $hash,
            'role'      => 'guru',
            'firstname' => 'Guru',
            'lastname'  => 'Demo',
            'is_active' => 1,
        ]);

        $this->insert('users', [
            'username'  => 'proktor',
            'email'     => 'proktor@demo.cbt-mf.id',
            'password'  => $hash,
            'role'      => 'proctor',
            'firstname' => 'Proktor',
            'lastname'  => 'Ruang 1',
            'is_active' => 1,
        ]);

        $groups = [
            $this->insert('groups', ['name' => 'Kelas X-A', 'description' => 'Kelas contoh demo', 'is_active' => 1]),
            $this->insert('groups', ['name' => 'Kelas X-B', 'description' => 'Kelas contoh demo', 'is_active' => 1]),
        ];

        $namaSiswa = [
            'Ahmad Fauzi', 'Siti Aminah', 'Budi Santoso', 'Dewi Lestari', 'Rizky Pratama',
            'Nur Aisyah', 'Fajar Nugroho', 'Intan Permata', 'Hendra Wijaya', 'Laila Rahma',
        ];
        foreach ($namaSiswa as $i => $nama) {
            [$first, $last] = explode(' ', $nama, 2);
            $no  = sprintf('%02d', $i + 1);
            $uid = $this->insert('users', [
                'username'            => 'siswa' . $no,
                'password'            => $hash,
                'role'                => 'siswa',
                'firstname'           => $first,
                'lastname'            => $last,
                'registration_number' => '00' . (2026000 + $i + 1),
                'is_active'           => 1,
            ]);
            $this->db->table('user_groups')->insert([
                'user_id'    => $uid,
                'group_id'   => $groups[$i % 2],
                'created_at' => $this->now,
            ]);
        }

        // ── Bank soal contoh (PG Tunggal & PG Kompleks siap TKA) ──
        $moduleId = $this->insert('modules', [
            'name'       => 'Bank Soal Demo',
            'is_enabled' => 1,
            'user_id'    => $adminId,
        ]);

        $subjectIds = [];
        foreach ($this->questionBank() as $subjectName => $questions) {
            $subjectId = $this->insert('subjects', [
                'module_id'   => $moduleId,
                'name'        => $subjectName,
                'description' => 'Soal contoh ' . $subjectName,
                'is_enabled'  => 1,
                'user_id'     => $guruId,
            ]);
            $subjectIds[$subjectName] = $subjectId;

            foreach ($questions as $pos => [$type, $text, $answers, $correct]) {
                $qid = $this->insert('questions', [
                    'subject_id'  => $subjectId,
                    'description' => $text,
                    'type'        => $type,
                    'difficulty'  => 1,
                    'is_enabled'  => 1,
                    'position'    => $pos + 1,
                ]);
                foreach ($answers as $apos => $answer) {
                    $this->insert('answers', [
                        'question_id' => $qid,
                        'description' => $answer,
                        'is_correct'  => in_array($apos, (array) $correct, true) ? 1 : 0,
                        'is_enabled'  => 1,
                        'position'    => $apos + 1,
                    ]);
                }
            }
        }

        // ── Ujian Demo Aktif ────────────────────────────────────
        $begin = date('Y-m-d H:i:s', strtotime('-1 day'));
        $end   = date('Y-m-d H:i:s', strtotime('+30 days'));

        $this->createTest(
            'Demo: Kuis Matematika',
            'Kuis singkat 5 soal (PG Tunggal & PG Kompleks). Boleh diulang.',
            15,
            $begin,
            $end,
            $adminId,
            $groups,
            [[$subjectIds['Matematika'], 5]]
        );

        $this->createTest(
            'Demo: Simulasi TKA Gabungan',
            'Gabungan Matematika, Bahasa Indonesia, dan IPA (siap uji coba proktor & siswa).',
            30,
            $begin,
            $end,
            $adminId,
            $groups,
            [
                [$subjectIds['Matematika'], 3],
                [$subjectIds['Bahasa Indonesia'], 3],
                [$subjectIds['IPA'], 3],
            ]
        );

        DemoMode::writeResetMeta();
    }

    private function createTest(
        string $name,
        string $desc,
        int $minutes,
        string $begin,
        string $end,
        int $userId,
        array $groups,
        array $sets
    ): void {
        $testId = $this->insert('tests', [
            'name'                  => $name,
            'description'           => $desc,
            'begin_time'            => $begin,
            'end_time'              => $end,
            'duration_minutes'      => $minutes,
            'results_visible'       => 1,
            'report_visible'        => 1,
            'show_score_after_exam' => 1,
            'show_correct_answers'  => 1,
            'allow_review'          => 1,
            'score_right'           => 1,
            'score_wrong'           => 0,
            'score_unanswered'      => 0,
            'max_score'             => 100,
            'passing_score'         => 60,
            'random_questions'      => 1,
            'random_answers'        => 1,
            'show_menu'             => 1,
            'allow_noanswer'        => 1,
            'is_repeatable'         => 1,
            'require_kiosk'         => 0,
            'is_enabled'            => 1,
            'user_id'               => $userId,
        ]);

        foreach ($groups as $gid) {
            $this->db->table('test_groups')->insert(['test_id' => $testId, 'group_id' => $gid]);
        }

        foreach ($sets as [$subjectId, $qty]) {
            $setId = $this->insert('test_subject_sets', [
                'test_id'       => $testId,
                'question_type' => 0,
                'difficulty'    => 0,
                'quantity'      => $qty,
                'num_answers'   => 0,
            ]);
            $this->db->table('test_subjects')->insert([
                'test_subject_set_id' => $setId,
                'subject_id'          => $subjectId,
            ]);
        }
    }

    private function seedSettings(): void
    {
        $hours = DemoMode::resetHours();
        $settings = [
            ['app_name', 'CBT-MF Demo', 'string', 'general', 'Nama aplikasi'],
            ['app_version', '2.0.0', 'string', 'general', 'Versi aplikasi'],
            ['app_description', "Instans demo publik — data direset otomatis setiap {$hours} jam.", 'string', 'general', 'Deskripsi aplikasi'],
            ['site_author', 'Sekolah Demo CBT-MF', 'string', 'general', 'Nama satuan pendidikan'],
            ['school_name', 'Sekolah Demo CBT-MF', 'string', 'general', 'Nama sekolah'],
            ['institution_name', 'Sekolah Demo CBT-MF', 'string', 'general', 'Nama institusi'],
            ['timezone', 'Asia/Jakarta', 'string', 'general', 'Zona waktu'],
            ['prevent_multi_login', '0', 'boolean', 'security', 'Cegah satu akun siswa dipakai login di beberapa perangkat'],
            ['max_login_attempts', '15', 'integer', 'security', 'Maksimal percobaan login sebelum dikunci'],
            ['lockout_duration', '5', 'integer', 'security', 'Durasi penguncian akun (menit)'],
            ['login_ip_max_attempts', '200', 'integer', 'security', 'Maksimal percobaan login gagal per IP dalam 15 menit'],
            ['allow_registration', '0', 'boolean', 'security', 'Izinkan registrasi mandiri'],
            ['default_role', 'siswa', 'string', 'security', 'Role default untuk pengguna baru'],
            ['anti_cheat_enabled', '1', 'boolean', 'security', 'Aktifkan Anti-Cheat Sederhana'],
            ['suspend_timer_seconds', '10', 'integer', 'security', 'Durasi suspend sementara (detik)'],
            ['max_cheat_strikes', '3', 'integer', 'security', 'Toleransi pelanggaran sebelum blokir permanen'],
            ['primary_color', '#b83a10', 'string', 'logo', 'Warna Utama'],
            ['secondary_color', '#f4f6f9', 'string', 'logo', 'Warna Sekunder'],
            ['navbar_color', '#ffffff', 'string', 'logo', 'Warna Navbar'],
            ['text_color', '#181c22', 'string', 'logo', 'Warna Teks'],
        ];

        $table = $this->db->table('settings');
        foreach ($settings as [$key, $value, $type, $group, $desc]) {
            if ($table->where('key', $key)->countAllResults() > 0) {
                $table->where('key', $key)->update(['value' => $value, 'updated_at' => $this->now]);
            } else {
                $table->insert([
                    'key'         => $key,
                    'value'       => $value,
                    'type'        => $type,
                    'group'       => $group,
                    'description' => $desc,
                    'created_at'  => $this->now,
                    'updated_at'  => $this->now,
                ]);
            }
        }
    }

    /** @return array<string, list<array{0:int,1:string,2:list<string>,3:int|list<int>}>> */
    private function questionBank(): array
    {
        return [
            'Matematika' => [
                [1, '<p>Hasil dari 12 × 8 adalah ...</p>', ['86', '96', '106', '108'], 1],
                [1, '<p>Jika 3x + 5 = 20, maka nilai x adalah ...</p>', ['3', '4', '5', '6'], 2],
                [1, '<p>Luas persegi dengan sisi 9 cm adalah ...</p>', ['18 cm²', '36 cm²', '72 cm²', '81 cm²'], 3],
                [1, '<p>Bilangan prima di antara 20 dan 30 adalah ...</p>', ['21 dan 27', '23 dan 29', '25 dan 29', '23 dan 27'], 1],
                [1, '<p>Nilai dari 2³ + 4² adalah ...</p>', ['20', '22', '24', '28'], 2],
                [1, '<p>Keliling lingkaran berjari-jari 7 cm (π = 22/7) adalah ...</p>', ['22 cm', '44 cm', '154 cm', '88 cm'], 1],
                [2, '<p>Pilih SEMUA bilangan genap berikut (PG Kompleks TKA).</p>', ['14', '21', '36', '47'], [0, 2]],
            ],
            'Bahasa Indonesia' => [
                [1, '<p>Kata baku dari "apotik" adalah ...</p>', ['apotek', 'apotik', 'apoteik', 'apotiek'], 0],
                [1, '<p>Sinonim kata "cerdas" adalah ...</p>', ['malas', 'pandai', 'lambat', 'ragu'], 1],
                [1, '<p>Antonim kata "luas" adalah ...</p>', ['lebar', 'besar', 'sempit', 'panjang'], 2],
                [1, '<p>Kalimat yang menggunakan tanda baca dengan benar adalah ...</p>', ['Ibu membeli: sayur, buah, dan ikan.', 'Ibu membeli sayur, buah, dan ikan.', 'Ibu membeli sayur buah, dan ikan.', 'Ibu, membeli sayur buah dan ikan.'], 1],
                [1, '<p>Gagasan utama sebuah paragraf disebut ...</p>', ['kalimat penjelas', 'ide pokok', 'kesimpulan', 'judul'], 1],
            ],
            'IPA' => [
                [1, '<p>Planet terdekat dengan Matahari adalah ...</p>', ['Venus', 'Bumi', 'Merkurius', 'Mars'], 2],
                [1, '<p>Proses tumbuhan membuat makanan dengan bantuan cahaya disebut ...</p>', ['respirasi', 'fotosintesis', 'transpirasi', 'evaporasi'], 1],
                [1, '<p>Satuan SI untuk gaya adalah ...</p>', ['Joule', 'Watt', 'Newton', 'Pascal'], 2],
                [1, '<p>Air mendidih pada suhu ... (tekanan 1 atm)</p>', ['90 °C', '100 °C', '110 °C', '120 °C'], 1],
                [2, '<p>Pilih SEMUA yang termasuk mamalia (PG Kompleks TKA).</p>', ['Paus', 'Hiu', 'Kelelawar', 'Penyu'], [0, 2]],
            ],
        ];
    }

    private function insert(string $table, array $row): int
    {
        static $columns = [];
        $columns[$table] ??= $this->db->getFieldNames($table);
        foreach (['created_at', 'updated_at'] as $ts) {
            if (in_array($ts, $columns[$table], true) && ! isset($row[$ts])) {
                $row[$ts] = $this->now;
            }
        }
        $this->db->table($table)->insert($row);

        return (int) $this->db->insertID();
    }
}
