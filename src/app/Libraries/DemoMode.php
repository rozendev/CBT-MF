<?php

namespace App\Libraries;

/**
 * Helper terpusat untuk status Mode Demo Publik (reset berkala tiap 3 jam
 * dan perlindungan akun Administrator utama ID #1).
 */
class DemoMode
{
    public const DEFAULT_PASSWORD   = 'demo1234';
    public const DEFAULT_HOURS      = 3;
    public const PRIMARY_ADMIN_ID   = 1;
    public const PRIMARY_ADMIN_USER = 'admin';

    public static function isEnabled(): bool
    {
        $raw = $_ENV['DEMO_INSTANCE'] ?? $_SERVER['DEMO_INSTANCE'] ?? getenv('DEMO_INSTANCE');
        if ($raw === false || $raw === null || $raw === '') {
            if (function_exists('env')) {
                $raw = env('DEMO_INSTANCE', false);
            }
        }
        if (is_bool($raw)) {
            return $raw;
        }
        $val = strtolower(trim((string) $raw));
        return in_array($val, ['1', 'true', 'yes', 'on'], true);
    }

    public static function resetHours(): int
    {
        $raw = $_ENV['DEMO_RESET_HOURS'] ?? $_SERVER['DEMO_RESET_HOURS'] ?? getenv('DEMO_RESET_HOURS');
        if (($raw === false || $raw === null || $raw === '') && function_exists('env')) {
            $raw = env('DEMO_RESET_HOURS', self::DEFAULT_HOURS);
        }
        $hours = (int) $raw;
        return $hours > 0 ? $hours : self::DEFAULT_HOURS;
    }

    /**
     * Apakah target pengguna adalah akun Administrator utama yang dilindungi
     * pada mode demo (ID #1 atau username 'admin' ber-role admin).
     *
     * @param object|array<string, mixed>|int|null $user
     */
    public static function isProtectedPrimaryAdmin($user): bool
    {
        if (! self::isEnabled() || $user === null) {
            return false;
        }

        if (is_int($user) || is_numeric($user)) {
            return (int) $user === self::PRIMARY_ADMIN_ID;
        }

        $id       = is_array($user) ? (int) ($user['id'] ?? 0) : (int) ($user->id ?? 0);
        $username = is_array($user) ? strtolower(trim((string) ($user['username'] ?? ''))) : strtolower(trim((string) ($user->username ?? '')));
        $role     = is_array($user) ? strtolower(trim((string) ($user['role'] ?? ''))) : strtolower(trim((string) ($user->role ?? '')));

        if ($id === self::PRIMARY_ADMIN_ID) {
            return true;
        }

        return $username === self::PRIMARY_ADMIN_USER && $role === 'admin';
    }

    public static function metaPath(): string
    {
        return rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'demo_reset_meta.json';
    }

    /**
     * @return array{last_reset_at:int, next_reset_at:int, reset_hours:int}
     */
    public static function readResetMeta(): array
    {
        $hours = self::resetHours();
        $path  = self::metaPath();
        if (is_file($path)) {
            $raw  = @file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && ! empty($data['next_reset_at'])) {
                return [
                    'last_reset_at' => (int) ($data['last_reset_at'] ?? 0),
                    'next_reset_at' => (int) $data['next_reset_at'],
                    'reset_hours'   => max(1, (int) ($data['reset_hours'] ?? $hours)),
                ];
            }
        }

        $now = time();
        return [
            'last_reset_at' => $now,
            'next_reset_at' => $now + ($hours * 3600),
            'reset_hours'   => $hours,
        ];
    }

    public static function writeResetMeta(?int $nowTs = null): void
    {
        $now   = $nowTs ?? time();
        $hours = self::resetHours();
        $meta  = [
            'last_reset_at' => $now,
            'next_reset_at' => $now + ($hours * 3600),
            'reset_hours'   => $hours,
            'updated_iso'   => date('c', $now),
        ];
        @file_put_contents(self::metaPath(), json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        @chmod(self::metaPath(), 0664);
    }

    /**
     * Daftar akun contoh yang tampil pada halaman login mode demo.
     *
     * @return list<array{role:string, username:string, password:string, note:string}>
     */
    public static function credentials(): array
    {
        return [
            [
                'role'     => 'Admin',
                'username' => 'admin',
                'password' => self::DEFAULT_PASSWORD,
                'note'     => 'Pengelolaan penuh (password & akun utama terkunci)',
            ],
            [
                'role'     => 'Guru',
                'username' => 'guru',
                'password' => self::DEFAULT_PASSWORD,
                'note'     => 'Bank soal, import Word & analisis butir',
            ],
            [
                'role'     => 'Proktor',
                'username' => 'proktor',
                'password' => self::DEFAULT_PASSWORD,
                'note'     => 'Live proctoring & kontrol sesi peserta',
            ],
            [
                'role'     => 'Siswa',
                'username' => 'siswa01',
                'password' => self::DEFAULT_PASSWORD,
                'note'     => 'siswa01 s/d siswa10 (Kelas X-A / X-B)',
            ],
        ];
    }
}
