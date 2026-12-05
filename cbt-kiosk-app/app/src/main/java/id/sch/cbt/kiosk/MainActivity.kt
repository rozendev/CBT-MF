package id.sch.cbt.kiosk

import android.Manifest
import android.annotation.SuppressLint
import android.app.role.RoleManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.SharedPreferences
import android.content.pm.PackageManager
import android.content.res.Configuration
import android.media.AudioManager
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.BatteryManager
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.SystemClock
import android.provider.Settings
import android.util.Log
import android.view.MotionEvent
import android.view.View
import android.view.WindowManager
import android.view.inputmethod.InputMethodManager
import android.webkit.ConsoleMessage
import android.webkit.CookieManager
import android.webkit.JsPromptResult
import android.webkit.JsResult
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.EditText
import android.widget.ImageButton
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.webkit.WebViewAssetLoader
import id.sch.cbt.kiosk.bridge.CommsBridge
import id.sch.cbt.kiosk.bundle.UiBundleManager
import id.sch.cbt.kiosk.keyboard.InAppKeyboardView
import id.sch.cbt.kiosk.keyboard.KioskKeyboardLayout
import id.sch.cbt.kiosk.keyboard.KioskWebView
import id.sch.cbt.kiosk.kiosk.HeartbeatManager
import id.sch.cbt.kiosk.kiosk.HomeLauncherGuard
import id.sch.cbt.kiosk.security.ExitVerifyRequest
import id.sch.cbt.kiosk.security.OfflineExitAudit
import id.sch.cbt.kiosk.security.OfflineExitCode
import id.sch.cbt.kiosk.kiosk.KioskGuardService
import id.sch.cbt.kiosk.kiosk.KioskManager
import id.sch.cbt.kiosk.kiosk.KioskOverlay
import id.sch.cbt.kiosk.net.KioskProto
import id.sch.cbt.kiosk.security.DndGuard
import id.sch.cbt.kiosk.security.FloatingWindowGuard
import id.sch.cbt.kiosk.security.RootDetector
import id.sch.cbt.kiosk.security.SecurityManager
import id.sch.cbt.kiosk.security.SirenAlarmManager
import id.sch.cbt.kiosk.security.SirenAudioPolicy
import java.io.ByteArrayInputStream
import java.io.File
import java.net.HttpURLConnection
import java.net.URL

class MainActivity : AppCompatActivity() {

    lateinit var webView: WebView
    lateinit var kioskManager: KioskManager
    lateinit var securityManager: SecurityManager
    lateinit var uiBundleManager: UiBundleManager

    private lateinit var setupLayout: View
    private lateinit var examContainer: View
    private lateinit var inAppKeyboard: InAppKeyboardView
    private lateinit var floatingWindowShield: View
    private lateinit var btnFloatingShieldReturn: Button
    private lateinit var etServerUrl: EditText
    private lateinit var btnStartExam: Button
    private lateinit var btnImportBundle: Button
    private lateinit var btnTestBeep: Button
    private lateinit var btnUpdateBundle: Button
    private lateinit var tvBatteryStatus: TextView
    private lateinit var tvNetworkStatus: TextView
    private lateinit var tvBundleStatus: TextView
    private lateinit var btnFontDecrease: ImageButton
    private lateinit var btnFontIncrease: ImageButton
    private lateinit var btnToggleTheme: ImageButton
    private lateinit var btnSetupThemeToggle: ImageButton
    private lateinit var btnReloadPage: ImageButton
    private lateinit var btnExitKiosk: ImageButton
    private lateinit var prefs: SharedPreferences
    private var isDarkMode: Boolean = false
    private var currentFontZoom: Int = KioskAccessibility.DEFAULT_FONT_ZOOM
    private var restoreHomeDialog: AlertDialog? = null

    private var batteryReceiver: BroadcastReceiver? = null

    // Only this host (and its subdomains) may be loaded inside the WebView.
    private var allowedHost: String? = null

    private var pendingBundleBaseUrl: String? = null
    private var examFlowRequested = false
    private var bundleFlowStarted = false
    private var bundleDownloadActive = false
    private var serverPolicyResolved = false
    private var overlayWaivedForCurrentSession = false
    private var dndWaivedForCurrentSession = false
    private val kioskConfigGeneration = java.util.concurrent.atomic.AtomicInteger(0)
    private var activeBlockDialog: AlertDialog? = null
    private var nativePresentation: NativeKioskPresentation? = null

    private val inAppModalTracker = FloatingWindowGuard.InAppModalTracker()
    private val floatingGuardHandler = Handler(Looper.getMainLooper())
    private var isForeignFocusLost = false
    private var isTouchObscuredBlocked = false
    private var isFreeformOrSplitBlocked = false
    private var focusLostSinceMs = 0L
    private var focusLossReportedForIncident = false
    private var lastObscuredAlertAtMs = 0L
    private var lastGeometryAlertAtMs = 0L
    private var lastVolumeLockToastAtMs = 0L

    private val focusWatchRunnable = object : Runnable {
        override fun run() {
            if (!isKioskLocked() || hasWindowFocus()) {
                isForeignFocusLost = false
                focusLossReportedForIncident = false
                syncFloatingWindowShield()
                return
            }
            val now = SystemClock.elapsedRealtime()
            val action = FloatingWindowGuard.evaluateSustainedFocusLoss(
                elapsedMs = now - focusLostSinceMs,
                isSessionActive = isKioskLocked(),
                isLockRequestPending = kioskManager.state == KioskManager.State.LOCK_REQUESTED,
                hasActiveInAppModal = inAppModalTracker.hasActiveModal(now),
                hasFocus = hasWindowFocus()
            )
            when (action) {
                FloatingWindowGuard.FocusLossAction.IGNORE -> {
                    isForeignFocusLost = false
                    focusLossReportedForIncident = false
                    syncFloatingWindowShield()
                    return
                }
                FloatingWindowGuard.FocusLossAction.SHIELD_AND_WARN -> {
                    syncFloatingWindowShield()
                }
                FloatingWindowGuard.FocusLossAction.ESCALATE_RECLAIM -> {
                    syncFloatingWindowShield()
                    reclaimFocusFromForeignWindow()
                }
                FloatingWindowGuard.FocusLossAction.ESCALATE_SIREN -> {
                    syncFloatingWindowShield()
                    reclaimFocusFromForeignWindow()
                    SirenAlarmManager.startSiren(this@MainActivity)
                }
            }
            floatingGuardHandler.postDelayed(this, 500L)
        }
    }

    override fun onConfigurationChanged(newConfig: Configuration) {
        super.onConfigurationChanged(newConfig)
        window.decorView.post {
            nativePresentation?.updateLayout()
            evaluateWindowGeometry(reportIfBlocked = true)
        }
    }

    private val policySettingsLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) {
        continueExamAfterResolvedPolicies()
    }

    private val notificationPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (!granted) {
            Log.w("MainActivity", "Izin notifikasi ditolak; foreground guard tetap dijalankan")
        }
    }

    private val bundleImportLauncher = registerForActivityResult(
        ActivityResultContracts.OpenDocument()
    ) { uri ->
        if (uri != null && ::uiBundleManager.isInitialized && uiBundleManager.importBundle(uri)) {
            continueExamFlowAfterImport()
        }
    }


    fun getSafeWebView(): WebView? {
        return try { webView } catch (e: UninitializedPropertyAccessException) { null }
    }

    fun isDarkModeEnabled(): Boolean = isDarkMode

    fun getCurrentFontZoom(): Int = currentFontZoom

    private fun dialogBuilder(): AlertDialog.Builder {
        val styleRes = if (isDarkMode) R.style.Theme_CBTKiosk_Dialog_Dark else R.style.Theme_CBTKiosk_Dialog
        return AlertDialog.Builder(this, styleRes)
    }

    /**
     * Satu-satunya pintu untuk menampilkan in-app modal [AlertDialog].
     * Mendaftarkan modal ke [inAppModalTracker] agar hilangnya fokus MainActivity
     * akibat modal milik aplikasi sendiri tidak dianggap floating window asing,
     * sekaligus memasang FLAG_SECURE + HIDE_OVERLAY_WINDOWS pada window dialog.
     */
    private fun showInAppDialog(builder: AlertDialog.Builder): AlertDialog {
        return showInAppDialog(builder.create())
    }

    private fun showInAppDialog(
        dialog: AlertDialog,
        suppressSystemIme: Boolean = false,
        onExtraDismiss: (() -> Unit)? = null
    ): AlertDialog {
        val token = System.identityHashCode(dialog)
        inAppModalTracker.register(token)
        dialog.setOnDismissListener {
            inAppModalTracker.unregister(token, SystemClock.elapsedRealtime())
            onExtraDismiss?.invoke()
            window.decorView.post {
                if (isKioskLocked() && hasWindowFocus()) {
                    isForeignFocusLost = false
                    syncFloatingWindowShield()
                }
            }
        }
        try {
            if (suppressSystemIme) {
                dialog.window?.setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_HIDDEN)
            }
            dialog.show()
            if (suppressSystemIme) {
                dialog.window?.let { win ->
                    win.setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_HIDDEN)
                    try {
                        WindowCompat.getInsetsController(win, win.decorView).hide(WindowInsetsCompat.Type.ime())
                    } catch (_: Throwable) {}
                }
            }
            FloatingWindowGuard.applyInAppDialogProtection(dialog, isKioskLocked())
        } catch (e: Throwable) {
            inAppModalTracker.unregister(token, SystemClock.elapsedRealtime())
            throw e
        }
        return dialog
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        // Global Uncaught Exception Handler to prevent silent app crashes
        Thread.setDefaultUncaughtExceptionHandler { thread, throwable ->
            Log.e("CBTKiosk", "Uncaught exception in thread ${thread.name}", throwable)
        }

        super.onCreate(savedInstanceState)
        volumeControlStream = AudioManager.STREAM_MUSIC
        try {
            setContentView(R.layout.activity_main)

            prefs = getSharedPreferences("cbt_kiosk_prefs", Context.MODE_PRIVATE)

            // Aplikasi yang dibunuh di tengah ujian tidak pernah sampai ke
            // disableSecurityFlags(), jadi perangkatnya tertinggal senyap TANPA
            // ada lagi yang akan mengembalikannya. Filter aslinya sengaja
            // disimpan ke prefs sebelum dipasang, dan di sinilah ia ditebus.
            try {
                DndGuard.restore(this, prefs)
            } catch (e: Throwable) {
                Log.e("MainActivity", "Gagal memulihkan filter DND yang tertinggal", e)
            }

            uiBundleManager = UiBundleManager(
                this,
                prefs,
                onReady = { ready ->
                    if (ready) {
                        runOnUiThread { continueExamAfterResolvedPolicies() }
                    }
                },
                onError = { message ->
                    runOnUiThread { Toast.makeText(this, message, Toast.LENGTH_LONG).show() }
                }
            )

            // Reset flag examActive hanya pada cold start (savedInstanceState == null)
            // agar bundle tetap dapat diperbarui bila proses sebelumnya terbunuh di tengah ujian.
            if (savedInstanceState == null) {
                uiBundleManager.examActive = false
            } else {
                overlayWaivedForCurrentSession = savedInstanceState.getBoolean("state_overlay_waived", false)
                dndWaivedForCurrentSession = savedInstanceState.getBoolean("state_dnd_waived", false)
                examFlowRequested = savedInstanceState.getBoolean("state_exam_flow_requested", false)
                serverPolicyResolved = savedInstanceState.getBoolean("state_server_policy_resolved", false)
            }

            // Load saved security config from preferences for offline resilience
            SirenAlarmManager.isSirenEnabled = prefs.getBoolean("kiosk_siren_enabled", true)
            SirenAlarmManager.isSirenMaxVolume = prefs.getBoolean("kiosk_siren_max_volume", true)

            kioskManager = KioskManager(this)
            securityManager = SecurityManager(this)
            kioskManager.setSecurityManager(securityManager)

            kioskManager.setHeartbeatManager(
                HeartbeatManager(
                    activity = this,
                    onUnauthorized = {
                        getSafeWebView()?.let {
                            CommsBridge.sendEventToJS(
                                it,
                                "kiosk_failed",
                                "{\"error\": \"Sesi kiosk tidak valid (401)\"}"
                            )
                        }
                        showActiveSessionBlocked(getString(R.string.session_invalid_body))
                    },
                    onDeviceBanned = { reason ->
                        showActiveSessionBlocked(
                            buildString {
                                append(getString(R.string.device_blocked_body))
                                if (reason.isNotBlank()) {
                                    append("\n\n")
                                    append(getString(R.string.device_blocked_reason_prefix))
                                    append(' ')
                                    append(reason)
                                }
                            }
                        )
                    },
                )
            )

            // Ensure the device id exists up front so the first heartbeat is never blank.
            getOrCreateDeviceId()

            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
                ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
            ) {
                notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }

            setupLayout = findViewById(R.id.setupLayout)
            examContainer = findViewById(R.id.examContainer)
            inAppKeyboard = findViewById(R.id.inAppKeyboard)
            floatingWindowShield = findViewById(R.id.floatingWindowShield)
            btnFloatingShieldReturn = findViewById(R.id.btnFloatingShieldReturn)
            etServerUrl = findViewById(R.id.etServerUrl)
            btnStartExam = findViewById(R.id.btnStartExam)
            btnImportBundle = findViewById(R.id.btnImportBundle)
            btnTestBeep = findViewById(R.id.btnTestBeep)
            btnUpdateBundle = findViewById(R.id.btnUpdateBundle)
            webView = findViewById(R.id.webView)
            tvBatteryStatus = findViewById(R.id.tvBatteryStatus)
            tvNetworkStatus = findViewById(R.id.tvNetworkStatus)
            tvBundleStatus = findViewById(R.id.tvBundleStatus)
            btnFontDecrease = findViewById(R.id.btnFontDecrease)
            btnFontIncrease = findViewById(R.id.btnFontIncrease)
            btnToggleTheme = findViewById(R.id.btnToggleTheme)
            btnSetupThemeToggle = findViewById(R.id.btnSetupThemeToggle)
            btnReloadPage = findViewById(R.id.btnReloadPage)
            btnExitKiosk = findViewById(R.id.btnExitKiosk)
            isDarkMode = prefs.getBoolean(KioskAccessibility.PREF_DARK_MODE, false)
            currentFontZoom = KioskAccessibility.clampZoom(
                prefs.getInt(KioskAccessibility.PREF_FONT_ZOOM, KioskAccessibility.DEFAULT_FONT_ZOOM)
            )
            nativePresentation = NativeKioskPresentation(this).also {
                it.shouldSuppressSystemIme = { isSystemImeSuppressed() }
                it.bind()
                it.applyTheme(isDarkMode)
            }
            setupExamInAppKeyboard()

            btnFloatingShieldReturn.setOnClickListener {
                isTouchObscuredBlocked = false
                if (hasWindowFocus()) {
                    isForeignFocusLost = false
                }
                evaluateWindowGeometry(reportIfBlocked = false)
                if (!isFreeformOrSplitBlocked && hasWindowFocus()) {
                    SirenAlarmManager.stopSiren()
                }
                syncFloatingWindowShield()
                if (isKioskLocked()) {
                    kioskManager.ensureLockTask()
                }
            }

            findViewById<View>(R.id.kioskRoot).addOnLayoutChangeListener { _, _, _, _, _, _, _, _, _ ->
                if (isKioskLocked()) {
                    evaluateWindowGeometry(reportIfBlocked = true)
                }
            }

            // AppCompatActivity modern menyalurkan back lewat dispatcher ini,
            // bukan lagi selalu ke onBackPressed().
            onBackPressedDispatcher.addCallback(this, object : androidx.activity.OnBackPressedCallback(true) {
                override fun handleOnBackPressed() {
                    handleBackAttempt()
                }
            })

            // Pengawas bisa memastikan bunyi peringatan terdengar SEBELUM ujian
            // dimulai, tanpa harus masuk kiosk lebih dulu.
            btnTestBeep.setOnClickListener {
                SirenAlarmManager.playWarningBeep(this)
                Toast.makeText(this, getString(R.string.toast_test_beep), Toast.LENGTH_SHORT).show()
            }

            setupWebView()
            setupToolbarListeners()

            btnImportBundle.setOnClickListener {
                try {
                    bundleImportLauncher.launch(arrayOf("application/zip", "application/octet-stream"))
                } catch (e: Throwable) {
                    Toast.makeText(this, "Tidak ada aplikasi pemilih file.", Toast.LENGTH_LONG).show()
                }
            }

            // Load saved URL from preferences
            val savedUrl = prefs.getString("server_url", "")
            if (!savedUrl.isNullOrBlank()) {
                etServerUrl.setText(savedUrl)
                fetchServerKioskConfig(savedUrl)
            }

            btnUpdateBundle.setOnClickListener {
                val inputUrl = etServerUrl.text.toString().trim()
                if (inputUrl.isEmpty()) {
                    Toast.makeText(this, getString(R.string.toast_bundle_need_url), Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                checkAndUpdateBundle(normalizeServerUrl(inputUrl))
            }

            // "Mulai Ujian" mati selama alamat server kosong: menekannya tanpa
            // URL tidak pernah bisa berhasil, jadi lebih jujur dimatikan
            // daripada memunculkan toast galat setiap kali ditekan.
            etServerUrl.addTextChangedListener(object : android.text.TextWatcher {
                override fun beforeTextChanged(c: CharSequence?, a: Int, b: Int, d: Int) {}
                override fun onTextChanged(c: CharSequence?, a: Int, b: Int, d: Int) {}
                override fun afterTextChanged(e: android.text.Editable?) { syncSetupButtons() }
            })
            syncSetupButtons()

            btnStartExam.setOnClickListener {
                val inputUrl = etServerUrl.text.toString().trim()
                if (inputUrl.isEmpty()) {
                    Toast.makeText(this, getString(R.string.toast_url_empty), Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                if (uiBundleManager.localVersion() == null) {
                    Toast.makeText(this, getString(R.string.toast_bundle_missing), Toast.LENGTH_LONG).show()
                    return@setOnClickListener
                }

                val finalUrl = normalizeServerUrl(inputUrl)
                // Beri tahu HANYA kalau pengalihan benar-benar terjadi. Di build
                // debug http:// dibiarkan, jadi toast ini pun tidak muncul —
                // pesannya tetap jujur terhadap apa yang sungguh dilakukan.
                if (inputUrl.startsWith("http://") && finalUrl.startsWith("https://")) {
                    Toast.makeText(this, getString(R.string.toast_https_redirect), Toast.LENGTH_LONG).show()
                }

                if (!enforceDevicePolicy()) return@setOnClickListener
                beginExam(finalUrl)
            }
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error in onCreate", e)
        }
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        outState.putBoolean("state_overlay_waived", overlayWaivedForCurrentSession)
        outState.putBoolean("state_dnd_waived", dndWaivedForCurrentSession)
        outState.putBoolean("state_exam_flow_requested", examFlowRequested)
        outState.putBoolean("state_server_policy_resolved", serverPolicyResolved)
    }

    private fun beginExam(finalUrl: String) {
        overlayWaivedForCurrentSession = false
        dndWaivedForCurrentSession = false
        serverPolicyResolved = false
        prefs.edit().putString("server_url", finalUrl).apply()
        startExamAndLockKiosk(finalUrl)
    }

    /**
     * Gerbang izin overlay. Sengaja TIDAK memblokir mutlak: sebagian ROM
     * menyembunyikan atau menolak izin ini, dan menahan ujian karenanya menukar
     * satu kegagalan dengan kegagalan yang lebih buruk. Yang dijamin di sini
     * adalah keputusannya jadi sadar dan tercatat — pengawas memilihnya, dan
     * status perangkatnya ikut terkirim di heartbeat.
     */
    private fun showOverlayPermissionDialog() {
        try {
            showInAppDialog(
                dialogBuilder()
                    .setTitle(getString(R.string.overlay_perm_title))
                    .setMessage(getString(R.string.overlay_perm_message))
                    .setCancelable(false)
                    .setPositiveButton(getString(R.string.overlay_perm_open)) { _, _ ->
                        openOverlaySettings()
                    }
                    .setNegativeButton(getString(R.string.overlay_perm_skip)) { _, _ ->
                        overlayWaivedForCurrentSession = true
                        Toast.makeText(this, getString(R.string.overlay_perm_skipped), Toast.LENGTH_LONG).show()
                        continueExamAfterResolvedPolicies()
                    }
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Gagal menampilkan dialog izin overlay", e)
            showSetupScreen()
        }
    }

    private fun openOverlaySettings() {
        try {
            policySettingsLauncher.launch(
                Intent(
                    Settings.ACTION_MANAGE_OVERLAY_PERMISSION,
                    Uri.parse("package:$packageName")
                )
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Tidak dapat membuka pengaturan izin overlay", e)
            Toast.makeText(this, getString(R.string.overlay_perm_no_settings), Toast.LENGTH_LONG).show()
            showOverlayPermissionDialog()
        }
    }

    /**
     * Gerbang Do Not Disturb. Sama seperti gerbang overlay: TIDAK memblokir
     * mutlak. Notification Policy Access tidak tersedia seragam di semua ROM,
     * dan menahan siswa dari ujiannya karena itu adalah ongkos yang lebih mahal
     * daripada notifikasi yang lolos. Yang dijamin: keputusannya sadar, dan
     * perangkat yang dilewati ikut terlihat di monitoring lewat heartbeat.
     */
    private fun showDndPermissionDialog() {
        try {
            showInAppDialog(
                dialogBuilder()
                    .setTitle(getString(R.string.dnd_perm_title))
                    .setMessage(getString(R.string.dnd_perm_message))
                    .setCancelable(false)
                    .setPositiveButton(getString(R.string.dnd_perm_open)) { _, _ ->
                        openDndSettings()
                    }
                    .setNegativeButton(getString(R.string.dnd_perm_skip)) { _, _ ->
                        dndWaivedForCurrentSession = true
                        Toast.makeText(this, getString(R.string.dnd_perm_skipped), Toast.LENGTH_LONG).show()
                        continueExamAfterResolvedPolicies()
                    }
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Gagal menampilkan dialog izin DND", e)
            showSetupScreen()
        }
    }

    /**
     * Layar special access ini paling bervariasi antar-ROM, jadi intent-nya
     * dicoba berjenjang sampai ada yang mau terbuka.
     */
    private fun openDndSettings() {
        for (action in DndGuard.settingsIntents()) {
            try {
                policySettingsLauncher.launch(Intent(action))
                return
            } catch (e: Throwable) {
                Log.w("MainActivity", "Intent $action tidak tersedia di ROM ini", e)
            }
        }
        Toast.makeText(this, getString(R.string.dnd_perm_no_settings), Toast.LENGTH_LONG).show()
        dndWaivedForCurrentSession = true
        continueExamAfterResolvedPolicies()
    }

    /** Lanjut hanya setelah konfigurasi server dan seluruh policy wajib terpenuhi. */
    private fun continueExamAfterResolvedPolicies() {
        if (!examFlowRequested || !serverPolicyResolved) return

        if (!enforceDevicePolicy()) {
            showSetupScreen()
            return
        }

        if (prefs.getBoolean("kiosk_enforce_home_launcher", true) && !isDefaultHomeLauncher()) {
            showHomeLauncherDialog()
            return
        }

        if (DndGuard.needsPermissionPrompt(
                policyEnabled = prefs.getBoolean("kiosk_enforce_dnd", true),
                waived = dndWaivedForCurrentSession,
                granted = DndGuard.isGranted(this)
            )
        ) {
            showDndPermissionDialog()
            return
        }

        val overlayRequired = prefs.getBoolean("kiosk_overlay_guard_enabled", true)
        if (overlayRequired && !overlayWaivedForCurrentSession && !KioskOverlay.isGranted(this)) {
            showOverlayPermissionDialog()
            return
        }

        proceedToBundleExam()
    }

    private fun isDefaultHomeLauncher(): Boolean {
        return try {
            val homeIntent = Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME)
            val resolved = packageManager.resolveActivity(homeIntent, PackageManager.MATCH_DEFAULT_ONLY)
            resolved?.activityInfo?.packageName == packageName
        } catch (e: Throwable) {
            Log.e("MainActivity", "Tidak dapat membaca launcher HOME aktif", e)
            false
        }
    }

    private fun showHomeLauncherDialog() {
        try {
            showInAppDialog(
                dialogBuilder()
                    .setTitle(getString(R.string.home_launcher_title))
                    .setMessage(getString(R.string.home_launcher_message))
                    .setCancelable(false)
                    .setPositiveButton(getString(R.string.home_launcher_open)) { _, _ ->
                        openHomeLauncherSettings()
                    }
                    .setNegativeButton(getString(R.string.exit_dialog_cancel)) { _, _ ->
                        showSetupScreen()
                    }
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Gagal menampilkan dialog HOME launcher", e)
            showSetupScreen()
        }
    }

    private fun openHomeLauncherSettings() {
        try {
            val intent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                val roleManager = getSystemService(RoleManager::class.java)
                if (roleManager.isRoleAvailable(RoleManager.ROLE_HOME) &&
                    !roleManager.isRoleHeld(RoleManager.ROLE_HOME)
                ) {
                    roleManager.createRequestRoleIntent(RoleManager.ROLE_HOME)
                } else {
                    Intent(Settings.ACTION_HOME_SETTINGS)
                }
            } else {
                Intent(Settings.ACTION_HOME_SETTINGS)
            }
            policySettingsLauncher.launch(intent)
        } catch (e: Throwable) {
            Log.e("MainActivity", "Tidak dapat membuka pengaturan HOME launcher", e)
            Toast.makeText(this, getString(R.string.home_launcher_no_settings), Toast.LENGTH_LONG).show()
            showSetupScreen()
        }
    }

    /**
     * Device-level policy checks before starting the exam:
     * min app version and root strictness from the server config.
     */
    private fun enforceDevicePolicy(): Boolean {
        val minVersion = prefs.getString("kiosk_min_app_version", "1.0.0") ?: "1.0.0"
        if (!isVersionAtLeast(BuildConfig.VERSION_NAME, minVersion)) {
            Toast.makeText(this, getString(R.string.toast_version_too_old), Toast.LENGTH_LONG).show()
            return false
        }

        val rootStrictness = prefs.getString("kiosk_root_strictness", "warning") ?: "warning"
        if (rootStrictness == "strict_block" && RootDetector.isRooted(this)) {
            Toast.makeText(this, getString(R.string.toast_root_blocked), Toast.LENGTH_LONG).show()
            return false
        }
        return true
    }

    private fun isVersionAtLeast(installed: String, required: String): Boolean {
        return try {
            val a = installed.split('.').map { it.toIntOrNull() ?: 0 }
            val b = required.split('.').map { it.toIntOrNull() ?: 0 }
            for (i in 0 until maxOf(a.size, b.size)) {
                val av = a.getOrElse(i) { 0 }
                val bv = b.getOrElse(i) { 0 }
                if (av > bv) return true
                if (av < bv) return false
            }
            true
        } catch (e: Throwable) {
            true
        }
    }

    private fun setupToolbarListeners() {
        btnReloadPage.setOnClickListener {
            if (::webView.isInitialized) {
                try {
                    // Flow bundle belum jalan (config fetch gagal / download belum selesai):
                    // reload = retry konfigurasi, bukan reload about:blank.
                    if (examFlowRequested && !bundleFlowStarted) {
                        val retryUrl = pendingBundleBaseUrl
                        if (!retryUrl.isNullOrBlank()) {
                            fetchServerKioskConfig(retryUrl)
                            return@setOnClickListener
                        }
                    }
                    webView.reload()
                    Toast.makeText(this, getString(R.string.toast_page_reloaded), Toast.LENGTH_SHORT).show()
                } catch (e: Throwable) {
                    Log.e("MainActivity", "Error reloading webView", e)
                }
            }
        }

        btnFontDecrease.setOnClickListener {
            updateFontZoom(KioskAccessibility.stepDown(currentFontZoom), resetToast = false)
        }
        btnFontDecrease.setOnLongClickListener {
            updateFontZoom(KioskAccessibility.DEFAULT_FONT_ZOOM, resetToast = true)
            true
        }

        btnFontIncrease.setOnClickListener {
            updateFontZoom(KioskAccessibility.stepUp(currentFontZoom), resetToast = false)
        }
        btnFontIncrease.setOnLongClickListener {
            updateFontZoom(KioskAccessibility.DEFAULT_FONT_ZOOM, resetToast = true)
            true
        }

        val themeClick = View.OnClickListener { toggleDarkMode() }
        btnToggleTheme.setOnClickListener(themeClick)
        btnSetupThemeToggle.setOnClickListener(themeClick)

        btnExitKiosk.setOnClickListener {
            showExitPasswordDialog()
        }
    }

    private fun updateFontZoom(targetZoom: Int, resetToast: Boolean) {
        val next = KioskAccessibility.clampZoom(targetZoom)
        currentFontZoom = next
        if (::prefs.isInitialized) {
            prefs.edit().putInt(KioskAccessibility.PREF_FONT_ZOOM, next).apply()
        }
        applyWebViewFontZoom(next)
        val msg = if (resetToast) {
            getString(R.string.toast_font_zoom_reset)
        } else {
            getString(R.string.toast_font_zoom, next)
        }
        Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
    }

    private fun applyWebViewFontZoom(zoom: Int) {
        try {
            getSafeWebView()?.settings?.textZoom = KioskAccessibility.clampZoom(zoom)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Gagal menerapkan ukuran huruf WebView", e)
        }
    }

    private fun toggleDarkMode() {
        isDarkMode = !isDarkMode
        if (::prefs.isInitialized) {
            prefs.edit().putBoolean(KioskAccessibility.PREF_DARK_MODE, isDarkMode).apply()
        }
        nativePresentation?.applyTheme(isDarkMode)
        if (::inAppKeyboard.isInitialized) {
            inAppKeyboard.applyTheme(isDarkMode)
        }
        applyWebViewTheme(getSafeWebView())
        Toast.makeText(
            this,
            getString(if (isDarkMode) R.string.toast_theme_dark else R.string.toast_theme_light),
            Toast.LENGTH_SHORT
        ).show()
    }

    private fun applyWebViewTheme(targetWebView: WebView?) {
        val view = targetWebView ?: return
        try {
            val bg = androidx.core.content.ContextCompat.getColor(
                this,
                if (isDarkMode) R.color.dark_surface_bg else R.color.surface_bg
            )
            view.setBackgroundColor(bg)
            view.evaluateJavascript(KioskAccessibility.buildWebViewThemeScript(isDarkMode), null)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Gagal menerapkan tema WebView", e)
        }
    }

    private fun showExitPasswordDialog() {
        try {
            val builder = dialogBuilder()
            builder.setTitle(getString(R.string.exit_dialog_title))
            builder.setMessage(getString(R.string.exit_dialog_message))

            val content = layoutInflater.inflate(R.layout.dialog_exit_password, null)
            val input = content.findViewById<EditText>(R.id.exitCredential)
            val labelView = content.findViewById<TextView>(R.id.exitCredentialLabel)
            val exitKeyboard = content.findViewById<InAppKeyboardView>(R.id.exitDialogKeyboard)
            if (isDarkMode) {
                val pColor = androidx.core.content.ContextCompat.getColor(this, R.color.dark_text_primary)
                val sColor = androidx.core.content.ContextCompat.getColor(this, R.color.dark_text_secondary)
                labelView.setTextColor(pColor)
                content.findViewById<TextView>(R.id.exitCredentialHelp)?.setTextColor(sColor)
                input.setBackgroundResource(R.drawable.bg_input_dark)
                input.setTextColor(pColor)
                input.setHintTextColor(sColor)
            }
            if (isKioskLocked() || examContainer.visibility == View.VISIBLE) {
                if (::inAppKeyboard.isInitialized) {
                    inAppKeyboard.visibility = View.GONE
                }
                hideSystemIme()
                exitKeyboard?.apply {
                    visibility = View.VISIBLE
                    setCompactMode(true)
                    setShowHideButton(false)
                    applyTheme(isDarkMode)
                    attachToEditText(input)
                }
            }
            // Beri tahu pengawas bahwa kolom ini juga menerima kode offline —
            // hanya saat amplopnya memang ada, supaya tidak menjanjikan jalur
            // yang server-nya tidak menyalakan.
            val credentialLabel = if (OfflineExitCode.storedEnvelope(this).enabled) {
                getString(R.string.exit_dialog_hint_with_code)
            } else {
                getString(R.string.exit_dialog_hint)
            }
            labelView.text = credentialLabel
            builder.setView(content)

            builder.setPositiveButton(getString(R.string.exit_dialog_confirm)) { dialog, _ ->
                val enteredPassword = input.text.toString().trim()
                verifyExitPassword(enteredPassword) { allowed, message ->
                    runOnUiThread {
                        if (allowed) {
                            activeBlockDialog?.dismiss()
                            activeBlockDialog = null
                            SirenAlarmManager.stopSiren()
                            kioskManager.stopKiosk()
                            // Pesan datang dari callback: jalur offline melaporkan
                            // dirinya sendiri, jalur server tidak mengirim pesan sukses.
                            Toast.makeText(this, message ?: getString(R.string.toast_kiosk_unlocked), Toast.LENGTH_SHORT).show()
                        } else {
                            // Salah password itu percobaan, bukan pelolosan.
                            SirenAlarmManager.playWarningBeep(this)
                            Toast.makeText(this, message ?: getString(R.string.toast_wrong_password), Toast.LENGTH_LONG).show()
                        }
                    }
                }
                dialog.dismiss()
            }

            builder.setNegativeButton(getString(R.string.exit_dialog_cancel)) { dialog, _ ->
                dialog.cancel()
            }

            val suppressDialogIme = isKioskLocked() || examContainer.visibility == View.VISIBLE
            showInAppDialog(builder.create(), suppressSystemIme = suppressDialogIme)
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error showing exit dialog", e)
        }
    }

    /**
     * Penanda perangkat. Diturunkan dari ANDROID_ID supaya bertahan melewati
     * hapus data aplikasi dan pasang ulang — UUID per-pemasangan yang dulu
     * dipakai lenyap begitu data dihapus, friction yang terlalu murah untuk
     * aplikasi yang memang biasa dipasang ulang.
     *
     * Hasilnya di-cache di prefs supaya tidak dihitung ulang tiap heartbeat.
     * Kuncinya dibedakan per skema (v2): perangkat yang sudah menyimpan UUID
     * lama harus naik ke penanda baru, bukan terus memakai yang lama.
     */
    /**
     * Penanda perangkat. Seluruh logikanya ada di [DeviceIdentityStore] supaya
     * hanya ada SATU tempat yang tahu cara mendapatkannya — HeartbeatManager
     * memakai sumber yang sama, sehingga heartbeat dan /api/kiosk/config tidak
     * bisa lagi memeriksa identitas yang berbeda.
     */
    private fun getOrCreateDeviceId(): String = DeviceIdentityStore.resolve(this)

    /**
     * Layar akhir untuk perangkat yang diblokir. Tidak ada tombol coba lagi:
     * ini keputusan pengawas, bukan gangguan jaringan, dan tombol coba lagi
     * hanya mengundang siswa menekannya berkali-kali.
     */
    private fun showDeviceBlockedScreen(schoolName: String, reason: String) {
        runOnUiThread {
            try {
                webView.loadUrl("about:blank")
                webView.visibility = android.view.View.GONE
            } catch (e: Throwable) {
                Log.w("MainActivity", "Gagal menyembunyikan WebView", e)
            }

            val pesan = buildString {
                append(getString(R.string.device_blocked_body))
                if (reason.isNotBlank()) {
                    append("\n\n")
                    append(getString(R.string.device_blocked_reason_prefix))
                    append(' ')
                    append(reason)
                }
            }

            showInAppDialog(
                dialogBuilder()
                    .setTitle(if (schoolName.isBlank()) getString(R.string.device_blocked_title) else schoolName)
                    .setMessage(pesan)
                    .setCancelable(false)
                    .setPositiveButton(R.string.device_blocked_close) { _, _ -> finishAffinity() }
            )
        }
    }

    /**
     * Heartbeat 401/403 di tengah ujian adalah keputusan keamanan, bukan outage.
     * Lock-task tetap hidup dan halaman ujian disembunyikan sampai pengawas
     * membuka sesi memakai password server.
     */
    private fun showActiveSessionBlocked(message: String) {
        runOnUiThread {
            if (!::kioskManager.isInitialized || !kioskManager.isSessionActive) return@runOnUiThread

            try {
                webView.loadUrl("about:blank")
                webView.visibility = View.GONE
            } catch (e: Throwable) {
                Log.w("MainActivity", "Gagal menyembunyikan WebView pada sesi terblokir", e)
            }

            activeBlockDialog?.dismiss()
            val dialog = dialogBuilder()
                .setTitle(getString(R.string.session_blocked_title))
                .setMessage(message)
                .setCancelable(false)
                .setPositiveButton(getString(R.string.session_blocked_proctor_unlock), null)
                .create()
            dialog.setOnShowListener {
                dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                    showExitPasswordDialog()
                }
            }
            activeBlockDialog = dialog
            showInAppDialog(dialog)
        }
    }

    /**
     * Verify the proctor password against the server (rate-limited there).
     * The password is never stored on the device.
     */
    private fun verifyExitPassword(password: String, callback: (Boolean, String?) -> Unit) {
        val baseUrl = prefs.getString("server_url", "") ?: ""
        if (password.isBlank()) {
            callback(false, getString(R.string.toast_password_empty))
            return
        }

        // Kode offline dicocokkan LEBIH DULU, sengaja. Jalur ini justru dipakai
        // saat server tak terjangkau; mendahulukan server berarti pengawas
        // menunggu dua kali timeout 8 detik sebelum kode yang benar diterima —
        // persis pada momen paling menegangkan. Gerbang "8 digit" di dalam
        // OfflineExitCode membuat percobaan password biasa tidak membayar PBKDF2.
        val offlineDay = OfflineExitCode.attempt(this, password)
        if (offlineDay != null) {
            OfflineExitCode.clearFailures(this)
            OfflineExitAudit.record(this, offlineDay, BuildConfig.VERSION_NAME)
            OfflineExitAudit.flush(this, baseUrl, getOrCreateDeviceId())
            callback(true, getString(R.string.toast_kiosk_unlocked_offline))
            return
        }

        if (baseUrl.isBlank()) {
            if (OfflineExitCode.looksLikeOfflineCode(password) && OfflineExitCode.storedEnvelope(this).enabled) {
                OfflineExitCode.recordFailure(this)
            }
            callback(false, getString(R.string.toast_password_empty))
            return
        }

        kotlin.concurrent.thread(start = true, isDaemon = true, name = "KioskVerifyPassword") {
            try {
                val deviceId = getOrCreateDeviceId()
                val payloadObj = ExitVerifyRequest.buildObject(password, deviceId, BuildConfig.KIOSK_APP_SECRET)
                val response = postProto(
                    "$baseUrl/api/kiosk/verify-exit",
                    "KioskVerifyExitRequest",
                    "KioskVerifyExitResponse",
                    payloadObj
                )
                val allowed = try { response.first.optBoolean("allowed", false) } catch (e: Throwable) { false }
                val message = try {
                    response.first.opt("message")?.toString()?.trim()?.takeIf { it.isNotEmpty() }
                } catch (e: Throwable) { null }

                if (allowed) OfflineExitCode.clearFailures(this) else OfflineExitCode.recordFailure(this)
                callback(allowed, message ?: getString(R.string.toast_wrong_password))
            } catch (e: java.io.IOException) {
                Log.w("MainActivity", "Network/WiFi error verifying exit password", e)
                if (OfflineExitCode.looksLikeOfflineCode(password) && OfflineExitCode.storedEnvelope(this).enabled) {
                    OfflineExitCode.recordFailure(this)
                }
                callback(false, getString(R.string.toast_verify_failed))
            } catch (e: Throwable) {
                Log.e("MainActivity", "Error verifying exit password", e)
                callback(false, getString(R.string.toast_verify_failed))
            }
        }
    }

    /** Header HTTP Date (RFC 1123, selalu GMT) → tanggal YYYY-MM-DD di zona sekolah. */
    private fun serverDayFromHeader(dateHeader: String?): String? {
        if (dateHeader.isNullOrBlank()) return null
        return try {
            val parser = java.text.SimpleDateFormat("EEE, dd MMM yyyy HH:mm:ss zzz", java.util.Locale.US)
            parser.timeZone = java.util.TimeZone.getTimeZone("GMT")
            val parsed = parser.parse(dateHeader) ?: return null
            OfflineExitCode.dayOf(parsed.time)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Header Date tidak terbaca: $dateHeader", e)
            null
        }
    }

    /**
     * Called from JS when the page believes the exam is finished.
     * The native app asks the server whether the locked attempt is
     * genuinely finished and only then unlocks the kiosk.
     */
    fun handleKioskExitRequest(token: String) {
        if (!kioskManager.isSessionActive) return

        val baseUrl = prefs.getString("server_url", "") ?: ""
        if (baseUrl.isBlank()) {
            triggerDeniedExit("NO_SERVER")
            return
        }

        val verifyToken = if (token.isNotBlank()) token else kioskManager.currentToken
        kotlin.concurrent.thread(start = true, isDaemon = true, name = "KioskCanExit") {
            try {
                val payloadObj = org.json.JSONObject().put("exit_token", verifyToken)
                val (json, code) = postProto(
                    "$baseUrl/api/kiosk/can-exit",
                    "KioskCanExitRequest",
                    "KioskCanExitResponse",
                    payloadObj
                )
                val allowed = code >= 200 && code < 300 && json.optBoolean("allowed", false)

                runOnUiThread {
                    if (allowed) {
                        SirenAlarmManager.stopSiren()
                        kioskManager.stopKiosk()
                        Toast.makeText(this, getString(R.string.toast_exam_finished), Toast.LENGTH_LONG).show()
                    } else {
                        triggerDeniedExit("NOT_FINISHED_OR_UNVERIFIED")
                    }
                }
            } catch (e: Throwable) {
                Log.e("MainActivity", "can-exit request failed", e)
                runOnUiThread { triggerDeniedExit("VERIFY_FAILED") }
            }
        }
    }

    /** Beri tahu halaman ujian bahwa ada percobaan keluar (untuk dicatat server). */
    private fun notifyExitAttempt(reason: String) {
        getSafeWebView()?.let {
            CommsBridge.sendEventToJS(it, "exit_attempt", "{\"reason\": \"$reason\"}")
        }
    }

    private fun triggerDeniedExit(reason: String) {
        SirenAlarmManager.playWarningBeep(this)
        getSafeWebView()?.let {
            CommsBridge.sendEventToJS(it, "exit_denied", "{\"reason\": \"$reason\"}")
        }
        Toast.makeText(this, getString(R.string.toast_exam_not_verified), Toast.LENGTH_LONG).show()
    }

    /**
     * Minimal Protobuf v3 POST helper returning (decoded JSONObject, httpCode).
     */
    private fun postProto(
        urlString: String,
        requestSchema: String,
        responseSchema: String,
        body: org.json.JSONObject
    ): Pair<org.json.JSONObject, Int> {
        val url = URL(urlString)
        val connection = url.openConnection() as HttpURLConnection
        try {
            connection.requestMethod = "POST"
            connection.connectTimeout = 8000
            connection.readTimeout = 8000
            connection.doOutput = true
            connection.setRequestProperty("Content-Type", KioskProto.CONTENT_TYPE)
            connection.setRequestProperty("Accept", KioskProto.CONTENT_TYPE)
            val bytes = KioskProto.encode(requestSchema, body)
            connection.outputStream.use { it.write(bytes) }

            val code = connection.responseCode
            val stream = if (code >= 400) connection.errorStream else connection.inputStream
            val respBytes = stream?.use { it.readBytes() } ?: ByteArray(0)
            val actualSchema = connection.getHeaderField("X-Proto-Schema")?.takeIf { it.isNotBlank() }
                ?: responseSchema
            val decoded = try {
                KioskProto.decode(actualSchema, respBytes)
            } catch (e: Throwable) {
                org.json.JSONObject()
            }
            return Pair(decoded, code)
        } finally {
            connection.disconnect()
        }
    }

    private fun startExamAndLockKiosk(url: String) {
        try {
            val finalUrl = normalizeServerUrl(url)

            pendingBundleBaseUrl = finalUrl
            examFlowRequested = true
            // Sesi ujian baru pada Activity yang sama (mis. setelah kembali ke
            // setup atau selesai ujian): latch harus bersih, kalau tidak
            // penekanan "Mulai Ujian" berikutnya diabaikan.
            bundleFlowStarted = false

            setupLayout.visibility = View.GONE
            examContainer.visibility = View.VISIBLE
            setSystemImeSuppressed(true)

            allowedHost = try { Uri.parse(finalUrl).host } catch (e: Throwable) { null }
            if (allowedHost.isNullOrBlank()) {
                Toast.makeText(this, getString(R.string.toast_url_invalid), Toast.LENGTH_LONG).show()
                showSetupScreen()
                return
            }

            // Config + bundle check; WebView baru di-load setelah bundle siap
            // (applyKioskConfig / onReady UiBundleManager → proceedToBundleExam).
            fetchServerKioskConfig(finalUrl)
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error starting exam and locking kiosk", e)
        }
    }

    /**
     * Memuat halaman login dari bundle lokal via WebViewAssetLoader, lalu
     * mengunci kiosk. Dipanggil hanya ketika bundle UI sudah siap.
     */
    private fun proceedToBundleExam() {
        // Urutan penting: cek examFlowRequested SEBELUM membakar latch.
        // fetchServerKioskConfig juga dipanggil saat startup (URL tersimpan),
        // jadi jalur ini tercapai sebelum user menekan "Mulai Ujian". Bila latch
        // terbakar di situ, penekanan tombol berikutnya diabaikan sehingga
        // WebView tetap about:blank DAN kiosk tidak pernah terkunci.
        if (!examFlowRequested) return
        if (bundleFlowStarted) {
            Log.d("MainActivity", "proceedToBundleExam: bundle flow sudah berjalan; pemanggilan diabaikan")
            return
        }
        bundleFlowStarted = true
        val baseUrl = pendingBundleBaseUrl
        if (baseUrl.isNullOrBlank()) {
            showSetupScreen()
            return
        }
        loadBundleLoginPage(baseUrl)
        lockKioskSession()
    }

    private fun loadBundleLoginPage(baseUrl: String) {
        val loader = WebViewAssetLoader.Builder()
            .setDomain("appassets.androidplatform.net")
            .addPathHandler(
                "/",
                WebViewAssetLoader.InternalStoragePathHandler(this, File(filesDir, "ui-bundle"))
            )
            .build()
        webView.webViewClient = object : WebViewClient() {
            override fun shouldInterceptRequest(view: WebView?, request: WebResourceRequest?): WebResourceResponse? {
                val req = request ?: return null
                val host = req.url.host
                // Bundle lokal → loader; host server (fetch API + cookie) → biarkan normal.
                if (host == "appassets.androidplatform.net") {
                    return loader.shouldInterceptRequest(req.url)
                }
                val allowed = allowedHost
                if (allowed != null && host != null && (host == allowed || host.endsWith(".$allowed"))) {
                    return null
                }
                // Hard-block semua resource lintas-host (script/image/iframe/exfil).
                return WebResourceResponse("text/plain", "utf-8", ByteArrayInputStream("blocked".toByteArray()))
            }

            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                // Internal bundle navigation bebas; segala navigasi keluar di-block.
                val host = request?.url?.host
                if (host == "appassets.androidplatform.net") return false
                return true
            }

            override fun onPageStarted(view: WebView?, url: String?, favicon: android.graphics.Bitmap?) {
                Log.d("MainActivity", "WebView onPageStarted: $url")
            }

            override fun onPageCommitVisible(view: WebView?, url: String?) {
                super.onPageCommitVisible(view, url)
                injectInAppKeyboardHook(view)
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                Log.d("MainActivity", "WebView onPageFinished: $url")
                applyWebViewFontZoom(currentFontZoom)
                applyWebViewTheme(view)
                injectInAppKeyboardHook(view)
            }

            override fun onReceivedError(view: WebView?, request: WebResourceRequest?, error: WebResourceError?) {
                Log.e("MainActivity", "WebView onReceivedError: url=${request?.url} isMainFrame=${request?.isForMainFrame} code=${error?.errorCode} desc=${error?.description}")
            }

            override fun onReceivedHttpError(view: WebView?, request: WebResourceRequest?, errorResponse: android.webkit.WebResourceResponse?) {
                Log.e("MainActivity", "WebView onReceivedHttpError: url=${request?.url} status=${errorResponse?.statusCode}")
            }
        }
        webView.webChromeClient = buildKioskWebChromeClient()
        webView.loadUrl("https://appassets.androidplatform.net/login.html?server=" + Uri.encode(baseUrl))
    }

    /**
     * In-app modal JS (alert/confirm/prompt) tetap diizinkan dan dilayani melalui
     * [showInAppDialog] agar terdaftar sebagai in-app modal sah sekaligus dilindungi
     * FLAG_SECURE dan HIDE_OVERLAY_WINDOWS.
     */
    private fun buildKioskWebChromeClient(): WebChromeClient = object : WebChromeClient() {
        override fun onConsoleMessage(consoleMessage: ConsoleMessage?): Boolean {
            Log.d(
                "WebViewConsole",
                "${consoleMessage?.messageLevel()} ${consoleMessage?.message()} [${consoleMessage?.sourceId()}:${consoleMessage?.lineNumber()}]"
            )
            return true
        }

        override fun onJsAlert(view: WebView?, url: String?, message: String?, result: JsResult?): Boolean {
            if (result == null || isFinishing || isDestroyed) return false
            var handled = false
            return try {
                val dialog = dialogBuilder()
                    .setTitle(getString(R.string.js_dialog_title))
                    .setMessage(message ?: "")
                    .setPositiveButton(getString(R.string.js_dialog_ok)) { _, _ ->
                        if (!handled) {
                            handled = true
                            result.confirm()
                        }
                    }
                    .setOnCancelListener {
                        if (!handled) {
                            handled = true
                            result.cancel()
                        }
                    }
                    .create()
                showInAppDialog(dialog) {
                    if (!handled) {
                        handled = true
                        result.cancel()
                    }
                }
                true
            } catch (e: Throwable) {
                Log.w("MainActivity", "Gagal menampilkan in-app JS alert", e)
                if (!handled) result.cancel()
                true
            }
        }

        override fun onJsConfirm(view: WebView?, url: String?, message: String?, result: JsResult?): Boolean {
            if (result == null || isFinishing || isDestroyed) return false
            var handled = false
            return try {
                val dialog = dialogBuilder()
                    .setTitle(getString(R.string.js_dialog_title))
                    .setMessage(message ?: "")
                    .setPositiveButton(getString(R.string.js_dialog_ok)) { _, _ ->
                        if (!handled) {
                            handled = true
                            result.confirm()
                        }
                    }
                    .setNegativeButton(getString(R.string.js_dialog_cancel)) { _, _ ->
                        if (!handled) {
                            handled = true
                            result.cancel()
                        }
                    }
                    .setOnCancelListener {
                        if (!handled) {
                            handled = true
                            result.cancel()
                        }
                    }
                    .create()
                showInAppDialog(dialog) {
                    if (!handled) {
                        handled = true
                        result.cancel()
                    }
                }
                true
            } catch (e: Throwable) {
                Log.w("MainActivity", "Gagal menampilkan in-app JS confirm", e)
                if (!handled) result.cancel()
                true
            }
        }

        override fun onJsPrompt(
            view: WebView?,
            url: String?,
            message: String?,
            defaultValue: String?,
            result: JsPromptResult?
        ): Boolean {
            if (result == null || isFinishing || isDestroyed) return false
            var handled = false
            return try {
                val input = EditText(this@MainActivity).apply {
                    setText(defaultValue ?: "")
                }
                val container = LinearLayout(this@MainActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    val pad = (16 * resources.displayMetrics.density).toInt()
                    setPadding(pad, pad / 2, pad, 0)
                    addView(input)
                }
                if (isKioskLocked() || examContainer.visibility == View.VISIBLE) {
                    hideSystemIme()
                    val promptKeyboard = InAppKeyboardView(this@MainActivity).apply {
                        setCompactMode(true)
                        setShowHideButton(false)
                        applyTheme(isDarkMode)
                        attachToEditText(input)
                    }
                    container.addView(promptKeyboard)
                }
                val dialog = dialogBuilder()
                    .setTitle(getString(R.string.js_dialog_title))
                    .setMessage(message ?: "")
                    .setView(container)
                    .setPositiveButton(getString(R.string.js_dialog_ok)) { _, _ ->
                        if (!handled) {
                            handled = true
                            result.confirm(input.text?.toString() ?: "")
                        }
                    }
                    .setNegativeButton(getString(R.string.js_dialog_cancel)) { _, _ ->
                        if (!handled) {
                            handled = true
                            result.cancel()
                        }
                    }
                    .setOnCancelListener {
                        if (!handled) {
                            handled = true
                            result.cancel()
                        }
                    }
                    .create()
                val suppressPromptIme = isKioskLocked() || examContainer.visibility == View.VISIBLE
                showInAppDialog(dialog, suppressSystemIme = suppressPromptIme) {
                    if (!handled) {
                        handled = true
                        result.cancel()
                    }
                }
                true
            } catch (e: Throwable) {
                Log.w("MainActivity", "Gagal menampilkan in-app JS prompt", e)
                if (!handled) result.cancel()
                true
            }
        }
    }

    private fun lockKioskSession() {
        // Dipasang SEBELUM startKiosk: permintaan pin dikirim di dalamnya, dan
        // jawabannya bisa datang kapan saja sesudah itu.
        kioskManager.onLockTaskConfirmed = {
            runOnUiThread {
                Toast.makeText(this, getString(R.string.toast_kiosk_locked), Toast.LENGTH_LONG).show()
                val detail = org.json.JSONObject()
                    .put("examId", kioskManager.currentExamId)
                    .put("status", "active")
                    .toString()
                CommsBridge.sendEventToJS(webView, "kiosk_started", detail)
            }
        }
        kioskManager.onLockTaskRefused = { isFinal ->
            runOnUiThread { handleLockTaskRefused(isFinal) }
        }

        val started = kioskManager.startKiosk("EXAM_SESSION", null)
        if (!started) {
            Toast.makeText(this, getString(R.string.toast_kiosk_failed), Toast.LENGTH_LONG).show()
            CommsBridge.sendEventToJS(webView, "kiosk_failed", "{\"error\": \"LOCK_TASK_FAILED\"}")
            return
        }

        // TIDAK mengatakan "terkunci" di sini. Sesi memang dimulai, tapi pinnya
        // belum tentu terpasang — dialog sistem punya tombol "No thanks", dan
        // klaim prematur di titik inilah yang dulu membuat ujian tanpa kunci
        // terlihat normal bagi semua orang.
        Toast.makeText(this, getString(R.string.toast_kiosk_waiting_lock), Toast.LENGTH_SHORT).show()
    }

    /**
     * Penguncian ditolak atau tidak terpasang. Tidak bisa dicegah tanpa Device
     * Owner — "No thanks" adalah pilihan sah yang diberikan Android — jadi yang
     * dijamin di sini adalah ia tidak bisa lolos tanpa ketahuan.
     */
    private fun handleLockTaskRefused(isFinal: Boolean) {
        SirenAlarmManager.playWarningBeep(this)

        if (!isFinal) {
            try {
                showInAppDialog(
                    dialogBuilder()
                        .setTitle(getString(R.string.pin_refused_title))
                        .setMessage(getString(R.string.pin_refused_retry_message))
                        .setCancelable(false)
                        .setPositiveButton(getString(R.string.pin_refused_retry)) { _, _ ->
                            kioskManager.requestLockTask()
                        }
                )
            } catch (e: Throwable) {
                Log.e("MainActivity", "Gagal menampilkan dialog coba-lagi pin", e)
                kioskManager.requestLockTask()
            }
            return
        }

        // Percobaan habis: ujian dihentikan dan halamannya dilepas, bukan
        // sekadar diberi peringatan.
        CommsBridge.sendEventToJS(webView, "kiosk_failed", "{\"error\": \"LOCK_TASK_REFUSED\"}")
        kioskManager.stopKiosk()
        try {
            showInAppDialog(
                dialogBuilder()
                    .setTitle(getString(R.string.pin_refused_title))
                    .setMessage(getString(R.string.pin_refused_final_message))
                    .setCancelable(false)
                    .setPositiveButton(getString(R.string.pin_refused_close)) { d, _ -> d.dismiss() }
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Gagal menampilkan dialog pin final", e)
            Toast.makeText(this, getString(R.string.pin_refused_final_message), Toast.LENGTH_LONG).show()
        }
    }

    /**
     * SATU-SATUNYA tempat kebijakan skema URL server ditegakkan. Dulu logika
     * yang sama disalin di empat tempat dengan bentuk yang sedikit berbeda —
     * kebijakan keamanan yang diduplikasi adalah kebijakan yang cepat atau
     * lambat menyimpang di salah satu salinannya.
     *
     * Rilis: HTTP polos SELALU ditulis ulang jadi HTTPS. Cleartext di jaringan
     * sekolah berarti jawaban ujian dan cookie sesi bisa dibaca dan diubah
     * siapa pun yang satu WiFi.
     *
     * Debug: alamat http:// dibiarkan apa adanya supaya perangkat uji bisa
     * menunjuk stack lokal yang tidak punya sertifikat. [BuildConfig.DEBUG]
     * adalah konstanta compile-time — di varian rilis cabang ini dibuang
     * compiler, sehingga tidak ada cara menghidupkannya dari luar: tidak lewat
     * konfigurasi server, tidak lewat prefs, tidak lewat intent. Izin cleartext
     * yang menyertainya pun hanya ada di src/debug/AndroidManifest.xml, yang
     * tidak pernah ikut ke build rilis.
     */
    private fun normalizeServerUrl(raw: String): String {
        val url = raw.trim().trimEnd('/')
        if (BuildConfig.DEBUG && url.startsWith("http://")) return url
        if (url.startsWith("http://")) return "https://" + url.removePrefix("http://")
        if (!url.startsWith("https://")) return "https://$url"
        return url
    }

    private fun syncSetupButtons() {
        val hasUrl = etServerUrl.text.toString().trim().isNotEmpty()
        btnStartExam.isEnabled = hasUrl
        btnUpdateBundle.isEnabled = hasUrl

        val local = uiBundleManager.localVersion()
        if (local == null) {
            setBundleStatus(getString(R.string.bundle_status_missing))
        } else if (tvBundleStatus.text == getString(R.string.bundle_status_checking)) {
            setBundleStatus(getString(R.string.bundle_status_local, local.take(8)))
        }
    }

    /**
     * Pembaruan bundle atas permintaan pengguna, bukan otomatis tiap membuka
     * aplikasi. Pendekatan lama mengunduh ulang setiap kali versi lokal tidak
     * cocok dengan versi server, dan itu berulang tanpa henti begitu unduhan
     * menghasilkan bundle yang bukan versi terbaru — persis yang terjadi di
     * lapangan: mengunduh terus, versinya tidak pernah maju.
     */
    private fun checkAndUpdateBundle(baseUrl: String) {
        if (bundleDownloadActive) {
            Toast.makeText(this, "Pembaruan sedang berjalan, harap tunggu...", Toast.LENGTH_SHORT).show()
            return
        }
        prefs.edit().putString("server_url", baseUrl).apply()
        setBundleStatus("Memeriksa versi tampilan…")
        btnUpdateBundle.isEnabled = false

        kotlin.concurrent.thread(start = true, isDaemon = true, name = "BundleUpdateCheck") {
            var conn: java.net.HttpURLConnection? = null
            try {
                conn = (java.net.URL("$baseUrl/api/kiosk/config").openConnection() as java.net.HttpURLConnection).apply {
                    requestMethod = "GET"
                    connectTimeout = 8000
                    readTimeout = 8000
                    setRequestProperty("Accept", KioskProto.CONTENT_TYPE)
                    // Config TIDAK boleh dijawab dari cache: nomor versinya
                    // justru yang sedang kita tanyakan.
                    setRequestProperty("Cache-Control", "no-cache")
                }
                if (conn.responseCode != 200) {
                    runOnUiThread {
                        btnUpdateBundle.isEnabled = true
                        setBundleStatus("Gagal memeriksa versi (HTTP ${conn?.responseCode}).")
                    }
                    return@thread
                }

                val respBytes = conn.inputStream.use { it.readBytes() }
                val json = KioskProto.decode("KioskConfigResponse", respBytes)
                val info = json.optJSONObject("ui_bundle")
                val serverVersion = info?.optString("version") ?: ""
                if (serverVersion.isBlank()) {
                    runOnUiThread {
                        btnUpdateBundle.isEnabled = true
                        setBundleStatus("Tampilan belum tersedia di server. Hubungi pengawas.")
                    }
                    return@thread
                }

                val localVersion = uiBundleManager.localVersion()
                if (localVersion == serverVersion) {
                    runOnUiThread {
                        btnUpdateBundle.isEnabled = true
                        setBundleStatus("Tampilan v${serverVersion.take(8)} sudah terbaru.")
                        Toast.makeText(this, getString(R.string.toast_bundle_up_to_date), Toast.LENGTH_SHORT).show()
                    }
                    return@thread
                }

                val zipUrl = info?.optString("url")?.takeIf { it.isNotBlank() }
                    ?: "$baseUrl/ui-bundle/ui-bundle.zip"

                // Sidik jari zip resmi, datang lewat HTTPS di luar zip itu sendiri.
                // Dipin supaya side-load manual (offline) tetap punya pembanding.
                val serverSha = info?.optString("sha256")?.takeIf { it.isNotBlank() }
                if (serverSha == null) {
                    runOnUiThread {
                        btnUpdateBundle.isEnabled = true
                        setBundleStatus("Berkas belum dapat diverifikasi. Minta pengawas memperbarui server.")
                    }
                    return@thread
                }
                uiBundleManager.expectedZipSha = serverSha

                runOnUiThread {
                    bundleDownloadActive = true
                    setBundleStatus("Mengunduh tampilan v${serverVersion.take(8)}…")
                }
                uiBundleManager.downloadDirect(
                    zipUrl,
                    serverVersion,
                    serverSha,
                    onProgress = { done, total ->
                        runOnUiThread { setBundleStatus("Mengunduh tampilan… ${(done * 100 / total)}%") }
                    },
                    onDone = { ok, message ->
                        bundleDownloadActive = false
                        runOnUiThread {
                            btnUpdateBundle.isEnabled = true
                            val installed = uiBundleManager.localVersion()
                            when {
                                !ok -> setBundleStatus("Pembaruan gagal: $message")
                                // Unduhan berhasil tapi isinya versi lain =
                                // yang datang bukan berkas terbaru (mis. masih
                                // tertahan cache CDN). Katakan apa adanya.
                                installed != serverVersion ->
                                    setBundleStatus("Server memberi v${installed?.take(8)}, bukan v${serverVersion.take(8)}. Coba lagi sebentar.")
                                else -> {
                                    setBundleStatus("Tampilan v${serverVersion.take(8)} terpasang.")
                                    Toast.makeText(this, "Tampilan diperbarui.", Toast.LENGTH_SHORT).show()
                                }
                            }
                            syncSetupButtons()
                        }
                    }
                )
            } catch (e: Throwable) {
                Log.e("MainActivity", "Bundle update check gagal", e)
                runOnUiThread {
                    btnUpdateBundle.isEnabled = true
                    setBundleStatus("Gagal terhubung ke server.")
                }
            } finally {
                try { conn?.disconnect() } catch (_: Throwable) {}
            }
        }
    }

    fun fetchServerKioskConfig(serverUrl: String) {
        if (serverUrl.isBlank()) return
        val generation = kioskConfigGeneration.incrementAndGet()
        kotlin.concurrent.thread(start = true, isDaemon = true, name = "KioskConfigFetcher") {
            try {
                val baseUrl = normalizeServerUrl(serverUrl)
                // device_id dikirim supaya server bisa menjawab blocked SEBELUM
                // WebView dijalankan — itulah yang membuat halaman ujian benar-
                // benar tidak termuat, bukan sekadar ditolak setelah tampil.
                val configUrl = "$baseUrl/api/kiosk/config?device_id=" + Uri.encode(getOrCreateDeviceId())

                Log.d("MainActivity", "Fetching kiosk config from: $configUrl")
                val url = java.net.URL(configUrl)
                val connection = url.openConnection() as java.net.HttpURLConnection
                connection.requestMethod = "GET"
                connection.connectTimeout = 5000
                connection.readTimeout = 5000
                connection.setRequestProperty("Accept", KioskProto.CONTENT_TYPE)

                val responseCode = connection.responseCode
                // Header Date adalah satu-satunya sumber waktu tepercaya yang
                // dimiliki perangkat. Ia yang menutup trik memundurkan jam ke
                // tanggal yang kodenya terlanjur bocor.
                OfflineExitCode.rememberServerDay(this, serverDayFromHeader(connection.getHeaderField("Date")))
                if (responseCode == 200) {
                    val respBytes = connection.inputStream.use { it.readBytes() }
                    val configObj = KioskProto.decode("KioskConfigResponse", respBytes)
                    runOnUiThread {
                        if (generation == kioskConfigGeneration.get()) {
                            applyKioskConfig(configObj.toString(), baseUrl)
                        }
                    }
                    OfflineExitAudit.flush(this, baseUrl, getOrCreateDeviceId())
                } else {
                    Log.w("MainActivity", "Failed to fetch kiosk config, response code: $responseCode")
                    handleConfigFetchFailure(generation)
                }
                connection.disconnect()
            } catch (e: Throwable) {
                Log.e("MainActivity", "Error fetching kiosk config from $serverUrl", e)
                handleConfigFetchFailure(generation)
            }
        }
    }

    /**
     * Config fetch gagal → jangan diam dengan WebView kosong: toast + kembali
     * ke setup screen (retry = tombol "Mulai Ujian" / reload toolbar).
     */
    private fun handleConfigFetchFailure(generation: Int = kioskConfigGeneration.get()) {
        runOnUiThread {
            if (generation != kioskConfigGeneration.get()) return@runOnUiThread
            Toast.makeText(this, "Gagal memuat konfigurasi server. Periksa URL server.", Toast.LENGTH_LONG).show()
            if (examFlowRequested) {
                showSetupScreen()
            }
        }
    }

    fun applyKioskConfig(configJson: String, serverBaseUrl: String) {
        try {
            val json = org.json.JSONObject(configJson)

            // Perangkat terblokir: berhenti di sini. WebView tidak pernah
            // dijalankan, jadi halaman ujian benar-benar tidak termuat.
            val blocked = json.optJSONObject("blocked")
            if (blocked != null) {
                showDeviceBlockedScreen(
                    json.optString("school_name", ""),
                    blocked.optString("reason", "")
                )
                return
            }

            if (json.has("min_app_version")) {
                val v = json.optString("min_app_version", "1.0.0")
                if (v.isNotBlank()) prefs.edit().putString("kiosk_min_app_version", v).apply()
            }
            if (json.has("features")) {
                val features = json.optJSONObject("features")
                features?.let {
                    if (it.has("siren_enabled")) {
                        SirenAlarmManager.isSirenEnabled = it.optBoolean("siren_enabled", true)
                    }
                    if (it.has("siren_max_volume")) {
                        SirenAlarmManager.isSirenMaxVolume = it.optBoolean("siren_max_volume", true)
                    }
                    if (it.has("block_clipboard")) {
                        val blockClipboard = it.optBoolean("block_clipboard", true)
                        prefs.edit().putBoolean("kiosk_block_clipboard", blockClipboard).apply()
                        securityManager.setClipboardGuard(blockClipboard)
                    }
                    if (it.has("enforce_home_launcher")) {
                        prefs.edit()
                            .putBoolean("kiosk_enforce_home_launcher", it.optBoolean("enforce_home_launcher", true))
                            .apply()
                    }
                    if (it.has("root_detection_strictness")) {
                        val strictness = it.optString("root_detection_strictness", "warning")
                        if (strictness.isNotBlank()) prefs.edit().putString("kiosk_root_strictness", strictness).apply()
                    }
                    if (it.has("enforce_home_launcher")) {
                        prefs.edit()
                            .putBoolean("kiosk_enforce_home_launcher", it.optBoolean("enforce_home_launcher", true))
                            .apply()
                    }
                    if (it.has("overlay_guard_enabled")) {
                        prefs.edit()
                            .putBoolean("kiosk_overlay_guard_enabled", it.optBoolean("overlay_guard_enabled", true))
                            .apply()
                    }
                    if (it.has("enforce_dnd")) {
                        prefs.edit()
                            .putBoolean("kiosk_enforce_dnd", it.optBoolean("enforce_dnd", true))
                            .apply()
                    }
                }
            }

            // Toggle mati dikirim eksplisit oleh server, sehingga mematikannya
            // di admin benar-benar mencabut amplop dari perangkat — blok yang
            // hilang tidak bisa dibedakan dari respons server versi lama.
            val offlineExit = json.optJSONObject("offline_exit")
            if (offlineExit != null) {
                if (offlineExit.optBoolean("enabled", false)) {
                    OfflineExitCode.storeEnvelope(this, offlineExit.toString())
                } else {
                    OfflineExitCode.storeEnvelope(this, null)
                }
            }

            if (!SirenAlarmManager.isSirenEnabled) {
                SirenAlarmManager.stopSiren()
            }

            // Persist config to SharedPreferences for offline resilience
            prefs.edit()
                .putBoolean("kiosk_siren_enabled", SirenAlarmManager.isSirenEnabled)
                .putBoolean("kiosk_siren_max_volume", SirenAlarmManager.isSirenMaxVolume)
                .apply()

            serverPolicyResolved = true
            Log.d(
                "MainActivity",
                "Applied kiosk config: sirenEnabled=${SirenAlarmManager.isSirenEnabled}, " +
                    "sirenMaxVolume=${SirenAlarmManager.isSirenMaxVolume}, " +
                    "homeLauncher=${prefs.getBoolean("kiosk_enforce_home_launcher", true)}, " +
                    "overlayGuard=${prefs.getBoolean("kiosk_overlay_guard_enabled", true)}, " +
                    "enforceDnd=${prefs.getBoolean("kiosk_enforce_dnd", true)}"
            )

            // ---- Bundle UI ----
            // Memulai ujian TIDAK lagi mengunduh apa pun. Dulu setiap tekan
            // "Mulai Ujian" membandingkan versi lokal dengan versi server dan
            // mengunduh ulang bila beda — yang berulang tanpa henti kalau
            // berkas yang datang bukan versi terbaru, sekaligus menahan siswa
            // di layar tunggu tepat sebelum ujian. Pembaruan sekarang urusan
            // tombol "Update UI" di layar setup, dijalankan pengawas sebelum
            // ujian dimulai.
            val localBundleVersion = uiBundleManager.localVersion()
            if (localBundleVersion == null) {
                Toast.makeText(this, getString(R.string.toast_bundle_missing), Toast.LENGTH_LONG).show()
                showSetupScreen()
                return
            }

            val bundleInfo = json.optJSONObject("ui_bundle")
            // Pin sidik jari resmi setiap kali config dibaca: inilah satu-satunya
            // kesempatan perangkat mendapat pembanding tepercaya sebelum offline.
            bundleInfo?.optString("sha256")?.takeIf { it.isNotBlank() }?.let {
                uiBundleManager.expectedZipSha = it
            }
            val serverBundleVersion = bundleInfo?.optString("version") ?: ""
            if (serverBundleVersion.isNotBlank() && serverBundleVersion != localBundleVersion) {
                // Sekadar pemberitahuan; ujian tetap boleh jalan dengan bundle
                // yang ada supaya jaringan bermasalah tidak membatalkan ujian.
                setBundleStatus("Tampilan v${localBundleVersion.take(8)} tersimpan. Tersedia v${serverBundleVersion.take(8)}.")
            } else {
                setBundleStatus("Tampilan v${localBundleVersion.take(8)} sudah terbaru.")
            }

            continueExamAfterResolvedPolicies()
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error parsing kiosk config JSON", e)
        }
    }

    private fun setBundleStatus(text: String) {
        runOnUiThread {
            if (::tvBundleStatus.isInitialized) {
                tvBundleStatus.text = text
            }
        }
    }

    @JvmOverloads
    public fun showSetupScreen(afterKioskExit: Boolean = false) {
        runOnUiThread {
            try {
                activeBlockDialog?.dismiss()
                activeBlockDialog = null
                SirenAlarmManager.stopSiren()
                clearFloatingWindowGuardState()
                examFlowRequested = false
                bundleFlowStarted = false
                serverPolicyResolved = false
                overlayWaivedForCurrentSession = false
                dndWaivedForCurrentSession = false
                pendingBundleBaseUrl = null
                setupLayout.visibility = View.VISIBLE
                examContainer.visibility = View.GONE
                setSystemImeSuppressed(false)
                if (::inAppKeyboard.isInitialized) {
                    inAppKeyboard.visibility = View.GONE
                }
                webView.visibility = View.VISIBLE
                webView.loadUrl("about:blank")
            } catch (e: Throwable) {
                Log.e("MainActivity", "Error showing setup screen", e)
            }
            // Hanya sesudah kiosk benar-benar dilepas. Memanggilnya di setiap
            // layar setup akan menyuruh siswa membatalkan peran Home yang baru
            // saja mereka tetapkan untuk memulai ujian.
            if (afterKioskExit) promptRestoreHomeLauncher()
        }
    }

    /**
     * Sengaja tanpa flag "sudah pernah ditampilkan": syaratnya dievaluasi ulang
     * tiap kali dipanggil, sehingga prompt berhenti muncul dengan sendirinya
     * begitu launcher dikembalikan — tidak ada state yang bisa basi.
     */
    private fun promptRestoreHomeLauncher() {
        if (!prefs.getBoolean("kiosk_enforce_home_launcher", true)) return
        if (!HomeLauncherGuard.isHoldingHomeRole(this)) return
        if (isFinishing || isDestroyed) return
        if (restoreHomeDialog?.isShowing == true) return

        try {
            restoreHomeDialog = showInAppDialog(
                dialogBuilder()
                    .setTitle(R.string.restore_home_title)
                    .setMessage(R.string.restore_home_message)
                    .setCancelable(false)
                    .setPositiveButton(R.string.restore_home_open) { d, _ ->
                        d.dismiss()
                        if (!HomeLauncherGuard.openHomeSettings(this)) {
                            Toast.makeText(this, R.string.restore_home_manual, Toast.LENGTH_LONG).show()
                        }
                    }
                    .setNegativeButton(R.string.restore_home_later) { d, _ -> d.dismiss() }
            )
        } catch (e: Throwable) {
            Log.e("MainActivity", "Gagal menampilkan prompt pemulihan launcher", e)
        }
    }

    private fun continueExamFlowAfterImport() {
        val savedUrl = prefs.getString("server_url", "") ?: ""
        if (savedUrl.isNullOrBlank()) {
            Toast.makeText(this, "Tampilan terpasang. Isi alamat server, lalu pilih Masuk ke ujian.", Toast.LENGTH_LONG).show()
            return
        }
        startExamAndLockKiosk(savedUrl)
    }

    override fun onNewIntent(intent: Intent?) {
        super.onNewIntent(intent)
        setIntent(intent)
        // Tidak ada lagi impor bundle dari intent luar: lihat catatan di
        // AndroidManifest.xml. Bundle hanya masuk lewat tombol Impor (pilihan
        // sadar operator) atau unduhan terverifikasi dari server.
    }


    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView() {
        try {
            // Bundle UI di-load dari origin lokal (appassets.androidplatform.net),
            // sementara fetch API pergi ke server: tanpa cookie third-party,
            // Cookie sesi (ci_session; SameSite=None) tidak pernah tersimpan →
            // semua request API terautentikasi gagal 401 setelah login sukses.
            CookieManager.getInstance().apply {
                setAcceptCookie(true)
                setAcceptThirdPartyCookies(webView, true)
            }

            val settings: WebSettings = webView.settings
            settings.javaScriptEnabled = true
            settings.domStorageEnabled = true
            settings.setSupportMultipleWindows(false)
            settings.javaScriptCanOpenWindowsAutomatically = false
            settings.textZoom = currentFontZoom
            applyWebViewTheme(webView)

            webView.webChromeClient = buildKioskWebChromeClient()
            webView.addJavascriptInterface(CommsBridge(this), "CommsBridge")

            webView.webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                    // Return true = block navigation to non-allowed hosts inside the kiosk.
                    val url = request?.url?.toString() ?: return false
                    return !isAllowedUrl(url)
                }

                override fun shouldInterceptRequest(view: WebView?, request: WebResourceRequest?): WebResourceResponse? {
                    val url = request?.url?.toString() ?: return null
                    if (!isAllowedUrl(url)) {
                        // Hard-block all cross-host subresources (scripts, iframes, images, exfil).
                        return WebResourceResponse("text/plain", "utf-8", ByteArrayInputStream("blocked".toByteArray()))
                    }
                    return null
                }

                override fun onPageCommitVisible(view: WebView?, url: String?) {
                    super.onPageCommitVisible(view, url)
                    if (isSystemImeSuppressed()) injectInAppKeyboardHook(view)
                }

                override fun onPageFinished(view: WebView?, url: String?) {
                    super.onPageFinished(view, url)
                    if (isSystemImeSuppressed()) injectInAppKeyboardHook(view)
                }
            }
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error setting up webView", e)
        }
    }

    private fun isAllowedUrl(url: String): Boolean {
        if (url == "about:blank") return true
        if (url.startsWith("about:") || url.startsWith("data:")) return false
        val host = try { Uri.parse(url).host } catch (e: Throwable) { null } ?: return false
        val allowed = allowedHost ?: return false
        return host == allowed || host.endsWith(".$allowed")
    }

    private fun registerStatusReceivers() {
        try {
            batteryReceiver = object : BroadcastReceiver() {
                override fun onReceive(context: Context?, intent: Intent?) {
                    intent?.let {
                        val level = it.getIntExtra(BatteryManager.EXTRA_LEVEL, -1)
                        val scale = it.getIntExtra(BatteryManager.EXTRA_SCALE, -1)
                        val pct = if (level != -1 && scale != -1) (level * 100 / scale.toFloat()).toInt() else 0
                        val isCharging = it.getIntExtra(BatteryManager.EXTRA_STATUS, -1) == BatteryManager.BATTERY_STATUS_CHARGING
                        tvBatteryStatus.text = "$pct%"
                        tvBatteryStatus.contentDescription = getString(R.string.battery_accessibility, pct)
                    }
                }
            }

            if (Build.VERSION.SDK_INT >= 33) {
                registerReceiver(batteryReceiver, IntentFilter(Intent.ACTION_BATTERY_CHANGED), Context.RECEIVER_NOT_EXPORTED)
            } else {
                registerReceiver(batteryReceiver, IntentFilter(Intent.ACTION_BATTERY_CHANGED))
            }
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error registering battery receiver", e)
        }

        updateNetworkStatus()
    }

    @Suppress("DEPRECATION")
    private fun updateNetworkStatus() {
        try {
            val cm = getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager
            if (cm != null) {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
                    val activeNetwork = cm.activeNetwork
                    val caps = cm.getNetworkCapabilities(activeNetwork)
                    if (caps != null) {
                        if (caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI)) {
                            tvNetworkStatus.text = "WiFi"
                        } else if (caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR)) {
                            tvNetworkStatus.text = "Seluler"
                        } else {
                            tvNetworkStatus.text = "Terhubung"
                        }
                    } else {
                        tvNetworkStatus.text = "Offline"
                    }
                } else {
                    @Suppress("DEPRECATION")
                    val networkInfo = cm.activeNetworkInfo
                    if (networkInfo != null && networkInfo.isConnected) {
                        tvNetworkStatus.text = networkInfo.typeName
                    } else {
                        tvNetworkStatus.text = "Offline"
                    }
                }
            } else {
                tvNetworkStatus.text = "--"
            }
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error updating network status", e)
            tvNetworkStatus.text = "--"
        }
        tvNetworkStatus.contentDescription = getString(R.string.network_accessibility, tvNetworkStatus.text)
    }

    private fun unregisterStatusReceivers() {
        batteryReceiver?.let {
            try { unregisterReceiver(it) } catch (e: Throwable) {}
        }
    }

    private fun isKioskLocked(): Boolean =
        ::kioskManager.isInitialized && kioskManager.isSessionActive

    /**
     * Satu-satunya tempat back ditangani. Dipanggil dari tiga jalur karena back
     * bisa sampai lewat rute berbeda tergantung versi Android dan mode navigasi:
     * dispatchKeyEvent (tombol mentah) dan OnBackPressedDispatcher (androidx,
     * termasuk gesture). Debounce di SirenAlarmManager menjaga bunyinya sekali.
     */
    private fun handleBackAttempt() {
        if (isKioskLocked()) {
            // Tombol back memang diblokir lock task: ini percobaan keluar yang
            // gagal, bukan pelolosan. Cukup "titung" pendek + toast.
            SirenAlarmManager.playWarningBeep(this)
            notifyExitAttempt("BACK_BUTTON")
            Toast.makeText(this, getString(R.string.toast_kiosk_locked_warning), Toast.LENGTH_SHORT).show()
            return
        }
        if (::setupLayout.isInitialized && setupLayout.visibility == View.VISIBLE) {
            finish()
            return
        }
        if (::webView.isInitialized && webView.canGoBack()) {
            webView.goBack()
        }
    }

    /**
     * Rute paling awal: cegat tombol volume fisik (agar alarm/suara kiosk tidak
     * dapat diturunkan atau dibisukan) serta tombol back mentah sebelum WebView
     * atau dispatcher mana pun sempat menelannya.
     */
    override fun dispatchKeyEvent(event: android.view.KeyEvent): Boolean {
        if (SirenAudioPolicy.shouldInterceptVolumeKey(
                isKioskActive = isKioskLocked(),
                isSoundActive = SirenAlarmManager.isAnyAudioActive,
                keyCode = event.keyCode
            )
        ) {
            if (event.action == android.view.KeyEvent.ACTION_DOWN) {
                val now = SystemClock.elapsedRealtime()
                if (now - lastVolumeLockToastAtMs >= 2500L) {
                    lastVolumeLockToastAtMs = now
                    Toast.makeText(this, getString(R.string.toast_volume_locked), Toast.LENGTH_SHORT).show()
                }
            }
            return true
        }
        if (event.keyCode == android.view.KeyEvent.KEYCODE_BACK &&
            event.action == android.view.KeyEvent.ACTION_UP &&
            isKioskLocked()
        ) {
            handleBackAttempt()
            return true
        }
        return super.dispatchKeyEvent(event)
    }

    /**
     * Menolak sentuhan ketika ada floating window / overlay asing yang menutupi
     * sebagian atau seluruh layar ujian (API 28-36, melengkapi HIDE_OVERLAY_WINDOWS).
     */
    override fun dispatchTouchEvent(ev: MotionEvent): Boolean {
        if (isKioskLocked() && FloatingWindowGuard.isTouchObscured(ev.flags)) {
            isTouchObscuredBlocked = true
            syncFloatingWindowShield()
            SirenAlarmManager.playWarningBeep(this)
            val now = SystemClock.elapsedRealtime()
            if (now - lastObscuredAlertAtMs >= 2000L) {
                lastObscuredAlertAtMs = now
                if (::securityManager.isInitialized) {
                    securityManager.reportSecurityAlert("FLOATING_WINDOW_OBSCURED", "touch_obscured")
                }
                Toast.makeText(this, getString(R.string.toast_floating_window_blocked), Toast.LENGTH_SHORT).show()
            }
            return true
        }
        return super.dispatchTouchEvent(ev)
    }

    /**
     * Android 10+ (multi-resume) mengizinkan floating window / pop-up view OEM
     * mengambil fokus tanpa selalu memanggil onPause(). Hilangnya window focus
     * ketika TIDAK ada in-app modal milik kita yang aktif langsung menutup layar
     * ujian, membunyikan peringatan, dan eskalasi ke reclaim + sirene.
     */
    override fun onWindowFocusChanged(hasFocus: Boolean) {
        super.onWindowFocusChanged(hasFocus)
        if (!isKioskLocked()) {
            isForeignFocusLost = false
            floatingGuardHandler.removeCallbacks(focusWatchRunnable)
            return
        }

        val now = SystemClock.elapsedRealtime()
        val action = FloatingWindowGuard.evaluateFocusLoss(
            isSessionActive = true,
            isLockRequestPending = kioskManager.state == KioskManager.State.LOCK_REQUESTED,
            hasActiveInAppModal = inAppModalTracker.hasActiveModal(now),
            hasFocus = hasFocus
        )

        if (hasFocus) {
            isForeignFocusLost = false
            focusLossReportedForIncident = false
            floatingGuardHandler.removeCallbacks(focusWatchRunnable)
            evaluateWindowGeometry(reportIfBlocked = false)
            if (!isFreeformOrSplitBlocked && !isTouchObscuredBlocked) {
                SirenAlarmManager.stopSiren()
            }
            syncFloatingWindowShield()
            return
        }

        if (action == FloatingWindowGuard.FocusLossAction.SHIELD_AND_WARN) {
            isForeignFocusLost = true
            focusLostSinceMs = now
            focusLossReportedForIncident = false
            syncFloatingWindowShield()
            SirenAlarmManager.playWarningBeep(this)
            floatingGuardHandler.removeCallbacks(focusWatchRunnable)
            floatingGuardHandler.postDelayed(focusWatchRunnable, 500L)
        }
    }

    private fun reclaimFocusFromForeignWindow() {
        if (!focusLossReportedForIncident) {
            focusLossReportedForIncident = true
            if (::securityManager.isInitialized) {
                securityManager.reportSecurityAlert("FLOATING_WINDOW_DETECTED", "window_focus_stolen")
            }
        }
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) {
            try {
                @Suppress("DEPRECATION")
                sendBroadcast(Intent(Intent.ACTION_CLOSE_SYSTEM_DIALOGS))
            } catch (_: Throwable) {}
        }
        try {
            KioskOverlay.show(this)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Gagal menampilkan overlay saat reclaim floating window", e)
        }
        try {
            val intent = Intent(this, MainActivity::class.java).apply {
                addFlags(Intent.FLAG_ACTIVITY_REORDER_TO_FRONT or Intent.FLAG_ACTIVITY_SINGLE_TOP)
            }
            startActivity(intent)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Gagal menarik MainActivity ke depan", e)
        }
        if (::kioskManager.isInitialized) {
            kioskManager.ensureLockTask()
        }
    }

    private fun evaluateWindowGeometry(reportIfBlocked: Boolean) {
        if (!isKioskLocked()) {
            isFreeformOrSplitBlocked = false
            syncFloatingWindowShield()
            return
        }
        val bounds = FloatingWindowGuard.readWindowAndScreenBounds(this)
        val shrunkToFloating = FloatingWindowGuard.isWindowShrunkToFloating(
            windowWidthPx = bounds.windowWidth,
            windowHeightPx = bounds.windowHeight,
            screenWidthPx = bounds.screenWidth,
            screenHeightPx = bounds.screenHeight
        )
        val blocked = isInMultiWindowMode || isInPictureInPictureMode || shrunkToFloating
        isFreeformOrSplitBlocked = blocked
        syncFloatingWindowShield()
        if (blocked && reportIfBlocked) {
            SirenAlarmManager.playWarningBeep(this)
            val now = SystemClock.elapsedRealtime()
            if (now - lastGeometryAlertAtMs >= 2000L) {
                lastGeometryAlertAtMs = now
                val reason = when {
                    isInPictureInPictureMode -> "picture_in_picture"
                    isInMultiWindowMode -> "multi_window"
                    else -> "freeform_window_bounds"
                }
                val alertType = if (isInMultiWindowMode || isInPictureInPictureMode) {
                    "SPLIT_SCREEN_DETECTED"
                } else {
                    "FLOATING_WINDOW_DETECTED"
                }
                if (::securityManager.isInitialized) {
                    securityManager.reportSecurityAlert(alertType, reason)
                }
            }
        }
    }

    private fun syncFloatingWindowShield() {
        if (!::floatingWindowShield.isInitialized) return
        val show = FloatingWindowGuard.shouldShowBlockingShield(
            isSessionActive = isKioskLocked(),
            isMultiWindow = isInMultiWindowMode,
            isPictureInPicture = isInPictureInPictureMode,
            isFreeformBounds = isFreeformOrSplitBlocked,
            isForeignFocusLost = isForeignFocusLost,
            isTouchObscuredBlocked = isTouchObscuredBlocked
        )
        floatingWindowShield.visibility = if (show) View.VISIBLE else View.GONE
        if (show) {
            if (::inAppKeyboard.isInitialized) {
                inAppKeyboard.visibility = View.GONE
            }
            floatingWindowShield.bringToFront()
        }
    }

    private fun setupExamInAppKeyboard() {
        if (!::inAppKeyboard.isInitialized) return
        inAppKeyboard.applyTheme(isDarkMode)
        inAppKeyboard.keyListener = object : InAppKeyboardView.KeyListener {
            override fun onInsertText(text: String) {
                getSafeWebView()?.evaluateJavascript(KioskKeyboardLayout.buildInsertTextScript(text), null)
            }

            override fun onBackspace() {
                getSafeWebView()?.evaluateJavascript(KioskKeyboardLayout.buildBackspaceScript(), null)
            }

            override fun onEnter() {
                getSafeWebView()?.evaluateJavascript(KioskKeyboardLayout.buildEnterScript(), null)
            }

            override fun onHideRequested() {
                inAppKeyboard.visibility = View.GONE
            }
        }
    }

    fun setExamInAppKeyboardVisible(visible: Boolean, inputType: String = "text") {
        if (!::inAppKeyboard.isInitialized) return
        if (!visible || !::examContainer.isInitialized || examContainer.visibility != View.VISIBLE) {
            inAppKeyboard.visibility = View.GONE
            return
        }
        setSystemImeSuppressed(true)
        inAppKeyboard.setInputTypeHint(inputType)
        inAppKeyboard.visibility = View.VISIBLE
    }

    private fun isSystemImeSuppressed(): Boolean =
        isKioskLocked() || (::examContainer.isInitialized && examContainer.visibility == View.VISIBLE)

    private fun setSystemImeSuppressed(suppressed: Boolean) {
        (getSafeWebView() as? KioskWebView)?.suppressSystemIme = suppressed
        try {
            window.setSoftInputMode(
                if (suppressed) {
                    WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_HIDDEN
                } else {
                    WindowManager.LayoutParams.SOFT_INPUT_STATE_UNSPECIFIED or
                        WindowManager.LayoutParams.SOFT_INPUT_ADJUST_RESIZE
                }
            )
        } catch (_: Throwable) {}
        if (suppressed) {
            hideSystemIme()
        }
    }

    private fun injectInAppKeyboardHook(target: WebView?) {
        val view = target ?: return
        try {
            view.evaluateJavascript(KioskKeyboardLayout.buildWebViewFocusHookScript(), null)
        } catch (e: Throwable) {
            Log.w("MainActivity", "Gagal memasang hook in-app keyboard di WebView", e)
        }
    }

    private fun hideSystemIme() {
        try {
            WindowCompat.getInsetsController(window, window.decorView).hide(WindowInsetsCompat.Type.ime())
        } catch (_: Throwable) {}
        try {
            val imm = getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
            val token = currentFocus?.windowToken ?: window?.decorView?.windowToken
            if (token != null) {
                imm?.hideSoftInputFromWindow(token, 0)
            }
        } catch (_: Throwable) {}
    }

    private fun clearFloatingWindowGuardState() {
        floatingGuardHandler.removeCallbacks(focusWatchRunnable)
        isForeignFocusLost = false
        isTouchObscuredBlocked = false
        isFreeformOrSplitBlocked = false
        focusLossReportedForIncident = false
        inAppModalTracker.clear()
        if (::floatingWindowShield.isInitialized) {
            floatingWindowShield.visibility = View.GONE
        }
    }


    override fun onMultiWindowModeChanged(isInMultiWindowMode: Boolean) {
        super.onMultiWindowModeChanged(isInMultiWindowMode)
        if (::kioskManager.isInitialized && kioskManager.isSessionActive) {
            evaluateWindowGeometry(reportIfBlocked = false)
            if (isInMultiWindowMode) {
                SirenAlarmManager.playWarningBeep(this)
                if (::securityManager.isInitialized) {
                    securityManager.handleMultiWindow(isInMultiWindowMode = true, isInPictureInPictureMode = isInPictureInPictureMode)
                } else if (::webView.isInitialized) {
                    CommsBridge.sendEventToJS(webView, "security_alert", "{\"type\": \"SPLIT_SCREEN_DETECTED\"}")
                }
            }
        }
    }

    @Suppress("DEPRECATION")
    override fun onPictureInPictureModeChanged(isInPictureInPictureMode: Boolean) {
        super.onPictureInPictureModeChanged(isInPictureInPictureMode)
        if (::kioskManager.isInitialized && kioskManager.isSessionActive) {
            evaluateWindowGeometry(reportIfBlocked = false)
            if (isInPictureInPictureMode) {
                SirenAlarmManager.playWarningBeep(this)
                if (::securityManager.isInitialized) {
                    securityManager.handleMultiWindow(isInMultiWindowMode = false, isInPictureInPictureMode = true)
                } else if (::webView.isInitialized) {
                    CommsBridge.sendEventToJS(webView, "security_alert", "{\"type\": \"SPLIT_SCREEN_DETECTED\"}")
                }
            }
        }
    }

    override fun onResume() {
        super.onResume()
        KioskGuardService.isMainActivityVisible = true
        registerStatusReceivers()

        // Siswa baru saja kembali ke layar ujian — entah ditarik penutup layar
        // atau kembali sendiri. Kalau pin sudah lepas, DI SINILAH satu-satunya
        // kesempatan memasangnya lagi: `startLockTask()` menuntut activity yang
        // sedang di depan. Tanpa ini, layar ujian kembali tapi perangkatnya
        // tetap terbuka — shade dan Recents hidup, dan aplikasinya bisa
        // di-swipe mati dari Recents.
        //
        // Di-post supaya transaksi resume selesai lebih dulu; dipanggil
        // langsung di dalam onResume, activity belum benar-benar dianggap
        // berada di depan.
        if (::kioskManager.isInitialized) {
            window.decorView.post {
                try {
                    kioskManager.ensureLockTask()
                } catch (e: Throwable) {
                    Log.e("MainActivity", "Gagal memasang ulang lock task", e)
                }
                // Alasan yang sama persis dengan pin di atas: siswa yang sempat
                // menjangkau quick settings bisa mematikan DND di tengah ujian.
                // Sekali dipasang saat start tidak cukup.
                if (::securityManager.isInitialized && kioskManager.isSessionActive) {
                    try {
                        securityManager.reassertDnd()
                    } catch (e: Throwable) {
                        Log.e("MainActivity", "Gagal menegaskan ulang DND", e)
                    }
                    FloatingWindowGuard.applyWindowOverlayProtection(window, hideOverlays = true)
                    setSystemImeSuppressed(true)
                    evaluateWindowGeometry(reportIfBlocked = true)
                }
            }
        }
    }

    override fun onPause() {
        super.onPause()
        KioskGuardService.isMainActivityVisible = false
        unregisterStatusReceivers()
        if (::kioskManager.isInitialized && kioskManager.isSessionActive) {
            // Sekadar ter-pause belum tentu lolos: dialog sistem, notification
            // shade, dan animasi lock task juga memicu onPause. Bunyikan beep
            // saja; KioskGuardService yang memutuskan kapan ini jadi sirene.
            SirenAlarmManager.playWarningBeep(this)
            if (::webView.isInitialized) {
                CommsBridge.sendEventToJS(webView, "exit_attempt", "{}")
            }
        }
    }

    override fun onDestroy() {
        try {
            clearFloatingWindowGuardState()
            activeBlockDialog?.dismiss()
            activeBlockDialog = null
            // Bersihkan sebelum super.onDestroy(); sesudah itu Activity tidak lagi
            // aman dipakai untuk stopLockTask atau transisi UI.
            if (::kioskManager.isInitialized && kioskManager.state != KioskManager.State.INACTIVE) {
                kioskManager.stopKiosk()
            }
        } catch (e: Throwable) {
            Log.e("MainActivity", "Error stopping kiosk in onDestroy", e)
        }
        super.onDestroy()
    }
}
