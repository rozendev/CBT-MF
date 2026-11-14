package id.sch.cbt.kiosk.security

import org.json.JSONObject

/**
 * Pembentuk payload JSON untuk POST /api/kiosk/verify-exit (A7).
 * Menyertakan app_secret dari BuildConfig.KIOSK_APP_SECRET hanya jika disetel saat build APK.
 */
object ExitVerifyRequest {

    @JvmStatic
    fun buildPayload(password: String, deviceId: String, appSecret: String): String {
        val body = JSONObject()
        body.put("password", password)
        body.put("device_id", deviceId)
        if (appSecret.isNotEmpty()) {
            body.put("app_secret", appSecret)
        }
        return body.toString()
    }
}
