<?php

namespace Tests\Hardening;

use App\Libraries\RedisClient;
use App\Libraries\RedisConnectionConfig;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use PHPUnit\Framework\TestCase;

abstract class HardeningDbTestCase extends TestCase
{
    protected ?BaseConnection $db = null;
    protected ?string $prevDefaultGroup = null;
    protected ?\Redis $redis = null;
    protected InMemoryTestSession $testSession;

    private array $origGet = [];
    private array $origPost = [];
    private array $origRequest = [];
    private array $origServer = [];
    private int $origObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origObLevel = ob_get_level();
        $this->origGet     = $_GET;
        $this->origPost    = $_POST;
        $this->origRequest = $_REQUEST;
        $this->origServer  = $_SERVER;

        RedisClient::reset();
        Services::resetSingle('cache');
        Services::resetSingle('validation');
        Services::resetSingle('request');
        Services::resetSingle('incomingrequest');
        Services::resetSingle('response');
        Services::resetSingle('superglobals');

        $this->testSession = new InMemoryTestSession();
        Services::injectMock('session', $this->testSession);

        $dbConfig               = config('Database');
        $this->prevDefaultGroup = $dbConfig->defaultGroup;
        $dbConfig->defaultGroup = 'default';

        $this->db = \Config\Database::connect('default');
        $this->db->resetTransStatus();
        $this->aliasTestsDatabaseConnection($this->db);

        if (!$this->db->transBegin()) {
            $this->fail('Gagal memulai transaksi database pengujian.');
        }

        $this->redis = $this->connectRawRedis();
        if ($this->redis !== null && $this->isIsolatedTestRedis()) {
            $this->flushIsolatedRedis();
        }
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->origObLevel) {
            ob_end_clean();
        }

        if ($this->db !== null) {
            try {
                while ($this->db->transDepth > 0) {
                    $this->db->transRollback();
                }
            } catch (\Throwable $e) {
                // Abaikan jika transaksi sudah ditutup oleh subproses/rollback internal.
            }
            $this->restoreTestsDatabaseConnection();
        }

        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }

        if ($this->redis !== null) {
            if ($this->isIsolatedTestRedis()) {
                try {
                    $this->flushIsolatedRedis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
            try {
                $this->redis->close();
            } catch (\Throwable $e) {
                // Ignore close error
            }
            $this->redis = null;
        }

        RedisClient::reset();
        Services::resetSingle('cache');
        Services::resetSingle('validation');
        Services::resetSingle('session');
        Services::resetSingle('request');
        Services::resetSingle('incomingrequest');
        Services::resetSingle('response');
        Services::resetSingle('superglobals');

        $_GET     = $this->origGet;
        $_POST    = $this->origPost;
        $_REQUEST = $this->origRequest;
        $_SERVER  = $this->origServer;

        parent::tearDown();
    }

    protected function aliasTestsDatabaseConnection(?BaseConnection $conn): void
    {
        $ref  = new \ReflectionClass(DatabaseConfig::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances          = $prop->getValue();
        $instances['tests'] = $conn;
        $prop->setValue(null, $instances);
    }

    protected function restoreTestsDatabaseConnection(): void
    {
        $ref  = new \ReflectionClass(DatabaseConfig::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances = $prop->getValue();
        unset($instances['tests']);
        $prop->setValue(null, $instances);
    }

    protected function isIsolatedTestRedis(): bool
    {
        $host = RedisConnectionConfig::fromEnvironment()->host;
        return $host === 'cbt_test_redis' || getenv('CBT_TEST_FLUSH_REDIS') === '1';
    }

    protected function connectRawRedis(): ?\Redis
    {
        try {
            $cfg   = RedisConnectionConfig::fromEnvironment();
            $redis = new \Redis();
            if (!$redis->connect($cfg->host, $cfg->port, 2)) {
                return null;
            }
            if ($cfg->password !== '' && !$redis->auth($cfg->password)) {
                return null;
            }
            return $redis;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function flushIsolatedRedis(): void
    {
        if ($this->redis === null) {
            return;
        }
        $this->redis->select(0);
        $this->redis->flushDB();
        $this->redis->select(1);
        $this->redis->flushDB();
        $this->redis->select(0);
    }

    protected function actingAs(int $userId, string $role, array $extra = []): void
    {
        $this->testSession->destroy();
        $this->testSession->set(array_merge([
            'logged_in'    => true,
            'user_id'      => $userId,
            'role'         => $role,
            'username'     => $extra['username'] ?? "user_{$userId}",
            'firstname'    => $extra['firstname'] ?? 'User',
            'lastname'     => $extra['lastname'] ?? (string) $userId,
            'auth_version' => $extra['auth_version'] ?? 1,
            'cred_version' => $extra['cred_version'] ?? 1,
            'login_token'  => $extra['login_token'] ?? bin2hex(random_bytes(8)),
        ], $extra));
    }

    /**
     * Dispatch a CI4 controller method with explicit HTTP method, post/get/json, headers, and IP.
     *
     * @param class-string $controllerClass
     * @return ResponseInterface|string
     */
    protected function dispatchController(
        string $controllerClass,
        string $methodName,
        array $args = [],
        array $options = []
    ): ResponseInterface|string {
        $httpMethod = strtoupper((string) ($options['method'] ?? 'GET'));
        $uri        = (string) ($options['uri'] ?? '/');
        $post       = (array) ($options['post'] ?? []);
        $get        = (array) ($options['get'] ?? []);
        $headers    = (array) ($options['headers'] ?? []);
        $ip         = (string) ($options['ip'] ?? '127.0.0.1');
        $rawBody    = $options['body'] ?? null;

        if (isset($options['json'])) {
            $rawBody = json_encode($options['json'], JSON_UNESCAPED_UNICODE);
            $headers['Content-Type'] ??= 'application/json';
        }

        if (!empty($options['ajax'])) {
            $headers['X-Requested-With'] ??= 'XMLHttpRequest';
        }

        $_GET     = $get;
        $_POST    = $post;
        $_REQUEST = array_merge($get, $post);
        $_SERVER  = array_merge($this->origServer, [
            'REQUEST_METHOD' => $httpMethod,
            'REMOTE_ADDR'    => $ip,
            'REQUEST_URI'    => $uri,
        ]);

        if (isset($options['server']) && is_array($options['server'])) {
            $_SERVER = array_merge($_SERVER, $options['server']);
        }

        foreach ($headers as $hName => $hVal) {
            $serverKey           = 'HTTP_' . strtoupper(str_replace('-', '_', $hName));
            $_SERVER[$serverKey] = (string) $hVal;
        }
        if (isset($headers['Content-Type'])) {
            $_SERVER['CONTENT_TYPE'] = (string) $headers['Content-Type'];
        } else {
            unset($_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_CONTENT_TYPE']);
        }

        Services::injectMock('superglobals', new \CodeIgniter\Superglobals($_SERVER, $_GET, $_POST));

        $request = new IncomingRequest(
            config('App'),
            new SiteURI(config('App'), ltrim($uri, '/')),
            is_string($rawBody) ? $rawBody : null,
            new UserAgent()
        );
        $request->setMethod(strtolower($httpMethod));
        $request->setGlobal('get', $_GET);
        $request->setGlobal('post', $_POST);
        $request->setGlobal('request', $_REQUEST);
        $request->setGlobal('server', $_SERVER);
        foreach ($headers as $hName => $hVal) {
            $request->setHeader((string) $hName, (string) $hVal);
        }

        $response = new Response(config('App'));

        Services::injectMock('request', $request);
        Services::injectMock('incomingrequest', $request);
        Services::injectMock('response', $response);
        Services::resetSingle('validation');

        $controller = new $controllerClass();
        $controller->initController($request, $response, Services::logger());

        $result = $controller->{$methodName}(...$args);
        if ($result instanceof ResponseInterface) {
            return $result;
        }

        $response->setBody((string) $result);
        return $response;
    }

    protected function uniqueTag(string $prefix = 't'): string
    {
        return $prefix . '_' . bin2hex(random_bytes(5));
    }

    protected function createUser(string $role = 'siswa', array $overrides = []): int
    {
        $tag = $this->uniqueTag('u');
        $now = date('Y-m-d H:i:s');
        $data = array_merge([
            'username'            => $tag,
            'email'               => "{$tag}@example.test",
            'password'            => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
            'role'                => $role,
            'firstname'           => 'First',
            'lastname'            => $tag,
            'is_active'           => 1,
            'auth_version'        => 1,
            'cred_version'        => 1,
            'login_attempts'      => 0,
            'created_at'          => $now,
            'updated_at'          => $now,
        ], $overrides);

        $this->db->table('users')->insert($data);
        return (int) $this->db->insertID();
    }

    protected function createGroup(?string $name = null): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('groups')->insert([
            'name'        => $name ?? $this->uniqueTag('grp'),
            'description' => 'Test group',
            'is_active'   => 1,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        return (int) $this->db->insertID();
    }

    protected function addUserToGroup(int $userId, int $groupId): void
    {
        $this->db->table('user_groups')->insert([
            'user_id'    => $userId,
            'group_id'   => $groupId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function createModule(int $userId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('modules')->insert(array_merge([
            'name'       => $this->uniqueTag('mod'),
            'is_enabled' => 1,
            'user_id'    => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
        return (int) $this->db->insertID();
    }

    protected function createSubject(int $userId, int $moduleId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('subjects')->insert(array_merge([
            'module_id'   => $moduleId,
            'name'        => $this->uniqueTag('subj'),
            'description' => 'Test subject',
            'is_enabled'  => 1,
            'user_id'     => $userId,
            'created_at'  => $now,
            'updated_at'  => $now,
        ], $overrides));
        return (int) $this->db->insertID();
    }

    protected function createTopic(int $subjectId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('topics')->insert(array_merge([
            'subject_id'  => $subjectId,
            'name'        => $this->uniqueTag('topic'),
            'description' => 'Test topic',
            'created_at'  => $now,
            'updated_at'  => $now,
        ], $overrides));
        return (int) $this->db->insertID();
    }

    protected function createQuestion(int $subjectId, ?int $topicId = null, array $overrides = []): int
    {
        $now  = date('Y-m-d H:i:s');
        $type = (int) ($overrides['type'] ?? 1);
        $this->db->table('questions')->insert(array_merge([
            'subject_id'     => $subjectId,
            'topic_id'       => $topicId,
            'description'    => 'Soal uji ' . $this->uniqueTag('q'),
            'explanation'    => 'Pembahasan',
            'type'           => $type,
            'answer_mode'    => 'single',
            'difficulty'     => 1,
            'is_enabled'     => 1,
            'position'       => 1,
            'timer'          => 0,
            'is_fullscreen'  => 0,
            'inline_answers' => 0,
            'auto_next'      => 0,
            'created_at'     => $now,
            'updated_at'     => $now,
        ], $overrides));
        $qId = (int) $this->db->insertID();

        if ($type !== 3) {
            $this->db->table('answers')->insertBatch([
                [
                    'question_id' => $qId,
                    'description' => 'Opsi Benar',
                    'is_correct'  => 1,
                    'is_enabled'  => 1,
                    'position'    => 1,
                    'weight'      => 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ],
                [
                    'question_id' => $qId,
                    'description' => 'Opsi Salah',
                    'is_correct'  => 0,
                    'is_enabled'  => 1,
                    'position'    => 2,
                    'weight'      => 0,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ],
            ]);
        }

        return $qId;
    }

    protected function createTest(int $userId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('tests')->insert(array_merge([
            'name'                   => $this->uniqueTag('test'),
            'description'            => 'Ujian hardening',
            'begin_time'             => date('Y-m-d H:i:s', time() - 3600),
            'end_time'               => date('Y-m-d H:i:s', time() + 3600),
            'duration_minutes'       => 60,
            'ip_range'               => '*',
            'password'               => '',
            'results_visible'        => 1,
            'report_visible'         => 1,
            'show_score_after_exam'  => 1,
            'show_correct_answers'   => 1,
            'allow_review'           => 1,
            'score_right'            => 1.0,
            'score_wrong'            => 0.0,
            'score_unanswered'       => 0.0,
            'max_score'              => 100.0,
            'passing_score'          => 70.0,
            'random_questions'       => 0,
            'random_answers'         => 0,
            'show_menu'              => 1,
            'allow_noanswer'         => 1,
            'mcma_partial_score'     => 0,
            'is_repeatable'          => 0,
            'auto_logout_on_timeout' => 0,
            'auto_submit_on_cheat'   => 0,
            'require_kiosk'          => 0,
            'is_enabled'             => 1,
            'user_id'                => $userId,
            'exam_mode'              => 'dynamic',
            'created_at'             => $now,
            'updated_at'             => $now,
        ], $overrides));
        return (int) $this->db->insertID();
    }

    protected function attachSubjectToTest(int $testId, int $subjectId, int $quantity = 1, int $type = 1, int $difficulty = 1, ?int $topicId = null): int
    {
        $now    = date('Y-m-d H:i:s');
        $setRow = [
            'test_id'       => $testId,
            'question_type' => $type,
            'difficulty'    => $difficulty,
            'quantity'      => $quantity,
            'num_answers'   => 2,
            'created_at'    => $now,
        ];
        if ($topicId !== null) {
            $setRow['topic_id'] = $topicId;
        }
        $this->db->table('test_subject_sets')->insert($setRow);
        $setId = (int) $this->db->insertID();

        $this->db->table('test_subjects')->insert([
            'test_subject_set_id' => $setId,
            'subject_id'          => $subjectId,
        ]);

        return $setId;
    }

    protected function assignGroupToTest(int $testId, int $groupId): void
    {
        $this->db->table('test_groups')->insert([
            'test_id'  => $testId,
            'group_id' => $groupId,
        ]);
    }

    protected function createAttempt(int $testId, int $userId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('test_attempts')->insert(array_merge([
            'test_id'        => $testId,
            'user_id'        => $userId,
            'attempt_number' => 1,
            'status'         => 1,
            'cheat_strikes'  => 0,
            'score'          => 0,
            'started_at'     => $now,
            'created_at'     => $now,
            'updated_at'     => $now,
        ], $overrides));
        $id = (int) $this->db->insertID();
        (new \App\Models\TestAttemptModel())->clearCacheForAttempt($id, $testId, $userId);
        return $id;
    }

    protected function createTestLog(int $attemptId, int $questionId, array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('test_logs')->insert(array_merge([
            'test_attempt_id'     => $attemptId,
            'question_id'         => $questionId,
            'question_text'       => 'Pertanyaan uji',
            'question_type'       => 1,
            'question_difficulty' => 1,
            'answer_text'         => '',
            'score'               => 0,
            'display_order'       => 1,
            'num_answers'         => 2,
            'user_ip'             => '127.0.0.1',
            'created_at'          => $now,
            'updated_at'          => $now,
        ], $overrides));
        return (int) $this->db->insertID();
    }

    protected function setSetting(string $key, string $value, string $type = 'string', string $group = 'general'): void
    {
        $now      = date('Y-m-d H:i:s');
        $existing = $this->db->table('settings')->where('key', $key)->get()->getRow();
        if ($existing) {
            $this->db->table('settings')->where('id', $existing->id)->update([
                'value'      => $value,
                'updated_at' => $now,
            ]);
        } else {
            $this->db->table('settings')->insert([
                'key'        => $key,
                'value'      => $value,
                'type'       => $type,
                'group'      => $group,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Services::cache()->delete("setting_{$key}");
    }
}

class InMemoryTestSession extends \CodeIgniter\Session\Session
{
    public array $data = [];
    public array $flash = [];

    public function __construct()
    {
    }

    public function start()
    {
        return $this;
    }

    public function close()
    {
    }

    public function get(?string $key = null)
    {
        if ($key === null) {
            return $this->data;
        }
        return $this->data[$key] ?? null;
    }

    public function set($data, $value = null)
    {
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                $this->data[$k] = $v;
            }
            return;
        }
        $this->data[(string) $data] = $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function push(string $key, array $data)
    {
        $existing         = is_array($this->data[$key] ?? null) ? $this->data[$key] : [];
        $this->data[$key] = array_merge($existing, $data);
    }

    public function remove($key)
    {
        foreach ((array) $key as $k) {
            unset($this->data[$k]);
        }
    }

    public function destroy()
    {
        $this->data  = [];
        $this->flash = [];
    }

    public function setFlashdata($data, $value = null)
    {
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                $this->flash[$k] = $v;
            }
            return;
        }
        $this->flash[(string) $data] = $value;
    }

    public function getFlashdata(?string $key = null)
    {
        if ($key === null) {
            return $this->flash;
        }
        return $this->flash[$key] ?? null;
    }

    public function markAsFlashdata($key): bool
    {
        return true;
    }

    public function keepFlashdata($key)
    {
    }

    public function unmarkFlashdata($key)
    {
    }

    public function getFlashKeys(): array
    {
        return array_keys($this->flash);
    }

    public function regenerate(bool $destroy = false)
    {
    }

    public function stop()
    {
    }

    public function __get(string $key)
    {
        return $this->data[$key] ?? null;
    }

    public function __set(string $key, $value)
    {
        $this->data[$key] = $value;
    }

    public function __isset(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }
}
