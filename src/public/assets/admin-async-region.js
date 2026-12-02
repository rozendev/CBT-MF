/* Reusable async partial-swap helper for Admin list pages (filter, search, tabs, pagination). */
(function () {
    if (window.CbtAdminAsyncRegion) return;

    if (!document.getElementById('cbt-async-region-style')) {
        const st = document.createElement('style');
        st.id = 'cbt-async-region-style';
        st.textContent = '[data-cbt-async-region].is-loading{opacity:.55;pointer-events:none;}';
        document.head.appendChild(st);
    }

    function buildFormUrl(form) {
        const base = form.getAttribute('action') || window.location.pathname;
        const url = new URL(base, window.location.origin);
        const fd = new FormData(form);
        for (const [k, v] of fd.entries()) {
            const val = String(v).trim();
            if (val !== '') {
                url.searchParams.set(k, val);
            }
        }
        return url.toString();
    }

    function syncCsrfInputs(csrfName, token) {
        if (!csrfName || !token) return;
        document.querySelectorAll('input[name="' + csrfName + '"]').forEach(el => {
            el.value = token;
        });
    }

    function bind(options) {
        const cfg = options || {};
        const region = document.getElementById(cfg.regionId);
        if (!region) return null;
        region.setAttribute('data-cbt-async-region', '');

        const formSelector = cfg.formSelector || 'form[role="search"]';
        const linkSelector = cfg.linkSelector || 'nav a[href], .pagination a[href], a[data-async-nav][href]';
        const csrfName = cfg.csrfName || '';

        let activeCtrl = null;
        let dimTimer = null;

        async function swap(targetHref, pushHistory) {
            let urlObj;
            try {
                urlObj = new URL(targetHref, window.location.origin);
            } catch (_) {
                window.location.href = targetHref;
                return false;
            }

            if (activeCtrl) activeCtrl.abort();
            const ctrl = new AbortController();
            activeCtrl = ctrl;

            clearTimeout(dimTimer);
            dimTimer = setTimeout(() => {
                region.classList.add('is-loading');
                region.setAttribute('aria-busy', 'true');
            }, 80);

            try {
                const res = await fetch(urlObj.toString(), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'text/html' },
                    signal: ctrl.signal,
                });
                if (res.redirected || !res.ok) {
                    window.location.href = res.url || urlObj.toString();
                    return false;
                }

                const html = await res.text();
                if (ctrl.signal.aborted) return false;

                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextRegion = doc.getElementById(cfg.regionId);
                if (!nextRegion) {
                    window.location.href = urlObj.toString();
                    return false;
                }

                region.innerHTML = nextRegion.innerHTML;

                if (csrfName) {
                    const freshCsrf = res.headers.get('X-CSRF-TOKEN')
                        || doc.querySelector('input[name="' + csrfName + '"]')?.value;
                    if (freshCsrf) syncCsrfInputs(csrfName, freshCsrf);
                }

                if (pushHistory && window.location.href !== urlObj.toString()) {
                    history.pushState({ asyncRegion: cfg.regionId }, '', urlObj.toString());
                }

                if (typeof cfg.onSwap === 'function') {
                    cfg.onSwap(doc, urlObj);
                }
                return true;
            } catch (err) {
                if (err && err.name === 'AbortError') return false;
                window.location.href = urlObj.toString();
                return false;
            } finally {
                if (activeCtrl === ctrl) {
                    clearTimeout(dimTimer);
                    region.classList.remove('is-loading');
                    region.removeAttribute('aria-busy');
                    activeCtrl = null;
                }
            }
        }

        region.addEventListener('change', function (e) {
            const select = e.target.closest('select');
            if (!select) return;
            const form = select.closest(formSelector);
            if (!form) return;
            swap(buildFormUrl(form), true);
        });

        region.addEventListener('submit', function (e) {
            const form = e.target.closest(formSelector);
            if (!form) return;
            e.preventDefault();
            swap(buildFormUrl(form), true);
        });

        region.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const link = e.target.closest(linkSelector);
            if (!link || !region.contains(link)) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            e.preventDefault();
            swap(link.href, true);
        });

        window.addEventListener('popstate', function () {
            swap(window.location.href, false);
        });

        return {
            swap,
            refresh: () => swap(window.location.href, false),
            syncCsrf: token => syncCsrfInputs(csrfName, token),
        };
    }

    window.CbtAdminAsyncRegion = { bind };
})();
