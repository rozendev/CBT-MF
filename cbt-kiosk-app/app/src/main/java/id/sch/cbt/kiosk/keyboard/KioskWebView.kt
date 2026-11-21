package id.sch.cbt.kiosk.keyboard

import android.content.Context
import android.util.AttributeSet
import android.view.MotionEvent
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputConnection
import android.view.inputmethod.InputMethodManager
import android.webkit.WebView

/**
 * Subclass ringan [WebView] yang dapat mematikan IME sistem (Gboard / Samsung Keyboard /
 * OEM IME) sepenuhnya selama mode kiosk aktif.
 *
 * Ketika [suppressSystemIme] bernilai `true`:
 * - [onCheckIsTextEditor] mengembalikan `false` agar Android View system tidak
 *   menandai WebView sebagai target editor IME sistem.
 * - [onCreateInputConnection] mengembalikan `null` sehingga Android tidak pernah
 *   membuka sesi input dengan IME eksternal.
 * - Dipadukan dengan `inputmode="none"` di Blink/Chromium dan `SOFT_INPUT_STATE_ALWAYS_HIDDEN`
 *   pada Activity window agar hanya [InAppKeyboardView] internal yang tampil.
 */
class KioskWebView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null,
    defStyleAttr: Int = android.R.attr.webViewStyle
) : WebView(context, attrs, defStyleAttr) {

    @Volatile
    var suppressSystemIme: Boolean = false

    override fun onCheckIsTextEditor(): Boolean {
        if (suppressSystemIme) {
            return false
        }
        return super.onCheckIsTextEditor()
    }

    override fun onCreateInputConnection(outAttrs: EditorInfo): InputConnection? {
        if (suppressSystemIme) {
            hideSystemImeNow()
            return null
        }
        return super.onCreateInputConnection(outAttrs)
    }

    override fun onTouchEvent(event: MotionEvent?): Boolean {
        val handled = super.onTouchEvent(event)
        if (suppressSystemIme && event?.actionMasked == MotionEvent.ACTION_UP) {
            post { hideSystemImeNow() }
        }
        return handled
    }

    private fun hideSystemImeNow() {
        try {
            val imm = context.getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
            val token = windowToken
            if (token != null) {
                imm?.hideSoftInputFromWindow(token, 0)
            }
        } catch (_: Throwable) {}
    }
}
