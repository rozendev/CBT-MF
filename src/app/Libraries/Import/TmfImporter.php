<?php

namespace App\Libraries\Import;

use App\Libraries\InlineImageExtractor;
use App\Libraries\TmfImport\TmfArchiveParser;
use App\Libraries\TmfImport\TmfQuestionMapper;
use App\Libraries\UserAuthState;
use App\Models\AnswerModel;
use App\Models\GroupModel;
use App\Models\ModuleModel;
use App\Models\QuestionModel;
use App\Models\SubjectModel;
use App\Models\UserModel;

/**
 * Background importer for migrating TMF / TCExam (.xml, .json, .sql) data into CBT-MF.
 *
 * Runs inside the isolated `import-worker` container via `ImportQueue`.
 * Supports dry-run analysis (`options.dry_run = true`) and idempotent commit.
 */
final class TmfImporter
{
    private const BATCH_SIZE        = 100;
    private const MAX_REPORTED_ROWS = 80;
    private const TYPE_NAMES        = [
        1 => 'Pilihan Ganda (1 Benar)',
        2 => 'Pilihan Ganda Kompleks',
        3 => 'Esai / Isian Singkat',
        4 => 'Menjodohkan / Urutan',
        5 => 'Benar / Salah',
    ];

    private ModuleModel $moduleModel;
    private SubjectModel $subjectModel;
    private QuestionModel $questionModel;
    private AnswerModel $answerModel;
    private UserModel $userModel;
    private GroupModel $groupModel;

    public function __construct()
    {
        $this->moduleModel   = new ModuleModel();
        $this->subjectModel  = new SubjectModel();
        $this->questionModel = new QuestionModel();
        $this->answerModel   = new AnswerModel();
        $this->userModel     = new UserModel();
        $this->groupModel    = new GroupModel();
    }

    public function process(array $job, callable $checkpoint): array
    {
        $actorId          = (int) ($job['owner'] ?? 0);
        $opts             = is_array($job['options'] ?? null) ? $job['options'] : [];
        $dryRun           = ! empty($opts['dry_run']);
        $importQuestions  = ($opts['import_questions'] ?? true) !== false;
        $importStudents   = ! empty($opts['import_students']);
        $mcmaMode         = ($opts['mcma_mode'] ?? 'type2') === 'type5' ? 'type5' : 'type2';
        $targetModuleOpt  = trim((string) ($opts['target_module_id'] ?? 'preserve'));
        $fallbackPassword = (string) ($opts['fallback_password'] ?? '');
        $extHint          = strtolower((string) ($opts['extension'] ?? pathinfo((string) $job['source'], PATHINFO_EXTENSION)));

        $checkpoint(['phase' => 'parsing', 'processed' => 0, 'total' => 0]);

        try {
            $parsed = (new TmfArchiveParser())->parseFile((string) $job['source'], $extHint);
        } catch (\Throwable $e) {
            throw new ImportFailure($e->getMessage(), false, 400);
        }

        // Map and validate all questions upfront
        $mappedModules   = [];
        $typeBreakdown   = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $totalRawQ       = 0;
        $acceptedQCount  = 0;
        $duplicateQCount = 0;
        $skippedQuestions = [];
        $warningsList     = [];

        $overrideModule = null;
        if ($targetModuleOpt !== '' && $targetModuleOpt !== 'preserve' && ctype_digit($targetModuleOpt)) {
            $overrideModule = $this->moduleModel->find((int) $targetModuleOpt);
            if (! $overrideModule) {
                throw new ImportFailure('Modul tujuan yang dipilih tidak ditemukan.');
            }
        }

        if ($importQuestions) {
            foreach ($parsed['modules'] as $mod) {
                $modName = mb_substr(trim((string) ($mod['name'] ?? 'Modul TMF')), 0, 255) ?: 'Modul TMF';
                if ($overrideModule !== null) {
                    $modName = (string) $overrideModule->name;
                }

                $existingModId = $overrideModule !== null
                    ? (int) $overrideModule->id
                    : $this->findExistingModuleId($modName);

                $mappedSubjects = [];
                foreach ($mod['subjects'] ?? [] as $sub) {
                    $subName = mb_substr(trim((string) ($sub['name'] ?? 'Subjek TMF')), 0, 255) ?: 'Subjek TMF';
                    $existingSubId = $existingModId > 0 ? $this->findExistingSubjectId($existingModId, $subName) : 0;
                    $existingFingerprints = $existingSubId > 0 ? $this->loadSubjectFingerprints($existingSubId) : [];
                    $seenInBatch = [];

                    $acceptedForSub = [];
                    foreach ($sub['questions'] ?? [] as $idx => $rawQ) {
                        $totalRawQ++;
                        $mapped = TmfQuestionMapper::map($rawQ, $mcmaMode);
                        $label  = "{$modName} › {$subName} (#" . ($idx + 1) . ')';

                        foreach ($mapped['warnings'] as $w) {
                            if (count($warningsList) < self::MAX_REPORTED_ROWS) {
                                $warningsList[] = "{$label}: {$w}";
                            }
                        }

                        if (! $mapped['ok'] || ! isset($mapped['question'])) {
                            if (count($skippedQuestions) < self::MAX_REPORTED_ROWS) {
                                $skippedQuestions[] = [
                                    'lokasi' => $label,
                                    'alasan' => $mapped['reason'] ?? 'Soal tidak valid.',
                                ];
                            }
                            continue;
                        }

                        $fp = TmfQuestionMapper::fingerprint($mapped['question']);
                        if (isset($existingFingerprints[$fp]) || isset($seenInBatch[$fp])) {
                            $duplicateQCount++;
                            continue;
                        }

                        $seenInBatch[$fp]       = true;
                        $qType                  = (int) $mapped['question']['type'];
                        $typeBreakdown[$qType]  = ($typeBreakdown[$qType] ?? 0) + 1;
                        $acceptedForSub[]       = $mapped['question'];
                        $acceptedQCount++;
                    }

                    if ($acceptedForSub !== [] || ($sub['questions'] ?? []) !== []) {
                        $mappedSubjects[] = [
                            'name'        => $subName,
                            'description' => mb_substr(trim((string) ($sub['description'] ?? '')), 0, 1000),
                            'enabled'     => ! empty($sub['enabled']),
                            'questions'   => $acceptedForSub,
                        ];
                    }
                }

                if ($mappedSubjects !== []) {
                    $mappedModules[] = [
                        'name'     => $modName,
                        'enabled'  => ! empty($mod['enabled']),
                        'subjects' => $mappedSubjects,
                    ];
                }
            }
        }

        // Analyze students & groups
        $rawStudents       = $importStudents ? $parsed['students'] : [];
        $rawGroups         = $importStudents ? $parsed['groups'] : [];
        $studentsMissingPw = 0;
        $studentDupCount   = 0;
        $studentsReady     = [];

        if ($importStudents && $rawStudents !== []) {
            foreach ($rawStudents as $stu) {
                $uname = mb_substr(trim((string) ($stu['username'] ?? '')), 0, 100);
                if (mb_strlen($uname) < 3) {
                    continue;
                }
                $existingUser = $this->userModel->withDeleted()->where('username', $uname)->first();
                if ($existingUser && empty($existingUser->deleted_at)) {
                    $studentDupCount++;
                    continue;
                }
                if ($stu['password_hash'] === null) {
                    $studentsMissingPw++;
                }
                $studentsReady[] = $stu;
            }

            if (! $dryRun && $studentsMissingPw > 0 && strlen($fallbackPassword) < 6) {
                throw new ImportFailure(
                    "Terdapat {$studentsMissingPw} akun siswa tanpa hash sandi (ekspor XML/JSON tidak menyertakan password). Isi 'Kata Sandi Default Siswa' minimal 6 karakter.",
                    false,
                    400
                );
            }
        }

        $typeSummaryNamed = [];
        foreach (self::TYPE_NAMES as $code => $label) {
            $typeSummaryNamed[] = [
                'type'  => $code,
                'label' => $label,
                'count' => $typeBreakdown[$code] ?? 0,
            ];
        }

        if ($dryRun) {
            $checkpoint(['phase' => 'completed', 'processed' => $totalRawQ, 'total' => $totalRawQ]);

            return [
                'status'              => 'preview_ready',
                'format'              => $parsed['format'],
                'modules_found'       => count($parsed['modules']),
                'subjects_found'      => array_sum(array_map(static fn ($m) => count($m['subjects'] ?? []), $parsed['modules'])),
                'questions_total'     => $totalRawQ,
                'questions_ready'     => $acceptedQCount,
                'questions_duplicate' => $duplicateQCount,
                'questions_skipped'   => count($skippedQuestions),
                'type_breakdown'      => $typeSummaryNamed,
                'groups_found'        => count($rawGroups),
                'students_total'      => count($rawStudents),
                'students_ready'      => count($studentsReady),
                'students_duplicate'  => $studentDupCount,
                'students_need_pw'    => $studentsMissingPw,
                'skipped_samples'     => $skippedQuestions,
                'warnings'            => $warningsList,
                'module_preview'      => array_slice(array_map(static fn ($m) => [
                    'name'           => $m['name'],
                    'subjects_count' => count($m['subjects']),
                    'questions_new'  => array_sum(array_map(static fn ($s) => count($s['questions']), $m['subjects'])),
                ], $mappedModules), 0, 30),
            ];
        }

        // ── COMMIT PHASE ──
        $totalWork = $acceptedQCount + count($studentsReady);
        $processed = 0;
        $checkpoint(['phase' => 'saving', 'processed' => 0, 'total' => max(1, $totalWork)]);

        $db           = \Config\Database::connect();
        $imgExtractor = new InlineImageExtractor();
        $insertedQ    = 0;
        $createdMods  = 0;
        $createdSubs  = 0;

        if ($importQuestions && $acceptedQCount > 0) {
            $db->resetTransStatus();
            $db->transException(true);
            if (! $db->transBegin()) {
                throw new ImportFailure('Database sementara tidak tersedia.', true);
            }

            try {
                foreach ($mappedModules as $mod) {
                    [$modId, $isNewMod] = $overrideModule !== null
                        ? [(int) $overrideModule->id, false]
                        : $this->resolveOrCreateModule($mod['name'], $actorId, $mod['enabled']);
                    if ($isNewMod) {
                        $createdMods++;
                    }

                    foreach ($mod['subjects'] as $sub) {
                        if ($sub['questions'] === []) {
                            continue;
                        }
                        [$subId, $isNewSub] = $this->resolveOrCreateSubject($modId, $sub['name'], $sub['description'], $actorId, $sub['enabled']);
                        if ($isNewSub) {
                            $createdSubs++;
                        }

                        foreach (array_chunk($sub['questions'], self::BATCH_SIZE) as $qChunk) {
                            $answerBatch = [];
                            foreach ($qChunk as $q) {
                                $descHtml = $imgExtractor->process($q['description']);
                                $explHtml = $q['explanation'] !== '' ? $imgExtractor->process($q['explanation']) : null;

                                $qId = $this->questionModel->skipValidation(true)->insert([
                                    'subject_id'  => $subId,
                                    'type'        => $q['type'],
                                    'answer_mode' => $q['answer_mode'],
                                    'description' => $descHtml,
                                    'explanation' => $explHtml,
                                    'difficulty'  => $q['difficulty'],
                                    'timer'       => $q['timer'] > 0 ? $q['timer'] : null,
                                    'auto_next'   => $q['auto_next'],
                                    'is_enabled'  => $q['is_enabled'],
                                ], true);

                                if ($qId === false || (int) $qId < 1) {
                                    throw new ImportFailure('Gagal menyimpan butir soal TMF ke database.');
                                }

                                foreach ($q['answers'] as $ans) {
                                    $ansDesc = ($q['type'] === 1 || $q['type'] === 2)
                                        ? $imgExtractor->process($ans['description'])
                                        : $ans['description'];

                                    $answerBatch[] = [
                                        'question_id' => (int) $qId,
                                        'description' => $ansDesc,
                                        'is_correct'  => (int) $ans['is_correct'],
                                        'is_enabled'  => 1,
                                        'position'    => (int) $ans['position'],
                                    ];
                                }

                                $insertedQ++;
                                $processed++;
                            }

                            if ($answerBatch !== [] && $this->answerModel->skipValidation(true)->insertBatch($answerBatch, null, self::BATCH_SIZE) === false) {
                                throw new ImportFailure('Gagal menyimpan opsi jawaban soal TMF.');
                            }

                            $checkpoint([
                                'phase'      => 'saving',
                                'processed'  => $processed,
                                'total'      => max(1, $totalWork),
                                'success'    => $insertedQ,
                                'duplicates' => $duplicateQCount,
                            ]);
                        }
                    }
                }

                if (! $db->transStatus() || ! $db->transCommit()) {
                    throw new ImportFailure('Transaksi migrasi bank soal TMF gagal disimpan.', true);
                }
            } catch (\Throwable $e) {
                try {
                    $db->transRollback();
                } catch (\Throwable $ignored) {
                }
                throw $e;
            }
        }

        // Import Groups & Students (each student atomic, pre-hashing fallback password once if needed!)
        $insertedStudents = 0;
        $createdGroups    = 0;
        $failedStudents   = 0;

        if ($importStudents && ($rawGroups !== [] || $studentsReady !== [])) {
            $groupIdMap = [];
            foreach ($rawGroups as $gName) {
                $gName = mb_substr(trim($gName), 0, 255);
                if ($gName === '') {
                    continue;
                }
                [$gid, $isNewG] = $this->resolveOrCreateGroup($gName);
                $groupIdMap[$gName] = $gid;
                if ($isNewG) {
                    $createdGroups++;
                }
            }

            $prehashedFallback = $studentsMissingPw > 0
                ? $this->userModel->hashPasswordManually($fallbackPassword)
                : null;

            foreach ($studentsReady as $stu) {
                try {
                    $outcome = $this->persistMigratedStudent($stu, $groupIdMap, $prehashedFallback);
                    if ($outcome === 'inserted') {
                        $insertedStudents++;
                    } else {
                        $studentDupCount++;
                    }
                } catch (\Throwable $e) {
                    $failedStudents++;
                }
                $processed++;
                if ($processed % 25 === 0) {
                    $checkpoint([
                        'phase'     => 'saving',
                        'processed' => $processed,
                        'total'     => max(1, $totalWork),
                        'success'   => $insertedQ + $insertedStudents,
                    ]);
                }
            }
        }

        $checkpoint(['phase' => 'completed', 'processed' => $totalWork, 'total' => max(1, $totalWork)]);

        return [
            'status'              => 'success',
            'format'              => $parsed['format'],
            'modules_created'     => $createdMods,
            'subjects_created'    => $createdSubs,
            'questions_inserted'  => $insertedQ,
            'questions_duplicate' => $duplicateQCount,
            'questions_skipped'   => count($skippedQuestions),
            'type_breakdown'      => $typeSummaryNamed,
            'groups_created'      => $createdGroups,
            'students_inserted'   => $insertedStudents,
            'students_duplicate'  => $studentDupCount,
            'students_failed'     => $failedStudents,
            'warnings'            => $warningsList,
            'skipped_samples'     => $skippedQuestions,
        ];
    }

    private function findExistingModuleId(string $name): int
    {
        $row = $this->moduleModel->where('name', $name)->first();

        return $row ? (int) $row->id : 0;
    }

    private function findExistingSubjectId(int $moduleId, string $name): int
    {
        $row = $this->subjectModel->where('module_id', $moduleId)->where('name', $name)->first();

        return $row ? (int) $row->id : 0;
    }

    /**
     * @return array<string, bool>
     */
    private function loadSubjectFingerprints(int $subjectId): array
    {
        $questions = $this->questionModel->where('subject_id', $subjectId)->findAll();
        if ($questions === []) {
            return [];
        }

        $qIds    = array_map(static fn ($q) => (int) $q->id, $questions);
        $ansRows = [];
        foreach (array_chunk($qIds, 200) as $idChunk) {
            $rows = $this->answerModel->whereIn('question_id', $idChunk)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
            foreach ($rows as $r) {
                $ansRows[(int) $r->question_id][] = [
                    'description' => (string) $r->description,
                    'is_correct'  => (int) $r->is_correct,
                ];
            }
        }

        $out = [];
        foreach ($questions as $q) {
            $fp = TmfQuestionMapper::fingerprint([
                'type'        => (int) $q->type,
                'answer_mode' => (string) ($q->answer_mode ?? 'exact'),
                'description' => (string) $q->description,
                'answers'     => $ansRows[(int) $q->id] ?? [],
            ]);
            $out[$fp] = true;
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveOrCreateModule(string $name, int $actorId, bool $enabled): array
    {
        $existing = $this->moduleModel->withDeleted()->where('name', $name)->first();
        if ($existing) {
            if ($existing->deleted_at !== null) {
                $this->moduleModel->reuseDeletedModule((int) $existing->id, [
                    'user_id'    => $actorId,
                    'is_enabled' => $enabled ? 1 : 0,
                ]);
            }

            return [(int) $existing->id, false];
        }

        $id = $this->moduleModel->skipValidation(true)->insert([
            'name'       => $name,
            'is_enabled' => $enabled ? 1 : 0,
            'user_id'    => $actorId,
        ], true);

        if ($id === false || (int) $id < 1) {
            throw new ImportFailure("Gagal membuat modul '{$name}'.");
        }

        return [(int) $id, true];
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveOrCreateSubject(int $moduleId, string $name, string $desc, int $actorId, bool $enabled): array
    {
        $existing = $this->subjectModel->withDeleted()->where('module_id', $moduleId)->where('name', $name)->first();
        if ($existing) {
            if ($existing->deleted_at !== null) {
                $this->subjectModel->reuseDeletedSubject((int) $existing->id, [
                    'user_id'    => $actorId,
                    'is_enabled' => $enabled ? 1 : 0,
                ]);
            }

            return [(int) $existing->id, false];
        }

        $id = $this->subjectModel->skipValidation(true)->insert([
            'module_id'   => $moduleId,
            'name'        => $name,
            'description' => $desc !== '' ? $desc : null,
            'is_enabled'  => $enabled ? 1 : 0,
            'user_id'     => $actorId,
        ], true);

        if ($id === false || (int) $id < 1) {
            throw new ImportFailure("Gagal membuat subjek '{$name}'.");
        }

        return [(int) $id, true];
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveOrCreateGroup(string $name): array
    {
        $existing = $this->groupModel->withDeleted()->where('name', $name)->first();
        if ($existing) {
            if (! empty($existing->deleted_at)) {
                $this->groupModel->update((int) $existing->id, ['deleted_at' => null]);
            }

            return [(int) $existing->id, false];
        }

        $id = $this->groupModel->skipValidation(true)->insert([
            'name' => $name,
        ], true);

        if ($id === false || (int) $id < 1) {
            throw new ImportFailure("Gagal membuat grup kelas '{$name}'.");
        }

        return [(int) $id, true];
    }

    /**
     * @param array<string, mixed> $stu
     * @param array<string, int>   $groupIdMap
     */
    private function persistMigratedStudent(array $stu, array &$groupIdMap, ?string $prehashedFallback): string
    {
        $db    = \Config\Database::connect();
        $uname = mb_substr(trim((string) $stu['username']), 0, 100);

        $existing = $this->userModel->withDeleted()->where('username', $uname)->first();
        if ($existing && empty($existing->deleted_at)) {
            return 'duplicate';
        }

        $email = isset($stu['email']) && is_string($stu['email']) && filter_var($stu['email'], FILTER_VALIDATE_EMAIL)
            ? $stu['email']
            : null;
        if ($email !== null) {
            $emailOwner = $this->userModel->where('email', $email)->first();
            if ($emailOwner && (! $existing || (int) $emailOwner->id !== (int) $existing->id)) {
                $email = null; // drop colliding email rather than failing student import
            }
        }

        $regNo = isset($stu['registration_number']) && is_string($stu['registration_number'])
            ? mb_substr(trim($stu['registration_number']), 0, 100)
            : null;
        if ($regNo === '') {
            $regNo = null;
        }
        if ($regNo !== null) {
            $regOwner = $this->userModel->where('registration_number', $regNo)->first();
            if ($regOwner && (! $existing || (int) $regOwner->id !== (int) $existing->id)) {
                $regNo = null;
            }
        }

        $pwHash = $stu['password_hash'] ?? $prehashedFallback;
        if (! is_string($pwHash) || $pwHash === '') {
            throw new ImportFailure('Hash kata sandi siswa kosong.');
        }

        $rowData = [
            'username'            => $uname,
            'password'            => $pwHash,
            'email'               => $email,
            'firstname'           => mb_substr(trim((string) ($stu['firstname'] ?? $uname)), 0, 100) ?: $uname,
            'lastname'            => mb_substr(trim((string) ($stu['lastname'] ?? '')), 0, 100),
            'registration_number' => $regNo,
            'role'                => 'siswa',
            'is_active'           => 1,
        ];

        $db->resetTransStatus()->transException(true);
        if (! $db->transBegin()) {
            throw new ImportFailure('Database sementara tidak tersedia.', true);
        }

        try {
            if ($existing) {
                $uid = (int) $existing->id;
                $this->userModel->builder()
                    ->set('auth_version', 'auth_version + 1', false)
                    ->where('id', $uid)
                    ->update($rowData + [
                        'deleted_at'       => null,
                        'cred_grace_until' => null,
                        'updated_at'       => date('Y-m-d H:i:s'),
                    ]);
                $db->table('user_groups')->where('user_id', $uid)->delete();
            } else {
                $inserted = $this->userModel->skipValidation(true)->insert($rowData + [
                    'auth_version' => 1,
                    'cred_version' => 1,
                ], true);
                if ($inserted === false || (int) $inserted < 1) {
                    throw new ImportFailure('Gagal menyisipkan akun siswa.');
                }
                $uid = (int) $inserted;
            }

            foreach ($stu['groups'] ?? [] as $gName) {
                $gName = mb_substr(trim((string) $gName), 0, 255);
                if ($gName === '') {
                    continue;
                }
                if (! isset($groupIdMap[$gName])) {
                    [$gid]              = $this->resolveOrCreateGroup($gName);
                    $groupIdMap[$gName] = $gid;
                }
                $this->groupModel->addUserToGroup($uid, $groupIdMap[$gName]);
            }

            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new ImportFailure('Transaksi siswa gagal disimpan.', true);
            }

            if ($existing) {
                UserAuthState::invalidateCache($uid);
            }

            return 'inserted';
        } catch (\Throwable $e) {
            $db->transRollback();
            if ((int) $e->getCode() === 1062) {
                return 'duplicate';
            }
            throw $e;
        }
    }
}
