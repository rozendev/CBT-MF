package id.sch.cbt.kiosk.security

import android.app.Activity
import android.os.Build
import android.util.DisplayMetrics
import android.util.Log
import android.view.MotionEvent
import android.view.View
import android.view.Window
import android.view.WindowManager
import androidx.appcompat.app.AlertDialog

/**
 * Pertahanan berlapis terhadap floating window, pop-up view, overlay pihak ketiga,
 * dan freeform/split-screen selama sesi kiosk aktif — sembari tetap mengizinkan
 * in-app modal window milik aplikasi CBT Kiosk sendiri.
 *
 * Seluruh keputusan state dipisahkan dari panggilan Android WindowManager agar
 * dapat diverifikasi secara deterministik lewat unit test JVM.
 */
object FloatingWindowGuard {

    private const val TAG = "FloatingWindowGuard"

    /** Rasio minimum dimensi jendela terhadap layar penuh agar dianggap fullscreen sah. */
    const val MIN_FULLSCREEN_RATIO = 0.85f

    /** Jeda singkat pasca-tutup modal agar transisi fokus antar-modal tidak memicu alarm palsu. */
    const val MODAL_DISMISS_GRACE_MS = 450L

    /** Setelah fokus hilang selama ini tanpa in-app modal, tarik kembali MainActivity & lapor. */
    const val FOCUS_LOSS_RECLAIM_MS = 1500L

    /** Setelah fokus hilang selama ini tanpa in-app modal, eskalasi ke sirene penuh. */
    const val FOCUS_LOSS_SIREN_MS = 3000L

    /** Nilai konstanta MotionEvent Android agar dapat diuji di JVM tanpa framework. */
    const val FLAG_WINDOW_IS_OBSCURED = MotionEvent.FLAG_WINDOW_IS_OBSCURED
    const val FLAG_WINDOW_IS_PARTIALLY_OBSCURED = 0x2 // MotionEvent.FLAG_WINDOW_IS_PARTIALLY_OBSCURED (API 29+)

    enum class FocusLossAction {
        IGNORE,
        SHIELD_AND_WARN,
        ESCALATE_RECLAIM,
        ESCALATE_SIREN
    }

    /**
     * Registry in-app modal window (AlertDialog native & dialog JS WebChromeClient).
     * Selama minimal satu modal aplikasi kita sedang tampil (atau baru saja ditutup
     * dalam grace window singkat), hilangnya window focus MainActivity dianggap sah.
     */
    class InAppModalTracker(private val dismissGraceMs: Long = MODAL_DISMISS_GRACE_MS) {
        private val activeTokens = mutableSetOf<Int>()
        private var lastDismissAtMs: Long = Long.MIN_VALUE

        @Synchronized
        fun register(token: Int) {
            activeTokens.add(token)
        }

        @Synchronized
        fun unregister(token: Int, nowMs: Long) {
            if (activeTokens.remove(token)) {
                lastDismissAtMs = nowMs
            }
        }

        @Synchronized
        fun hasActiveModal(nowMs: Long): Boolean {
            if (activeTokens.isNotEmpty()) return true
            if (lastDismissAtMs == Long.MIN_VALUE) return false
            val elapsed = nowMs - lastDismissAtMs
            return elapsed in 0 until dismissGraceMs
        }

        @Synchronized
        fun activeCount(): Int = activeTokens.size

        @Synchronized
        fun clear() {
            activeTokens.clear()
            lastDismissAtMs = Long.MIN_VALUE
        }
    }

    fun evaluateFocusLoss(
        isSessionActive: Boolean,
        isLockRequestPending: Boolean,
        hasActiveInAppModal: Boolean,
        hasFocus: Boolean
    ): FocusLossAction {
        if (!isSessionActive || hasFocus || isLockRequestPending || hasActiveInAppModal) {
            return FocusLossAction.IGNORE
        }
        return FocusLossAction.SHIELD_AND_WARN
    }

    fun evaluateSustainedFocusLoss(
        elapsedMs: Long,
        isSessionActive: Boolean,
        isLockRequestPending: Boolean,
        hasActiveInAppModal: Boolean,
        hasFocus: Boolean
    ): FocusLossAction {
        if (!isSessionActive || hasFocus || isLockRequestPending || hasActiveInAppModal) {
            return FocusLossAction.IGNORE
        }
        return when {
            elapsedMs >= FOCUS_LOSS_SIREN_MS -> FocusLossAction.ESCALATE_SIREN
            elapsedMs >= FOCUS_LOSS_RECLAIM_MS -> FocusLossAction.ESCALATE_RECLAIM
            else -> FocusLossAction.SHIELD_AND_WARN
        }
    }

    fun isTouchObscured(motionEventFlags: Int): Boolean {
        return (motionEventFlags and FLAG_WINDOW_IS_OBSCURED) != 0 ||
            (motionEventFlags and FLAG_WINDOW_IS_PARTIALLY_OBSCURED) != 0
    }

    /**
     * Mendeteksi apakah Activity sedang dipaksa berjalan dalam jendela freeform /
     * pop-up / split-screen. Membandingkan sisi pendek-vs-pendek dan panjang-vs-panjang
     * agar rotasi layar tidak pernah menghasilkan false positive.
     */
    fun isWindowShrunkToFloating(
        windowWidthPx: Int,
        windowHeightPx: Int,
        screenWidthPx: Int,
        screenHeightPx: Int,
        minRatio: Float = MIN_FULLSCREEN_RATIO
    ): Boolean {
        if (windowWidthPx <= 0 || windowHeightPx <= 0 || screenWidthPx <= 0 || screenHeightPx <= 0) {
            return false
        }
        val winShort = minOf(windowWidthPx, windowHeightPx).toFloat()
        val winLong = maxOf(windowWidthPx, windowHeightPx).toFloat()
        val scrShort = minOf(screenWidthPx, screenHeightPx).toFloat()
        val scrLong = maxOf(screenWidthPx, screenHeightPx).toFloat()
        return (winShort / scrShort) < minRatio || (winLong / scrLong) < minRatio
    }

    fun shouldShowBlockingShield(
        isSessionActive: Boolean,
        isMultiWindow: Boolean,
        isPictureInPicture: Boolean,
        isFreeformBounds: Boolean,
        isForeignFocusLost: Boolean,
        isTouchObscuredBlocked: Boolean
    ): Boolean {
        if (!isSessionActive) return false
        return isMultiWindow ||
            isPictureInPicture ||
            isFreeformBounds ||
            isForeignFocusLost ||
            isTouchObscuredBlocked
    }

    // --- Lapisan Android WindowManager tipis ---

    /**
     * API 31+ (Android 12+): menyembunyikan seluruh TYPE_APPLICATION_OVERLAY milik
     * aplikasi non-sistem di atas window ini. In-app modal (TYPE_APPLICATION) tetap
     * tampil normal.
     */
    fun applyWindowOverlayProtection(window: Window?, hideOverlays: Boolean) {
        if (window == null) return
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            try {
                window.setHideOverlayWindows(hideOverlays)
            } catch (e: Throwable) {
                Log.w(TAG, "Gagal mengatur setHideOverlayWindows($hideOverlays)", e)
            }
        }
    }

    /**
     * Melindungi jendela in-app AlertDialog agar juga anti-screenshot dan
     * menyembunyikan overlay asing saat kiosk aktif.
     */
    fun applyInAppDialogProtection(dialog: AlertDialog, kioskActive: Boolean) {
        val window = dialog.window ?: return
        if (kioskActive) {
            try {
                window.setFlags(
                    WindowManager.LayoutParams.FLAG_SECURE,
                    WindowManager.LayoutParams.FLAG_SECURE
                )
            } catch (e: Throwable) {
                Log.w(TAG, "Gagal memasang FLAG_SECURE pada in-app dialog", e)
            }
        }
        applyWindowOverlayProtection(window, kioskActive)
    }

    fun setTouchFiltering(enabled: Boolean, vararg views: View?) {
        for (view in views) {
            try {
                view?.filterTouchesWhenObscured = enabled
            } catch (e: Throwable) {
                Log.w(TAG, "Gagal mengatur filterTouchesWhenObscured($enabled)", e)
            }
        }
    }

    data class WindowAndScreenBounds(
        val windowWidth: Int,
        val windowHeight: Int,
        val screenWidth: Int,
        val screenHeight: Int
    )

    /**
     * Membaca dimensi window vs dimensi layar fisik. Pada API 30+, WindowMetrics
     * tidak menyusut ketika soft keyboard (IME) muncul, sehingga aman dari
     * false-positive saat siswa mengetik jawaban esai atau login.
     */
    fun readWindowAndScreenBounds(activity: Activity): WindowAndScreenBounds {
        return try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                val wm = activity.windowManager
                val current = wm.currentWindowMetrics.bounds
                val maximum = wm.maximumWindowMetrics.bounds
                WindowAndScreenBounds(
                    windowWidth = current.width(),
                    windowHeight = current.height(),
                    screenWidth = maximum.width(),
                    screenHeight = maximum.height()
                )
            } else {
                val decor = activity.window?.decorView
                val dm = DisplayMetrics()
                @Suppress("DEPRECATION")
                activity.windowManager.defaultDisplay.getRealMetrics(dm)
                WindowAndScreenBounds(
                    windowWidth = decor?.width ?: 0,
                    windowHeight = decor?.height ?: 0,
                    screenWidth = dm.widthPixels,
                    screenHeight = dm.heightPixels
                )
            }
        } catch (e: Throwable) {
            Log.w(TAG, "Gagal membaca dimensi window/layar", e)
            WindowAndScreenBounds(0, 0, 0, 0)
        }
    }
}
