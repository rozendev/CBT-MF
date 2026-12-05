package id.sch.cbt.kiosk.net

import org.json.JSONArray
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.nio.charset.StandardCharsets
import kotlin.math.floor

/**
 * Zero-dependency Protocol Buffers v3 binary wire-format engine for Android/JVM.
 *
 * 100% wire-compatible with:
 * - `proto/cbt/*.proto`
 * - `src/app/Libraries/Protobuf/ProtoWire.php`
 * - `src/public/assets/cbt-proto.js`
 *
 * Implements standard wire types (0 varint, 1 64-bit, 2 length-delimited, 5 32-bit)
 * plus `google.protobuf.Struct`, `google.protobuf.Value`, and `google.protobuf.ListValue`.
 */
object ProtobufWire {
    const val WIRE_VARINT = 0
    const val WIRE_I64 = 1
    const val WIRE_LEN = 2
    const val WIRE_I32 = 5
    const val MAX_DEPTH = 32

    fun writeVarint(out: ByteArrayOutputStream, value: Long) {
        var v = value
        while ((v and 0x7FL.inv()) != 0L) {
            out.write(((v and 0x7FL) or 0x80L).toInt())
            v = v ushr 7
        }
        out.write((v and 0x7FL).toInt())
    }

    fun readVarint(buf: ByteArray, pos: IntArray, end: Int): Long {
        var result = 0L
        var shift = 0
        while (pos[0] < end) {
            val b = buf[pos[0]++].toInt() and 0xFF
            if (shift >= 64) {
                throw IllegalArgumentException("Protobuf varint overflow (>10 bytes).")
            }
            result = result or ((b and 0x7F).toLong() shl shift)
            if ((b and 0x80) == 0) {
                return result
            }
            shift += 7
        }
        throw IllegalArgumentException("Truncated Protobuf varint.")
    }

    fun writeTag(out: ByteArrayOutputStream, fieldNumber: Int, wireType: Int) {
        writeVarint(out, ((fieldNumber.toLong() shl 3) or (wireType.toLong() and 0x07L)))
    }

    fun writeInt64Field(out: ByteArrayOutputStream, fieldNumber: Int, value: Long) {
        writeTag(out, fieldNumber, WIRE_VARINT)
        writeVarint(out, value)
    }

    fun writeBoolField(out: ByteArrayOutputStream, fieldNumber: Int, value: Boolean) {
        writeTag(out, fieldNumber, WIRE_VARINT)
        out.write(if (value) 1 else 0)
    }

    fun writeDoubleField(out: ByteArrayOutputStream, fieldNumber: Int, value: Double) {
        writeTag(out, fieldNumber, WIRE_I64)
        val bits = java.lang.Double.doubleToRawLongBits(value)
        for (i in 0 until 8) {
            out.write(((bits ushr (i * 8)) and 0xFFL).toInt())
        }
    }

    fun writeBytesField(out: ByteArrayOutputStream, fieldNumber: Int, bytes: ByteArray) {
        writeTag(out, fieldNumber, WIRE_LEN)
        writeVarint(out, bytes.size.toLong())
        out.write(bytes)
    }

    fun writeStringField(out: ByteArrayOutputStream, fieldNumber: Int, text: String) {
        writeBytesField(out, fieldNumber, text.toByteArray(StandardCharsets.UTF_8))
    }

    fun readDouble(buf: ByteArray, pos: IntArray, end: Int): Double {
        if (pos[0] + 8 > end) {
            throw IllegalArgumentException("Truncated Protobuf 64-bit double.")
        }
        var bits = 0L
        for (i in 0 until 8) {
            bits = bits or ((buf[pos[0]++].toLong() and 0xFFL) shl (i * 8))
        }
        return java.lang.Double.longBitsToDouble(bits)
    }

    fun readBytes(buf: ByteArray, pos: IntArray, end: Int): ByteArray {
        val lenLong = readVarint(buf, pos, end)
        if (lenLong < 0L || lenLong > (end - pos[0]).toLong()) {
            throw IllegalArgumentException("Truncated or invalid Protobuf length-delimited field.")
        }
        val len = lenLong.toInt()
        val slice = buf.copyOfRange(pos[0], pos[0] + len)
        pos[0] += len
        return slice
    }

    fun skipField(buf: ByteArray, pos: IntArray, end: Int, wireType: Int) {
        when (wireType) {
            WIRE_VARINT -> readVarint(buf, pos, end)
            WIRE_I64 -> {
                if (pos[0] + 8 > end) throw IllegalArgumentException("Truncated fixed64 field.")
                pos[0] += 8
            }
            WIRE_LEN -> {
                val lenLong = readVarint(buf, pos, end)
                if (lenLong < 0L || lenLong > (end - pos[0]).toLong()) {
                    throw IllegalArgumentException("Truncated length-delimited field.")
                }
                pos[0] += lenLong.toInt()
            }
            WIRE_I32 -> {
                if (pos[0] + 4 > end) throw IllegalArgumentException("Truncated fixed32 field.")
                pos[0] += 4
            }
            else -> throw IllegalArgumentException("Unsupported Protobuf wire type: $wireType")
        }
    }

    fun encodeStruct(obj: JSONObject, depth: Int = 0): ByteArray {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf Struct max nesting depth exceeded.")
        }
        val out = ByteArrayOutputStream()
        val keys = obj.keys()
        while (keys.hasNext()) {
            val k = keys.next()
            val v = obj.opt(k)
            val entry = ByteArrayOutputStream()
            writeStringField(entry, 1, k)
            writeBytesField(entry, 2, encodeValue(v, depth + 1))
            writeBytesField(out, 1, entry.toByteArray())
        }
        return out.toByteArray()
    }

    fun decodeStruct(buf: ByteArray, depth: Int = 0): JSONObject {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf Struct max nesting depth exceeded.")
        }
        val obj = JSONObject()
        val pos = intArrayOf(0)
        val end = buf.size
        while (pos[0] < end) {
            val tag = readVarint(buf, pos, end)
            val fieldNum = (tag ushr 3).toInt()
            val wireType = (tag and 0x07L).toInt()
            if (fieldNum == 1 && wireType == WIRE_LEN) {
                val entryBytes = readBytes(buf, pos, end)
                val (k, v) = decodeMapEntry(entryBytes, depth + 1)
                obj.put(k, v)
            } else {
                skipField(buf, pos, end, wireType)
            }
        }
        return obj
    }

    private fun decodeMapEntry(buf: ByteArray, depth: Int): Pair<String, Any> {
        var key = ""
        var value: Any = JSONObject.NULL
        val pos = intArrayOf(0)
        val end = buf.size
        while (pos[0] < end) {
            val tag = readVarint(buf, pos, end)
            val fieldNum = (tag ushr 3).toInt()
            val wireType = (tag and 0x07L).toInt()
            if (fieldNum == 1 && wireType == WIRE_LEN) {
                key = String(readBytes(buf, pos, end), StandardCharsets.UTF_8)
            } else if (fieldNum == 2 && wireType == WIRE_LEN) {
                value = decodeValue(readBytes(buf, pos, end), depth)
            } else {
                skipField(buf, pos, end, wireType)
            }
        }
        return Pair(key, value)
    }

    fun encodeValue(value: Any?, depth: Int = 0): ByteArray {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf Value max nesting depth exceeded.")
        }
        val out = ByteArrayOutputStream()
        when (value) {
            null, JSONObject.NULL -> writeInt64Field(out, 1, 0L)
            is Boolean -> writeBoolField(out, 4, value)
            is Number -> writeDoubleField(out, 2, value.toDouble())
            is String -> writeStringField(out, 3, value)
            is JSONObject -> writeBytesField(out, 5, encodeStruct(value, depth + 1))
            is JSONArray -> writeBytesField(out, 6, encodeListValue(value, depth + 1))
            else -> writeStringField(out, 3, value.toString())
        }
        return out.toByteArray()
    }

    fun decodeValue(buf: ByteArray, depth: Int = 0): Any {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf Value max nesting depth exceeded.")
        }
        val pos = intArrayOf(0)
        val end = buf.size
        var result: Any = JSONObject.NULL
        while (pos[0] < end) {
            val tag = readVarint(buf, pos, end)
            val fieldNum = (tag ushr 3).toInt()
            val wireType = (tag and 0x07L).toInt()
            when {
                fieldNum == 1 && wireType == WIRE_VARINT -> {
                    readVarint(buf, pos, end)
                    result = JSONObject.NULL
                }
                fieldNum == 2 && wireType == WIRE_I64 -> {
                    val d = readDouble(buf, pos, end)
                    result = if (d.isFinite() && floor(d) == d && d >= -9007199254740991.0 && d <= 9007199254740991.0) {
                        d.toLong()
                    } else {
                        d
                    }
                }
                fieldNum == 3 && wireType == WIRE_LEN -> {
                    result = String(readBytes(buf, pos, end), StandardCharsets.UTF_8)
                }
                fieldNum == 4 && wireType == WIRE_VARINT -> {
                    result = readVarint(buf, pos, end) != 0L
                }
                fieldNum == 5 && wireType == WIRE_LEN -> {
                    result = decodeStruct(readBytes(buf, pos, end), depth + 1)
                }
                fieldNum == 6 && wireType == WIRE_LEN -> {
                    result = decodeListValue(readBytes(buf, pos, end), depth + 1)
                }
                else -> skipField(buf, pos, end, wireType)
            }
        }
        return result
    }

    fun encodeListValue(arr: JSONArray, depth: Int = 0): ByteArray {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf ListValue max nesting depth exceeded.")
        }
        val out = ByteArrayOutputStream()
        for (i in 0 until arr.length()) {
            writeBytesField(out, 1, encodeValue(arr.opt(i), depth + 1))
        }
        return out.toByteArray()
    }

    fun decodeListValue(buf: ByteArray, depth: Int = 0): JSONArray {
        if (depth > MAX_DEPTH) {
            throw IllegalArgumentException("Protobuf ListValue max nesting depth exceeded.")
        }
        val arr = JSONArray()
        val pos = intArrayOf(0)
        val end = buf.size
        while (pos[0] < end) {
            val tag = readVarint(buf, pos, end)
            val fieldNum = (tag ushr 3).toInt()
            val wireType = (tag and 0x07L).toInt()
            if (fieldNum == 1 && wireType == WIRE_LEN) {
                arr.put(decodeValue(readBytes(buf, pos, end), depth + 1))
            } else {
                skipField(buf, pos, end, wireType)
            }
        }
        return arr
    }
}
