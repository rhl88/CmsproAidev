<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - 订阅与额度</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .pear-container { margin: 0; }
        .page-toolbar { padding: 15px 20px; border-bottom: 1px solid var(--border, #e6e6e6); display: flex; justify-content: space-between; align-items: center; }
        .page-toolbar .toolbar-title { font-size: 16px; font-weight: 600; color: var(--text-1, #333); }
        .page-toolbar .toolbar-title i { margin-right: 6px; color: var(--global-primary-color); }
        .page-toolbar .toolbar-actions { display: flex; gap: 10px; }
        .service-tip { padding: 10px 20px; font-size: 12px; line-height: 1.8; border-bottom: 1px solid var(--border, #e6e6e6); background: #f8f9fb; color: #5f5f5f; }
        .service-tip.ok { background: #f6ffed; color: #389e0d; }
        .service-tip.warn { background: #fffbe6; color: #ad6800; }
        .service-body { padding: 20px; }
        .metric { background: #fff; border: 1px solid var(--border, #e6e6e6); border-radius: 4px; padding: 20px; height: 100%; box-sizing: border-box; }
        .metric .metric-label { font-size: 12px; color: #999; margin-bottom: 10px; }
        .metric .metric-value { font-size: 24px; font-weight: 600; color: #333; word-break: break-all; }
        .metric .metric-value.small { font-size: 16px; }
        .metric .metric-note { margin-top: 8px; font-size: 12px; color: #999; min-height: 18px; }
        .metric.primary .metric-value { color: var(--global-primary-color); }
        .info-card { background: #fff; border: 1px solid var(--border, #e6e6e6); border-radius: 4px; padding: 20px; }
        .info-row { display: flex; padding: 8px 0; font-size: 13px; border-bottom: 1px dashed var(--border, #e6e6e6); }
        .info-row:last-child { border-bottom: none; }
        .info-label { width: 120px; color: #999; flex-shrink: 0; }
        .info-value { flex: 1; color: #333; word-break: break-all; }
        .info-value code { background: #fafafa; border: 1px solid var(--border, #e6e6e6); border-radius: 3px; padding: 1px 6px; }
        .section-title { font-size: 14px; font-weight: 600; color: #333; margin: 0 0 15px; }
        .muted { color: #999; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="page-toolbar">
            <div class="toolbar-title"><i class="fa fa-credit-card"></i> 订阅与额度</div>
            <div class="toolbar-actions">
                <button class="layui-btn layui-btn-sm layui-btn-primary" id="btnRefresh" data-permission="cmspro.aidev.manage"><i class="layui-icon layui-icon-refresh"></i> 刷新</button>
                <button class="layui-btn layui-btn-sm layui-btn-primary" id="btnPricing"><i class="fa fa-tags"></i> 套餐与价格</button>
                <button class="layui-btn layui-btn-sm" id="btnConnect" data-permission="cmspro.aidev.manage" style="display: none;"><i class="fa fa-plug"></i> 登录官方</button>
                <button class="layui-btn layui-btn-sm layui-btn-danger" id="btnDisconnect" data-permission="cmspro.aidev.manage" style="display: none;">断开连接</button>
            </div>
        </div>

        <div class="service-tip" id="serviceTip">正在读取连接状态…</div>

        <div class="service-body">
            <div class="layui-row layui-col-space15">
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric primary">
                        <div class="metric-label">当前套餐</div>
                        <div class="metric-value small" id="mPlan">-</div>
                        <div class="metric-note" id="mPlanNote">&nbsp;</div>
                    </div>
                </div>
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric">
                        <div class="metric-label">剩余 Token</div>
                        <div class="metric-value" id="mTokens">-</div>
                        <div class="metric-note" id="mTokensNote">&nbsp;</div>
                    </div>
                </div>
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric">
                        <div class="metric-label">剩余会话</div>
                        <div class="metric-value" id="mSessions">-</div>
                        <div class="metric-note" id="mSessionsNote">&nbsp;</div>
                    </div>
                </div>
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric">
                        <div class="metric-label">官方模型</div>
                        <div class="metric-value" id="mModels">0</div>
                        <div class="metric-note">「CMSPRO官方」分组可用模型数</div>
                    </div>
                </div>
            </div>

            <div class="layui-row layui-col-space15" style="margin-top: 5px;">
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric">
                        <div class="metric-label">今日会话</div>
                        <div class="metric-value" id="mTodaySessions">0</div>
                        <div class="metric-note">按官网计费口径统计</div>
                    </div>
                </div>
                <div class="layui-col-md3 layui-col-sm6">
                    <div class="metric">
                        <div class="metric-label">今日 Token</div>
                        <div class="metric-value" id="mTodayTokens">0</div>
                        <div class="metric-note" id="mTodayBilled">&nbsp;</div>
                    </div>
                </div>
                <div class="layui-col-md6 layui-col-sm12">
                    <div class="info-card">
                        <p class="section-title">连接信息</p>
                        <div class="info-row">
                            <div class="info-label">连接状态</div>
                            <div class="info-value" id="iState">-</div>
                        </div>
                        <div class="info-row">
                            <div class="info-label">登录账号</div>
                            <div class="info-value" id="iAccount">-</div>
                        </div>
                        {{-- 完整链接信息只在开发模式（.env APP_DEV_MODE=true）显示，正式环境只留状态与登录账号 --}}
                        @if (config('app.dev_mode'))
                            <div class="info-row">
                                <div class="info-label">本站身份</div>
                                <div class="info-value"><code id="iSiteId">-</code></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">本站地址</div>
                                <div class="info-value" id="iSiteUrl">-</div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">官网地址</div>
                                <div class="info-value" id="iBase">-</div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Go 网关</div>
                                <div class="info-value" id="iGateway">-</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="layui-row" style="margin-top: 15px;">
                <div class="layui-col-md12">
                    <div class="info-card">
                        <p class="section-title">说明</p>
                        <div class="info-row">
                            <div class="info-label">模型来源</div>
                            <div class="info-value">「CMSPRO官方」模型由 CMSPRO 官方模型服务提供，清单、倍率、免费额度均由官方控制，本站不保存官方密钥。</div>
                        </div>
                        <div class="info-row">
                            <div class="info-label">计费方式</div>
                            <div class="info-value">对话经官网 Go 通道转发，按「实际 Token × 模型倍率」从套餐额度扣减；免费模型受每日会话与 Token 限额约束。</div>
                        </div>
                        <div class="info-row">
                            <div class="info-label">购买套餐</div>
                            <div class="info-value">本站不产生订单与支付，点「套餐与价格」到官网查看价目，登录官网账户完成购买后额度实时生效。</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer'], function () {
    var $ = layui.jquery, layer = layui.layer;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 2000 }, function () {
                    window.location.href = '/admin/login?redirect=' + encodeURIComponent(window.location.pathname);
                });
            }
        }
    });

    var state = { connected: false, pricing: '' };

    function fmt(n) {
        return (Number(n) || 0).toLocaleString();
    }

    function render(d) {
        state.connected = !!d.connected;
        state.pricing = d.pricing_url || '';

        var sub = d.subscription || null;
        var usage = d.usage || {};
        var isDefaultPlan = sub && Number(sub.is_default) === 1;

        // 未购买套餐的站点自动归属官网「默认套餐」，所以已连接就必须有套餐（默认套餐）
        $('#mPlan').text(sub && sub.plan_name ? sub.plan_name : (d.connected ? '默认套餐未配置' : '-'));
        $('#mPlanNote').text(sub
            ? (isDefaultPlan ? '未购买套餐，自动使用默认套餐' : (sub.end_at ? '到期：' + sub.end_at : '已购买套餐'))
            : (d.connected ? '请联系官网管理员配置默认套餐' : '未登录官方'));
        $('#mTokens').text(sub ? fmt(sub.remaining_tokens) : '-');
        $('#mTokensNote').text(sub ? '本月已用 ' + fmt(usage.month_tokens) + ' Token' : '&nbsp;');
        $('#mSessions').text(sub ? ((Number(sub.total_sessions) || 0) === 0 ? '不限' : fmt(sub.remaining_sessions)) : '-');
        $('#mSessionsNote').text(sub ? ((Number(sub.total_sessions) || 0) === 0 ? '套餐未限制会话次数' : '套餐内剩余会话次数') : '&nbsp;');
        $('#mModels').text(fmt(d.models));
        $('#mTodaySessions').text(fmt(usage.today_sessions));
        $('#mTodayTokens').text(fmt(usage.today_tokens));
        $('#mTodayBilled').text('计费 ' + fmt(usage.today_billed) + ' Token（含倍率）');

        $('#iState').html(d.connected
            ? '<span class="layui-badge layui-bg-green">已连接</span>'
            : (d.configured
                ? '<span class="layui-badge layui-bg-orange">未连接</span>'
                : '<span class="layui-badge layui-bg-gray">未配置官网地址</span>'));
        // 登录账号统一展示为「昵称（UID:x）」；官网已保证昵称为「昵称，空则用户名」。
        // 昵称仍为空时退到 uid 并补「账号 N」，避免出现两个括号叠在一起。
        var accName = String(d.official_nickname || '').trim();
        var accUid = String(d.official_uid || '').trim();
        var accText = accName !== ''
            ? accName + (accUid !== '' ? '（UID:' + accUid + '）' : '')
            : (accUid !== '' ? accUid : '-');
        $('#iAccount').text(accText);
        // 以下四行仅在开发模式渲染，正式环境 DOM 不存在，jQuery 空集合写入无副作用
        $('#iSiteId').text(d.site_id || '-');
        $('#iSiteUrl').text(d.site_url || '-');
        $('#iBase').text(d.base_url || '-');
        $('#iGateway').text(d.models_base || '-');

        $('#btnConnect').css('display', d.connected ? 'none' : '');
        $('#btnDisconnect').css('display', d.connected ? '' : 'none');

        var $tip = $('#serviceTip');
        $tip.removeClass('ok warn');

        if (!d.configured) {
            $tip.addClass('warn').html('<i class="fa fa-exclamation-circle"></i> 尚未配置官网地址，无法连接 CMSPRO 官方模型服务。');
        } else if (!d.connected) {
            $tip.addClass('warn').html('<i class="fa fa-exclamation-circle"></i> 尚未连接 CMSPRO 官方账号，点右上「登录官方」完成一次授权登录；免费模型同样需要站点身份才能统计用量。');
        } else if (d.error) {
            $tip.addClass('warn').html('<i class="fa fa-exclamation-triangle"></i> 已连接，但官网状态读取失败：' + d.error + '（可能是令牌过期，可重新连接）');
        } else if (!sub) {
            $tip.addClass('warn').html('<i class="fa fa-info-circle"></i> 已登录官方账号，但官网未配置默认套餐；请联系官网管理员在「套餐管理」设置默认套餐。');
        } else if (isDefaultPlan) {
            $tip.addClass('ok').html('<i class="fa fa-check-circle"></i> 已连接 CMSPRO 官方模型服务，当前使用默认套餐额度（未购买套餐的站点自动归属默认套餐）。');
        } else {
            $tip.addClass('ok').html('<i class="fa fa-check-circle"></i> 已连接 CMSPRO 官方模型服务，额度与计费由官网实时结算。');
        }
    }

    function load(silent) {
        var idx = silent ? null : layer.load(2, { shade: 0.1 });

        $.ajax({
            url: '/admin/cmspro/aidev/tokenplan/status',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.code === 0 && res.data) { render(res.data); }
            },
            error: function (xhr) {
                if (xhr.status !== 401) { layer.msg('读取连接状态失败', { icon: 2 }); }
            },
            complete: function () {
                if (idx !== null) { layer.close(idx); }
            }
        });
    }

    load(false);

    $('#btnRefresh').on('click', function () { load(false); });

    $('#btnConnect').on('click', function () {
        // 独立弹窗登录：登录成功后结果页会通知本页，直接刷新整页把状态/额度重新拉一遍
        window.aidevOpenOfficialLogin(function () { window.location.reload(); });
    });

    $('#btnPricing').on('click', function () {
        if (!state.pricing) {
            layer.msg('尚未配置官网地址，无法打开价目页', { icon: 2 });
            return;
        }

        var idx = layer.load(2, { shade: 0.1 });
        var opened = false;

        function openPricing(url) {
            opened = true;

            // 弹层内嵌官网价目页：套餐、价格、支付都以官网为准，不在客户端复制套餐表
            var w = Math.max(320, Math.min(window.innerWidth - 80, 940));
            var h = Math.max(320, Math.min(window.innerHeight - 150, 680));

            layer.open({
                type: 2,
                title: '套餐与价格',
                area: [w + 'px', h + 'px'],
                shadeClose: true,
                maxmin: true,
                content: url
            });
        }

        // 先换带票据的地址：官网据此识别本站绑定的官方账号，页面里可直接扫码购买
        $.post('/admin/cmspro/aidev/tokenplan/pricing-url', {}, function (res) {
            layer.close(idx);

            if (res && res.code === 0 && res.data && res.data.url) {
                openPricing(res.data.url);
                return;
            }

            var fallback = (res && res.data && res.data.url) || state.pricing;
            layer.msg((res && res.message) || '已按未登录方式打开价目页', { icon: 0, time: 2000 });
            openPricing(fallback);
        }, 'json').fail(function () {
            layer.close(idx);

            if (!opened) {
                openPricing(state.pricing);
            }
        });
    });

    $('#btnDisconnect').on('click', function () {
        layer.confirm('断开后将移除本地官方模型记录，确认断开？', { icon: 3 }, function (i) {
            layer.close(i);

            var idx = layer.load(2, { shade: 0.1 });

            $.post('/admin/cmspro/aidev/tokenplan/disconnect', {}, function (res) {
                layer.msg(res.message || '已断开', { icon: 1 });
                load(true);
            }).fail(function (xhr) {
                if (xhr.status !== 401) { layer.msg('断开失败', { icon: 2 }); }
            }).always(function () {
                layer.close(idx);
            });
        });
    });

    $('[data-permission]').each(function () {
        if (!window.hasPermission($(this).attr('data-permission'))) {
            $(this).remove();
        }
    });
});
</script>
@include('cmspro.aidev::Admin._partials._js_official_login')
</body>
</html>
