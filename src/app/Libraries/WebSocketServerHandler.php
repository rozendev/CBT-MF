<?php

namespace App\Libraries;

use App\Libraries\Protobuf\ProtoSchema;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use Ratchet\RFC6455\Messaging\Frame;

use function React\Promise\resolve;

class WebSocketServerHandler implements MessageComponentInterface
{
    public const WS_PRESENCE_TTL_SECONDS = 120;

    /** @var \SplObjectStorage */
    protected $clients;

    /** @var array<int, list<ConnectionInterface>> */
    protected $userConnections;

    /** @var array<int, list<ConnectionInterface>> */
    protected $testConnections;

    /** @var array<int, list<ConnectionInterface>> */
    protected $proctorRooms;

    /** @var array<int, list<ConnectionInterface>> */
    protected $proctorUserConnections;

    /** @var array<int, bool> */
    protected array $activeWsPresenceTestIds = [];

    protected $asyncRedis;

    protected bool $pubSubHealthy = true;

    /** @var callable():int */
    private $clock;

    public function __construct($asyncRedis = null, ?callable $clock = null)
    {
        $this->asyncRedis             = $asyncRedis;
        $this->clock                  = $clock ?? static fn (): int => time();
        $this->clients                = new \SplObjectStorage();
        $this->userConnections        = [];
        $this->testConnections        = [];
        $this->proctorRooms           = [];
        $this->proctorUserConnections = [];
    }

    private function encodeWsFrame(array $payload): Frame
    {
        if (!isset($payload['type']) && isset($payload['event']) && is_string($payload['event'])) {
            $payload['type'] = $payload['event'];
        }
        $bytes = ProtoSchema::encode('WsFrame', $payload);
        return new Frame($bytes, true, Frame::OP_BINARY);
    }

    public function setPubSubHealthy(bool $healthy): void
    {
        $changed             = $this->pubSubHealthy !== $healthy;
        $this->pubSubHealthy = $healthy;

        if ($changed) {
            $this->broadcastToProctors([
                'event'          => 'pubsub_status',
                'pubsub_healthy' => $healthy,
                'data'           => ['pubsub_healthy' => $healthy],
            ], null);
        }
    }

    public function isPubSubHealthy(): bool
    {
        return $this->pubSubHealthy;
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $conn->closed   = false;
        $conn->lastPong = $this->now();
        $this->clients->attach($conn);

        $querystring = isset($conn->httpRequest) ? $conn->httpRequest->getUri()->getQuery() : '';
        parse_str($querystring, $query);

        if (isset($query['proctor_token'])) {
            $token = is_string($query['proctor_token']) ? trim($query['proctor_token']) : '';
            if ($token === '' || !$this->asyncRedis) {
                $this->closeAndDetach($conn);
                return;
            }

            $this->asyncRedis->get(WebSocketToken::proctorTokenKey($token))->then(function ($tokenData) use ($conn, $token) {
                if (!$this->isOpenConnection($conn)) {
                    return;
                }

                $decoded = is_string($tokenData) && $tokenData !== '' ? json_decode($tokenData, true) : null;
                $testId  = is_array($decoded) ? (int) ($decoded['test_id'] ?? 0) : 0;
                $userId  = is_array($decoded) ? (int) ($decoded['user_id'] ?? 0) : 0;

                if (!is_array($decoded) || $testId <= 0 || $userId <= 0) {
                    $this->closeAndDetach($conn);
                    return;
                }

                $authVersion = SessionInvalidation::normalizeVersion($decoded['auth_version'] ?? 1);

                $registerProctor = function () use ($conn, $testId, $userId, $token, $authVersion): void {
                    if (!$this->isOpenConnection($conn)) {
                        return;
                    }

                    $conn->role         = 'proctor';
                    $conn->testId       = $testId;
                    $conn->userId       = $userId;
                    $conn->proctorToken = $token;
                    $conn->authVersion  = $authVersion;

                    $this->proctorRooms[$testId] ??= [];
                    $this->proctorRooms[$testId][] = $conn;

                    $this->proctorUserConnections[$userId] ??= [];
                    $this->proctorUserConnections[$userId][] = $conn;

                    $conn->send($this->encodeWsFrame([
                        'event'          => 'connected',
                        'type'           => 'connected',
                        'test_id'        => $testId,
                        'pubsub_healthy' => $this->pubSubHealthy,
                        'message'        => 'Proctor WebSocket connected to test ' . $testId,
                        'data'           => [
                            'message'        => 'Proctor WebSocket connected to test ' . $testId,
                            'pubsub_healthy' => $this->pubSubHealthy,
                        ],
                    ]));
                };

                return $this->asyncRedis->get(SessionInvalidation::stateKey($userId))->then(
                    function ($rawState) use ($conn, $decoded, $registerProctor): void {
                        if (!$this->isOpenConnection($conn)) {
                            return;
                        }
                        $authState = WebSocketToken::parseAuthStateJson($rawState);
                        if (!WebSocketToken::isTokenAllowedByAuthState($decoded, $authState)) {
                            $this->closeAndDetach($conn);
                            return;
                        }
                        $registerProctor();
                    }
                );
            })->catch(function (\Throwable $e) use ($conn): void {
                log_message('error', 'Async Redis error on proctor handshake (' . get_class($e) . ')');
                $this->closeAndDetach($conn);
            });

            return;
        }

        if (isset($query['ws_token'])) {
            $token = is_string($query['ws_token']) ? trim($query['ws_token']) : '';
            if ($token === '' || !$this->asyncRedis) {
                $this->closeAndDetach($conn);
                return;
            }

            $this->asyncRedis->get(WebSocketToken::studentTokenKey($token))->then(function ($tokenData) use ($conn, $token) {
                if (!$this->isOpenConnection($conn)) {
                    return;
                }

                $decoded   = is_string($tokenData) && $tokenData !== '' ? json_decode($tokenData, true) : null;
                $userId    = is_array($decoded) ? (int) ($decoded['user_id'] ?? 0) : 0;
                $attemptId = is_array($decoded) ? (int) ($decoded['attempt_id'] ?? 0) : 0;
                $testId    = is_array($decoded) ? (int) ($decoded['test_id'] ?? 0) : 0;

                if (!is_array($decoded) || $userId <= 0 || $attemptId <= 0 || $testId <= 0) {
                    $this->closeAndDetach($conn);
                    return;
                }

                return $this->asyncRedis->get(SessionInvalidation::stateKey($userId))->then(
                    function ($rawState) use ($conn, $decoded, $userId, $attemptId, $testId, $token) {
                        if (!$this->isOpenConnection($conn)) {
                            return;
                        }

                        $authState = WebSocketToken::parseAuthStateJson($rawState);
                        if (!WebSocketToken::isTokenAllowedByAuthState($decoded, $authState)) {
                            $this->closeAndDetach($conn);
                            return;
                        }

                        $tokenLoginToken = isset($decoded['login_token']) && is_string($decoded['login_token']) && $decoded['login_token'] !== ''
                            ? $decoded['login_token']
                            : null;

                        return $this->asyncRedis->get(StudentIdleSession::idleKey($userId))->then(
                            function ($rawIdle) use ($conn, $userId, $attemptId, $testId, $token, $tokenLoginToken) {
                                if (!$this->isOpenConnection($conn)) {
                                    return;
                                }

                                $idleState      = StudentIdleSession::parseIdleStateJson($rawIdle);
                                $storedPromise  = $tokenLoginToken !== null
                                    ? $this->asyncRedis->get("user_login_token:{$userId}")
                                    : resolve(null);

                                return $storedPromise->then(
                                    function ($rawStoredLoginToken) use ($conn, $userId, $attemptId, $testId, $token, $tokenLoginToken, $idleState): void {
                                        if (!$this->isOpenConnection($conn)) {
                                            return;
                                        }

                                        $storedLoginToken = is_string($rawStoredLoginToken) && $rawStoredLoginToken !== ''
                                            ? $rawStoredLoginToken
                                            : null;

                                        if (!StudentIdleSession::isWsConnectionAllowed($idleState, $tokenLoginToken, $storedLoginToken, $this->now())) {
                                            $this->closeAndDetach($conn);
                                            return;
                                        }

                                        $conn->role        = 'student';
                                        $conn->userId      = $userId;
                                        $conn->attemptId   = $attemptId;
                                        $conn->testId      = $testId;
                                        $conn->wsToken     = $token;
                                        $conn->loginToken  = $tokenLoginToken ?? '';
                                        $conn->authVersion = SessionInvalidation::normalizeVersion($decoded['auth_version'] ?? 1);

                                        $this->userConnections[$userId] ??= [];
                                        $this->userConnections[$userId][] = $conn;

                                        $this->testConnections[$testId] ??= [];
                                        $this->testConnections[$testId][] = $conn;

                                        $conn->send($this->encodeWsFrame([
                                            'event'      => 'connected',
                                            'type'       => 'connected',
                                            'attempt_id' => $attemptId,
                                            'message'    => 'WebSocket connected',
                                            'data'       => [
                                                'message'    => 'WebSocket connected',
                                                'attempt_id' => $attemptId,
                                            ],
                                        ]));

                                        $this->touchWsPresence($testId, $userId, $this->now());

                                        $this->broadcastToProctors([
                                            'event'      => 'student_connected',
                                            'user_id'    => $userId,
                                            'attempt_id' => $attemptId,
                                            'test_id'    => $testId,
                                        ], $testId);
                                    }
                                );
                            }
                        );
                    }
                );
            })->catch(function (\Throwable $e) use ($conn): void {
                log_message('error', 'Async Redis error on student handshake (' . get_class($e) . ')');
                $this->closeAndDetach($conn);
            });

            return;
        }

        $this->closeAndDetach($conn);
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $raw = (string) $msg;
        if ($raw === '' || strlen($raw) > KioskEventQueue::MAX_INCOMING_BYTES) {
            return;
        }

        try {
            $data = ProtoSchema::decode('WsFrame', $raw);
        } catch (\Throwable $e) {
            return;
        }
        if ($data === []) {
            return;
        }

        $now = $this->now();

        if (($data['event'] ?? $data['type'] ?? '') === 'pong') {
            $from->lastPong = $now;
            if (($from->role ?? '') === 'student') {
                $this->touchWsPresence((int) ($from->testId ?? 0), (int) ($from->userId ?? 0), $now);
            }
            return;
        }

        if (isset($data['action']) && ($data['action'] === 'kiosk_event' || $data['action'] === 'kiosk_status')) {
            if (($from->role ?? '') !== 'student' || empty($from->userId) || empty($from->testId)) {
                return;
            }

            $windowStart = (int) ($from->kioskRateWindowStart ?? 0);
            $rateCount   = (int) ($from->kioskRateCount ?? 0);
            if (($now - $windowStart) >= KioskEventQueue::RATE_WINDOW_SECONDS) {
                $windowStart = $now;
                $rateCount   = 0;
            }
            if ($rateCount >= KioskEventQueue::RATE_MAX_EVENTS) {
                return;
            }

            $testId  = (int) $from->testId;
            $userId  = (int) $from->userId;
            $record  = KioskEventQueue::prepareIncomingEvent($data, $testId, $userId, $now);
            if ($record === null) {
                return;
            }

            $from->kioskRateWindowStart = $windowStart;
            $from->kioskRateCount       = $rateCount + 1;

            if ($this->asyncRedis) {
                $encodedRecord = json_encode($record, JSON_UNESCAPED_UNICODE);
                if ($encodedRecord !== false) {
                    $this->asyncRedis->rpush(KioskEventQueue::QUEUE_KEY, $encodedRecord)
                        ->then(function () {
                            return $this->asyncRedis->ltrim(
                                KioskEventQueue::QUEUE_KEY,
                                -KioskEventQueue::QUEUE_MAX_LEN,
                                -1
                            );
                        })
                        ->then(function () {
                            return $this->asyncRedis->expire(
                                KioskEventQueue::QUEUE_KEY,
                                KioskEventQueue::QUEUE_TTL_SECONDS
                            );
                        })
                        ->catch(function (\Throwable $e): void {
                            log_message('error', 'Async Redis kiosk_event_queue error (' . get_class($e) . ')');
                        });
                }
            }

            $this->broadcastToProctors([
                'event'      => 'kiosk_event',
                'action'     => $data['action'],
                'user_id'    => $userId,
                'attempt_id' => (int) ($from->attemptId ?? 0),
                'test_id'    => $testId,
                'type'       => $record['event_type'],
                'data'       => $data['data'] ?? [],
                'timestamp'  => $record['created_at'],
            ], $testId);
        }
    }

    public function onClose(ConnectionInterface $conn)
    {
        $this->detachConnection($conn);
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        log_message('error', 'WebSocket Error (' . get_class($e) . ')');
        $this->closeAndDetach($conn);
    }

    public function broadcastEvent(array $eventData)
    {
        $event = isset($eventData['event']) && is_string($eventData['event']) ? $eventData['event'] : 'unknown';

        if ($event === 'session_expired') {
            $targetUserId     = isset($eventData['user_id']) ? (int) $eventData['user_id'] : 0;
            $targetLoginToken = isset($eventData['login_token']) && is_string($eventData['login_token'])
                ? $eventData['login_token']
                : '';

            if ($targetUserId <= 0) {
                return;
            }

            foreach (array_values($this->userConnections[$targetUserId] ?? []) as $conn) {
                $connLoginToken = (string) ($conn->loginToken ?? '');
                if ($targetLoginToken !== '' && $connLoginToken !== '' && !hash_equals($connLoginToken, $targetLoginToken)) {
                    continue;
                }
                $this->closeAndDetach($conn);
            }

            if ($targetLoginToken === '') {
                foreach (array_values($this->proctorUserConnections[$targetUserId] ?? []) as $pConn) {
                    $this->closeAndDetach($pConn);
                }
            }
            return;
        }

        // 1) Event internal khusus pengawas: tidak boleh bocor ke soket siswa
        //    dan tidak boleh dibungkus ganda.
        if ($event === 'proctor_alert' || $event === 'proctor_report_alert') {
            $inner = (isset($eventData['data']) && is_array($eventData['data']))
                ? $eventData['data']
                : $eventData;

            if ($event === 'proctor_report_alert') {
                $inner['event'] = 'proctor_report_alert';
            }

            $tId = (int) ($eventData['test_id'] ?? ($inner['test_id'] ?? 0));
            $this->broadcastToProctors($inner, $tId > 0 ? $tId : null);
            return;
        }

        $userId    = isset($eventData['user_id']) ? (int) $eventData['user_id'] : 0;
        $attemptId = isset($eventData['attempt_id']) ? (int) $eventData['attempt_id'] : 0;
        $testId    = isset($eventData['test_id']) ? (int) $eventData['test_id'] : 0;

        $message = $this->encodeWsFrame([
            'event'      => $event,
            'type'       => $event,
            'user_id'    => $userId > 0 ? $userId : null,
            'attempt_id' => $attemptId > 0 ? $attemptId : null,
            'test_id'    => $testId > 0 ? $testId : null,
            'data'       => $eventData,
        ]);

        $isTerminal = in_array($event, ['kick', 'ban', 'ejected'], true);

        // 2) Event tingkat pengguna atau attempt
        if ($userId > 0 || $attemptId > 0) {
            $targetStudents = [];
            if ($userId > 0) {
                $targetStudents = array_values($this->userConnections[$userId] ?? []);
            } else {
                foreach ($this->clients as $conn) {
                    if (($conn->role ?? '') === 'student' && (int) ($conn->attemptId ?? 0) === $attemptId) {
                        $targetStudents[] = $conn;
                    }
                }
            }

            $affectedTestIds = [];
            foreach ($targetStudents as $conn) {
                $connTestId = (int) ($conn->testId ?? 0);
                if ($connTestId > 0) {
                    $affectedTestIds[$connTestId] = $connTestId;
                }
                $conn->send($message);
                if ($isTerminal) {
                    $this->closeAndDetach($conn);
                }
            }

            // Bila akun pengawas/staf dicabut seketika (kick/ban), putus juga soket pengawas miliknya.
            if ($userId > 0 && ($event === 'kick' || $event === 'ban')) {
                $targetProctors = array_values($this->proctorUserConnections[$userId] ?? []);
                foreach ($targetProctors as $proctorConn) {
                    $proctorConn->send($message);
                    $this->closeAndDetach($proctorConn);
                }
            }

            if (!in_array($event, ['connected', 'heartbeat', 'student_connected', 'student_disconnected', 'cred_updated'], true)) {
                if ($testId > 0) {
                    $this->broadcastToProctors($eventData, $testId);
                } else {
                    foreach ($affectedTestIds as $inferredTestId) {
                        $this->broadcastToProctors($eventData, $inferredTestId);
                    }
                }
            }

            return;
        }

        // 3) Event tingkat ujian (sync_mode, extend_time): isolasi ketat ke test_id terkait
        if ($testId > 0) {
            $targets = array_values($this->testConnections[$testId] ?? []);
            foreach ($targets as $conn) {
                $conn->send($message);
            }

            if (!in_array($event, ['connected', 'heartbeat', 'student_connected', 'student_disconnected', 'cred_updated'], true)) {
                $this->broadcastToProctors($eventData, $testId);
            }

            return;
        }

        // 4) Event tanpa cakupan user_id / attempt_id / test_id tidak pernah disiarkan buta ke semua klien.
        log_message('warning', "WebSocketServerHandler: menjatuhkan event '{$event}' karena tidak memuat user_id, attempt_id, maupun test_id.");
    }

    public function broadcastToProctors(array $eventData, $testId = null)
    {
        $message = $this->encodeWsFrame([
            'event' => 'proctor_alert',
            'type'  => 'proctor_alert',
            'data'  => $eventData,
        ]);

        $numericTestId = (int) ($testId ?? 0);

        if ($numericTestId > 0) {
            if (!isset($this->proctorRooms[$numericTestId])) {
                return;
            }
            foreach ($this->proctorRooms[$numericTestId] as $conn) {
                $conn->send($message);
            }
            return;
        }

        foreach ($this->proctorRooms as $room) {
            foreach ($room as $conn) {
                $conn->send($message);
            }
        }
    }

    public function broadcastHeartbeat()
    {
        $message = $this->encodeWsFrame([
            'event'          => 'heartbeat',
            'type'           => 'heartbeat',
            'pubsub_healthy' => $this->pubSubHealthy,
            'timestamp'      => $this->now(),
            'data'           => [
                'time'           => date('H:i:s', $this->now()),
                'pubsub_healthy' => $this->pubSubHealthy,
            ],
        ]);

        foreach ($this->clients as $conn) {
            $conn->send($message);
        }
    }

    public function pruneStaleConnections()
    {
        $now            = $this->now();
        $staleThreshold = 90; // 3x heartbeat interval (30s)
        $stale          = [];

        foreach ($this->clients as $conn) {
            if (($now - (int) ($conn->lastPong ?? 0)) > $staleThreshold) {
                $stale[] = $conn;
            }
        }

        foreach ($stale as $conn) {
            $this->closeAndDetach($conn);
        }

        $this->validateStudentSessionsAsync($now);
        $this->validateProctorSessionsAsync();
    }

    private function validateStudentSessionsAsync(int $now): void
    {
        if (!$this->asyncRedis) {
            return;
        }

        $students = [];
        foreach ($this->clients as $conn) {
            if (($conn->role ?? '') !== 'student' || empty($conn->userId) || !empty($conn->sessionValidateInFlight)) {
                continue;
            }
            $students[] = $conn;
        }

        foreach ($students as $conn) {
            $userId      = (int) $conn->userId;
            $wsToken     = is_string($conn->wsToken ?? null) ? $conn->wsToken : '';
            $loginToken  = is_string($conn->loginToken ?? null) && $conn->loginToken !== '' ? $conn->loginToken : null;
            $authVersion = SessionInvalidation::normalizeVersion($conn->authVersion ?? 1);

            $conn->sessionValidateInFlight = true;

            $this->asyncRedis->get(SessionInvalidation::stateKey($userId))->then(
                function ($rawAuthState) use ($conn, $userId, $wsToken, $loginToken, $authVersion, $now) {
                    if (!$this->isOpenConnection($conn)) {
                        return;
                    }

                    $authState = WebSocketToken::parseAuthStateJson($rawAuthState);
                    if (!WebSocketToken::isTokenAllowedByAuthState(['user_id' => $userId, 'auth_version' => $authVersion], $authState)) {
                        $this->closeAndDetach($conn);
                        return;
                    }

                    return $this->asyncRedis->get(StudentIdleSession::idleKey($userId))->then(
                        function ($rawIdle) use ($conn, $userId, $wsToken, $loginToken, $now) {
                            if (!$this->isOpenConnection($conn)) {
                                return;
                            }

                            $idleState = StudentIdleSession::parseIdleStateJson($rawIdle);
                            if ($idleState !== null && $loginToken === null && !StudentIdleSession::isWsConnectionAllowed($idleState, null, null, $now)) {
                                $this->closeAndDetach($conn);
                                return;
                            }

                            $storedLoginPromise = $loginToken !== null
                                ? $this->asyncRedis->get("user_login_token:{$userId}")
                                : resolve(null);

                            return $storedLoginPromise->then(
                                function ($rawStoredLoginToken) use ($conn, $wsToken, $loginToken, $idleState, $now) {
                                    if (!$this->isOpenConnection($conn)) {
                                        return;
                                    }

                                    $storedLoginToken = is_string($rawStoredLoginToken) && $rawStoredLoginToken !== ''
                                        ? $rawStoredLoginToken
                                        : null;

                                    if (!StudentIdleSession::isWsConnectionAllowed($idleState, $loginToken, $storedLoginToken, $now)) {
                                        $this->closeAndDetach($conn);
                                        return;
                                    }

                                    if ($wsToken !== '') {
                                        return $this->asyncRedis->get(WebSocketToken::studentTokenKey($wsToken))->then(
                                            function ($rawWsToken) use ($conn): void {
                                                if ($this->isOpenConnection($conn) && (!is_string($rawWsToken) || $rawWsToken === '')) {
                                                    $this->closeAndDetach($conn);
                                                }
                                            }
                                        );
                                    }
                                }
                            );
                        }
                    );
                }
            )->catch(function (\Throwable $e): void {
                log_message('warning', 'Async Redis error on student WS prune (' . get_class($e) . ')');
            })->finally(function () use ($conn): void {
                $conn->sessionValidateInFlight = false;
            });
        }
    }

    private function validateProctorSessionsAsync(): void
    {
        if (!$this->asyncRedis) {
            return;
        }

        $proctors = [];
        foreach ($this->clients as $conn) {
            if (($conn->role ?? '') !== 'proctor' || !empty($conn->proctorValidateInFlight)) {
                continue;
            }
            $proctors[] = $conn;
        }

        foreach ($proctors as $conn) {
            $userId       = (int) ($conn->userId ?? 0);
            $proctorToken = is_string($conn->proctorToken ?? null) ? $conn->proctorToken : '';
            $authVersion  = SessionInvalidation::normalizeVersion($conn->authVersion ?? 1);

            if ($userId <= 0 || $proctorToken === '') {
                $this->closeAndDetach($conn);
                continue;
            }

            $conn->proctorValidateInFlight = true;

            $this->asyncRedis->get(WebSocketToken::proctorTokenKey($proctorToken))->then(
                function ($rawToken) use ($conn, $userId, $authVersion) {
                    if (!$this->isOpenConnection($conn)) {
                        return;
                    }

                    if (!is_string($rawToken) || $rawToken === '') {
                        $this->closeAndDetach($conn);
                        return;
                    }

                    return $this->asyncRedis->get(SessionInvalidation::stateKey($userId))->then(
                        function ($rawAuthState) use ($conn, $userId, $authVersion): void {
                            if (!$this->isOpenConnection($conn)) {
                                return;
                            }

                            $authState = WebSocketToken::parseAuthStateJson($rawAuthState);
                            if (!WebSocketToken::isTokenAllowedByAuthState(['user_id' => $userId, 'auth_version' => $authVersion], $authState)) {
                                $this->closeAndDetach($conn);
                            }
                        }
                    );
                }
            )->catch(function (\Throwable $e): void {
                log_message('warning', 'Async Redis error on proctor WS prune (' . get_class($e) . ')');
            })->finally(function () use ($conn): void {
                $conn->proctorValidateInFlight = false;
            });
        }
    }

    private function now(): int
    {
        return (int) ($this->clock)();
    }

    private function isOpenConnection(ConnectionInterface $conn): bool
    {
        return empty($conn->closed) && $this->clients->contains($conn);
    }

    private function closeAndDetach(ConnectionInterface $conn): void
    {
        $wasAlreadyClosed = !empty($conn->closed);
        $this->detachConnection($conn);
        if (!$wasAlreadyClosed) {
            $conn->close();
        }
    }

    private function detachConnection(ConnectionInterface $conn): void
    {
        $conn->closed = true;
        $this->clients->detach($conn);

        $role = $conn->role ?? '';
        if ($role === 'proctor') {
            $this->removeFromIndex($this->proctorRooms, (int) ($conn->testId ?? 0), $conn);
            $this->removeFromIndex($this->proctorUserConnections, (int) ($conn->userId ?? 0), $conn);
            return;
        }

        if ($role === 'student' || !empty($conn->userId)) {
            $userId    = (int) ($conn->userId ?? 0);
            $testId    = (int) ($conn->testId ?? 0);
            $attemptId = $conn->attemptId ?? null;

            $this->removeFromIndex($this->userConnections, $userId, $conn);
            $this->removeFromIndex($this->testConnections, $testId, $conn);

            $hasOtherSameTestConn = false;
            foreach ($this->userConnections[$userId] ?? [] as $other) {
                if ((int) ($other->testId ?? 0) === $testId && empty($other->closed)) {
                    $hasOtherSameTestConn = true;
                    break;
                }
            }

            if ($testId > 0 && !$hasOtherSameTestConn) {
                $this->clearWsPresence($testId, $userId);
                if (empty($conn->disconnectedNotified)) {
                    $conn->disconnectedNotified = true;
                    $this->broadcastToProctors([
                        'event'      => 'student_disconnected',
                        'user_id'    => $userId,
                        'attempt_id' => $attemptId,
                        'test_id'    => $testId,
                    ], $testId);
                }
            }
        }
    }

    public static function wsPresenceKey(int $testId): string
    {
        return "ws_presence:{$testId}";
    }

    private function touchWsPresence(int $testId, int $userId, int $now): void
    {
        if ($testId <= 0 || $userId <= 0 || !$this->asyncRedis) {
            return;
        }
        if (!method_exists($this->asyncRedis, 'hset') && !method_exists($this->asyncRedis, '__call')) {
            return;
        }

        $this->activeWsPresenceTestIds[$testId] = true;
        $key     = self::wsPresenceKey($testId);
        $promise = $this->asyncRedis->hset($key, (string) $userId, (string) $now);
        if (is_object($promise) && method_exists($promise, 'then')) {
            $promise->then(
                function () use ($key) {
                    if (method_exists($this->asyncRedis, 'expire') || method_exists($this->asyncRedis, '__call')) {
                        return $this->asyncRedis->expire($key, self::WS_PRESENCE_TTL_SECONDS);
                    }
                    return null;
                },
                static fn (\Throwable $e) => null
            );
        }
    }

    private function clearWsPresence(int $testId, int $userId): void
    {
        if ($testId <= 0 || $userId <= 0 || !$this->asyncRedis) {
            return;
        }
        if (!method_exists($this->asyncRedis, 'hdel') && !method_exists($this->asyncRedis, '__call')) {
            return;
        }

        $promise = $this->asyncRedis->hdel(self::wsPresenceKey($testId), (string) $userId);
        if (is_object($promise) && method_exists($promise, 'then')) {
            $promise->then(null, static fn (\Throwable $e) => null);
        }
    }

    /**
     * Bersihkan seluruh hash `ws_presence:{testId}` saat proses WebSocket server dimatikan
     * agar daftar hadir real-time tidak tertinggal sampai TTL 120s habis.
     */
    public function clearAllWsPresenceSync(?object $syncRedis = null): int
    {
        $testIds = $this->activeWsPresenceTestIds;
        foreach ($this->testConnections as $tid => $conns) {
            if ((int) $tid > 0 && !empty($conns)) {
                $testIds[(int) $tid] = true;
            }
        }
        foreach ($this->clients as $conn) {
            $tid = (int) ($conn->testId ?? 0);
            if ($tid > 0 && empty($conn->isProctor)) {
                $testIds[$tid] = true;
            }
        }

        if (empty($testIds) || $syncRedis === null) {
            $this->activeWsPresenceTestIds = [];
            return 0;
        }

        $deleted = 0;
        foreach (array_keys($testIds) as $tid) {
            try {
                $syncRedis->del(self::wsPresenceKey((int) $tid));
                $deleted++;
            } catch (\Throwable $e) {
                log_message('warning', 'WebSocketServerHandler::clearAllWsPresenceSync gagal hapus test ' . $tid . ': ' . $e->getMessage());
            }
        }
        $this->activeWsPresenceTestIds = [];

        return $deleted;
    }

    /**
     * @param array<int, list<ConnectionInterface>> $index
     */
    private function removeFromIndex(array &$index, int $key, ConnectionInterface $target): void
    {
        if ($key <= 0 || !isset($index[$key])) {
            return;
        }

        foreach ($index[$key] as $idx => $existing) {
            if ($existing === $target) {
                unset($index[$key][$idx]);
            }
        }

        if (empty($index[$key])) {
            unset($index[$key]);
        } else {
            $index[$key] = array_values($index[$key]);
        }
    }
}
