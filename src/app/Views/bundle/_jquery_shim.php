// Mini-shim jQuery untuk exam-app.js bundle mode — HANYA $.ajax dengan
// opsi success/error + chain .done()/.fail()/.always().
// Mendukung payload biner Protobuf (application/x-protobuf).
window.$ = window.jQuery = {
    ajax: function (opts) {
        var isProto = !!(opts.protoReqSchema || opts.protoResSchema || opts.contentType === 'application/x-protobuf');
        var headers = Object.assign({
            'Accept': window.CbtProto ? window.CbtProto.CONTENT_TYPE : 'application/x-protobuf',
            'X-Requested-With': 'kiosk-bundle'
        }, opts.headers || {});
        var body = opts.data;
        if (isProto && window.CbtProto) {
            headers['Content-Type'] = window.CbtProto.CONTENT_TYPE;
            if (body && !(body instanceof Uint8Array) && !(body instanceof ArrayBuffer)) {
                body = window.CbtProto.encode(opts.protoReqSchema || 'GenericEnvelope', body);
            }
        } else if (typeof body === 'string') {
            headers['Content-Type'] = 'application/x-www-form-urlencoded';
        }
        var p = {
            done: function (cb) { p._done = cb; return p; },
            fail: function (cb) { p._fail = cb; return p; },
            always: function (cb) { p._always = cb; return p; },
            _settle: function (res) {
                if (opts.success) opts.success(res);
                if (p._done) p._done(res);
                if (p._always) p._always(res);
            },
            _error: function (err) {
                if (opts.error) opts.error(err);
                if (p._fail) p._fail(err);
                if (p._always) p._always(err);
            }
        };
        fetch(opts.url, {
            method: opts.type || 'GET',
            credentials: 'include',
            headers: headers,
            body: body,
            signal: AbortSignal.timeout(opts.timeout || 15000)
        }).then(function (r) {
            var decodePromise = (window.CbtProto && typeof window.CbtProto.decodeResponse === 'function')
                ? window.CbtProto.decodeResponse(r, opts.protoResSchema || (r.ok ? 'GenericEnvelope' : 'ErrorResponse')).catch(function () { return null; })
                : Promise.resolve(null);
            return decodePromise.then(function (d) {
                return { ok: r.ok, status: r.status, data: d, headers: r.headers };
            });
        }).then(function (res) {
            if (res.ok) { p._settle(res.data); }
            else { p._error({
                status: res.status, responseJSON: res.data,
                getResponseHeader: function (name) { return res.headers.get(name); }
            }); }
        }).catch(function () {
            p._error({ status: 0, responseJSON: null });
        });
        return p;
    }
};
