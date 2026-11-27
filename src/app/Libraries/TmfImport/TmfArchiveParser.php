<?php

namespace App\Libraries\TmfImport;

/**
 * Pure read-only parser for TMF / TCExam exports (.xml, .json, and .sql dumps).
 *
 * Security invariant:
 * - NEVER executes SQL against MariaDB/MySQL. SQL dumps are tokenized purely as
 *   literal tuple streams in PHP memory.
 * - XML parsing blocks DTDs/external entities (XXE defense) before loading.
 */
final class TmfArchiveParser
{
    private const DEFAULT_COLUMNS = [
        'modules' => ['module_id', 'module_name', 'module_enabled', 'module_user_id', 'module_shared'],
        'subjects' => ['subject_id', 'subject_module_id', 'subject_name', 'subject_description', 'subject_enabled', 'subject_user_id'],
        'questions' => [
            'question_id', 'question_subject_id', 'question_description', 'question_explanation',
            'question_type', 'question_difficulty', 'question_enabled', 'question_position',
            'question_timer', 'question_fullscreen', 'question_inline_answers', 'question_auto_next',
            'question_random', 'question_similarity_correction',
        ],
        'answers' => [
            'answer_id', 'answer_question_id', 'answer_description', 'answer_explanation',
            'answer_isright', 'answer_enabled', 'answer_position', 'answer_keyboard_key', 'answer_weight',
        ],
        'user_groups' => ['group_id', 'group_name'],
        'usrgroups' => ['usrgrp_user_id', 'usrgrp_group_id'],
        'users' => [
            'user_id', 'user_name', 'user_password', 'user_email', 'user_regdate', 'user_ip',
            'user_firstname', 'user_lastname', 'user_birthdate', 'user_birthplace',
            'user_regnumber', 'user_ssn', 'user_level', 'user_verifycode', 'user_otpkey',
            'user_groups_import', 'user_livescore',
        ],
    ];

    /**
     * @return array{
     *   format: string,
     *   modules: list<array<string, mixed>>,
     *   groups: list<string>,
     *   students: list<array<string, mixed>>
     * }
     */
    private const MAX_TREE_EXPORT_BYTES    = 32 * 1024 * 1024; // 32 MiB guard for in-memory XML/JSON DOM inside 224M worker
    private const MAX_SQL_FILE_BYTES       = 128 * 1024 * 1024; // 128 MiB streaming ceiling
    private const MAX_SQL_STATEMENT_BYTES  = 32 * 1024 * 1024;  // Bound single buffered SQL statement in RAM

    /**
     * @return array{
     *   format: string,
     *   modules: list<array<string, mixed>>,
     *   groups: list<string>,
     *   students: list<array<string, mixed>>,
     *   teachers?: list<array<string, mixed>>,
     *   users_total_raw?: int,
     *   users_skipped_system?: int
     * }
     */
    public function parseFile(string $path, ?string $extensionHint = null, ?callable $heartbeat = null): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException('Berkas TMF tidak ditemukan atau tidak dapat dibaca.');
        }

        $ext = strtolower($extensionHint ?? pathinfo($path, PATHINFO_EXTENSION));
        $head = (string) @file_get_contents($path, false, null, 0, 512);
        $trimmedHead = ltrim($head, "\xEF\xBB\xBF \t\r\n");

        if ($ext === 'json' || str_starts_with($trimmedHead, '{')) {
            return $this->parseJsonFile($path);
        }

        if ($ext === 'xml' || str_starts_with($trimmedHead, '<?xml') || str_starts_with($trimmedHead, '<tcexam')) {
            return $this->parseXmlFile($path);
        }

        if ($ext === 'sql' || preg_match('/(?:CREATE\s+TABLE|INSERT\s+INTO|--\s*MySQL|--\s*MariaDB|\/\*!)/i', $trimmedHead)) {
            return $this->parseSqlFile($path, $heartbeat);
        }

        throw new \RuntimeException('Format berkas tidak dikenali. Unggah berkas .xml, .json, atau .sql dari TMF/TCExam.');
    }

    private function parseJsonFile(string $path): array
    {
        $size = (int) @filesize($path);
        if ($size > self::MAX_TREE_EXPORT_BYTES) {
            throw new \RuntimeException('Berkas JSON melebihi batas memori worker (32 MB). Gunakan ekspor per modul atau unggah dump .sql.');
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || $raw === '') {
            throw new \RuntimeException('Berkas JSON kosong atau gagal dibaca.');
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('Berkas JSON TMF rusak: ' . $e->getMessage());
        }

        if (! is_array($decoded) || ! isset($decoded['body']) || ! is_array($decoded['body'])) {
            throw new \RuntimeException('Struktur JSON bukan hasil ekspor TMF/TCExam yang valid (elemen body tidak ditemukan).');
        }

        return $this->normalizeExportTree($decoded['body'], 'json');
    }

    private function parseXmlFile(string $path): array
    {
        $size = (int) @filesize($path);
        if ($size > self::MAX_TREE_EXPORT_BYTES) {
            throw new \RuntimeException('Berkas XML melebihi batas memori worker (32 MB). Gunakan ekspor per modul atau unggah dump .sql.');
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || $raw === '') {
            throw new \RuntimeException('Berkas XML kosong atau gagal dibaca.');
        }

        // XXE defense: reject DOCTYPE / ENTITY declarations outright
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', substr($raw, 0, 16384))) {
            throw new \RuntimeException('Berkas XML ditolak karena memuat deklarasi DOCTYPE/ENTITY eksternal.');
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($raw, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_PARSEHUGE);
            if ($xml === false) {
                $errs = libxml_get_errors();
                $first = isset($errs[0]) ? trim($errs[0]->message) : 'XML tidak valid';
                libxml_clear_errors();
                throw new \RuntimeException('Gagal membaca berkas XML TMF: ' . $first);
            }

            $rootName = strtolower($xml->getName());
            if (! in_array($rootName, ['tcexamquestions', 'tcexamusers'], true)) {
                throw new \RuntimeException("Root XML '{$rootName}' bukan format ekspor TCExam/TMF.");
            }

            $json = json_encode($xml, JSON_THROW_ON_ERROR);
            $arr  = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($arr) || ! isset($arr['body']) || ! is_array($arr['body'])) {
                throw new \RuntimeException('Elemen <body> pada XML TMF kosong atau tidak valid.');
            }

            return $this->normalizeExportTree($arr['body'], 'xml');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /**
     * Normalize SimpleXMLElement array tree (used by both XML and JSON TMF exports).
     *
     * @param array<string, mixed> $body
     */
    private function normalizeExportTree(array $body, string $format): array
    {
        $modules       = [];
        $groups        = [];
        $students      = [];
        $teachers      = [];
        $totalRawUsers = 0;
        $skippedSys    = 0;

        if (isset($body['module'])) {
            foreach ($this->asList($body['module']) as $mod) {
                if (! is_array($mod)) {
                    continue;
                }
                $modName = trim($this->scalarText($mod['name'] ?? 'Modul TMF'));
                if ($modName === '') {
                    $modName = 'Modul TMF';
                }

                $subjects = [];
                foreach ($this->asList($mod['subject'] ?? []) as $sub) {
                    if (! is_array($sub)) {
                        continue;
                    }
                    $subName = trim($this->scalarText($sub['name'] ?? 'Subjek TMF'));
                    if ($subName === '') {
                        $subName = 'Subjek TMF';
                    }

                    $questions = [];
                    foreach ($this->asList($sub['question'] ?? []) as $q) {
                        if (! is_array($q)) {
                            continue;
                        }
                        $answers = [];
                        foreach ($this->asList($q['answer'] ?? []) as $idx => $a) {
                            if (! is_array($a)) {
                                continue;
                            }
                            $answers[] = [
                                'description' => $this->scalarText($a['description'] ?? ''),
                                'explanation' => $this->scalarText($a['explanation'] ?? ''),
                                'is_right'    => $this->toBool($a['isright'] ?? false),
                                'enabled'     => $this->toBool($a['enabled'] ?? true),
                                'position'    => max(1, (int) ($this->scalarText($a['position'] ?? '') ?: ($idx + 1))),
                            ];
                        }

                        $questions[] = [
                            'type'           => $this->normalizeQuestionType($this->scalarText($q['type'] ?? 'single')),
                            'description'    => $this->scalarText($q['description'] ?? ''),
                            'explanation'    => $this->scalarText($q['explanation'] ?? ''),
                            'difficulty'     => max(1, min(10, (int) ($this->scalarText($q['difficulty'] ?? '1') ?: 1))),
                            'enabled'        => $this->toBool($q['enabled'] ?? true),
                            'position'       => max(0, (int) $this->scalarText($q['position'] ?? '0')),
                            'timer'          => max(0, (int) $this->scalarText($q['timer'] ?? '0')),
                            'fullscreen'     => $this->toBool($q['fullscreen'] ?? false),
                            'inline_answers' => $this->toBool($q['inline_answers'] ?? false),
                            'auto_next'      => $this->toBool($q['auto_next'] ?? false),
                            'answers'        => $answers,
                        ];
                    }

                    $subjects[] = [
                        'name'        => $subName,
                        'description' => $this->scalarText($sub['description'] ?? ''),
                        'enabled'     => $this->toBool($sub['enabled'] ?? true),
                        'questions'   => $questions,
                    ];
                }

                $modules[] = [
                    'name'     => $modName,
                    'enabled'  => $this->toBool($mod['enabled'] ?? true),
                    'subjects' => $subjects,
                ];
            }
        }

        if (isset($body['user'])) {
            $groupSet = [];
            foreach ($this->asList($body['user']) as $u) {
                if (! is_array($u)) {
                    continue;
                }
                $totalRawUsers++;
                $level    = (int) $this->scalarText($u['level'] ?? '1');
                $username = trim($this->scalarText($u['name'] ?? ''));
                if ($username === '' || $level < 1 || $level >= 10 || in_array(strtolower($username), ['anonymous', 'admin', 'livescore'], true)) {
                    $skippedSys++;
                    continue;
                }

                $record = [
                    'username'            => $username,
                    'password_hash'       => $this->validBcryptOrNull($this->scalarText($u['password'] ?? '')),
                    'tmf_card_password'   => $this->decodeTmfCardPassword($this->scalarText($u['ssn'] ?? '')),
                    'email'               => $this->nullIfEmpty($this->scalarText($u['email'] ?? '')),
                    'firstname'           => trim($this->scalarText($u['firstname'] ?? '')) ?: $username,
                    'lastname'            => trim($this->scalarText($u['lastname'] ?? '')),
                    'registration_number' => $this->nullIfEmpty($this->scalarText($u['regnumber'] ?? '')),
                    'groups'              => [],
                ];

                $uGroups = $this->extractGroupNames($u['group'] ?? null);
                $record['groups'] = $uGroups;

                if ($level >= 5) {
                    $teachers[] = $record;
                    continue;
                }

                foreach ($uGroups as $gName) {
                    $groupSet[$gName] = true;
                }
                $students[] = $record;
            }
            $groups = array_keys($groupSet);
        }

        return [
            'format'               => $format,
            'modules'              => $modules,
            'groups'               => $groups,
            'students'             => $students,
            'teachers'             => $teachers,
            'users_total_raw'      => $totalRawUsers,
            'users_skipped_system' => $skippedSys,
        ];
    }

    /**
     * Stream-parse a TMF/TCExam MySQL/MariaDB .sql dump as pure literal data.
     * Zero SQL execution.
     */
    private function parseSqlFile(string $path, ?callable $heartbeat = null): array
    {
        $size = (int) @filesize($path);
        if ($size > self::MAX_SQL_FILE_BYTES) {
            throw new \RuntimeException('Ukuran berkas .sql melebihi batas 128 MB.');
        }

        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            throw new \RuntimeException('Gagal membuka berkas SQL TMF.');
        }

        $tableSchemas = self::DEFAULT_COLUMNS;
        $rawModules   = [];
        $rawSubjects  = [];
        $rawQuestions = [];
        $rawAnswers   = [];
        $rawGroups    = [];
        $rawUsrGroups = [];
        $rawUsers     = [];

        $buffer    = '';
        $inString  = false;
        $quoteChr  = '';
        $escaped   = false;
        $lineCount = 0;

        try {
            while (! feof($fp)) {
                $line = fgets($fp);
                if ($line === false) {
                    break;
                }
                $lineCount++;
                if ($heartbeat !== null && ($lineCount % 1000) === 0) {
                    $heartbeat();
                }

                if (! $inString) {
                    $trim = ltrim($line);
                    if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#') || str_starts_with($trim, '/*')) {
                        continue;
                    }
                }

                $len = strlen($line);
                for ($i = 0; $i < $len; $i++) {
                    $ch = $line[$i];
                    $buffer .= $ch;

                    if ($inString) {
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($ch === '\\') {
                            $escaped = true;
                        } elseif ($ch === $quoteChr) {
                            if ($i + 1 < $len && $line[$i + 1] === $quoteChr) {
                                $buffer .= $line[++$i];
                            } else {
                                $inString = false;
                            }
                        }
                    } else {
                        if ($ch === '\'' || $ch === '"') {
                            $inString = true;
                            $quoteChr = $ch;
                        } elseif ($ch === ';') {
                            $this->consumeSqlStatement(
                                trim($buffer),
                                $tableSchemas,
                                $rawModules,
                                $rawSubjects,
                                $rawQuestions,
                                $rawAnswers,
                                $rawGroups,
                                $rawUsrGroups,
                                $rawUsers
                            );
                            $buffer = '';
                        }
                    }
                }

                // Discard irrelevant giant statements early; fail explicitly if a single relevant statement exceeds memory budget
                $bufLen = strlen($buffer);
                if ($bufLen > 120 && ! $this->isRelevantSqlPrefix($buffer)) {
                    if (! $inString && str_ends_with(rtrim($buffer), ';')) {
                        $buffer = '';
                    } elseif ($bufLen > 8 * 1024 * 1024) {
                        $buffer = 'IGNORE_STMT ';
                    }
                } elseif ($bufLen > self::MAX_SQL_STATEMENT_BYTES) {
                    throw new \RuntimeException('Satu perintah SQL terlalu besar (>32 MB) untuk memori worker. Ekspor ulang dump SQL dengan extended-insert per batch kecil.');
                }
            }
        } finally {
            fclose($fp);
        }

        if ($rawModules === [] && $rawSubjects === [] && $rawQuestions === [] && $rawUsers === []) {
            throw new \RuntimeException('Tidak ditemukan tabel TMF/TCExam (tce_modules, tce_questions, atau tce_users) di dalam berkas .sql ini.');
        }

        // Assemble hierarchy: answers -> questions -> subjects -> modules
        $answersByQ = [];
        foreach ($rawAnswers as $a) {
            $qid = (int) ($a['answer_question_id'] ?? 0);
            if ($qid <= 0) {
                continue;
            }
            $answersByQ[$qid][] = [
                'description' => (string) ($a['answer_description'] ?? ''),
                'explanation' => (string) ($a['answer_explanation'] ?? ''),
                'is_right'    => ((int) ($a['answer_isright'] ?? 0)) === 1,
                'enabled'     => ((int) ($a['answer_enabled'] ?? 1)) === 1,
                'position'    => max(1, (int) ($a['answer_position'] ?? (count($answersByQ[$qid] ?? []) + 1))),
            ];
        }

        $questionsBySub = [];
        foreach ($rawQuestions as $q) {
            $qid   = (int) ($q['question_id'] ?? 0);
            $subId = (int) ($q['question_subject_id'] ?? 0);
            if ($qid <= 0 || $subId <= 0) {
                continue;
            }
            $qAns = $answersByQ[$qid] ?? [];
            usort($qAns, static fn ($x, $y) => $x['position'] <=> $y['position']);

            $questionsBySub[$subId][] = [
                'type'           => $this->normalizeQuestionType((string) ($q['question_type'] ?? '1')),
                'description'    => (string) ($q['question_description'] ?? ''),
                'explanation'    => (string) ($q['question_explanation'] ?? ''),
                'difficulty'     => max(1, min(10, (int) ($q['question_difficulty'] ?? 1))),
                'enabled'        => ((int) ($q['question_enabled'] ?? 1)) === 1,
                'position'       => max(0, (int) ($q['question_position'] ?? 0)),
                'timer'          => max(0, (int) ($q['question_timer'] ?? 0)),
                'fullscreen'     => ((int) ($q['question_fullscreen'] ?? 0)) === 1,
                'inline_answers' => ((int) ($q['question_inline_answers'] ?? 0)) === 1,
                'auto_next'      => ((int) ($q['question_auto_next'] ?? 0)) === 1,
                'answers'        => $qAns,
            ];
        }

        $subjectsByMod = [];
        foreach ($rawSubjects as $s) {
            $subId = (int) ($s['subject_id'] ?? 0);
            $modId = (int) ($s['subject_module_id'] ?? 1);
            if ($subId <= 0) {
                continue;
            }
            $subjectsByMod[$modId][] = [
                'name'        => trim((string) ($s['subject_name'] ?? 'Subjek ' . $subId)) ?: ('Subjek ' . $subId),
                'description' => (string) ($s['subject_description'] ?? ''),
                'enabled'     => ((int) ($s['subject_enabled'] ?? 1)) === 1,
                'questions'   => $questionsBySub[$subId] ?? [],
            ];
        }

        $modules = [];
        if ($rawModules !== []) {
            foreach ($rawModules as $m) {
                $modId = (int) ($m['module_id'] ?? 0);
                if ($modId <= 0) {
                    continue;
                }
                $modules[] = [
                    'name'     => trim((string) ($m['module_name'] ?? 'Modul ' . $modId)) ?: ('Modul ' . $modId),
                    'enabled'  => ((int) ($m['module_enabled'] ?? 1)) === 1,
                    'subjects' => $subjectsByMod[$modId] ?? [],
                ];
                unset($subjectsByMod[$modId]);
            }
        }
        foreach ($subjectsByMod as $modId => $orphanSubjects) {
            $modules[] = [
                'name'     => 'Modul TMF ' . $modId,
                'enabled'  => true,
                'subjects' => $orphanSubjects,
            ];
        }

        // Assemble Groups, Students (level 1..4), and optional Teachers (level 5..9); skip level >= 10 & system accounts
        $groupNameById = [];
        foreach ($rawGroups as $g) {
            $gid   = (int) ($g['group_id'] ?? 0);
            $gname = $this->cleanGroupName((string) ($g['group_name'] ?? ''));
            if ($gid > 0 && $gname !== '') {
                $groupNameById[$gid] = $gname;
            }
        }

        $groupIdsByUser = [];
        foreach ($rawUsrGroups as $ug) {
            $uid = (int) ($ug['usrgrp_user_id'] ?? 0);
            $gid = (int) ($ug['usrgrp_group_id'] ?? 0);
            if ($uid > 0 && isset($groupNameById[$gid])) {
                $groupIdsByUser[$uid][] = $groupNameById[$gid];
            }
        }

        $students      = [];
        $teachers      = [];
        $studentGroups = [];
        $totalRawUsers = 0;
        $skippedSys    = 0;

        foreach ($rawUsers as $u) {
            $uid      = (int) ($u['user_id'] ?? 0);
            $level    = (int) ($u['user_level'] ?? 0);
            $username = trim((string) ($u['user_name'] ?? ''));
            if ($uid <= 0 || $username === '') {
                continue;
            }
            $totalRawUsers++;
            if ($level < 1 || $level >= 10 || in_array(strtolower($username), ['anonymous', 'admin', 'livescore'], true)) {
                $skippedSys++;
                continue;
            }

            $record = [
                'username'            => $username,
                'password_hash'       => $this->validBcryptOrNull((string) ($u['user_password'] ?? '')),
                'tmf_card_password'   => $this->decodeTmfCardPassword((string) ($u['user_ssn'] ?? '')),
                'email'               => $this->nullIfEmpty((string) ($u['user_email'] ?? '')),
                'firstname'           => trim((string) ($u['user_firstname'] ?? '')) ?: $username,
                'lastname'            => trim((string) ($u['user_lastname'] ?? '')),
                'registration_number' => $this->nullIfEmpty((string) ($u['user_regnumber'] ?? '')),
                'groups'              => [],
            ];

            $uGroups = array_values(array_unique($groupIdsByUser[$uid] ?? []));
            $record['groups'] = $uGroups;

            if ($level >= 5) {
                $teachers[] = $record;
                continue;
            }

            foreach ($uGroups as $gn) {
                $studentGroups[$gn] = true;
            }
            $students[] = $record;
        }

        return [
            'format'               => 'sql',
            'modules'              => $modules,
            'groups'               => array_keys($studentGroups),
            'students'             => $students,
            'teachers'             => $teachers,
            'users_total_raw'      => $totalRawUsers,
            'users_skipped_system' => $skippedSys,
        ];
    }

    private function isRelevantSqlPrefix(string $stmtStart): bool
    {
        $head = ltrim(substr($stmtStart, 0, 200));
        if (preg_match('/^(?:CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?(?:tce_|[a-z0-9]{1,8}_)?(modules|subjects|questions|answers|user_groups|usrgroups|users)`?\b/i', $head)) {
            return true;
        }
        // Still reading first tokens before table name appears
        return strlen($head) < 120;
    }

    /**
     * @param array<string, list<string>> $tableSchemas
     * @param list<array<string, mixed>>  $rawModules
     * @param list<array<string, mixed>>  $rawSubjects
     * @param list<array<string, mixed>>  $rawQuestions
     * @param list<array<string, mixed>>  $rawAnswers
     * @param list<array<string, mixed>>  $rawGroups
     * @param list<array<string, mixed>>  $rawUsrGroups
     * @param list<array<string, mixed>>  $rawUsers
     */
    private function consumeSqlStatement(
        string $stmt,
        array &$tableSchemas,
        array &$rawModules,
        array &$rawSubjects,
        array &$rawQuestions,
        array &$rawAnswers,
        array &$rawGroups,
        array &$rawUsrGroups,
        array &$rawUsers
    ): void {
        if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?[A-Za-z0-9_]*?(user_groups|usrgroups|modules|subjects|questions|answers|users)`?\s*\((.*)\)\s*ENGINE/is', $stmt, $mCreate)) {
            $kind = strtolower($mCreate[1]);
            $cols = [];
            foreach (preg_split('/\r?\n/', $mCreate[2]) as $colLine) {
                $colLine = trim($colLine);
                if (preg_match('/^`([A-Za-z0-9_]+)`\s+/i', $colLine, $mc)) {
                    $cols[] = strtolower($mc[1]);
                }
            }
            if ($cols !== []) {
                $tableSchemas[$kind] = $cols;
            }

            return;
        }

        if (! preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+`?[A-Za-z0-9_]*?(user_groups|usrgroups|modules|subjects|questions|answers|users)`?\s*(\([^)]+\))?\s*VALUES\s*(.+);$/is', $stmt, $mIns)) {
            return;
        }

        $kind = strtolower($mIns[1]);
        $cols = $tableSchemas[$kind] ?? self::DEFAULT_COLUMNS[$kind];
        if (! empty($mIns[2])) {
            $explicitCols = [];
            if (preg_match_all('/`?([A-Za-z0-9_]+)`?/', $mIns[2], $mc)) {
                foreach ($mc[1] as $c) {
                    $explicitCols[] = strtolower($c);
                }
            }
            if ($explicitCols !== []) {
                $cols = $explicitCols;
            }
        }

        $tuples = $this->parseSqlTuples($mIns[3]);
        foreach ($tuples as $tuple) {
            $assoc = [];
            foreach ($cols as $idx => $colName) {
                $assoc[$colName] = $tuple[$idx] ?? null;
            }
            match ($kind) {
                'modules'     => $rawModules[] = $assoc,
                'subjects'    => $rawSubjects[] = $assoc,
                'questions'   => $rawQuestions[] = $assoc,
                'answers'     => $rawAnswers[] = $assoc,
                'user_groups' => $rawGroups[] = $assoc,
                'usrgroups'   => $rawUsrGroups[] = $assoc,
                'users'       => $rawUsers[] = $assoc,
                default       => null,
            };
        }
    }

    /**
     * State-machine lexer for MySQL VALUES (...),(...) tuple lists.
     *
     * @return list<list<string|null>>
     */
    public function parseSqlTuples(string $valuesPart): array
    {
        $rows     = [];
        $len      = strlen($valuesPart);
        $i        = 0;

        while ($i < $len) {
            while ($i < $len && $valuesPart[$i] !== '(') {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            $i++; // skip '('

            $row = [];
            while ($i < $len) {
                while ($i < $len && ($valuesPart[$i] === ' ' || $valuesPart[$i] === "\t" || $valuesPart[$i] === "\r" || $valuesPart[$i] === "\n")) {
                    $i++;
                }
                if ($i >= $len) {
                    break;
                }

                $ch = $valuesPart[$i];
                if ($ch === '\'' || $ch === '"') {
                    $quote = $ch;
                    $i++;
                    $val = '';
                    while ($i < $len) {
                        $c = $valuesPart[$i];
                        if ($c === '\\' && $i + 1 < $len) {
                            $next = $valuesPart[++$i];
                            $val .= match ($next) {
                                'n'     => "\n",
                                'r'     => "\r",
                                't'     => "\t",
                                '0'     => "\0",
                                'Z'     => "\x1A",
                                default => $next,
                            };
                            $i++;
                        } elseif ($c === $quote) {
                            if ($i + 1 < $len && $valuesPart[$i + 1] === $quote) {
                                $val .= $quote;
                                $i += 2;
                            } else {
                                $i++;
                                break;
                            }
                        } else {
                            $val .= $c;
                            $i++;
                        }
                    }
                    $row[] = $val;
                } else {
                    $start = $i;
                    while ($i < $len && $valuesPart[$i] !== ',' && $valuesPart[$i] !== ')') {
                        $i++;
                    }
                    $rawTok = trim(substr($valuesPart, $start, $i - $start));
                    $row[]  = strtoupper($rawTok) === 'NULL' ? null : $rawTok;
                }

                while ($i < $len && ($valuesPart[$i] === ' ' || $valuesPart[$i] === "\t" || $valuesPart[$i] === "\r" || $valuesPart[$i] === "\n")) {
                    $i++;
                }
                if ($i < $len && $valuesPart[$i] === ',') {
                    $i++;
                } elseif ($i < $len && $valuesPart[$i] === ')') {
                    $i++;
                    break;
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param mixed $node
     * @return list<mixed>
     */
    private function asList(mixed $node): array
    {
        if (! is_array($node) || $node === []) {
            return [];
        }

        return array_is_list($node) ? $node : [$node];
    }

    private function scalarText(mixed $val): string
    {
        if (is_string($val) || is_int($val) || is_float($val)) {
            return (string) $val;
        }

        return '';
    }

    private function toBool(mixed $val): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        $s = strtolower(trim($this->scalarText($val)));

        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }

    private function normalizeQuestionType(string $raw): int
    {
        return match (strtolower(trim($raw))) {
            '1', 'single', 'mcsa'   => 1,
            '2', 'multiple', 'mcma' => 2,
            '3', 'text', 'essay'    => 3,
            '4', 'ordering', 'order'=> 4,
            default                 => 1,
        };
    }

    private function validBcryptOrNull(string $hash): ?string
    {
        $hash = trim($hash);
        if (preg_match('/^\$2[ayb]\$\d{2}\$[A-Za-z0-9.\/]{53}$/', $hash) === 1) {
            return $hash;
        }

        return null;
    }

    /**
     * Extract normalized group names from TMF XML/JSON `<group>` nodes.
     * Handles single scalar strings (`"group": "KELAS XII TKR"`), lists of strings,
     * and `<group id=".."><name>..</name></group>` objects while ignoring empty `@attributes`.
     *
     * @return list<string>
     */
    private function extractGroupNames(mixed $groupNode): array
    {
        if ($groupNode === null || $groupNode === '') {
            return [];
        }

        if (is_string($groupNode) || is_int($groupNode) || is_float($groupNode)) {
            $clean = $this->cleanGroupName((string) $groupNode);

            return $clean !== '' ? [$clean] : [];
        }

        if (! is_array($groupNode) || $groupNode === []) {
            return [];
        }

        $items = array_is_list($groupNode) ? $groupNode : [$groupNode];
        $out   = [];
        foreach ($items as $item) {
            $raw = '';
            if (is_string($item) || is_int($item) || is_float($item)) {
                $raw = (string) $item;
            } elseif (is_array($item)) {
                $raw = $this->scalarText($item['name'] ?? ($item[0] ?? ''));
            }
            $clean = $this->cleanGroupName($raw);
            if ($clean !== '') {
                $out[$clean] = true;
            }
        }

        return array_keys($out);
    }

    private function cleanGroupName(string $raw): string
    {
        $clean = trim($raw, " \t\r\n\"'");
        $clean = (string) preg_replace('/\s+/u', ' ', $clean);

        return trim($clean);
    }

    /**
     * Decode TMF's base64-encoded card password (`user_ssn`) strictly in memory
     * so it can be bcrypt-hashed on import without ever persisting plaintext.
     */
    private function decodeTmfCardPassword(string $ssn): ?string
    {
        $ssn = trim($ssn);
        if ($ssn === '' || strlen($ssn) > 128) {
            return null;
        }

        $decoded = base64_decode($ssn, true);
        if (! is_string($decoded)) {
            return null;
        }

        $decoded = trim($decoded);
        $len     = strlen($decoded);
        if ($len < 4 || $len > 64 || ! mb_check_encoding($decoded, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $decoded)) {
            return null;
        }

        return $decoded;
    }

    private function nullIfEmpty(string $val): ?string
    {
        $val = trim($val);

        return $val === '' ? null : $val;
    }
}
