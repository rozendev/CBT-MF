(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    var SELECT2_ID = 'cbtS2';
    var rescanTimer = null;
    var selectPropDesc = (typeof HTMLSelectElement !== 'undefined')
        ? Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')
        : null;

    function hasSelect2() {
        return !!(window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.select2 === 'function');
    }

    function shouldEnhance(el) {
        if (!el || el.tagName !== 'SELECT') return false;
        if (el.getAttribute('data-native-select') === '1' || el.getAttribute('data-native-select') === 'true') {
            return false;
        }
        // Jangan sentuh internal picker milik Quill, SweetAlert2 (.swal2-select tersembunyi),
        // elemen select yang sengaja disembunyikan, atau elemen internal Select2
        if (el.classList.contains('swal2-select')) {
            return false;
        }
        if (el.hidden || el.style.display === 'none' || el.classList.contains('d-none')) {
            return false;
        }
        if (el.closest('.ql-toolbar, .ql-container, .ql-editor')) {
            return false;
        }
        if (el.classList.contains('select2-hidden-accessible')) {
            return false;
        }
        return true;
    }

    function hookValueProperty(el) {
        if (!selectPropDesc || !selectPropDesc.configurable || el.__cbtS2ValHooked) {
            return;
        }
        el.__cbtS2ValHooked = true;
        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () {
                return selectPropDesc.get.call(this);
            },
            set: function (v) {
                var next = (v === undefined || v === null) ? '' : String(v);
                var prev = selectPropDesc.get.call(this);
                selectPropDesc.set.call(this, next);
                if (prev !== next && !this.__cbtS2Self && window.jQuery) {
                    var $el = window.jQuery(this);
                    if ($el.data('select2')) {
                        $el.trigger('change.select2');
                    }
                }
            }
        });
    }

    function matchesAllTokens(haystack, tokens) {
        for (var i = 0; i < tokens.length; i++) {
            if (haystack.indexOf(tokens[i]) === -1) {
                return false;
            }
        }
        return true;
    }

    /**
     * Matcher Select2 yang sadar <optgroup>:
     * - Jika kata kunci cocok dengan label <optgroup> (mis. nama Modul "BAHASA INDONESIA"),
     *   tampilkan seluruh <option> (subjek) di dalam optgroup tersebut agar bisa dipilih.
     * - Mendukung pencarian gabungan lintas modul + subjek (mis. "bahasa sumatif").
     * - Tidak pernah mengembalikan header <optgroup> kosong tanpa child.
     */
    function optgroupAwareMatcher(params, data) {
        if (!data) {
            return null;
        }
        var rawTerm = (params && params.term) ? String(params.term).trim() : '';
        if (rawTerm === '') {
            return data;
        }
        var tokens = rawTerm.toLowerCase().split(/\s+/).filter(Boolean);
        if (tokens.length === 0) {
            return data;
        }

        if (Array.isArray(data.children)) {
            if (data.children.length === 0) {
                return null;
            }
            var groupText = String(data.text || '').toLowerCase();
            if (matchesAllTokens(groupText, tokens)) {
                return Object.assign({}, data, { children: data.children.slice() });
            }
            var filteredChildren = [];
            for (var c = 0; c < data.children.length; c++) {
                var child = data.children[c];
                var childText = String((child && child.text) || '').toLowerCase();
                var childExtra = (child && child.element && child.element.getAttribute)
                    ? String(child.element.getAttribute('data-search-text') || '').toLowerCase()
                    : '';
                if (matchesAllTokens(groupText + ' ' + childText + ' ' + childExtra, tokens)) {
                    filteredChildren.push(child);
                }
            }
            if (filteredChildren.length > 0) {
                return Object.assign({}, data, { children: filteredChildren });
            }
            return null;
        }

        if (typeof data.text === 'undefined') {
            return null;
        }
        var optText = String(data.text || '').toLowerCase();
        var optExtra = (data.element && data.element.getAttribute)
            ? String(data.element.getAttribute('data-search-text') || '').toLowerCase()
            : '';
        return matchesAllTokens(optText + ' ' + optExtra, tokens) ? data : null;
    }

    function buildSelect2Options(el) {
        var $ = window.jQuery;
        var isCompact = el.classList.contains('tf-dt24-sel');
        var isSmall = el.classList.contains('form-select-sm');
        var isExamMatch = !!el.closest('.exam-match-row, .st-match-row, #fbBody');
        var forceSearch = el.getAttribute('data-search') === 'true' || el.classList.contains('select2');
        var disableSearch = el.getAttribute('data-search') === 'false' || isCompact;

        var optCount = el.options ? el.options.length : 0;
        var searchThreshold = isExamMatch ? 8 : 7;
        var minSearch = disableSearch ? Infinity : (forceSearch || el.multiple ? 0 : searchThreshold);
        if (!forceSearch && !disableSearch && optCount < minSearch) {
            minSearch = Infinity;
        }

        var containerCss = [];
        if (isSmall) containerCss.push('cbt-s2-sm');
        if (isCompact) containerCss.push('cbt-s2-compact');

        var opts = {
            theme: 'bootstrap-5',
            width: isCompact ? 'style' : '100%',
            minimumResultsForSearch: minSearch,
            matcher: optgroupAwareMatcher,
            language: {
                noResults: function () { return 'Tidak ada hasil cocok'; },
                searching: function () { return 'Mencari...'; }
            }
        };

        if (containerCss.length > 0) {
            opts.containerCssClass = containerCss.join(' ');
        }

        var placeholder = el.getAttribute('data-placeholder');
        if (placeholder) {
            opts.placeholder = placeholder;
        }

        var modalParent = el.closest('.modal, .swal2-popup, .kop-drawer');
        if (modalParent) {
            opts.dropdownParent = $(modalParent);
        }

        return opts;
    }

    function syncDisabledState(el) {
        if (!window.jQuery) return;
        var $el = window.jQuery(el);
        if (!$el.data('select2')) return;
        var container = $el.next('.select2-container');
        if (el.disabled) {
            container.addClass('select2-container--disabled');
        } else {
            container.removeClass('select2-container--disabled');
        }
    }

    var labelInterceptorBound = false;

    function isControlledSelect(el) {
        if (!el || el.tagName !== 'SELECT') return false;
        if (el.getAttribute('data-native-select') === '1' || el.getAttribute('data-native-select') === 'true') {
            return false;
        }
        return !!(el.dataset[SELECT2_ID] === '1' || el.classList.contains('select2-hidden-accessible'));
    }

    function openSelect2(el) {
        if (!el || el.disabled || !hasSelect2()) return;
        var $el = window.jQuery(el);
        if ($el.data('select2')) {
            try {
                $el.select2('open');
            } catch (e) {}
        }
    }

    function bindNativeBlocker(el) {
        if (el.__cbtS2NativeBlocked) return;
        el.__cbtS2NativeBlocked = true;

        var blockNative = function (ev) {
            if (!isControlledSelect(el)) return;
            if (ev && typeof ev.preventDefault === 'function') ev.preventDefault();
            if (ev && typeof ev.stopPropagation === 'function') ev.stopPropagation();
            if (ev && ev.type !== 'pointerdown') {
                openSelect2(el);
            }
        };

        el.addEventListener('pointerdown', blockNative, true);
        el.addEventListener('mousedown', blockNative, true);
        el.addEventListener('click', blockNative, true);
    }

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
            if (!isControlledSelect(selectEl)) return;
            if (typeof ev.preventDefault === 'function') ev.preventDefault();
            openSelect2(selectEl);
        }, true);
    }

    function enhanceSelect(el) {
        if (!hasSelect2() || !shouldEnhance(el)) return;
        var $ = window.jQuery;
        var $el = $(el);

        if ($el.data('select2')) {
            return;
        }

        hookValueProperty(el);
        bindNativeBlocker(el);

        $el.select2(buildSelect2Options(el));
        el.dataset[SELECT2_ID] = '1';
        el.tabIndex = -1;

        if (el.classList.contains('form-select-sm')) {
            $el.next('.select2-container').addClass('cbt-s2-sm');
        }
        if (el.classList.contains('tf-dt24-sel')) {
            $el.next('.select2-container').addClass('cbt-s2-compact');
        }

        $el.on('select2:select.cbtS2 select2:unselect.cbtS2 select2:clear.cbtS2', function () {
            el.__cbtS2Self = true;
            try {
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            } finally {
                el.__cbtS2Self = false;
            }
        });

        el.addEventListener('change', function () {
            if (el.__cbtS2Self || !window.jQuery) return;
            var $target = window.jQuery(el);
            if ($target.data('select2')) {
                $target.trigger('change.select2');
            }
        });

        watchSelectElement(el);
    }

    function refreshSelect(el) {
        if (!hasSelect2() || !el || el.tagName !== 'SELECT') return;
        var $ = window.jQuery;
        var $el = $(el);
        if (!$el.data('select2')) {
            enhanceSelect(el);
            return;
        }
        var currentVal = selectPropDesc ? selectPropDesc.get.call(el) : el.value;
        try {
            $el.off('.cbtS2');
            $el.select2('destroy');
        } catch (e) {}
        el.dataset[SELECT2_ID] = '';
        if (currentVal !== undefined && selectPropDesc) {
            selectPropDesc.set.call(el, currentVal);
        }
        enhanceSelect(el);
    }

    function watchSelectElement(el) {
        if (el.__cbtS2Observed || typeof MutationObserver === 'undefined') return;
        el.__cbtS2Observed = true;

        var optTimer = null;
        var obs = new MutationObserver(function (mutations) {
            var optionsChanged = false;
            var attrChanged = false;
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                if (m.type === 'childList') optionsChanged = true;
                if (m.type === 'attributes') attrChanged = true;
            }
            if (attrChanged) {
                syncDisabledState(el);
            }
            if (optionsChanged) {
                if (optTimer) clearTimeout(optTimer);
                optTimer = setTimeout(function () {
                    optTimer = null;
                    refreshSelect(el);
                }, 0);
            }
        });
        obs.observe(el, {
            childList: true,
            subtree: false,
            attributes: true,
            attributeFilter: ['disabled']
        });
    }

    function enhanceAll(root) {
        if (!hasSelect2()) return;
        var scope = root && root.querySelectorAll ? root : document;
        var selects = scope.querySelectorAll('select');
        for (var i = 0; i < selects.length; i++) {
            enhanceSelect(selects[i]);
        }
    }

    function scheduleRescan(root) {
        if (rescanTimer) return;
        rescanTimer = setTimeout(function () {
            rescanTimer = null;
            enhanceAll(root || document);
        }, 0);
    }

    var observerStarted = false;

    function setupGlobalObserver() {
        if (observerStarted || typeof MutationObserver === 'undefined' || !document.body) return;
        observerStarted = true;
        var bodyObs = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var added = mutations[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var node = added[j];
                    if (node.nodeType !== 1) continue;
                    if (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select'))) {
                        scheduleRescan(document);
                        return;
                    }
                }
            }
        });
        bodyObs.observe(document.body, { childList: true, subtree: true });
    }

    function init() {
        bindLabelInterceptor();
        if (!hasSelect2()) return;
        enhanceAll(document);
        setupGlobalObserver();
    }

    window.CbtSelect2 = {
        init: init,
        enhanceAll: enhanceAll,
        enhanceSelect: enhanceSelect,
        refreshSelect: refreshSelect,
        matcher: optgroupAwareMatcher
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    if (typeof window.addEventListener === 'function') {
        window.addEventListener('load', init);
    }
})();
