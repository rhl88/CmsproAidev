<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - MCP 服务</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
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
        .form-actions { text-align: right; padding-top: 10px; }
        .mcp-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .mcp-table th, .mcp-table td { padding: 10px 12px; border-bottom: 1px solid var(--border, #ebeef5); text-align: left; }
        .mcp-table th { background: #fafafa; font-weight: 600; color: #333; }
        .mcp-table td.muted { color: #999; }
        .tag { display: inline-block; padding: 1px 8px; border-radius: 3px; font-size: 12px; }
        .tag-on { background: #f0f9eb; color: #67c23a; }
        .tag-off { background: #f8f9fb; color: #999; }
        .tag-high { background: #fef0f0; color: #f56c6c; }
        .tag-mid { background: #fdf6ec; color: #e6a23c; }
        .tag-low { background: #f0f9eb; color: #67c23a; }
        .tool-chip { display: inline-block; padding: 2px 8px; margin: 2px 4px 2px 0; background: #f4f7fb; border: 1px solid #e2e8f0; border-radius: 3px; font-size: 12px; color: #4a5568; }
        .tool-chip .fa { margin-left: 3px; }
        .mcp-empty { text-align: center; color: #999; padding: 30px; font-size: 13px; }
        .endpoint-line { display: flex; align-items: center; gap: 8px; }
        .endpoint-line input { flex: 1; }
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
    <div class="toolbar-title"><i class="fa fa-share-alt"></i>MCP 服务</div>
</div>

<div class="mcp-wrap">
    <div class="tab-btns">
        <button type="button" class="tab-btn active" data-tab="tab-access"><i class="fa fa-paper-plane"></i> 接入与体验</button>
        <button type="button" class="tab-btn" data-tab="tab-security"><i class="fa fa-shield"></i> 安全授权</button>
    </div>

    <!-- Tab 1：接入与体验 -->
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

    <!-- Tab 2：安全授权 -->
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

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script>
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

    // ===== Tab 切换 =====
    $('.tab-btn').on('click', function () {
        $('.tab-btn').removeClass('active');
        $(this).addClass('active');
        $('.tab-panel').removeClass('active');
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
</body>
</html>
