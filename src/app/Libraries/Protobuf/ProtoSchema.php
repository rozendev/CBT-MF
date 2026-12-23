<?php

declare(strict_types=1);

namespace App\Libraries\Protobuf;

/**
 * Typed Protobuf v3 schema registry mirroring `proto/cbt/*.proto`.
 *
 * Hot-path fields are encoded as compact typed fields (varint / double / string / bool)
 * with ZERO field-name strings on the wire. Any dynamic or controller-specific keys
 * are packed into the message's `extra` field (`google.protobuf.Struct`) so 100% of
 * payload semantics are preserved without JSON anywhere on the wire.
 *
 * Standalone-safe (no CodeIgniter dependency).
 */
final class ProtoSchema
{
    public const T_STRING = 'string';
    public const T_INT    = 'int';
    public const T_BOOL   = 'bool';
    public const T_DOUBLE = 'double';
    public const T_BYTES  = 'bytes';
    public const T_STRUCT = 'struct';

    /**
     * Schema definitions:
     *   schemaName => [
     *     'extra'  => <fieldNumber of cbt.common.Struct extra>,
     *     'fields' => [ fieldName => [fieldNumber, type], ... ]
     *   ]
     *
     * Field numbers MUST stay in exact 1:1 lockstep with `proto/cbt/*.proto`
     * and `src/public/assets/cbt-proto.js`.
     *
     * @var array<string, array{extra: int, fields: array<string, array{0: int, 1: string}>}>
     */
    private const SCHEMAS = [
        // ── cbt/common.proto ────────────────────────────────────
        'ErrorResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'code'                 => [3, self::T_STRING],
                'error'                => [4, self::T_STRING],
                'ok'                   => [5, self::T_BOOL],
                'retry_after'          => [6, self::T_INT],
                'redirect'             => [7, self::T_STRING],
                'csrf_hash'            => [8, self::T_STRING],
                'access_request_token' => [9, self::T_STRING],
            ],
        ],
        'GenericEnvelope' => [
            'extra'  => 15,
            'fields' => [
                'status'    => [1, self::T_STRING],
                'ok'        => [2, self::T_BOOL],
                'message'   => [3, self::T_STRING],
                'code'      => [4, self::T_STRING],
                'error'     => [5, self::T_STRING],
                'csrf_hash' => [6, self::T_STRING],
                'redirect'  => [7, self::T_STRING],
            ],
        ],
        'KeepAliveRequest' => [
            'extra'  => 15,
            'fields' => [
                'client_time_ms' => [1, self::T_INT],
            ],
        ],
        'KeepAliveResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'         => [1, self::T_STRING],
                'server_time'    => [2, self::T_INT],
                'server_time_ms' => [3, self::T_INT],
                'idle_remaining' => [4, self::T_INT],
                'message'        => [5, self::T_STRING],
            ],
        ],
        'MaintenanceCheckResponse' => [
            'extra'  => 15,
            'fields' => [
                'maintenance' => [1, self::T_BOOL],
                'message'     => [2, self::T_STRING],
                'db_ok'       => [3, self::T_BOOL],
                'redis_ok'    => [4, self::T_BOOL],
                'server_time' => [5, self::T_INT],
                'status'      => [6, self::T_STRING],
            ],
        ],

        // ── cbt/exam.proto ──────────────────────────────────────
        'ExamInitRequest' => [
            'extra'  => 15,
            'fields' => [
                'test_id'    => [1, self::T_INT],
                'token'      => [2, self::T_STRING],
                'device_id'  => [3, self::T_STRING],
                'kiosk_mode' => [4, self::T_STRING],
            ],
        ],
        'ExamInitResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'attempt_id'           => [3, self::T_INT],
                'test_id'              => [4, self::T_INT],
                'test_title'           => [5, self::T_STRING],
                'duration_minutes'     => [6, self::T_INT],
                'remaining_seconds'    => [7, self::T_INT],
                'end_time_ms'          => [8, self::T_INT],
                'server_time_ms'       => [9, self::T_INT],
                'ws_token'             => [10, self::T_STRING],
                'ws_url'               => [11, self::T_STRING],
                'exam_mode'            => [12, self::T_STRING],
                'require_token'        => [13, self::T_BOOL],
                'access_request_token' => [14, self::T_STRING],
            ],
        ],
        'ExamStartRequest' => [
            'extra'  => 15,
            'fields' => [
                'test_id'   => [1, self::T_INT],
                'token'     => [2, self::T_STRING],
                'device_id' => [3, self::T_STRING],
            ],
        ],
        'ExamStartResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'attempt_id'           => [3, self::T_INT],
                'test_id'              => [4, self::T_INT],
                'redirect'             => [5, self::T_STRING],
                'ws_token'             => [6, self::T_STRING],
                'end_time_ms'          => [7, self::T_INT],
                'server_time_ms'       => [8, self::T_INT],
                'access_request_token' => [9, self::T_STRING],
            ],
        ],
        'ExamAutosaveRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id'      => [1, self::T_INT],
                'log_id'          => [2, self::T_INT],
                'question_id'     => [3, self::T_INT],
                'answer_id'       => [4, self::T_INT],
                'answer_text'     => [5, self::T_STRING],
                'is_flagged'      => [6, self::T_BOOL],
                'answer_ids_json' => [7, self::T_STRING],
                'client_seq'      => [8, self::T_INT],
                'client_ts'       => [9, self::T_INT],
                'device_id'       => [10, self::T_STRING],
            ],
        ],
        'ExamAutosaveResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'saved'                => [3, self::T_BOOL],
                'log_id'               => [4, self::T_INT],
                'question_id'          => [5, self::T_INT],
                'answered_count'       => [6, self::T_INT],
                'server_time_ms'       => [7, self::T_INT],
                'csrf_hash'            => [8, self::T_STRING],
                'code'                 => [9, self::T_STRING],
                'access_request_token' => [10, self::T_STRING],
            ],
        ],
        'ExamAutoSyncRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id' => [1, self::T_INT],
                'client_ts'  => [2, self::T_INT],
            ],
        ],
        'ExamAutoSyncResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'synced'               => [3, self::T_BOOL],
                'remaining_seconds'    => [4, self::T_INT],
                'end_time_ms'          => [5, self::T_INT],
                'server_time_ms'       => [6, self::T_INT],
                'csrf_hash'            => [7, self::T_STRING],
                'access_request_token' => [8, self::T_STRING],
            ],
        ],
        'ExamStatusResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'attempt_id'           => [3, self::T_INT],
                'test_id'              => [4, self::T_INT],
                'duration_minutes'     => [5, self::T_INT],
                'end_time_ms'          => [6, self::T_INT],
                'server_time_ms'       => [7, self::T_INT],
                'exam_mode'            => [8, self::T_STRING],
                'static_page_path'     => [9, self::T_STRING],
                'cred_grace_until_ms'  => [10, self::T_INT],
                'access_request_token' => [11, self::T_STRING],
            ],
        ],
        'ExamFinishRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id' => [1, self::T_INT],
                'force'      => [2, self::T_BOOL],
                'reason'     => [3, self::T_STRING],
            ],
        ],
        'ExamFinishResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'     => [1, self::T_STRING],
                'message'    => [2, self::T_STRING],
                'score'      => [3, self::T_DOUBLE],
                'redirect'   => [4, self::T_STRING],
                'show_score' => [5, self::T_BOOL],
                'attempt_id' => [6, self::T_INT],
            ],
        ],
        'ExamCheckScoreRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id' => [1, self::T_INT],
            ],
        ],
        'ExamCheckScoreResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'        => [1, self::T_STRING],
                'message'       => [2, self::T_STRING],
                'score'         => [3, self::T_DOUBLE],
                'current_score' => [4, self::T_DOUBLE],
                'max_score'     => [5, self::T_DOUBLE],
                'answered'      => [6, self::T_INT],
                'total'         => [7, self::T_INT],
            ],
        ],
        'ExamReportCheatRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id' => [1, self::T_INT],
                'event_type' => [2, self::T_STRING],
                'type'       => [3, self::T_STRING],
                'details'    => [4, self::T_STRING],
                'detail'     => [5, self::T_STRING],
                'client_ts'  => [6, self::T_INT],
            ],
        ],
        'ExamReportCheatResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'strike_count'         => [3, self::T_INT],
                'max_strikes'          => [4, self::T_INT],
                'suspended'            => [5, self::T_BOOL],
                'ejected'              => [6, self::T_BOOL],
                'auto_finished'        => [7, self::T_BOOL],
                'action'               => [8, self::T_STRING],
                'access_request_token' => [9, self::T_STRING],
            ],
        ],
        'ExamDeviceStatusRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id'    => [1, self::T_INT],
                'device_id'     => [2, self::T_STRING],
                'is_kiosk'      => [3, self::T_BOOL],
                'is_lock_task'  => [4, self::T_BOOL],
                'battery_level' => [5, self::T_INT],
                'is_charging'   => [6, self::T_BOOL],
                'network_type'  => [7, self::T_STRING],
                'kiosk_mode'    => [8, self::T_STRING],
            ],
        ],
        'ExamDeviceStatusResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'         => [1, self::T_STRING],
                'message'        => [2, self::T_STRING],
                'ok'             => [3, self::T_BOOL],
                'server_time_ms' => [4, self::T_INT],
            ],
        ],

        // ── cbt/student.proto ───────────────────────────────────
        'LoginRequest' => [
            'extra'  => 15,
            'fields' => [
                'username'       => [1, self::T_STRING],
                'password'       => [2, self::T_STRING],
                'device_id'      => [3, self::T_STRING],
                'csrf_test_name' => [4, self::T_STRING],
                'app_version'    => [5, self::T_STRING],
                'remember'       => [6, self::T_BOOL],
            ],
        ],
        'LoginResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'               => [1, self::T_STRING],
                'message'              => [2, self::T_STRING],
                'redirect'             => [3, self::T_STRING],
                'role'                 => [4, self::T_STRING],
                'user_id'              => [5, self::T_INT],
                'username'             => [6, self::T_STRING],
                'full_name'            => [7, self::T_STRING],
                'queued'               => [8, self::T_BOOL],
                'access_request_token' => [9, self::T_STRING],
                'code'                 => [10, self::T_STRING],
                'csrf_hash'            => [11, self::T_STRING],
            ],
        ],
        'LogoutRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id' => [1, self::T_STRING],
            ],
        ],
        'LogoutResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'   => [1, self::T_STRING],
                'message'  => [2, self::T_STRING],
                'redirect' => [3, self::T_STRING],
            ],
        ],
        'AccessRequestSubmitRequest' => [
            'extra'  => 15,
            'fields' => [
                'access_request_token' => [1, self::T_STRING],
                'reason'               => [2, self::T_STRING],
                'username'             => [3, self::T_STRING],
                'attempt_id'           => [4, self::T_INT],
            ],
        ],
        'AccessRequestSubmitResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'     => [1, self::T_STRING],
                'message'    => [2, self::T_STRING],
                'request_id' => [3, self::T_INT],
                'poll_token' => [4, self::T_STRING],
            ],
        ],
        'AccessRequestStatusResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'          => [1, self::T_STRING],
                'request_status'  => [2, self::T_STRING],
                'message'         => [3, self::T_STRING],
                'resolved'        => [4, self::T_BOOL],
                'approved'        => [5, self::T_BOOL],
                'resolution_note' => [6, self::T_STRING],
            ],
        ],
        'QueuePingRequest' => [
            'extra'  => 15,
            'fields' => [
                'client_time_ms' => [1, self::T_INT],
            ],
        ],
        'QueuePingResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'       => [1, self::T_STRING],
                'message'      => [2, self::T_STRING],
                'position'     => [3, self::T_INT],
                'total_queued' => [4, self::T_INT],
            ],
        ],
        'StudentExamsResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'         => [1, self::T_STRING],
                'message'        => [2, self::T_STRING],
                'server_time_ms' => [3, self::T_INT],
            ],
        ],
        'StudentResultsResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'  => [1, self::T_STRING],
                'message' => [2, self::T_STRING],
            ],
        ],
        'StudentReviewResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'  => [1, self::T_STRING],
                'message' => [2, self::T_STRING],
            ],
        ],
        'SebVerifyRequest' => [
            'extra'  => 15,
            'fields' => [
                'url'             => [1, self::T_STRING],
                'config_key_hash' => [2, self::T_STRING],
                'request_hash'    => [3, self::T_STRING],
                'test_id'         => [4, self::T_INT],
            ],
        ],
        'SebVerifyResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'    => [1, self::T_STRING],
                'valid'     => [2, self::T_BOOL],
                'message'   => [3, self::T_STRING],
                'seb_state' => [4, self::T_STRING],
            ],
        ],

        // ── cbt/kiosk.proto ─────────────────────────────────────
        'KioskHeartbeatRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id'         => [1, self::T_STRING],
                'kiosk_mode'        => [2, self::T_STRING],
                'is_lock_task'      => [3, self::T_BOOL],
                'battery_level'     => [4, self::T_INT],
                'is_charging'       => [5, self::T_BOOL],
                'network_type'      => [6, self::T_STRING],
                'app_version'       => [7, self::T_STRING],
                'android_version'   => [8, self::T_STRING],
                'device_model'      => [9, self::T_STRING],
                'dnd_status'        => [10, self::T_STRING],
                'audio_muted'       => [11, self::T_BOOL],
                'floating_detected' => [12, self::T_BOOL],
                'attempt_id'        => [13, self::T_INT],
                'test_id'           => [14, self::T_INT],
                'current_url'       => [16, self::T_STRING],
                'screen_pinned'     => [17, self::T_BOOL],
                'session_id'        => [18, self::T_STRING],
                'user_name'         => [19, self::T_STRING],
                'user_id'           => [20, self::T_INT],
                'volume_media'      => [21, self::T_INT],
                'headset_connected' => [22, self::T_BOOL],
            ],
        ],
        'KioskHeartbeatResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'               => [1, self::T_BOOL],
                'status'           => [2, self::T_STRING],
                'command'          => [3, self::T_STRING],
                'message'          => [4, self::T_STRING],
                'server_time'      => [5, self::T_INT],
                'server_day'       => [6, self::T_INT],
                'device_blocked'   => [7, self::T_BOOL],
                'force_exit'       => [8, self::T_BOOL],
                'next_interval_ms' => [9, self::T_INT],
            ],
        ],
        'KioskConfigResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'                => [1, self::T_STRING],
                'ok'                    => [2, self::T_BOOL],
                'message'               => [3, self::T_STRING],
                'app_name'              => [4, self::T_STRING],
                'min_app_version'       => [5, self::T_STRING],
                'latest_app_version'    => [6, self::T_STRING],
                'ui_bundle_url'         => [7, self::T_STRING],
                'ui_bundle_sha256'      => [8, self::T_STRING],
                'require_lock_task'     => [9, self::T_BOOL],
                'enforce_dnd'           => [10, self::T_BOOL],
                'allow_exit_pin'        => [11, self::T_BOOL],
                'device_blocked'        => [12, self::T_BOOL],
                'block_reason'          => [13, self::T_STRING],
                'server_time'           => [14, self::T_INT],
                'heartbeat_interval_ms' => [16, self::T_INT],
            ],
        ],
        'KioskVerifyExitRequest' => [
            'extra'  => 15,
            'fields' => [
                'pin'       => [1, self::T_STRING],
                'code'      => [2, self::T_STRING],
                'device_id' => [3, self::T_STRING],
                'token'     => [4, self::T_STRING],
                'timestamp' => [5, self::T_INT],
                'signature' => [6, self::T_STRING],
            ],
        ],
        'KioskVerifyExitResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'      => [1, self::T_BOOL],
                'valid'   => [2, self::T_BOOL],
                'status'  => [3, self::T_STRING],
                'message' => [4, self::T_STRING],
            ],
        ],
        'KioskLoginExitTokenRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id' => [1, self::T_STRING],
            ],
        ],
        'KioskLoginExitTokenResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'         => [1, self::T_BOOL],
                'status'     => [2, self::T_STRING],
                'token'      => [3, self::T_STRING],
                'expires_at' => [4, self::T_INT],
                'message'    => [5, self::T_STRING],
            ],
        ],
        'KioskCanExitRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id'  => [1, self::T_STRING],
                'exit_token' => [2, self::T_STRING],
            ],
        ],
        'KioskCanExitResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'       => [1, self::T_BOOL],
                'can_exit' => [2, self::T_BOOL],
                'allowed'  => [3, self::T_BOOL],
                'status'   => [4, self::T_STRING],
                'message'  => [5, self::T_STRING],
                'reason'   => [6, self::T_STRING],
            ],
        ],
        'KioskOfflineExitLogRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id'   => [1, self::T_STRING],
                'code_used'   => [2, self::T_STRING],
                'exited_at'   => [3, self::T_INT],
                'reason'      => [4, self::T_STRING],
                'app_version' => [5, self::T_STRING],
            ],
        ],
        'KioskOfflineExitLogResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'      => [1, self::T_BOOL],
                'status'  => [2, self::T_STRING],
                'message' => [3, self::T_STRING],
            ],
        ],
        'IntruderReportRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id'   => [1, self::T_STRING],
                'event_type'  => [2, self::T_STRING],
                'reason'      => [3, self::T_STRING],
                'details'     => [4, self::T_STRING],
                'app_version' => [5, self::T_STRING],
                'url'         => [6, self::T_STRING],
            ],
        ],
        'IntruderReportResponse' => [
            'extra'  => 15,
            'fields' => [
                'ok'      => [1, self::T_BOOL],
                'status'  => [2, self::T_STRING],
                'message' => [3, self::T_STRING],
            ],
        ],

        // ── cbt/realtime.proto ──────────────────────────────────
        'WsFrame' => [
            'extra'  => 30,
            'fields' => [
                'type'                 => [1, self::T_STRING],
                'attempt_id'           => [2, self::T_INT],
                'test_id'              => [3, self::T_INT],
                'user_id'              => [4, self::T_INT],
                'timestamp'            => [5, self::T_INT],
                'message'              => [6, self::T_STRING],
                'status'               => [7, self::T_STRING],
                'remaining_seconds'    => [8, self::T_INT],
                'end_time_ms'          => [9, self::T_INT],
                'event_type'           => [10, self::T_STRING],
                'reason'               => [11, self::T_STRING],
                'strike_count'         => [12, self::T_INT],
                'max_strikes'          => [13, self::T_INT],
                'username'             => [14, self::T_STRING],
                'full_name'            => [15, self::T_STRING],
                'report_id'            => [16, self::T_INT],
                'request_id'           => [17, self::T_INT],
                'ok'                   => [18, self::T_BOOL],
                'access_request_token' => [19, self::T_STRING],
                'server_time_ms'       => [20, self::T_INT],
                'pubsub_healthy'       => [21, self::T_BOOL],
                'answered_count'       => [22, self::T_INT],
                'total_questions'      => [23, self::T_INT],
            ],
        ],

        // ── cbt/proctor.proto ───────────────────────────────────
        'ProctorSnapshotResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'         => [1, self::T_STRING],
                'message'        => [2, self::T_STRING],
                'test_id'        => [3, self::T_INT],
                'server_time_ms' => [4, self::T_INT],
                'ws_token'       => [5, self::T_STRING],
                'pubsub_healthy' => [6, self::T_BOOL],
            ],
        ],
        'ProctorActionRequest' => [
            'extra'  => 15,
            'fields' => [
                'attempt_id' => [1, self::T_INT],
                'test_id'    => [2, self::T_INT],
                'user_id'    => [3, self::T_INT],
                'reason'     => [4, self::T_STRING],
                'note'       => [5, self::T_STRING],
            ],
        ],
        'ProctorActionResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'     => [1, self::T_STRING],
                'ok'         => [2, self::T_BOOL],
                'message'    => [3, self::T_STRING],
                'attempt_id' => [4, self::T_INT],
                'csrf_hash'  => [5, self::T_STRING],
            ],
        ],
        'KioskLiveDataResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'         => [1, self::T_STRING],
                'ok'             => [2, self::T_BOOL],
                'message'        => [3, self::T_STRING],
                'server_time'    => [4, self::T_INT],
                'server_time_ms' => [5, self::T_INT],
            ],
        ],
        'KioskLiveActionRequest' => [
            'extra'  => 15,
            'fields' => [
                'device_id'  => [1, self::T_STRING],
                'action'     => [2, self::T_STRING],
                'command'    => [3, self::T_STRING],
                'reason'     => [4, self::T_STRING],
                'user_id'    => [5, self::T_INT],
                'attempt_id' => [6, self::T_INT],
            ],
        ],
        'KioskLiveActionResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'    => [1, self::T_STRING],
                'ok'        => [2, self::T_BOOL],
                'message'   => [3, self::T_STRING],
                'csrf_hash' => [4, self::T_STRING],
            ],
        ],
        'ProctorReportsResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'      => [1, self::T_STRING],
                'ok'          => [2, self::T_BOOL],
                'message'     => [3, self::T_STRING],
                'last_id'     => [4, self::T_INT],
                'server_time' => [5, self::T_INT],
            ],
        ],
        'ResolveAccessRequestRequest' => [
            'extra'  => 15,
            'fields' => [
                'request_id' => [1, self::T_INT],
                'action'     => [2, self::T_STRING],
                'decision'   => [3, self::T_STRING],
                'note'       => [4, self::T_STRING],
            ],
        ],
        'ResolveAccessRequestResponse' => [
            'extra'  => 15,
            'fields' => [
                'status'    => [1, self::T_STRING],
                'ok'        => [2, self::T_BOOL],
                'message'   => [3, self::T_STRING],
                'csrf_hash' => [4, self::T_STRING],
            ],
        ],
    ];

    /** @var array<string, array<int, array{0: string, 1: string}>> */
    private static array $byNumCache = [];

    public static function exists(string $schema): bool
    {
        return isset(self::SCHEMAS[$schema]);
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::SCHEMAS);
    }

    /**
     * Encode an associative array into Protobuf v3 binary bytes for the given schema.
     */
    public static function encode(string $schema, array $data): string
    {
        $def = self::SCHEMAS[$schema] ?? null;
        if ($def === null) {
            throw new \InvalidArgumentException('Unknown Protobuf schema: ' . $schema);
        }

        $fields   = $def['fields'];
        $extraNum = $def['extra'];
        $out      = '';
        $extra    = [];

        foreach ($data as $key => $val) {
            if (!is_string($key) || !isset($fields[$key])) {
                $extra[(string) $key] = $val;
                continue;
            }

            if ($val === null) {
                // Explicit null: preserve in extra only if needed? Standard proto3 optional omits null.
                continue;
            }

            [$num, $type] = $fields[$key];
            $encoded      = self::encodeTypedField($num, $type, $val);
            if ($encoded === null) {
                // Type mismatch (e.g. array passed into scalar field): keep lossless in extra Struct
                $extra[$key] = $val;
            } else {
                $out .= $encoded;
            }
        }

        if ($extra !== []) {
            $out .= ProtoWire::encodeBytesField($extraNum, ProtoWire::encodeStruct($extra));
        }

        return $out;
    }

    /**
     * Decode Protobuf v3 binary bytes for the given schema into an associative array.
     *
     * @return array<string, mixed>
     */
    public static function decode(string $schema, string $bytes): array
    {
        $def = self::SCHEMAS[$schema] ?? null;
        if ($def === null) {
            throw new \InvalidArgumentException('Unknown Protobuf schema: ' . $schema);
        }

        if ($bytes === '') {
            return [];
        }

        $byNum    = self::byNumber($schema);
        $extraNum = $def['extra'];
        $typed    = [];
        $extra    = [];
        $pos      = 0;
        $end      = strlen($bytes);

        while ($pos < $end) {
            $tag      = ProtoWire::decodeVarint($bytes, $pos, $end);
            $fieldNum = $tag >> 3;
            $wireType = $tag & 0x07;

            if ($fieldNum === $extraNum && $wireType === ProtoWire::WIRE_LEN) {
                $structBytes = ProtoWire::decodeBytes($bytes, $pos, $end);
                $decoded     = ProtoWire::decodeStruct($structBytes);
                foreach ($decoded as $k => $v) {
                    $extra[$k] = $v;
                }
                continue;
            }

            if (isset($byNum[$fieldNum])) {
                [$name, $type] = $byNum[$fieldNum];
                if ($type === self::T_STRING && $wireType === ProtoWire::WIRE_LEN) {
                    $typed[$name] = ProtoWire::decodeBytes($bytes, $pos, $end);
                    continue;
                }
                if ($type === self::T_BYTES && $wireType === ProtoWire::WIRE_LEN) {
                    $typed[$name] = ProtoWire::decodeBytes($bytes, $pos, $end);
                    continue;
                }
                if ($type === self::T_INT && $wireType === ProtoWire::WIRE_VARINT) {
                    $typed[$name] = ProtoWire::decodeVarint($bytes, $pos, $end);
                    continue;
                }
                if ($type === self::T_BOOL && $wireType === ProtoWire::WIRE_VARINT) {
                    $typed[$name] = ProtoWire::decodeVarint($bytes, $pos, $end) !== 0;
                    continue;
                }
                if ($type === self::T_DOUBLE && $wireType === ProtoWire::WIRE_I64) {
                    $typed[$name] = ProtoWire::decodeDouble($bytes, $pos, $end);
                    continue;
                }
            }

            ProtoWire::skipField($bytes, $pos, $end, $wireType);
        }

        if ($extra === []) {
            return $typed;
        }

        return array_merge($extra, $typed);
    }

    private static function encodeTypedField(int $num, string $type, mixed $val): ?string
    {
        switch ($type) {
            case self::T_STRING:
            case self::T_BYTES:
                if (is_string($val)) {
                    return ProtoWire::encodeBytesField($num, $val);
                }
                if (is_int($val) || is_float($val)) {
                    return ProtoWire::encodeBytesField($num, (string) $val);
                }
                return null;

            case self::T_INT:
                if (is_int($val)) {
                    return ProtoWire::encodeInt64Field($num, $val);
                }
                if (is_bool($val)) {
                    return ProtoWire::encodeInt64Field($num, $val ? 1 : 0);
                }
                if (is_string($val) && preg_match('/^-?\d+$/', $val) === 1) {
                    return ProtoWire::encodeInt64Field($num, (int) $val);
                }
                if (is_float($val) && is_finite($val) && floor($val) === $val && $val >= -9007199254740991.0 && $val <= 9007199254740991.0) {
                    return ProtoWire::encodeInt64Field($num, (int) $val);
                }
                return null;

            case self::T_BOOL:
                if (is_bool($val)) {
                    return ProtoWire::encodeBoolField($num, $val);
                }
                if ($val === 0 || $val === 1 || $val === '0' || $val === '1') {
                    return ProtoWire::encodeBoolField($num, (bool) $val);
                }
                return null;

            case self::T_DOUBLE:
                if (is_float($val) || is_int($val) || (is_string($val) && is_numeric($val))) {
                    return ProtoWire::encodeDoubleField($num, (float) $val);
                }
                return null;
        }

        return null;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private static function byNumber(string $schema): array
    {
        if (!isset(self::$byNumCache[$schema])) {
            $map = [];
            foreach (self::SCHEMAS[$schema]['fields'] as $name => [$num, $type]) {
                $map[$num] = [$name, $type];
            }
            self::$byNumCache[$schema] = $map;
        }
        return self::$byNumCache[$schema];
    }
}
