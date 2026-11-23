package id.sch.cbt.kiosk

import android.app.Activity
import android.content.res.ColorStateList
import android.view.View
import android.widget.EditText
import android.widget.ImageButton
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.widget.ImageViewCompat

/** Native layout & live theme presentation. No kiosk policy, persisted state, bridge, or WebView navigation. */
internal class NativeKioskPresentation(private val activity: Activity) {
    private var presentationWidth = -1
    private var presentationFontScale = -1f
    var isDarkMode: Boolean = false
        private set

    /** Saat true (mode ujian/kiosk aktif), IME sistem otomatis disembunyikan dan tidak diberi ruang padding. */
    var shouldSuppressSystemIme: () -> Boolean = { false }

    /** Presentation only: resize the native setup without recreating an active WebView. */
    fun bind() {
        val root = activity.findViewById<View>(R.id.kioskRoot)
        // Use the same inset ownership before and after Android's edge-to-edge enforcement.
        WindowCompat.setDecorFitsSystemWindows(activity.window, false)
        WindowCompat.getInsetsController(activity.window, root).apply {
            isAppearanceLightStatusBars = false
            isAppearanceLightNavigationBars = false
        }
        ViewCompat.setOnApplyWindowInsetsListener(root) { view, insets ->
            val suppressIme = shouldSuppressSystemIme()
            if (suppressIme && insets.isVisible(WindowInsetsCompat.Type.ime())) {
                try {
                    WindowCompat.getInsetsController(activity.window, root)
                        .hide(WindowInsetsCompat.Type.ime())
                } catch (_: Throwable) {}
            }
            val mask = if (suppressIme) {
                WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout()
            } else {
                WindowInsetsCompat.Type.systemBars() or
                    WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime()
            }
            val bounds = insets.getInsets(mask)
            view.setPadding(bounds.left, bounds.top, bounds.right, bounds.bottom)
            updateLayout()
            insets
        }
        root.addOnLayoutChangeListener { _, _, _, _, _, _, _, _, _ -> updateLayout() }
        root.post { updateLayout() }
        ViewCompat.requestApplyInsets(root)
    }

    /**
     * Terapkan mode gelap/terang langsung ke seluruh view native TANPA recreate Activity,
     * sehingga WebView ujian & LockTask tidak pernah terputus saat siswa menekan toggle tema.
     */
    @Suppress("DEPRECATION")
    fun applyTheme(dark: Boolean) {
        isDarkMode = dark
        fun color(id: Int) = ContextCompat.getColor(activity, id)

        val toolbarBg = color(if (dark) R.color.dark_surface_toolbar else R.color.surface_dark)
        val toolbarDivider = color(if (dark) R.color.toolbar_divider_dark else R.color.toolbar_divider_light)
        val setupBg = color(if (dark) R.color.dark_surface_bg else R.color.surface_bg)
        val primaryText = color(if (dark) R.color.dark_text_primary else R.color.text_primary)
        val secondaryText = color(if (dark) R.color.dark_text_secondary else R.color.text_secondary)
        val accentText = color(if (dark) R.color.dark_text_accent else R.color.text_accent)
        val headlineText = color(if (dark) R.color.dark_text_primary else R.color.surface_dark)
        val dividerColor = color(if (dark) R.color.dark_border else R.color.border_light)

        activity.window.statusBarColor = toolbarBg
        activity.window.navigationBarColor = toolbarBg

        activity.findViewById<View>(R.id.kioskRoot)?.setBackgroundColor(toolbarBg)
        activity.findViewById<View>(R.id.kioskToolbar)?.setBackgroundColor(toolbarBg)
        activity.findViewById<View>(R.id.kioskToolbarDivider)?.setBackgroundColor(toolbarDivider)
        activity.findViewById<View>(R.id.setupLayout)?.setBackgroundColor(setupBg)

        activity.findViewById<View>(R.id.setupIntro)?.setBackgroundResource(
            if (dark) R.drawable.bg_hero_dark else R.drawable.bg_hero
        )
        activity.findViewById<View>(R.id.setupForm)?.setBackgroundResource(
            if (dark) R.drawable.bg_card_dark else R.drawable.bg_card
        )
        activity.findViewById<EditText>(R.id.etServerUrl)?.apply {
            setBackgroundResource(if (dark) R.drawable.bg_input_dark else R.drawable.bg_input)
            setTextColor(primaryText)
            setHintTextColor(secondaryText)
        }
        activity.findViewById<TextView>(R.id.tvBundleStatus)?.apply {
            setBackgroundResource(if (dark) R.drawable.bg_info_badge_dark else R.drawable.bg_info_badge)
            setTextColor(accentText)
        }

        for (id in intArrayOf(
            R.id.setupTitleText, R.id.setupInfoTitle, R.id.setupFormTitle,
            R.id.setupServerUrlLabel, R.id.setupToolsTitle
        )) {
            activity.findViewById<TextView>(id)?.setTextColor(primaryText)
        }
        activity.findViewById<TextView>(R.id.setupHeadline)?.setTextColor(headlineText)

        for (id in intArrayOf(
            R.id.setupBrandNote, R.id.setupSubtitle, R.id.setupInfoBody,
            R.id.setupFormHelp, R.id.setupCompactInfo, R.id.setupFooter
        )) {
            activity.findViewById<TextView>(id)?.setTextColor(secondaryText)
        }

        activity.findViewById<View>(R.id.setupFormDivider)?.setBackgroundColor(dividerColor)
        activity.findViewById<View>(R.id.setupIntroDivider)?.setBackgroundColor(
            if (dark) dividerColor else 0xFFB6D7D1.toInt()
        )
        activity.findViewById<android.widget.Button>(R.id.btnUpdateBundle)?.apply {
            setBackgroundResource(if (dark) R.drawable.bg_button_secondary_dark else R.drawable.bg_button_secondary)
            if (dark) {
                setTextColor(accentText)
            } else {
                setTextColor(ContextCompat.getColorStateList(activity, R.color.button_secondary_text))
            }
        }
        for (id in intArrayOf(R.id.btnImportBundle, R.id.btnTestBeep)) {
            activity.findViewById<android.widget.Button>(id)?.apply {
                setBackgroundResource(if (dark) R.drawable.bg_button_text_dark else R.drawable.bg_button_text)
                if (dark) {
                    setTextColor(accentText)
                } else {
                    setTextColor(ContextCompat.getColorStateList(activity, R.color.button_secondary_text))
                }
            }
        }

        val toggleIcon = if (dark) R.drawable.ic_light_mode else R.drawable.ic_dark_mode
        val toggleDesc = activity.getString(if (dark) R.string.btn_theme_light else R.string.btn_theme_dark)
        activity.findViewById<ImageButton>(R.id.btnToggleTheme)?.apply {
            setImageResource(toggleIcon)
            contentDescription = toggleDesc
            tooltipText = toggleDesc
        }
        activity.findViewById<ImageButton>(R.id.btnSetupThemeToggle)?.apply {
            setImageResource(toggleIcon)
            contentDescription = toggleDesc
            tooltipText = toggleDesc
            ImageViewCompat.setImageTintList(
                this,
                ColorStateList.valueOf(if (dark) accentText else color(R.color.surface_dark))
            )
        }
    }

    fun updateLayout() {
        val root = activity.findViewById<View>(R.id.kioskRoot) ?: return
        val availableWidth = root.width - root.paddingLeft - root.paddingRight
        if (availableWidth <= 0) return
        val fontScale = activity.resources.configuration.fontScale
        if (presentationWidth == availableWidth && presentationFontScale == fontScale) return
        presentationWidth = availableWidth
        presentationFontScale = fontScale
        val density = activity.resources.displayMetrics.density
        fun dp(value: Int) = (value * density).toInt()

        val content = activity.findViewById<LinearLayout>(R.id.setupContent)
        val contentWidth = minOf(availableWidth - dp(40), dp(1120)).coerceAtLeast(1)
        content.layoutParams = content.layoutParams.apply { width = contentWidth }
        val wide = availableWidth >= dp(840) && fontScale <= 1.3f
        activity.findViewById<LinearLayout>(R.id.setupColumns).orientation =
            if (wide) LinearLayout.HORIZONTAL else LinearLayout.VERTICAL
        activity.findViewById<View>(R.id.setupIntro).layoutParams = LinearLayout.LayoutParams(
            if (wide) 0 else LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
            if (wide) 0.85f else 0f
        )
        activity.findViewById<View>(R.id.setupForm).layoutParams = LinearLayout.LayoutParams(
            if (wide) 0 else LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
            if (wide) 1.15f else 0f
        ).apply {
            marginStart = if (wide) dp(20) else 0
            topMargin = if (wide) 0 else dp(16)
        }
        for (id in intArrayOf(R.id.setupIntroDivider, R.id.setupInfoTitle, R.id.setupInfoBody)) {
            activity.findViewById<View>(id).visibility = if (wide) View.VISIBLE else View.GONE
        }
        activity.findViewById<View>(R.id.setupCompactInfo).visibility = if (wide) View.GONE else View.VISIBLE
        activity.findViewById<View>(R.id.setupArtwork).visibility =
            if (fontScale > 1.3f || availableWidth < dp(360)) View.GONE else View.VISIBLE
    }
}
