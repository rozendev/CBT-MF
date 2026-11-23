package id.sch.cbt.kiosk

import id.sch.cbt.kiosk.keyboard.KioskKeyboardLayout
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class KioskKeyboardLayoutTest {

    @Test
    fun arabicBaseLayoutContainsAll28HijaiyahLettersAndCoreForms() {
        val baseKeys = KioskKeyboardLayout.rowsFor(
            mode = KioskKeyboardLayout.Mode.ARABIC,
            shift = KioskKeyboardLayout.ShiftState.OFF
        ).flatten().map { it.text }.toSet()

        val all28Hijaiyah = listOf(
            "ا", "ب", "ت", "ث", "ج", "ح", "خ", "د", "ذ", "ر", "ز", "س", "ش", "ص",
            "ض", "ط", "ظ", "ع", "غ", "ف", "ق", "ك", "ل", "م", "ن", "ه", "و", "ي"
        )
        for (letter in all28Hijaiyah) {
            assertTrue("Missing Arabic letter $letter in base layout", baseKeys.contains(letter))
        }

        val extraForms = listOf("ة", "ى", "ء", "ئ", "ؤ")
        for (form in extraForms) {
            assertTrue("Missing Arabic form $form in base layout", baseKeys.contains(form))
        }
    }

    @Test
    fun arabicShiftLayoutContainsCompleteHarakatHamzahAlifAndArabicIndicDigits() {
        val shiftKeys = KioskKeyboardLayout.rowsFor(
            mode = KioskKeyboardLayout.Mode.ARABIC,
            shift = KioskKeyboardLayout.ShiftState.ONE_SHOT
        ).flatten().map { it.text }.toSet()

        val expectedHarakat = listOf(
            "\u064E", "\u0650", "\u064F", // fathah, kasrah, dhammah
            "\u064B", "\u064D", "\u064C", // tanwin
            "\u0652", "\u0651"            // sukun, syaddah
        )
        for (mark in expectedHarakat) {
            assertTrue("Missing Arabic harakat U+${mark[0].code.toString(16)}", shiftKeys.contains(mark))
        }

        for (alifVariant in listOf("أ", "إ", "آ", "لا", "،", "؛", "؟")) {
            assertTrue("Missing Arabic shift char $alifVariant", shiftKeys.contains(alifVariant))
        }

        for (digit in listOf("٠", "١", "٢", "٣", "٤", "٥", "٦", "٧", "٨", "٩")) {
            assertTrue("Missing Arabic-Indic digit $digit", shiftKeys.contains(digit))
        }
    }

    @Test
    fun latinShiftStateMachineHandlesOneShotAndCapsLockCleanly() {
        var state = KioskKeyboardLayout.ShiftState.OFF
        state = KioskKeyboardLayout.nextShiftState(state, KioskKeyboardLayout.Mode.LATIN)
        assertEquals(KioskKeyboardLayout.ShiftState.ONE_SHOT, state)

        val upperRows = KioskKeyboardLayout.rowsFor(KioskKeyboardLayout.Mode.LATIN, state).flatten().map { it.text }
        assertTrue(upperRows.contains("Q"))
        assertFalse(upperRows.contains("q"))

        // One-shot drops back to OFF after a single character
        assertEquals(KioskKeyboardLayout.ShiftState.OFF, KioskKeyboardLayout.afterCharacterTyped(state))

        // Second tap enters CAPS_LOCK, which persists after typing
        state = KioskKeyboardLayout.nextShiftState(state, KioskKeyboardLayout.Mode.LATIN)
        assertEquals(KioskKeyboardLayout.ShiftState.CAPS_LOCK, state)
        assertEquals(KioskKeyboardLayout.ShiftState.CAPS_LOCK, KioskKeyboardLayout.afterCharacterTyped(state))

        // Third tap returns to OFF
        state = KioskKeyboardLayout.nextShiftState(state, KioskKeyboardLayout.Mode.LATIN)
        assertEquals(KioskKeyboardLayout.ShiftState.OFF, state)
    }

    @Test
    fun modeSelectionRespectsNumericInputsAndPreferredLanguage() {
        assertEquals(
            KioskKeyboardLayout.Mode.NUMERIC,
            KioskKeyboardLayout.modeForInputType("number", KioskKeyboardLayout.Mode.LATIN)
        )
        assertEquals(
            KioskKeyboardLayout.Mode.NUMERIC,
            KioskKeyboardLayout.modeForInputType("tel", KioskKeyboardLayout.Mode.ARABIC)
        )
        assertEquals(
            KioskKeyboardLayout.Mode.ARABIC,
            KioskKeyboardLayout.modeForInputType("text", KioskKeyboardLayout.Mode.ARABIC)
        )
        assertEquals(
            KioskKeyboardLayout.Mode.LATIN,
            KioskKeyboardLayout.modeForInputType("password", KioskKeyboardLayout.Mode.LATIN)
        )
    }

    @Test
    fun jsBridgeScriptsProperlyQuoteSpecialAndArabicCharactersAndDispatchAlpineEvents() {
        val quoteScript = KioskKeyboardLayout.buildInsertTextScript("a'b\"c\\d")
        assertTrue(quoteScript.contains("new Event('input'"))
        assertTrue(quoteScript.contains("new Event('change'"))
        assertTrue(quoteScript.contains("\\\\"))

        val arabicScript = KioskKeyboardLayout.buildInsertTextScript("بِسْمِ")
        assertTrue(arabicScript.contains("بِسْمِ"))

        val hookScript = KioskKeyboardLayout.buildWebViewFocusHookScript()
        assertTrue(hookScript.contains("CommsBridge.setInAppKeyboardVisible"))
        assertTrue(hookScript.contains("setAttribute('inputmode','none')"))
        assertTrue(hookScript.contains("MutationObserver"))
        assertTrue(hookScript.contains("pointerdown"))
        assertTrue(hookScript.contains("focusin"))
        assertTrue(hookScript.contains("focusout"))
        assertTrue(hookScript.contains("click"))
    }
}
