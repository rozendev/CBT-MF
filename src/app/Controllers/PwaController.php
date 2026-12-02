<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AppearanceHelper;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * PWA-Lite khusus Staf (Admin, Guru, Pengawas).
 * Menghasilkan Web App Manifest dinamis dari SettingModel agar branding
 * (nama sekolah, warna tema, logo) tetap satu sumber kebenaran.
 */
class PwaController extends BaseController
{
    public function staffManifest(): ResponseInterface
    {
        $appName        = 'CBT-MF';
        $appDescription = 'Panel Admin & Pengawas CBT';
        $primaryColor   = '#0e8a6b';
        $appLogo        = '';

        try {
            $setting        = new SettingModel();
            $appName        = trim((string) $setting->getValue('app_name', 'CBT-MF')) ?: 'CBT-MF';
            $appDescription = trim((string) $setting->getValue('app_description', $appDescription)) ?: $appDescription;
            $primaryColor   = AppearanceHelper::sanitizeHex((string) $setting->getValue('primary_color', '#0e8a6b'), '#0e8a6b');
            $appLogo        = trim((string) $setting->getValue('app_logo', ''));
        } catch (\Throwable $e) {
            // Fallback ke nilai default bila DB sedang tidak tersedia
        }

        $shortName = mb_strlen($appName) > 16 ? mb_substr($appName, 0, 16) : $appName;

        $icons = [
            [
                'src'     => base_url('assets/icons/pwa-staff-192.png'),
                'sizes'   => '192x192',
                'type'    => 'image/png',
                'purpose' => 'any maskable',
            ],
            [
                'src'     => base_url('assets/icons/pwa-staff-512.png'),
                'sizes'   => '512x512',
                'type'    => 'image/png',
                'purpose' => 'any maskable',
            ],
        ];

        // Jika sekolah mengunggah logo PNG/WebP lokal, ikut sertakan sebagai ikon tambahan
        if ($appLogo !== '' && !preg_match('#^https?://#i', $appLogo)) {
            $ext  = strtolower(pathinfo($appLogo, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'svg'  => 'image/svg+xml',
                default => null,
            };
            if ($mime !== null) {
                array_unshift($icons, [
                    'src'     => base_url($appLogo),
                    'sizes'   => $ext === 'svg' ? 'any' : '512x512',
                    'type'    => $mime,
                    'purpose' => 'any',
                ]);
            }
        }

        $manifest = [
            'id'               => '/admin/dashboard',
            'name'             => $appName . ' — Panel Staf',
            'short_name'       => $shortName,
            'description'      => $appDescription,
            'lang'             => 'id',
            'start_url'        => base_url('login'),
            'scope'            => '/',
            'display'          => 'standalone',
            'orientation'      => 'any',
            'background_color' => '#0b0d0f',
            'theme_color'      => $primaryColor,
            'icons'            => $icons,
        ];

        return $this->response
            ->setHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->setHeader('Cache-Control', 'public, max-age=300')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody((string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
