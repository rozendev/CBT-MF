/*
 * PWA-Lite Staff Registration & Install Prompt Helper (Admin & Proctor only).
 * Tidak pernah dimuat di halaman siswa, ruang ujian, atau Kiosk EXAMBRO.
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    var deferredPrompt = null;

    function toggleInstallUi(show) {
        document.querySelectorAll('[data-pwa-install-wrap]').forEach(function (el) {
            el.hidden = !show;
        });
    }

    // Daftarkan SW hanya pada secure context (HTTPS / localhost); silent no-op di HTTP LAN
    if (window.isSecureContext && 'serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            var swUrl = document.currentScript?.dataset.swUrl
                || document.querySelector('script[data-sw-url]')?.getAttribute('data-sw-url')
                || '/sw-staff.js';
            navigator.serviceWorker.register(swUrl, { scope: '/' }).catch(function () {});
        });
    }

    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredPrompt = event;
        toggleInstallUi(true);
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        toggleInstallUi(false);
    });

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-pwa-install-btn]');
        if (!btn || !deferredPrompt) return;
        event.preventDefault();
        var promptEvent = deferredPrompt;
        deferredPrompt = null;
        toggleInstallUi(false);
        try {
            promptEvent.prompt();
        } catch (_) {}
    });
})();
