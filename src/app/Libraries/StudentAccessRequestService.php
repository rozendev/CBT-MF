<?php

namespace App\Libraries;

use App\Models\SettingModel;

/**
 * Mengelola siklus hidup Permintaan Buka Blokir (Request Unban) dan
 * Permintaan Reset Sesi Login (Request Reset Sesi) dari siswa.
 *
 * Jaminan utama:
 * 1. Paling banyak satu request berstatus 'pending' per siswa pada satu waktu
 *    (klik berulang oleh siswa tidak pernah memicu push notifikasi berulang).
 * 2. Klaim penyelesaian bersifat atomic (SELECT ... FOR UPDATE). Begitu satu
 *    Admin/Guru menjawab (baik lewat popup notifikasi maupun lewat menu Suspend
 *    manual), statusnya langsung bukan 'pending' lagi sehingga:
 *    - Tidak ada push notifikasi yang masuk setelah dijawab.
 *    - Admin/Guru lain yang terlambat menekan tombol langsung ditandai INVALID.
 */
class StudentAccessRequestService
{
    public const TYPE_UNBAN         = 'unban';
    public const TYPE_RESET_SESSION = 'reset_session';

    public const STATUS_PENDING    = 'pending';
    public const STATUS_APPROVED   = 'approved';
    public const STATUS_REJECTED   = 'rejected';
    public const STATUS_SUPERSEDED = 'superseded';

    /**
     * Terjemahkan kode pelanggaran teknis ke Bahasa Indonesia yang jelas bagi Pengawas/Guru/Admin.
     */
    public static function translateViolation(?string $rawDescription, ?string $action = null, string $requestType = self::TYPE_UNBAN): string
    {
        if ($requestType === self::TYPE_RESET_SESSION && empty($rawDescription)) {
            return 'Sesi login masih aktif / menyangkut di perangkat lain';
        }

        $desc = trim((string) $rawDescription);
        if ($desc === '') {
            return $action === 'login_locked'
                ? 'Terkunci karena percobaan login gagal berulang'
                : 'Akun / sesi ujian terkunci oleh sistem keamanan';
        }

        $codeMap = [
            'tab_switch'        => 'Pindah Tab / Aplikasi Lain',
            'visibility_change' => 'Keluar dari halaman ujian / pindah aplikasi (visibility_change)',
            'blur'              => 'Layar ujian kehilangan fokus / membuka jendela lain (blur)',
            'fullscreen_exit'   => 'Keluar dari mode layar penuh (fullscreen_exit)',
            'devtools'          => 'Membuka inspeksi elemen browser (devtools)',
            'context_menu'      => 'Membuka menu klik kanan (context_menu)',
            'copy_paste'        => 'Menyalin atau menempel teks (copy_paste)',
            'clipboard'         => 'Aktivitas papan klip (clipboard)',
            'multi_tab'         => 'Membuka lebih dari satu tab ujian (multi_tab)',
            'modified_browser'  => 'Menggunakan browser yang dimodifikasi',
            'proctor_eject'     => 'Dikeluarkan langsung oleh pengawas ujian',
            'proctor_lock'      => 'Akun dikunci oleh pengawas / administrator',
        ];

        // Ekstrak kode pelanggaran dari pola log standar ExamService:
        // "AUTO-BAN: System reported 2 strikes (violation: visibility_change)"
        // atau "WARNING: blur (Strike: 1/2)" atau "AUTO-SUBMIT: visibility_change"
        if (preg_match('/violation:\s*([a-zA-Z0-9_\-]+)/i', $desc, $m)) {
            $code = strtolower($m[1]);
            return $codeMap[$code] ?? ("Pelanggaran ujian ({$m[1]})");
        }
        if (preg_match('/^(?:WARNING|AUTO-SUBMIT):\s*([a-zA-Z0-9_\-]+)/i', $desc, $m)) {
            $code = strtolower($m[1]);
            return $codeMap[$code] ?? ("Pelanggaran ujian ({$m[1]})");
        }

        foreach ($codeMap as $key => $label) {
            if (stripos($desc, $key) !== false) {
                return $label;
            }
        }

        return mb_substr($desc, 0, 180);
    }

    /**
     * Kumpulkan konteks strike dan pelanggaran terakhir siswa dari database.
     *
     * @return array{attempt_id:?int, test_id:?int, test_name:string, strike_count:int, max_strikes:int, last_violation:string}
     */
    public function inspectStudentViolationContext(int $userId, string $requestType): array
    {
        $db           = \Config\Database::connect();
        $settingModel = new SettingModel();
        $maxStrikes   = max(1, min(255, (int) $settingModel->getValue('max_cheat_strikes', 2)));

        // Cari attempt terbaru yang sedang berjalan / dijeda (status 1 atau 2) atau baru selesai
        $attempt = $db->table('test_attempts ta')
            ->select('ta.id, ta.test_id, ta.status, ta.cheat_strikes, t.name as test_name')
            ->join('tests t', 't.id = ta.test_id', 'left')
            ->where('ta.user_id', $userId)
            ->orderBy('FIELD(ta.status, 2, 1, 0, 3, 4)', '', false)
            ->orderBy('ta.id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $attemptId   = $attempt ? (int) $attempt['id'] : null;
        $testId      = $attempt ? (int) $attempt['test_id'] : null;
        $testName    = $attempt && !empty($attempt['test_name']) ? (string) $attempt['test_name'] : '-';
        $strikeCount = $attempt ? (int) ($attempt['cheat_strikes'] ?? 0) : 0;

        if ($requestType === self::TYPE_RESET_SESSION) {
            return [
                'attempt_id'     => $attemptId,
                'test_id'        => $testId,
                'test_name'      => $testName,
                'strike_count'   => $strikeCount,
                'max_strikes'    => $maxStrikes,
                'last_violation' => 'Sesi login masih terkunci / aktif di perangkat sebelumnya (Multi-Login Lock)',
            ];
        }

        // Cari catatan pelanggaran terakhir siswa di activity_logs
        $lastLog = $db->table('activity_logs')
            ->select('action, description, created_at')
            ->where('user_id', $userId)
            ->whereIn('action', ['exam_locked', 'exam_suspended', 'exam_auto_submit', 'login_locked', 'cheat_violation'])
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        // Cek juga apakah terakhir dikeluarkan pengawas di exam_kiosk_events
        $lastEject = $db->table('exam_kiosk_events')
            ->select('event_type, event_details, created_at')
            ->where('student_id', $userId)
            ->where('event_type', 'proctor_eject')
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $lastViolation = 'Akun / sesi ujian terkunci oleh sistem keamanan';
        if ($lastEject && (!$lastLog || strtotime((string) $lastEject['created_at']) >= strtotime((string) $lastLog['created_at']))) {
            $details = json_decode((string) ($lastEject['event_details'] ?? '{}'), true);
            $reason  = is_array($details) && !empty($details['reason']) ? (string) $details['reason'] : 'Dikeluarkan oleh pengawas';
            $lastViolation = 'Dikeluarkan pengawas: ' . $reason;
        } elseif ($lastLog) {
            $lastViolation = self::translateViolation((string) ($lastLog['description'] ?? ''), (string) ($lastLog['action'] ?? ''), $requestType);
        }

        return [
            'attempt_id'     => $attemptId,
            'test_id'        => $testId,
            'test_name'      => $testName,
            'strike_count'   => $strikeCount,
            'max_strikes'    => $maxStrikes,
            'last_violation' => mb_substr($lastViolation, 0, 250),
        ];
    }

    /**
     * Buat request baru atau kembalikan request pending yang sudah ada (tanpa memicu push notif ulang).
     */
    public function submitOrGetPending(object $user, string $requestType, ?string $studentNote = null): array
    {
        $db     = \Config\Database::connect();
        $userId = (int) $user->id;
        $requestType = in_array($requestType, [self::TYPE_UNBAN, self::TYPE_RESET_SESSION], true)
            ? $requestType
            : self::TYPE_UNBAN;

        $db->transBegin();
        try {
            $existing = $db->query(
                "SELECT * FROM student_access_requests WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1 FOR UPDATE",
                [$userId]
            )->getRowArray();

            if ($existing) {
                $db->transCommit();
                return [
                    'ok'      => true,
                    'is_new'  => false,
                    'request' => $this->formatRequestRow($existing, $user),
                    'message' => 'Permintaan Anda sudah dikirim sebelumnya dan sedang menunggu persetujuan Pengawas / Admin.',
                ];
            }

            $context = $this->inspectStudentViolationContext($userId, $requestType);
            $now     = date('Y-m-d H:i:s');

            $insertData = [
                'user_id'         => $userId,
                'attempt_id'      => $context['attempt_id'],
                'test_id'         => $context['test_id'],
                'request_type'    => $requestType,
                'strike_count'    => $context['strike_count'],
                'max_strikes'     => $context['max_strikes'],
                'last_violation'  => $context['last_violation'],
                'student_note'    => $studentNote !== null && trim($studentNote) !== '' ? mb_substr(trim($studentNote), 0, 250) : null,
                'status'          => self::STATUS_PENDING,
                'created_at'      => $now,
            ];

            $db->table('student_access_requests')->insert($insertData);
            $newId = (int) $db->insertID();
            $insertData['id']        = $newId;
            $insertData['test_name'] = $context['test_name'];

            if ($db->transStatus() === false) {
                $db->transRollback();
                return [
                    'ok'      => false,
                    'is_new'  => false,
                    'message' => 'Gagal menyimpan permintaan. Silakan coba lagi.',
                ];
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', '[StudentAccessRequestService] submitOrGetPending gagal: ' . $e->getMessage());
            return [
                'ok'      => false,
                'is_new'  => false,
                'message' => 'Terjadi kesalahan saat mengirim permintaan.',
            ];
        }

        $formatted = $this->formatRequestRow($insertData, $user, $context['test_name']);

        // Broadcast real-time SEKALI saja saat request baru dibuat ke seluruh room pengawas/admin
        $this->publishRealtimeAlert([
            'report_kind'      => 'student_access_request',
            'id'               => 'req_' . $formatted['id'],
            'request_id'       => $formatted['id'],
            'student_id'       => $formatted['user_id'],
            'student_username' => $formatted['student_username'],
            'student_name'     => $formatted['student_name'],
            'request_type'     => $formatted['request_type'],
            'exam_test_id'     => $formatted['test_id'],
            'test_name'        => $formatted['test_name'],
            'strike_count'     => $formatted['strike_count'],
            'max_strikes'      => $formatted['max_strikes'],
            'last_violation'   => $formatted['last_violation'],
            'student_note'     => $formatted['student_note'],
            'created_at'       => $formatted['created_at'],
        ], $formatted['test_id']);

        return [
            'ok'      => true,
            'is_new'  => true,
            'request' => $formatted,
            'message' => 'Permintaan berhasil dikirim ke Pengawas & Admin. Mohon tunggu persetujuan.',
        ];
    }

    /**
     * Klaim dan selesaikan request secara atomic (SELECT ... FOR UPDATE).
     * Jika sudah diselesaikan oleh Admin/Guru lain (atau di-release manual),
     * langsung mengembalikan status 'invalidated'.
     */
    public function claimRequestForResolution(int $requestId, string $decision, int $actorId, string $actorName): array
    {
        $db  = \Config\Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transBegin();
        try {
            $row = $db->query(
                "SELECT * FROM student_access_requests WHERE id = ? FOR UPDATE",
                [$requestId]
            )->getRowArray();

            if (!$row) {
                $db->transRollback();
                return [
                    'ok'      => false,
                    'status'  => 'not_found',
                    'message' => 'Permintaan tidak ditemukan.',
                ];
            }

            if ($row['status'] !== self::STATUS_PENDING) {
                $db->transRollback();
                $handler = !empty($row['resolved_by_name']) ? $row['resolved_by_name'] : 'Admin/Guru lain';
                $timeStr = !empty($row['resolved_at']) ? date('H:i:s', strtotime((string) $row['resolved_at'])) : '';
                return [
                    'ok'               => false,
                    'status'           => 'invalidated',
                    'request_id'       => (int) $row['id'],
                    'resolved_status'  => (string) $row['status'],
                    'resolved_by_name' => $handler,
                    'resolved_action'  => (string) ($row['resolved_action'] ?? $row['status']),
                    'resolved_at'      => (string) ($row['resolved_at'] ?? ''),
                    'message'          => "TIDAK VALID: Permintaan ini sudah ditangani terlebih dahulu oleh {$handler}" . ($timeStr ? " pada pukul {$timeStr}" : '') . '.',
                ];
            }

            $newStatus = ($decision === 'reject') ? self::STATUS_REJECTED : self::STATUS_APPROVED;

            // Tandai request ini (dan seluruh request pending milik user_id yang sama) sebagai selesai
            $db->table('student_access_requests')
                ->where('user_id', (int) $row['user_id'])
                ->where('status', self::STATUS_PENDING)
                ->update([
                    'status'           => $newStatus,
                    'resolved_action'  => $decision,
                    'resolved_by'      => $actorId,
                    'resolved_by_name' => $actorName,
                    'resolved_at'      => $now,
                ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return [
                    'ok'      => false,
                    'status'  => 'error',
                    'message' => 'Gagal memperbarui status permintaan.',
                ];
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', '[StudentAccessRequestService] claimRequestForResolution gagal: ' . $e->getMessage());
            return [
                'ok'      => false,
                'status'  => 'error',
                'message' => 'Terjadi kesalahan saat memproses permintaan.',
            ];
        }

        $row['status']           = $newStatus;
        $row['resolved_action']  = $decision;
        $row['resolved_by']      = $actorId;
        $row['resolved_by_name'] = $actorName;
        $row['resolved_at']      = $now;

        // Broadcast sinyal pembatalan/penyelesaian agar popup di layar Admin/Guru lain langsung ditandai invalid
        $this->publishRealtimeAlert([
            'report_kind'      => 'student_request_resolved',
            'request_id'       => (int) $row['id'],
            'student_id'       => (int) $row['user_id'],
            'status'           => $newStatus,
            'resolved_action'  => $decision,
            'resolved_by_name' => $actorName,
            'resolved_at'      => $now,
        ], isset($row['test_id']) ? (int) $row['test_id'] : null);

        return [
            'ok'      => true,
            'status'  => 'claimed',
            'request' => $row,
        ];
    }

    /**
     * Tandai semua request 'pending' milik daftar siswa sebagai 'superseded'
     * ketika Admin/Guru melakukan Release, Reset Sesi, atau Reset Strike secara manual dari halaman Keamanan.
     */
    public function supersedePendingForUsers(array $userIds, int $actorId, string $actorName, string $resolvedAction): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if (empty($cleanIds)) {
            return 0;
        }

        $db  = \Config\Database::connect();
        $now = date('Y-m-d H:i:s');

        try {
            $pendingRows = $db->table('student_access_requests')
                ->select('id, user_id, test_id')
                ->whereIn('user_id', $cleanIds)
                ->where('status', self::STATUS_PENDING)
                ->get()
                ->getResultArray();

            if (empty($pendingRows)) {
                return 0;
            }

            $db->table('student_access_requests')
                ->whereIn('user_id', $cleanIds)
                ->where('status', self::STATUS_PENDING)
                ->update([
                    'status'           => self::STATUS_SUPERSEDED,
                    'resolved_action'  => $resolvedAction,
                    'resolved_by'      => $actorId,
                    'resolved_by_name' => $actorName,
                    'resolved_at'      => $now,
                ]);

            foreach ($pendingRows as $pRow) {
                $this->publishRealtimeAlert([
                    'report_kind'      => 'student_request_resolved',
                    'request_id'       => (int) $pRow['id'],
                    'student_id'       => (int) $pRow['user_id'],
                    'status'           => self::STATUS_SUPERSEDED,
                    'resolved_action'  => $resolvedAction,
                    'resolved_by_name' => $actorName,
                    'resolved_at'      => $now,
                ], !empty($pRow['test_id']) ? (int) $pRow['test_id'] : null);
            }

            return count($pendingRows);
        } catch (\Throwable $e) {
            log_message('error', '[StudentAccessRequestService] supersedePendingForUsers gagal: ' . $e->getMessage());
            return 0;
        }
    }

    private function formatRequestRow(array $row, object $user, ?string $testName = null): array
    {
        if ($testName === null && !empty($row['test_id'])) {
            $db = \Config\Database::connect();
            $t  = $db->table('tests')->select('name')->where('id', (int) $row['test_id'])->get()->getRowArray();
            $testName = $t['name'] ?? '-';
        }

        return [
            'id'               => (int) ($row['id'] ?? 0),
            'user_id'          => (int) ($row['user_id'] ?? $user->id),
            'student_username' => (string) ($user->username ?? ''),
            'student_name'     => trim(((string) ($user->firstname ?? '')) . ' ' . ((string) ($user->lastname ?? ''))),
            'attempt_id'       => !empty($row['attempt_id']) ? (int) $row['attempt_id'] : null,
            'test_id'          => !empty($row['test_id']) ? (int) $row['test_id'] : null,
            'test_name'        => $testName ?: '-',
            'request_type'     => (string) ($row['request_type'] ?? self::TYPE_UNBAN),
            'strike_count'     => (int) ($row['strike_count'] ?? 0),
            'max_strikes'      => (int) ($row['max_strikes'] ?? 2),
            'last_violation'   => (string) ($row['last_violation'] ?? '-'),
            'student_note'     => (string) ($row['student_note'] ?? ''),
            'status'           => (string) ($row['status'] ?? self::STATUS_PENDING),
            'created_at'       => (string) ($row['created_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function publishRealtimeAlert(array $payload, ?int $testId = null): void
    {
        try {
            $payload['exam_test_id'] = $testId ? (int) $testId : 0;
            unset($payload['test_id']);

            $redis = RedisClient::getInstance();
            if ($redis) {
                // test_id = 0 agar WebSocketServerHandler mem-broadcast ke seluruh ruang proctor aktif
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_report_alert',
                    'test_id' => 0,
                    'data'    => $payload,
                ], JSON_UNESCAPED_UNICODE));
            }
        } catch (\Throwable $e) {
            log_message('warning', '[StudentAccessRequestService] publishRealtimeAlert gagal: ' . $e->getMessage());
        }
    }
}
