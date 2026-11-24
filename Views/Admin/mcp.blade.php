<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - MCP 功能</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .layui-form-switch {margin-top: 0px;}
        .pear-container { margin: 0px; }
        .page-toolbar { padding: 15px 20px; border-bottom: 1px solid var(--border, #ebeef5); }
        .page-toolbar .toolbar-title { font-size: 16px; font-weight: 600; color: var(--text-1, #333); }
        .page-toolbar .toolbar-title i { margin-right: 6px; color: var(--global-primary-color); }
        .mcp-wrap { padding: 20px; }
        .mcp-card { background: #fff; border: 1px solid var(--border, #ebeef5); border-radius: 4px; margin-bottom: 20px; }
        .mcp-card .card-title { padding: 12px 20px; border-bottom: 1px solid var(--border, #ebeef5); font-size: 14px; font-weight: 600; color: var(--text-1, #333); display: flex; align-items: center; justify-content: space-between; }
        .mcp-card .card-title i { margin-right: 6px; color: var(--global-primary-color); }
        .mcp-card .card-body { padding: 20px 25px; }
        .layui-form .tips { color: #999; font-size: 12px; padding-top: 4px; }
        .layui-form-label { white-space: nowrap; }
        .form-actions { text-align: right; padding-top: 10px; }
        .mcp-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .mcp-table th, .mcp-table td { padding: 10px 12px; border-bottom: 1px solid var(--border, #ebeef5); text-align: left; }
        .mcp-table th { background: #fafafa; font-weight: 600; color: #333; }
        .mcp-table td.muted { color: #999; }
        .tag { display: inline-block; padding: 1px 8px; border-radius: 3px; font-size: 12px; }
        .tag-on { background: #f0f9eb; color: #67c23a; }
        .tag-off { background: #f8f9fb; color: #999; }
        .tag-warn { background: #fdf6ec; color: #e6a23c; }
        .tag-high { background: #fef0f0; color: #f56c6c; }
        .tag-mid { background: #fdf6ec; color: #e6a23c; }
        .tag-low { background: #f0f9eb; color: #67c23a; }
        .tool-chip { display: inline-block; padding: 2px 8px; margin: 2px 4px 2px 0; background: #f4f7fb; border: 1px solid #e2e8f0; border-radius: 3px; font-size: 12px; color: #4a5568; }
        .tool-chip .fa { margin-left: 3px; }
        .mcp-empty { text-align: center; color: #999; padding: 30px; font-size: 13px; }
        .err-text { color: #f56c6c; font-size: 12px; word-break: break-all; }
        .ls-banner { display: none; align-items: center; justify-content: space-between; padding: 10px 20px; border: 1px solid var(--border, #ebeef5); border-radius: 4px; margin-bottom: 20px; font-size: 13px; }
        .ls-banner .ls-text i { margin-right: 6px; }
        .ls-banner-ready { background: #f0f7ff; border-color: #b3d8ff; color: #1e5fb3; }
        .ls-banner-warn { background: #fdf6ec; border-color: #f5dab1; color: #b88230; }
        .ls-banner-on { background: #f0f9eb; border-color: #c2e7b0; color: #4c8c3c; }
        .endpoint-line { display: flex; align-items: center; gap: 8px; }
        .endpoint-line input { flex: 1; }
        /* 顶层功能 Tab（提供 MCP 服务 / 对接 MCP 服务） */
        .maintab-btns { display: flex; gap: 4px; padding: 15px 20px 0; border-bottom: 1px solid var(--border, #ebeef5); }
        .maintab-btns .maintab-btn { padding: 9px 24px; border: 1px solid var(--border, #ebeef5); border-bottom: none; background: #fff; border-radius: 4px 4px 0 0; cursor: pointer; font-size: 14px; color: #666; margin-bottom: -1px; }
        .maintab-btns .maintab-btn i { margin-right: 6px; }
        .maintab-btns .maintab-btn.active { background: var(--global-primary-color, #1677ff); border-color: var(--global-primary-color, #1677ff); color: #fff; }
        .maintab-panel { display: none; }
        .maintab-panel.active { display: block; }
        /* 提供侧内层 Tab（接入与体验 / 安全授权） */
        .tab-btns { display: flex; gap: 4px; margin-bottom: 16px; }
        .tab-btns .tab-btn { padding: 7px 18px; border: 1px solid var(--border, #ebeef5); background: #fff; border-radius: 4px 4px 0 0; cursor: pointer; font-size: 13px; color: #666; }
        .tab-btns .tab-btn.active { background: var(--global-primary-color, #1677ff); border-color: var(--global-primary-color, #1677ff); color: #fff; }
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }
        .key-dialog-tool { padding: 6px 0; border-bottom: 1px dashed #eee; }
        .key-dialog-tool:last-child { border-bottom: none; }
        .key-dialog-tool .group-label { font-size: 12px; font-weight: 600; margin-bottom: 4px; }
        .audit-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .audit-table th, .audit-table td { padding: 6px 10px; border-bottom: 1px solid #f2f2f2; text-align: left; }
    </style>
</head>
<body class="pear-container">
<div class="page-toolbar">
    <div class="toolbar-title"><i class="fa fa-plug"></i>MCP 功能</div>
</div>

{{-- 顶层功能 Tab：提供 MCP 服务（本应用作为服务端对外开放工具） / 对接 MCP 服务（接入外部 MCP 服务器） --}}
<div class="maintab-btns">
    <button type="button" class="maintab-btn" data-maintab="provide"><i class="fa fa-share-alt"></i>提供 MCP 服务</button>
    <button type="button" class="maintab-btn" data-maintab="connect"><i class="fa fa-plug"></i>对接 MCP 服务</button>
</div>

{{-- ============ 顶层 Tab 1：提供 MCP 服务（原「MCP 服务」页内容） ============ --}}
<div class="maintab-panel" id="maintab-provide">
    <div class="mcp-wrap">
        <div class="tab-btns">
            <button type="button" class="tab-btn active" data-tab="tab-access"><i class="fa fa-paper-plane"></i> 接入与体验</button>
            <button type="button" class="tab-btn" data-tab="tab-security"><i class="fa fa-shield"></i> 安全授权</button>
        </div>

        <!-- 内层 Tab 1：接入与体验 -->
        <div class="tab-panel active" id="tab-access">
            <div class="mcp-card">
                <div class="card-title">
                    <span><i class="fa fa-toggle-on"></i>服务状态</span>
                    <form class="layui-form" style="margin:0;">
                        <input type="checkbox" id="svcEnabled" lay-skin="switch" lay-filter="svcSwitch" lay-text="已启用|未启用">
                    </form>
                </div>
                <div class="card-body">
                    <div class="layui-form">
                        <blockquote class="layui-elem-quote layui-quote-nm" style="margin:0 0 16px;font-size:13px;line-height:1.9;">
                            把 AI 开发助手的工具体系（文件沙箱 / Artisan 白名单 / 代码搜索 / 只读 SQL 等 15 个工具）通过 MCP 协议开放给外部 AI 工具
                            （WorkBuddy 连接器等）。写入仅限 <code>app/Apps/</code> 并自动备份；命令仅限白名单；高风险工具需二次确认。
                            <br>· 端点含随机前缀防扫描，<b>更换后所有客户端需同步更新</b>
                            <br>· 客户端必须使用 <b>https</b>（或本机调试 http）连接本端点
                        </blockquote>
                        <div class="layui-form-item">
                            <label class="layui-form-label">端点地址</label>
                            <div class="layui-input-block endpoint-line">
                                <input type="text" class="layui-input" id="endpointUrl" readonly>
                                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnCopyEndpoint"><i class="fa fa-copy"></i> 复制</button>
                                <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="btnRegen"><i class="fa fa-random"></i> 重新生成前缀</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mcp-card">
                <div class="card-title"><span><i class="fa fa-list"></i>暴露的工具（<span id="toolCount">0</span> 个，按风险分级）</span></div>
                <div class="card-body" id="toolGroups">
                    <div class="mcp-empty">加载中...</div>
                </div>
            </div>
        </div>

        <!-- 内层 Tab 2：安全授权 -->
        <div class="tab-panel" id="tab-security">
            <div class="mcp-card">
                <div class="card-title"><span><i class="fa fa-shield"></i>访问控制</span></div>
                <div class="card-body">
                    <div class="layui-form">
                        <div class="layui-form-item">
                            <label class="layui-form-label">IP 白名单</label>
                            <div class="layui-input-block">
                                <textarea id="ipAllowlist" class="layui-textarea" placeholder="每行一条，支持 * / 单 IP / CIDR（10.0.0.0/8）/ 区间（192.168.1.1-192.168.1.50）&#10;留空 = 拦截所有来源（安全默认）"></textarea>
                                <div class="tips">经反向代理接入时，服务端仅在对端为回环地址时信任 X-Real-IP 头（防伪造）</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">调用限流</label>
                            <div class="layui-input-inline" style="width:120px;"><input type="number" class="layui-input" id="rateMax" min="1"></div>
                            <div class="layui-form-mid">次 /</div>
                            <div class="layui-input-inline" style="width:120px;"><input type="number" class="layui-input" id="rateWindow" min="1"></div>
                            <div class="layui-form-mid">秒（按凭据 + 来源 IP 计数）</div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">确认有效期</label>
                            <div class="layui-input-inline" style="width:120px;"><input type="number" class="layui-input" id="confirmTtl" min="10"></div>
                            <div class="layui-form-mid">秒（高风险工具 waiting_confirm 记录的 TTL）</div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">结果上限</label>
                            <div class="layui-input-inline" style="width:120px;"><input type="number" class="layui-input" id="resultMax" min="1024"></div>
                            <div class="layui-form-mid">字节（单次工具结果超过即返回错误）</div>
                        </div>
                        <div class="form-actions">
                            <button type="button" class="layui-btn layui-btn-normal" id="btnSaveAccess"><i class="fa fa-save"></i> 保存访问控制</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mcp-card">
                <div class="card-title">
                    <span><i class="fa fa-key"></i>访问凭据</span>
                    <button type="button" class="layui-btn layui-btn-sm" id="btnAddKey"><i class="fa fa-plus"></i> 创建凭据</button>
                </div>
                <div class="card-body">
                    <table class="mcp-table">
                        <thead>
                            <tr>
                                <th>名称</th>
                                <th>绑定项目</th>
                                <th>已授权</th>
                                <th>有效期</th>
                                <th>状态</th>
                                <th>最近使用</th>
                                <th style="width:260px;">操作</th>
                            </tr>
                        </thead>
                        <tbody id="keyRows"><tr><td colspan="7" class="mcp-empty">加载中...</td></tr></tbody>
                    </table>
                    <div class="tips" style="padding-top:8px;">新建凭据默认仅授权低风险工具；中/高风险需在「权限」中显式勾选（高风险另需调用时二次确认）</div>
                </div>
            </div>

            <div class="mcp-card">
                <div class="card-title">
                    <span><i class="fa fa-history"></i>调用审计（最近 50 条）</span>
                    <button type="button" class="layui-btn layui-btn-xs layui-btn-primary" id="btnRefreshAudit"><i class="fa fa-refresh"></i> 刷新</button>
                </div>
                <div class="card-body" style="padding-top:10px;">
                    <table class="audit-table">
                        <thead><tr><th style="width:150px;">时间</th><th style="width:120px;">IP</th><th style="width:60px;">凭据</th><th style="width:110px;">工具</th><th style="width:70px;">动作</th><th>摘要</th></tr></thead>
                        <tbody id="auditRows"><tr><td colspan="6" class="mcp-empty">暂无记录</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ============ 顶层 Tab 2：对接 MCP 服务（原「MCP 服务器」页内容） ============ --}}
<div class="maintab-panel" id="maintab-connect">
    <div class="mcp-wrap">
        <div class="ls-banner" id="lsBanner"><div class="ls-text" id="lsBannerText"></div><div id="lsBannerBtn"></div></div>
        <div class="mcp-card">
            <div class="card-title">
                <span><i class="fa fa-cog"></i>服务器配置</span>
                <button type="button" class="layui-btn layui-btn-sm" id="btnAddServer"><i class="fa fa-plus"></i> 新增服务器</button>
            </div>
            <div class="card-body">
                <div class="layui-form" style="margin-bottom:6px;">
                    <blockquote class="layui-elem-quote layui-quote-nm" style="margin:0;font-size:13px;line-height:1.9;">
                        接入外部 MCP（Model Context Protocol）服务器后，其工具会以
                        <code>mcp__{服务器标识}__{工具名}</code> 并入 AI 的可用工具，与内置工具同等调用（含审批与日志审计）。
                        <br>· <b>服务器标识</b>仅允许小写字母、数字与连字符，且不可重复（<code>__</code> 用于分隔标识与工具名，故标识内不能含下划线）
                        <br>· <b>端点</b>必须为 https，或本机回环的 http（127.0.0.1 / localhost）
                        <br>· 新增或修改后请点「发现工具」拉取工具清单；<b>新发现的工具默认需人工审批</b>，可在工具设置中调整
                    </blockquote>
                </div>
                <table class="mcp-table">
                    <thead>
                        <tr>
                            <th style="width:130px;">标识</th>
                            <th>端点</th>
                            <th style="width:80px;">超时</th>
                            <th style="width:150px;">工具</th>
                            <th style="width:80px;">状态</th>
                            <th style="width:230px;">操作</th>
                        </tr>
                    </thead>
                    <tbody id="serverTableBody">
                        <tr><td colspan="6" class="mcp-empty">加载中...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mcp-card" id="toolPreviewCard" style="display:none;">
            <div class="card-title"><span><i class="fa fa-wrench"></i>已发现工具预览</span></div>
            <div class="card-body" id="toolPreviewBody"></div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
// ===== 顶层功能 Tab 切换（提供 MCP 服务 / 对接 MCP 服务），支持 ?tab=provide|connect 直达 =====
layui.use(['jquery'], function () {
    var $ = layui.jquery;
    var urlTab = new URLSearchParams(window.location.search).get('tab');
    var initTab = (urlTab === 'provide' || urlTab === 'connect') ? urlTab : 'provide';

    function activateMainTab(tab) {
        $('.maintab-btn').removeClass('active');
        $('.maintab-btn[data-maintab="' + tab + '"]').addClass('active');
        $('.maintab-panel').removeClass('active');
        $('#maintab-' + tab).addClass('active');
    }

    $('.maintab-btn').on('click', function () {
        activateMainTab($(this).data('maintab'));
    });

    activateMainTab(initTab);
});
</script>
<script>
{{-- 提供侧 JS（原 mcp-service.blade.php 闭包原样保留，内部 .tab-btn 选择器不与顶层 .maintab-btn 冲突） --}}
layui.use(['layer', 'jquery', 'form'], function () {
    var $ = layui.jquery;
    var layer = layui.layer;
    var form = layui.form;

    // 后台 API 位于 web 中间件组（含 CSRF 校验），全部请求统一携带 token
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
    });

    var API = '/api/admin/cmspro/aidev/mcp-service';
    var PROJECTS_API = '/api/admin/cmspro/aidev/projects';
    var RISK_LABEL = { low: '低风险', medium: '中风险', high: '高风险' };
    var RISK_CLS = { low: 'tag-low', medium: 'tag-mid', high: 'tag-high' };
    var riskGroups = {};
    var keysCache = [];

    function escapeHtml(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // ===== 内层 Tab 切换（接入与体验 / 安全授权） =====
    $('#maintab-provide .tab-btn').on('click', function () {
        $('#maintab-provide .tab-btn').removeClass('active');
        $(this).addClass('active');
        $('#maintab-provide .tab-panel').removeClass('active');
        $('#' + $(this).data('tab')).addClass('active');
    });

    // ===== 配置加载 / 保存 =====
    function loadConfig() {
        $.get(API + '/config', function (res) {
            if (res.code !== 0) { layer.msg(res.message || '配置加载失败', { icon: 2 }); return; }
            var d = res.data || {};
            riskGroups = d.risk_groups || {};
            $('#svcEnabled').prop('checked', (d.enabled || 0) === 1);
            $('#endpointUrl').val(d.endpoint_url || '');
            $('#toolCount').text(d.exposed_tool_count || 0);
            $('#ipAllowlist').val((d.ip_allowlist || []).join('\n'));
            $('#rateMax').val(d.rate_limit_max);
            $('#rateWindow').val(d.rate_limit_window);
            $('#confirmTtl').val(d.confirm_ttl);
            $('#resultMax').val(d.result_max_bytes);
            layui.form.render('checkbox');
            renderToolGroups();
        });
    }

    function renderToolGroups() {
        var order = ['low', 'medium', 'high'];
        var html = '';
        $.each(order, function (i, risk) {
            var tools = riskGroups[risk] || [];
            if (tools.length === 0) { return; }
            html += '<div class="key-dialog-tool"><div class="group-label"><span class="tag ' + RISK_CLS[risk] + '">' + RISK_LABEL[risk] + '</span></div>';
            $.each(tools, function (j, t) {
                html += '<span class="tool-chip">' + escapeHtml(t.name) + (t.needs_confirm ? ' <i class="fa fa-hand-paper-o" title="需二次确认"></i>' : '') + '</span>';
            });
            html += '</div>';
        });
        $('#toolGroups').html(html || '<div class="mcp-empty">无工具</div>');
    }

    // 服务开关：layui 渲染后的 switch 点击的是仿真元素，原生 change 监听收不到，
    // 必须用 form.on('switch(filter)')；保存失败时回滚开关状态
    form.on('switch(svcSwitch)', function (data) {
        $.post(API + '/config', { enabled: data.elem.checked ? 1 : 0 }, function (res) {
            if (res.code === 0) {
                layer.msg(res.message || '已保存', { icon: 1 });
                $('#endpointUrl').val(res.data.endpoint_url || '');
            } else {
                layer.msg(res.message || '保存失败', { icon: 2 });
                $('#svcEnabled').prop('checked', !data.elem.checked);
                form.render('checkbox');
            }
        }).fail(function () {
            layer.msg('保存请求失败', { icon: 2 });
            $('#svcEnabled').prop('checked', !data.elem.checked);
            form.render('checkbox');
        });
    });

    $('#btnSaveAccess').on('click', function () {
        var ipList = $.trim($('#ipAllowlist').val()) === '' ? [] : $('#ipAllowlist').val().split('\n')
            .map(function (s) { return $.trim(s); }).filter(function (s) { return s !== ''; });
        $.ajax({
            url: API + '/config', type: 'POST',
            data: JSON.stringify({
                ip_allowlist: ipList,
                rate_limit_max: parseInt($('#rateMax').val(), 10) || 300,
                rate_limit_window: parseInt($('#rateWindow').val(), 10) || 60,
                confirm_ttl: parseInt($('#confirmTtl').val(), 10) || 600,
                result_max_bytes: parseInt($('#resultMax').val(), 10) || 131072
            }),
            contentType: 'application/json',
            success: function (res) { layer.msg(res.code === 0 ? (res.message || '保存成功') : (res.message || '保存失败'), { icon: res.code === 0 ? 1 : 2 }); },
            error: function () { layer.msg('保存失败', { icon: 2 }); }
        });
    });

    $('#btnCopyEndpoint').on('click', function () {
        var val = $('#endpointUrl').val();
        if (!val) { layer.msg('端点未生成', { icon: 2 }); return; }
        var done = function () { layer.msg('已复制', { icon: 1 }); };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(val).then(done); }
        else { $('#endpointUrl').removeProp('readonly').select(); document.execCommand('copy'); $('#endpointUrl').prop('readonly', true); done(); }
    });

    $('#btnRegen').on('click', function () {
        layer.confirm('重新生成前缀后，所有已接入的客户端必须同步更新端点地址，确认继续？', { icon: 3 }, function (idx) {
            layer.close(idx);
            $.post(API + '/config/regenerate-prefix', {}, function (res) {
                if (res.code === 0) {
                    layer.msg('前缀已更新', { icon: 1 });
                    $('#endpointUrl').val(res.data.endpoint_url || '');
                } else { layer.msg(res.message || '操作失败', { icon: 2 }); }
            });
        });
    });

    // ===== 凭据 =====
    function loadKeys() {
        $.get(API + '/keys', function (res) {
            if (res.code !== 0) { layer.msg(res.message || '凭据加载失败', { icon: 2 }); return; }
            keysCache = res.data || [];
            if (keysCache.length === 0) {
                $('#keyRows').html('<tr><td colspan="7" class="mcp-empty">暂无凭据，点击右上角「创建凭据」开始接入</td></tr>');
                return;
            }
            var html = '';
            $.each(keysCache, function (i, k) {
                var status = k.enabled === 1
                    ? (k.expired ? '<span class="tag tag-off">已过期</span>' : '<span class="tag tag-on">运行中</span>')
                    : '<span class="tag tag-off">已停用</span>';
                html += '<tr>' +
                    '<td>' + escapeHtml(k.name) + '</td>' +
                    '<td>' + (k.project_id != null ? '#' + k.project_id : '<span class="muted">未绑定</span>') + '</td>' +
                    '<td>' + (k.tool_count || 0) + ' 个工具</td>' +
                    '<td>' + (k.expires_at ? escapeHtml(k.expires_at) : '<span class="muted">永不过期</span>') + '</td>' +
                    '<td>' + status + '</td>' +
                    '<td class="muted">' + (k.last_used_at ? escapeHtml(k.last_used_at) : '从未使用') + '</td>' +
                    '<td>' +
                        '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" onclick="keyPerm(' + k.id + ')"><i class="fa fa-check-square-o"></i> 权限</button>' +
                        '<button type="button" class="layui-btn layui-btn-xs" onclick="keyToggle(' + k.id + ')"><i class="fa fa-toggle-on"></i> ' + (k.enabled === 1 ? '停用' : '启用') + '</button>' +
                        '<button type="button" class="layui-btn layui-btn-xs layui-btn-warm" onclick="keyLowRisk(' + k.id + ')"><i class="fa fa-undo"></i> 仅低风险</button>' +
                        '<button type="button" class="layui-btn layui-btn-xs layui-btn-danger" onclick="keyDelete(' + k.id + ')"><i class="fa fa-trash"></i> 删除</button>' +
                    '</td></tr>';
            });
            $('#keyRows').html(html);
        });
    }

    function findKey(id) {
        var found = null;
        $.each(keysCache, function (i, k) { if (k.id === id) { found = k; return false; } });
        return found;
    }

    window.keyToggle = function (id) {
        $.post(API + '/keys/' + id + '/toggle', {}, function (res) {
            if (res.code === 0) { layer.msg(res.message || '已更新', { icon: 1 }); loadKeys(); }
            else { layer.msg(res.message || '操作失败', { icon: 2 }); }
        });
    };

    window.keyDelete = function (id) {
        var k = findKey(id);
        layer.confirm('删除后使用该令牌的客户端将立即失去访问能力，确认删除「' + (k ? escapeHtml(k.name) : id) + '」？', { icon: 3 }, function (idx) {
            layer.close(idx);
            $.ajax({ url: API + '/keys/' + id, type: 'DELETE', success: function (res) {
                if (res.code === 0) { layer.msg('删除成功', { icon: 1 }, function () { loadKeys(); }); }
                else { layer.msg(res.message || '删除失败', { icon: 2 }); }
            } });
        });
    };

    window.keyLowRisk = function (id) {
        $.post(API + '/keys/' + id + '/low-risk-only', {}, function (res) {
            if (res.code === 0) { layer.msg('已恢复为仅授权低风险工具', { icon: 1 }); loadKeys(); }
            else { layer.msg(res.message || '操作失败', { icon: 2 }); }
        });
    };

    // 新建 / 权限编辑弹窗
    function openKeyDialog(key) {
        var isEdit = !!key;
        $.get(PROJECTS_API, function (res) {
            var projects = (res.code === 0 ? (res.data || []) : []);
            var projectOptions = '<option value="">（不绑定，仅可调用无项目工具）</option>';
            $.each(projects, function (i, p) {
                projectOptions += '<option value="' + p.id + '"' + (key && key.project_id == p.id ? ' selected' : '') + '>' + escapeHtml(p.name || ('项目 #' + p.id)) + '</option>';
            });

            var toolHtml = '';
            $.each(['low', 'medium', 'high'], function (i, risk) {
                var tools = riskGroups[risk] || [];
                if (tools.length === 0) { return; }
                toolHtml += '<div class="key-dialog-tool"><div class="group-label"><span class="tag ' + RISK_CLS[risk] + '">' + RISK_LABEL[risk] + '</span>' + (risk === 'high' ? '<span style="color:#f56c6c;font-size:12px;"> 调用时需二次确认</span>' : '') + '</div>';
                $.each(tools, function (j, t) {
                    var checked = key && $.inArray(t.name, (key.tool_ids || [])) >= 0 ? ' checked' : (key ? '' : (risk === 'low' ? ' checked' : ''));
                    toolHtml += '<label style="display:inline-block;margin:2px 10px 2px 0;font-size:12px;">' +
                        '<input type="checkbox" class="perm-cb" value="' + escapeHtml(t.name) + '"' + checked + '> ' + escapeHtml(t.name) + '</label>';
                });
                toolHtml += '</div>';
            });

            var html = '<div class="layui-form" style="padding:15px 20px;">' +
                '<div class="layui-form-item"><label class="layui-form-label">名称</label>' +
                '<div class="layui-input-block"><input type="text" id="k_name" class="layui-input" value="' + (key ? escapeHtml(key.name) : '') + '" placeholder="如：我的 WorkBuddy"></div></div>' +
                '<div class="layui-form-item"><label class="layui-form-label">绑定项目</label>' +
                '<div class="layui-input-block"><select id="k_project" lay-filter="k_project">' + projectOptions + '</select></div></div>' +
                (isEdit
                    ? '<div class="layui-form-item"><label class="layui-form-label">有效期</label><div class="layui-input-block"><select id="k_expires" lay-filter="k_expires">' +
                        '<option value="">保持不变</option><option value="0">永不过期</option><option value="7">7 天</option><option value="30">30 天</option><option value="90">90 天</option>' +
                    '</select></div></div>'
                    : '<div class="layui-form-item"><label class="layui-form-label">有效期</label><div class="layui-input-block"><select id="k_expires" lay-filter="k_expires">' +
                        '<option value="">永不过期</option><option value="7">7 天</option><option value="30">30 天</option><option value="90">90 天</option>' +
                    '</select></div></div>') +
                '<div class="layui-form-item"><label class="layui-form-label">授权工具</label><div class="layui-input-block" style="max-height:260px;overflow:auto;">' + toolHtml + '</div></div>' +
                '</div>';

            layer.open({
                type: 1, title: isEdit ? '编辑凭据权限 - ' + key.name : '创建访问凭据',
                area: ['640px', 'auto'], content: html,
                btn: ['保存', '取消'],
                // layui 的 select 必须显式渲染，否则表单控件不显示
                success: function () { form.render('select'); },
                yes: function (idx) {
                    var name = $.trim($('#k_name').val());
                    var toolIds = [];
                    $('.perm-cb:checked').each(function () { toolIds.push($(this).val()); });
                    var payload = { name: name, project_id: $('#k_project').val() || null, tool_ids: toolIds };
                    var exp = $('#k_expires').val();
                    if (!isEdit) {
                        payload.expires_in_days = exp ? parseInt(exp, 10) : null;
                    } else if (exp !== '') {
                        // 编辑时仅在选择「永不过期(0)」或具体天数时提交，空值 = 保持不变
                        payload.expires_in_days = parseInt(exp, 10);
                    }

                    $.ajax({
                        url: isEdit ? (API + '/keys/' + key.id) : (API + '/keys'),
                        type: isEdit ? 'PUT' : 'POST',
                        data: JSON.stringify(payload), contentType: 'application/json',
                        success: function (res) {
                            if (res.code !== 0) { layer.msg(res.message || '保存失败', { icon: 2 }); return; }
                            layer.close(idx);
                            loadKeys();
                            if (!isEdit && res.data && res.data.token) {
                                layer.alert(
                                    '<div style="line-height:2;"><b>请立即复制保存令牌</b>（仅显示这一次，丢失只能重建凭据）：</div>' +
                                    '<input type="text" class="layui-input" id="newTokenBox" value="' + escapeHtml(res.data.token) + '" readonly onclick="this.select()">',
                                    { icon: 1, title: '凭据创建成功', area: ['520px', 'auto'] }
                                );
                            } else { layer.msg(res.message || '保存成功', { icon: 1 }); }
                        },
                        error: function (xhr) {
                            var msg = '保存失败';
                            try { msg = (JSON.parse(xhr.responseText) || {}).message || msg; } catch (e) {}
                            layer.msg(msg, { icon: 2 });
                        }
                    });
                }
            });
        });
    }

    window.keyPerm = function (id) { openKeyDialog(findKey(id)); };
    $('#btnAddKey').on('click', function () { openKeyDialog(null); });

    // ===== 审计 =====
    function loadAudits() {
        $.get(API + '/audits', { per_page: 50 }, function (res) {
            if (res.code !== 0) { return; }
            var items = (res.data && res.data.items) || [];
            if (items.length === 0) { $('#auditRows').html('<tr><td colspan="6" class="mcp-empty">暂无记录</td></tr>'); return; }
            var actionTag = { ok: 'tag-on', initialize: 'tag-on', tools_list: 'tag-on', waiting: 'tag-mid', denied: 'tag-high', error: 'tag-high' };
            var html = '';
            $.each(items, function (i, a) {
                html += '<tr><td class="muted">' + escapeHtml(a.create_time) + '</td><td>' + escapeHtml(a.ip) + '</td>' +
                    '<td>' + (a.mcp_key_id != null ? '#' + a.mcp_key_id : '-') + '</td>' +
                    '<td><code>' + escapeHtml(a.tool || '-') + '</code></td>' +
                    '<td><span class="tag ' + (actionTag[a.action] || 'tag-off') + '">' + escapeHtml(a.action) + '</span></td>' +
                    '<td class="muted">' + escapeHtml(a.message || '') + '</td></tr>';
            });
            $('#auditRows').html(html);
        });
    }

    $('#btnRefreshAudit').on('click', loadAudits);

    loadConfig();
    loadKeys();
    loadAudits();
});
</script>
<script>
{{-- 对接侧 JS（原 mcp.blade.php 闭包原样保留） --}}
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer,
        $ = layui.jquery;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    window.location.href = '/admin/login?redirect=' + encodeURIComponent(window.location.pathname);
                });
            }
        }
    });

    var API = '/api/admin/cmspro/aidev/mcp-servers';

    function escapeHtml(str) {
        return $('<div>').text(str === undefined || str === null ? '' : String(str)).html();
    }

    function renderServers(items) {
        if (!items || items.length === 0) {
            $('#serverTableBody').html('<tr><td colspan="6" class="mcp-empty">暂无 MCP 服务器，点右上角「新增服务器」接入</td></tr>');
            return;
        }

        var html = '';
        $.each(items, function (i, s) {
            var tools = s.tools || [];
            var chips = '';
            $.each(tools.slice(0, 4), function (j, t) {
                chips += '<span class="tool-chip">' + escapeHtml(t.name) + '</span>';
            });
            if (tools.length > 4) {
                chips += '<span class="tool-chip">…共 ' + tools.length + ' 个</span>';
            }

            html += '<tr>' +
                '<td><b>' + escapeHtml(s.name) + '</b></td>' +
                '<td class="muted" style="word-break:break-all;">' + escapeHtml(s.endpoint_url || '-') + '</td>' +
                '<td class="muted">' + s.timeout_seconds + 's</td>' +
                '<td>' + (tools.length > 0 ? chips : '<span class="muted">未发现</span>') + '</td>' +
                '<td><span class="tag ' + (s.enabled ? 'tag-on' : 'tag-off') + '">' + (s.enabled ? '已启用' : '已禁用') + '</span>' +
                (s.last_error ? '<div class="err-text" title="' + escapeHtml(s.last_error) + '">最近错误</div>' : '') + '</td>' +
                '<td>' +
                    '<button class="layui-btn layui-btn-xs layui-btn-normal" onclick="mcpTest(' + s.id + ')">测试</button>' +
                    '<button class="layui-btn layui-btn-xs" onclick="mcpSync(' + s.id + ')">工具</button>' +
                    '<button class="layui-btn layui-btn-xs layui-btn-primary" onclick="mcpEdit(' + s.id + ')">编辑</button>' +
                    '<button class="layui-btn layui-btn-xs ' + (s.enabled ? 'layui-btn-warm' : 'layui-btn-normal') + '" onclick="mcpToggle(' + s.id + ')">' + (s.enabled ? '禁用' : '启用') + '</button>' +
                    '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="mcpDelete(' + s.id + ')">删除</button>' +
                '</td>' +
                '</tr>';
        });
        $('#serverTableBody').html(html);
    }

    var serversCache = [];

    function loadServers() {
        $.get(API, function (res) {
            if (res.code === 0) {
                serversCache = res.data || [];
                renderServers(serversCache);
            } else {
                layer.msg(res.message || '加载失败', { icon: 2 });
            }
        }).fail(function () {
            layer.msg('加载失败，请刷新重试', { icon: 2 });
        });
    }

    function findServer(id) {
        var found = null;
        $.each(serversCache, function (i, s) { if (s.id === id) { found = s; return false; } });
        return found;
    }

    window.mcpTest = function (id) {
        var loadIdx = layer.load(1, { content: '正在连接...' });
        $.post(API + '/' + id + '/test', {}, function (res) {
            layer.close(loadIdx);
            if (res.code === 0) {
                var d = res.data;
                var info = d.server_info || {};
                layer.alert(
                    '连接成功<br>服务器：<b>' + escapeHtml(info.name || '-') + '</b>' +
                    (info.version ? ' v' + escapeHtml(info.version) : '') +
                    '<br>可用工具：<b>' + d.tool_count + '</b> 个',
                    { icon: 1, title: '连接测试' }
                );
            } else {
                layer.alert(res.message || '连接失败', { icon: 2, title: '连接测试失败' });
            }
        }).fail(function () {
            layer.close(loadIdx);
            layer.msg('请求失败', { icon: 2 });
        });
    };

    window.mcpSync = function (id) {
        var loadIdx = layer.load(1, { content: '正在发现工具...' });
        $.post(API + '/' + id + '/sync', {}, function (res) {
            layer.close(loadIdx);
            if (res.code === 0) {
                layer.msg('已发现 ' + res.data.tool_count + ' 个工具（新工具默认需审批）', { icon: 1 }, function () {
                    loadServers();
                    renderToolPreview(res.data.tools || [], findServer(id) ? findServer(id).name : '');
                });
            } else {
                layer.alert(res.message || '工具发现失败', { icon: 2, title: '工具发现失败' });
                loadServers();
            }
        }).fail(function () {
            layer.close(loadIdx);
            layer.msg('请求失败', { icon: 2 });
        });
    };

    function renderToolPreview(tools, serverName) {
        if (!tools || tools.length === 0) {
            $('#toolPreviewCard').hide();
            return;
        }
        var html = '<div style="margin-bottom:10px;font-size:13px;color:#666;">服务器 <b>' + escapeHtml(serverName) + '</b> 提供的工具（对话中以命名空间形式可用）：</div>';
        $.each(tools, function (i, t) {
            html += '<div style="padding:8px 0;border-bottom:1px solid #f2f2f2;">' +
                '<code style="color:#1677ff;">mcp__' + escapeHtml(serverName) + '__' + escapeHtml(t.name) + '</code>' +
                '<div style="color:#666;font-size:12px;margin-top:3px;">' + escapeHtml(t.description || '（无描述）') + '</div>' +
                '</div>';
        });
        $('#toolPreviewBody').html(html);
        $('#toolPreviewCard').show();
    }

    window.mcpToggle = function (id) {
        $.post(API + '/' + id + '/toggle', {}, function (res) {
            if (res.code === 0) {
                layer.msg(res.message || '已更新', { icon: 1 });
                loadServers();
            } else {
                layer.msg(res.message || '操作失败', { icon: 2 });
            }
        });
    };

    window.mcpDelete = function (id) {
        var s = findServer(id);
        layer.confirm('删除后该服务器的工具将立即从 AI 可用工具中移除，确认删除「' + (s ? s.name : id) + '」？', { icon: 3 }, function (idx) {
            layer.close(idx);
            $.ajax({
                url: API + '/' + id,
                type: 'DELETE',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', { icon: 1 }, function () { loadServers(); });
                    } else {
                        layer.msg(res.message || '删除失败', { icon: 2 });
                    }
                }
            });
        });
    };

    /**
     * 新增 / 编辑表单
     */
    window.mcpAdd = function () { openForm(null); };
    $('#btnAddServer').on('click', function () { openForm(null); });
    window.mcpEdit = function (id) { openForm(findServer(id)); };

    function openForm(server) {
        var isEdit = server !== null && server !== undefined;
        var masked = isEdit ? (server.headers_masked || {}) : {};
        var headerLines = '';
        $.each(masked, function (k, v) { headerLines += k + ': ' + v + '\n'; });

        var html = '' +
            '<div class="layui-form" style="padding:20px 25px 5px;">' +
            '  <div class="layui-form-item">' +
            '    <label class="layui-form-label">服务器标识</label>' +
            '    <div class="layui-input-block">' +
            '      <input type="text" id="f_name" class="layui-input" placeholder="如 octop（小写字母/数字/连字符）" value="' + escapeHtml(isEdit ? server.name : '') + '" ' + (isEdit ? 'readonly' : '') + '>' +
            '      <div class="tips">命名空间前缀，工具将以 mcp__标识__工具名 形式呈现' + (isEdit ? '（编辑时不可修改）' : '') + '</div>' +
            '    </div>' +
            '  </div>' +
            '  <div class="layui-form-item">' +
            '    <label class="layui-form-label">端点地址</label>' +
            '    <div class="layui-input-block">' +
            '      <input type="text" id="f_endpoint" class="layui-input" placeholder="https://example.com/mcp" value="' + escapeHtml(isEdit ? server.endpoint_url : '') + '">' +
            '      <div class="tips">必须为 https，或本机回环 http（http://127.0.0.1 或 http://localhost）</div>' +
            '    </div>' +
            '  </div>' +
            '  <div class="layui-form-item">' +
            '    <label class="layui-form-label">鉴权头</label>' +
            '    <div class="layui-input-block">' +
            '      <textarea id="f_headers" class="layui-textarea" rows="3" placeholder="每行一条，格式 Header: 值&#10;如 Authorization: Bearer xxx"></textarea>' +
            '      <div class="tips">可选。加密存储；编辑时留空表示不修改已有鉴权头，填写则整体替换。</div>' +
            '    </div>' +
            '  </div>' +
            '  <div class="layui-form-item">' +
            '    <label class="layui-form-label">超时（秒）</label>' +
            '    <div class="layui-input-inline" style="width:120px;">' +
            '      <input type="number" id="f_timeout" class="layui-input" min="1" max="300" value="' + (isEdit ? server.timeout_seconds : 30) + '">' +
            '    </div>' +
            '    <div class="layui-input-inline" style="width:auto;">' +
            '      <input type="checkbox" id="f_enabled" lay-skin="switch" lay-text="启用|禁用" ' + ((!isEdit || server.enabled) ? 'checked' : '') + '>' +
            '    </div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: isEdit ? '编辑 MCP 服务器' : '新增 MCP 服务器',
            area: ['620px', 'auto'],
            content: html,
            btn: ['保存', '取消'],
            success: function () {
                layui.form.render();
            },
            yes: function (idx) {
                var name = $.trim($('#f_name').val());
                var endpoint = $.trim($('#f_endpoint').val());
                var timeout = parseInt($('#f_timeout').val(), 10) || 30;
                var enabled = $('#f_enabled').is(':checked') ? 1 : 0;

                if (!name || !endpoint) {
                    layer.msg('请填写服务器标识与端点地址', { icon: 2 });
                    return;
                }

                var payload = {
                    name: name,
                    transport_type: 'http',
                    endpoint_url: endpoint,
                    timeout_seconds: timeout,
                    enabled: enabled
                };

                // 鉴权头：逐行解析 Header: value
                var raw = $.trim($('#f_headers').val());
                if (raw !== '') {
                    var headers = {};
                    var bad = false;
                    $.each(raw.split('\n'), function (i, line) {
                        line = $.trim(line);
                        if (line === '') { return; }
                        var pos = line.indexOf(':');
                        if (pos <= 0) { bad = true; return false; }
                        var key = $.trim(line.substring(0, pos));
                        var val = $.trim(line.substring(pos + 1));
                        if (key === '' || val === '') { bad = true; return false; }
                        headers[key] = val;
                    });
                    if (bad) {
                        layer.msg('鉴权头格式不正确，应为「名称: 值」每行一条', { icon: 2 });
                        return;
                    }
                    payload.headers = headers;
                }

                var url = isEdit ? (API + '/' + server.id) : API;
                var method = isEdit ? 'PUT' : 'POST';

                $.ajax({
                    url: url,
                    type: method,
                    data: JSON.stringify(payload),
                    contentType: 'application/json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.close(idx);
                            layer.msg(res.message || '保存成功', { icon: 1 }, function () { loadServers(); });
                        } else {
                            layer.msg(res.message || '保存失败', { icon: 2 });
                        }
                    },
                    error: function (xhr) {
                        var msg = '保存失败';
                        try { msg = (JSON.parse(xhr.responseText) || {}).message || msg; } catch (e) {}
                        layer.msg(msg, { icon: 2 });
                    }
                });
            }
        });
    }

    // ===== 本地服务 MCP 无缝接入 =====

    function renderLsBanner(state) {
        var banner = $('#lsBanner'), text = $('#lsBannerText'), btn = $('#lsBannerBtn');
        if (!state.installed || !state.enabled) { banner.hide(); return; }

        banner.show();
        btn.empty();
        if (state.integrated) {
            banner.attr('class', 'ls-banner ls-banner-on');
            text.html('<i class="fa fa-check-circle"></i>已接入本地服务 MCP：<b>' + escapeHtml(state.endpoint) + '</b>（' + state.tool_count + ' 个工具）');
            btn.html('<button type="button" class="layui-btn layui-btn-xs" id="btnLsResync"><i class="fa fa-refresh"></i> 重新同步</button>');
            $('#btnLsResync').on('click', function () {
                var server = null;
                $.each(serversCache, function (i, s) { if (s.name === 'local-service') { server = s; return false; } });
                if (server) { window.mcpSync(server.id); } else { layer.msg('未找到 local-service 服务器记录', { icon: 2 }); }
            });
            return;
        }
        if (!state.mcp_ready) {
            banner.attr('class', 'ls-banner ls-banner-warn');
            text.html('<i class="fa fa-exclamation-circle"></i>检测到本地服务已启用，但其 MCP 服务未开启——一键接入将自动开启并完成全部配置');
        } else {
            banner.attr('class', 'ls-banner ls-banner-ready');
            text.html('<i class="fa fa-plug"></i>检测到本地服务 MCP 可用：' + escapeHtml(state.endpoint) + '，可一键接入本机操作能力');
        }
        btn.html('<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" id="btnLsIntegrate"><i class="fa fa-bolt"></i> 一键接入</button>');
        $('#btnLsIntegrate').on('click', integrateLocalService);
    }

    function detectLocalService() {
        $.get(API + '/local-service/detect', function (res) {
            if (res.code === 0) { renderLsBanner(res.data || {}); }
        });
    }

    function integrateLocalService() {
        var loadIdx = layer.load(1, { content: '正在接入...' });
        $.post(API + '/local-service/integrate', {}, function (res) {
            layer.close(loadIdx);
            if (res.code === 0) {
                layer.msg('已接入本地服务 MCP，发现 ' + (res.data.tool_count || 0) + ' 个工具（新工具默认需人工审批）', { icon: 1 });
                loadServers();
                detectLocalService();
            } else {
                layer.msg(res.message || '接入失败', { icon: 2 });
            }
        }).fail(function () {
            layer.close(loadIdx);
            layer.msg('接入请求失败，请重试', { icon: 2 });
        });
    }

    loadServers();
    detectLocalService();
});
</script>
</body>
</html>
