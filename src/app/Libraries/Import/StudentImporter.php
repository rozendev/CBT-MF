<?php
namespace App\Libraries\Import;

use App\Models\UserModel;
use App\Models\GroupModel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class StudentImporter
{
    private const GROUP_HEADER_ALIASES = [
        'group',
        'groups',
        'grup',
        'grup siswa',
        'nama grup',
        'group name',
        'kelas',
        'nama kelas',
        'class',
        'rombel',
        'grup/kelas',
        'group/class',
        'group/kelas',
        'kelas/grup',
    ];

    private \Closure $writer;
    private int $createdGroups = 0;

    /** @var array<string, int> */
    private array $groupIdCache = [];

    public function __construct(?callable $writer = null, private int $pauseUs = 50000)
    {
        $this->writer = $writer === null ? $this->persist(...) : \Closure::fromCallable($writer);
    }

    public static function isGroupHeader(string $raw): bool
    {
        $clean = trim(str_replace("\xEF\xBB\xBF", '', $raw), " \t\r\n\"'");
        $clean = mb_strtolower($clean, 'UTF-8');
        $clean = str_replace(['_', '-'], ' ', $clean);
        $clean = (string) preg_replace('/\s*\/\s*/u', '/', $clean);
        $clean = (string) preg_replace('/\s+/u', ' ', trim($clean));

        return in_array($clean, self::GROUP_HEADER_ALIASES, true);
    }

    /**
     * Parse one or more group/class names from a spreadsheet cell (comma/semicolon separated).
     *
     * @return list<string>
     */
    public static function parseGroupNames(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '-') {
            return [];
        }

        $parts = preg_split('/[,;]+/u', $raw) ?: [];
        $seen  = [];
        $out   = [];

        foreach ($parts as $part) {
            $clean = trim($part, " \t\r\n\"'");
            $clean = (string) preg_replace('/\s+/u', ' ', $clean);
            $clean = mb_substr(trim($clean), 0, 255);

            if ($clean === '' || $clean === '-') {
                continue;
            }

            $key = mb_strtolower($clean, 'UTF-8');
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[]      = $clean;
            }
        }

        return $out;
    }

    public function process(array $job, callable $checkpoint): array
    {
        ImportUpload::checkArchive($job['source']);
        try {
            $reader = IOFactory::createReaderForFile($job['source']);
            $reader->setReadDataOnly(false)->setReadEmptyCells(false);
            foreach ($reader->listWorksheetInfo($job['source']) as $info) {
                if ($info['totalRows'] > 10001) throw new ImportFailure('Maksimal 10.000 baris siswa per file.');
                if ($info['totalColumns'] > 100) throw new ImportFailure('Maksimal 100 kolom per lembar Excel.');
            }
            $workbook = $reader->load($job['source']);
        } catch (ImportFailure $error) { throw $error; }
        catch (\Throwable $error) { throw new ImportFailure('File Excel tidak dapat dibaca. Periksa format dan isinya.'); }

        try {
            $sheet = $workbook->getActiveSheet();
            $lastRow = $sheet->getHighestDataRow();
            $groupCol = self::detectGroupColumn($sheet);
            $fallbackGroupId = (int) ($job['options']['group_id'] ?? 0);

            $this->groupIdCache = [];
            $progress = array_merge(
                ['cursor' => 1, 'processed' => 0, 'success' => 0, 'duplicates' => 0, 'failed' => 0, 'groups_created' => 0],
                $job['progress']
            );
            $this->createdGroups = (int) ($progress['groups_created'] ?? 0);
            $progress['total'] = max(0, $lastRow - 1);
            $checkpoint($progress);

            for ($index = max(2, $progress['cursor'] + 1); $index <= $lastRow; $index++) {
                $values = [];
                foreach (['A', 'B', 'C', 'D', 'E'] as $column) $values[] = trim((string) $sheet->getCell($column . $index)->getFormattedValue());
                [$username, $password, $firstname, $lastname, $email] = $values;
                $rawGroupCell = $groupCol !== null ? trim((string) $sheet->getCell($groupCol . $index)->getFormattedValue()) : '';
                $rowGroups = $groupCol !== null ? self::parseGroupNames($rawGroupCell) : [];

                if ($username !== '' && $password !== '' && $firstname !== '') {
                    try {
                        $outcome = ($this->writer)([
                            'username' => $username, 'password' => $password, 'firstname' => $firstname,
                            'lastname' => $lastname, 'email' => $email === '' ? null : $email,
                            'role' => 'siswa', 'is_active' => 1,
                        ], $fallbackGroupId, $rowGroups);
                        $progress[$outcome === 'duplicate' ? 'duplicates' : 'success']++;
                        $progress['groups_created'] = $this->createdGroups;
                    } catch (\Throwable $error) {
                        if ($error instanceof \Error) throw $error;
                        $failure = ImportFailure::from($error);
                        if ($failure->retryable) throw $failure;
                        $progress['failed']++;
                    }
                } elseif (implode('', $values) !== '' || $rawGroupCell !== '') { $progress['failed']++; }
                $progress['cursor'] = $index;
                $progress['processed']++;
                $checkpoint($progress);
                if ($this->pauseUs > 0) usleep($this->pauseUs);
            }

            if ($progress['success'] > 0 && function_exists('service')) {
                try {
                    $cache = service('cache');
                    $cache->delete('admin_dashboard_chart');
                    $guruRows = \Config\Database::connect()->table('users')->select('id')->where('role', 'guru')->where('deleted_at', null)->get()->getResultArray();
                    foreach ($guruRows as $gRow) {
                        $cache->delete('admin_dashboard_chart_guru_' . (int) $gRow['id']);
                    }
                } catch (\Throwable) {}
            }

            return [
                'status'         => 'success',
                'success'        => $progress['success'],
                'duplicates'     => $progress['duplicates'],
                'failed'         => $progress['failed'],
                'total'          => $progress['total'],
                'groups_created' => $progress['groups_created'],
            ];
        } finally { $workbook->disconnectWorksheets(); }
    }

    private static function detectGroupColumn(Worksheet $sheet): ?string
    {
        $maxColIndex = min(100, Coordinate::columnIndexFromString($sheet->getHighestColumn()));
        for ($colIdx = 6; $colIdx <= $maxColIndex; $colIdx++) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx);
            $headerVal = (string) $sheet->getCell($colLetter . '1')->getFormattedValue();
            if ($headerVal !== '' && self::isGroupHeader($headerVal)) {
                return $colLetter;
            }
        }
        return null;
    }

    /**
     * @param list<string> $groupNames
     */
    private function persist(array $data, int $fallbackGroupId, array $groupNames = []): string
    {
        $db = \Config\Database::connect();
        $db->resetTransStatus()->transException(true);
        $users = new UserModel();
        $groups = new GroupModel();

        if ($groupNames === [] && $fallbackGroupId && !$groups->find($fallbackGroupId)) {
            throw new ImportFailure('Grup tujuan sudah tidak tersedia.');
        }

        $existing = $users->withDeleted()->where('username', $data['username'])->first();
        if ($existing && empty($existing->deleted_at)) return 'duplicate';
        if (isset($data['email']) && is_string($data['email']) && $data['email'] !== '') {
            $emailOwner = $users->where('email', $data['email'])->first();
            if ($emailOwner && (!$existing || (int) $emailOwner->id !== (int) $existing->id)) {
                return 'duplicate';
            }
        }

        $targetGroupIds = [];
        if ($groupNames !== []) {
            foreach ($groupNames as $gName) {
                $targetGroupIds[] = $this->resolveOrCreateGroup($gName, $groups);
            }
            $targetGroupIds = array_values(array_unique($targetGroupIds));
        } elseif ($fallbackGroupId > 0) {
            $targetGroupIds = [$fallbackGroupId];
        }

        // Expensive hashing happens outside the DB transaction, using the unchanged core algorithm.
        $data['password'] = $users->hashPasswordManually($data['password']);
        $db->resetTransStatus()->transException(true);
        if (!$db->transBegin()) throw new ImportFailure('Database sementara tidak tersedia.', true);
        try {
            if ($existing) {
                $id = (int) $existing->id;
                $saved = $users->builder()
                    ->set('auth_version', 'auth_version + 1', false)
                    ->where('id', $id)
                    ->update($data + ['deleted_at' => null, 'cred_grace_until' => null, 'updated_at' => date('Y-m-d H:i:s')]);
                if ($targetGroupIds !== []) {
                    $db->table('user_groups')->where('user_id', $id)->delete();
                }
            } else {
                $saved = $users->skipValidation(true)->insert($data);
                $id = (int) $users->getInsertID();
            }
            if (!$saved) {
                throw new ImportFailure('Data siswa tidak dapat disimpan.');
            }
            foreach ($targetGroupIds as $gid) {
                if (!$groups->addUserToGroup($id, $gid)) {
                    throw new ImportFailure('Data grup siswa tidak dapat disimpan.');
                }
            }
            if (!$db->transStatus()) {
                throw new ImportFailure('Data siswa tidak dapat disimpan.');
            }
            if (!$db->transCommit()) throw new ImportFailure('Transaksi impor gagal disimpan.', true);
            if ($existing) \App\Libraries\UserAuthState::invalidateCache($id);
            return 'success';
        } catch (\Throwable $error) {
            $db->transRollback();
            // A normal admin create can race the import; never overwrite the active account.
            if ((int) $error->getCode() === 1062) return 'duplicate';
            throw $error;
        }
    }

    private function resolveOrCreateGroup(string $name, GroupModel $groups): int
    {
        $cacheKey = mb_strtolower($name, 'UTF-8');
        if (isset($this->groupIdCache[$cacheKey])) {
            return $this->groupIdCache[$cacheKey];
        }

        $existing = $groups->withDeleted()->where('name', $name)->first();
        if ($existing) {
            $gid = (int) $existing->id;
            if (!empty($existing->deleted_at) || (int) ($existing->is_active ?? 1) !== 1) {
                $groups->builder()->where('id', $gid)->update([
                    'deleted_at' => null,
                    'is_active'  => 1,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->groupIdCache[$cacheKey] = $gid;
            return $gid;
        }

        try {
            $insertedId = $groups->skipValidation(true)->insert([
                'name'      => $name,
                'is_active' => 1,
            ], true);
        } catch (\Throwable $e) {
            if ((int) $e->getCode() === 1062 || str_contains($e->getMessage(), '1062') || str_contains($e->getMessage(), 'Duplicate entry')) {
                $raced = $groups->withDeleted()->where('name', $name)->first();
                if ($raced) {
                    $gid = (int) $raced->id;
                    if (!empty($raced->deleted_at) || (int) ($raced->is_active ?? 1) !== 1) {
                        $groups->builder()->where('id', $gid)->update([
                            'deleted_at' => null,
                            'is_active'  => 1,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                    $this->groupIdCache[$cacheKey] = $gid;
                    return $gid;
                }
            }
            throw $e;
        }

        if ($insertedId === false || (int) $insertedId < 1) {
            throw new ImportFailure("Gagal membuat grup kelas '{$name}'.");
        }

        $gid = (int) $insertedId;
        $this->groupIdCache[$cacheKey] = $gid;
        $this->createdGroups++;

        return $gid;
    }
}
