/*
 * CBT-MF PWA-Lite Service Worker (Khusus Staf: Admin, Guru, Pengawas)
 *
 * Kebijakan ketat (Zero Implicit State):
 * - 0% cache untuk HTML, /api/*, /student/*, /static/*, token CSRF, atau sesi.
 * - Hanya mencegat navigasi HTML (mode === 'navigate') untuk /admin, /proctor, /login
 *   secara network-only dengan layar fallback offline sederhana bila jaringan putus.
 * - Seluruh request lain dilewatkan langsung oleh browser tanpa campur tangan SW.
 */
'use strict';

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys()
            .then(function (keys) {
                return Promise.all(keys.map(function (k) { return caches.delete(k); }));
            })
            .catch(function () {})
            .then(function () { return self.clients.claim(); })
    );
});

var OFFLINE_HTML = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
    + '<meta name="viewport" content="width=device-width,initial-scale=1">'
    + '<title>Koneksi Terputus</title>'
    + '<style>body{margin:0;min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:24px;'
    + 'background:#0b0d0f;color:#eceef0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}'
    + '.box{max-width:420px;width:100%;padding:28px;border-radius:16px;background:#13171b;border:1px solid rgba(255,255,255,.1);text-align:center;}'
    + 'h1{margin:0 0 10px;font-size:1.25rem;}p{margin:0 0 20px;color:#9aa3ad;line-height:1.55;font-size:.92rem;}'
    + 'button{min-height:44px;padding:10px 20px;border:0;border-radius:10px;background:#0e8a6b;color:#fff;font-weight:600;font-size:.92rem;cursor:pointer;}</style>'
    + '</head><body><div class="box"><h1>Koneksi ke Server Terputus</h1>'
    + '<p>Panel Staf CBT membutuhkan koneksi jaringan ke server sekolah. Periksa Wi-Fi/LAN Anda lalu coba lagi.</p>'
    + '<button type="button" onclick="location.reload()">Coba Lagi</button></div></body></html>';

function isStaffNavigationPath(pathname) {
    return pathname === '/login'
        || pathname === '/admin' || pathname.indexOf('/admin/') === 0
        || pathname === '/proctor' || pathname.indexOf('/proctor/') === 0;
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET' || req.mode !== 'navigate') {
        return;
    }

    var url;
    try {
        url = new URL(req.url);
    } catch (_) {
        return;
    }

    if (url.origin !== self.location.origin || !isStaffNavigationPath(url.pathname)) {
        return;
    }

    event.respondWith(
        fetch(req).catch(function () {
            return new Response(OFFLINE_HTML, {
                status: 503,
                headers: {
                    'Content-Type': 'text/html; charset=utf-8',
                    'Cache-Control': 'no-store'
                }
            });
        })
    );
});
