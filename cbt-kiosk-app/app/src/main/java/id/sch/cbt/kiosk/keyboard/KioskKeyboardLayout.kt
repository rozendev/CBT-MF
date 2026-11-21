package id.sch.cbt.kiosk.keyboard

import org.json.JSONObject

/**
 * Definisi murni tata letak & jembatan JS untuk In-App Embedded Keyboard:
 * - Latin QWERTY (huruf kecil, Shift one-shot, CapsLock) + baris angka cepat
 * - Angka & Simbol / Matematika dasar (SYMBOLS & SYMBOLS_EXT)
 * - Numeric keypad (otomatis untuk input bertipe number/tel)
 * - Bahasa Arab (العربية): seluruh 28 huruf hijaiyah + bentuk hamzah/taa marbutah/alif maqsurah,
 *   serta layer Shift berisi harakat lengkap, variasi alif/lam-alif, tanda baca Arab, dan angka Arab-Timur.
 *
 * Sengaja bebas ketergantungan Android View agar seluruh tata letak, kelengkapan huruf,
 * state Shift/Caps, dan generator skrip JS dapat diuji penuh di JVM.
 */
object KioskKeyboardLayout {

    enum class Mode {
        LATIN,
        SYMBOLS,
        SYMBOLS_EXT,
        ARABIC,
        NUMERIC
    }

    enum class ShiftState {
        OFF,
        ONE_SHOT,
        CAPS_LOCK
    }

    enum class KeyAction {
        CHAR,
        SHIFT,
        BACKSPACE,
        ENTER,
        SPACE,
        SWITCH_SYMBOLS,
        SWITCH_SYMBOLS_EXT,
        SWITCH_LANGUAGE,
        SWITCH_LATIN,
        HIDE
    }

    data class KeySpec(
        val label: String,
        val text: String = label,
        val action: KeyAction = KeyAction.CHAR,
        val weight: Float = 1f,
        val isAccent: Boolean = false,
        val isSecondary: Boolean = false
    )

    private val DIGITS_WESTERN = listOf("1", "2", "3", "4", "5", "6", "7", "8", "9", "0")
    private val DIGITS_ARABIC_INDIC = listOf("١", "٢", "٣", "٤", "٥", "٦", "٧", "٨", "٩", "٠")

    private val LATIN_ROW_1 = listOf("q", "w", "e", "r", "t", "y", "u", "i", "o", "p")
    private val LATIN_ROW_2 = listOf("a", "s", "d", "f", "g", "h", "j", "k", "l")
    private val LATIN_ROW_3 = listOf("z", "x", "c", "v", "b", "n", "m")

    // Tata letak Arab standar mencakup seluruh 28 huruf hijaiyah + ة ى ء ئ ؤ di layer utama.
    private val ARABIC_ROW_1 = listOf("ض", "ص", "ث", "ق", "ف", "غ", "ع", "ه", "خ", "ح", "ج", "د")
    private val ARABIC_ROW_2 = listOf("ش", "س", "ي", "ب", "ل", "ا", "ت", "ن", "م", "ك", "ط")
    private val ARABIC_ROW_3 = listOf("ذ", "ئ", "ء", "ؤ", "ر", "ى", "ة", "و", "ز", "ظ")

    // Layer Shift Bahasa Arab: harakat lengkap + variasi alif/lam-alif + tanda baca Arab.
    private val ARABIC_SHIFT_ROW_1 = listOf(
        "\u064E", // Fathah
        "\u0650", // Kasrah
        "\u064F", // Dhammah
        "\u064B", // Fathatain
        "\u064D", // Kasratain
        "\u064C", // Dhammatain
        "\u0652", // Sukun
        "\u0651", // Syaddah
        "\u0653", // Maddah
        "\u0670"  // Alif Khanjariyah
    )
    private val ARABIC_SHIFT_ROW_1_LABELS = listOf(
        "ـَ", "ـِ", "ـُ", "ـً", "ـٍ", "ـٌ", "ـْ", "ـّ", "ـٓ", "ـٰ"
    )
    private val ARABIC_SHIFT_ROW_2 = listOf("أ", "إ", "آ", "ٱ", "لا", "لأ", "لإ", "لآ", "،", "؛", "؟")
    private val ARABIC_SHIFT_ROW_3 = listOf("«", "»", "(", ")", "-", "+", "/", ":", "\"", "'")

    private val SYMBOLS_ROW_2 = listOf("@", "#", "$", "%", "&", "-", "+", "(", ")", "/")
    private val SYMBOLS_ROW_3 = listOf("*", "\"", "'", ":", ";", "!", "?", "_", "=")

    private val SYMBOLS_EXT_ROW_1 = listOf("~", "`", "|", "•", "√", "π", "÷", "×", "±", "^")
    private val SYMBOLS_EXT_ROW_2 = listOf("{", "}", "[", "]", "<", ">", "≤", "≥", "≠", "°")
    private val SYMBOLS_EXT_ROW_3 = listOf("\\", "©", "®", "™", "€", "£", "¥", "…", "§")

    /**
     * Transisi tombol Shift:
     * - Untuk Latin: OFF → ONE_SHOT → CAPS_LOCK → OFF.
     * - Untuk Arab (tashkil/harakat): toggle OFF ↔ CAPS_LOCK (atau ONE_SHOT saat tap sekali).
     */
    fun nextShiftState(current: ShiftState, mode: Mode): ShiftState {
        return when (mode) {
            Mode.ARABIC -> when (current) {
                ShiftState.OFF -> ShiftState.ONE_SHOT
                ShiftState.ONE_SHOT -> ShiftState.CAPS_LOCK
                ShiftState.CAPS_LOCK -> ShiftState.OFF
            }
            else -> when (current) {
                ShiftState.OFF -> ShiftState.ONE_SHOT
                ShiftState.ONE_SHOT -> ShiftState.CAPS_LOCK
                ShiftState.CAPS_LOCK -> ShiftState.OFF
            }
        }
    }

    /** Setelah 1 karakter diketik, ONE_SHOT otomatis kembali ke OFF sementara CAPS_LOCK bertahan. */
    fun afterCharacterTyped(current: ShiftState): ShiftState {
        return if (current == ShiftState.ONE_SHOT) ShiftState.OFF else current
    }

    /** Pilih mode awal keyboard berdasarkan atribut inputType/inputMode dari WebView. */
    fun modeForInputType(inputType: String, preferredLanguageMode: Mode): Mode {
        val normalized = inputType.trim().lowercase()
        return when (normalized) {
            "number", "numeric", "tel", "decimal" -> Mode.NUMERIC
            else -> if (preferredLanguageMode == Mode.ARABIC) Mode.ARABIC else Mode.LATIN
        }
    }

    fun rowsFor(mode: Mode, shift: ShiftState, lastLanguageMode: Mode = Mode.LATIN): List<List<KeySpec>> {
        val shifted = shift != ShiftState.OFF
        return when (mode) {
            Mode.LATIN -> buildLatinRows(shift)
            Mode.ARABIC -> buildArabicRows(shift)
            Mode.SYMBOLS -> buildSymbolsRows(lastLanguageMode)
            Mode.SYMBOLS_EXT -> buildSymbolsExtRows(lastLanguageMode)
            Mode.NUMERIC -> buildNumericRows(lastLanguageMode, shifted)
        }
    }

    private fun buildLatinRows(shift: ShiftState): List<List<KeySpec>> {
        val upper = shift != ShiftState.OFF
        val shiftLabel = when (shift) {
            ShiftState.OFF -> "⇧"
            ShiftState.ONE_SHOT -> "⬆"
            ShiftState.CAPS_LOCK -> "⇪"
        }
        val row0 = DIGITS_WESTERN.map { KeySpec(it) }
        val row1 = LATIN_ROW_1.map { ch ->
            val v = if (upper) ch.uppercase() else ch
            KeySpec(v)
        }
        val row2 = LATIN_ROW_2.map { ch ->
            val v = if (upper) ch.uppercase() else ch
            KeySpec(v)
        }
        val row3 = buildList {
            add(KeySpec(shiftLabel, "", KeyAction.SHIFT, weight = 1.45f, isSecondary = true, isAccent = upper))
            LATIN_ROW_3.forEach { ch ->
                val v = if (upper) ch.uppercase() else ch
                add(KeySpec(v))
            }
            add(KeySpec("⌫", "", KeyAction.BACKSPACE, weight = 1.45f, isSecondary = true))
        }
        val row4 = listOf(
            KeySpec("?123", "", KeyAction.SWITCH_SYMBOLS, weight = 1.4f, isSecondary = true),
            KeySpec("عربي", "", KeyAction.SWITCH_LANGUAGE, weight = 1.35f, isSecondary = true),
            KeySpec(",", ",", KeyAction.CHAR, weight = 0.85f, isSecondary = true),
            KeySpec("Spasi", " ", KeyAction.SPACE, weight = 3.6f),
            KeySpec(".", ".", KeyAction.CHAR, weight = 0.85f, isSecondary = true),
            KeySpec("↵", "\n", KeyAction.ENTER, weight = 1.55f, isAccent = true)
        )
        return listOf(row0, row1, row2, row3, row4)
    }

    private fun buildArabicRows(shift: ShiftState): List<List<KeySpec>> {
        val shifted = shift != ShiftState.OFF
        val shiftLabel = when (shift) {
            ShiftState.OFF -> "َُِ"
            ShiftState.ONE_SHOT -> "َُِ•"
            ShiftState.CAPS_LOCK -> "َُِ🔒"
        }
        val row0 = (if (shifted) DIGITS_ARABIC_INDIC else DIGITS_WESTERN).map { KeySpec(it) }
        val row1 = if (shifted) {
            ARABIC_SHIFT_ROW_1.indices.map { i ->
                KeySpec(label = ARABIC_SHIFT_ROW_1_LABELS[i], text = ARABIC_SHIFT_ROW_1[i])
            }
        } else {
            ARABIC_ROW_1.map { KeySpec(it) }
        }
        val row2 = (if (shifted) ARABIC_SHIFT_ROW_2 else ARABIC_ROW_2).map { KeySpec(it) }
        val row3 = buildList {
            add(KeySpec(shiftLabel, "", KeyAction.SHIFT, weight = 1.35f, isSecondary = true, isAccent = shifted))
            val chars = if (shifted) ARABIC_SHIFT_ROW_3 else ARABIC_ROW_3
            chars.forEach { add(KeySpec(it)) }
            add(KeySpec("⌫", "", KeyAction.BACKSPACE, weight = 1.35f, isSecondary = true))
        }
        val row4 = listOf(
            KeySpec("١٢٣", "", KeyAction.SWITCH_SYMBOLS, weight = 1.35f, isSecondary = true),
            KeySpec("ABC", "", KeyAction.SWITCH_LANGUAGE, weight = 1.35f, isSecondary = true),
            KeySpec("،", "،", KeyAction.CHAR, weight = 0.85f, isSecondary = true),
            KeySpec("مسافة", " ", KeyAction.SPACE, weight = 3.6f),
            KeySpec(".", ".", KeyAction.CHAR, weight = 0.85f, isSecondary = true),
            KeySpec("↵", "\n", KeyAction.ENTER, weight = 1.55f, isAccent = true)
        )
        return listOf(row0, row1, row2, row3, row4)
    }

    private fun buildSymbolsRows(lastLanguageMode: Mode): List<List<KeySpec>> {
        val langLabel = if (lastLanguageMode == Mode.ARABIC) "عربي" else "ABC"
        val row0 = DIGITS_WESTERN.map { KeySpec(it) }
        val row1 = SYMBOLS_ROW_2.map { KeySpec(it) }
        val row2 = buildList {
            add(KeySpec("=\\<", "", KeyAction.SWITCH_SYMBOLS_EXT, weight = 1.4f, isSecondary = true))
            SYMBOLS_ROW_3.forEach { add(KeySpec(it)) }
            add(KeySpec("⌫", "", KeyAction.BACKSPACE, weight = 1.4f, isSecondary = true))
        }
        val row3 = listOf(
            KeySpec(langLabel, "", KeyAction.SWITCH_LATIN, weight = 1.5f, isSecondary = true),
            KeySpec(",", ",", KeyAction.CHAR, weight = 0.9f, isSecondary = true),
            KeySpec("Spasi", " ", KeyAction.SPACE, weight = 4.0f),
            KeySpec(".", ".", KeyAction.CHAR, weight = 0.9f, isSecondary = true),
            KeySpec("↵", "\n", KeyAction.ENTER, weight = 1.7f, isAccent = true)
        )
        return listOf(row0, row1, row2, row3)
    }

    private fun buildSymbolsExtRows(lastLanguageMode: Mode): List<List<KeySpec>> {
        val langLabel = if (lastLanguageMode == Mode.ARABIC) "عربي" else "ABC"
        val row0 = SYMBOLS_EXT_ROW_1.map { KeySpec(it) }
        val row1 = SYMBOLS_EXT_ROW_2.map { KeySpec(it) }
        val row2 = buildList {
            add(KeySpec("123", "", KeyAction.SWITCH_SYMBOLS, weight = 1.4f, isSecondary = true))
            SYMBOLS_EXT_ROW_3.forEach { add(KeySpec(it)) }
            add(KeySpec("⌫", "", KeyAction.BACKSPACE, weight = 1.4f, isSecondary = true))
        }
        val row3 = listOf(
            KeySpec(langLabel, "", KeyAction.SWITCH_LATIN, weight = 1.5f, isSecondary = true),
            KeySpec("(", "(", KeyAction.CHAR, weight = 0.9f, isSecondary = true),
            KeySpec("Spasi", " ", KeyAction.SPACE, weight = 3.8f),
            KeySpec(")", ")", KeyAction.CHAR, weight = 0.9f, isSecondary = true),
            KeySpec("↵", "\n", KeyAction.ENTER, weight = 1.7f, isAccent = true)
        )
        return listOf(row0, row1, row2, row3)
    }

    private fun buildNumericRows(lastLanguageMode: Mode, arabicDigits: Boolean): List<List<KeySpec>> {
        val digits = if (arabicDigits) DIGITS_ARABIC_INDIC else DIGITS_WESTERN
        val langLabel = if (lastLanguageMode == Mode.ARABIC) "عربي" else "ABC"
        return listOf(
            listOf(
                KeySpec(digits[0]), KeySpec(digits[1]), KeySpec(digits[2]),
                KeySpec("-", "-", KeyAction.CHAR, isSecondary = true)
            ),
            listOf(
                KeySpec(digits[3]), KeySpec(digits[4]), KeySpec(digits[5]),
                KeySpec("+", "+", KeyAction.CHAR, isSecondary = true)
            ),
            listOf(
                KeySpec(digits[6]), KeySpec(digits[7]), KeySpec(digits[8]),
                KeySpec("⌫", "", KeyAction.BACKSPACE, isSecondary = true)
            ),
            listOf(
                KeySpec(langLabel, "", KeyAction.SWITCH_LATIN, isSecondary = true),
                KeySpec(digits[9]),
                KeySpec(".", ".", KeyAction.CHAR, isSecondary = true),
                KeySpec("↵", "\n", KeyAction.ENTER, isAccent = true)
            )
        )
    }

    // --- Jembatan JS untuk WebView (aman terhadap Alpine.js x-model & karakter Unicode/Arab) ---

    /**
     * Skrip injeksi ringan untuk mematikan permintaan IME sistem langsung di engine
     * Blink/Chromium (`inputmode="none"`) serta mendeteksi fokus/ketukan pada elemen teks
     * (termasuk elemen dinamis Alpine.js via MutationObserver) agar hanya In-App Keyboard
     * internal yang tampil.
     */
    fun buildWebViewFocusHookScript(): String =
        "(function(){" +
            "var nonText={button:1,checkbox:1,color:1,date:1,'datetime-local':1,file:1,hidden:1,image:1,month:1,radio:1,range:1,reset:1,submit:1,time:1,week:1};" +
            "function isEditable(el){" +
                "if(!el||el.disabled||el.readOnly)return false;" +
                "var tag=(el.tagName||'').toUpperCase();" +
                "if(tag==='TEXTAREA')return true;" +
                "if(tag==='INPUT'){var t=(el.type||'text').toLowerCase();return !nonText[t];}" +
                "return !!el.isContentEditable;" +
            "}" +
            "function lockNoSystemIme(el){" +
                "if(!isEditable(el))return;" +
                "try{" +
                    "if(!el.dataset.cbtOrigInputmode){" +
                        "var curIm=(el.getAttribute('inputmode')||'').toLowerCase();" +
                        "el.dataset.cbtOrigInputmode=(curIm&&curIm!=='none')?curIm:((el.type||'text').toLowerCase());" +
                    "}" +
                    "if(el.getAttribute('inputmode')!=='none'){el.setAttribute('inputmode','none');}" +
                    "el.setAttribute('autocomplete','off');" +
                    "el.setAttribute('autocorrect','off');" +
                    "el.setAttribute('spellcheck','false');" +
                "}catch(err){}" +
            "}" +
            "function scanAll(root){" +
                "if(!root||!root.querySelectorAll)return;" +
                "try{" +
                    "var list=root.querySelectorAll('input,textarea,[contenteditable]');" +
                    "for(var i=0;i<list.length;i++){lockNoSystemIme(list[i]);}" +
                "}catch(err){}" +
            "}" +
            "scanAll(document);" +
            "if(window.__cbtInAppKbHooked)return;" +
            "window.__cbtInAppKbHooked=true;" +
            "var hideTimer=null;" +
            "function resolveType(el){" +
                "if(!el)return 'text';" +
                "var orig=(el.dataset&&el.dataset.cbtOrigInputmode||'').toLowerCase();" +
                "if(orig==='numeric'||orig==='decimal'||orig==='tel'||orig==='number')return orig;" +
                "return (el.type||'text').toLowerCase();" +
            "}" +
            "function notify(show,type){" +
                "try{if(window.CommsBridge&&window.CommsBridge.setInAppKeyboardVisible){window.CommsBridge.setInAppKeyboardVisible(!!show,type||'');}}catch(e){}" +
            "}" +
            "function openFor(el){" +
                "if(!isEditable(el))return;" +
                "lockNoSystemIme(el);" +
                "if(hideTimer){clearTimeout(hideTimer);hideTimer=null;}" +
                "notify(true,resolveType(el));" +
                "setTimeout(function(){try{el.scrollIntoView({block:'center',behavior:'smooth'});}catch(err){}},120);" +
            "}" +
            "document.addEventListener('pointerdown',function(e){if(e.target)lockNoSystemIme(e.target);},true);" +
            "document.addEventListener('touchstart',function(e){if(e.target)lockNoSystemIme(e.target);},true);" +
            "document.addEventListener('focusin',function(e){openFor(e.target);},true);" +
            "document.addEventListener('click',function(e){if(isEditable(e.target))openFor(e.target);},true);" +
            "document.addEventListener('focusout',function(){" +
                "if(hideTimer)clearTimeout(hideTimer);" +
                "hideTimer=setTimeout(function(){" +
                    "if(!isEditable(document.activeElement)){notify(false,'');}" +
                "},140);" +
            "},true);" +
            "try{" +
                "var obs=new MutationObserver(function(muts){" +
                    "for(var i=0;i<muts.length;i++){" +
                        "var nodes=muts[i].addedNodes;" +
                        "for(var j=0;j<nodes.length;j++){" +
                            "var n=nodes[j];" +
                            "if(n&&n.nodeType===1){lockNoSystemIme(n);scanAll(n);}" +
                        "}" +
                    "}" +
                "});" +
                "if(document.documentElement){obs.observe(document.documentElement,{childList:true,subtree:true});}" +
            "}catch(err){}" +
        "})();"

    fun buildInsertTextScript(text: String): String {
        val jsonText = JSONObject.quote(text)
        return "(function(){" +
            "var ch=$jsonText,el=document.activeElement;" +
            "if(!el||el.disabled||el.readOnly)return;" +
            "var tag=(el.tagName||'').toUpperCase();" +
            "if(tag==='INPUT'||tag==='TEXTAREA'){" +
                "var val=el.value||'';" +
                "var start=val.length,end=val.length,canRange=true;" +
                "try{if(typeof el.selectionStart==='number'&&typeof el.selectionEnd==='number'){start=el.selectionStart;end=el.selectionEnd;}else{canRange=false;}}catch(e){canRange=false;}" +
                "var next=val.slice(0,start)+ch+val.slice(end);" +
                "var proto=tag==='TEXTAREA'?window.HTMLTextAreaElement.prototype:window.HTMLInputElement.prototype;" +
                "var desc=Object.getOwnPropertyDescriptor(proto,'value');" +
                "if(desc&&desc.set){desc.set.call(el,next);}else{el.value=next;}" +
                "if(canRange){try{var p=start+ch.length;el.setSelectionRange(p,p);}catch(e){}}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
                "el.dispatchEvent(new Event('change',{bubbles:true}));" +
            "}else if(el.isContentEditable){" +
                "try{document.execCommand('insertText',false,ch);}catch(e){}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
            "}" +
        "})();"
    }

    fun buildBackspaceScript(): String =
        "(function(){" +
            "var el=document.activeElement;" +
            "if(!el||el.disabled||el.readOnly)return;" +
            "var tag=(el.tagName||'').toUpperCase();" +
            "if(tag==='INPUT'||tag==='TEXTAREA'){" +
                "var val=el.value||'';" +
                "if(!val.length)return;" +
                "var start=val.length,end=val.length,canRange=true;" +
                "try{if(typeof el.selectionStart==='number'&&typeof el.selectionEnd==='number'){start=el.selectionStart;end=el.selectionEnd;}else{canRange=false;}}catch(e){canRange=false;}" +
                "var next,pos;" +
                "if(start!==end){next=val.slice(0,start)+val.slice(end);pos=start;}" +
                "else if(start>0){next=val.slice(0,start-1)+val.slice(end);pos=start-1;}" +
                "else{return;}" +
                "var proto=tag==='TEXTAREA'?window.HTMLTextAreaElement.prototype:window.HTMLInputElement.prototype;" +
                "var desc=Object.getOwnPropertyDescriptor(proto,'value');" +
                "if(desc&&desc.set){desc.set.call(el,next);}else{el.value=next;}" +
                "if(canRange){try{el.setSelectionRange(pos,pos);}catch(e){}}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
                "el.dispatchEvent(new Event('change',{bubbles:true}));" +
            "}else if(el.isContentEditable){" +
                "try{document.execCommand('delete',false,null);}catch(e){}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
            "}" +
        "})();"

    fun buildEnterScript(): String =
        "(function(){" +
            "var el=document.activeElement;" +
            "if(!el||el.disabled||el.readOnly)return;" +
            "var tag=(el.tagName||'').toUpperCase();" +
            "if(tag==='TEXTAREA'){" +
                "var val=el.value||'';" +
                "var start=val.length,end=val.length;" +
                "try{start=el.selectionStart;end=el.selectionEnd;}catch(e){}" +
                "var next=val.slice(0,start)+'\\n'+val.slice(end);" +
                "var desc=Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype,'value');" +
                "if(desc&&desc.set){desc.set.call(el,next);}else{el.value=next;}" +
                "try{el.setSelectionRange(start+1,start+1);}catch(e){}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
                "el.dispatchEvent(new Event('change',{bubbles:true}));" +
                "return;" +
            "}" +
            "if(el.isContentEditable){" +
                "try{document.execCommand('insertLineBreak',false,null);}catch(e){try{document.execCommand('insertText',false,'\\n');}catch(e2){}}" +
                "el.dispatchEvent(new Event('input',{bubbles:true}));" +
                "return;" +
            "}" +
            "var down=new KeyboardEvent('keydown',{key:'Enter',code:'Enter',keyCode:13,which:13,bubbles:true,cancelable:true});" +
            "var notCanceled=el.dispatchEvent(down);" +
            "el.dispatchEvent(new KeyboardEvent('keyup',{key:'Enter',code:'Enter',keyCode:13,which:13,bubbles:true}));" +
            "if(notCanceled&&el.form){" +
                "var inputs=Array.prototype.slice.call(el.form.querySelectorAll('input:not([type=hidden]):not([disabled]),textarea:not([disabled])'));" +
                "var idx=inputs.indexOf(el);" +
                "if(idx>=0&&idx+1<inputs.length){inputs[idx+1].focus();return;}" +
            "}" +
            "try{el.blur();}catch(e){}" +
            "try{if(window.CommsBridge&&window.CommsBridge.setInAppKeyboardVisible){window.CommsBridge.setInAppKeyboardVisible(false,'');}}catch(e){}" +
        "})();"
}
