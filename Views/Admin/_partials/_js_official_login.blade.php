{{--
    官方登录弹窗（共用）

    为什么不用页面内跳转/iframe：
    后台页面本身常运行在框架 iframe 容器里，整页跳转到 sso.cmspro.cn 会被容器拦截或丢失
    第三方 Cookie，授权页回来也没有同步时机。这里按 CmsproSso 账号绑定的做法：
    点击瞬间同步 window.open 抢占独立弹窗（避免异步回调里被弹窗拦截器拦掉），
    拿到授权地址后再让弹窗自己跳转，关闭弹窗即回调刷新状态。

    用法：window.aidevOpenOfficialLogin(function () { /* 弹窗关闭后刷新 */ });
    需要先保存官网地址再登录时，把地址作为第二个参数传入
    （保存请求在弹窗内异步执行，弹窗本身仍在点击手势里同步打开，不会被拦截）：
    window.aidevOpenOfficialLogin(onClosed, { base_url: '…', gateway_base_url: '' });
--}}
<script>
(function () {
    if (window.aidevOpenOfficialLogin) { return; }

    var LOGIN_URL = '{{ url('/admin/cmspro/aidev/tokenplan/connect-url') }}';
    var SAVE_URL = '{{ url('/admin/cmspro/aidev/tokenplan/save') }}';
    var CSRF = '{{ csrf_token() }}';

    // 当前这次登录的回调（弹窗关闭/收到结果页消息后执行）
    var pendingOnClosed = null;
    var completed = false;

    // 本次登录会话号：结果页只把带同一 sid 的结果回传，旧弹窗残留消息不会串到新一次登录
    var currentSid = '';
    var currentWin = null;

    // 结果页（tokenplan/done）在弹窗里 postMessage 回来：成功后关窗并刷新父页面
    window.addEventListener('message', function (e) {
        if (e.origin !== window.location.origin) { return; }

        var data = e.data || {};
        if (data.type !== 'cmspro_aidev_tokenplan_login') { return; }

        // 带了会话号且与本次不一致 → 属于更早一次登录/其他窗口的消息，忽略
        if (data.sid && currentSid && String(data.sid) !== String(currentSid)) { return; }

        if (data.ok) {
            completed = true;
            try { if (e.source) { e.source.close(); } } catch (err) {}
            if (typeof pendingOnClosed === 'function') { pendingOnClosed(); }
        } else {
            // 失败保留弹窗（结果页上写着原因），这里只提示，不关窗
            msg('官方登录未完成' + (data.message ? '：' + data.message : ''));
        }
    });

    // 延迟取 layer（页面若未加载 layui，退回浏览器原生提示，不影响主流程）
    if (window.layui) {
        layui.use(['layer'], function () { window.__aidevMsgLayer = layui.layer; });
    }

    function msg(text) {
        var layer = window.__aidevMsgLayer;
        if (layer) { layer.msg(text, { icon: 2, time: 3000 }); } else { window.alert(text); }
    }

    function closeWin(win) {
        try { win.close(); } catch (e) {}
    }

    function openPopup() {
        var w = Math.min(560, Math.max(380, Math.round(window.screen.availWidth * 0.4)));
        var h = Math.min(720, Math.max(480, Math.round(window.screen.availHeight * 0.8)));
        var left = Math.max(0, Math.round((window.screen.availWidth - w) / 2));
        var top = Math.max(0, Math.round((window.screen.availHeight - h) / 2));
        var features = [
            'width=' + w, 'height=' + h, 'left=' + left, 'top=' + top,
            'menubar=no', 'toolbar=no', 'status=no', 'scrollbars=yes', 'resizable=yes'
        ].join(',');

        var win = window.open('', 'cmspro_aidev_official_login', features);

        if (win) {
            try {
                win.document.title = 'CMSPRO 官方登录';
                win.document.body.innerHTML = '<p style="font-family:sans-serif;color:#666;font-size:14px;text-align:center;margin-top:40px;">正在打开官方登录页，请稍候…</p>';
            } catch (e) {}
        }

        return win;
    }

    function requestLogin(win, onClosed) {
        var url = LOGIN_URL + (currentSid ? '?sid=' + encodeURIComponent(currentSid) : '');

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (res) {
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            return res.json();
        }).then(function (json) {
            if (json && json.code === 0 && json.data && json.data.url) {
                win.location.href = json.data.url;

                // 兜底：结果页没发消息（如用户手动关窗），关闭后也回调一次刷新
                var timer = setInterval(function () {
                    if (win.closed) {
                        clearInterval(timer);
                        if (!completed && typeof onClosed === 'function') { onClosed(); }
                    }
                }, 800);
            } else {
                closeWin(win);
                msg((json && json.message) || '无法获取官方登录地址');
            }
        }).catch(function () {
            closeWin(win);
            msg('获取官方登录地址失败，请稍后重试');
        });
    }

    function saveThenLogin(win, payload, onClosed) {
        fetch(SAVE_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        }).then(function (res) {
            return res.json().then(function (json) { return { ok: res.ok, json: json }; }).catch(function () {
                return { ok: false, json: null };
            });
        }).then(function (r) {
            if (!r.ok || !r.json || r.json.code !== 0) {
                closeWin(win);
                msg((r.json && r.json.message) || '保存官网地址失败');
                return;
            }

            requestLogin(win, onClosed);
        }).catch(function () {
            closeWin(win);
            msg('保存官网地址失败，请稍后重试');
        });
    }

    window.aidevOpenOfficialLogin = function (onClosed, savePayload) {
        pendingOnClosed = onClosed;
        completed = false;
        currentSid = 's' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);

        // window.open 必须发生在点击手势里同步执行，异步回调里打开会被浏览器拦
        var win = openPopup();

        if (!win) {
            msg('浏览器拦截了登录窗口，请允许本后台站点弹出窗口后重试');
            return;
        }

        if (savePayload) {
            saveThenLogin(win, savePayload, onClosed);
        } else {
            requestLogin(win, onClosed);
        }
    };
})();
</script>
