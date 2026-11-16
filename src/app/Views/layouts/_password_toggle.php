<script>
(function () {
    function bindPasswordToggles() {
        document.querySelectorAll('.toggle-password').forEach(function (btn) {
            if (btn.dataset.pwToggleBound === '1') return;
            btn.dataset.pwToggleBound = '1';

            var input = document.getElementById(btn.dataset.target);
            if (!input) return;

            var eye = btn.querySelector('.icon-eye, .bi-eye');
            var eyeSlash = btn.querySelector('.icon-eye-slash, .bi-eye-slash');
            var showLabel = btn.dataset.labelShow || 'Tampilkan password';
            var hideLabel = btn.dataset.labelHide || 'Sembunyikan password';

            var syncIcon = function () {
                var isShown = input.type !== 'password';
                if (eye) eye.classList.toggle('d-none', isShown);
                if (eyeSlash) eyeSlash.classList.toggle('d-none', !isShown);
                btn.setAttribute('aria-label', isShown ? hideLabel : showLabel);
                btn.setAttribute('aria-pressed', isShown ? 'true' : 'false');
            };

            syncIcon();
            if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
                window.addEventListener('pageshow', syncIcon);
            }
            btn.addEventListener('click', function () {
                input.type = input.type === 'password' ? 'text' : 'password';
                syncIcon();
            });
        });
    }

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindPasswordToggles);
        } else {
            bindPasswordToggles();
        }
    }
})();
</script>
