(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    var selectPropDesc = (typeof HTMLSelectElement !== 'undefined')
        ? Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')
        : null;
    var activeWrap = null;

    function closeActive(exceptWrap) {
        if (activeWrap && activeWrap !== exceptWrap) {
            activeWrap.classList.remove('is-open', 'is-dropup');
            var btn = activeWrap.querySelector('.cbt-cs-trigger');
            if (btn) btn.setAttribute('aria-expanded', 'false');
            activeWrap = null;
        }
    }

    document.addEventListener('click', function (e) {
        if (activeWrap && !activeWrap.contains(e.target)) {
            closeActive(null);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && activeWrap) {
            var btn = activeWrap.querySelector('.cbt-cs-trigger');
            closeActive(null);
            if (btn) btn.focus();
        }
    });

    function shouldEnhance(el) {
        if (!el || el.tagName !== 'SELECT') return false;
        if (el.getAttribute('data-native-select') === '1' || el.multiple) return false;
        if (el.classList.contains('swal2-select')) return false;
        if (el.hidden || el.style.display === 'none' || el.classList.contains('d-none')) return false;
        if (el.closest('.ql-toolbar, .ql-container')) return false;
        // Jika Select2 sudah aktif di halaman ini, serahkan ke Select2
        if (window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.select2 === 'function') {
            return false;
        }
        return !el.dataset.cbtCustomSelect;
    }

    function buildMenu(el, wrap, query) {
        var list = wrap.querySelector('.cbt-cs-list');
        if (!list) return;
        list.innerHTML = '';

        var q = String(query || '').trim().toLowerCase();
        var currentVal = selectPropDesc ? selectPropDesc.get.call(el) : el.value;
        var options = el.options || [];
        var shown = 0;

        for (var i = 0; i < options.length; i++) {
            var opt = options[i];
            if (opt.hidden) continue;
            var txt = opt.textContent || '';
            if (q && txt.toLowerCase().indexOf(q) === -1) continue;

            var li = document.createElement('li');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cbt-cs-option' + (opt.value === currentVal ? ' is-selected' : '');
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', opt.value === currentVal ? 'true' : 'false');
            btn.dataset.value = opt.value;
            btn.textContent = txt;
            btn.disabled = !!opt.disabled;
            btn.addEventListener('click', (function (val) {
                return function (ev) {
                    ev.stopPropagation();
                    el.__cbtCsSelf = true;
                    try {
                        if (selectPropDesc) selectPropDesc.set.call(el, val);
                        else el.value = val;
                        syncLabel(el, wrap);
                        closeActive(null);
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                        el.dispatchEvent(new Event('change', { bubbles: true }));
                    } finally {
                        el.__cbtCsSelf = false;
                    }
                };
            })(opt.value));
            li.appendChild(btn);
            list.appendChild(li);
            shown++;
        }

        if (shown === 0) {
            var empty = document.createElement('li');
            empty.className = 'cbt-cs-empty';
            empty.textContent = 'Tidak ada pilihan cocok';
            list.appendChild(empty);
        }
    }

    function syncLabel(el, wrap) {
        if (!wrap) return;
        var label = wrap.querySelector('.cbt-cs-label');
        var trigger = wrap.querySelector('.cbt-cs-trigger');
        if (!label || !trigger) return;

        var currentVal = selectPropDesc ? selectPropDesc.get.call(el) : el.value;
        var selectedOpt = null;
        var options = el.options || [];
        for (var i = 0; i < options.length; i++) {
            if (options[i].value === currentVal) {
                selectedOpt = options[i];
                break;
            }
        }
        var fallbackText = options.length > 0 ? options[0].textContent : '-- Pilih --';
        var displayText = selectedOpt ? selectedOpt.textContent : fallbackText;
        label.textContent = displayText;
        trigger.classList.toggle('is-placeholder', !currentVal);
        trigger.disabled = !!el.disabled;
    }

    function hookValueProperty(el, wrap) {
        if (!selectPropDesc || !selectPropDesc.configurable || el.__cbtCsValHooked) {
            return;
        }
        el.__cbtCsValHooked = true;
        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () {
                return selectPropDesc.get.call(this);
            },
            set: function (v) {
                var next = (v === undefined || v === null) ? '' : String(v);
                selectPropDesc.set.call(this, next);
                syncLabel(this, wrap);
            }
        });
    }

    function bindNativeBlocker(el, trigger) {
        if (el.__cbtCsNativeBlocked) return;
        el.__cbtCsNativeBlocked = true;
        var blockNative = function (ev) {
            if (!el.dataset.cbtCustomSelect) return;
            if (ev && typeof ev.preventDefault === 'function') ev.preventDefault();
            if (ev && typeof ev.stopPropagation === 'function') ev.stopPropagation();
            if (ev && ev.type !== 'pointerdown' && !el.disabled && trigger && typeof trigger.click === 'function') {
                trigger.click();
            }
        };
        el.addEventListener('pointerdown', blockNative, true);
        el.addEventListener('mousedown', blockNative, true);
        el.addEventListener('click', blockNative, true);
    }

    var labelInterceptorBound = false;
    function bindLabelInterceptor() {
        if (labelInterceptorBound || typeof document === 'undefined' || !document.addEventListener) {
            return;
        }
        labelInterceptorBound = true;
        document.addEventListener('click', function (ev) {
            var target = ev.target;
            var label = target && target.closest ? target.closest('label[for]') : null;
            if (!label) return;
            var forId = label.getAttribute('for');
            if (!forId || !document.getElementById) return;
            var selectEl = document.getElementById(forId);
            if (!selectEl || selectEl.tagName !== 'SELECT' || !selectEl.dataset.cbtCustomSelect) return;
            if (typeof ev.preventDefault === 'function') ev.preventDefault();
            var trigger = selectEl.nextSibling && selectEl.nextSibling.querySelector
                ? selectEl.nextSibling.querySelector('.cbt-cs-trigger')
                : null;
            if (!selectEl.disabled && trigger && typeof trigger.click === 'function') {
                trigger.click();
            }
        }, true);
    }

    function enhanceSelect(el) {
        if (!shouldEnhance(el)) return;
        el.dataset.cbtCustomSelect = '1';
        el.classList.add('cbt-cs-hidden');
        el.tabIndex = -1;

        var wrap = document.createElement('div');
        wrap.className = 'cbt-cs-wrap';

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'cbt-cs-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        var ariaLabel = el.getAttribute('aria-label');
        if (ariaLabel) trigger.setAttribute('aria-label', ariaLabel);

        var labelSpan = document.createElement('span');
        labelSpan.className = 'cbt-cs-label';
        trigger.appendChild(labelSpan);

        var caret = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        caret.setAttribute('class', 'cbt-cs-caret');
        caret.setAttribute('viewBox', '0 0 16 16');
        caret.setAttribute('fill', 'none');
        caret.innerHTML = '<path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m3 6 5 5 5-5"/>';
        trigger.appendChild(caret);

        var panel = document.createElement('div');
        panel.className = 'cbt-cs-panel';

        var searchWrap = document.createElement('div');
        searchWrap.className = 'cbt-cs-search-wrap';
        searchWrap.style.display = 'none';
        var searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'cbt-cs-search';
        searchInput.placeholder = 'Cari pilihan...';
        searchInput.setAttribute('autocomplete', 'off');
        searchWrap.appendChild(searchInput);

        var list = document.createElement('ul');
        list.className = 'cbt-cs-list';
        list.setAttribute('role', 'listbox');

        panel.appendChild(searchWrap);
        panel.appendChild(list);
        wrap.appendChild(trigger);
        wrap.appendChild(panel);

        el.parentNode.insertBefore(wrap, el.nextSibling);
        hookValueProperty(el, wrap);
        bindNativeBlocker(el, trigger);
        syncLabel(el, wrap);

        trigger.addEventListener('click', function (ev) {
            ev.stopPropagation();
            if (el.disabled) return;
            var wasOpen = wrap.classList.contains('is-open');
            closeActive(wrap);
            if (wasOpen) {
                wrap.classList.remove('is-open', 'is-dropup');
                trigger.setAttribute('aria-expanded', 'false');
                activeWrap = null;
                return;
            }
            var showSearch = (el.options ? el.options.length : 0) >= 8;
            searchWrap.style.display = showSearch ? 'block' : 'none';
            searchInput.value = '';
            buildMenu(el, wrap, '');

            var rect = trigger.getBoundingClientRect();
            var spaceBelow = window.innerHeight - rect.bottom;
            wrap.classList.toggle('is-dropup', spaceBelow < 220 && rect.top > spaceBelow);
            wrap.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            activeWrap = wrap;

            if (showSearch) {
                setTimeout(function () { searchInput.focus(); }, 0);
            }
        });

        searchInput.addEventListener('input', function () {
            buildMenu(el, wrap, searchInput.value);
        });
        searchInput.addEventListener('click', function (ev) {
            ev.stopPropagation();
        });

        el.addEventListener('change', function () {
            if (!el.__cbtCsSelf) {
                syncLabel(el, wrap);
            }
        });

        if (typeof MutationObserver !== 'undefined') {
            var optObs = new MutationObserver(function () {
                syncLabel(el, wrap);
                if (wrap.classList.contains('is-open')) {
                    buildMenu(el, wrap, searchInput.value);
                }
            });
            optObs.observe(el, { childList: true, attributes: true, attributeFilter: ['disabled'] });
        }
    }

    function enhanceAll(root) {
        var scope = root && root.querySelectorAll ? root : document;
        var selects = scope.querySelectorAll('select');
        for (var i = 0; i < selects.length; i++) {
            enhanceSelect(selects[i]);
        }
    }

    var scanTimer = null;
    function scheduleScan() {
        if (scanTimer) return;
        scanTimer = setTimeout(function () {
            scanTimer = null;
            enhanceAll(document);
        }, 0);
    }

    function init() {
        bindLabelInterceptor();
        enhanceAll(document);
        if (typeof MutationObserver !== 'undefined' && document.body) {
            new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var added = mutations[i].addedNodes;
                    for (var j = 0; j < added.length; j++) {
                        var n = added[j];
                        if (n.nodeType === 1 && (n.tagName === 'SELECT' || (n.querySelector && n.querySelector('select')))) {
                            scheduleScan();
                            return;
                        }
                    }
                }
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    window.CbtCustomSelect = {
        init: init,
        enhanceAll: enhanceAll,
        enhanceSelect: enhanceSelect
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
