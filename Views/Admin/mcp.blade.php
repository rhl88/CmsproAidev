<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - MCP 服务器</title>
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
        .tool-chip { display: inline-block; padding: 2px 8px; margin: 2px 4px 2px 0; background: #f4f7fb; border: 1px solid #e2e8f0; border-radius: 3px; font-size: 12px; color: #4a5568; }
        .mcp-empty { text-align: center; color: #999; padding: 30px; font-size: 13px; }
        .err-text { color: #f56c6c; font-size: 12px; word-break: break-all; }
        .ls-banner { display: none; align-items: center; justify-content: space-between; padding: 10px 20px; border: 1px solid var(--border, #ebeef5); border-radius: 4px; margin-bottom: 20px; font-size: 13px; }
        .ls-banner .ls-text i { margin-right: 6px; }
        .ls-banner-ready { background: #f0f7ff; border-color: #b3d8ff; color: #1e5fb3; }
        .ls-banner-warn { background: #fdf6ec; border-color: #f5dab1; color: #b88230; }
        .ls-banner-on { background: #f0f9eb; border-color: #c2e7b0; color: #4c8c3c; }
    </style>
</head>
<body class="pear-container">
<div class="page-toolbar">
    <div class="toolbar-title"><i class="fa fa-plug"></i>MCP 服务器</div>
</div>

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

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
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

    function humanSize() { return ''; }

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