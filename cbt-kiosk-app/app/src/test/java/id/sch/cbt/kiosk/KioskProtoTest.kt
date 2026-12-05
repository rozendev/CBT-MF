package id.sch.cbt.kiosk

import id.sch.cbt.kiosk.net.KioskProto
import id.sch.cbt.kiosk.net.ProtobufWire
import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class KioskProtoTest {

    @Test
    fun `heartbeat request roundtrip preserves typed and extra fields`() {
        val src = JSONObject()
            .put("token", "0123456789abcdef0123456789abcdef")
            .put("device_id", "dev-01_xyz")
            .put("battery_level", 87)
            .put("is_charging", true)
            .put("network_type", "wifi")
            .put("app_version", "2.1.0")
            .put("overlay_guard", true)
            .put("screen_pinned", false)
            .put("dnd_status", "on")

        val bytes = KioskProto.encode("KioskHeartbeatRequest", src)
        val decoded = KioskProto.decode("KioskHeartbeatRequest", bytes)

        assertEquals("0123456789abcdef0123456789abcdef", decoded.getString("token"))
        assertEquals("dev-01_xyz", decoded.getString("device_id"))
        assertEquals(87L, decoded.getLong("battery_level"))
        assertTrue(decoded.getBoolean("is_charging"))
        assertEquals("wifi", decoded.getString("network_type"))
        assertEquals("2.1.0", decoded.getString("app_version"))
        assertTrue(decoded.getBoolean("overlay_guard"))
        assertFalse(decoded.getBoolean("screen_pinned"))
        assertEquals("on", decoded.getString("dnd_status"))
    }

    @Test
    fun `config response decodes nested features, ui_bundle, and offline_exit`() {
        val src = JSONObject()
            .put("school_name", "SMAN 1 Nusantara")
            .put("min_app_version", "2.0.0")
            .put("heartbeat_interval_ms", 5000)
            .put("server_time", 1770000000L)
            .put(
                "features",
                JSONObject()
                    .put("siren_enabled", true)
                    .put("enforce_dnd", false),
            )
            .put(
                "ui_bundle",
                JSONObject()
                    .put("version", "abc12345")
                    .put("sha256", "deadbeef"),
            )
            .put(
                "offline_exit",
                JSONObject()
                    .put("enabled", true)
                    .put("iterations", 120000)
                    .put("days", JSONArray().put(JSONObject().put("day", "2026-12-05"))),
            )

        val bytes = KioskProto.encode("KioskConfigResponse", src)
        val decoded = KioskProto.decode("KioskConfigResponse", bytes)

        assertEquals("SMAN 1 Nusantara", decoded.getString("school_name"))
        assertEquals("2.0.0", decoded.getString("min_app_version"))
        assertEquals(5000L, decoded.getLong("heartbeat_interval_ms"))
        assertEquals(1770000000L, decoded.getLong("server_time"))
        assertTrue(decoded.getJSONObject("features").getBoolean("siren_enabled"))
        assertFalse(decoded.getJSONObject("features").getBoolean("enforce_dnd"))
        assertEquals("deadbeef", decoded.getJSONObject("ui_bundle").getString("sha256"))
        assertEquals(120000L, decoded.getJSONObject("offline_exit").getLong("iterations"))
        assertEquals(
            "2026-12-05",
            decoded.getJSONObject("offline_exit").getJSONArray("days").getJSONObject(0).getString("day"),
        )
    }

    @Test
    fun `varint handles negative 64-bit numbers and large timestamps`() {
        val samples = longArrayOf(0L, 1L, 127L, 128L, -1L, -42L, 1796515200123L, Long.MAX_VALUE, Long.MIN_VALUE)
        for (v in samples) {
            val out = java.io.ByteArrayOutputStream()
            ProtobufWire.writeVarint(out, v)
            val bytes = out.toByteArray()
            val pos = intArrayOf(0)
            assertEquals(v, ProtobufWire.readVarint(bytes, pos, bytes.size))
            assertEquals(bytes.size, pos[0])
        }
    }
}
