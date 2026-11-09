package id.sch.cbt.kiosk

import android.app.Activity
import android.view.View
import android.widget.LinearLayout
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat

/** Native layout only. No kiosk policy, persisted state, bridge, or WebView navigation. */
internal class NativeKioskPresentation(private val activity: Activity) {
    private var presentationWidth = -1
    private var presentationFontScale = -1f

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
            val bounds = insets.getInsets(
                WindowInsetsCompat.Type.systemBars() or
                    WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime()
            )
            view.setPadding(bounds.left, bounds.top, bounds.right, bounds.bottom)
            updateLayout()
            insets
        }
        root.addOnLayoutChangeListener { _, _, _, _, _, _, _, _, _ -> updateLayout() }
        root.post { updateLayout() }
        ViewCompat.requestApplyInsets(root)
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
