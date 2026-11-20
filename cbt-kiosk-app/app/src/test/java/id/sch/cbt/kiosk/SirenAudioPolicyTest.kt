package id.sch.cbt.kiosk

import id.sch.cbt.kiosk.security.SirenAudioPolicy
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import kotlin.math.abs

class SirenAudioPolicyTest {

    @Test
    fun computeTargetAlarmVolumeIsIndependentAndConsistentAcrossRanges() {
        assertEquals(0, SirenAudioPolicy.computeTargetAlarmVolume(0, isSiren = true, enforceMaxVolume = true))
        assertEquals(1, SirenAudioPolicy.computeTargetAlarmVolume(1, isSiren = false, enforceMaxVolume = false))

        // Typical Android STREAM_ALARM maxVolume = 7
        assertEquals(7, SirenAudioPolicy.computeTargetAlarmVolume(7, isSiren = true, enforceMaxVolume = true))
        assertEquals(6, SirenAudioPolicy.computeTargetAlarmVolume(7, isSiren = true, enforceMaxVolume = false))
        assertEquals(6, SirenAudioPolicy.computeTargetAlarmVolume(7, isSiren = false, enforceMaxVolume = false))

        // Higher-resolution STREAM_ALARM maxVolume = 15
        assertEquals(15, SirenAudioPolicy.computeTargetAlarmVolume(15, isSiren = true, enforceMaxVolume = true))
        assertEquals(12, SirenAudioPolicy.computeTargetAlarmVolume(15, isSiren = true, enforceMaxVolume = false))
        assertEquals(13, SirenAudioPolicy.computeTargetAlarmVolume(15, isSiren = false, enforceMaxVolume = false))
    }

    @Test
    fun warningBeepPcmIncludesPreRollGapTailAndFullAmplitudeTones() {
        val sr = 44100
        val pcm = SirenAudioPolicy.buildWarningBeepPcm(sr)

        val preRollSamples = SirenAudioPolicy.BEEP_PRE_ROLL_MS * sr / 1000
        val tone1Len = 95 * sr / 1000
        val gapLen = 35 * sr / 1000
        val tone2Len = 140 * sr / 1000
        val tailSamples = SirenAudioPolicy.BEEP_TAIL_SILENCE_MS * sr / 1000
        assertEquals(preRollSamples + tone1Len + gapLen + tone2Len + tailSamples, pcm.size)

        for (i in 0 until preRollSamples) {
            assertEquals("Pre-roll sample $i must be silent", 0.toShort(), pcm[i])
        }

        for (i in pcm.size - tailSamples until pcm.size) {
            assertEquals("Tail sample $i must be silent", 0.toShort(), pcm[i])
        }

        val tone1Start = preRollSamples
        val tone1Peak = (tone1Start until tone1Start + tone1Len).maxOf { abs(pcm[it].toInt()) }
        assertTrue("Tone 1 peak too quiet: $tone1Peak", tone1Peak > (Short.MAX_VALUE * 0.90).toInt())

        val gapStart = tone1Start + tone1Len
        for (i in gapStart until gapStart + gapLen) {
            assertEquals("Gap sample $i must be silent", 0.toShort(), pcm[i])
        }

        val tone2Start = gapStart + gapLen
        val tone2Peak = (tone2Start until tone2Start + tone2Len).maxOf { abs(pcm[it].toInt()) }
        assertTrue("Tone 2 peak too quiet: $tone2Peak", tone2Peak > (Short.MAX_VALUE * 0.90).toInt())
    }

    @Test
    fun volumeSessionTrackerRefCountsOverlappingBeepAndSirenWithoutLosingOriginalSnapshot() {
        val tracker = SirenAudioPolicy.AlarmVolumeSessionTracker()

        // 1. Beep starts when device alarm volume was 0 and muted, DND NONE overridden.
        val beepTarget = tracker.acquire(
            requestedTargetVolume = 6,
            currentVolume = 0,
            currentMuted = true,
            dndFilterToRestore = 3
        )
        assertEquals(6, beepTarget)
        assertEquals(1, tracker.activeCount())

        // 2. Siren escalates while beep is still releasing; target rises to max (7), original snapshot preserved!
        val sirenTarget = tracker.acquire(
            requestedTargetVolume = 7,
            currentVolume = 6,
            currentMuted = false,
            dndFilterToRestore = null
        )
        assertEquals(7, sirenTarget)
        assertEquals(7, tracker.currentTargetVolume())
        assertEquals(2, tracker.activeCount())

        // 3. Beep finishes first -> MUST NOT restore yet while siren is still active.
        assertNull(tracker.release())
        assertEquals(1, tracker.activeCount())

        // 4. Siren stops -> restores original snapshot (volume=0, wasMuted=true, dnd=3).
        val restored = tracker.release()
        assertNotNull(restored)
        assertEquals(0, restored!!.originalVolume)
        assertTrue(restored.wasMuted)
        assertEquals(3, restored.originalDndFilter)
        assertEquals(0, tracker.activeCount())

        // 5. Extra release is safe no-op.
        assertNull(tracker.release())
    }

    @Test
    fun volumeKeyInterceptionOnlyBlocksVolumeKeysWhenKioskOrAudioIsActive() {
        assertTrue(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = true, isSoundActive = false, keyCode = SirenAudioPolicy.KEYCODE_VOLUME_DOWN))
        assertTrue(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = true, isSoundActive = false, keyCode = SirenAudioPolicy.KEYCODE_VOLUME_UP))
        assertTrue(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = true, isSoundActive = false, keyCode = SirenAudioPolicy.KEYCODE_VOLUME_MUTE))

        // During setup test-beep, volume keys are also intercepted while sound plays.
        assertTrue(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = false, isSoundActive = true, keyCode = SirenAudioPolicy.KEYCODE_VOLUME_DOWN))

        // Idle on setup screen -> device volume keys work normally.
        assertFalse(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = false, isSoundActive = false, keyCode = SirenAudioPolicy.KEYCODE_VOLUME_DOWN))

        // Non-volume key (e.g., KEYCODE_BACK = 4) is never treated as volume key.
        assertFalse(SirenAudioPolicy.shouldInterceptVolumeKey(isKioskActive = true, isSoundActive = true, keyCode = 4))
    }
}
