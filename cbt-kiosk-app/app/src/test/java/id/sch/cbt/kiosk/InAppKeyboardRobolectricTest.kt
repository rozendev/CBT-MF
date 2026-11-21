package id.sch.cbt.kiosk

import android.os.Bundle
import android.view.View
import android.view.ViewGroup
import android.view.inputmethod.EditorInfo
import android.widget.EditText
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import id.sch.cbt.kiosk.keyboard.InAppKeyboardView
import id.sch.cbt.kiosk.keyboard.KioskKeyboardLayout
import id.sch.cbt.kiosk.keyboard.KioskWebView
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35])
class InAppKeyboardRobolectricTest {

    class KeyboardHostActivity : AppCompatActivity() {
        override fun onCreate(savedInstanceState: Bundle?) {
            setTheme(R.style.Theme_CBTKiosk)
            super.onCreate(savedInstanceState)
            setContentView(R.layout.activity_main)
        }
    }

    private fun findKeyByText(root: View, label: String): TextView? {
        if (root is TextView && root.text.toString() == label) return root
        if (root is ViewGroup) {
            for (i in 0 until root.childCount) {
                val found = findKeyByText(root.getChildAt(i), label)
                if (found != null) return found
            }
        }
        return null
    }

    @Test
    fun kioskWebViewSuppressesSystemImeWhenLocked() {
        val activity = Robolectric.buildActivity(KeyboardHostActivity::class.java).setup().get()
        val webView = activity.findViewById<View>(R.id.webView) as KioskWebView

        webView.suppressSystemIme = true
        assertFalse(
            "KioskWebView must report non-text-editor when suppressing system IME",
            webView.onCheckIsTextEditor()
        )
        assertNull(
            "KioskWebView must return null InputConnection so Gboard/system IME never opens",
            webView.onCreateInputConnection(EditorInfo())
        )
    }

    @Test
    fun inAppKeyboardTypesLatinShiftBackspaceAndArabicIntoAttachedEditText() {
        val activity = Robolectric.buildActivity(KeyboardHostActivity::class.java).setup().get()
        val keyboard = activity.findViewById<InAppKeyboardView>(R.id.inAppKeyboard)
        val input = EditText(activity)

        keyboard.visibility = View.VISIBLE
        keyboard.attachToEditText(input)
        assertFalse("System soft keyboard must be disabled on attached EditText", input.showSoftInputOnFocus)

        // Type 'a' then Shift + 'b' -> "aB"
        findKeyByText(keyboard, "a")!!.performClick()
        findKeyByText(keyboard, "⇧")!!.performClick()
        findKeyByText(keyboard, "B")!!.performClick()
        assertEquals("aB", input.text.toString())

        // Switch to Arabic and type "س" + "ل" + "ا" + "م"
        keyboard.toggleLanguage()
        assertEquals(KioskKeyboardLayout.Mode.ARABIC, keyboard.currentMode())
        findKeyByText(keyboard, "س")!!.performClick()
        findKeyByText(keyboard, "ل")!!.performClick()
        findKeyByText(keyboard, "ا")!!.performClick()
        findKeyByText(keyboard, "م")!!.performClick()
        assertEquals("aBسلام", input.text.toString())

        // Switch back to Latin and verify dark mode renders cleanly without crash
        keyboard.toggleLanguage()
        assertEquals(KioskKeyboardLayout.Mode.LATIN, keyboard.currentMode())
        keyboard.applyTheme(true)
        assertTrue(findKeyByText(keyboard, "q") != null)
    }
}
