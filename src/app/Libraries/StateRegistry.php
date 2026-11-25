<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Declarative machine-readable registry of Subproject-1 state machines.
 * Enables DX introspection (`php spark states:check`), CI contract checks, and AX queries.
 */
final class StateRegistry
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'attempt_lifecycle' => [
                'table'  => 'test_attempts',
                'column' => 'status',
                'states' => [
                    'created' => [
                        'code'        => 0,
                        'workable'    => true,
                        'terminal'    => false,
                        'description' => 'Attempt initialized before first autosave or take interaction.',
                    ],
                    'active' => [
                        'code'        => 1,
                        'workable'    => true,
                        'terminal'    => false,
                        'description' => 'Student actively taking the exam.',
                    ],
                    'paused' => [
                        'code'        => 2,
                        'workable'    => false,
                        'terminal'    => false,
                        'description' => 'Session-level pause (proctor_eject or device_ban_eject) preserving users.is_active=1.',
                    ],
                    'completed' => [
                        'code'        => 3,
                        'workable'    => false,
                        'terminal'    => true,
                        'description' => 'Submitted and scored attempt (manual_submit, auto_submit_cheat, or expiry_cron).',
                    ],
                    'locked' => [
                        'code'        => 4,
                        'workable'    => false,
                        'terminal'    => false,
                        'description' => 'Permanent/cheat/account lock (cheat_ban or account_ban) awaiting admin/guru release or expiry finalization.',
                    ],
                ],
                'pause_reasons'      => AttemptStatus::PAUSE_REASONS,
                'completion_reasons' => AttemptStatus::COMPLETION_REASONS,
                'transitions' => [
                    ['from' => 'created', 'to' => 'active',    'trigger' => 'student_take_or_autosave', 'actor' => 'student'],
                    ['from' => 'active',  'to' => 'paused',    'trigger' => 'proctor_eject_or_device_ban_eject', 'actor' => 'system_or_proctor'],
                    ['from' => 'created', 'to' => 'paused',    'trigger' => 'proctor_eject_or_device_ban_eject', 'actor' => 'system_or_proctor'],
                    ['from' => 'paused',    'to' => 'active',    'trigger' => 'proctor_release_or_strikes_reset',    'actor' => 'admin_or_guru'],
                    ['from' => 'paused',    'to' => 'active',    'trigger' => 'kiosk_live_resume_kiosk',             'actor' => 'admin'],
                    ['from' => 'locked',    'to' => 'active',    'trigger' => 'proctor_release_or_strikes_reset',    'actor' => 'admin_or_guru'],
                    ['from' => 'completed', 'to' => 'active',    'trigger' => 'extend_time_reopen_expiry_cron_only', 'actor' => 'admin_or_guru'],
                    ['from' => 'created', 'to' => 'completed', 'trigger' => 'manual_finish_or_cheat_autosubmit', 'actor' => 'student_or_system'],
                    ['from' => 'active',  'to' => 'completed', 'trigger' => 'finish_autosubmit_or_expiry_finalize', 'actor' => 'student_or_cron'],
                    ['from' => 'paused',  'to' => 'completed', 'trigger' => 'expiry_finalize_only', 'actor' => 'cron'],
                    ['from' => 'locked',  'to' => 'completed', 'trigger' => 'expiry_finalize_only', 'actor' => 'cron'],
                    ['from' => 'created', 'to' => 'locked',    'trigger' => 'cheat_ban_or_account_ban', 'actor' => 'system_or_admin'],
                    ['from' => 'active',  'to' => 'locked',    'trigger' => 'cheat_ban_or_account_ban', 'actor' => 'system_or_admin'],
                    ['from' => 'paused',  'to' => 'locked',    'trigger' => 'cheat_ban_or_account_ban', 'actor' => 'system_or_admin'],
                ],
                'paused_semantics' => [
                    'banned_locked'  => 'status=4 (or legacy status=2) AND users.is_active=0 (account_ban)',
                    'cheat_paused'   => 'status=4 (or legacy status=2) AND users.is_active=1 AND cheat_strikes>0 (cheat_ban)',
                    'proctor_paused' => 'status=2 AND users.is_active=1 AND pause_reason IN (proctor_eject, device_ban_eject)',
                ],
            ],
            'question_score_state' => [
                'table'  => 'test_logs',
                'column' => 'score + answer fields',
                'states' => [
                    'unanswered' => ['description' => 'No non-blank answer across types 1..5.'],
                    'pending'    => ['description' => 'Non-blank answer exists and score IS NULL (awaiting manual grading).'],
                    'correct'    => ['description' => 'score > 0.'],
                    'wrong'      => ['description' => 'Non-blank answer exists and score <= 0.'],
                ],
                'transitions' => [
                    ['from' => 'unanswered', 'to' => 'pending', 'trigger' => 'autosubmit_essay_or_unkeyed_type', 'actor' => 'scorer'],
                    ['from' => 'unanswered', 'to' => 'correct', 'trigger' => 'objective_grading_positive', 'actor' => 'scorer'],
                    ['from' => 'unanswered', 'to' => 'wrong',   'trigger' => 'objective_grading_zero', 'actor' => 'scorer'],
                    ['from' => 'pending',    'to' => 'correct', 'trigger' => 'manual_grade_positive', 'actor' => 'proctor'],
                    ['from' => 'pending',    'to' => 'wrong',   'trigger' => 'manual_grade_zero', 'actor' => 'proctor'],
                ],
            ],
            'test_visibility_policy' => [
                'table'    => 'tests + settings',
                'defaults' => [
                    'show_score_after_exam' => ExamVisibility::DEFAULT_SHOW_SCORE,
                    'show_correct_answers'  => ExamVisibility::DEFAULT_SHOW_CORRECT,
                    'allow_review'          => ExamVisibility::DEFAULT_ALLOW_REVIEW,
                ],
                'states' => [
                    'inherit_global' => ['db_value' => null],
                    'forced_hidden'  => ['db_value' => 0],
                    'forced_visible' => ['db_value' => 1],
                ],
                'transitions' => [
                    ['from' => 'inherit_global', 'to' => 'forced_hidden',  'trigger' => 'test_override_0', 'actor' => 'admin'],
                    ['from' => 'inherit_global', 'to' => 'forced_visible', 'trigger' => 'test_override_1', 'actor' => 'admin'],
                    ['from' => 'forced_hidden',  'to' => 'inherit_global', 'trigger' => 'test_reset_null', 'actor' => 'admin'],
                    ['from' => 'forced_visible', 'to' => 'inherit_global', 'trigger' => 'test_reset_null', 'actor' => 'admin'],
                ],
            ],
            'cheat_enforcement_mode' => [
                'table'  => 'tests',
                'states' => [
                    'disabled'     => ['priority' => 4, 'description' => 'anti_cheat_enabled=0 and auto_submit_on_cheat=0 -> action none'],
                    'auto_submit'  => ['priority' => 1, 'description' => 'auto_submit_on_cheat=1 -> scores and completes attempt without ban'],
                    'force_logout' => ['priority' => 2, 'description' => 'anti_cheat_enabled=1 and force_logout=1 -> immediate lock+ban'],
                    'strike_quota' => ['priority' => 3, 'description' => 'anti_cheat_enabled=1 -> suspend under max_violations, ban at limit'],
                ],
                'transitions' => [
                    ['from' => 'strike_quota', 'to' => 'auto_submit',  'trigger' => 'enable_auto_submit_on_cheat', 'actor' => 'admin'],
                    ['from' => 'auto_submit',  'to' => 'strike_quota', 'trigger' => 'disable_auto_submit_on_cheat', 'actor' => 'admin'],
                    ['from' => 'strike_quota', 'to' => 'force_logout', 'trigger' => 'enable_force_logout', 'actor' => 'admin'],
                    ['from' => 'force_logout', 'to' => 'strike_quota', 'trigger' => 'disable_force_logout', 'actor' => 'admin'],
                    ['from' => 'strike_quota', 'to' => 'disabled',     'trigger' => 'disable_anti_cheat', 'actor' => 'admin'],
                    ['from' => 'disabled',     'to' => 'strike_quota', 'trigger' => 'enable_anti_cheat', 'actor' => 'admin'],
                ],
            ],
            'environment_installer_gate' => [
                'table'       => '.env (CBT_ENV_DIR -> /var/www/cbt-config/.env -> src/.env)',
                'storage_truth' => 'EnvironmentGate::resolve()',
                'degraded_policy' => 'fail_closed',
                'states'      => [
                    EnvironmentGate::STATE_LOCKED_READY           => ['description' => 'Readable .env found with INSTALLER_LOCKED enabled; application boots normally.'],
                    EnvironmentGate::STATE_UNLOCKED_NEEDS_INSTALL => ['description' => 'Readable .env found without active INSTALLER_LOCKED; blocked at HTTP 503 installation gate.'],
                    EnvironmentGate::STATE_MISSING_OR_UNREADABLE  => ['description' => 'No readable .env along candidate chain; blocked at HTTP 503 installation gate.'],
                ],
                'transitions' => [
                    ['from' => EnvironmentGate::STATE_MISSING_OR_UNREADABLE,  'to' => EnvironmentGate::STATE_UNLOCKED_NEEDS_INSTALL, 'trigger' => 'env_file_created_or_synced', 'actor' => 'installer'],
                    ['from' => EnvironmentGate::STATE_UNLOCKED_NEEDS_INSTALL, 'to' => EnvironmentGate::STATE_LOCKED_READY,           'trigger' => 'installer_locked_and_synced', 'actor' => 'installer_cli'],
                    ['from' => EnvironmentGate::STATE_LOCKED_READY,           'to' => EnvironmentGate::STATE_MISSING_OR_UNREADABLE,  'to_note' => 'reset_install_or_permission_drift', 'trigger' => 'reset_install', 'actor' => 'admin_cli'],
                ],
            ],
            'kiosk_session_phase' => [
                'table'       => 'test_attempts + Redis (kiosk_live, kiosk_hb_ctx) + KioskManager.state',
                'storage_truth' => 'MariaDB test_attempts.status + KioskManager.state',
                'degraded_policy' => 'degraded_audited',
                'states'      => [
                    'inactive'             => ['description' => 'Outside kiosk session.'],
                    'lock_requested'       => ['description' => 'Native LockTask confirmation requested.'],
                    'in_exam_locked'       => ['description' => 'Attempt workable (0|1), heartbeat active writing kiosk_live via kiosk_hb_token (or legacy ws_student_token).'],
                    'paused'               => ['description' => 'Attempt PAUSED (2) or LOCKED (4) while account active; heartbeat returns 200 phase=paused and clears kiosk_live without 401 trap so unban/resume UI remains usable.'],
                    'post_submit_review'   => ['description' => 'Attempt COMPLETED (3) in Kiosk Bundle results/review; LockTask kept, heartbeat stopped/cleaned without 401 trap.'],
                    'lock_refused'         => ['description' => 'System screen-pin dialog refused before max attempts.'],
                    'blocked_unauthorized' => ['description' => 'Heartbeat rejected HTTP 401 (invalid token or inactive/deleted user).'],
                    'blocked_device_banned'=> ['description' => 'Device ID banned in kiosk_banned_devices (HTTP 403).'],
                    'failed'               => ['description' => 'Terminal kiosk setup/pin failure requiring proctor unlock.'],
                ],
                'transitions' => [
                    ['from' => 'inactive',           'to' => 'lock_requested',        'trigger' => 'comms_start_kiosk', 'actor' => 'student_app'],
                    ['from' => 'lock_requested',     'to' => 'in_exam_locked',        'trigger' => 'lock_task_confirmed', 'actor' => 'android_os'],
                    ['from' => 'lock_requested',     'to' => 'lock_refused',          'trigger' => 'lock_task_refused_retryable', 'actor' => 'student'],
                    ['from' => 'lock_requested',     'to' => 'failed',                'trigger' => 'lock_task_refused_final', 'actor' => 'student'],
                    ['from' => 'in_exam_locked',     'to' => 'paused',                'trigger' => 'proctor_eject_or_strike_lock', 'actor' => 'admin_or_system'],
                    ['from' => 'paused',             'to' => 'in_exam_locked',        'trigger' => 'resume_kiosk_or_unban_approved', 'actor' => 'admin'],
                    ['from' => 'paused',             'to' => 'blocked_device_banned', 'trigger' => 'heartbeat_403_device_banned', 'actor' => 'server'],
                    ['from' => 'paused',             'to' => 'blocked_unauthorized',  'trigger' => 'heartbeat_401_account_or_session_revoked', 'actor' => 'server'],
                    ['from' => 'in_exam_locked',     'to' => 'post_submit_review',    'trigger' => 'exam_submitted_or_heartbeat_phase_post_submit', 'actor' => 'student_or_server'],
                    ['from' => 'post_submit_review', 'to' => 'inactive',              'trigger' => 'can_exit_or_verify_exit_approved', 'actor' => 'student_or_proctor'],
                    ['from' => 'in_exam_locked',     'to' => 'blocked_unauthorized',  'trigger' => 'heartbeat_401', 'actor' => 'server'],
                    ['from' => 'in_exam_locked',     'to' => 'blocked_device_banned', 'trigger' => 'heartbeat_or_start_device_banned', 'actor' => 'server'],
                    ['from' => 'post_submit_review', 'to' => 'blocked_device_banned', 'trigger' => 'heartbeat_403_device_banned', 'actor' => 'server'],
                ],
            ],
            'answer_sync_finalization' => [
                'table'       => 'Redis exam_answers:{attemptId} + test_logs + test_log_answers + test_attempts',
                'storage_truth' => 'MariaDB test_attempts (post-commit) + Redis exam_answers (buffered)',
                'degraded_policy' => 'fail_closed',
                'states'      => [
                    'in_progress_buffered'  => ['description' => 'Active attempt buffering latest answers in Redis and periodic auto-sync.'],
                    'flushing_to_db'        => ['description' => 'ExamService::flushRedisAnswersToDb() copying Redis hash atomically into MariaDB.'],
                    'sync_pending_retry'    => ['description' => 'Redis/DB flush failed (HTTP 503); attempt kept uncompleted so student can retry without data loss.'],
                    'scoring_in_transaction'=> ['description' => 'ScoringEngine::calculateAndSaveScore() executing inside DB transaction.'],
                    'scoring_failed_retry'  => ['description' => 'Scoring transaction rolled back (HTTP 503); attempt remains pre-completion for safe retry.'],
                    'finalized_completed'   => ['description' => 'Attempt atomically committed with status=3 (COMPLETED) and computed score.'],
                ],
                'transitions' => [
                    ['from' => 'in_progress_buffered',   'to' => 'flushing_to_db',         'trigger' => 'finish_or_autosync_or_expire', 'actor' => 'student_or_cron'],
                    ['from' => 'flushing_to_db',         'to' => 'sync_pending_retry',     'trigger' => 'redis_or_db_flush_failed', 'actor' => 'system'],
                    ['from' => 'sync_pending_retry',     'to' => 'flushing_to_db',         'trigger' => 'student_retry_finish_or_cron', 'actor' => 'student_or_cron'],
                    ['from' => 'flushing_to_db',         'to' => 'scoring_in_transaction', 'trigger' => 'flush_succeeded', 'actor' => 'system'],
                    ['from' => 'scoring_in_transaction', 'to' => 'scoring_failed_retry',   'trigger' => 'scoring_tx_rolled_back', 'actor' => 'system'],
                    ['from' => 'scoring_failed_retry',   'to' => 'scoring_in_transaction', 'trigger' => 'student_retry_finish_or_cron', 'actor' => 'student_or_cron'],
                    ['from' => 'scoring_in_transaction', 'to' => 'finalized_completed',    'trigger' => 'scoring_tx_committed', 'actor' => 'system'],
                ],
            ],
            'proctor_role_policy' => [
                'table'           => 'users.role (App\\Libraries\\RolePolicy)',
                'storage_truth'   => 'RolePolicy::allDefinitions()',
                'degraded_policy' => 'fail_closed',
                'states'          => array_map(
                    static fn (array $caps): array => ['capabilities' => $caps],
                    RolePolicy::allDefinitions()
                ),
                'transitions'     => [],
            ],
            'proctor_connection_state' => [
                'table'           => 'proctor/live Alpine connectionState + WebSocketServerHandler::$pubSubHealthy',
                'storage_truth'   => 'WS handshake + heartbeat pubsub_healthy + HTTP /proctor/live/{id}/snapshot',
                'degraded_policy' => 'degraded_polling_fallback',
                'states'          => [
                    'connecting'       => ['description' => 'Attempting WebSocket handshake or reconnecting after disconnect.'],
                    'live_ws'          => ['description' => 'WebSocket authenticated and Redis Pub/Sub healthy.'],
                    'pubsub_degraded'  => ['description' => 'WebSocket connected but Redis Pub/Sub down; HTTP polling fallback active.'],
                    'polling_fallback' => ['description' => 'WebSocket/Redis unavailable; syncing snapshot & checking token recovery over HTTP.'],
                    'auth_required'    => ['description' => 'Proctor kicked/banned or HTTP 401/403 received; redirecting to login.'],
                ],
                'transitions'     => [
                    ['from' => 'connecting',       'to' => 'live_ws',          'trigger' => 'ws_connected_pubsub_healthy',    'actor' => 'ws_server'],
                    ['from' => 'connecting',       'to' => 'pubsub_degraded',  'trigger' => 'ws_connected_pubsub_unhealthy',  'actor' => 'ws_server'],
                    ['from' => 'connecting',       'to' => 'polling_fallback', 'trigger' => 'no_proctor_token_or_redis_down', 'actor' => 'server_or_client'],
                    ['from' => 'connecting',       'to' => 'auth_required',    'trigger' => 'unauth_close_limit_or_http_401', 'actor' => 'client'],
                    ['from' => 'live_ws',          'to' => 'pubsub_degraded',  'trigger' => 'pubsub_status_unhealthy',        'actor' => 'ws_server'],
                    ['from' => 'pubsub_degraded',  'to' => 'live_ws',          'trigger' => 'pubsub_status_recovered',        'actor' => 'ws_server'],
                    ['from' => 'live_ws',          'to' => 'connecting',       'trigger' => 'ws_closed_after_auth',           'actor' => 'network'],
                    ['from' => 'live_ws',          'to' => 'auth_required',    'trigger' => 'ws_kick_or_ban_or_http_401',     'actor' => 'server'],
                    ['from' => 'pubsub_degraded',  'to' => 'polling_fallback', 'trigger' => 'ws_closed_or_redis_down',        'actor' => 'network'],
                    ['from' => 'polling_fallback', 'to' => 'connecting',       'trigger' => 'snapshot_fresh_proctor_token',   'actor' => 'client'],
                    ['from' => 'polling_fallback', 'to' => 'auth_required',    'trigger' => 'snapshot_http_401_403',          'actor' => 'server'],
                ],
            ],
            'proctor_participant_presence' => [
                'table'           => 'Redis (ws_presence, kiosk_live, active_sessions) + users.last_active_at',
                'storage_truth'   => 'LiveController::buildParticipantsSnapshot()',
                'degraded_policy' => 'explicit_unknown_degraded',
                'states'          => [
                    'live_ws'          => ['description' => 'Student holds fresh WebSocket presence in ws_presence:{testId}.'],
                    'kiosk_only'       => ['description' => 'No WS presence, but native kiosk heartbeat kiosk_live is online/stale.'],
                    'http_recent'      => ['description' => 'Neither WS nor Kiosk recent, but active_sessions / last_active_at within 300s.'],
                    'offline'          => ['description' => 'Redis available and no active WS, kiosk, or HTTP signals.'],
                    'unknown_degraded' => ['description' => 'Redis unavailable; real-time presence cannot be verified reliably.'],
                ],
                'transitions'     => [
                    ['from' => 'offline',          'to' => 'live_ws',          'trigger' => 'student_ws_handshake',        'actor' => 'student'],
                    ['from' => 'http_recent',      'to' => 'live_ws',          'trigger' => 'student_ws_handshake',        'actor' => 'student'],
                    ['from' => 'kiosk_only',       'to' => 'live_ws',          'trigger' => 'student_ws_handshake',        'actor' => 'student'],
                    ['from' => 'live_ws',          'to' => 'kiosk_only',       'trigger' => 'ws_closed_kiosk_alive',       'actor' => 'network'],
                    ['from' => 'live_ws',          'to' => 'offline',          'trigger' => 'last_ws_tab_closed',          'actor' => 'network'],
                    ['from' => 'kiosk_only',       'to' => 'offline',          'trigger' => 'kiosk_heartbeat_expired',     'actor' => 'timer'],
                    ['from' => 'offline',          'to' => 'http_recent',      'trigger' => 'keep_alive_or_exam_api',      'actor' => 'student'],
                    ['from' => 'unknown_degraded', 'to' => 'offline',          'trigger' => 'redis_restored_no_signals',   'actor' => 'infra'],
                ],
            ],
            'proctor_report_lifecycle' => [
                'table'           => 'activity_logs (proctor_report) + Redis proctor_report_alert + sessionStorage cursor',
                'storage_truth'   => 'activity_logs PK id (with after_id cursor & rep_{id} dedup)',
                'degraded_policy' => 'http_poll_recovery',
                'states'          => [
                    'created_logged'      => ['description' => 'Report persisted in activity_logs with monotonic report_id.'],
                    'published_ws'        => ['description' => 'Report alert broadcast via Redis exam_events with report_id.'],
                    'delivered_to_admin'  => ['description' => 'Received once via WS or HTTP after_id poll and marked in seenReportIds.'],
                    'deferred_busy'       => ['description' => 'Queued while an unban/reset access-request modal is open so alert is not dropped.'],
                    'dismissed_or_opened' => ['description' => 'Admin dismissed alert or navigated to Suspend menu.'],
                ],
                'transitions'     => [
                    ['from' => 'created_logged',     'to' => 'published_ws',        'trigger' => 'redis_publish_ok',              'actor' => 'server'],
                    ['from' => 'published_ws',       'to' => 'delivered_to_admin',  'trigger' => 'ws_received_rep_id',            'actor' => 'client'],
                    ['from' => 'created_logged',     'to' => 'delivered_to_admin',  'trigger' => 'http_poll_after_id',            'actor' => 'client'],
                    ['from' => 'delivered_to_admin', 'to' => 'deferred_busy',       'trigger' => 'access_request_modal_open',     'actor' => 'client'],
                    ['from' => 'deferred_busy',      'to' => 'delivered_to_admin',  'trigger' => 'access_request_queue_drained',  'actor' => 'client'],
                    ['from' => 'delivered_to_admin', 'to' => 'dismissed_or_opened', 'trigger' => 'admin_action',                  'actor' => 'admin'],
                ],
            ],
            'kiosk_live_monitoring_state' => [
                'table'           => 'test_attempts + users + kiosk_banned_devices + Redis kiosk_live:{testId}:{userId}',
                'storage_truth'   => 'MariaDB test_attempts/users/kiosk_banned_devices (control plane) + Redis Hash kiosk_live (telemetry)',
                'degraded_policy' => 'explicit_redis_degraded_never_fake_offline',
                'actions'         => \App\Controllers\Admin\KioskLiveController::KIOSK_LIVE_ACTIONS,
                'states'          => [
                    'online'         => ['description' => 'Redis Hash kiosk_live ts age <= 75s.'],
                    'stale'          => ['description' => 'Redis Hash kiosk_live ts age > 75s (stale heartbeat).'],
                    'offline'        => ['description' => 'Redis healthy but no kiosk_live heartbeat recorded for participant.'],
                    'redis_degraded' => ['description' => 'Redis unavailable or threw while reading kiosk_live hash.'],
                ],
                'transitions'     => [
                    ['from' => 'offline',        'to' => 'online',         'trigger' => 'kiosk_heartbeat_received',    'actor' => 'kiosk_apk'],
                    ['from' => 'online',         'to' => 'stale',          'trigger' => 'heartbeat_age_gt_75s',        'actor' => 'timer'],
                    ['from' => 'stale',          'to' => 'online',         'trigger' => 'kiosk_heartbeat_received',    'actor' => 'kiosk_apk'],
                    ['from' => 'stale',          'to' => 'offline',        'trigger' => 'heartbeat_ttl_or_eject',      'actor' => 'system_or_admin'],
                    ['from' => 'online',         'to' => 'offline',        'trigger' => 'proctor_eject_or_ban_device', 'actor' => 'admin'],
                    ['from' => 'online',         'to' => 'redis_degraded', 'trigger' => 'redis_outage',                'actor' => 'infra'],
                    ['from' => 'redis_degraded', 'to' => 'offline',        'trigger' => 'redis_restored_no_heartbeat', 'actor' => 'infra'],
                ],
            ],
            'kiosk_presence_gate' => [
                'phases'          => [KioskPresence::PHASE_ENTRY, KioskPresence::PHASE_WORK],
                'storage_truth'   => 'Redis Hash kiosk_live (work phase) + Redis key kiosk_entry_grace (entry phase)',
                'degraded_policy' => 'explicit_redis_unavailable_reason_fail_open_work',
                'states'          => [
                    'not_required'           => ['description' => 'tests.require_kiosk != 1; gate bypassed.'],
                    'seb_verified'           => ['description' => 'Cryptographic ConfigKeyHash / Session verified for iOS/macOS SEB.'],
                    'iphone_safari_fallback' => ['description' => 'Explicitly allowed iPhone/iPad Safari fallback when enabled by admin.'],
                    'kiosk_startup_grace'    => ['description' => 'Within GRACE_SECONDS (120s) of attempt started_at.'],
                    'kiosk_entry_grace'      => ['description' => 'PHASE_ENTRY only: valid APK kiosk context or Redis entry grace window.'],
                    'kiosk_native'           => ['description' => 'Fresh Redis kiosk_live hash heartbeat (<= 75s).'],
                    'redis_unavailable'      => ['description' => 'Redis unreachable during check; fail-open with explicit reason.'],
                    'blocked'                => ['description' => 'Denied with explicit kiosk_reason (no_heartbeat, stale_heartbeat, no_attempt, seb_unverified, seb_config_mismatch, seb_required).'],
                ],
                'transitions'     => [
                    ['from' => 'kiosk_entry_grace',   'to' => 'kiosk_native',        'trigger' => 'first_kiosk_heartbeat_ok',  'actor' => 'kiosk_apk'],
                    ['from' => 'kiosk_startup_grace', 'to' => 'kiosk_native',        'trigger' => 'first_kiosk_heartbeat_ok',  'actor' => 'kiosk_apk'],
                    ['from' => 'kiosk_entry_grace',   'to' => 'blocked',             'trigger' => 'phase_work_no_heartbeat',   'actor' => 'server'],
                    ['from' => 'kiosk_native',        'to' => 'blocked',             'trigger' => 'heartbeat_missing_or_stale', 'actor' => 'server'],
                    ['from' => 'blocked',             'to' => 'kiosk_entry_grace',   'trigger' => 'resume_kiosk_or_reopen',    'actor' => 'admin'],
                    ['from' => 'blocked',             'to' => 'seb_verified',        'trigger' => 'seb_verify_self_heal',      'actor' => 'client_seb'],
                    ['from' => 'kiosk_native',        'to' => 'redis_unavailable',   'trigger' => 'redis_outage',              'actor' => 'infra'],
                    ['from' => 'not_required',        'to' => 'blocked',             'trigger' => 'require_kiosk_enabled',     'actor' => 'admin'],
                ],
            ],
            'seb_client_verification_state' => [
                'table'         => 'settings (seb_enabled, kiosk_exit_password) + Redis seb_verified:{userId} + session',
                'storage_truth' => 'SHA-256(url + SEB ConfigKey) verified against server ConfigKey derived from kiosk_exit_password',
                'states'        => [
                    'disabled'               => ['description' => 'seb_enabled != 1; SEB integration inactive.'],
                    'kiosk_native'           => ['description' => 'Request originates from Android CBT Kiosk APK context.'],
                    'seb_required'           => ['description' => 'iPhone/iPad Safari without SEB when Safari fallback disabled.'],
                    'seb_unverified'         => ['description' => 'SEB User-Agent present without valid ConfigKey session/header verification.'],
                    'seb_config_mismatch'    => ['description' => 'Client ConfigKey hash or stored config_key differs from active server ConfigKey (e.g. exit password rotated).'],
                    'seb_verified'           => ['description' => 'SEB ConfigKey hash matches active server ConfigKey.'],
                    'iphone_safari_fallback' => ['description' => 'iPhone/iPad Safari allowed when seb_allow_safari_fallback=1 or seb_enabled=0.'],
                    'non_ios_or_web'         => ['description' => 'Standard desktop/non-iOS browser outside APK/SEB.'],
                ],
                'transitions'   => [
                    ['from' => 'seb_required',        'to' => 'seb_verified',        'trigger' => 'open_in_seb_and_verify',       'actor' => 'student_seb'],
                    ['from' => 'seb_unverified',      'to' => 'seb_verified',        'trigger' => 'post_api_seb_verify_self_heal', 'actor' => 'client_seb'],
                    ['from' => 'seb_verified',        'to' => 'seb_config_mismatch', 'trigger' => 'exit_password_rotated',        'actor' => 'admin'],
                    ['from' => 'seb_config_mismatch', 'to' => 'seb_verified',        'trigger' => 'redownload_seb_config_verify', 'actor' => 'student_seb'],
                    ['from' => 'seb_required',        'to' => 'iphone_safari_fallback', 'trigger' => 'admin_enable_safari_fallback', 'actor' => 'admin'],
                    ['from' => 'disabled',            'to' => 'seb_required',        'trigger' => 'admin_enable_seb',             'actor' => 'admin'],
                ],
            ],
            'word_rich_content_state' => [
                'table'           => 'env CBT_WORD_RICH_CONTENT + runtime ext-dom + per-document RichContentState',
                'storage_truth'   => 'App\\Libraries\\WordImport\\RichContent\\RichContentState',
                'degraded_policy' => 'fail_closed',
                'states'          => [
                    \App\Libraries\WordImport\RichContent\RichContentState::STATE_READY => [
                        'description' => 'ext-dom available and CBT_WORD_RICH_CONTENT enabled; OMML equations convert to MathML Core and reference tables resolve colspan/rowspan.',
                    ],
                    \App\Libraries\WordImport\RichContent\RichContentState::STATE_DISABLED_BY_CONFIG => [
                        'description' => 'Operator set CBT_WORD_RICH_CONTENT=0; emergency kill-switch reverts extraction to legacy plain text and flat tables.',
                    ],
                    \App\Libraries\WordImport\RichContent\RichContentState::STATE_UNAVAILABLE_MISSING_EXT => [
                        'description' => 'ext-dom unavailable in PHP runtime; documents without <m:oMath> import normally while <m:oMath> fails closed via E011.',
                    ],
                    \App\Libraries\WordImport\RichContent\RichContentState::STATE_TRIPPED => [
                        'description' => 'Per-document circuit breaker opened after >= 3 equation failures; remaining <m:oMath> skip AST traversal and fail closed via E011 without CPU/RAM cascade.',
                    ],
                ],
                'transitions'     => [
                    ['from' => 'ready',   'to' => 'tripped',            'trigger' => 'consecutive_omml_failures_reached_threshold', 'actor' => 'word_importer'],
                    ['from' => 'tripped', 'to' => 'ready',              'trigger' => 'next_document_reset_circuit',                 'actor' => 'word_importer'],
                    ['from' => 'ready',   'to' => 'disabled_by_config', 'trigger' => 'env_cbt_word_rich_content_0',                 'actor' => 'admin_cli'],
                    ['from' => 'disabled_by_config', 'to' => 'ready',   'trigger' => 'env_cbt_word_rich_content_1',                 'actor' => 'admin_cli'],
                ],
            ],
        ];
    }

    /**
     * @return array{ok: bool, errors: list<string>}
     */
    public static function verifyConsistency(): array
    {
        $errors = [];
        $defs   = self::definitions();

        $expectedAttempts = AttemptStatus::valuesMap();
        $declaredAttempts = [];
        foreach ($defs['attempt_lifecycle']['states'] as $key => $meta) {
            $declaredAttempts[$key] = $meta['code'] ?? null;
        }
        if ($declaredAttempts !== $expectedAttempts) {
            $errors[] = 'attempt_lifecycle states diverge from AttemptStatus enum values';
        }
        if (($defs['attempt_lifecycle']['pause_reasons'] ?? null) !== AttemptStatus::PAUSE_REASONS) {
            $errors[] = 'attempt_lifecycle pause_reasons diverge from AttemptStatus::PAUSE_REASONS';
        }
        if (($defs['attempt_lifecycle']['completion_reasons'] ?? null) !== AttemptStatus::COMPLETION_REASONS) {
            $errors[] = 'attempt_lifecycle completion_reasons diverge from AttemptStatus::COMPLETION_REASONS';
        }

        $statusCodes = FrontendConfig::statusCodes();
        if (($statusCodes['created'] ?? null) !== AttemptStatus::CREATED->value) {
            $errors[] = 'FrontendConfig created status code diverges from AttemptStatus::CREATED';
        }
        if (($statusCodes['active'] ?? null) !== AttemptStatus::ACTIVE->value) {
            $errors[] = 'FrontendConfig active status code diverges from AttemptStatus::ACTIVE';
        }
        if (($statusCodes['paused'] ?? null) !== AttemptStatus::PAUSED->value) {
            $errors[] = 'FrontendConfig paused status code diverges from AttemptStatus::PAUSED';
        }
        if (($statusCodes['completed'] ?? null) !== AttemptStatus::COMPLETED->value) {
            $errors[] = 'FrontendConfig completed status code diverges from AttemptStatus::COMPLETED';
        }
        if (($statusCodes['locked'] ?? null) !== AttemptStatus::LOCKED->value) {
            $errors[] = 'FrontendConfig locked status code diverges from AttemptStatus::LOCKED';
        }
        if (($statusCodes['banned'] ?? null) !== AttemptStatus::PAUSED->value) {
            $errors[] = 'FrontendConfig banned status code diverges from AttemptStatus::PAUSED';
        }
        if (($statusCodes['finished'] ?? null) !== AttemptStatus::COMPLETED->value) {
            $errors[] = 'FrontendConfig finished status code diverges from AttemptStatus::COMPLETED';
        }
        if (($statusCodes['kiosk_presence'] ?? null) !== \App\Controllers\Admin\KioskLiveController::PRESENCE_STATES) {
            $errors[] = 'FrontendConfig kiosk_presence states diverge from KioskLiveController::PRESENCE_STATES';
        }
        if (($statusCodes['kiosk_modes'] ?? null) !== KioskPresence::MODES) {
            $errors[] = 'FrontendConfig kiosk_modes diverge from KioskPresence::MODES';
        }
        if (($statusCodes['seb_states'] ?? null) !== SebService::CLIENT_STATES) {
            $errors[] = 'FrontendConfig seb_states diverge from SebService::CLIENT_STATES';
        }
        if (($statusCodes['device_access_modes'] ?? null) !== DeviceFlagService::ACCESS_MODES) {
            $errors[] = 'FrontendConfig device_access_modes diverge from DeviceFlagService::ACCESS_MODES';
        }

        if (array_keys($defs['kiosk_live_monitoring_state']['states']) !== \App\Controllers\Admin\KioskLiveController::PRESENCE_STATES) {
            $errors[] = 'kiosk_live_monitoring_state keys diverge from KioskLiveController::PRESENCE_STATES';
        }
        if (array_keys($defs['kiosk_presence_gate']['states']) !== KioskPresence::MODES) {
            $errors[] = 'kiosk_presence_gate keys diverge from KioskPresence::MODES';
        }
        if (array_keys($defs['seb_client_verification_state']['states']) !== SebService::CLIENT_STATES) {
            $errors[] = 'seb_client_verification_state keys diverge from SebService::CLIENT_STATES';
        }

        $rolePolicyStates = $defs['proctor_role_policy']['states'] ?? [];
        if (array_keys($rolePolicyStates) !== RolePolicy::ALL_ROLES) {
            $errors[] = 'proctor_role_policy keys diverge from RolePolicy::ALL_ROLES';
        } elseif ($rolePolicyStates !== array_map(
            static fn (array $caps): array => ['capabilities' => $caps],
            RolePolicy::allDefinitions()
        )) {
            $errors[] = 'proctor_role_policy capabilities diverge from RolePolicy::allDefinitions()';
        }

        if (array_keys($defs['question_score_state']['states']) !== QuestionScoreState::STATES) {
            $errors[] = 'question_score_state keys diverge from QuestionScoreState::STATES';
        }

        if (array_keys($defs['environment_installer_gate']['states']) !== EnvironmentGate::STATES) {
            $errors[] = 'environment_installer_gate keys diverge from EnvironmentGate::STATES';
        }

        if (array_keys($defs['word_rich_content_state']['states']) !== \App\Libraries\WordImport\RichContent\RichContentState::STATES) {
            $errors[] = 'word_rich_content_state keys diverge from RichContentState::STATES';
        }

        foreach ($defs as $machineName => $machine) {
            $stateNames = array_keys($machine['states'] ?? []);
            foreach ($machine['transitions'] ?? [] as $edge) {
                if (!in_array($edge['from'] ?? null, $stateNames, true)) {
                    $errors[] = "{$machineName}: unknown from-state '{$edge['from']}'";
                }
                if (!in_array($edge['to'] ?? null, $stateNames, true)) {
                    $errors[] = "{$machineName}: unknown to-state '{$edge['to']}'";
                }
            }
        }

        return [
            'ok'     => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{consistency: array{ok: bool, errors: list<string>}, machines: array<string, array<string, mixed>>}
     */
    public static function toArray(): array
    {
        return [
            'consistency' => self::verifyConsistency(),
            'machines'    => self::definitions(),
        ];
    }
}
