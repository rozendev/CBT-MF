package id.sch.cbt.kiosk

/**
 * Pure accessibility helpers for Native Kiosk font zoom & image-safe WebView dark theme.
 * Kept free of Android framework state so JVM unit tests can verify every step and CSS rule.
 */
object KioskAccessibility {

    const val PREF_DARK_MODE = "kiosk_dark_mode"
    const val PREF_FONT_ZOOM = "kiosk_font_zoom"

    const val DEFAULT_FONT_ZOOM = 100
    val FONT_ZOOM_STEPS = intArrayOf(85, 100, 115, 130, 150)

    const val DARK_STYLE_ELEMENT_ID = "cbt-kiosk-dark-mode"

    fun clampZoom(zoom: Int): Int {
        val min = FONT_ZOOM_STEPS.first()
        val max = FONT_ZOOM_STEPS.last()
        return zoom.coerceIn(min, max)
    }

    fun stepDown(current: Int): Int {
        val clamped = clampZoom(current)
        for (i in FONT_ZOOM_STEPS.lastIndex downTo 0) {
            if (FONT_ZOOM_STEPS[i] < clamped) {
                return FONT_ZOOM_STEPS[i]
            }
        }
        return FONT_ZOOM_STEPS.first()
    }

    fun stepUp(current: Int): Int {
        val clamped = clampZoom(current)
        for (step in FONT_ZOOM_STEPS) {
            if (step > clamped) {
                return step
            }
        }
        return FONT_ZOOM_STEPS.last()
    }

    /**
     * CSS tema gelap untuk WebView ujian & bundle:
     * - Menggelapkan surface, kartu soal, input, dan teks dengan kontras nyaman.
     * - Sengaja melindungi img/svg/canvas/video (filter: none) serta memberi latar
     *   terang lembut pada gambar soal agar rumus/gambar hitam transparan tetap terbaca.
     */
    const val WEBVIEW_DARK_CSS =
        ":root, html, body {" +
            " color-scheme: dark;" +
            " --kiosk-bg: #0f171a;" +
            " --kiosk-surface: #162328;" +
            " --kiosk-card: #162328;" +
            " --kiosk-ink: #e8f2f3;" +
            " --kiosk-muted: #a2bcc2;" +
            " --kiosk-border: #263b42;" +
            " --kiosk-dark: #0b1316;" +
            " --kiosk-on-dark: #cfe4e6;" +
            " --kiosk-accent: #4fd1c5;" +
            " background-color: #0f171a !important;" +
            " color: #e8f2f3 !important;" +
        "}" +
        " .k-bundle, .k-wrap, .k-main, .exam-body, .exam-main, .exam-shell, .exam-container, main {" +
            " background-color: #0f171a !important;" +
            " color: #e8f2f3 !important;" +
        "}" +
        " .k-card, .k-idbar, .card, .bg-white, .bg-light, .exam-card, .question-card, .option-card," +
        " .option-item, .choice-item, .list-group-item, .modal-content, .swal2-popup, .exam-sidebar, .q-sidebar {" +
            " background-color: #162328 !important;" +
            " color: #e8f2f3 !important;" +
            " border-color: #263b42 !important;" +
        "}" +
        " .k-appbar, .k-bundle .exam-topbar, .exam-topbar {" +
            " background-color: #0b1316 !important;" +
            " border-bottom: 1px solid #22353b !important;" +
        "}" +
        " .k-muted, .text-muted, .form-text, small, .k-pagehead p {" +
            " color: #a2bcc2 !important;" +
        "}" +
        " .text-dark, h1, h2, h3, h4, h5, h6, label, .k-test-name, .swal2-title, .swal2-html-container {" +
            " color: #e8f2f3 !important;" +
        "}" +
        " input, textarea, select, .form-control, .form-select, .k-input {" +
            " background-color: #1d2e34 !important;" +
            " color: #e8f2f3 !important;" +
            " border-color: #2d464f !important;" +
        "}" +
        " input::placeholder, textarea::placeholder { color: #7f9ba3 !important; }" +
        " .q-grid-btn:not(.answered):not(.unsure):not(.current) {" +
            " background-color: #1d2e34 !important;" +
            " color: #e8f2f3 !important;" +
            " border-color: #2d464f !important;" +
        "}" +
        " .k-btn--ghost, .btn-outline-secondary, .btn-light, .swal2-cancel.swal2-styled {" +
            " background-color: #1d2e34 !important;" +
            " color: #e8f2f3 !important;" +
            " border-color: #34525c !important;" +
        "}" +
        " .swal2-popup select.swal2-select + .select2-container { display: none !important; }" +
        " table, th, td { color: #e8f2f3 !important; border-color: #263b42 !important; }" +
        " img, svg, canvas, video { filter: none !important; }" +
        " .question-content img, .option-text img, .k-qbody img, .exam-question img, main img:not(.k-appbar__logo) {" +
            " background-color: #ffffff !important;" +
            " border-radius: 6px;" +
            " padding: 3px;" +
        "}"

    fun buildWebViewThemeScript(isDark: Boolean): String {
        val escapedCss = WEBVIEW_DARK_CSS
            .replace("\\", "\\\\")
            .replace("'", "\\'")
        return if (isDark) {
            "(function(){" +
                "try{" +
                "var d=document,id='$DARK_STYLE_ELEMENT_ID',el=d.getElementById(id);" +
                "if(!el){el=d.createElement('style');el.id=id;(d.head||d.documentElement).appendChild(el);}" +
                "el.textContent='$escapedCss';" +
                "d.documentElement.setAttribute('data-theme','dark');" +
                "d.documentElement.setAttribute('data-kiosk-theme','dark');" +
                "window.dispatchEvent(new CustomEvent('kiosk_theme_changed',{detail:{dark:true}}));" +
                "}catch(e){}" +
            "})();"
        } else {
            "(function(){" +
                "try{" +
                "var d=document,el=d.getElementById('$DARK_STYLE_ELEMENT_ID');" +
                "if(el&&el.parentNode){el.parentNode.removeChild(el);}" +
                "d.documentElement.setAttribute('data-theme','light');" +
                "d.documentElement.setAttribute('data-kiosk-theme','light');" +
                "window.dispatchEvent(new CustomEvent('kiosk_theme_changed',{detail:{dark:false}}));" +
                "}catch(e){}" +
            "})();"
        }
    }
}
