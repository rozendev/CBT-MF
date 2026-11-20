package id.sch.cbt.kiosk

import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Rect
import android.os.Bundle
import android.text.InputType
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.EditText
import android.widget.ImageButton
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import androidx.core.graphics.Insets
import androidx.core.graphics.ColorUtils
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import java.io.File
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/** Real Android resource inflation/measurement; does not start the kiosk or contact a server. */
@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35], qualifiers = "w360dp-h800dp-mdpi")
@GraphicsMode(GraphicsMode.Mode.NATIVE)
class NativeKioskPresentationTest {
    class HostActivity : AppCompatActivity() {
        internal lateinit var presentation: NativeKioskPresentation
        override fun onCreate(savedInstanceState: Bundle?) {
            setTheme(R.style.Theme_CBTKiosk)
            super.onCreate(savedInstanceState)
            setContentView(R.layout.activity_main)
            presentation = NativeKioskPresentation(this).also { it.bind() }
        }
    }

    private fun host() = Robolectric.buildActivity(HostActivity::class.java).setup().get()

    private fun layout(view: View, width: Int, height: Int) {
        fun forceLayoutTree(current: View) {
            current.forceLayout()
            if (current is ViewGroup) for (i in 0 until current.childCount) forceLayoutTree(current.getChildAt(i))
        }
        repeat(3) {
            // Manual sizes simulate a ViewRoot traversal after the responsive listener requests layout.
            forceLayoutTree(view)
            view.measure(View.MeasureSpec.makeMeasureSpec(width, View.MeasureSpec.EXACTLY),
                View.MeasureSpec.makeMeasureSpec(height, View.MeasureSpec.EXACTLY))
            view.layout(0, 0, width, height)
        }
    }

    private fun assertFitsHorizontally(root: ViewGroup, child: View = root) {
        if (child.visibility != View.VISIBLE) return
        if (child !== root) {
            val bounds = Rect(0, 0, child.width, child.height)
            root.offsetDescendantRectToMyCoords(child, bounds)
            assertTrue("${child.javaClass.simpleName} outside left edge: $bounds", bounds.left >= 0)
            assertTrue("${child.javaClass.simpleName} outside right edge: $bounds", bounds.right <= root.width)
        }
        if (child is ViewGroup) for (i in 0 until child.childCount) assertFitsHorizontally(root, child.getChildAt(i))
    }

    private fun assertButtonReadable(button: Button) {
        assertTrue("Touch target too short for ${button.text}", button.height >= 48)
        assertTrue("Text clipped for ${button.text}",
            button.layout.height <= button.height - button.compoundPaddingTop - button.compoundPaddingBottom)
        for (line in 0 until button.layout.lineCount) assertEquals(0, button.layout.getEllipsisCount(line))
    }

    private fun snapshot(view: View, name: String) {
        val bitmap = Bitmap.createBitmap(view.width, view.height, Bitmap.Config.ARGB_8888)
        view.draw(Canvas(bitmap))
        val file = File("build/reports/kiosk-ui/$name.png")
        file.parentFile?.mkdirs()
        file.outputStream().use { bitmap.compress(Bitmap.CompressFormat.PNG, 100, it) }
        bitmap.recycle()
    }

    @Test fun phoneShowsSetupAndKeepsExistingControlTypes() {
        val activity = host()
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        layout(root, 360, 800)
        assertEquals(LinearLayout.VERTICAL, activity.findViewById<LinearLayout>(R.id.setupColumns).orientation)
        assertEquals(View.VISIBLE, activity.findViewById<View>(R.id.setupLayout).visibility)
        assertEquals(View.GONE, activity.findViewById<View>(R.id.examContainer).visibility)
        assertTrue(activity.findViewById<View>(R.id.etServerUrl) is EditText)
        for (id in intArrayOf(R.id.btnStartExam, R.id.btnUpdateBundle, R.id.btnImportBundle, R.id.btnTestBeep)) {
            assertButtonReadable(activity.findViewById(id))
        }
        assertTrue(activity.findViewById<View>(R.id.btnReloadPage) is ImageButton)
        assertTrue(activity.findViewById<View>(R.id.btnExitKiosk) is ImageButton)
        assertFitsHorizontally(root)
        snapshot(root, "setup-phone")
    }

    @Test fun resizeReflowsWithoutReplacingWebViewOrLosingServerInput() {
        val activity = host()
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        val webView = activity.findViewById<View>(R.id.webView)
        val input = activity.findViewById<EditText>(R.id.etServerUrl)
        input.setText("https://ujian.sekolah.sch.id")
        layout(root, 1000, 700)
        assertEquals(LinearLayout.HORIZONTAL, activity.findViewById<LinearLayout>(R.id.setupColumns).orientation)
        val intro = activity.findViewById<View>(R.id.setupIntro)
        val form = activity.findViewById<View>(R.id.setupForm)
        assertTrue(form.left >= intro.right)
        assertEquals(View.GONE, activity.findViewById<View>(R.id.setupCompactInfo).visibility)
        assertFitsHorizontally(root)
        snapshot(root, "setup-wide")
        layout(root, 360, 800)
        assertEquals(LinearLayout.VERTICAL, activity.findViewById<LinearLayout>(R.id.setupColumns).orientation)
        assertTrue(form.top >= intro.bottom)
        assertEquals("https://ujian.sekolah.sch.id", input.text.toString())
        assertSame(webView, activity.findViewById<View>(R.id.webView))
    }

    @Test fun largeTextOnShortPhoneCanScrollToEveryAction() {
        RuntimeEnvironment.setFontScale(2f)
        val activity = host()
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        layout(root, 320, 480)
        assertEquals(View.GONE, activity.findViewById<View>(R.id.setupArtwork).visibility)
        val scroll = activity.findViewById<ScrollView>(R.id.setupLayout)
        assertTrue(scroll.getChildAt(0).height > scroll.height)
        for (id in intArrayOf(R.id.btnStartExam, R.id.btnUpdateBundle, R.id.btnImportBundle, R.id.btnTestBeep)) {
            assertButtonReadable(activity.findViewById(id))
        }
        assertFitsHorizontally(root)
        scroll.fullScroll(View.FOCUS_DOWN)
        assertTrue(scroll.scrollY > 0)
        val lastAction = activity.findViewById<Button>(R.id.btnTestBeep)
        val bounds = Rect()
        assertTrue(lastAction.getGlobalVisibleRect(bounds))
        snapshot(root, "setup-large-text")
        layout(root, 1000, 700)
        assertEquals(LinearLayout.VERTICAL, activity.findViewById<LinearLayout>(R.id.setupColumns).orientation)
    }

    @Test fun keyboardAndCutoutInsetsAreNotAddedTwice() {
        val activity = host()
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        val insets = WindowInsetsCompat.Builder()
            .setInsets(WindowInsetsCompat.Type.systemBars(), Insets.of(0, 24, 0, 24))
            .setInsets(WindowInsetsCompat.Type.displayCutout(), Insets.of(12, 30, 0, 0))
            .setInsets(WindowInsetsCompat.Type.ime(), Insets.of(0, 0, 0, 280)).build()
        repeat(2) { ViewCompat.dispatchApplyWindowInsets(root, insets) }
        layout(root, 360, 800)
        assertEquals(12, root.paddingLeft)
        assertEquals(30, root.paddingTop)
        assertEquals(280, root.paddingBottom)
        assertFitsHorizontally(root)
        assertEquals(490, activity.findViewById<View>(R.id.setupLayout).height)
    }

    @Test fun disabledActionsHaveDistinctTextAndBackground() {
        val activity = host()
        layout(activity.findViewById(R.id.kioskRoot), 360, 800)
        for (id in intArrayOf(R.id.btnStartExam, R.id.btnUpdateBundle, R.id.btnImportBundle)) {
            val action = activity.findViewById<Button>(id)
            fun backgroundColor(): Int {
                val bitmap = Bitmap.createBitmap(action.width, action.height, Bitmap.Config.ARGB_8888)
                action.background.setBounds(0, 0, action.width, action.height)
                action.background.draw(Canvas(bitmap))
                val color = bitmap.getPixel(16, action.height / 2)
                bitmap.recycle()
                return color
            }
            val enabledText = action.currentTextColor
            val enabledFill = backgroundColor()
            action.isEnabled = false
            assertNotEquals(enabledText, action.currentTextColor)
            assertNotEquals(enabledFill, backgroundColor())
            action.isEnabled = true
            assertEquals(enabledText, action.currentTextColor)
        }
    }

    @Test fun examToolbarLeavesRoomForQuestionsAndAccessibleControls() {
        RuntimeEnvironment.setFontScale(2f)
        val activity = host()
        activity.findViewById<View>(R.id.setupLayout).visibility = View.GONE
        activity.findViewById<View>(R.id.examContainer).visibility = View.VISIBLE
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        // Robolectric's WebView intentionally has no renderer/onMeasure. Measure its
        // content slot with a plain View using the exact production LayoutParams.
        val webView = activity.findViewById<View>(R.id.webView)
        val container = webView.parent as ViewGroup
        val slot = View(activity).apply { layoutParams = webView.layoutParams }
        container.removeView(webView)
        container.addView(slot)
        activity.findViewById<TextView>(R.id.tvBatteryStatus).text = "100%"
        activity.findViewById<TextView>(R.id.tvNetworkStatus).text = "Terhubung"
        layout(root, 320, 480)
        for (id in intArrayOf(R.id.btnFontDecrease, R.id.btnFontIncrease, R.id.btnToggleTheme, R.id.btnReloadPage, R.id.btnExitKiosk)) {
            val action = activity.findViewById<ImageButton>(id)
            assertTrue("Compact toolbar action $id too small: ${action.width}x${action.height}", action.width >= 36 && action.height >= 36)
            assertFalse(action.contentDescription.isNullOrBlank())
        }
        val questionHeight = slot.height
        val toolbarHeight = activity.findViewById<View>(R.id.kioskToolbar).height
        val dividerHeight = activity.findViewById<View>(R.id.kioskToolbarDivider).height
        assertTrue("Compact toolbar should stay slim (<= 48dp), was $toolbarHeight", toolbarHeight <= 48)
        assertEquals(root.height - root.paddingTop - root.paddingBottom - toolbarHeight - dividerHeight, questionHeight)
        assertTrue(questionHeight > root.height / 2)
        assertFitsHorizontally(root)
        snapshot(root, "exam-toolbar")
    }

    @Test fun darkThemeSwitchPreservesWebViewAndServerInput() {
        val activity = host()
        val root = activity.findViewById<ViewGroup>(R.id.kioskRoot)
        val webView = activity.findViewById<View>(R.id.webView)
        val input = activity.findViewById<EditText>(R.id.etServerUrl)
        input.setText("https://ujian.min1pringsewu.sch.id")
        layout(root, 360, 800)

        activity.presentation.applyTheme(true)
        assertTrue(activity.presentation.isDarkMode)
        assertEquals(
            ContextCompat.getColor(activity, R.color.dark_text_primary),
            activity.findViewById<TextView>(R.id.setupTitleText).currentTextColor
        )
        assertEquals("https://ujian.min1pringsewu.sch.id", input.text.toString())
        assertSame(webView, activity.findViewById<View>(R.id.webView))
        assertFitsHorizontally(root)
        snapshot(root, "setup-phone-dark")

        activity.presentation.applyTheme(false)
        assertFalse(activity.presentation.isDarkMode)
        assertEquals(
            ContextCompat.getColor(activity, R.color.text_primary),
            activity.findViewById<TextView>(R.id.setupTitleText).currentTextColor
        )
    }

    @Test fun toolbarIconsHaveVisibleContrastAgainstToolbar() {
        val activity = host()
        val backgrounds = intArrayOf(
            ContextCompat.getColor(activity, R.color.surface_dark),
            ContextCompat.getColor(activity, R.color.dark_surface_toolbar)
        )
        val icons = intArrayOf(
            R.drawable.ic_text_decrease,
            R.drawable.ic_text_increase,
            R.drawable.ic_dark_mode,
            R.drawable.ic_light_mode,
            R.drawable.ic_exit,
            R.drawable.ic_refresh,
            R.drawable.ic_battery,
            R.drawable.ic_wifi
        )
        for (background in backgrounds) {
            for (id in icons) {
                val drawable = requireNotNull(ContextCompat.getDrawable(activity, id))
                val bitmap = Bitmap.createBitmap(48, 48, Bitmap.Config.ARGB_8888)
                drawable.setBounds(0, 0, 48, 48)
                drawable.draw(Canvas(bitmap))
                var opaquePixels = 0
                for (x in 0 until 48) for (y in 0 until 48) {
                    val pixel = bitmap.getPixel(x, y)
                    if (Color.alpha(pixel) == 255) {
                        opaquePixels++
                        assertTrue("Toolbar icon contrast below 3:1", ColorUtils.calculateContrast(pixel, background) >= 3.0)
                    }
                }
                assertTrue(opaquePixels > 0)
                bitmap.recycle()
            }
        }
    }

    @Test fun overlayInflatesFromApplicationContextAndReturnRemainsReachable() {
        RuntimeEnvironment.setFontScale(2f)
        val context = RuntimeEnvironment.getApplication()
        val root = LayoutInflater.from(context).inflate(R.layout.overlay_kiosk_block, null) as ScrollView
        layout(root, 320, 400)
        val action = root.findViewById<Button>(R.id.btnOverlayReturn)
        assertTrue(root.isClickable)
        // WindowManager.FLAG_NOT_FOCUSABLE is owned by KioskOverlay, not ScrollView.
        assertButtonReadable(action)
        assertFitsHorizontally(root)
        root.isSmoothScrollingEnabled = false
        root.fullScroll(View.FOCUS_DOWN)
        val bounds = Rect(0, 0, action.width, action.height)
        root.offsetDescendantRectToMyCoords(action, bounds)
        bounds.offset(0, -root.scrollY)
        snapshot(root, "overlay-large-text")
        assertTrue("Return action cannot be reached by scrolling", bounds.top < root.height && bounds.bottom > 0)
        var returned = false
        action.setOnClickListener { returned = true }
        assertTrue(action.performClick())
        assertTrue(returned)
    }

    @Test fun unlockDialogKeepsPasswordMaskedAndPersistentLabel() {
        RuntimeEnvironment.setFontScale(2f)
        val activity = host()
        val content = activity.layoutInflater.inflate(R.layout.dialog_exit_password, null) as ViewGroup
        val input = content.findViewById<EditText>(R.id.exitCredential)
        val label = content.findViewById<TextView>(R.id.exitCredentialLabel)
        label.setText(R.string.exit_dialog_hint_with_code)
        content.measure(View.MeasureSpec.makeMeasureSpec(280, View.MeasureSpec.EXACTLY),
            View.MeasureSpec.makeMeasureSpec(0, View.MeasureSpec.UNSPECIFIED))
        content.layout(0, 0, content.measuredWidth, content.measuredHeight)
        assertEquals(InputType.TYPE_TEXT_VARIATION_PASSWORD, input.inputType and InputType.TYPE_MASK_VARIATION)
        assertEquals(input.id, label.labelFor)
        assertTrue(label.lineCount > 1)
        assertTrue(input.top >= label.bottom)
        assertTrue(input.height >= 48)
        assertFitsHorizontally(content)
        snapshot(content, "unlock-large-text")
    }
}
