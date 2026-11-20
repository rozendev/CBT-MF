package id.sch.cbt.kiosk.keyboard

import android.content.Context
import android.util.AttributeSet
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputConnection
import android.webkit.WebView

/**
 * Subclass ringan [WebView] yang dapat mematikan IME sistem (Gboard / Samsung Keyboard /
 * OEM IME) sepenuhnya selama mode kiosk aktif.
 *
 * Ketika [suppressSystemIme] bernilai `true`, [onCreateInputConnection] mengembalikan `null`
 * sehingga Android tidak pernah membuka jendela IME eksternal (menghilangkan risiko
 * floating keyboard, clipboard history, translate, dan search/AI dari IME luar), sementara
 * seluruh input teks dilayani oleh [InAppKeyboardView] di dalam window aplikasi sendiri.
 */
class KioskWebView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null,
    defStyleAttr: Int = android.R.attr.webViewStyle
) : WebView(context, attrs, defStyleAttr) {

    @Volatile
    var suppressSystemIme: Boolean = false

    override fun onCreateInputConnection(outAttrs: EditorInfo): InputConnection? {
        if (suppressSystemIme) {
            return null
        }
        return super.onCreateInputConnection(outAttrs)
    }
}
