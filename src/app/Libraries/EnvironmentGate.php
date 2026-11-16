<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Explicit state resolver for application `.env` discovery and installer lock gate.
 *
 * Designed to have zero CodeIgniter or Composer dependencies because it is
 * evaluated both in `public/index.php` and `Config\Paths` before framework boot.
 */
final class EnvironmentGate
{
    public const STATE_LOCKED_READY           = 'locked_ready';
    public const STATE_UNLOCKED_NEEDS_INSTALL = 'unlocked_needs_install';
    public const STATE_MISSING_OR_UNREADABLE  = 'missing_or_unreadable';

    /** @var list<string> */
    public const STATES = [
        self::STATE_LOCKED_READY,
        self::STATE_UNLOCKED_NEEDS_INSTALL,
        self::STATE_MISSING_OR_UNREADABLE,
    ];

    /**
     * Resolves the first existing and readable `.env` along the deployment chain:
     *   1. `CBT_ENV_DIR` (or explicit override)
     *   2. `/var/www/cbt-config/.env` (container named volume with mode 0640 / 0:33)
     *   3. `<appRoot>/.env` (host bind-mount or local development checkout)
     *
     * @return array{
     *     state: string,
     *     env_dir: string,
     *     env_path: string,
     *     source: string,
     *     installer_locked: bool
     * }
     */
    public static function resolve(
        ?string $appRoot = null,
        ?string $overrideEnvDir = null,
        string $containerTarget = '/var/www/cbt-config/.env'
    ): array {
        $root = ($appRoot !== null && trim($appRoot) !== '')
            ? rtrim(trim($appRoot), "/\\")
            : dirname(__DIR__, 2);

        $override = $overrideEnvDir;
        if ($override === null) {
            $rawEnv = getenv('CBT_ENV_DIR');
            $override = is_string($rawEnv) ? $rawEnv : '';
        }

        $candidates = [];
        $overrideTrimmed = trim($override);
        if ($overrideTrimmed !== '') {
            $candidates[] = [
                'path'   => self::normalizeEnvFilePath($overrideTrimmed),
                'source' => 'cbt_env_dir',
            ];
        }

        $containerTrimmed = trim($containerTarget);
        if ($containerTrimmed !== '') {
            $candidates[] = [
                'path'   => self::normalizeEnvFilePath($containerTrimmed),
                'source' => 'container_volume',
            ];
        }

        $candidates[] = [
            'path'   => $root . DIRECTORY_SEPARATOR . '.env',
            'source' => 'host_bind',
        ];

        $fallbackDir  = $root . '/';
        $fallbackPath = $fallbackDir . '.env';

        foreach ($candidates as $candidate) {
            $path = $candidate['path'];
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $content = @file_get_contents($path);
            if ($content === false) {
                continue;
            }

            $locked = self::isInstallerLocked($content);
            $dir    = rtrim(dirname($path), "/\\") . '/';

            return [
                'state'            => $locked ? self::STATE_LOCKED_READY : self::STATE_UNLOCKED_NEEDS_INSTALL,
                'env_dir'          => $dir,
                'env_path'         => $path,
                'source'           => $candidate['source'],
                'installer_locked' => $locked,
            ];
        }

        return [
            'state'            => self::STATE_MISSING_OR_UNREADABLE,
            'env_dir'          => $fallbackDir,
            'env_path'         => $fallbackPath,
            'source'           => 'none',
            'installer_locked' => false,
        ];
    }

    /**
     * Parses `.env` lines for `INSTALLER_LOCKED` tolerating whitespace, quotes,
     * and inline comments while rejecting commented-out lines.
     */
    public static function isInstallerLocked(string $envContent): bool
    {
        if (str_starts_with($envContent, "\xEF\xBB\xBF")) {
            $envContent = substr($envContent, 3);
        }

        $lines  = preg_split('/\r\n|\r|\n/', $envContent) ?: [];
        $locked = false;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if ($key !== 'INSTALLER_LOCKED') {
                continue;
            }

            $rawValue = ltrim(substr($line, $eqPos + 1));
            $value    = '';

            if ($rawValue !== '' && ($rawValue[0] === '"' || $rawValue[0] === "'")) {
                $quote = $rawValue[0];
                if (preg_match('/\A' . preg_quote($quote, '/') . '(.*?)' . preg_quote($quote, '/') . '\s*(?:#.*)?\z/', $rawValue, $m) === 1) {
                    $value = trim($m[1]);
                } else {
                    $value = trim($rawValue, $quote . " \t");
                }
            } else {
                $parts = explode('#', $rawValue, 2);
                $value = trim($parts[0]);
            }

            $locked = in_array(strtolower($value), ['true', '1', 'yes', 'on'], true);
        }

        return $locked;
    }

    private static function normalizeEnvFilePath(string $target): string
    {
        $trimmed = rtrim($target, "/\\");
        if (str_ends_with($trimmed, DIRECTORY_SEPARATOR . '.env') || str_ends_with($trimmed, '/.env') || $trimmed === '.env') {
            return $trimmed;
        }

        return $trimmed . '/.env';
    }
}
