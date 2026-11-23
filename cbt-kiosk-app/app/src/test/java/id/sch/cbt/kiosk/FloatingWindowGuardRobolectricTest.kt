package id.sch.cbt.kiosk

import android.Manifest
import android.content.pm.PackageManager
import android.os.Bundle
import android.view.KeyEvent
import android.view.View
import android.view.WindowManager
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import id.sch.cbt.kiosk.kiosk.KioskManager
import id.sch.cbt.kiosk.security.FloatingWindowGuard
import id.sch.cbt.kiosk.security.SirenAlarmManager
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35])
class FloatingWindowGuardRobolectricTest {

    class DialogHostActivity : AppCompatActivity() {
        override fun onCreate(savedInstanceState: Bundle?) {
            setTheme(R.style.Theme_CBTKiosk)
            super.onCreate(savedInstanceState)
            setContentView(R.layout.activity_main)
        }
    }

    @Test
    fun manifestDeclaresHideOverlayWindowsPermission() {
        val context = RuntimeEnvironment.getApplication()
        val pkgInfo = context.packageManager.getPackageInfo(
            context.packageName,
            PackageManager.GET_PERMISSIONS
        )
        val requested = pkgInfo.requestedPermissions?.toSet() ?: emptySet()
        assertTrue(
            "Manifest must declare HIDE_OVERLAY_WINDOWS",
            requested.contains(Manifest.permission.HIDE_OVERLAY_WINDOWS)
        )
    }

    @Test
    fun layoutContainsHiddenClickableFloatingWindowShield() {
        val activity = Robolectric.buildActivity(DialogHostActivity::class.java).setup().get()
        val shield = activity.findViewById<View>(R.id.floatingWindowShield)
        val returnButton = activity.findViewById<View>(R.id.btnFloatingShieldReturn)

        assertEquals(View.GONE, shield.visibility)
        assertTrue(shield.isClickable)
        assertTrue(shield.isFocusable)
        assertTrue(returnButton.isClickable)
    }

    @Test
    fun windowOverlayAndTouchFilterToggleCleanly() {
        val activity = Robolectric.buildActivity(DialogHostActivity::class.java).setup().get()
        val root = activity.findViewById<View>(R.id.kioskRoot)

        FloatingWindowGuard.applyWindowOverlayProtection(activity.window, hideOverlays = true)
        FloatingWindowGuard.setTouchFiltering(enabled = true, activity.window.decorView, root)
        assertTrue(root.filterTouchesWhenObscured)
        assertTrue(activity.window.decorView.filterTouchesWhenObscured)

        FloatingWindowGuard.applyWindowOverlayProtection(activity.window, hideOverlays = false)
        FloatingWindowGuard.setTouchFiltering(enabled = false, activity.window.decorView, root)
        assertFalse(root.filterTouchesWhenObscured)
        assertFalse(activity.window.decorView.filterTouchesWhenObscured)
    }

    @Test
    fun inAppDialogProtectionAppliesFlagSecureWhenKioskActive() {
        val activity = Robolectric.buildActivity(DialogHostActivity::class.java).setup().get()
        val dialog = AlertDialog.Builder(activity, R.style.Theme_CBTKiosk_Dialog)
            .setTitle("In-app modal")
            .setMessage("Modal sah di dalam aplikasi")
            .create()
        dialog.show()

        FloatingWindowGuard.applyInAppDialogProtection(dialog, kioskActive = true)
        val flags = dialog.window?.attributes?.flags ?: 0
        assertTrue(
            "In-app modal must inherit FLAG_SECURE during active kiosk",
            (flags and WindowManager.LayoutParams.FLAG_SECURE) != 0
        )
        dialog.dismiss()
    }

    @Test
    fun mainActivityFocusLossShowsShieldForForeignWindowButAllowsInAppModalAndBlocksVolumeKeys() {
        SirenAlarmManager.isWarningBeepEnabled = false
        SirenAlarmManager.isSirenEnabled = false
        try {
            val activity = Robolectric.buildActivity(MainActivity::class.java).setup().get()
            val shield = activity.findViewById<View>(R.id.floatingWindowShield)

            // Idle setup: volume down is NOT intercepted and focus loss does NOT show shield.
            assertFalse(activity.dispatchKeyEvent(KeyEvent(KeyEvent.ACTION_DOWN, KeyEvent.KEYCODE_VOLUME_DOWN)))
            activity.onWindowFocusChanged(false)
            assertEquals(View.GONE, shield.visibility)

            // Simulate locked kiosk session via reflection on KioskManager.state.
            val stateField = KioskManager::class.java.getDeclaredField("state").apply { isAccessible = true }
            stateField.set(activity.kioskManager, KioskManager.State.LOCKED)

            // Active kiosk: volume keys MUST be intercepted.
            assertTrue(activity.dispatchKeyEvent(KeyEvent(KeyEvent.ACTION_DOWN, KeyEvent.KEYCODE_VOLUME_DOWN)))
            assertTrue(activity.dispatchKeyEvent(KeyEvent(KeyEvent.ACTION_DOWN, KeyEvent.KEYCODE_VOLUME_UP)))
            assertTrue(activity.dispatchKeyEvent(KeyEvent(KeyEvent.ACTION_DOWN, KeyEvent.KEYCODE_VOLUME_MUTE)))

            // Foreign window steals focus while NO in-app modal is registered -> shield MUST appear.
            activity.onWindowFocusChanged(false)
            assertEquals(View.VISIBLE, shield.visibility)

            // Focus returns -> shield hides.
            activity.onWindowFocusChanged(true)
            assertEquals(View.GONE, shield.visibility)

            // Register an in-app modal -> focus loss to in-app modal MUST NOT trigger shield.
            val trackerField = MainActivity::class.java.getDeclaredField("inAppModalTracker").apply { isAccessible = true }
            val tracker = trackerField.get(activity) as FloatingWindowGuard.InAppModalTracker
            tracker.register(999)
            activity.onWindowFocusChanged(false)
            assertEquals(View.GONE, shield.visibility)
            tracker.clear()

            stateField.set(activity.kioskManager, KioskManager.State.INACTIVE)
        } finally {
            SirenAlarmManager.isWarningBeepEnabled = true
            SirenAlarmManager.isSirenEnabled = true
        }
    }
}
