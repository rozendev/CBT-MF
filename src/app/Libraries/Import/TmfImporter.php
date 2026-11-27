<?php

namespace App\Libraries\Import;

use App\Libraries\CredentialSheetExporter;
use App\Libraries\InlineImageExtractor;
use App\Libraries\PasswordGenerator;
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
        $importTeachers   = ! empty($opts['import_teachers']);
        $mcmaMode         = ($opts['mcma_mode'] ?? 'type5') === 'type2' ? 'type2' : 'type5';
        $targetModuleOpt  = trim((string) ($opts['target_module_id'] ?? 'preserve'));
        $targetGroupOpt   = trim((string) ($opts['target_group_id'] ?? 'preserve'));
        $newGroupName     = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($opts['new_group_name'] ?? ''))), 0, 255);
        $rawPwSource      = (string) ($opts['password_source'] ?? 'random_controlled');
        $passwordSource   = in_array($rawPwSource, ['random_controlled', 'tmf_ssn', 'fallback_only'], true) ? $rawPwSource : 'random_controlled';
        $pwGenOpts        = PasswordGenerator::normalizeOptions([
            'pattern' => $opts['pw_pattern'] ?? PasswordGenerator::PATTERN_LETTERS_DIGITS,
            'length'  => $opts['pw_length'] ?? 6,
            'prefix'  => $opts['pw_prefix'] ?? '',
        ]);
        $fallbackPassword = (string) ($opts['fallback_password'] ?? '');
        $extHint          = strtolower((string) ($opts['extension'] ?? pathinfo((string) $job['source'], PATHINFO_EXTENSION)));

        $checkpoint(['phase' => 'parsing', 'processed' => 0, 'total' => 0]);

        $lastBeatAt = 0.0;
        $beatFn     = static function () use ($checkpoint, &$lastBeatAt): void {
            $now = microtime(true);
            if (($now - $lastBeatAt) >= 5.0) {
                $lastBeatAt = $now;
                $checkpoint(['phase' => 'parsing', 'processed' => 0, 'total' => 0]);
            }
        };

        try {
            $parsed = (new TmfArchiveParser())->parseFile((string) $job['source'], $extHint, $beatFn);
        } catch (\Throwable $e) {
            throw new ImportFailure($e->getMessage(), false, 400);
        }

        // Map and validate all questions upfront
        $mappedModules    = [];
        $typeBreakdown    = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $totalRawQ        = 0;
        $acceptedQCount   = 0;
        $duplicateQCount  = 0;
        $skippedQuestions = [];
        $warningsList     = [];

        $overrideModule = null;
        if ($targetModuleOpt !== '' && $targetModuleOpt !== 'preserve' && ctype_digit($targetModuleOpt)) {
            $overrideModule = $this->moduleModel->find((int) $targetModuleOpt);
            if (! $overrideModule) {
                throw new ImportFailure('Modul tujuan yang dipilih tidak ditemukan.');
            }
        }

        $overrideGroupName = null;
        if ($importStudents) {
            if ($targetGroupOpt === 'new') {
                if ($newGroupName === '') {
                    throw new ImportFailure('Masukkan nama Grup Kelas baru terlebih dahulu.', false, 400);
                }
                $overrideGroupName = $newGroupName;
            } elseif ($targetGroupOpt !== '' && $targetGroupOpt !== 'preserve' && ctype_digit($targetGroupOpt)) {
                $existingGroup = $this->groupModel->find((int) $targetGroupOpt);
                if (! $existingGroup) {
                    throw new ImportFailure('Grup kelas tujuan yang dipilih tidak ditemukan.', false, 400);
                }
                $overrideGroupName = (string) $existingGroup->name;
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
                    $subName       = mb_substr(trim((string) ($sub['name'] ?? 'Subjek TMF')), 0, 255) ?: 'Subjek TMF';
                    $existingSubId = $existingModId > 0 ? $this->findExistingSubjectId($existingModId, $subName) : 0;
                    $existingSigs  = $existingSubId > 0 ? $this->loadSubjectSignatures($existingSubId) : ['exact' => [], 'content' => []];
                    $seenExact     = [];
                    $seenContent   = [];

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

                        $fp   = TmfQuestionMapper::fingerprint($mapped['question']);
                        $cSig = TmfQuestionMapper::contentSignature($mapped['question']);
                        if (
                            isset($existingSigs['exact'][$fp])
                            || isset($existingSigs['content'][$cSig])
                            || isset($seenExact[$fp])
                            || isset($seenContent[$cSig])
                        ) {
                            $duplicateQCount++;
                            continue;
                        }

                        $seenExact[$fp]        = true;
                        $seenContent[$cSig]    = true;
                        $qType                 = (int) $mapped['question']['type'];
                        $typeBreakdown[$qType] = ($typeBreakdown[$qType] ?? 0) + 1;
                        $acceptedForSub[]      = $mapped['question'];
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

        // Analyze students, groups & optional teachers
        $rawStudents       = $importStudents ? ($parsed['students'] ?? []) : [];
        $rawTeachers       = $importTeachers ? ($parsed['teachers'] ?? []) : [];
        $teachersFoundInFile = count($parsed['teachers'] ?? []);
        $usersTotalRaw     = (int) ($parsed['users_total_raw'] ?? (count($parsed['students'] ?? []) + $teachersFoundInFile));
        $usersSkippedSys   = (int) ($parsed['users_skipped_system'] ?? 0);

        $usersNeedFallbackPw = 0;
        $usersWithCardPw     = 0;
        $studentDupCount     = 0;
        $teacherDupCount     = 0;
        $studentsReady       = [];
        $teachersReady       = [];
        $effectiveGroups     = []; // groupName => student count
        $seenBatchUsernames  = [];
        $seenBatchEmails     = [];
        $seenBatchRegNos     = [];

        $checkAccountConflicts = function (array &$acc, string $roleLabel, int &$dupCounter) use (
            &$seenBatchUsernames,
            &$seenBatchEmails,
            &$seenBatchRegNos,
            &$warningsList
        ): bool {
            $uname    = mb_substr(trim((string) ($acc['username'] ?? '')), 0, 100);
            $unameKey = mb_strtolower($uname, 'UTF-8');

            if (isset($seenBatchUsernames[$unameKey])) {
                $dupCounter++;
                if (count($warningsList) < self::MAX_REPORTED_ROWS) {
                    $warningsList[] = "Akun {$roleLabel} '{$uname}' bentrok ganda di dalam berkas TMF (dilewati).";
                }
                return false;
            }
            $seenBatchUsernames[$unameKey] = true;

            // Cek hanya akun AKTIF (tidak menghidupkan ulang akun soft-deleted secara diam-diam)
            $existingActive = $this->userModel->where('username', $uname)->first();
            if ($existingActive) {
                $dupCounter++;
                if (count($warningsList) < self::MAX_REPORTED_ROWS) {
                    $warningsList[] = "Konflik username {$roleLabel} '{$uname}' sudah ada di sistem (dilewati).";
                }
                return false;
            }

            $email = isset($acc['email']) && is_string($acc['email']) && filter_var($acc['email'], FILTER_VALIDATE_EMAIL)
                ? trim($acc['email'])
                : null;
            if ($email !== null) {
                $emailKey   = mb_strtolower($email, 'UTF-8');
                $emailOwner = isset($seenBatchEmails[$emailKey]) ? true : ($this->userModel->where('email', $email)->first() !== null);
                if ($emailOwner) {
                    if (count($warningsList) < self::MAX_REPORTED_ROWS) {
                        $warningsList[] = "Konflik email '{$email}' pada akun '{$uname}' sudah dipakai akun lain (email dikosongkan agar akun tetap masuk).";
                    }
                    $acc['email'] = null;
                } else {
                    $seenBatchEmails[$emailKey] = true;
                }
            }

            $regNo = isset($acc['registration_number']) && is_string($acc['registration_number'])
                ? mb_substr(trim($acc['registration_number']), 0, 100)
                : null;
            if ($regNo === '') {
                $regNo = null;
            }
            if ($regNo !== null) {
                $regKey   = mb_strtolower($regNo, 'UTF-8');
                $regOwner = isset($seenBatchRegNos[$regKey]) ? true : ($this->userModel->where('registration_number', $regNo)->first() !== null);
                if ($regOwner) {
                    if (count($warningsList) < self::MAX_REPORTED_ROWS) {
                        $warningsList[] = "Konflik NIS/RegNo '{$regNo}' pada akun '{$uname}' sudah dipakai akun lain (NIS dikosongkan agar akun tetap masuk).";
                    }
                    $acc['registration_number'] = null;
                } else {
                    $seenBatchRegNos[$regKey] = true;
                }
            }

            return true;
        };

        if ($importStudents && $rawStudents !== []) {
            foreach ($rawStudents as $stu) {
                $uname = mb_substr(trim((string) ($stu['username'] ?? '')), 0, 100);
                if (mb_strlen($uname) < 3) {
                    continue;
                }
                if (! $checkAccountConflicts($stu, 'siswa', $studentDupCount)) {
                    continue;
                }

                if ($overrideGroupName !== null) {
                    $stu['groups'] = [$overrideGroupName];
                } elseif (empty($stu['groups']) && $newGroupName !== '') {
                    $stu['groups'] = [$newGroupName];
                }

                foreach ($stu['groups'] ?? [] as $gn) {
                    $gn = mb_substr(trim((string) $gn), 0, 255);
                    if ($gn !== '') {
                        $effectiveGroups[$gn] = ($effectiveGroups[$gn] ?? 0) + 1;
                    }
                }

                $hasBcrypt = ! empty($stu['password_hash']);
                $hasCardPw = ($passwordSource === 'tmf_ssn') && ! empty($stu['tmf_card_password']);
                if ($passwordSource === 'random_controlled') {
                    // Fresh controlled random password will be generated on commit
                } elseif ($hasCardPw && ! $hasBcrypt) {
                    $usersWithCardPw++;
                } elseif (! $hasBcrypt) {
                    $usersNeedFallbackPw++;
                }

                $stu['role']     = 'siswa';
                $studentsReady[] = $stu;
            }
        } elseif ($importStudents && $overrideGroupName !== null) {
            // Even if file has 0 new students or user only created group, track target group if students exist
            $effectiveGroups[$overrideGroupName] = 0;
        }

        if ($importTeachers && $rawTeachers !== []) {
            foreach ($rawTeachers as $tch) {
                $uname = mb_substr(trim((string) ($tch['username'] ?? '')), 0, 100);
                if (mb_strlen($uname) < 3) {
                    continue;
                }
                if (! $checkAccountConflicts($tch, 'guru', $teacherDupCount)) {
                    continue;
                }

                $hasBcrypt = ! empty($tch['password_hash']);
                $hasCardPw = ($passwordSource === 'tmf_ssn') && ! empty($tch['tmf_card_password']);
                if ($passwordSource === 'random_controlled') {
                    // Fresh controlled random password will be generated on commit
                } elseif ($hasCardPw && ! $hasBcrypt) {
                    $usersWithCardPw++;
                } elseif (! $hasBcrypt) {
                    $usersNeedFallbackPw++;
                }

                foreach ($tch['groups'] ?? [] as $gn) {
                    $gn = mb_substr(trim((string) $gn), 0, 255);
                    if ($gn !== '') {
                        $effectiveGroups[$gn] = ($effectiveGroups[$gn] ?? 0) + 1;
                    }
                }

                $tch['role']     = 'guru';
                $teachersReady[] = $tch;
            }
        }

        if (! $dryRun && $usersNeedFallbackPw > 0 && strlen($fallbackPassword) < 6) {
            throw new ImportFailure(
                "Terdapat {$usersNeedFallbackPw} akun tanpa sandi bcrypt maupun sandi kartu TMF. Isi 'Kata Sandi Default' minimal 6 karakter.",
                false,
                400
            );
        }

        ksort($effectiveGroups, SORT_NATURAL | SORT_FLAG_CASE);
        $groupPreview = [];
        foreach ($effectiveGroups as $gName => $stuCnt) {
            $existingG      = $this->groupModel->where('name', $gName)->first();
            $groupPreview[] = [
                'name'           => $gName,
                'students_count' => $stuCnt,
                'is_new'         => $existingG === null,
            ];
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
                'status'               => 'preview_ready',
                'format'               => $parsed['format'],
                'modules_found'        => count($parsed['modules']),
                'subjects_found'       => array_sum(array_map(static fn ($m) => count($m['subjects'] ?? []), $parsed['modules'])),
                'questions_total'      => $totalRawQ,
                'questions_ready'      => $acceptedQCount,
                'questions_duplicate'  => $duplicateQCount,
                'questions_skipped'    => count($skippedQuestions),
                'type_breakdown'       => $typeSummaryNamed,
                'users_total_raw'      => $usersTotalRaw,
                'users_skipped_system' => $usersSkippedSys,
                'teachers_in_file'     => $teachersFoundInFile,
                'teachers_ready'       => count($teachersReady),
                'teachers_duplicate'   => $teacherDupCount,
                'groups_found'         => count($effectiveGroups),
                'group_preview'        => array_slice($groupPreview, 0, 50),
                'students_total'       => count($rawStudents),
                'students_ready'       => count($studentsReady),
                'students_duplicate'   => $studentDupCount,
                'users_with_card_pw'   => $usersWithCardPw,
                'students_need_pw'     => $usersNeedFallbackPw,
                'password_source'      => $passwordSource,
                'skipped_samples'      => $skippedQuestions,
                'warnings'             => $warningsList,
                'module_preview'       => array_slice(array_map(static fn ($m) => [
                    'name'           => $m['name'],
                    'subjects_count' => count($m['subjects']),
                    'questions_new'  => array_sum(array_map(static fn ($s) => count($s['questions']), $m['subjects'])),
                ], $mappedModules), 0, 30),
            ];
        }

        // ── COMMIT PHASE ──
        $allAccountsReady = array_merge($studentsReady, $teachersReady);
        $totalWork        = $acceptedQCount + count($allAccountsReady);
        $processed        = 0;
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

            $writtenImages = [];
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
                                $descHtml = $imgExtractor->process($q['description'], true);
                                $explHtml = $q['explanation'] !== '' ? $imgExtractor->process($q['explanation'], true) : null;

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
                                        ? $imgExtractor->process($ans['description'], true)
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

                // Tulis gambar base64 ke disk tepat sebelum commit agar kegagalan DB tidak menyisakan berkas yatim
                $writtenImages = $imgExtractor->flushStaged();
                if (! $db->transStatus() || ! $db->transCommit()) {
                    throw new ImportFailure('Transaksi migrasi bank soal TMF gagal disimpan.', true);
                }
            } catch (\Throwable $e) {
                try {
                    $db->transRollback();
                } catch (\Throwable $ignored) {
                }
                InlineImageExtractor::discardPaths($writtenImages);
                throw $e;
            }
        }

        // Import Groups, Students, & Optional Teachers
        $insertedStudents    = 0;
        $insertedTeachers    = 0;
        $createdGroups       = 0;
        $failedAccounts      = 0;
        $exportedCredentials = [];
        $credentialToken     = null;

        if (($importStudents || $importTeachers) && ($effectiveGroups !== [] || $allAccountsReady !== [])) {
            $groupIdMap = [];
            foreach (array_keys($effectiveGroups) as $gName) {
                $gName = mb_substr(trim((string) $gName), 0, 255);
                if ($gName === '') {
                    continue;
                }
                [$gid, $isNewG]     = $this->resolveOrCreateGroup($gName);
                $groupIdMap[$gName] = $gid;
                if ($isNewG) {
                    $createdGroups++;
                }
            }

            $prehashedFallback = $usersNeedFallbackPw > 0
                ? $this->userModel->hashPasswordManually($fallbackPassword)
                : null;
            $cardPwMemo = [];

            foreach ($allAccountsReady as $acc) {
                try {
                    $plainForSheet = null;
                    $resolvedHash  = null;

                    if ($passwordSource === 'random_controlled') {
                        $plainForSheet = PasswordGenerator::generate($pwGenOpts);
                        $resolvedHash  = count($allAccountsReady) > 40
                            ? $this->hashPasswordFastBatch($plainForSheet)
                            : $this->userModel->hashPasswordManually($plainForSheet);
                    } else {
                        $resolvedHash = $acc['password_hash'] ?? null;
                        if (! is_string($resolvedHash) || $resolvedHash === '') {
                            if ($passwordSource === 'tmf_ssn' && ! empty($acc['tmf_card_password'])) {
                                $plainForSheet = (string) $acc['tmf_card_password'];
                                if (! isset($cardPwMemo[$plainForSheet])) {
                                    $cardPwMemo[$plainForSheet] = $this->userModel->hashPasswordManually($plainForSheet);
                                }
                                $resolvedHash = $cardPwMemo[$plainForSheet];
                            } else {
                                $plainForSheet = $fallbackPassword;
                                $resolvedHash  = $prehashedFallback;
                            }
                        }
                    }

                    $outcome = $this->persistMigratedAccount($acc, $groupIdMap, $resolvedHash, $createdGroups);
                    if ($outcome === 'inserted') {
                        if (($acc['role'] ?? 'siswa') === 'guru') {
                            $insertedTeachers++;
                        } else {
                            $insertedStudents++;
                        }

                        if (is_string($plainForSheet) && $plainForSheet !== '') {
                            $exportedCredentials[] = [
                                'username'  => (string) $acc['username'],
                                'password'  => $plainForSheet,
                                'firstname' => (string) ($acc['firstname'] ?? $acc['username']),
                                'lastname'  => (string) ($acc['lastname'] ?? ''),
                                'email'     => (string) ($acc['email'] ?? ''),
                                'group'     => implode(', ', $acc['groups'] ?? []),
                            ];
                        }
                    } else {
                        if (($acc['role'] ?? 'siswa') === 'guru') {
                            $teacherDupCount++;
                        } else {
                            $studentDupCount++;
                        }
                    }
                } catch (\Throwable $e) {
                    $failedAccounts++;
                }

                $processed++;
                if ($processed % 10 === 0) {
                    $checkpoint([
                        'phase'     => 'saving',
                        'processed' => $processed,
                        'total'     => max(1, $totalWork),
                        'success'   => $insertedQ + $insertedStudents + $insertedTeachers,
                    ]);
                }
            }

            if ($exportedCredentials !== [] && $actorId > 0) {
                $credentialToken = CredentialSheetExporter::saveForOwner($actorId, $exportedCredentials, 'tmf');
            }
        }

        try {
            $cache = service('cache');
            $cache->delete('admin_dashboard_chart');
            $guruIds = $db->table('users')->select('id')->where('role', 'guru')->where('deleted_at', null)->get()->getResultArray();
            foreach ($guruIds as $gRow) {
                $cache->delete('admin_dashboard_chart_guru_' . (int) $gRow['id']);
            }
        } catch (\Throwable $ignored) {
        }

        $checkpoint(['phase' => 'completed', 'processed' => $totalWork, 'total' => max(1, $totalWork)]);

        return [
            'status'                  => 'success',
            'format'                  => $parsed['format'],
            'modules_created'         => $createdMods,
            'subjects_created'        => $createdSubs,
            'questions_inserted'      => $insertedQ,
            'questions_duplicate'     => $duplicateQCount,
            'questions_skipped'       => count($skippedQuestions),
            'type_breakdown'          => $typeSummaryNamed,
            'groups_created'          => $createdGroups,
            'students_inserted'       => $insertedStudents,
            'teachers_inserted'       => $insertedTeachers,
            'students_duplicate'      => $studentDupCount,
            'teachers_duplicate'      => $teacherDupCount,
            'students_failed'         => $failedAccounts,
            'credential_export_token' => $credentialToken,
            'credential_export_count' => count($exportedCredentials),
            'warnings'                => $warningsList,
            'skipped_samples'         => $skippedQuestions,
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
     * @return array{exact: array<string, bool>, content: array<string, bool>}
     */
    private function loadSubjectSignatures(int $subjectId): array
    {
        $questions = $this->questionModel->where('subject_id', $subjectId)->findAll();
        if ($questions === []) {
            return ['exact' => [], 'content' => []];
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

        $exact   = [];
        $content = [];
        foreach ($questions as $q) {
            $shape = [
                'type'        => (int) $q->type,
                'answer_mode' => (string) ($q->answer_mode ?? 'exact'),
                'description' => (string) $q->description,
                'answers'     => $ansRows[(int) $q->id] ?? [],
            ];
            $exact[TmfQuestionMapper::fingerprint($shape)]      = true;
            $content[TmfQuestionMapper::contentSignature($shape)] = true;
        }

        return ['exact' => $exact, 'content' => $content];
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveOrCreateModule(string $name, int $actorId, bool $enabled): array
    {
        // Hanya cari modul AKTIF agar modul yang telah dihapus (soft-delete) tidak pernah hidup kembali diam-diam
        $existing = $this->moduleModel->where('name', $name)->first();
        if ($existing) {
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
        $existing = $this->subjectModel->where('module_id', $moduleId)->where('name', $name)->first();
        if ($existing) {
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
     * OWASP-compliant Argon2id (19 MiB, t=2, p=1) / Bcrypt hash for large batch generation
     * so 500+ unique random passwords complete in seconds while remaining 100% compatible with password_verify().
     */
    private function hashPasswordFastBatch(string $plain): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID, [
                'memory_cost' => 19456,
                'time_cost'   => 2,
                'threads'     => 1,
            ]);
        }

        return password_hash($plain, PASSWORD_DEFAULT, ['cost' => 10]);
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveOrCreateGroup(string $name): array
    {
        $existing = $this->groupModel->where('name', $name)->first();
        if ($existing) {
            if ((int) ($existing->is_active ?? 1) !== 1) {
                $this->groupModel->update((int) $existing->id, [
                    'is_active' => 1,
                ]);
            }

            return [(int) $existing->id, false];
        }

        $id = $this->groupModel->skipValidation(true)->insert([
            'name'      => $name,
            'is_active' => 1,
        ], true);

        if ($id === false || (int) $id < 1) {
            throw new ImportFailure("Gagal membuat grup kelas '{$name}'.");
        }

        return [(int) $id, true];
    }

    /**
     * @param array<string, mixed> $acc
     * @param array<string, int>   $groupIdMap
     */
    private function persistMigratedAccount(array $acc, array &$groupIdMap, ?string $pwHash, int &$createdGroups): string
    {
        $db    = \Config\Database::connect();
        $uname = mb_substr(trim((string) $acc['username']), 0, 100);
        $role  = ($acc['role'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';

        $existing = $this->userModel->where('username', $uname)->first();
        if ($existing) {
            return 'duplicate';
        }

        $email = isset($acc['email']) && is_string($acc['email']) && filter_var($acc['email'], FILTER_VALIDATE_EMAIL)
            ? $acc['email']
            : null;
        if ($email !== null) {
            $emailOwner = $this->userModel->where('email', $email)->first();
            if ($emailOwner) {
                $email = null;
            }
        }

        $regNo = isset($acc['registration_number']) && is_string($acc['registration_number'])
            ? mb_substr(trim($acc['registration_number']), 0, 100)
            : null;
        if ($regNo === '') {
            $regNo = null;
        }
        if ($regNo !== null) {
            $regOwner = $this->userModel->where('registration_number', $regNo)->first();
            if ($regOwner) {
                $regNo = null;
            }
        }

        if (! is_string($pwHash) || $pwHash === '') {
            throw new ImportFailure('Hash kata sandi akun kosong.');
        }

        $rowData = [
            'username'            => $uname,
            'password'            => $pwHash,
            'email'               => $email,
            'firstname'           => mb_substr(trim((string) ($acc['firstname'] ?? $uname)), 0, 100) ?: $uname,
            'lastname'            => mb_substr(trim((string) ($acc['lastname'] ?? '')), 0, 100),
            'registration_number' => $regNo,
            'role'                => $role,
            'is_active'           => 1,
        ];

        $db->resetTransStatus()->transException(true);
        if (! $db->transBegin()) {
            throw new ImportFailure('Database sementara tidak tersedia.', true);
        }

        try {
            $inserted = $this->userModel->skipValidation(true)->insert($rowData + [
                'auth_version' => 1,
                'cred_version' => 1,
            ], true);
            if ($inserted === false || (int) $inserted < 1) {
                throw new ImportFailure('Gagal menyisipkan akun pengguna.');
            }
            $uid = (int) $inserted;

            foreach ($acc['groups'] ?? [] as $gName) {
                $gName = mb_substr(trim((string) $gName), 0, 255);
                if ($gName === '') {
                    continue;
                }
                if (! isset($groupIdMap[$gName])) {
                    [$gid, $isNewG]     = $this->resolveOrCreateGroup($gName);
                    $groupIdMap[$gName] = $gid;
                    if ($isNewG) {
                        $createdGroups++;
                    }
                }
                $this->groupModel->addUserToGroup($uid, $groupIdMap[$gName]);
            }

            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new ImportFailure('Transaksi akun gagal disimpan.', true);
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
