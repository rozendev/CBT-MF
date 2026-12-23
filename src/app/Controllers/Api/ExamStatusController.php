<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;

/** Read-only fallback for exam events; never flushes or loads answers. */
final class ExamStatusController extends BaseController
{
    public function show(int $attemptId)
    {
        $this->response->setHeader('Cache-Control', 'private, no-store');
        $userId         = (int) session('user_id');
        $sessionCredVer = \App\Libraries\SessionInvalidation::normalizeVersion(session('cred_version'));
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!$userId) {
            return $this->protoError(['status' => 'error'], 401);
        }
        // One indexed snapshot, scoped in SQL to the authenticated owner. Read
        // fresh rows: proctor actions can update attempts without model callbacks.
        $row = db_connect()->table('test_attempts ta')
            ->select('ta.status, ta.started_at, t.id AS test_id, t.duration_minutes, t.end_time, t.exam_mode, t.static_page_path, u.is_active, u.cred_version, u.cred_grace_until')
            ->join('tests t', 't.id = ta.test_id')
            ->join('users u', 'u.id = ta.user_id')
            ->where('ta.id', $attemptId)->where('ta.user_id', $userId)
            ->where('u.deleted_at', null)->where('t.deleted_at', null)
            ->get()->getRow();
        if (!$row) {
            return $this->protoError(['status' => 'error'], 404);
        }
        if (!(int) $row->is_active) {
            return $this->protoResponse('ExamStatusResponse', [
                'status'               => 'ban',
                'attempt_id'           => $attemptId,
                'access_request_token' => \App\Libraries\StudentAccessRequestService::issueAccessRequestToken($userId, $attemptId, (int) $row->test_id),
                'message'              => 'Akun Anda telah dinonaktifkan. Hubungi pengawas.',
            ]);
        }
        if (in_array((int) $row->status, \App\Libraries\AttemptStatus::pausedOrLockedRawValues(), true)) {
            return $this->protoResponse('ExamStatusResponse', [
                'status'               => 'ejected',
                'attempt_id'           => $attemptId,
                'access_request_token' => \App\Libraries\StudentAccessRequestService::issueAccessRequestToken($userId, $attemptId, (int) $row->test_id),
                'message'              => \App\Libraries\ProctorAction::STUDENT_MESSAGE,
            ]);
        }
        if (\App\Libraries\AttemptStatus::fromRaw($row->status) === \App\Libraries\AttemptStatus::COMPLETED) {
            return $this->protoResponse('ExamStatusResponse', ['status' => 'finished', 'message' => 'Ujian Anda telah diselesaikan.']);
        }
        $started      = $row->started_at ? strtotime($row->started_at) : false;
        $attemptEndTs = ($started !== false && (int) $row->duration_minutes > 0)
            ? ($started + (int) $row->duration_minutes * 60)
            : null;
        $rawTestEnd   = !empty($row->end_time) ? strtotime((string) $row->end_time) : false;
        $testEndTs    = ($rawTestEnd !== false && $rawTestEnd > 0) ? $rawTestEnd : null;
        if ($attemptEndTs !== null && $testEndTs !== null) {
            $effectiveEndTs = min($attemptEndTs, $testEndTs);
        } else {
            $effectiveEndTs = $attemptEndTs ?? $testEndTs;
        }
        $nowMs = (int) round(microtime(true) * 1000);

        $credGraceUntilMs = null;
        $resolvedAuth     = \App\Libraries\UserAuthState::resolve($userId);
        $rowCredVer       = \App\Libraries\SessionInvalidation::normalizeVersion(
            $resolvedAuth['cred_version'] ?? $row->cred_version ?? 1
        );
        $graceTs = $resolvedAuth['cred_grace_until_ts'] ?? (!empty($row->cred_grace_until) ? strtotime((string) $row->cred_grace_until) : null);
        if ($rowCredVer > $sessionCredVer && is_int($graceTs) && $graceTs > 0) {
            $credGraceUntilMs = $graceTs * 1000;
        }

        return $this->protoResponse('ExamStatusResponse', [
            'status'              => 'success',
            'test_id'             => (int) $row->test_id,
            'duration_minutes'    => (int) $row->duration_minutes,
            'end_time_ms'         => $effectiveEndTs !== null ? ($effectiveEndTs * 1000) : null,
            'server_time_ms'      => $nowMs,
            'exam_mode'           => $row->exam_mode,
            'static_page_path'    => $row->static_page_path,
            'cred_grace_until_ms' => $credGraceUntilMs,
        ]);
    }
}
