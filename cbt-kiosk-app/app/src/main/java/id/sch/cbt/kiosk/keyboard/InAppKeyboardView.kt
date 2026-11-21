package id.sch.cbt.kiosk.keyboard

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.os.Handler
import android.os.Looper
import android.text.InputType
import android.util.AttributeSet
import android.util.TypedValue
import android.view.Gravity
import android.view.MotionEvent
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import id.sch.cbt.kiosk.R

/**
 * Keyboard native yang ditanam langsung di dalam window aplikasi (bukan IME sistem
 * dan bukan floating window). Mendukung:
 * - Latin QWERTY + baris angka cepat + Shift one-shot & CapsLock
 * - Bahasa Arab (العربية) lengkap 28 huruf hijaiyah + harakat + angka Arab-Timur
 * - Simbol & matematika dasar + Numeric keypad
 * - Backspace tahan-ulang (hold-to-repeat)
 * - Mode terang & gelap konsisten dengan tema kiosk
 */
class InAppKeyboardView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null,
    defStyleAttr: Int = 0
) : LinearLayout(context, attrs, defStyleAttr) {

    interface KeyListener {
        fun onInsertText(text: String)
        fun onBackspace()
        fun onEnter()
        fun onHideRequested()
    }

    private val repeatHandler = Handler(Looper.getMainLooper())
    private var repeatRunnable: Runnable? = null

    private var mode: KioskKeyboardLayout.Mode = KioskKeyboardLayout.Mode.LATIN
    private var lastLanguageMode: KioskKeyboardLayout.Mode = KioskKeyboardLayout.Mode.LATIN
    private var shiftState: KioskKeyboardLayout.ShiftState = KioskKeyboardLayout.ShiftState.OFF
    private var isDarkMode: Boolean = false
    private var compactMode: Boolean = false

    private val headerBar: LinearLayout
    private val tvModeIndicator: TextView
    private val btnQuickLang: TextView
    private val btnHideKeyboard: TextView
    private val rowsContainer: LinearLayout

    var keyListener: KeyListener? = null

    init {
        orientation = VERTICAL
        isClickable = true
        isFocusable = false
        isFocusableInTouchMode = false
        val padH = dp(4)
        val padV = dp(4)
        setPadding(padH, padV, padH, dp(6))

        headerBar = LinearLayout(context).apply {
            orientation = HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            layoutParams = LayoutParams(LayoutParams.MATCH_PARENT, dp(32)).apply {
                bottomMargin = dp(4)
            }
            setPadding(dp(6), 0, dp(4), 0)
        }

        tvModeIndicator = TextView(context).apply {
            textSize = 11f
            typeface = Typeface.DEFAULT_BOLD
            layoutParams = LayoutParams(0, LayoutParams.WRAP_CONTENT, 1f)
        }

        btnQuickLang = TextView(context).apply {
            textSize = 11f
            typeface = Typeface.DEFAULT_BOLD
            gravity = Gravity.CENTER
            setPadding(dp(10), dp(4), dp(10), dp(4))
            layoutParams = LayoutParams(LayoutParams.WRAP_CONTENT, LayoutParams.WRAP_CONTENT).apply {
                marginEnd = dp(6)
            }
            setOnClickListener { toggleLanguage() }
        }

        btnHideKeyboard = TextView(context).apply {
            text = "⌄"
            textSize = 16f
            typeface = Typeface.DEFAULT_BOLD
            gravity = Gravity.CENTER
            contentDescription = context.getString(R.string.kb_hide)
            setPadding(dp(12), dp(2), dp(12), dp(2))
            setOnClickListener { this@InAppKeyboardView.keyListener?.onHideRequested() }
        }

        headerBar.addView(tvModeIndicator)
        headerBar.addView(btnQuickLang)
        headerBar.addView(btnHideKeyboard)
        addView(headerBar)

        rowsContainer = LinearLayout(context).apply {
            orientation = VERTICAL
            layoutParams = LayoutParams(LayoutParams.MATCH_PARENT, LayoutParams.WRAP_CONTENT)
        }
        addView(rowsContainer)

        applyTheme(false)
        renderKeys()
    }

    fun setCompactMode(compact: Boolean) {
        if (compactMode == compact) return
        compactMode = compact
        renderKeys()
    }

    fun setShowHideButton(show: Boolean) {
        btnHideKeyboard.visibility = if (show) View.VISIBLE else View.GONE
    }

    fun applyTheme(dark: Boolean) {
        isDarkMode = dark
        val bgColor = if (dark) {
            ContextCompat.getColor(context, R.color.dark_surface_toolbar)
        } else {
            0xFFE2E8EC.toInt()
        }
        val titleColor = if (dark) {
            ContextCompat.getColor(context, R.color.dark_text_secondary)
        } else {
            ContextCompat.getColor(context, R.color.text_secondary)
        }
        val chipBg = if (dark) 0xFF1F2E35.toInt() else 0xFFFFFFFF.toInt()
        val chipText = if (dark) {
            ContextCompat.getColor(context, R.color.dark_text_primary)
        } else {
            ContextCompat.getColor(context, R.color.text_primary)
        }

        setBackgroundColor(bgColor)
        tvModeIndicator.setTextColor(titleColor)
        btnQuickLang.setTextColor(chipText)
        btnQuickLang.background = roundedDrawable(chipBg, dp(6).toFloat())
        btnHideKeyboard.setTextColor(chipText)
        btnHideKeyboard.background = roundedDrawable(chipBg, dp(6).toFloat())
        renderKeys()
    }

    fun setInputTypeHint(inputType: String) {
        val nextMode = KioskKeyboardLayout.modeForInputType(inputType, lastLanguageMode)
        if (nextMode != mode) {
            mode = nextMode
            shiftState = KioskKeyboardLayout.ShiftState.OFF
            renderKeys()
        }
    }

    fun currentMode(): KioskKeyboardLayout.Mode = mode

    fun toggleLanguage() {
        lastLanguageMode = if (lastLanguageMode == KioskKeyboardLayout.Mode.ARABIC) {
            KioskKeyboardLayout.Mode.LATIN
        } else {
            KioskKeyboardLayout.Mode.ARABIC
        }
        mode = lastLanguageMode
        shiftState = KioskKeyboardLayout.ShiftState.OFF
        renderKeys()
    }

    /**
     * Hubungkan keyboard in-app ke [EditText] native (mis. dialog password keluar pengawas
     * atau JS prompt) dan matikan keyboard sistem pada EditText tersebut.
     */
    fun attachToEditText(editText: EditText, onDone: (() -> Unit)? = null) {
        editText.showSoftInputOnFocus = false
        val isNumeric = (editText.inputType and InputType.TYPE_MASK_CLASS) == InputType.TYPE_CLASS_NUMBER
        if (isNumeric) {
            setInputTypeHint("numeric")
        } else {
            setInputTypeHint("text")
        }
        keyListener = object : KeyListener {
            override fun onInsertText(text: String) {
                val editable = editText.text ?: return
                val start = editText.selectionStart.coerceAtLeast(0).coerceAtMost(editable.length)
                val end = editText.selectionEnd.coerceAtLeast(0).coerceAtMost(editable.length)
                val min = minOf(start, end)
                val max = maxOf(start, end)
                editable.replace(min, max, text)
                val nextCursor = (min + text.length).coerceAtMost(editable.length)
                try {
                    editText.setSelection(nextCursor)
                } catch (_: Throwable) {}
            }

            override fun onBackspace() {
                val editable = editText.text ?: return
                if (editable.isEmpty()) return
                val start = editText.selectionStart.coerceAtLeast(0).coerceAtMost(editable.length)
                val end = editText.selectionEnd.coerceAtLeast(0).coerceAtMost(editable.length)
                val min = minOf(start, end)
                val max = maxOf(start, end)
                if (min != max) {
                    editable.delete(min, max)
                } else if (min > 0) {
                    editable.delete(min - 1, min)
                }
            }

            override fun onEnter() {
                onDone?.invoke()
            }

            override fun onHideRequested() {
                visibility = View.GONE
            }
        }
    }

    override fun onDetachedFromWindow() {
        stopRepeat()
        super.onDetachedFromWindow()
    }

    private fun renderKeys() {
        stopRepeat()
        rowsContainer.removeAllViews()

        tvModeIndicator.text = when (mode) {
            KioskKeyboardLayout.Mode.LATIN -> context.getString(R.string.kb_mode_latin)
            KioskKeyboardLayout.Mode.ARABIC -> context.getString(R.string.kb_mode_arabic)
            KioskKeyboardLayout.Mode.SYMBOLS,
            KioskKeyboardLayout.Mode.SYMBOLS_EXT -> context.getString(R.string.kb_mode_symbols)
            KioskKeyboardLayout.Mode.NUMERIC -> context.getString(R.string.kb_mode_numeric)
        }
        btnQuickLang.text = if (lastLanguageMode == KioskKeyboardLayout.Mode.ARABIC) {
            "EN / ID"
        } else {
            "العربية"
        }

        val rows = KioskKeyboardLayout.rowsFor(mode, shiftState, lastLanguageMode)
        val rowHeightPx = dp(if (compactMode) 36 else 42)
        val rowMarginBottom = dp(if (compactMode) 3 else 4)
        val keyMarginH = dp(2)

        for (row in rows) {
            val rowLayout = LinearLayout(context).apply {
                orientation = HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                layoutParams = LayoutParams(LayoutParams.MATCH_PARENT, rowHeightPx).apply {
                    bottomMargin = rowMarginBottom
                }
            }
            for (spec in row) {
                val keyView = buildKeyView(spec, row.size >= 11)
                val lp = LayoutParams(0, LayoutParams.MATCH_PARENT, spec.weight).apply {
                    marginStart = keyMarginH
                    marginEnd = keyMarginH
                }
                rowLayout.addView(keyView, lp)
            }
            rowsContainer.addView(rowLayout)
        }
    }

    @SuppressLint("ClickableViewAccessibility")
    private fun buildKeyView(spec: KioskKeyboardLayout.KeySpec, denseRow: Boolean): TextView {
        val keyBg: Int
        val keyTextColor: Int
        when {
            spec.isAccent -> {
                keyBg = if (isDarkMode) 0xFF1F6F69.toInt() else ContextCompat.getColor(context, R.color.accent_primary)
                keyTextColor = 0xFFFFFFFF.toInt()
            }
            spec.isSecondary -> {
                keyBg = if (isDarkMode) 0xFF23323A.toInt() else 0xFFC9D4DA.toInt()
                keyTextColor = if (isDarkMode) {
                    ContextCompat.getColor(context, R.color.dark_text_primary)
                } else {
                    ContextCompat.getColor(context, R.color.text_primary)
                }
            }
            else -> {
                keyBg = if (isDarkMode) 0xFF162328.toInt() else 0xFFFFFFFF.toInt()
                keyTextColor = if (isDarkMode) {
                    ContextCompat.getColor(context, R.color.dark_text_primary)
                } else {
                    ContextCompat.getColor(context, R.color.text_primary)
                }
            }
        }

        val textSp = when {
            spec.action == KioskKeyboardLayout.KeyAction.SPACE -> 13f
            spec.label.length >= 3 -> if (compactMode) 11f else 12f
            denseRow -> if (compactMode) 14f else 16f
            else -> if (compactMode) 15f else 17f
        }

        val view = TextView(context).apply {
            text = spec.label
            setTextSize(TypedValue.COMPLEX_UNIT_SP, textSp)
            setTextColor(keyTextColor)
            gravity = Gravity.CENTER
            includeFontPadding = false
            maxLines = 1
            background = roundedDrawable(keyBg, dp(6).toFloat())
            isClickable = true
            isFocusable = false
            isFocusableInTouchMode = false
        }

        if (spec.action == KioskKeyboardLayout.KeyAction.BACKSPACE) {
            view.setOnTouchListener { v, event ->
                when (event.actionMasked) {
                    MotionEvent.ACTION_DOWN -> {
                        v.alpha = 0.65f
                        handleKey(spec)
                        startRepeat { handleKey(spec) }
                        true
                    }
                    MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> {
                        v.alpha = 1f
                        stopRepeat()
                        true
                    }
                    else -> true
                }
            }
        } else {
            view.setOnClickListener {
                handleKey(spec)
            }
            view.setOnTouchListener { v, event ->
                when (event.actionMasked) {
                    MotionEvent.ACTION_DOWN -> v.alpha = 0.65f
                    MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> v.alpha = 1f
                }
                false
            }
        }
        return view
    }

    private fun handleKey(spec: KioskKeyboardLayout.KeySpec) {
        when (spec.action) {
            KioskKeyboardLayout.KeyAction.CHAR,
            KioskKeyboardLayout.KeyAction.SPACE -> {
                keyListener?.onInsertText(spec.text)
                val nextShift = KioskKeyboardLayout.afterCharacterTyped(shiftState)
                if (nextShift != shiftState) {
                    shiftState = nextShift
                    renderKeys()
                }
            }
            KioskKeyboardLayout.KeyAction.BACKSPACE -> {
                keyListener?.onBackspace()
            }
            KioskKeyboardLayout.KeyAction.ENTER -> {
                keyListener?.onEnter()
            }
            KioskKeyboardLayout.KeyAction.SHIFT -> {
                shiftState = KioskKeyboardLayout.nextShiftState(shiftState, mode)
                renderKeys()
            }
            KioskKeyboardLayout.KeyAction.SWITCH_SYMBOLS -> {
                mode = KioskKeyboardLayout.Mode.SYMBOLS
                shiftState = KioskKeyboardLayout.ShiftState.OFF
                renderKeys()
            }
            KioskKeyboardLayout.KeyAction.SWITCH_SYMBOLS_EXT -> {
                mode = KioskKeyboardLayout.Mode.SYMBOLS_EXT
                shiftState = KioskKeyboardLayout.ShiftState.OFF
                renderKeys()
            }
            KioskKeyboardLayout.KeyAction.SWITCH_LANGUAGE -> {
                toggleLanguage()
            }
            KioskKeyboardLayout.KeyAction.SWITCH_LATIN -> {
                mode = lastLanguageMode
                shiftState = KioskKeyboardLayout.ShiftState.OFF
                renderKeys()
            }
            KioskKeyboardLayout.KeyAction.HIDE -> {
                keyListener?.onHideRequested()
            }
        }
    }

    private fun startRepeat(action: () -> Unit) {
        stopRepeat()
        val runnable = object : Runnable {
            override fun run() {
                action()
                repeatHandler.postDelayed(this, 55L)
            }
        }
        repeatRunnable = runnable
        repeatHandler.postDelayed(runnable, 380L)
    }

    private fun stopRepeat() {
        repeatRunnable?.let { repeatHandler.removeCallbacks(it) }
        repeatRunnable = null
    }

    private fun roundedDrawable(color: Int, radiusPx: Float): GradientDrawable =
        GradientDrawable().apply {
            shape = GradientDrawable.RECTANGLE
            cornerRadius = radiusPx
            setColor(color)
        }

    private fun dp(value: Int): Int = (value * resources.displayMetrics.density).toInt()
}
