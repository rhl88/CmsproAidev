<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CMSPRO 官方登录</title>
    <style>
        html, body { height: 100%; margin: 0; }
        body { display: flex; align-items: center; justify-content: center; background: #f5f7fa; font-family: -apple-system, BlinkMacSystemFont, 'Microsoft YaHei', sans-serif; color: #333; }
        .box { width: 360px; max-width: 86vw; background: #fff; border-radius: 8px; box-shadow: 0 6px 24px rgba(0, 0, 0, .08); padding: 34px 28px 26px; text-align: center; }
        .mark { width: 54px; height: 54px; line-height: 54px; border-radius: 50%; margin: 0 auto 16px; font-size: 26px; font-weight: 700; }
        .mark.ok { background: #e8f8ef; color: #21b26b; }
        .mark.fail { background: #fdecec; color: #e64646; }
        h2 { margin: 0 0 10px; font-size: 18px; font-weight: 600; }
        p { margin: 0; font-size: 13px; line-height: 1.7; color: #7a7f87; }
        .msg { margin-top: 8px; padding: 10px 12px; background: #f7f8fa; border-radius: 4px; color: #595f68; text-align: left; word-break: break-all; }
        .btn { margin-top: 20px; display: inline-block; min-width: 120px; height: 36px; line-height: 36px; padding: 0 18px; border: 0; border-radius: 4px; background: #1e9fff; color: #fff; font-size: 14px; cursor: pointer; }
        .btn:hover { background: #0d8bf0; }
    </style>
</head>
<body>
@if ($ok)
    <div class="box">
        <div class="mark ok">✓</div>
        <h2>已登录 CMSPRO 官方账号</h2>
        <p>正在关闭窗口并刷新后台页面…</p>
        <button type="button" class="btn" id="btnClose">立即关闭</button>
    </div>
@else
    <div class="box">
        <div class="mark fail">!</div>
        <h2>官方登录未完成</h2>
        <div class="msg">{{ $message !== '' ? $message : '登录过程中出现异常，请回到后台重新登录。' }}</div>
        <button type="button" class="btn" id="btnClose">关闭窗口</button>
    </div>
@endif
<script>
(function () {
    var OK = {{ $ok ? 'true' : 'false' }};
    var MESSAGE = @json($message);
    var SID = @json($sid);

    // 通知父页面（tokenplan 页）登录结果；只有弹窗场景才有 opener
    function notifyOpener() {
        if (!window.opener || window.opener.closed) { return false; }

        try {
            window.opener.postMessage({
                type: 'cmspro_aidev_tokenplan_login',
                ok: OK,
                message: MESSAGE,
                sid: SID
            }, window.location.origin);

            return true;
        } catch (e) {
            return false;
        }
    }

    function backToPage() {
        window.location.href = '/admin/cmspro/aidev/tokenplan';
    }

    document.getElementById('btnClose').onclick = function () {
        if (notifyOpener()) { window.close(); } else { backToPage(); }
    };

    if (OK) {
        if (notifyOpener()) {
            // 已被脚本打开，可直接关闭；等一小会儿确保父页面收到消息
            setTimeout(function () { window.close(); }, 300);
        } else {
            // 直接访问本页（不是弹窗）：留在后台页面
            setTimeout(backToPage, 800);
        }
    } else {
        // 失败不自动关闭：让用户看清原因，父页面已收到失败提示
        notifyOpener();
    }
})();
</script>
</body>
</html>
