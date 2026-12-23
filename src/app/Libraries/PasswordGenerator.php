<?php

namespace App\Libraries;

/**
 * CSPRNG-backed controllable password generator for student exam cards and quick resets.
 *
 * Supported patterns:
 * - `letters_digits`: Uppercase easy-read letters followed by easy-read digits (e.g. `MLP633`).
 * - `alnum_easy`: Mixed uppercase easy-read alphanumeric excluding `0`, `O`, `1`, `I`.
 * - `numeric_pin`: Digits `0-9` (note: exported `.xlsx` cells use explicit string type to preserve leading zeros).
 */
final class PasswordGenerator
{
    public const PATTERN_LETTERS_DIGITS = 'letters_digits';
    public const PATTERN_ALNUM_EASY     = 'alnum_easy';
    public const PATTERN_NUMERIC_PIN    = 'numeric_pin';

    private const EASY_LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // excludes I, O
    private const EASY_DIGITS  = '23456789';                 // excludes 0, 1
    private const EASY_ALNUM   = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const ALL_DIGITS   = '0123456789';

    /**
     * Normalize and clamp user-supplied generator options.
     *
     * @param array<string, mixed> $raw
     * @return array{pattern: string, length: int, prefix: string}
     */
    public static function normalizeOptions(array $raw): array
    {
        $pattern = trim((string) ($raw['pattern'] ?? self::PATTERN_LETTERS_DIGITS));
        if (! in_array($pattern, [self::PATTERN_LETTERS_DIGITS, self::PATTERN_ALNUM_EASY, self::PATTERN_NUMERIC_PIN], true)) {
            $pattern = self::PATTERN_LETTERS_DIGITS;
        }

        $length = (int) ($raw['length'] ?? 6);
        $length = max(6, min(12, $length));

        $prefix = trim((string) ($raw['prefix'] ?? ''));
        $prefix = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $prefix);
        $prefix = substr($prefix, 0, 12);

        return [
            'pattern' => $pattern,
            'length'  => $length,
            'prefix'  => $prefix,
        ];
    }

    /**
     * Generate a single random password according to normalized or raw options.
     *
     * @param array<string, mixed> $options
     */
    public static function generate(array $options = []): string
    {
        $cfg    = self::normalizeOptions($options);
        $len    = $cfg['length'];
        $prefix = $cfg['prefix'];

        $body = match ($cfg['pattern']) {
            self::PATTERN_NUMERIC_PIN    => self::randomFromAlphabet(self::ALL_DIGITS, $len),
            self::PATTERN_ALNUM_EASY     => self::randomFromAlphabet(self::EASY_ALNUM, $len),
            default                      => self::generateLettersThenDigits($len),
        };

        return $prefix . $body;
    }

    private static function generateLettersThenDigits(int $length): string
    {
        $letterCount = (int) ceil($length / 2);
        $digitCount  = $length - $letterCount;

        return self::randomFromAlphabet(self::EASY_LETTERS, $letterCount)
            . self::randomFromAlphabet(self::EASY_DIGITS, $digitCount);
    }

    private static function randomFromAlphabet(string $alphabet, int $length): string
    {
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }

        return $out;
    }
}
