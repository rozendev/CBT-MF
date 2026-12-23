/* Single Source of Truth theme state helper (Admin, Proctor, Siswa, Ruang Ujian, Kiosk). */
(function () {
    if (window.CbtTheme) return;

    var STORAGE_KEY = 'theme';
    var root = document.documentElement;

    function resolveInitial() {
        var kioskAttr = root.getAttribute('data-kiosk-theme');
        if (kioskAttr === 'dark' || kioskAttr === 'light') {
            return kioskAttr;
        }
        try {
            var saved = localStorage.getItem(STORAGE_KEY);
            if (saved === 'dark' || saved === 'light') {
                return saved;
            }
        } catch (_) {}
        return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function apply(theme, persist) {
        var next = theme === 'dark' ? 'dark' : 'light';
        root.setAttribute('data-theme', next);
        if (persist !== false) {
            try {
                localStorage.setItem(STORAGE_KEY, next);
            } catch (_) {}
        }
        syncAllButtons(next);
        return next;
    }

    function get() {
        return root.getAttribute('data-theme') === 'dark' || root.getAttribute('data-kiosk-theme') === 'dark'
            ? 'dark'
            : 'light';
    }

    function toggle() {
        return apply(get() === 'dark' ? 'light' : 'dark', true);
    }

    function syncAllButtons(theme) {
        var isDark = theme === 'dark';
        document.querySelectorAll('[data-theme-toggle-icon]').forEach(function (icon) {
            icon.className = isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
        });
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btn.setAttribute('title', isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap');
        });
    }

    // Terapkan segera sebelum paint untuk mencegah FOUC
    apply(resolveInitial(), false);

    // Sinkronkan bila APK Kiosk mengubah tema secara dinamis
    window.addEventListener('kiosk_theme_changed', function (ev) {
        var isDark = !!(ev && ev.detail && ev.detail.dark);
        apply(isDark ? 'dark' : 'light', false);
    });

    document.addEventListener('DOMContentLoaded', function () {
        syncAllButtons(get());
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            if (btn.dataset.cbtThemeBound) return;
            btn.dataset.cbtThemeBound = '1';
            btn.addEventListener('click', function () {
                toggle();
            });
        });
    });

    window.CbtTheme = {
        get: get,
        apply: apply,
        toggle: toggle,
        syncAllButtons: syncAllButtons
    };
})();
