/**
 * CbtProto — Zero-dependency Protocol Buffers v3 binary wire engine & HTTP/WS client.
 *
 * 100% wire-compatible with `proto/cbt/*.proto` and `App\Libraries\Protobuf\{ProtoWire,ProtoSchema}`.
 * Works in Browser, Android Kiosk WebView (minSdk 28+), Static Exam HTML, and Node.js (CommonJS).
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.CbtProto = factory();
    }
}(typeof globalThis !== 'undefined' ? globalThis : (typeof window !== 'undefined' ? window : this), function () {
    'use strict';

    const CONTENT_TYPE = 'application/x-protobuf';
    const WIRE_VARINT = 0;
    const WIRE_I64 = 1;
    const WIRE_LEN = 2;
    const WIRE_I32 = 5;
    const MAX_DEPTH = 32;

    const T_STRING = 'string';
    const T_INT = 'int';
    const T_BOOL = 'bool';
    const T_DOUBLE = 'double';
    const T_BYTES = 'bytes';

    const textEncoder = typeof TextEncoder !== 'undefined' ? new TextEncoder() : null;
    const textDecoder = typeof TextDecoder !== 'undefined' ? new TextDecoder('utf-8') : null;

    function utf8Encode(str) {
        if (textEncoder) return textEncoder.encode(str);
        const out = [];
        for (let i = 0; i < str.length; i++) {
            let c = str.charCodeAt(i);
            if (c < 0x80) {
                out.push(c);
            } else if (c < 0x800) {
                out.push(0xc0 | (c >> 6), 0x80 | (c & 0x3f));
            } else if ((c & 0xfc00) === 0xd800 && i + 1 < str.length && (str.charCodeAt(i + 1) & 0xfc00) === 0xdc00) {
                const cp = 0x10000 + (((c & 0x3ff) << 10) | (str.charCodeAt(++i) & 0x3ff));
                out.push(0xf0 | (cp >> 18), 0x80 | ((cp >> 12) & 0x3f), 0x80 | ((cp >> 6) & 0x3f), 0x80 | (cp & 0x3f));
            } else {
                out.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
            }
        }
        return new Uint8Array(out);
    }

    function utf8Decode(bytes) {
        if (textDecoder) return textDecoder.decode(bytes);
        let s = '';
        for (let i = 0; i < bytes.length; ) {
            const b = bytes[i++];
            if (b < 0x80) s += String.fromCharCode(b);
            else if (b < 0xe0) s += String.fromCharCode(((b & 0x1f) << 6) | (bytes[i++] & 0x3f));
            else if (b < 0xf0) s += String.fromCharCode(((b & 0x0f) << 12) | ((bytes[i++] & 0x3f) << 6) | (bytes[i++] & 0x3f));
            else {
                const cp = (((b & 0x07) << 18) | ((bytes[i++] & 0x3f) << 12) | ((bytes[i++] & 0x3f) << 6) | (bytes[i++] & 0x3f)) - 0x10000;
                s += String.fromCharCode(0xd800 + (cp >> 10), 0xdc00 + (cp & 0x3ff));
            }
        }
        return s;
    }

    // Growable binary writer
    class Writer {
        constructor(initialCapacity) {
            this.buf = new Uint8Array(initialCapacity || 64);
            this.len = 0;
        }
        ensure(extra) {
            if (this.len + extra <= this.buf.length) return;
            let cap = this.buf.length;
            while (cap < this.len + extra) cap *= 2;
            const next = new Uint8Array(cap);
            next.set(this.buf.subarray(0, this.len), 0);
            this.buf = next;
        }
        writeByte(b) {
            this.ensure(1);
            this.buf[this.len++] = b & 0xff;
        }
        writeBytes(arr) {
            this.ensure(arr.length);
            this.buf.set(arr, this.len);
            this.len += arr.length;
        }
        writeVarint(value) {
            let v = typeof value === 'bigint' ? value : BigInt(Math.trunc(value));
            if (v < 0n) {
                v = BigInt.asUintN(64, v);
            }
            while (v >= 0x80n) {
                this.writeByte(Number((v & 0x7fn) | 0x80n));
                v >>= 7n;
            }
            this.writeByte(Number(v));
        }
        writeTag(fieldNum, wireType) {
            this.writeVarint((fieldNum << 3) | (wireType & 7));
        }
        writeIntField(fieldNum, value) {
            this.writeTag(fieldNum, WIRE_VARINT);
            this.writeVarint(value);
        }
        writeBoolField(fieldNum, value) {
            this.writeTag(fieldNum, WIRE_VARINT);
            this.writeByte(value ? 1 : 0);
        }
        writeDoubleField(fieldNum, value) {
            this.writeTag(fieldNum, WIRE_I64);
            this.ensure(8);
            const dv = new DataView(this.buf.buffer, this.buf.byteOffset + this.len, 8);
            dv.setFloat64(0, Number(value), true);
            this.len += 8;
        }
        writeBytesField(fieldNum, bytes) {
            this.writeTag(fieldNum, WIRE_LEN);
            this.writeVarint(bytes.length);
            this.writeBytes(bytes);
        }
        writeStringField(fieldNum, str) {
            this.writeBytesField(fieldNum, utf8Encode(String(str)));
        }
        finish() {
            return this.buf.slice(0, this.len);
        }
    }

    class Reader {
        constructor(bytes) {
            this.buf = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
            this.pos = 0;
            this.end = this.buf.length;
        }
        readVarintBigInt() {
            let result = 0n;
            let shift = 0n;
            while (this.pos < this.end) {
                const b = this.buf[this.pos++];
                if (shift > 63n) {
                    throw new Error('Protobuf varint overflow (>10 bytes)');
                }
                result |= BigInt(b & 0x7f) << shift;
                if ((b & 0x80) === 0) {
                    return BigInt.asIntN(64, result);
                }
                shift += 7n;
            }
            throw new Error('Truncated Protobuf varint');
        }
        readVarint() {
            const bi = this.readVarintBigInt();
            return Number(bi);
        }
        readDouble() {
            if (this.pos + 8 > this.end) throw new Error('Truncated Protobuf double');
            const dv = new DataView(this.buf.buffer, this.buf.byteOffset + this.pos, 8);
            this.pos += 8;
            return dv.getFloat64(0, true);
        }
        readBytes() {
            const len = this.readVarint();
            if (len < 0 || this.pos + len > this.end) {
                throw new Error('Truncated Protobuf length-delimited field');
            }
            const slice = this.buf.subarray(this.pos, this.pos + len);
            this.pos += len;
            return slice;
        }
        readString() {
            return utf8Decode(this.readBytes());
        }
        skipField(wireType) {
            if (wireType === WIRE_VARINT) {
                this.readVarintBigInt();
            } else if (wireType === WIRE_I64) {
                if (this.pos + 8 > this.end) throw new Error('Truncated fixed64');
                this.pos += 8;
            } else if (wireType === WIRE_LEN) {
                const len = this.readVarint();
                if (len < 0 || this.pos + len > this.end) throw new Error('Truncated len field');
                this.pos += len;
            } else if (wireType === WIRE_I32) {
                if (this.pos + 4 > this.end) throw new Error('Truncated fixed32');
                this.pos += 4;
            } else {
                throw new Error('Unsupported Protobuf wire type: ' + wireType);
            }
        }
    }

    function encodeStruct(obj, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf Struct max nesting depth exceeded');
        const w = new Writer(64);
        const keys = Object.keys(obj);
        for (let i = 0; i < keys.length; i++) {
            const k = keys[i];
            const v = obj[k];
            if (v === undefined) continue;
            const entry = new Writer(32);
            entry.writeStringField(1, k);
            entry.writeBytesField(2, encodeValue(v, depth + 1));
            w.writeBytesField(1, entry.finish());
        }
        return w.finish();
    }

    function encodeListValue(arr, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf ListValue max nesting depth exceeded');
        const w = new Writer(64);
        for (let i = 0; i < arr.length; i++) {
            w.writeBytesField(1, encodeValue(arr[i] === undefined ? null : arr[i], depth + 1));
        }
        return w.finish();
    }

    function encodeValue(val, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf Value max nesting depth exceeded');
        const w = new Writer(16);
        if (val === null || val === undefined) {
            w.writeIntField(1, 0);
        } else if (typeof val === 'boolean') {
            w.writeBoolField(4, val);
        } else if (typeof val === 'number') {
            w.writeDoubleField(2, Number.isFinite(val) ? val : 0);
        } else if (typeof val === 'bigint') {
            w.writeDoubleField(2, Number(val));
        } else if (typeof val === 'string') {
            w.writeStringField(3, val);
        } else if (Array.isArray(val)) {
            w.writeBytesField(6, encodeListValue(val, depth + 1));
        } else if (typeof val === 'object') {
            w.writeBytesField(5, encodeStruct(val, depth + 1));
        } else {
            w.writeStringField(3, String(val));
        }
        return w.finish();
    }

    function decodeStruct(bytes, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf Struct max nesting depth exceeded');
        const r = new Reader(bytes);
        const out = {};
        while (r.pos < r.end) {
            const tag = r.readVarint();
            const fieldNum = tag >>> 3;
            const wireType = tag & 7;
            if (fieldNum === 1 && wireType === WIRE_LEN) {
                const er = new Reader(r.readBytes());
                let k = '';
                let v = null;
                while (er.pos < er.end) {
                    const etag = er.readVarint();
                    const ef = etag >>> 3;
                    const ew = etag & 7;
                    if (ef === 1 && ew === WIRE_LEN) k = er.readString();
                    else if (ef === 2 && ew === WIRE_LEN) v = decodeValue(er.readBytes(), depth + 1);
                    else er.skipField(ew);
                }
                out[k] = v;
            } else {
                r.skipField(wireType);
            }
        }
        return out;
    }

    function decodeListValue(bytes, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf ListValue max nesting depth exceeded');
        const r = new Reader(bytes);
        const out = [];
        while (r.pos < r.end) {
            const tag = r.readVarint();
            const fieldNum = tag >>> 3;
            const wireType = tag & 7;
            if (fieldNum === 1 && wireType === WIRE_LEN) {
                out.push(decodeValue(r.readBytes(), depth + 1));
            } else {
                r.skipField(wireType);
            }
        }
        return out;
    }

    function decodeValue(bytes, depth) {
        if (depth > MAX_DEPTH) throw new Error('Protobuf Value max nesting depth exceeded');
        const r = new Reader(bytes);
        let result = null;
        while (r.pos < r.end) {
            const tag = r.readVarint();
            const fieldNum = tag >>> 3;
            const wireType = tag & 7;
            if (fieldNum === 1 && wireType === WIRE_VARINT) {
                r.readVarintBigInt();
                result = null;
            } else if (fieldNum === 2 && wireType === WIRE_I64) {
                result = r.readDouble();
            } else if (fieldNum === 3 && wireType === WIRE_LEN) {
                result = r.readString();
            } else if (fieldNum === 4 && wireType === WIRE_VARINT) {
                result = r.readVarint() !== 0;
            } else if (fieldNum === 5 && wireType === WIRE_LEN) {
                result = decodeStruct(r.readBytes(), depth + 1);
            } else if (fieldNum === 6 && wireType === WIRE_LEN) {
                result = decodeListValue(r.readBytes(), depth + 1);
            } else {
                r.skipField(wireType);
            }
        }
        return result;
    }

    // Exact 1:1 mirror of `proto/cbt/*.proto` & `ProtoSchema.php`
    const SCHEMAS = {
        ErrorResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                code: [3, T_STRING],
                error: [4, T_STRING],
                ok: [5, T_BOOL],
                retry_after: [6, T_INT],
                redirect: [7, T_STRING],
                csrf_hash: [8, T_STRING],
                access_request_token: [9, T_STRING],
            },
        },
        GenericEnvelope: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                code: [4, T_STRING],
                error: [5, T_STRING],
                csrf_hash: [6, T_STRING],
                redirect: [7, T_STRING],
            },
        },
        KeepAliveRequest: {
            extra: 15,
            fields: {
                client_time_ms: [1, T_INT],
            },
        },
        KeepAliveResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                server_time: [2, T_INT],
                server_time_ms: [3, T_INT],
                idle_remaining: [4, T_INT],
                message: [5, T_STRING],
            },
        },
        MaintenanceCheckResponse: {
            extra: 15,
            fields: {
                maintenance: [1, T_BOOL],
                message: [2, T_STRING],
                db_ok: [3, T_BOOL],
                redis_ok: [4, T_BOOL],
                server_time: [5, T_INT],
                status: [6, T_STRING],
            },
        },
        ExamInitRequest: {
            extra: 15,
            fields: {
                test_id: [1, T_INT],
                token: [2, T_STRING],
                device_id: [3, T_STRING],
                kiosk_mode: [4, T_STRING],
            },
        },
        ExamInitResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                attempt_id: [3, T_INT],
                test_id: [4, T_INT],
                test_title: [5, T_STRING],
                duration_minutes: [6, T_INT],
                remaining_seconds: [7, T_INT],
                end_time_ms: [8, T_INT],
                server_time_ms: [9, T_INT],
                ws_token: [10, T_STRING],
                ws_url: [11, T_STRING],
                exam_mode: [12, T_STRING],
                require_token: [13, T_BOOL],
                access_request_token: [14, T_STRING],
            },
        },
        ExamStartRequest: {
            extra: 15,
            fields: {
                test_id: [1, T_INT],
                token: [2, T_STRING],
                device_id: [3, T_STRING],
            },
        },
        ExamStartResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                attempt_id: [3, T_INT],
                test_id: [4, T_INT],
                redirect: [5, T_STRING],
                ws_token: [6, T_STRING],
                end_time_ms: [7, T_INT],
                server_time_ms: [8, T_INT],
                access_request_token: [9, T_STRING],
            },
        },
        ExamAutosaveRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                log_id: [2, T_INT],
                question_id: [3, T_INT],
                answer_id: [4, T_INT],
                answer_text: [5, T_STRING],
                is_flagged: [6, T_BOOL],
                answer_ids_json: [7, T_STRING],
                client_seq: [8, T_INT],
                client_ts: [9, T_INT],
                device_id: [10, T_STRING],
            },
        },
        ExamAutosaveResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                saved: [3, T_BOOL],
                log_id: [4, T_INT],
                question_id: [5, T_INT],
                answered_count: [6, T_INT],
                server_time_ms: [7, T_INT],
                csrf_hash: [8, T_STRING],
                code: [9, T_STRING],
                access_request_token: [10, T_STRING],
            },
        },
        ExamAutoSyncRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                client_ts: [2, T_INT],
            },
        },
        ExamAutoSyncResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                synced: [3, T_BOOL],
                remaining_seconds: [4, T_INT],
                end_time_ms: [5, T_INT],
                server_time_ms: [6, T_INT],
                csrf_hash: [7, T_STRING],
                access_request_token: [8, T_STRING],
            },
        },
        ExamStatusResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                attempt_id: [3, T_INT],
                test_id: [4, T_INT],
                duration_minutes: [5, T_INT],
                end_time_ms: [6, T_INT],
                server_time_ms: [7, T_INT],
                exam_mode: [8, T_STRING],
                static_page_path: [9, T_STRING],
                cred_grace_until_ms: [10, T_INT],
                access_request_token: [11, T_STRING],
            },
        },
        ExamFinishRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                force: [2, T_BOOL],
                reason: [3, T_STRING],
            },
        },
        ExamFinishResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                score: [3, T_DOUBLE],
                redirect: [4, T_STRING],
                show_score: [5, T_BOOL],
                attempt_id: [6, T_INT],
            },
        },
        ExamCheckScoreRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
            },
        },
        ExamCheckScoreResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                score: [3, T_DOUBLE],
                current_score: [4, T_DOUBLE],
                max_score: [5, T_DOUBLE],
                answered: [6, T_INT],
                total: [7, T_INT],
            },
        },
        ExamReportCheatRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                event_type: [2, T_STRING],
                type: [3, T_STRING],
                details: [4, T_STRING],
                detail: [5, T_STRING],
                client_ts: [6, T_INT],
            },
        },
        ExamReportCheatResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                strike_count: [3, T_INT],
                max_strikes: [4, T_INT],
                suspended: [5, T_BOOL],
                ejected: [6, T_BOOL],
                auto_finished: [7, T_BOOL],
                action: [8, T_STRING],
                access_request_token: [9, T_STRING],
            },
        },
        ExamDeviceStatusRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                device_id: [2, T_STRING],
                is_kiosk: [3, T_BOOL],
                is_lock_task: [4, T_BOOL],
                battery_level: [5, T_INT],
                is_charging: [6, T_BOOL],
                network_type: [7, T_STRING],
                kiosk_mode: [8, T_STRING],
            },
        },
        ExamDeviceStatusResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                ok: [3, T_BOOL],
                server_time_ms: [4, T_INT],
            },
        },
        LoginRequest: {
            extra: 15,
            fields: {
                username: [1, T_STRING],
                password: [2, T_STRING],
                device_id: [3, T_STRING],
                csrf_test_name: [4, T_STRING],
                app_version: [5, T_STRING],
                remember: [6, T_BOOL],
            },
        },
        LoginResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                redirect: [3, T_STRING],
                role: [4, T_STRING],
                user_id: [5, T_INT],
                username: [6, T_STRING],
                full_name: [7, T_STRING],
                queued: [8, T_BOOL],
                access_request_token: [9, T_STRING],
                code: [10, T_STRING],
                csrf_hash: [11, T_STRING],
            },
        },
        LogoutRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
            },
        },
        LogoutResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                redirect: [3, T_STRING],
            },
        },
        AccessRequestSubmitRequest: {
            extra: 15,
            fields: {
                access_request_token: [1, T_STRING],
                reason: [2, T_STRING],
                username: [3, T_STRING],
                attempt_id: [4, T_INT],
            },
        },
        AccessRequestSubmitResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                request_id: [3, T_INT],
                poll_token: [4, T_STRING],
            },
        },
        AccessRequestStatusResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                request_status: [2, T_STRING],
                message: [3, T_STRING],
                resolved: [4, T_BOOL],
                approved: [5, T_BOOL],
                resolution_note: [6, T_STRING],
            },
        },
        QueuePingRequest: {
            extra: 15,
            fields: {
                client_time_ms: [1, T_INT],
            },
        },
        QueuePingResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                position: [3, T_INT],
                total_queued: [4, T_INT],
            },
        },
        StudentExamsResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                server_time_ms: [3, T_INT],
            },
        },
        StudentResultsResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
            },
        },
        StudentReviewResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
            },
        },
        SebVerifyRequest: {
            extra: 15,
            fields: {
                url: [1, T_STRING],
                config_key_hash: [2, T_STRING],
                request_hash: [3, T_STRING],
                test_id: [4, T_INT],
            },
        },
        SebVerifyResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                valid: [2, T_BOOL],
                message: [3, T_STRING],
                seb_state: [4, T_STRING],
            },
        },
        KioskHeartbeatRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
                kiosk_mode: [2, T_STRING],
                is_lock_task: [3, T_BOOL],
                battery_level: [4, T_INT],
                is_charging: [5, T_BOOL],
                network_type: [6, T_STRING],
                app_version: [7, T_STRING],
                android_version: [8, T_STRING],
                device_model: [9, T_STRING],
                dnd_status: [10, T_STRING],
                audio_muted: [11, T_BOOL],
                floating_detected: [12, T_BOOL],
                attempt_id: [13, T_INT],
                test_id: [14, T_INT],
                current_url: [16, T_STRING],
                screen_pinned: [17, T_BOOL],
                session_id: [18, T_STRING],
                user_name: [19, T_STRING],
                user_id: [20, T_INT],
                volume_media: [21, T_INT],
                headset_connected: [22, T_BOOL],
            },
        },
        KioskHeartbeatResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                status: [2, T_STRING],
                command: [3, T_STRING],
                message: [4, T_STRING],
                server_time: [5, T_INT],
                server_day: [6, T_INT],
                device_blocked: [7, T_BOOL],
                force_exit: [8, T_BOOL],
                next_interval_ms: [9, T_INT],
            },
        },
        KioskConfigResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                app_name: [4, T_STRING],
                min_app_version: [5, T_STRING],
                latest_app_version: [6, T_STRING],
                ui_bundle_url: [7, T_STRING],
                ui_bundle_sha256: [8, T_STRING],
                require_lock_task: [9, T_BOOL],
                enforce_dnd: [10, T_BOOL],
                allow_exit_pin: [11, T_BOOL],
                device_blocked: [12, T_BOOL],
                block_reason: [13, T_STRING],
                server_time: [14, T_INT],
                heartbeat_interval_ms: [16, T_INT],
            },
        },
        KioskVerifyExitRequest: {
            extra: 15,
            fields: {
                pin: [1, T_STRING],
                code: [2, T_STRING],
                device_id: [3, T_STRING],
                token: [4, T_STRING],
                timestamp: [5, T_INT],
                signature: [6, T_STRING],
            },
        },
        KioskVerifyExitResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                valid: [2, T_BOOL],
                status: [3, T_STRING],
                message: [4, T_STRING],
            },
        },
        KioskLoginExitTokenRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
            },
        },
        KioskLoginExitTokenResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                status: [2, T_STRING],
                token: [3, T_STRING],
                expires_at: [4, T_INT],
                message: [5, T_STRING],
            },
        },
        KioskCanExitRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
                exit_token: [2, T_STRING],
            },
        },
        KioskCanExitResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                can_exit: [2, T_BOOL],
                allowed: [3, T_BOOL],
                status: [4, T_STRING],
                message: [5, T_STRING],
                reason: [6, T_STRING],
            },
        },
        KioskOfflineExitLogRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
                code_used: [2, T_STRING],
                exited_at: [3, T_INT],
                reason: [4, T_STRING],
                app_version: [5, T_STRING],
            },
        },
        KioskOfflineExitLogResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                status: [2, T_STRING],
                message: [3, T_STRING],
            },
        },
        IntruderReportRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
                event_type: [2, T_STRING],
                reason: [3, T_STRING],
                details: [4, T_STRING],
                app_version: [5, T_STRING],
                url: [6, T_STRING],
            },
        },
        IntruderReportResponse: {
            extra: 15,
            fields: {
                ok: [1, T_BOOL],
                status: [2, T_STRING],
                message: [3, T_STRING],
            },
        },
        WsFrame: {
            extra: 30,
            fields: {
                type: [1, T_STRING],
                attempt_id: [2, T_INT],
                test_id: [3, T_INT],
                user_id: [4, T_INT],
                timestamp: [5, T_INT],
                message: [6, T_STRING],
                status: [7, T_STRING],
                remaining_seconds: [8, T_INT],
                end_time_ms: [9, T_INT],
                event_type: [10, T_STRING],
                reason: [11, T_STRING],
                strike_count: [12, T_INT],
                max_strikes: [13, T_INT],
                username: [14, T_STRING],
                full_name: [15, T_STRING],
                report_id: [16, T_INT],
                request_id: [17, T_INT],
                ok: [18, T_BOOL],
                access_request_token: [19, T_STRING],
                server_time_ms: [20, T_INT],
                pubsub_healthy: [21, T_BOOL],
                answered_count: [22, T_INT],
                total_questions: [23, T_INT],
            },
        },
        ProctorSnapshotResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                message: [2, T_STRING],
                test_id: [3, T_INT],
                server_time_ms: [4, T_INT],
                ws_token: [5, T_STRING],
                pubsub_healthy: [6, T_BOOL],
            },
        },
        ProctorActionRequest: {
            extra: 15,
            fields: {
                attempt_id: [1, T_INT],
                test_id: [2, T_INT],
                user_id: [3, T_INT],
                reason: [4, T_STRING],
                note: [5, T_STRING],
            },
        },
        ProctorActionResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                attempt_id: [4, T_INT],
                csrf_hash: [5, T_STRING],
            },
        },
        KioskLiveDataResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                server_time: [4, T_INT],
                server_time_ms: [5, T_INT],
            },
        },
        KioskLiveActionRequest: {
            extra: 15,
            fields: {
                device_id: [1, T_STRING],
                action: [2, T_STRING],
                command: [3, T_STRING],
                reason: [4, T_STRING],
                user_id: [5, T_INT],
                attempt_id: [6, T_INT],
            },
        },
        KioskLiveActionResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                csrf_hash: [4, T_STRING],
            },
        },
        ProctorReportsResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                last_id: [4, T_INT],
                server_time: [5, T_INT],
            },
        },
        ResolveAccessRequestRequest: {
            extra: 15,
            fields: {
                request_id: [1, T_INT],
                action: [2, T_STRING],
                decision: [3, T_STRING],
                note: [4, T_STRING],
            },
        },
        ResolveAccessRequestResponse: {
            extra: 15,
            fields: {
                status: [1, T_STRING],
                ok: [2, T_BOOL],
                message: [3, T_STRING],
                csrf_hash: [4, T_STRING],
            },
        },
    };

    const byNumCache = Object.create(null);
    function getByNum(schemaName) {
        if (!byNumCache[schemaName]) {
            const def = SCHEMAS[schemaName];
            const map = Object.create(null);
            const keys = Object.keys(def.fields);
            for (let i = 0; i < keys.length; i++) {
                const name = keys[i];
                const pair = def.fields[name];
                map[pair[0]] = [name, pair[1]];
            }
            byNumCache[schemaName] = map;
        }
        return byNumCache[schemaName];
    }

    function encode(schemaName, obj) {
        const def = SCHEMAS[schemaName];
        if (!def) throw new Error('Unknown Protobuf schema: ' + schemaName);
        if (!obj || typeof obj !== 'object') return new Uint8Array(0);

        const w = new Writer(64);
        const extra = {};
        let hasExtra = false;
        const keys = Object.keys(obj);

        for (let i = 0; i < keys.length; i++) {
            const k = keys[i];
            const v = obj[k];
            if (v === undefined || v === null) continue;
            const field = def.fields[k];
            if (!field) {
                extra[k] = v;
                hasExtra = true;
                continue;
            }
            const num = field[0];
            const type = field[1];
            if (type === T_STRING) {
                if (typeof v === 'string' || typeof v === 'number') {
                    w.writeStringField(num, String(v));
                } else {
                    extra[k] = v;
                    hasExtra = true;
                }
            } else if (type === T_INT) {
                if (typeof v === 'number' && Number.isFinite(v) && Math.floor(v) === v) {
                    w.writeIntField(num, v);
                } else if (typeof v === 'boolean') {
                    w.writeIntField(num, v ? 1 : 0);
                } else if (typeof v === 'string' && /^-?\d+$/.test(v)) {
                    w.writeIntField(num, BigInt(v));
                } else {
                    extra[k] = v;
                    hasExtra = true;
                }
            } else if (type === T_BOOL) {
                if (typeof v === 'boolean') {
                    w.writeBoolField(num, v);
                } else if (v === 0 || v === 1 || v === '0' || v === '1') {
                    w.writeBoolField(num, Boolean(Number(v)));
                } else {
                    extra[k] = v;
                    hasExtra = true;
                }
            } else if (type === T_DOUBLE) {
                if (typeof v === 'number' && Number.isFinite(v)) {
                    w.writeDoubleField(num, v);
                } else if (typeof v === 'string' && v.trim() !== '' && Number.isFinite(Number(v))) {
                    w.writeDoubleField(num, Number(v));
                } else {
                    extra[k] = v;
                    hasExtra = true;
                }
            } else {
                extra[k] = v;
                hasExtra = true;
            }
        }

        if (hasExtra) {
            w.writeBytesField(def.extra, encodeStruct(extra, 0));
        }

        return w.finish();
    }

    function decode(schemaName, input) {
        const def = SCHEMAS[schemaName];
        if (!def) throw new Error('Unknown Protobuf schema: ' + schemaName);
        if (!input) return {};
        const bytes = input instanceof Uint8Array ? input : new Uint8Array(input);
        if (bytes.length === 0) return {};

        const byNum = getByNum(schemaName);
        const r = new Reader(bytes);
        const typed = {};
        let extra = null;

        while (r.pos < r.end) {
            const tag = r.readVarint();
            const fieldNum = tag >>> 3;
            const wireType = tag & 7;

            if (fieldNum === def.extra && wireType === WIRE_LEN) {
                extra = Object.assign(extra || {}, decodeStruct(r.readBytes(), 0));
                continue;
            }

            const f = byNum[fieldNum];
            if (f) {
                const name = f[0];
                const type = f[1];
                if (type === T_STRING && wireType === WIRE_LEN) {
                    typed[name] = r.readString();
                    continue;
                }
                if (type === T_BYTES && wireType === WIRE_LEN) {
                    typed[name] = r.readBytes();
                    continue;
                }
                if (type === T_INT && wireType === WIRE_VARINT) {
                    typed[name] = r.readVarint();
                    continue;
                }
                if (type === T_BOOL && wireType === WIRE_VARINT) {
                    typed[name] = r.readVarint() !== 0;
                    continue;
                }
                if (type === T_DOUBLE && wireType === WIRE_I64) {
                    typed[name] = r.readDouble();
                    continue;
                }
            }

            r.skipField(wireType);
        }

        return extra ? Object.assign(extra, typed) : typed;
    }

    function getCsrfToken() {
        if (typeof document !== 'undefined') {
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta && meta.content) return meta.content;
        }
        if (typeof window !== 'undefined' && window.CSRF_TOKEN) {
            return String(window.CSRF_TOKEN);
        }
        return '';
    }

    function updateCsrfToken(token) {
        if (!token) return;
        if (typeof document !== 'undefined') {
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.setAttribute('content', token);
        }
        if (typeof window !== 'undefined' && 'CSRF_TOKEN' in window) {
            window.CSRF_TOKEN = token;
        }
    }

    async function decodeResponse(response, schemaName) {
        const headerToken = response && response.headers ? response.headers.get('X-CSRF-TOKEN') : null;
        if (headerToken) updateCsrfToken(headerToken);

        const headerSchema = response && response.headers ? response.headers.get('X-Proto-Schema') : null;
        const effectiveSchema = (headerSchema && SCHEMAS[headerSchema])
            ? headerSchema
            : (SCHEMAS[schemaName] ? schemaName : 'GenericEnvelope');

        const buf = await response.arrayBuffer();
        if (!buf || buf.byteLength === 0) return {};
        const decoded = decode(effectiveSchema, new Uint8Array(buf));
        if (decoded && decoded.csrf_hash) {
            updateCsrfToken(decoded.csrf_hash);
        }
        return decoded;
    }

    async function request(url, opts) {
        const o = opts || {};
        const method = (o.method || 'GET').toUpperCase();
        const headers = Object.assign({
            Accept: CONTENT_TYPE,
            'X-Requested-With': 'XMLHttpRequest',
        }, o.headers || {});

        if (method !== 'GET' && method !== 'HEAD') {
            headers['Content-Type'] = CONTENT_TYPE;
            const csrf = getCsrfToken();
            if (csrf && !headers['X-CSRF-TOKEN']) {
                headers['X-CSRF-TOKEN'] = csrf;
            }
        }

        const fetchOpts = {
            method: method,
            headers: headers,
            credentials: o.credentials || 'same-origin',
            cache: o.cache || 'no-store',
        };
        if (o.signal) fetchOpts.signal = o.signal;
        if (o.keepalive) fetchOpts.keepalive = true;

        if (o.body !== undefined && o.body !== null && method !== 'GET' && method !== 'HEAD') {
            if (o.body instanceof Uint8Array || o.body instanceof ArrayBuffer) {
                fetchOpts.body = o.body;
            } else {
                const reqSchema = o.reqSchema || 'GenericEnvelope';
                fetchOpts.body = encode(reqSchema, o.body);
            }
        }

        const fetcher = (typeof o.fetch === 'function')
            ? o.fetch
            : ((o.usePollingRequest && typeof window !== 'undefined' && window.CbtPolling && window.CbtPolling.request)
                ? window.CbtPolling.request
                : ((typeof window !== 'undefined' && typeof window.fetch === 'function') ? window.fetch : fetch));

        const response = await fetcher(url, fetchOpts);
        const data = await decodeResponse(response, o.resSchema || (response.ok ? 'GenericEnvelope' : 'ErrorResponse'));
        return { response: response, ok: response.ok, status: response.status, data: data };
    }

    function get(url, resSchema, opts) {
        return request(url, Object.assign({}, opts, { method: 'GET', resSchema: resSchema }));
    }

    function post(url, reqSchema, resSchema, body, opts) {
        return request(url, Object.assign({}, opts, { method: 'POST', reqSchema: reqSchema, resSchema: resSchema, body: body }));
    }

    function beacon(url, reqSchema, payload) {
        if (typeof navigator === 'undefined' || typeof navigator.sendBeacon !== 'function') {
            return false;
        }
        const bytes = encode(reqSchema || 'GenericEnvelope', payload || {});
        const blob = new Blob([bytes], { type: CONTENT_TYPE });
        return navigator.sendBeacon(url, blob);
    }

    function wsEncode(frameObj) {
        return encode('WsFrame', frameObj || {});
    }

    function isArrayBufferLike(raw) {
        return raw instanceof ArrayBuffer || Object.prototype.toString.call(raw) === '[object ArrayBuffer]';
    }

    function wsDecodeSync(raw) {
        if (isArrayBufferLike(raw)) {
            return decode('WsFrame', new Uint8Array(raw));
        }
        if (ArrayBuffer.isView(raw)) {
            return decode('WsFrame', new Uint8Array(raw.buffer, raw.byteOffset, raw.byteLength));
        }
        throw new Error('Expected binary ArrayBuffer/TypedArray WebSocket frame for Protobuf WsFrame');
    }

    async function wsDecode(raw) {
        if (isArrayBufferLike(raw) || ArrayBuffer.isView(raw)) {
            return wsDecodeSync(raw);
        }
        if (typeof Blob !== 'undefined' && raw instanceof Blob) {
            const ab = await raw.arrayBuffer();
            return decode('WsFrame', new Uint8Array(ab));
        }
        throw new Error('Expected binary WebSocket frame for Protobuf WsFrame');
    }

    function wsDispatch(raw, onPayload) {
        if (isArrayBufferLike(raw) || ArrayBuffer.isView(raw)) {
            let payload;
            try { payload = wsDecodeSync(raw); } catch (_) { return; }
            onPayload(payload);
            return;
        }
        if (typeof Blob !== 'undefined' && raw instanceof Blob) {
            raw.arrayBuffer().then(function (ab) {
                let payload;
                try { payload = decode('WsFrame', new Uint8Array(ab)); } catch (_) { return; }
                onPayload(payload);
            }).catch(function () {});
        }
    }

    return {
        CONTENT_TYPE: CONTENT_TYPE,
        SCHEMAS: SCHEMAS,
        encode: encode,
        decode: decode,
        decodeResponse: decodeResponse,
        request: request,
        get: get,
        post: post,
        beacon: beacon,
        wsEncode: wsEncode,
        wsDecode: wsDecode,
        wsDecodeSync: wsDecodeSync,
        wsDispatch: wsDispatch,
        getCsrfToken: getCsrfToken,
        updateCsrfToken: updateCsrfToken,
    };
}));
