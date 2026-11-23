package id.sch.cbt.kiosk.security

import kotlin.math.ceil
import kotlin.math.sin

/**
 * Kebijakan murni (bebas ketergantungan framework audio Android) untuk suara kiosk:
 * - Target volume tetap pada STREAM_ALARM yang independen dari volume HP saat itu.
 * - Pembangkitan PCM 16-bit mono untuk warning beep dengan pre-roll & tail silence
 *   agar DSP speaker di berbagai ROM tidak memotong awal/akhir bunyi.
 * - Pelacakan snapshot volume/mute/DND secara ref-counted & thread-safe supaya
 *   beep dan sirene yang tumpang-tindih tidak menimpa nilai asli perangkat.
 */
object SirenAudioPolicy {

    const val SAMPLE_RATE = 44100

    /** Level tetap warning beep (85% dari max STREAM_ALARM, minimal 1). */
    const val BEEP_VOLUME_RATIO = 0.85

    /** Level tetap sirene saat kebijakan max volume aktif (100% max STREAM_ALARM). */
    const val SIREN_MAX_VOLUME_RATIO = 1.0

    /** Level tetap sirene saat kebijakan max volume dimatikan (75% max STREAM_ALARM). */
    const val SIREN_STANDARD_VOLUME_RATIO = 0.75

    /** Jeda senyap awal agar amplifier/DSP speaker terbangun penuh sebelum nada pertama. */
    const val BEEP_PRE_ROLL_MS = 45

    /** Jeda senyap akhir agar hardware audio buffer selesai flush sebelum track dilepas. */
    const val BEEP_TAIL_SILENCE_MS = 80

    private const val BEEP_GAP_MS = 35
    private const val BEEP_FADE_MS = 6
    private const val BEEP_AMPLITUDE = 0.95

    /** Konstanta KeyEvent Android untuk tombol volume (disalin agar dapat diuji di JVM murni). */
    const val KEYCODE_VOLUME_UP = 24
    const val KEYCODE_VOLUME_DOWN = 25
    const val KEYCODE_VOLUME_MUTE = 164

    fun computeTargetAlarmVolume(
        maxVolume: Int,
        isSiren: Boolean,
        enforceMaxVolume: Boolean
    ): Int {
        if (maxVolume <= 0) return 0
        val ratio = when {
            isSiren && enforceMaxVolume -> SIREN_MAX_VOLUME_RATIO
            isSiren -> SIREN_STANDARD_VOLUME_RATIO
            else -> BEEP_VOLUME_RATIO
        }
        return ceil(maxVolume * ratio).toInt().coerceIn(1, maxVolume)
    }

    fun shouldInterceptVolumeKey(
        isKioskActive: Boolean,
        isSoundActive: Boolean,
        keyCode: Int
    ): Boolean {
        if (!isKioskActive && !isSoundActive) return false
        return keyCode == KEYCODE_VOLUME_DOWN ||
            keyCode == KEYCODE_VOLUME_UP ||
            keyCode == KEYCODE_VOLUME_MUTE
    }

    /**
     * Dua nada tegas ("titung") pada PCM 16-bit mono:
     * pre-roll 45 ms + 1180 Hz (95 ms) + jeda 35 ms + 820 Hz (140 ms) + tail 80 ms.
     */
    fun buildWarningBeepPcm(sampleRate: Int = SAMPLE_RATE): ShortArray {
        val tones = listOf(1180.0 to 95, 820.0 to 140)
        val preRollCount = BEEP_PRE_ROLL_MS * sampleRate / 1000
        val gapCount = BEEP_GAP_MS * sampleRate / 1000
        val tailCount = BEEP_TAIL_SILENCE_MS * sampleRate / 1000
        val tonesCount = tones.sumOf { it.second * sampleRate / 1000 }
        val total = preRollCount + tonesCount + gapCount + tailCount
        val out = ShortArray(total)

        var idx = preRollCount
        tones.forEachIndexed { toneIndex, (freq, durationMs) ->
            val count = durationMs * sampleRate / 1000
            val fade = (sampleRate * BEEP_FADE_MS / 1000).coerceAtMost(count / 2).coerceAtLeast(1)
            for (i in 0 until count) {
                val envelope = when {
                    i < fade -> i.toDouble() / fade
                    i > count - fade -> (count - i).toDouble() / fade
                    else -> 1.0
                }
                val angle = 2.0 * Math.PI * freq * i / sampleRate
                out[idx++] = (sin(angle) * envelope * Short.MAX_VALUE * BEEP_AMPLITUDE)
                    .toInt()
                    .coerceIn(Short.MIN_VALUE.toInt(), Short.MAX_VALUE.toInt())
                    .toShort()
            }
            if (toneIndex == 0) {
                idx += gapCount
            }
        }
        return out
    }

    data class SavedAlarmState(
        val originalVolume: Int,
        val wasMuted: Boolean,
        val originalDndFilter: Int?
    )

    /**
     * Ref-counted tracker agar snapshot volume/mute/DND perangkat hanya direkam
     * sekali saat suara pertama mulai, dan hanya dipulihkan sesudah suara terakhir
     * benar-benar berhenti.
     */
    class AlarmVolumeSessionTracker {
        private var activeSessions = 0
        private var savedState: SavedAlarmState? = null
        private var activeTargetVolume = 0

        @Synchronized
        fun acquire(
            requestedTargetVolume: Int,
            currentVolume: Int,
            currentMuted: Boolean,
            dndFilterToRestore: Int? = null
        ): Int {
            if (activeSessions == 0) {
                savedState = SavedAlarmState(
                    originalVolume = currentVolume,
                    wasMuted = currentMuted,
                    originalDndFilter = dndFilterToRestore
                )
                activeTargetVolume = requestedTargetVolume
            } else {
                activeTargetVolume = maxOf(activeTargetVolume, requestedTargetVolume)
            }
            activeSessions++
            return activeTargetVolume
        }

        @Synchronized
        fun release(): SavedAlarmState? {
            if (activeSessions <= 0) return null
            activeSessions--
            if (activeSessions > 0) return null
            val toRestore = savedState
            savedState = null
            activeTargetVolume = 0
            return toRestore
        }

        @Synchronized
        fun currentTargetVolume(): Int = activeTargetVolume

        @Synchronized
        fun activeCount(): Int = activeSessions

        @Synchronized
        fun reset() {
            activeSessions = 0
            savedState = null
            activeTargetVolume = 0
        }
    }
}
