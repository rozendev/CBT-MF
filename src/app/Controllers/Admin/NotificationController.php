<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\RolePolicy;
use App\Libraries\StudentAccessRequestService;
use App\Models\ActivityLogModel;

class NotificationController extends BaseController
{
    /**
     * Returns proctor report notifications and pending student access requests.
     * Used by admin & guru layout polling to show real-time alerts.
     *
     * JAMINAN ANTI-SPAM:
     * Hanya student_access_requests berstatus 'pending' yang dikembalikan di `access_requests`.
     * Begitu dijawab oleh salah satu Admin/Guru (atau di-release manual di halaman Suspend),
     * status berubah menjadi 'approved'/'rejected'/'superseded' dan TIDAK AKAN PERNAH dikirim lagi.
     */
    public function proctorReports()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error']);
        }

        $role = (string) (session('role') ?? '');
        if (!RolePolicy::canReceiveAccessRequests($role)) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'error',
                'message' => 'Peran tidak memiliki akses notifikasi ini.',
            ]);
        }

        $afterId = (int) ($this->request->getGet('after_id') ?? 0);
        $since   = trim((string) ($this->request->getGet('since') ?? ''));
        if ($since === '') {
            $since = date('Y-m-d H:i:s', strtotime('-30 seconds'));
        }

        $isOwnerScoped = RolePolicy::isTestOwnerScoped($role);

        $db      = \Config\Database::connect();
        $builder = $db->table('activity_logs')
            ->select('activity_logs.*, users.username as proctor_username, users.firstname as proctor_firstname')
            ->join('users', 'users.id = activity_logs.user_id', 'left')
            ->where('activity_logs.action', 'proctor_report');

        if ($afterId > 0) {
            $builder->where('activity_logs.id >', $afterId);
        } else {
            $builder->where('activity_logs.created_at >', $since);
        }

        if ($isOwnerScoped) {
            $builder->join('tests', 'tests.id = activity_logs.entity_id AND tests.deleted_at IS NULL')
                ->where('tests.user_id', $this->actorUserId());
        }

        $reports = $builder->orderBy('activity_logs.id', 'ASC')
            ->get()
            ->getResultArray();

        $parsed       = [];
        $lastReportId = $afterId;
        foreach ($reports as $report) {
            $id           = (int) ($report['id'] ?? 0);
            $lastReportId = max($lastReportId, $id);
            $detail       = json_decode($report['description'] ?? '{}', true);
            $parsed[]     = [
                'id'               => $id,
                'actor_id'         => isset($report['user_id']) ? (int) $report['user_id'] : null,
                'proctor_name'     => $detail['proctor_name'] ?? $report['proctor_firstname'] ?? 'Unknown',
                'student_id'       => isset($detail['student_id']) ? (int) $detail['student_id'] : null,
                'student_username' => $detail['student_username'] ?? 'Siswa',
                'suggested_action' => $detail['suggested_action'] ?? 'ban',
                'reason'           => $detail['reason'] ?? '',
                'created_at'       => $report['created_at'],
                'test_id'          => isset($report['entity_id']) ? (int) $report['entity_id'] : null,
            ];
        }

        $accessRequests   = [];
        $resolvedRequests = [];

        try {
            $nowDb      = date('Y-m-d H:i:s');
            $expiredAt  = date('Y-m-d H:i:s', strtotime('-2 hours'));
            $db->table('student_access_requests')
                ->where('status', StudentAccessRequestService::STATUS_PENDING)
                ->where('created_at <', $expiredAt)
                ->update([
                    'status'          => StudentAccessRequestService::STATUS_EXPIRED,
                    'resolved_action' => 'ttl_expired',
                    'resolved_at'     => $nowDb,
                ]);

            $pendingQuery = $db->table('student_access_requests sar')
                ->select('sar.*, u.username as student_username, u.firstname, u.lastname, t.name as test_name')
                ->join('users u', 'u.id = sar.user_id', 'inner')
                ->join('tests t', 't.id = sar.test_id', 'left')
                ->where('sar.status', StudentAccessRequestService::STATUS_PENDING)
                ->where('sar.created_at >=', $expiredAt);

            if ($isOwnerScoped) {
                $pendingQuery->where('t.deleted_at IS NULL', null, false)
                    ->where('t.user_id', $this->actorUserId());
            }

            $pendingRows = $pendingQuery
                ->orderBy('sar.created_at', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($pendingRows as $row) {
                $fullName = trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
                $accessRequests[] = [
                    'id'               => 'req_' . $row['id'],
                    'request_id'       => (int) $row['id'],
                    'student_id'       => (int) $row['user_id'],
                    'student_username' => (string) ($row['student_username'] ?? 'Siswa'),
                    'student_name'     => $fullName !== '' ? $fullName : (string) ($row['student_username'] ?? 'Siswa'),
                    'request_type'     => (string) $row['request_type'],
                    'exam_test_id'     => !empty($row['test_id']) ? (int) $row['test_id'] : null,
                    'test_name'        => (string) ($row['test_name'] ?? '-'),
                    'strike_count'     => (int) ($row['strike_count'] ?? 0),
                    'max_strikes'      => (int) ($row['max_strikes'] ?? 2),
                    'last_violation'   => (string) ($row['last_violation'] ?? '-'),
                    'student_note'     => (string) ($row['student_note'] ?? ''),
                    'created_at'       => (string) $row['created_at'],
                ];
            }

            $resolvedQuery = $db->table('student_access_requests sar')
                ->select('sar.id, sar.user_id, sar.status, sar.resolved_action, sar.resolved_by_name, sar.resolved_at')
                ->where('sar.status !=', StudentAccessRequestService::STATUS_PENDING)
                ->where('sar.resolved_at >=', date('Y-m-d H:i:s', strtotime('-10 minutes')));

            if ($isOwnerScoped) {
                $resolvedQuery->join('tests t', 't.id = sar.test_id AND t.deleted_at IS NULL', 'inner')
                    ->where('t.user_id', $this->actorUserId());
            }

            $recentResolved = $resolvedQuery
                ->orderBy('sar.resolved_at', 'DESC')
                ->get()
                ->getResultArray();

            foreach ($recentResolved as $rRow) {
                $resolvedRequests[] = [
                    'request_id'       => (int) $rRow['id'],
                    'student_id'       => (int) $rRow['user_id'],
                    'status'           => (string) $rRow['status'],
                    'resolved_action'  => (string) ($rRow['resolved_action'] ?? ''),
                    'resolved_by_name' => (string) ($rRow['resolved_by_name'] ?? 'Admin/Guru lain'),
                    'resolved_at'      => (string) ($rRow['resolved_at'] ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            log_message('warning', '[NotificationController] Query student_access_requests gagal: ' . $e->getMessage());
        }

        return $this->response->setJSON([
            'status'            => 'success',
            'reports'           => $parsed,
            'last_report_id'    => $lastReportId,
            'access_requests'   => $accessRequests,
            'resolved_requests' => $resolvedRequests,
            'server_time'       => date('Y-m-d H:i:s'),
        ]);
    }

    private function safeCsrfHash(): string
    {
        try {
            return csrf_hash();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Menjawab / mengeksekusi permintaan Unban atau Reset Sesi dari siswa secara atomik.
     * Jika sudah dijawab oleh Admin/Guru lain (atau sudah di-release dari halaman Keamanan),
     * mengembalikan HTTP 409 dengan status 'invalidated'.
     */
    public function resolveRequest()
    {
        $requestId = (int) $this->request->getPost('request_id');
        $decision  = trim((string) $this->request->getPost('decision'));

        $allowedDecisions = ['approve_unban', 'approve_reset_session', 'reject'];
        if ($requestId <= 0 || !in_array($decision, $allowedDecisions, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => 'Parameter permintaan tidak valid.',
                'csrf_hash' => $this->safeCsrfHash(),
            ]);
        }

        if ($this->isGuruRole()) {
            $ownedCheck = \Config\Database::connect()->table('student_access_requests sar')
                ->select('sar.id, t.user_id as owner_id')
                ->join('tests t', 't.id = sar.test_id AND t.deleted_at IS NULL', 'left')
                ->where('sar.id', $requestId)
                ->get()
                ->getRowArray();

            if (!$ownedCheck) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Permintaan tidak ditemukan.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }

            if (!$this->canAccessOwnedResource($ownedCheck['owner_id'] ?? null)) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'    => 'error',
                    'message'   => 'Anda tidak berwenang memproses permintaan siswa di luar ujian milik Anda.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }
        }

        $actorId   = (int) session('user_id');
        $actorName = trim((string) (session('fullname') ?: session('username') ?: 'Admin/Guru'));

        $suspendCtrl = new SuspendController();
        $executor    = static function (array $row) use ($decision, $suspendCtrl): bool {
            $targetStudentId = (int) ($row['user_id'] ?? 0);
            if ($targetStudentId <= 0) {
                return false;
            }
            if ($decision === 'approve_unban') {
                return $suspendCtrl->executeReleaseForUser($targetStudentId, false);
            }
            if ($decision === 'approve_reset_session') {
                return $suspendCtrl->executeResetLoginForUser($targetStudentId, false);
            }
            return true;
        };

        $service = new StudentAccessRequestService();
        $claim   = $service->claimRequestForResolution($requestId, $decision, $actorId, $actorName, $executor);

        if (empty($claim['ok'])) {
            $claimStatus = (string) ($claim['status'] ?? '');
            if ($claimStatus === 'invalidated') {
                return $this->response->setStatusCode(409)->setJSON([
                    'status'           => 'invalidated',
                    'message'          => $claim['message'],
                    'resolved_status'  => $claim['resolved_status'] ?? 'resolved',
                    'resolved_action'  => $claim['resolved_action'] ?? '',
                    'resolved_by_name' => $claim['resolved_by_name'] ?? 'Admin/Guru lain',
                    'resolved_at'      => $claim['resolved_at'] ?? null,
                    'csrf_hash'        => $this->safeCsrfHash(),
                ]);
            }

            if ($claimStatus === 'mismatch') {
                return $this->response->setStatusCode(422)->setJSON([
                    'status'    => 'error',
                    'message'   => $claim['message'] ?? 'Keputusan tidak sesuai dengan jenis permintaan.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }

            if ($claimStatus === 'exec_failed' || $claimStatus === 'error') {
                return $this->response->setStatusCode(500)->setJSON([
                    'status'    => 'error',
                    'message'   => $claim['message'] ?? 'Gagal mengeksekusi permintaan siswa.',
                    'csrf_hash' => $this->safeCsrfHash(),
                ]);
            }

            return $this->response->setStatusCode(404)->setJSON([
                'status'    => 'error',
                'message'   => $claim['message'] ?? 'Permintaan tidak ditemukan.',
                'csrf_hash' => $this->safeCsrfHash(),
            ]);
        }

        $reqRow    = $claim['request'];
        $studentId = (int) $reqRow['user_id'];

        try {
            (new ActivityLogModel())->log(
                'resolve_access_request',
                $actorId,
                'student_access_request',
                $requestId,
                json_encode([
                    'student_id'   => $studentId,
                    'request_type' => $reqRow['request_type'] ?? '',
                    'decision'     => $decision,
                    'actor_name'   => $actorName,
                ], JSON_UNESCAPED_UNICODE)
            );
        } catch (\Throwable $e) {
            log_message('warning', '[NotificationController] Audit log gagal: ' . $e->getMessage());
        }

        $msg = 'Permintaan siswa telah ditolak.';
        if ($decision === 'approve_unban') {
            $msg = 'Akun & sesi ujian siswa berhasil dibuka kembali (Release & Reset Strike).';
        } elseif ($decision === 'approve_reset_session') {
            $msg = 'Sesi login siswa berhasil di-reset. Siswa kini dapat login kembali.';
        }

        return $this->response->setJSON([
            'status'           => 'success',
            'decision'         => $decision,
            'request_id'       => $requestId,
            'student_id'       => $studentId,
            'resolved_by_name' => $actorName,
            'message'          => $msg,
            'csrf_hash'        => $this->safeCsrfHash(),
        ]);
    }
}
