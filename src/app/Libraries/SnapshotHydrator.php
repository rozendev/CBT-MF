<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Menyimpan dan menghidrasi snapshot teks soal/opsi jawaban yang dideduplikasi
 * (SHA-256) dan dikompresi gzip pada tabel `content_snapshots`.
 *
 * Aman untuk skema campuran (mixed-state):
 * - Baris lama yang masih memiliki `question_text` / `answer_text` langsung dipakai.
 * - Baris yang telah dikompresi (`text IS NULL` & `*_snapshot_id IS NOT NULL`)
 *   diisi kembali secara transparan dalam 1 query batch `WHERE id IN (...)`.
 * - Toleran terhadap instalasi sebelum migrasi tabel `content_snapshots`.
 */
class SnapshotHydrator
{
    /** @var array<string, bool> */
    private static array $schemaCache = [];

    public static function resetSchemaCache(): void
    {
        self::$schemaCache = [];
    }

    public static function hasSnapshotSchema(BaseConnection $db): bool
    {
        $key = spl_object_id($db) . ':' . ($db->getDatabase() ?? '');
        if (array_key_exists($key, self::$schemaCache)) {
            return self::$schemaCache[$key];
        }

        try {
            $has = $db->tableExists('content_snapshots', false)
                && $db->fieldExists('question_snapshot_id', 'test_logs')
                && $db->fieldExists('answer_snapshot_id', 'test_log_answers');
        } catch (\Throwable $e) {
            $has = false;
        }

        self::$schemaCache[$key] = $has;
        return $has;
    }

    /**
     * Pastikan konten teks tersimpan di `content_snapshots` dan kembalikan [id, createdNew, rawBytes, gzBytes].
     *
     * @return array{id:int, created:bool, raw_bytes:int, gz_bytes:int}
     */
    public static function storeOrFind(BaseConnection $db, string $content): array
    {
        $sha256 = hash('sha256', $content);
        $rawBytes = strlen($content);

        $existing = $db->table('content_snapshots')
            ->select('id, raw_bytes, gz_bytes')
            ->where('sha256', $sha256)
            ->get()
            ->getRow();

        if ($existing !== null) {
            return [
                'id'        => (int) $existing->id,
                'created'   => false,
                'raw_bytes' => (int) ($existing->raw_bytes ?? $rawBytes),
                'gz_bytes'  => (int) ($existing->gz_bytes ?? 0),
            ];
        }

        $gz = gzencode($content, 6);
        if ($gz === false) {
            throw new \RuntimeException('Gagal mengompresi snapshot konten dengan gzencode.');
        }
        $gzBytes = strlen($gz);
        $now     = date('Y-m-d H:i:s');
        $hexGz   = bin2hex($gz);
        $isMysql = stripos((string) $db->DBDriver, 'MySQL') !== false;

        try {
            if ($isMysql) {
                $db->query(
                    'INSERT INTO content_snapshots (sha256, content_gz, raw_bytes, gz_bytes, created_at) VALUES (?, UNHEX(?), ?, ?, ?)',
                    [$sha256, $hexGz, $rawBytes, $gzBytes, $now]
                );
            } else {
                // SQLite3: literal X'<hex>' (hanya [0-9a-f] dari bin2hex) menyimpan BLOB murni tanpa terpotong NUL byte
                $db->query(
                    "INSERT INTO content_snapshots (sha256, content_gz, raw_bytes, gz_bytes, created_at) VALUES (?, X'{$hexGz}', ?, ?, ?)",
                    [$sha256, $rawBytes, $gzBytes, $now]
                );
            }
            $insertId = (int) $db->insertID();
            if ($insertId > 0) {
                return [
                    'id'        => $insertId,
                    'created'   => true,
                    'raw_bytes' => $rawBytes,
                    'gz_bytes'  => $gzBytes,
                ];
            }
        } catch (\Throwable $e) {
            // Race condition duplicate sha256 -> re-fetch existing row
        }

        $retry = $db->table('content_snapshots')
            ->select('id, raw_bytes, gz_bytes')
            ->where('sha256', $sha256)
            ->get()
            ->getRow();

        if ($retry === null) {
            throw new \RuntimeException('Gagal menyimpan atau membaca kembali content_snapshots untuk sha256 ' . $sha256);
        }

        return [
            'id'        => (int) $retry->id,
            'created'   => false,
            'raw_bytes' => (int) ($retry->raw_bytes ?? $rawBytes),
            'gz_bytes'  => (int) ($retry->gz_bytes ?? $gzBytes),
        ];
    }

    /**
     * Hidrasi `question_text` pada daftar baris `test_logs` (object atau array).
     *
     * @param array<int, object|array<string, mixed>> $rows
     * @return array<int, object|array<string, mixed>>
     */
    public static function hydrateTestLogs(BaseConnection $db, array $rows, string $textField = 'question_text', string $idField = 'question_snapshot_id'): array
    {
        return self::hydrateRows($db, $rows, $textField, $idField);
    }

    /**
     * Hidrasi `answer_text` pada daftar baris `test_log_answers` (object atau array).
     *
     * @param array<int, object|array<string, mixed>> $rows
     * @return array<int, object|array<string, mixed>>
     */
    public static function hydrateTestLogAnswers(BaseConnection $db, array $rows, string $textField = 'answer_text', string $idField = 'answer_snapshot_id'): array
    {
        return self::hydrateRows($db, $rows, $textField, $idField);
    }

    /**
     * Ambil map id => teks terdekompresi untuk sekumpulan snapshot ID.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public static function fetchTextsByIds(BaseConnection $db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v): bool => $v > 0)));
        if ($ids === [] || ! $db->tableExists('content_snapshots')) {
            return [];
        }

        $result = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $db->table('content_snapshots')
                ->select('id, content_gz')
                ->whereIn('id', $chunk)
                ->get()
                ->getResult();

            foreach ($rows as $row) {
                $decoded = self::decodeContent($row->content_gz ?? null);
                if ($decoded !== null) {
                    $result[(int) $row->id] = $decoded;
                }
            }
        }

        return $result;
    }

    public static function decodeContent($blob): ?string
    {
        if ($blob === null || $blob === '') {
            return null;
        }
        $raw = is_resource($blob) ? stream_get_contents($blob) : (string) $blob;
        if ($raw === '' || $raw === false) {
            return null;
        }
        $decoded = @gzdecode($raw);
        return $decoded === false ? $raw : $decoded;
    }

    /**
     * @param array<int, object|array<string, mixed>> $rows
     * @return array<int, object|array<string, mixed>>
     */
    private static function hydrateRows(BaseConnection $db, array $rows, string $textField, string $idField): array
    {
        if ($rows === []) {
            return $rows;
        }

        $neededIds = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                $text = $row->{$textField} ?? null;
                $snapId = isset($row->{$idField}) ? (int) $row->{$idField} : 0;
            } elseif (is_array($row)) {
                $text = $row[$textField] ?? null;
                $snapId = isset($row[$idField]) ? (int) $row[$idField] : 0;
            } else {
                continue;
            }

            if (($text === null || $text === '') && $snapId > 0) {
                $neededIds[] = $snapId;
            }
        }

        if ($neededIds === []) {
            return $rows;
        }

        $texts = self::fetchTextsByIds($db, $neededIds);
        if ($texts === []) {
            return $rows;
        }

        foreach ($rows as &$row) {
            if (is_object($row)) {
                $text = $row->{$textField} ?? null;
                $snapId = isset($row->{$idField}) ? (int) $row->{$idField} : 0;
                if (($text === null || $text === '') && $snapId > 0 && array_key_exists($snapId, $texts)) {
                    $row->{$textField} = $texts[$snapId];
                }
            } elseif (is_array($row)) {
                $text = $row[$textField] ?? null;
                $snapId = isset($row[$idField]) ? (int) $row[$idField] : 0;
                if (($text === null || $text === '') && $snapId > 0 && array_key_exists($snapId, $texts)) {
                    $row[$textField] = $texts[$snapId];
                }
            }
        }
        unset($row);

        return $rows;
    }
}
