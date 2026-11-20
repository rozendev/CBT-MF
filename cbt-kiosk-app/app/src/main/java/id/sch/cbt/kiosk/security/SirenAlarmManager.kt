package id.sch.cbt.kiosk.security

import android.app.NotificationManager
import android.content.Context
import android.media.AudioAttributes
import android.media.AudioDeviceInfo
import android.media.AudioFocusRequest
import android.media.AudioFormat
import android.media.AudioManager
import android.media.AudioTrack
import android.os.Build
import android.util.Log
import kotlin.concurrent.thread
import kotlin.math.sin

/**
 * Pengelola suara kiosk terpadu (sirene pelolosan & warning beep percobaan keluar).
 *
 * Seluruh bunyi berjalan melalui SATU engine ([AudioTrack] [AudioTrack.MODE_STREAM])
 * pada layer [AudioAttributes.USAGE_ALARM] ([AudioManager.STREAM_ALARM]), diarahkan
 * ke speaker fisik perangkat ([AudioDeviceInfo.TYPE_BUILTIN_SPEAKER]), dengan volume
 * override tetap + unmute + ref-counted restore agar tidak terpengaruh volume media,
 * volume dering, maupun mode senyap/getar perangkat.
 */
object SirenAlarmManager {

    private const val TAG = "SirenAlarmManager"
    private const val BEEP_DEBOUNCE_MS = 1200L
    private const val VOLUME_REENFORCE_INTERVAL_MS = 250L
    private const val PREFS_NAME = "cbt_kiosk_prefs"

    private val lock = Any()
    private val volumeTracker = SirenAudioPolicy.AlarmVolumeSessionTracker()

    @Volatile
    var isPlaying: Boolean = false
        private set

    @Volatile
    var isBeepPlaying: Boolean = false
        private set

    /** True bila sirene atau warning beep sedang aktif (untuk menahan tombol volume fisik). */
    val isAnyAudioActive: Boolean
        get() = isPlaying || isBeepPlaying

    @Volatile
    var isSirenEnabled: Boolean = true

    @Volatile
    var isSirenMaxVolume: Boolean = true

    /**
     * Bunyi peringatan pendek ("titung") untuk percobaan keluar yang GAGAL --
     * tekan back, floating window, salah password, dsb. Sengaja tidak terikat
     * [isSirenEnabled] agar siswa tetap mendapat umpan balik dasar.
     */
    @Volatile
    var isWarningBeepEnabled: Boolean = true

    @Volatile
    private var suppressUntilMs: Long = 0L

    @Volatile
    private var lastBeepAtMs: Long = 0L

    private var sirenGeneration: Int = 0
    private var beepGeneration: Int = 0
    private var audioTrack: AudioTrack? = null
    private var alarmThread: Thread? = null
    private var beepTrack: AudioTrack? = null

    /** Redam semua alarm selama [durationMs] ke depan. */
    fun suppressFor(durationMs: Long) {
        suppressUntilMs = System.currentTimeMillis() + durationMs
    }

    fun clearSuppression() {
        suppressUntilMs = 0L
    }

    private fun isSuppressed(): Boolean = System.currentTimeMillis() < suppressUntilMs

    var enforceMaxVolume: Boolean
        get() = isSirenMaxVolume
        set(value) { isSirenMaxVolume = value }

    fun startSiren(context: Context, enforceMaxVolume: Boolean = isSirenMaxVolume) {
        if (!isSirenEnabled) return
        if (isSuppressed()) return

        val appContext = context.applicationContext
        val generation: Int
        val activeBeepToStop: AudioTrack?
        synchronized(lock) {
            if (isPlaying) return
            isPlaying = true
            generation = ++sirenGeneration
            beepGeneration++
            activeBeepToStop = beepTrack
            beepTrack = null
            isBeepPlaying = false
        }

        stopTrackQuietly(activeBeepToStop)

        val worker = thread(start = true, isDaemon = true, name = "SirenAudioThread") {
            val sampleRate = SirenAudioPolicy.SAMPLE_RATE
            val minBufSize = AudioTrack.getMinBufferSize(
                sampleRate,
                AudioFormat.CHANNEL_OUT_MONO,
                AudioFormat.ENCODING_PCM_16BIT
            )
            val bufferSize = if (minBufSize > 0) minBufSize * 2 else 4096
            val focusRequest = requestAlarmAudioFocus(appContext, exclusive = true)
            val targetVolume = acquireAlarmLayer(
                context = appContext,
                isSiren = true,
                enforceMaxVolume = enforceMaxVolume
            )

            var localTrack: AudioTrack? = null
            try {
                localTrack = buildAlarmStreamTrack(appContext, sampleRate, bufferSize)
                val shouldRun = synchronized(lock) {
                    if (isPlaying && generation == sirenGeneration) {
                        audioTrack = localTrack
                        true
                    } else {
                        false
                    }
                }
                if (!shouldRun) return@thread

                localTrack.play()

                val buffer = ShortArray(bufferSize / 2)
                var angle = 0.0
                var freq = 600.0
                var increasing = true
                var lastVolumeCheckMs = System.currentTimeMillis()

                while (isPlaying && generation == sirenGeneration) {
                    val now = System.currentTimeMillis()
                    if (now - lastVolumeCheckMs >= VOLUME_REENFORCE_INTERVAL_MS) {
                        enforceAlarmStreamVolume(appContext, targetVolume)
                        lastVolumeCheckMs = now
                    }

                    // Oscillate frequency between 600 Hz and 1400 Hz (Police Siren Effect)
                    if (increasing) {
                        freq += 25.0
                        if (freq >= 1400.0) increasing = false
                    } else {
                        freq -= 25.0
                        if (freq <= 600.0) increasing = true
                    }

                    for (i in buffer.indices) {
                        val angularFrequency = 2.0 * Math.PI * freq / sampleRate
                        angle += angularFrequency
                        if (angle > 2.0 * Math.PI) angle -= 2.0 * Math.PI
                        buffer[i] = (sin(angle) * Short.MAX_VALUE).toInt().toShort()
                    }

                    val written = localTrack.write(buffer, 0, buffer.size)
                    if (written < 0) break
                }
            } catch (e: Throwable) {
                Log.e(TAG, "AudioTrack siren loop error", e)
            } finally {
                synchronized(lock) {
                    if (audioTrack === localTrack) {
                        audioTrack = null
                    }
                    if (generation == sirenGeneration) {
                        isPlaying = false
                        alarmThread = null
                    }
                }
                releaseTrackQuietly(localTrack)
                abandonAlarmAudioFocus(appContext, focusRequest)
                releaseAlarmLayer(appContext)
            }
        }

        synchronized(lock) {
            if (generation == sirenGeneration && isPlaying) {
                alarmThread = worker
            }
        }
    }

    /**
     * "Titung" pendek sekali jalan lewat engine AudioTrack MODE_STREAM di layer
     * USAGE_ALARM (sama seperti sirene) dengan pre-roll & tail silence agar
     * konsisten dan tidak terpotong di berbagai ROM Android.
     */
    fun playWarningBeep(context: Context) {
        if (!isWarningBeepEnabled) return
        if (isSuppressed()) return

        val appContext = context.applicationContext
        val generation: Int
        synchronized(lock) {
            // Sirene sedang mengaum: beep tidak perlu dan tidak boleh menumpuk.
            if (isPlaying) return
            val now = System.currentTimeMillis()
            if (now - lastBeepAtMs < BEEP_DEBOUNCE_MS) return
            lastBeepAtMs = now
            isBeepPlaying = true
            generation = ++beepGeneration
        }

        thread(start = true, isDaemon = true, name = "KioskWarningBeep") {
            val sampleRate = SirenAudioPolicy.SAMPLE_RATE
            val samples = SirenAudioPolicy.buildWarningBeepPcm(sampleRate)
            val minBufSize = AudioTrack.getMinBufferSize(
                sampleRate,
                AudioFormat.CHANNEL_OUT_MONO,
                AudioFormat.ENCODING_PCM_16BIT
            )
            val bufferSize = maxOf(if (minBufSize > 0) minBufSize * 2 else 4096, 4096)
            val focusRequest = requestAlarmAudioFocus(appContext, exclusive = false)
            acquireAlarmLayer(
                context = appContext,
                isSiren = false,
                enforceMaxVolume = false
            )

            var localTrack: AudioTrack? = null
            try {
                localTrack = buildAlarmStreamTrack(appContext, sampleRate, bufferSize)
                val shouldRun = synchronized(lock) {
                    if (!isPlaying && generation == beepGeneration) {
                        beepTrack = localTrack
                        true
                    } else {
                        false
                    }
                }
                if (!shouldRun) return@thread

                localTrack.play()

                val chunkSamples = (bufferSize / 2).coerceAtLeast(512)
                var offset = 0
                while (offset < samples.size && !isPlaying && generation == beepGeneration) {
                    val count = minOf(chunkSamples, samples.size - offset)
                    val written = localTrack.write(samples, offset, count)
                    if (written <= 0) break
                    offset += written
                }

                // Tunggu sedikit agar hardware audio selesai memainkan tail silence.
                if (!isPlaying && generation == beepGeneration) {
                    Thread.sleep(60L)
                }
            } catch (e: Throwable) {
                Log.e(TAG, "Warning beep failed", e)
            } finally {
                synchronized(lock) {
                    if (beepTrack === localTrack) {
                        beepTrack = null
                    }
                    if (generation == beepGeneration) {
                        isBeepPlaying = false
                    }
                }
                releaseTrackQuietly(localTrack)
                abandonAlarmAudioFocus(appContext, focusRequest)
                releaseAlarmLayer(appContext)
            }
        }
    }

    fun stopSiren() {
        val trackToStop: AudioTrack?
        val threadToInterrupt: Thread?
        synchronized(lock) {
            isPlaying = false
            sirenGeneration++
            trackToStop = audioTrack
            audioTrack = null
            threadToInterrupt = alarmThread
            alarmThread = null
        }
        stopTrackQuietly(trackToStop)
        try {
            threadToInterrupt?.interrupt()
        } catch (_: Throwable) {}
    }

    private fun buildAlarmStreamTrack(
        context: Context,
        sampleRate: Int,
        bufferSizeBytes: Int
    ): AudioTrack {
        val attributes = buildAlarmAudioAttributes()
        val track = AudioTrack.Builder()
            .setAudioAttributes(attributes)
            .setAudioFormat(
                AudioFormat.Builder()
                    .setEncoding(AudioFormat.ENCODING_PCM_16BIT)
                    .setSampleRate(sampleRate)
                    .setChannelMask(AudioFormat.CHANNEL_OUT_MONO)
                    .build()
            )
            .setBufferSizeInBytes(bufferSizeBytes)
            .setTransferMode(AudioTrack.MODE_STREAM)
            .build()

        try {
            track.setVolume(AudioTrack.getMaxVolume())
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal mengatur gain AudioTrack", e)
        }

        findBuiltInSpeaker(context)?.let { speaker ->
            try {
                track.setPreferredDevice(speaker)
            } catch (e: Throwable) {
                Log.w(TAG, "Gagal memaksa routing speaker internal", e)
            }
        }
        return track
    }

    private fun buildAlarmAudioAttributes(): AudioAttributes =
        AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_ALARM)
            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
            .build()

    private fun findBuiltInSpeaker(context: Context): AudioDeviceInfo? {
        return try {
            val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager ?: return null
            am.getDevices(AudioManager.GET_DEVICES_OUTPUTS)
                .firstOrNull { it.type == AudioDeviceInfo.TYPE_BUILTIN_SPEAKER }
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal mencari output speaker internal", e)
            null
        }
    }

    /**
     * Kunci layer STREAM_ALARM ke target tetap yang independen dari volume HP,
     * unmute stream jika sedang bisu, dan lewati DND Total Silence bila izin ada.
     * Snapshot asli direkam ref-counted di [volumeTracker] agar dipulihkan setelah selesai.
     */
    private fun acquireAlarmLayer(
        context: Context,
        isSiren: Boolean,
        enforceMaxVolume: Boolean
    ): Int {
        val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager ?: return 0
        val maxAlarmVol = try {
            am.getStreamMaxVolume(AudioManager.STREAM_ALARM)
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal membaca max volume STREAM_ALARM", e)
            return 0
        }
        val requestedTarget = SirenAudioPolicy.computeTargetAlarmVolume(
            maxVolume = maxAlarmVol,
            isSiren = isSiren,
            enforceMaxVolume = enforceMaxVolume
        )

        val currentVolume = try {
            am.getStreamVolume(AudioManager.STREAM_ALARM)
        } catch (_: Throwable) {
            requestedTarget
        }
        val currentMuted = try {
            am.isStreamMute(AudioManager.STREAM_ALARM)
        } catch (_: Throwable) {
            false
        }

        // Bila DND Total Silence aktif dan izin tersedia, alihkan sementara ke FILTER_ALARMS
        // agar STREAM_ALARM tetap menembus speaker.
        var dndFilterToRestore: Int? = null
        try {
            if (DndGuard.isGranted(context)) {
                val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager
                val currentFilter = nm?.currentInterruptionFilter
                if (currentFilter == NotificationManager.INTERRUPTION_FILTER_NONE) {
                    nm.setInterruptionFilter(NotificationManager.INTERRUPTION_FILTER_ALARMS)
                    dndFilterToRestore = NotificationManager.INTERRUPTION_FILTER_NONE
                }
            }
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal melonggarkan DND Total Silence sementara", e)
        }

        val effectiveTarget = volumeTracker.acquire(
            requestedTargetVolume = requestedTarget,
            currentVolume = currentVolume,
            currentMuted = currentMuted,
            dndFilterToRestore = dndFilterToRestore
        )
        enforceAlarmStreamVolume(context, effectiveTarget)
        return effectiveTarget
    }

    private fun enforceAlarmStreamVolume(context: Context, targetVolume: Int) {
        if (targetVolume <= 0) return
        try {
            val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager ?: return
            if (am.isStreamMute(AudioManager.STREAM_ALARM)) {
                am.adjustStreamVolume(AudioManager.STREAM_ALARM, AudioManager.ADJUST_UNMUTE, 0)
            }
            if (am.getStreamVolume(AudioManager.STREAM_ALARM) != targetVolume) {
                am.setStreamVolume(AudioManager.STREAM_ALARM, targetVolume, 0)
            }
        } catch (e: Throwable) {
            // Pada ROM tertentu dengan DND Total Silence tanpa Notification Policy Access,
            // sistem menolak setStreamVolume. Playback AudioTrack USAGE_ALARM tetap berjalan.
            Log.w(TAG, "Tidak dapat mengatur volume STREAM_ALARM ke $targetVolume", e)
        }
    }

    private fun releaseAlarmLayer(context: Context) {
        val toRestore = volumeTracker.release() ?: return
        try {
            val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager
            am?.let {
                val maxAlarm = it.getStreamMaxVolume(AudioManager.STREAM_ALARM)
                val restoredVol = toRestore.originalVolume.coerceIn(0, maxAlarm)
                it.setStreamVolume(AudioManager.STREAM_ALARM, restoredVol, 0)
                if (toRestore.wasMuted && !it.isStreamMute(AudioManager.STREAM_ALARM)) {
                    it.adjustStreamVolume(AudioManager.STREAM_ALARM, AudioManager.ADJUST_MUTE, 0)
                }
            }
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal memulihkan volume STREAM_ALARM asli", e)
        }

        val savedDnd = toRestore.originalDndFilter ?: return
        try {
            val prefs = context.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)
            val kioskDndActive = prefs.getInt(DndGuard.PREF_SAVED_FILTER, DndGuard.NO_SAVED_FILTER) !=
                DndGuard.NO_SAVED_FILTER
            if (!kioskDndActive && DndGuard.isGranted(context)) {
                val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager
                nm?.setInterruptionFilter(savedDnd)
            }
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal memulihkan filter DND sementara", e)
        }
    }

    private fun requestAlarmAudioFocus(context: Context, exclusive: Boolean): AudioFocusRequest? {
        return try {
            val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager ?: return null
            val gain = if (exclusive) {
                AudioManager.AUDIOFOCUS_GAIN_TRANSIENT_EXCLUSIVE
            } else {
                AudioManager.AUDIOFOCUS_GAIN_TRANSIENT_MAY_DUCK
            }
            val request = AudioFocusRequest.Builder(gain)
                .setAudioAttributes(buildAlarmAudioAttributes())
                .setAcceptsDelayedFocusGain(false)
                .setOnAudioFocusChangeListener {}
                .build()
            am.requestAudioFocus(request)
            request
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal meminta AudioFocus alarm", e)
            null
        }
    }

    private fun abandonAlarmAudioFocus(context: Context, request: AudioFocusRequest?) {
        if (request == null) return
        try {
            val am = context.getSystemService(Context.AUDIO_SERVICE) as? AudioManager ?: return
            am.abandonAudioFocusRequest(request)
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal melepas AudioFocus alarm", e)
        }
    }

    private fun stopTrackQuietly(track: AudioTrack?) {
        if (track == null) return
        try { track.pause() } catch (_: Throwable) {}
        try { track.flush() } catch (_: Throwable) {}
        try { track.stop() } catch (_: Throwable) {}
    }

    private fun releaseTrackQuietly(track: AudioTrack?) {
        if (track == null) return
        stopTrackQuietly(track)
        try { track.release() } catch (_: Throwable) {}
    }
}
