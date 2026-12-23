package id.sch.cbt.kiosk.security

import id.sch.cbt.kiosk.net.KioskProto
import org.json.JSONObject

/**
 * Pembentuk payload untuk POST /api/kiosk/verify-exit (A7).
 * Menyertakan app_secret dari BuildConfig.KIOSK_APP_SECRET hanya jika disetel saat build APK.
 */
object ExitVerifyRequest {

    @JvmStatic
    fun buildObject(password: String, deviceId: String, appSecret: String): JSONObject {
        val body = JSONObject()
        body.put("password", password)
        body.put("pin", password)
        body.put("device_id", deviceId)
        if (appSecret.isNotEmpty()) {
            body.put("app_secret", appSecret)
        }
        return body
    }

    @JvmStatic
    fun buildProtoBytes(password: String, deviceId: String, appSecret: String): ByteArray {
        return KioskProto.encode("KioskVerifyExitRequest", buildObject(password, deviceId, appSecret))
    }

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
