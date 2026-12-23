<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Helper pencarian teks soal pada Bank Soal (`questions.description`).
 *
 * Menggunakan `MATCH(questions.description) AGAINST(? IN BOOLEAN MODE)` pada
 * MariaDB/MySQL ketika FULLTEXT INDEX `ft_questions_text` tersedia dan seluruh
 * token kata valid (>= 3 karakter, tanpa simbol/operator khusus); selain itu
 * jatuh aman ke pencarian `LIKE` (termasuk saat driver SQLite3 di PHPUnit).
 */
class QuestionSearchHelper
{
    public const FULLTEXT_INDEX_NAME = 'ft_questions_text';
    public const MIN_TOKEN_LENGTH    = 3;

    /** @var array<string, bool> */
    private static array $fulltextIndexCache = [];

    /**
     * Reset cache deteksi index (berguna pada pengujian PHPUnit).
     */
    public static function resetCache(): void
    {
        self::$fulltextIndexCache = [];
    }

    /**
     * Bangun ekspresi BOOLEAN MODE (contoh: `+hukum* +newton*`) bila kueri aman
     * dan cocok untuk InnoDB FULLTEXT (`innodb_ft_min_token_size >= 3`).
     * Mengembalikan `null` jika kueri wajib fallback ke `LIKE`.
     */
    public static function buildBooleanQuery(string $search): ?string
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return null;
        }

        // Jika mengandung simbol/operator/rumus (selain huruf, angka, spasi, tanda hubung),
        // gunakan LIKE agar hasil pencarian simbol/tag/rumus tidak meleset atau memicu syntax error.
        if (! preg_match('/^[\p{L}\p{N}\s\-]+$/u', $trimmed)) {
            return null;
        }

        $tokens = preg_split('/[\s\-]+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            return null;
        }

        $parts = [];
        foreach (array_slice($tokens, 0, 12) as $token) {
            if (mb_strlen($token, 'UTF-8') < self::MIN_TOKEN_LENGTH) {
                return null;
            }
            $parts[] = '+' . $token . '*';
        }

        return implode(' ', $parts);
    }

    /**
     * Tentukan apakah koneksi DB mendukung dan memiliki FULLTEXT index pada `questions`.
     */
    public static function canUseFulltext(BaseConnection $db): bool
    {
        if (stripos((string) $db->DBDriver, 'MySQL') === false) {
            return false;
        }

        $cacheKey = spl_object_id($db) . ':' . (string) $db->getDatabase();
        if (array_key_exists($cacheKey, self::$fulltextIndexCache)) {
            return self::$fulltextIndexCache[$cacheKey];
        }

        try {
            $row = $db->query(
                'SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND INDEX_NAME = ?
                   AND INDEX_TYPE = ?',
                ['questions', self::FULLTEXT_INDEX_NAME, 'FULLTEXT']
            )->getRowArray();

            self::$fulltextIndexCache[$cacheKey] = ! empty($row);
        } catch (\Throwable $e) {
            self::$fulltextIndexCache[$cacheKey] = false;
        }

        return self::$fulltextIndexCache[$cacheKey];
    }

    /**
     * Terapkan filter pencarian teks soal ke query builder/model.
     *
     * @param object $builder Model atau BaseBuilder yang mendukung `where()` dan `like()`.
     * @return 'fulltext'|'like'|'none' Mode pencarian yang dipilih.
     */
    public static function applyTextSearch(object $builder, BaseConnection $db, string $search, string $column = 'questions.description'): string
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return 'none';
        }

        $booleanQuery = self::buildBooleanQuery($trimmed);
        if ($booleanQuery !== null && self::canUseFulltext($db)) {
            $escaped = $db->escape($booleanQuery);
            $builder->where("MATCH({$column}) AGAINST({$escaped} IN BOOLEAN MODE)", null, false);

            return 'fulltext';
        }

        $builder->like($column, $trimmed);

        return 'like';
    }
}
