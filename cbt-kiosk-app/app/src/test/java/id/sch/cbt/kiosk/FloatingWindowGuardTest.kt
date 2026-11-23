package id.sch.cbt.kiosk

import id.sch.cbt.kiosk.security.FloatingWindowGuard
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class FloatingWindowGuardTest {

    @Test
    fun inAppModalTrackerDistinguishesActiveModalGraceAndStackedModals() {
        val tracker = FloatingWindowGuard.InAppModalTracker(dismissGraceMs = 450L)

        assertFalse(tracker.hasActiveModal(nowMs = 1000L))

        tracker.register(101)
        assertTrue(tracker.hasActiveModal(nowMs = 1000L))
        assertEquals(1, tracker.activeCount())

        // Stacked in-app modal (e.g., blocked session dialog opening exit password dialog)
        tracker.register(202)
        assertEquals(2, tracker.activeCount())
        tracker.unregister(202, nowMs = 1200L)
        assertTrue(tracker.hasActiveModal(nowMs = 5000L))

        // Last modal dismissed: grace period keeps transition smooth, then expires
        tracker.unregister(101, nowMs = 5000L)
        assertEquals(0, tracker.activeCount())
        assertTrue(tracker.hasActiveModal(nowMs = 5200L))
        assertFalse(tracker.hasActiveModal(nowMs = 5450L))
        assertFalse(tracker.hasActiveModal(nowMs = 6000L))

        tracker.register(303)
        tracker.clear()
        assertFalse(tracker.hasActiveModal(nowMs = 6000L))
    }

    @Test
    fun focusLossAllowsInAppModalsAndLockPromptButEscalatesForForeignFloatingWindows() {
        // Legitimate in-app modal takes focus -> IGNORE
        assertEquals(
            FloatingWindowGuard.FocusLossAction.IGNORE,
            FloatingWindowGuard.evaluateFocusLoss(
                isSessionActive = true,
                isLockRequestPending = false,
                hasActiveInAppModal = true,
                hasFocus = false
            )
        )

        // System "Pin screen?" dialog during LOCK_REQUESTED -> IGNORE
        assertEquals(
            FloatingWindowGuard.FocusLossAction.IGNORE,
            FloatingWindowGuard.evaluateFocusLoss(
                isSessionActive = true,
                isLockRequestPending = true,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )

        // Kiosk inactive -> IGNORE
        assertEquals(
            FloatingWindowGuard.FocusLossAction.IGNORE,
            FloatingWindowGuard.evaluateFocusLoss(
                isSessionActive = false,
                isLockRequestPending = false,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )

        // Foreign floating window steals focus during active kiosk -> SHIELD_AND_WARN
        assertEquals(
            FloatingWindowGuard.FocusLossAction.SHIELD_AND_WARN,
            FloatingWindowGuard.evaluateFocusLoss(
                isSessionActive = true,
                isLockRequestPending = false,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )

        // Sustained focus loss escalates cleanly: warn -> reclaim -> siren
        assertEquals(
            FloatingWindowGuard.FocusLossAction.SHIELD_AND_WARN,
            FloatingWindowGuard.evaluateSustainedFocusLoss(
                elapsedMs = 1000L,
                isSessionActive = true,
                isLockRequestPending = false,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )
        assertEquals(
            FloatingWindowGuard.FocusLossAction.ESCALATE_RECLAIM,
            FloatingWindowGuard.evaluateSustainedFocusLoss(
                elapsedMs = FloatingWindowGuard.FOCUS_LOSS_RECLAIM_MS,
                isSessionActive = true,
                isLockRequestPending = false,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )
        assertEquals(
            FloatingWindowGuard.FocusLossAction.ESCALATE_SIREN,
            FloatingWindowGuard.evaluateSustainedFocusLoss(
                elapsedMs = FloatingWindowGuard.FOCUS_LOSS_SIREN_MS,
                isSessionActive = true,
                isLockRequestPending = false,
                hasActiveInAppModal = false,
                hasFocus = false
            )
        )
    }

    @Test
    fun touchObscurationDetectsFullAndPartialFloatingOverlays() {
        assertFalse(FloatingWindowGuard.isTouchObscured(0))
        assertTrue(FloatingWindowGuard.isTouchObscured(FloatingWindowGuard.FLAG_WINDOW_IS_OBSCURED))
        assertTrue(FloatingWindowGuard.isTouchObscured(FloatingWindowGuard.FLAG_WINDOW_IS_PARTIALLY_OBSCURED))
        assertTrue(
            FloatingWindowGuard.isTouchObscured(
                FloatingWindowGuard.FLAG_WINDOW_IS_OBSCURED or FloatingWindowGuard.FLAG_WINDOW_IS_PARTIALLY_OBSCURED
            )
        )
    }

    @Test
    fun windowBoundsDetectsFreeformAndSplitScreenWithoutFalsePositivesOnRotation() {
        // Fullscreen portrait & landscape rotation
        assertFalse(FloatingWindowGuard.isWindowShrunkToFloating(1080, 2400, 1080, 2400))
        assertFalse(FloatingWindowGuard.isWindowShrunkToFloating(2400, 1080, 1080, 2400))

        // Minor system bar chrome (~92% height) still fullscreen
        assertFalse(FloatingWindowGuard.isWindowShrunkToFloating(1080, 2220, 1080, 2400))

        // Split-screen half height or half width
        assertTrue(FloatingWindowGuard.isWindowShrunkToFloating(1080, 1200, 1080, 2400))
        assertTrue(FloatingWindowGuard.isWindowShrunkToFloating(1200, 1080, 2400, 1080))

        // Freeform / floating pop-up window
        assertTrue(FloatingWindowGuard.isWindowShrunkToFloating(720, 1280, 1080, 2400))

        // Unmeasured / invalid bounds never false-positive
        assertFalse(FloatingWindowGuard.isWindowShrunkToFloating(0, 0, 1080, 2400))
    }

    @Test
    fun blockingShieldOnlyActivatesWhenSessionIsActiveAndViolationExists() {
        assertFalse(
            FloatingWindowGuard.shouldShowBlockingShield(
                isSessionActive = false,
                isMultiWindow = true,
                isPictureInPicture = true,
                isFreeformBounds = true,
                isForeignFocusLost = true,
                isTouchObscuredBlocked = true
            )
        )
        assertFalse(
            FloatingWindowGuard.shouldShowBlockingShield(
                isSessionActive = true,
                isMultiWindow = false,
                isPictureInPicture = false,
                isFreeformBounds = false,
                isForeignFocusLost = false,
                isTouchObscuredBlocked = false
            )
        )
        assertTrue(
            FloatingWindowGuard.shouldShowBlockingShield(
                isSessionActive = true,
                isMultiWindow = false,
                isPictureInPicture = false,
                isFreeformBounds = false,
                isForeignFocusLost = true,
                isTouchObscuredBlocked = false
            )
        )
    }
}
