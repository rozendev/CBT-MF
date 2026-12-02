<?php

namespace App\Libraries;

/**
 * Helper sanitasi tema, rasio kontras WCAG, preset tampilan, dan optimasi gambar
 * untuk section Pengaturan Logo & Tampilan (`/admin/settings/appearance`).
 */
class AppearanceHelper
{
    public const DEFAULT_PRIMARY   = '#0b7d60';
    public const DEFAULT_SECONDARY = '#f4f5f6';
    public const DEFAULT_TEXT      = '#131517';
    public const DEFAULT_FONT      = 'Outfit';
    public const DEFAULT_RADIUS    = 12;

    public const ALLOWED_FONTS = ['Inter', 'Outfit'];

    /**
     * Preset palet tema siap pakai untuk Admin.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     primary: string,
     *     secondary: string,
     *     text: string,
     *     font: string,
     *     radius: int
     * }>
     */
    public static function presets(): array
    {
        return [
            [
                'id'        => 'ink-moss',
                'name'      => 'Ink & Moss',
                'primary'   => '#0b7d60',
                'secondary' => '#f4f5f6',
                'text'      => '#131517',
                'font'      => 'Outfit',
                'radius'    => 12,
            ],
            [
                'id'        => 'academic-blue',
                'name'      => 'Biru Akademik',
                'primary'   => '#1d4ed8',
                'secondary' => '#f1f5f9',
                'text'      => '#0f172a',
                'font'      => 'Inter',
                'radius'    => 10,
            ],
            [
                'id'        => 'indigo-clean',
                'name'      => 'Indigo',
                'primary'   => '#4338ca',
                'secondary' => '#f5f3ff',
                'text'      => '#1e1b4b',
                'font'      => 'Outfit',
                'radius'    => 12,
            ],
            [
                'id'        => 'crimson-school',
                'name'      => 'Marun',
                'primary'   => '#b91c1c',
                'secondary' => '#faf7f7',
                'text'      => '#1c1917',
                'font'      => 'Inter',
                'radius'    => 8,
            ],
            [
                'id'        => 'slate-minimal',
                'name'      => 'Slate',
                'primary'   => '#334155',
                'secondary' => '#f8fafc',
                'text'      => '#0f172a',
                'font'      => 'Inter',
                'radius'    => 8,
            ],
        ];
    }

    /**
     * Normalisasi dan validasi kode warna HEX (`#rrggbb`).
     * Mendukung input `#rgb` (diekspansi ke `#rrggbb`) maupun tanpa awalan `#`.
     */
    public static function sanitizeHex(?string $raw, string $fallback): string
    {
        $val = strtolower(trim((string) $raw));
        if ($val === '') {
            return strtolower($fallback);
        }
        if ($val[0] !== '#') {
            $val = '#' . $val;
        }
        if (preg_match('/^#([0-9a-f]{3})$/', $val, $m)) {
            $h = $m[1];
            return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $val)) {
            return $val;
        }

        return strtolower($fallback);
    }

    /**
     * Konversi warna HEX tervalidasi menjadi string RGB `"r, g, b"` untuk CSS `rgba(var(--...), ...)`.
     */
    public static function hexToRgbString(?string $raw, string $fallback = self::DEFAULT_PRIMARY): string
    {
        $hex = self::sanitizeHex($raw, $fallback);
        $r   = hexdec(substr($hex, 1, 2));
        $g   = hexdec(substr($hex, 3, 2));
        $b   = hexdec(substr($hex, 5, 2));

        return "{$r}, {$g}, {$b}";
    }

    /**
     * Whitelist font family agar tidak menyisipkan CSS/font ilegal.
     */
    public static function sanitizeFontFamily(?string $raw, string $fallback = self::DEFAULT_FONT): string
    {
        $val = trim((string) $raw);
        foreach (self::ALLOWED_FONTS as $allowed) {
            if (strcasecmp($val, $allowed) === 0) {
                return $allowed;
            }
        }

        return $fallback;
    }

    /**
     * Clamp border radius ke rentang aman `[0..24]`.
     */
    public static function sanitizeBorderRadius(mixed $raw, int $fallback = self::DEFAULT_RADIUS): int
    {
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return $fallback;
        }

        return max(0, min(24, (int) round((float) $raw)));
    }

    /**
     * Hitung rasio kontras WCAG 2.1 antara 2 warna HEX (hasil `1.0` s.d. `21.0`).
     */
    public static function contrastRatio(string $hexA, string $hexB): float
    {
        $lumA = self::relativeLuminance(self::sanitizeHex($hexA, '#000000'));
        $lumB = self::relativeLuminance(self::sanitizeHex($hexB, '#ffffff'));

        $lighter = max($lumA, $lumB);
        $darker  = min($lumA, $lumB);

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    /**
     * Single Source of Truth resolusi token tema dari SettingModel untuk seluruh
     * layout (Admin, Proctor, Siswa).
     *
     * @return array{
     *   primary_color: string,
     *   primary_rgb: string,
     *   brand_on_color: string,
     *   secondary_color: string,
     *   text_color: string,
     *   font_family: string,
     *   font_css: string,
     *   border_radius: int
     * }
     */
    public static function resolveTheme(?\App\Models\SettingModel $setting = null): array
    {
        $primary   = self::DEFAULT_PRIMARY;
        $secondary = self::DEFAULT_SECONDARY;
        $text      = self::DEFAULT_TEXT;
        $font      = self::DEFAULT_FONT;
        $radius    = self::DEFAULT_RADIUS;

        try {
            $model     = $setting ?? new \App\Models\SettingModel();
            $primary   = self::sanitizeHex((string) $model->getValue('primary_color', self::DEFAULT_PRIMARY), self::DEFAULT_PRIMARY);
            $secondary = self::sanitizeHex((string) $model->getValue('secondary_color', self::DEFAULT_SECONDARY), self::DEFAULT_SECONDARY);
            $text      = self::sanitizeHex((string) $model->getValue('text_color', self::DEFAULT_TEXT), self::DEFAULT_TEXT);
            $font      = self::sanitizeFontFamily((string) $model->getValue('font_family', self::DEFAULT_FONT), self::DEFAULT_FONT);
            $radius    = self::sanitizeBorderRadius($model->getValue('border_radius', (string) self::DEFAULT_RADIUS), self::DEFAULT_RADIUS);
        } catch (\Throwable $e) {
            // Fallback aman ke default Ink & Moss bila DB tidak terjangkau
        }

        $contrastWhite = self::contrastRatio($primary, '#ffffff');
        $contrastDark  = self::contrastRatio($primary, '#111827');
        $brandOn       = $contrastDark > $contrastWhite ? '#111827' : '#ffffff';

        return [
            'primary_color'   => $primary,
            'primary_rgb'     => self::hexToRgbString($primary, self::DEFAULT_PRIMARY),
            'brand_on_color'  => $brandOn,
            'secondary_color' => $secondary,
            'text_color'      => $text,
            'font_family'     => $font,
            'font_css'        => $font === 'Inter' ? 'assets/css/inter.css?v=2' : 'assets/css/outfit.css?v=2',
            'border_radius'   => $radius,
        ];
    }

    private static function relativeLuminance(string $hex): float
    {
        $channels = [
            hexdec(substr($hex, 1, 2)) / 255.0,
            hexdec(substr($hex, 3, 2)) / 255.0,
            hexdec(substr($hex, 5, 2)) / 255.0,
        ];

        $linear = array_map(static function (float $c): float {
            return $c <= 0.03928 ? ($c / 12.92) : pow(($c + 0.055) / 1.055, 2.4);
        }, $channels);

        return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
    }

    /**
     * Optimasi gambar raster (JPEG/PNG/WebP) in-place menggunakan PHP GD:
     * - Resize proporsional jika lebar atau tinggi melebihi `$maxDimension`.
     * - Kompresi sesuai tipe MIME sambil mempertahankan transparansi (PNG/WebP).
     * - SVG & ICO dilewati tanpa disentuh; bila GD tidak tersedia/gagal, file asli tetap utuh.
     *
     * @return array{optimized: bool, width: ?int, height: ?int}
     */
    public static function optimizeUploadedImage(string $filePath, int $maxDimension, int $quality = 82): array
    {
        if (! is_file($filePath) || $maxDimension <= 0 || ! function_exists('getimagesize')) {
            return ['optimized' => false, 'width' => null, 'height' => null];
        }

        $info = @getimagesize($filePath);
        if ($info === false) {
            return ['optimized' => false, 'width' => null, 'height' => null];
        }

        $width    = (int) ($info[0] ?? 0);
        $height   = (int) ($info[1] ?? 0);
        $mimeType = (string) ($info['mime'] ?? '');

        if ($width <= 0 || $height <= 0) {
            return ['optimized' => false, 'width' => null, 'height' => null];
        }

        $supportedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($mimeType, $supportedMimes, true)) {
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        $needsResize = ($width > $maxDimension || $height > $maxDimension);
        $newWidth    = $width;
        $newHeight   = $height;
        if ($needsResize) {
            $ratio     = min($maxDimension / $width, $maxDimension / $height);
            $newWidth  = max(1, (int) round($width * $ratio));
            $newHeight = max(1, (int) round($height * $ratio));
        }

        // Untuk PNG/WebP yang sudah di bawah dimensi maksimum, tidak perlu re-encode bila < 250KB
        $origSize = @filesize($filePath) ?: 0;
        if (! $needsResize && $mimeType !== 'image/jpeg' && $origSize > 0 && $origSize <= 256 * 1024) {
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        $source = null;
        if ($mimeType === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $source = @imagecreatefromjpeg($filePath);
        } elseif ($mimeType === 'image/png' && function_exists('imagecreatefrompng')) {
            $source = @imagecreatefrompng($filePath);
        } elseif ($mimeType === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $source = @imagecreatefromwebp($filePath);
        }

        if (! $source) {
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        if (! $canvas) {
            imagedestroy($source);
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        if ($mimeType === 'image/png' || $mimeType === 'image/webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
            imagefilledrectangle($canvas, 0, 0, $newWidth, $newHeight, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $tmpPath = $filePath . '.opt.tmp';
        $saved   = false;
        $q       = max(50, min(95, $quality));

        if ($mimeType === 'image/jpeg' && function_exists('imagejpeg')) {
            $saved = @imagejpeg($canvas, $tmpPath, $q);
        } elseif ($mimeType === 'image/png' && function_exists('imagepng')) {
            $saved = @imagepng($canvas, $tmpPath, 7);
        } elseif ($mimeType === 'image/webp' && function_exists('imagewebp')) {
            $saved = @imagewebp($canvas, $tmpPath, $q);
        }

        imagedestroy($source);
        imagedestroy($canvas);

        if (! $saved || ! is_file($tmpPath)) {
            @unlink($tmpPath);
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        $newSize = @filesize($tmpPath) ?: 0;
        // Jika dimensi tidak berubah tapi hasil re-encode lebih besar, pertahankan file asli
        if (! $needsResize && $origSize > 0 && $newSize >= $origSize) {
            @unlink($tmpPath);
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        if (! @rename($tmpPath, $filePath)) {
            @unlink($tmpPath);
            return ['optimized' => false, 'width' => $width, 'height' => $height];
        }

        return ['optimized' => true, 'width' => $newWidth, 'height' => $newHeight];
    }
}
