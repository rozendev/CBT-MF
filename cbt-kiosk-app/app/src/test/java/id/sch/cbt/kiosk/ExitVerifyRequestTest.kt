package id.sch.cbt.kiosk

import id.sch.cbt.kiosk.security.ExitVerifyRequest
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Test

class ExitVerifyRequestTest {

    @Test
    fun `payload menyertakan app_secret jika dikonfigurasi dan men-escape karakter khusus`() {
        val raw = ExitVerifyRequest.buildPayload(
            password = "ra\"hasia\\unik\n123",
            deviceId = "dev-abc_1",
            appSecret = "sec-987\"xyz",
        )
        val parsed = JSONObject(raw)
        assertEquals("ra\"hasia\\unik\n123", parsed.getString("password"))
        assertEquals("dev-abc_1", parsed.getString("device_id"))
        assertEquals("sec-987\"xyz", parsed.getString("app_secret"))
    }

    @Test
    fun `payload menghilangkan app_secret bila BuildConfig kosong`() {
        val raw = ExitVerifyRequest.buildPayload(
            password = "pin-pengawas",
            deviceId = "dev-2",
            appSecret = "",
        )
        val parsed = JSONObject(raw)
        assertEquals("pin-pengawas", parsed.getString("password"))
        assertEquals("dev-2", parsed.getString("device_id"))
        assertFalse(parsed.has("app_secret"))
    }
}
