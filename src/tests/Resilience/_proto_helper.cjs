'use strict';

const path = require('node:path');
const fs = require('node:fs');
const vm = require('node:vm');
const PROTO_SRC_PATH = path.resolve(__dirname, '../../public/assets/cbt-proto.js');
const PROTO_SRC = fs.readFileSync(PROTO_SRC_PATH, 'utf8');
const CbtProto = require(PROTO_SRC_PATH);

/**
 * Bind CbtProto to a VM context's `fetch` so `CbtProto.get`/`CbtProto.post`
 * calls the mocked VM fetch instead of Node's global fetch.
 */
function bindProto(fetchFn) {
    return Object.assign({}, CbtProto, {
        request(url, opts) {
            return CbtProto.request(url, Object.assign({}, opts, { fetch: fetchFn }));
        },
        get(url, resSchema, opts) {
            return CbtProto.request(url, Object.assign({}, opts, { method: 'GET', resSchema, fetch: fetchFn }));
        },
        post(url, reqSchema, resSchema, body, opts) {
            return CbtProto.request(url, Object.assign({}, opts, { method: 'POST', reqSchema, resSchema, body, fetch: fetchFn }));
        },
    });
}

function toArrayBuffer(u8) {
    return u8.buffer.slice(u8.byteOffset, u8.byteOffset + u8.byteLength);
}

/**
 * Create a Fetch-like binary Protobuf response for Node VM resilience tests.
 */
function protoResponse(schema, payload, opts = {}) {
    const status = opts.status ?? 200;
    const rawHeaders = Object.assign(
        {
            'content-type': CbtProto.CONTENT_TYPE,
            'x-proto-schema': schema,
        },
        opts.headers || {}
    );
    const bytes = opts.rawBytes !== undefined
        ? opts.rawBytes
        : CbtProto.encode(schema, payload || {});
    const ab = bytes instanceof ArrayBuffer ? bytes : toArrayBuffer(bytes);
    return {
        ok: status >= 200 && status < 300,
        status,
        headers: new Headers(rawHeaders),
        arrayBuffer: async () => ab.slice(0),
        text: async () => Buffer.from(ab).toString('utf8'),
        json: async () => payload || {},
    };
}

/**
 * Encode an object as a binary Protobuf WebSocket frame event `{ data: ArrayBuffer }`.
 */
function wsFrameEvent(obj) {
    return { data: toArrayBuffer(CbtProto.wsEncode(obj)) };
}

/**
 * Decode an outgoing binary Protobuf WebSocket frame (`Uint8Array` or `ArrayBuffer`).
 */
function decodeWsSent(data) {
    if (data instanceof Uint8Array || data instanceof ArrayBuffer || ArrayBuffer.isView(data)) {
        return CbtProto.wsDecode(data);
    }
    return JSON.parse(String(data));
}

/**
 * Decode a binary Protobuf HTTP request body (`Uint8Array` or `ArrayBuffer`).
 */
function decodeReq(schema, body) {
    if (body instanceof Uint8Array || body instanceof ArrayBuffer || ArrayBuffer.isView(body)) {
        return CbtProto.decode(schema, body);
    }
    return body;
}

module.exports = {
    CbtProto,
    bindProto,
    toArrayBuffer,
    protoResponse,
    wsFrameEvent,
    decodeWsSent,
    decodeReq,
};
