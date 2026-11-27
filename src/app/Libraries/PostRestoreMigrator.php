<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Menjalankan migrasi forward skema DB secara satu-kali setelah restore .cbtbak
 * dengan penguncian berkas (flock) agar aman terhadap request admin bersamaan.
 */
final class PostRestoreMigrator
{
    private const FLAG_FILE = '.post_restore_migrate';
    private const LOCK_FILE = '.post_restore_migrate.lock';

    public static function flagPath(): string
    {
        return rtrim(WRITEPATH, '/') . '/' . self::FLAG_FILE;
    }

    public static function runIfPending(): bool
    {
        $flagPath = self::flagPath();
        if (! is_file($flagPath)) {
            return false;
        }

        $lockPath = rtrim(WRITEPATH, '/') . '/' . self::LOCK_FILE;
        $lockFh   = @fopen($lockPath, 'c+');
        if ($lockFh === false) {
            return false;
        }

        try {
            if (! @flock($lockFh, LOCK_EX | LOCK_NB)) {
                return false;
            }

            if (! is_file($flagPath)) {
                return false;
            }

            \Config\Services::migrations()->setNamespace(null)->latest();
            @unlink($flagPath);

            return true;
        } catch (\Throwable $e) {
            log_message('error', 'Post-restore migration warning: ' . $e->getMessage());

            return false;
        } finally {
            @flock($lockFh, LOCK_UN);
            @fclose($lockFh);
        }
    }
}
