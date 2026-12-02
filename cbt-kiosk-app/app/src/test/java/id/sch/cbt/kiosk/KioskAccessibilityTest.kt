package id.sch.cbt.kiosk

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class KioskAccessibilityTest {

    @Test
    fun fontZoomStepsUpAndDownWithinBounds() {
        assertEquals(115, KioskAccessibility.stepUp(100))
        assertEquals(130, KioskAccessibility.stepUp(115))
        assertEquals(150, KioskAccessibility.stepUp(130))
        assertEquals(150, KioskAccessibility.stepUp(150))

        assertEquals(85, KioskAccessibility.stepDown(100))
        assertEquals(85, KioskAccessibility.stepDown(85))
        assertEquals(100, KioskAccessibility.stepDown(115))
    }

    @Test
    fun clampZoomEnforcesMinAndMax() {
        assertEquals(85, KioskAccessibility.clampZoom(40))
        assertEquals(100, KioskAccessibility.clampZoom(100))
        assertEquals(150, KioskAccessibility.clampZoom(250))
    }

    @Test
    fun darkModeScriptInjectsImageSafeCssAndDarkAttribute() {
        val script = KioskAccessibility.buildWebViewThemeScript(true)
        assertTrue(script.contains(KioskAccessibility.DARK_STYLE_ELEMENT_ID))
        assertTrue(script.contains("data-theme','dark'"))
        assertTrue(script.contains("data-kiosk-theme','dark'"))
        assertTrue(script.contains("filter: none !important"))
        assertTrue(script.contains("background-color: #ffffff !important"))
        assertTrue(script.contains("kiosk_theme_changed"))
    }

    @Test
    fun lightModeScriptRemovesStyleElementAndSetsLightAttribute() {
        val script = KioskAccessibility.buildWebViewThemeScript(false)
        assertTrue(script.contains(KioskAccessibility.DARK_STYLE_ELEMENT_ID))
        assertTrue(script.contains("removeChild"))
        assertTrue(script.contains("data-theme','light'"))
        assertTrue(script.contains("data-kiosk-theme','light'"))
        assertFalse(script.contains("--kiosk-bg: #0f171a"))
    }
}
