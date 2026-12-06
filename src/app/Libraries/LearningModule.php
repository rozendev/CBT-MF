<?php

namespace App\Libraries;

use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;

/**
 * Helper terpusat untuk status sakelar opt-in Modul Pembelajaran (`enable_learning_module`)
 * serta sanitasi URL eksternal & pemeriksaan skema.
 */
class LearningModule
{
    public const SETTING_KEY = 'enable_learning_module';

    public static function isEnabled(?BaseConnection $db = null): bool
    {
        $conn = $db ?? \Config\Database::connect();
        try {
            if (! $conn->tableExists('settings')) {
                return false;
            }
            $model = new SettingModel($conn);
            return (string) ($model->getValue(self::SETTING_KEY) ?? '0') === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function hasSchema(?BaseConnection $db = null): bool
    {
        $conn = $db ?? \Config\Database::connect();
        try {
            return $conn->tableExists('announcements', false)
                && $conn->tableExists('learning_materials', false)
                && $conn->tableExists('assignments', false)
                && $conn->tableExists('assignment_submissions', false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Validasi URL eksternal (hanya http:// atau https://).
     * Mengembalikan string tertrim, null bila kosong, atau false bila tidak valid.
     */
    public static function sanitizeExternalUrl(?string $raw): string|null|false
    {
        $url = trim((string) ($raw ?? ''));
        if ($url === '') {
            return null;
        }
        if (strlen($url) > 500) {
            return false;
        }
        if (! preg_match('#^https?://#i', $url)) {
            return false;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return $url;
    }

    /**
     * Ambil daftar group_id milik seorang siswa.
     *
     * @return list<int>
     */
    public static function getUserGroupIds(BaseConnection $db, int $userId): array
    {
        $rows = $db->table('user_groups')
            ->select('group_id')
            ->where('user_id', $userId)
            ->get()
            ->getResult();

        return array_values(array_unique(array_map(static fn ($r): int => (int) $r->group_id, $rows)));
    }
}
