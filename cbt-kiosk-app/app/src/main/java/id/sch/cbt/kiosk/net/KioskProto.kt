package id.sch.cbt.kiosk.net

import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.nio.charset.StandardCharsets

/**
 * Typed Protobuf v3 schema encoder/decoder for CBT Kiosk APK HTTP endpoints.
 *
 * Field numbers stay in 1:1 lockstep with `proto/cbt/kiosk.proto`,
 * `src/app/Libraries/Protobuf/ProtoSchema.php`, and `src/public/assets/cbt-proto.js`.
 */
object KioskProto {

    const val CONTENT_TYPE = "application/x-protobuf"

    private enum class FieldType { STRING, INT, BOOL, DOUBLE }
    private data class FieldDef(val number: Int, val type: FieldType)
    private data class SchemaDef(val extraField: Int, val fields: Map<String, FieldDef>) {
        val byNumber: Map<Int, Pair<String, FieldType>> =
            fields.entries.associate { (name, def) -> def.number to Pair(name, def.type) }
    }

    private val schemas: Map<String, SchemaDef> = mapOf(
        "ErrorResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "status" to FieldDef(1, FieldType.STRING),
                "message" to FieldDef(2, FieldType.STRING),
                "code" to FieldDef(3, FieldType.STRING),
                "error" to FieldDef(4, FieldType.STRING),
                "ok" to FieldDef(5, FieldType.BOOL),
                "retry_after" to FieldDef(6, FieldType.INT),
                "redirect" to FieldDef(7, FieldType.STRING),
                "csrf_hash" to FieldDef(8, FieldType.STRING),
                "access_request_token" to FieldDef(9, FieldType.STRING),
            ),
        ),
        "KioskHeartbeatRequest" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "device_id" to FieldDef(1, FieldType.STRING),
                "kiosk_mode" to FieldDef(2, FieldType.STRING),
                "is_lock_task" to FieldDef(3, FieldType.BOOL),
                "battery_level" to FieldDef(4, FieldType.INT),
                "is_charging" to FieldDef(5, FieldType.BOOL),
                "network_type" to FieldDef(6, FieldType.STRING),
                "app_version" to FieldDef(7, FieldType.STRING),
                "android_version" to FieldDef(8, FieldType.STRING),
                "device_model" to FieldDef(9, FieldType.STRING),
                "dnd_status" to FieldDef(10, FieldType.STRING),
                "audio_muted" to FieldDef(11, FieldType.BOOL),
                "floating_detected" to FieldDef(12, FieldType.BOOL),
                "attempt_id" to FieldDef(13, FieldType.INT),
                "test_id" to FieldDef(14, FieldType.INT),
                "current_url" to FieldDef(16, FieldType.STRING),
                "screen_pinned" to FieldDef(17, FieldType.BOOL),
                "session_id" to FieldDef(18, FieldType.STRING),
                "user_name" to FieldDef(19, FieldType.STRING),
                "user_id" to FieldDef(20, FieldType.INT),
                "volume_media" to FieldDef(21, FieldType.INT),
                "headset_connected" to FieldDef(22, FieldType.BOOL),
            ),
        ),
        "KioskHeartbeatResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "ok" to FieldDef(1, FieldType.BOOL),
                "status" to FieldDef(2, FieldType.STRING),
                "command" to FieldDef(3, FieldType.STRING),
                "message" to FieldDef(4, FieldType.STRING),
                "server_time" to FieldDef(5, FieldType.INT),
                "server_day" to FieldDef(6, FieldType.INT),
                "device_blocked" to FieldDef(7, FieldType.BOOL),
                "force_exit" to FieldDef(8, FieldType.BOOL),
                "next_interval_ms" to FieldDef(9, FieldType.INT),
            ),
        ),
        "KioskConfigResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "status" to FieldDef(1, FieldType.STRING),
                "ok" to FieldDef(2, FieldType.BOOL),
                "message" to FieldDef(3, FieldType.STRING),
                "app_name" to FieldDef(4, FieldType.STRING),
                "min_app_version" to FieldDef(5, FieldType.STRING),
                "latest_app_version" to FieldDef(6, FieldType.STRING),
                "ui_bundle_url" to FieldDef(7, FieldType.STRING),
                "ui_bundle_sha256" to FieldDef(8, FieldType.STRING),
                "require_lock_task" to FieldDef(9, FieldType.BOOL),
                "enforce_dnd" to FieldDef(10, FieldType.BOOL),
                "allow_exit_pin" to FieldDef(11, FieldType.BOOL),
                "device_blocked" to FieldDef(12, FieldType.BOOL),
                "block_reason" to FieldDef(13, FieldType.STRING),
                "server_time" to FieldDef(14, FieldType.INT),
                "heartbeat_interval_ms" to FieldDef(16, FieldType.INT),
            ),
        ),
        "KioskVerifyExitRequest" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "pin" to FieldDef(1, FieldType.STRING),
                "code" to FieldDef(2, FieldType.STRING),
                "device_id" to FieldDef(3, FieldType.STRING),
                "token" to FieldDef(4, FieldType.STRING),
                "timestamp" to FieldDef(5, FieldType.INT),
                "signature" to FieldDef(6, FieldType.STRING),
            ),
        ),
        "KioskVerifyExitResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "ok" to FieldDef(1, FieldType.BOOL),
                "valid" to FieldDef(2, FieldType.BOOL),
                "status" to FieldDef(3, FieldType.STRING),
                "message" to FieldDef(4, FieldType.STRING),
            ),
        ),
        "KioskCanExitRequest" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "device_id" to FieldDef(1, FieldType.STRING),
                "exit_token" to FieldDef(2, FieldType.STRING),
            ),
        ),
        "KioskCanExitResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "ok" to FieldDef(1, FieldType.BOOL),
                "can_exit" to FieldDef(2, FieldType.BOOL),
                "allowed" to FieldDef(3, FieldType.BOOL),
                "status" to FieldDef(4, FieldType.STRING),
                "message" to FieldDef(5, FieldType.STRING),
                "reason" to FieldDef(6, FieldType.STRING),
            ),
        ),
        "KioskOfflineExitLogRequest" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "device_id" to FieldDef(1, FieldType.STRING),
                "code_used" to FieldDef(2, FieldType.STRING),
                "exited_at" to FieldDef(3, FieldType.INT),
                "reason" to FieldDef(4, FieldType.STRING),
                "app_version" to FieldDef(5, FieldType.STRING),
            ),
        ),
        "KioskOfflineExitLogResponse" to SchemaDef(
            extraField = 15,
            fields = mapOf(
                "ok" to FieldDef(1, FieldType.BOOL),
                "status" to FieldDef(2, FieldType.STRING),
                "message" to FieldDef(3, FieldType.STRING),
            ),
        ),
    )

    fun encode(schemaName: String, payload: JSONObject): ByteArray {
        val def = schemas[schemaName]
            ?: throw IllegalArgumentException("Unknown Protobuf schema: $schemaName")
        val out = ByteArrayOutputStream()
        val extra = JSONObject()
        var hasExtra = false

        val keys = payload.keys()
        while (keys.hasNext()) {
            val key = keys.next()
            val value = payload.opt(key)
            val fieldDef = def.fields[key]
            if (fieldDef != null && value != null && value !== JSONObject.NULL) {
                val encoded = writeTypedField(out, fieldDef, value)
                if (encoded) continue
            }
            extra.put(key, value ?: JSONObject.NULL)
            hasExtra = true
        }

        if (hasExtra) {
            ProtobufWire.writeBytesField(out, def.extraField, ProtobufWire.encodeStruct(extra))
        }
        return out.toByteArray()
    }

    fun decode(schemaName: String, bytes: ByteArray): JSONObject {
        val def = schemas[schemaName]
            ?: throw IllegalArgumentException("Unknown Protobuf schema: $schemaName")
        if (bytes.isEmpty()) return JSONObject()

        val typed = JSONObject()
        val extra = JSONObject()
        val pos = intArrayOf(0)
        val end = bytes.size

        while (pos[0] < end) {
            val tag = ProtobufWire.readVarint(bytes, pos, end)
            val fieldNum = (tag ushr 3).toInt()
            val wireType = (tag and 0x07L).toInt()

            if (fieldNum == def.extraField && wireType == ProtobufWire.WIRE_LEN) {
                val decoded = ProtobufWire.decodeStruct(ProtobufWire.readBytes(bytes, pos, end))
                val keys = decoded.keys()
                while (keys.hasNext()) {
                    val k = keys.next()
                    extra.put(k, decoded.opt(k) ?: JSONObject.NULL)
                }
                continue
            }

            val spec = def.byNumber[fieldNum]
            if (spec != null) {
                val (name, type) = spec
                when {
                    type == FieldType.STRING && wireType == ProtobufWire.WIRE_LEN -> {
                        typed.put(name, String(ProtobufWire.readBytes(bytes, pos, end), StandardCharsets.UTF_8))
                        continue
                    }
                    type == FieldType.INT && wireType == ProtobufWire.WIRE_VARINT -> {
                        typed.put(name, ProtobufWire.readVarint(bytes, pos, end))
                        continue
                    }
                    type == FieldType.BOOL && wireType == ProtobufWire.WIRE_VARINT -> {
                        typed.put(name, ProtobufWire.readVarint(bytes, pos, end) != 0L)
                        continue
                    }
                    type == FieldType.DOUBLE && wireType == ProtobufWire.WIRE_I64 -> {
                        typed.put(name, ProtobufWire.readDouble(bytes, pos, end))
                        continue
                    }
                }
            }

            ProtobufWire.skipField(bytes, pos, end, wireType)
        }

        // Merge: typed fields take precedence over extra, mirroring ProtoSchema::decode
        val out = JSONObject()
        val extraKeys = extra.keys()
        while (extraKeys.hasNext()) {
            val k = extraKeys.next()
            out.put(k, extra.opt(k) ?: JSONObject.NULL)
        }
        val typedKeys = typed.keys()
        while (typedKeys.hasNext()) {
            val k = typedKeys.next()
            out.put(k, typed.opt(k) ?: JSONObject.NULL)
        }
        return out
    }

    private fun writeTypedField(out: ByteArrayOutputStream, fieldDef: FieldDef, value: Any): Boolean {
        return when (fieldDef.type) {
            FieldType.STRING -> when (value) {
                is String -> {
                    ProtobufWire.writeStringField(out, fieldDef.number, value)
                    true
                }
                is Number -> {
                    ProtobufWire.writeStringField(out, fieldDef.number, value.toString())
                    true
                }
                else -> false
            }
            FieldType.INT -> when (value) {
                is Long -> {
                    ProtobufWire.writeInt64Field(out, fieldDef.number, value)
                    true
                }
                is Int -> {
                    ProtobufWire.writeInt64Field(out, fieldDef.number, value.toLong())
                    true
                }
                is Short -> {
                    ProtobufWire.writeInt64Field(out, fieldDef.number, value.toLong())
                    true
                }
                is Byte -> {
                    ProtobufWire.writeInt64Field(out, fieldDef.number, value.toLong())
                    true
                }
                is Boolean -> {
                    ProtobufWire.writeInt64Field(out, fieldDef.number, if (value) 1L else 0L)
                    true
                }
                else -> false
            }
            FieldType.BOOL -> when (value) {
                is Boolean -> {
                    ProtobufWire.writeBoolField(out, fieldDef.number, value)
                    true
                }
                else -> false
            }
            FieldType.DOUBLE -> when (value) {
                is Number -> {
                    ProtobufWire.writeDoubleField(out, fieldDef.number, value.toDouble())
                    true
                }
                else -> false
            }
        }
    }
}
