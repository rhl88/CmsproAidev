<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - 模型管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .pear-container { margin: 0px; }
        .page-toolbar { padding: 15px 20px; border-bottom: 1px solid var(--border, #ebeef5); display: flex; justify-content: space-between; align-items: center; }
        .page-toolbar .toolbar-title { font-size: 16px; font-weight: 600; color: var(--text-1, #333); }
        .page-toolbar .toolbar-title i { margin-right: 6px; color: var(--global-primary-color); }
        /* 标题问号提示图标 */
        .toolbar-title .help-icon { margin-left: 6px; font-size: 14px; color: #999; cursor: pointer; vertical-align: middle; }
        .toolbar-title .help-icon:hover { color: var(--global-primary-color); }
        .page-toolbar .toolbar-actions { display: flex; gap: 10px; }
        .model-form .tips { color: #999; font-size: 12px; padding-top: 4px; }
        .model-form .layui-form-label { white-space: nowrap; }
        .api-key-status { font-size: 12px; color: #999; margin-left: 8px; }
        .api-key-status.set { color: var(--green, #52c41a); }
        .channel-tips { padding: 10px 20px; font-size: 12px; color: #666; background: #f8f9fb; border-bottom: 1px solid var(--border, #ebeef5); line-height: 1.8; }
        .channel-tips .tag { display: inline-block; padding: 1px 8px; margin-right: 6px; border-radius: 3px; background: #e6f4ff; color: #1677ff; font-size: 12px; }
        .usage-cell { font-size: 12px; color: #666; line-height: 1.7; }
        .usage-cell .usage-num { color: #1677ff; font-weight: 600; }
        .usage-cell .usage-tokens { color: #999; }
        .free-key { color: var(--green, #52c41a); }
        .muted { color: #999; }
        .form-actions { text-align: right; }
        .form-actions .layui-btn + .layui-btn { margin-left: 10px; }
        /* 模型标识 + 获取模型按钮 */
        .model-input-group { display: flex; gap: 8px; }
        .model-input-group .layui-input { flex: 1; }
        /* 模型详情弹层 */
        .model-detail { padding: 15px 25px; }
        .detail-row { display: flex; padding: 8px 0; border-bottom: 1px dashed var(--border, #ebeef5); font-size: 13px; }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { width: 110px; color: #999; flex-shrink: 0; }
        .detail-value { flex: 1; color: #333; word-break: break-all; }
        .detail-usage-title { padding: 12px 25px 4px; font-size: 13px; font-weight: 600; color: #1677ff; border-top: 1px solid var(--border, #ebeef5); margin-top: 8px; }
        /* 获取模型选择弹层 */
        .fetch-models-wrap { padding: 15px 20px; }
        .fetch-models-search { margin-bottom: 10px; }
        .fetch-models-list { max-height: 320px; overflow-y: auto; border: 1px solid var(--border, #ebeef5); border-radius: 4px; }
        .fetch-model-item { padding: 8px 12px; font-size: 13px; cursor: pointer; border-bottom: 1px solid var(--border, #ebeef5); }
        .fetch-model-item:last-child { border-bottom: none; }
        .fetch-model-item:hover { background: #f0f7ff; color: #1677ff; }
        .fetch-models-empty { text-align: center; color: #999; padding: 20px; font-size: 13px; }
        /* 名称列默认标记 */
        .model-name-cell { display: inline-flex; align-items: center; gap: 6px; }
        .model-name-cell .model-name { font-size: 13px; color: #333; }
        .model-default-tag { font-size: 11px; line-height: 1; padding: 2px 6px; border-radius: 3px; background: #e6f4ff; color: #1677ff; border: 1px solid #91caff; cursor: pointer; white-space: nowrap; }
        .model-default-tag.is-default { background: #f6ffed; color: #52c41a; border-color: #b7eb8f; cursor: default; }
        .model-default-tag:hover:not(.is-default) { background: #1677ff; color: #fff; border-color: #1677ff; }
        /* 非默认模型的「设为默认」标签默认隐藏，行悬停时显示 */
        .model-default-tag:not(.is-default) { visibility: hidden; }
        .layui-table-body tr:hover .model-default-tag:not(.is-default) { visibility: visible; }
        /* 名称列复制按钮（非内置模型，行悬停时显示） */
        .model-copy-tag { font-size: 13px; color: #999; cursor: pointer; visibility: hidden; }
        .layui-table-body tr:hover .model-copy-tag { visibility: visible; }
        .model-copy-tag:hover { color: #1677ff; }
        /* 免费模型汇总行展开箭头 */
        .group-caret { color: #1677ff; margin-left: 4px; font-style: normal; }
        .model-group-toggle { cursor: pointer; }
        .model-group-toggle:hover .free-key { text-decoration: underline; }
        /* 可用工具 Tab 卡片样式 */
        .tool-settings-header { padding: 15px 20px 5px; }
        .tool-settings-title { font-size: 15px; font-weight: 600; color: #333; }
        .tool-settings-desc { font-size: 12px; color: #999; margin-top: 4px; }
        .tool-settings-grid { padding: 15px 20px; display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 12px; }
        .tool-settings-card { border: 1px solid var(--border, #e6e6e6); border-radius: 8px; padding: 14px 16px; transition: all 0.2s; }
        .tool-settings-card:hover { border-color: var(--global-primary-color, #1890ff); box-shadow: 0 2px 8px rgba(24,144,255,0.08); }
        .tsc-name { font-size: 14px; font-weight: 600; color: #333; font-family: Consolas, monospace; }
        .tsc-desc { font-size: 12px; color: #999; margin-top: 6px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tsc-switch { margin-top: 10px; }
        /* 原生开关样式（不依赖 layui form 模块的 switch 渲染） */
        .tsc-switch-label { position: relative; display: inline-block; width: 40px; height: 22px; cursor: pointer; }
        .tsc-switch-label input { opacity: 0; width: 0; height: 0; }
        .tsc-switch-slider { position: absolute; inset: 0; background: #ccc; border-radius: 22px; transition: all 0.2s; }
        .tsc-switch-slider::before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; top: 3px; background: #fff; border-radius: 50%; transition: all 0.2s; }
        .tsc-switch-label input:checked + .tsc-switch-slider { background: var(--global-primary-color, #1890ff); }
        .tsc-switch-label input:checked + .tsc-switch-slider::before { transform: translateX(18px); }
        /* 审批模式选择（TRAE 式分级审批）：原生下拉，避免 layui 动态渲染问题 */
        .tsc-approval { margin-top: 10px; display: flex; align-items: center; gap: 8px; }
        .tsc-approval-label { font-size: 12px; color: #666; flex-shrink: 0; }
        .tsc-approval select { flex: 1; min-width: 0; height: 26px; padding: 0 6px; border: 1px solid #d9d9d9; border-radius: 4px; font-size: 12px; color: #333; background: #fff; cursor: pointer; }
        .tsc-approval select:focus { outline: none; border-color: var(--global-primary-color, #1890ff); }
        .tsc-approval select option.appirm { color: #d46b08; }
        /* run_command 白名单命令分组（默认收起，点击展开） */
        .tsc-commands-toggle { margin-top: 10px; font-size: 12px; color: var(--global-primary-color, #1890ff); cursor: pointer; user-select: none; }
        .tsc-commands-toggle i { margin-left: 4px; transition: transform 0.2s; }
        .tsc-commands-toggle.open i { transform: rotate(90deg); }
        .tsc-commands { display: none; margin-top: 8px; padding-top: 8px; border-top: 1px dashed var(--border, #e6e6e6); }
        .tsc-commands.show { display: block; }
        .tsc-cmd-group { margin-bottom: 8px; }
        .tsc-cmd-group:last-child { margin-bottom: 0; }
        .tsc-cmd-group-title { font-size: 12px; font-weight: 600; color: #666; margin-bottom: 4px; }
        .tsc-cmd-tags { display: flex; flex-wrap: wrap; gap: 4px; }
        .tsc-cmd-tag { display: inline-block; padding: 1px 8px; border-radius: 3px; background: #f0f7ff; color: #1677ff; font-size: 11px; font-family: Consolas, monospace; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="layui-tab layui-tab-brief" lay-filter="modelPageTab">
                <ul class="layui-tab-title">
                    <li class="layui-this">模型列表</li>
                    <li>可用工具</li>
                </ul>
                <div class="layui-tab-content">
                    <div class="layui-tab-item layui-show">
            <div class="page-toolbar">
                <div class="toolbar-title"><i class="fa fa-cog"></i> 模型管理<i class="fa fa-question-circle help-icon" id="btnModelHelp" title="查看渠道说明"></i></div>
                <div class="toolbar-actions">
                    <button class="layui-btn layui-btn-sm" id="btnAdd" data-permission="cmspro.aidev.manage"><i class="layui-icon layui-icon-add-1"></i> 新建模型</button>
                    <button class="layui-btn layui-btn-sm layui-btn-primary" id="btnSyncBuiltin" data-permission="cmspro.aidev.manage"><i class="fa fa-refresh"></i> 刷新模型</button>
                    <button class="layui-btn layui-btn-sm layui-btn-primary" id="btnRefresh"><i class="layui-icon layui-icon-refresh"></i> 刷新</button>
                </div>
            </div>
            <table id="modelTable" lay-filter="modelTable"></table>
                    </div>
                    <div class="layui-tab-item" id="toolSettingsTab">
                        <div class="tool-settings-header">
                            <div class="tool-settings-title">启用/禁用 AI 助手可用的工具</div>
                            <div class="tool-settings-desc">禁用的工具将不会出现在对话的工具调用列表中</div>
                        </div>
                        <div id="toolSettingsList" class="tool-settings-grid">
                            <div style="color:#999;padding:20px;">加载中...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 操作列模板 -->
<script type="text/html" id="modelActionsTpl">
@verbatim
{{# if(d.is_group){ }}
-
{{# } else if(d.is_builtin === 1){ }}
<span class="layui-badge layui-bg-blue" title="系统内置免费模型，不可编辑">内置</span>
{{# } else { }}
<button class="layui-badge layui-btn layui-btn-xs" lay-event="edit">编辑</button>
{{# } }}
{{# if(d.is_builtin !== 1 && !d.is_group){ }}
<button class="layui-badge layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</button>
{{# } }}
@endverbatim
</script>

<!-- 渠道用量模板 -->
<script type="text/html" id="usageTpl">
@verbatim
{{# if(d.channel){ }}
<div class="usage-cell">
    {{# if(d.usage.hour_limit > 0){ }}
    <div>小时：<span class="usage-num"> {{d.usage.hour_requests}} / {{d.usage.hour_limit}}</span></div>
    {{# } }}
    {{# if(d.usage.day_limit > 0){ }}
    <div>今日：<span class="usage-num"> {{d.usage.day_requests}} / {{d.usage.day_limit}}</span></div>
    {{# } else { }}
    <div>今日：<span class="usage-num"> {{d.usage.day_requests}}</span></div>
    {{# } }}
    {{# if(d.usage.day_tokens > 0){ }}
    <div class="usage-tokens">Token：{{d.usage.day_tokens}}</div>
    {{# } }}
</div>
{{# } else { }}
<span class="muted">-</span>
{{# } }}
@endverbatim
</script>

<!-- API Key 状态模板 -->
<script type="text/html" id="apiKeyTpl">
@verbatim
{{# if(d.has_api_key){ }}
<span class="api-key-status set"><i class="fa fa-check-circle"></i> 已设置</span>
{{# } else { }}
<span class="api-key-status"><i class="fa fa-times-circle"></i> 未设置</span>
{{# } }}
@endverbatim
</script>

<!-- 状态模板（开关按钮） -->
<script type="text/html" id="statusTpl">
@verbatim
{{# if(d.is_group){ }}
-
{{# } else { }}
<input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="modelStatus" data-id="{{d.id}}"{{# if(d.status === 1){ }} checked{{# } }}>
{{# } }}
@endverbatim
</script>

<!-- 支持图片模板 -->
<script type="text/html" id="visionTpl">
@verbatim
{{# if(d.is_group){ }}
-
{{# } else if(d.supports_vision === 1){ }}
<span class="layui-badge layui-bg-blue">支持</span>
{{# } else { }}
<span class="layui-badge layui-bg-gray">不支持</span>
{{# } }}
@endverbatim
</script>

<!-- 工具支持模板 -->
<script type="text/html" id="toolsTpl">
@verbatim
{{# if(d.is_group){ }}
-
{{# } else if(d.supports_tools === 1){ }}
<span class="layui-badge layui-bg-blue">支持</span>
{{# } else { }}
<span class="layui-badge layui-bg-gray">不支持</span>
{{# } }}
@endverbatim
</script>

<!-- 新建/编辑模型弹窗 -->
<div id="modelFormDialog" style="display: none; padding: 0;">
    <form class="layui-form model-form" lay-filter="modelForm" style="padding: 20px 30px;">
        <input type="hidden" name="id">
        <div class="layui-form-item">
            <label class="layui-form-label">名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" required lay-verify="required" placeholder="如：默认对话模型" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">提供商</label>
            <div class="layui-input-block">
                <select name="provider" lay-filter="provider">
                    <option value="openai">OpenAI</option>
                    <option value="deepseek">DeepSeek</option>
                    <option value="custom">自定义</option>
                    <option value="tavily">Tavily（联网搜索）</option>
                    <option value="searxng">SearXNG（联网搜索）</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item search-provider-tip" style="display:none;">
            <div class="layui-input-block">
                <div class="tips" style="color:#16b777;">联网搜索模型：对话页开启「联网搜索」后，AI 需要最新信息时自动调用此搜索服务。不会出现在对话模型下拉中。</div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">API 地址</label>
            <div class="layui-input-block">
                <input type="text" name="api_base" placeholder="留空使用提供商默认地址" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">模型标识</label>
            <div class="layui-input-block model-input-group">
                <input type="text" name="model" required lay-verify="required" placeholder="如：gpt-4o、deepseek-chat" class="layui-input">
                <button type="button" class="layui-btn layui-btn-primary" id="btnFetchModels">获取模型</button>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">API Key</label>
            <div class="layui-input-block">
                <input type="text" name="api_key" placeholder="留空表示不修改" class="layui-input" autocomplete="off">
                <div class="tips">明文显示，系统将加密存储。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">最大 Token</label>
            <div class="layui-input-block">
                <input type="number" name="max_tokens" value="4000" min="100" placeholder="如：4000" class="layui-input">
                <div class="tips">单次AI响应的最大Token数量，留空使用模型默认值，建议 4000-16000。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">创造性参数</label>
            <div class="layui-input-block">
                <input type="number" name="temperature" value="0.7" min="0" max="2" step="0.1" placeholder="0-2 之间" class="layui-input">
                <div class="tips">0-2之间，越高越有创造性，越低越精确。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">采样参数</label>
            <div class="layui-input-block">
                <input type="number" name="top_p" value="1.0" min="0" max="1" step="0.05" placeholder="0-1 之间" class="layui-input">
                <div class="tips">核采样top_p，0-1之间；小于1时随请求下发，1.0表示不限制。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">上下文窗口</label>
            <div class="layui-input-block">
                <input type="number" name="context_length" value="128000" min="1000" placeholder="如：128000" class="layui-input">
                <div class="tips">模型上下文窗口Token数，用于估算会话占用，超限时自动压缩历史。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">工具轮次上限</label>
            <div class="layui-input-block">
                <input type="number" name="tool_rounds_limit" value="10" min="1" max="100" placeholder="如：10" class="layui-input">
                <div class="tips">单次对话允许的最大工具调用轮次，达到上限后注入收尾提示让模型总结。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">RPM 上限</label>
            <div class="layui-input-block">
                <input type="number" name="rpm_limit" value="0" min="0" placeholder="0 不限制" class="layui-input">
                <div class="tips">每分钟最大请求数，0表示不限制；设置后自动匀速放行，缓解429限流。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">请求超时(秒)</label>
            <div class="layui-input-block">
                <input type="number" name="timeout_seconds" value="120" min="10" max="600" placeholder="如：120" class="layui-input">
                <div class="tips">单次API请求超时秒数，长思考模型建议适当调大。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">429重试次数</label>
            <div class="layui-input-block">
                <input type="number" name="max_retries" value="2" min="0" max="10" placeholder="如：2" class="layui-input">
                <div class="tips">请求被限流(429)时的最大重试次数，采用指数退避并优先遵循Retry-After。</div>
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">支持图片</label>
            <div class="layui-input-block">
                <input type="checkbox" name="supports_vision" lay-skin="switch" lay-text="支持|不支持" value="1">
            </div>
        </div>
        <div class="layui-form-item chat-only">
            <label class="layui-form-label">支持工具</label>
            <div class="layui-input-block">
                <input type="checkbox" name="supports_tools" lay-skin="switch" lay-text="支持|不支持" value="1" checked>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">设为默认</label>
            <div class="layui-input-block">
                <input type="checkbox" name="is_default" lay-skin="switch" lay-text="是|否" value="1">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
            </div>
        </div>
        <div class="layui-form-item form-actions">
            <button class="layui-btn layui-btn-primary" type="button" id="btnCancelForm"><i class="layui-icon layui-icon-close"></i> 取消</button>
            <button class="layui-btn" lay-submit lay-filter="saveModel"><i class="layui-icon layui-icon-ok"></i> 保存</button>
        </div>
    </form>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'layer', 'table', 'form', 'element'], function() {
    var $ = layui.jquery;
    var layer = layui.layer;
    var table = layui.table;
    var form = layui.form;
    var element = layui.element;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/admin/login';
                });
            }
        }
    });

    // 无权限时隐藏操作按钮（应用权限：cmspro.aidev.manage）
    var hidePermButtons = function() {
        $('button[data-permission]').each(function() {
            if (!window.hasPermission || !window.hasPermission($(this).data('permission'))) {
                $(this).hide();
            }
        });
    };
    hidePermButtons();

    var API = {
        list: '/api/admin/cmspro/aidev/models/all',
        save: '/api/admin/cmspro/aidev/models',
        update: function(id) { return '/api/admin/cmspro/aidev/models/' + id; },
        del: function(id) { return '/api/admin/cmspro/aidev/models/' + id; },
        setDefault: function(id) { return '/api/admin/cmspro/aidev/models/' + id + '/default'; }
    };

    // 渲染表格
    function renderTable() {
        table.render({
            elem: '#modelTable',
            url: API.list,
            method: 'GET',
            skin: false,
            parseData: function(res) {
                var raw = res.data || [];
                var customModels = [];
                var builtinModels = [];
                $.each(raw, function(i, m) {
                    if (m.is_builtin === 1) builtinModels.push(m);
                    else customModels.push(m);
                });

                // 无自定义模型时直接展示内置模型（无需折叠汇总行）
                // 有自定义模型时，折叠为一条汇总行；展开时在其后追加全部内置模型行
                var display = customModels.slice();
                if (builtinModels.length) {
                    if (customModels.length === 0) {
                        // 无自定义模型：直接展示内置模型，不显示汇总行
                        display = display.concat(builtinModels);
                    } else {
                        display.push({
                            is_group: true,
                            id: '__group__builtin',
                            name: 'CMSPRO免费模型',
                            provider: 'CMSPRO',
                            builtin_count: builtinModels.length
                        });
                        if (builtinExpanded) {
                            display = display.concat(builtinModels);
                        }
                    }
                }

                return {
                    code: res.code === 0 ? 0 : 1,
                    msg: res.message || '请求失败',
                    data: display
                };
            },
            cols: [[
                { field: 'id', title: 'ID', width: 70, templet: function(d) {
                    if (d.is_group) return '-';
                    return d.id;
                } },
                { field: 'name', title: '名称', minWidth: 240, templet: function(d) {
                    if (d.is_group) {
                        var caret = builtinExpanded ? '▼' : '▶';
                        return '<span class="model-group-toggle" data-toggle-builtin="1"><span class="free-key">' + d.name + '</span> <i class="group-caret">' + caret + '</i></span>';
                    }
                    var tag = '';
                    if (d.is_default === 1) {
                        tag = '<span class="model-default-tag is-default" title="当前默认模型">默认</span>';
                    } else if (d.status === 1) {
                        tag = '<span class="model-default-tag" title="点击设为默认" data-id="' + d.id + '">设为默认</span>';
                    }
                    var copyTag = '';
                    if (d.is_builtin !== 1) {
                        copyTag = '<span class="model-copy-tag" title="复制此模型" data-id="' + d.id + '"><i class="fa fa-files-o"></i></span>';
                    }
                    return '<span class="model-name-cell"><span class="model-name">' + d.name + '</span>' + tag + copyTag + '</span>';
                } },
                { field: 'provider', title: '提供商', width: 100, templet: function(d) {
                    if (d.is_group) return '-';
                    if (d.is_builtin === 1) { return '<span class="free-key">CMSPRO免费</span>'; }
                    return d.provider || '<span class="muted">-</span>';
                } },
                { field: 'api_base', title: 'API 地址', minWidth: 200, templet: function(d) {
                    if (d.is_group) return '-';
                    if (d.is_builtin === 1) { return '<span class="free-key">CMSPRO免费</span>'; }
                    return d.api_base ? d.api_base : '<span class="muted">-</span>';
                } },
                { field: 'has_api_key', title: 'API Key', width: 100, templet: function(d) {
                    if (d.is_group) return '-';
                    if (d.is_builtin === 1) { return '<span class="muted">*****</span>'; }
                    return d.has_api_key ? '<span class="api-key-status set"><i class="fa fa-check-circle"></i> 已设置</span>' : '<span class="api-key-status"><i class="fa fa-times-circle"></i> 未设置</span>';
                } },
                { field: 'max_tokens', title: 'Max Tokens', width: 110, templet: function(d) {
                    if (d.is_group) return '-';
                    return d.max_tokens || '';
                } },
                { field: 'temperature', title: 'Temp', width: 80, templet: function(d) {
                    if (d.is_group) return '-';
                    return d.temperature || '';
                } },
                { field: 'context_length', title: '上下文', width: 100, templet: function(d) {
                    if (d.is_group) return '-';
                    var v = parseInt(d.context_length) || 128000;
                    return v >= 1000 ? (v / 1000) + 'K' : v;
                } },
                { field: 'tool_rounds_limit', title: '工具轮次', width: 100, templet: function(d) {
                    if (d.is_group) return '-';
                    return d.tool_rounds_limit || 10;
                } },
                { field: 'rpm_limit', title: 'RPM', width: 90, templet: function(d) {
                    if (d.is_group) return '-';
                    return d.rpm_limit > 0 ? d.rpm_limit : '<span class="muted">不限</span>';
                } },
                { field: 'supports_vision', title: '图片', width: 90, templet: '#visionTpl' },
                { field: 'supports_tools', title: '工具', width: 90, templet: '#toolsTpl' },
                { field: 'status', title: '状态', width: 90, templet: '#statusTpl' },
                { title: '操作', width: 140, fixed: 'right', toolbar: '#modelActionsTpl' }
            ]],
            defaultToolbar: [],
            page: false,
            done: function(res) {
                // 渲染完成后绑定汇总行点击事件并刷新开关组件
                bindGroupToggle();
                form.render(null, 'modelTable');
            }
        });
    }

    // 免费模型展开状态（刷新后保持）
    var builtinExpanded = false;

    // 绑定「CMSPRO免费模型」汇总行点击，切换展开/收拢
    function bindGroupToggle() {
        $('.model-group-toggle').off('click').on('click', function() {
            builtinExpanded = !builtinExpanded;
            table.reload('modelTable');
        });
    }

    // 加载工具设置列表（模型管理页「可用工具」Tab）
    function loadToolSettings() {
        $.get('/api/admin/cmspro/aidev/tool-settings', function(res) {
            if (res.code !== 0 || !res.data) return;
            var html = '';
            $.each(res.data, function(i, tool) {
                var checked = parseInt(tool.enabled) === 1 ? 'checked' : '';
                var name = $('<div>').text(tool.name).html();
                var desc = $('<div>').text(tool.description || '').html();
                var approvalMode = tool.approval_mode === 'confirm' ? 'confirm' : 'auto';
                // run_command 卡片附加白名单命令分组（默认收起，点击展开）
                var commandsHtml = '';
                if (tool.command_groups && tool.command_groups.length) {
                    var total = 0;
                    var groupsHtml = '';
                    $.each(tool.command_groups, function(j, grp) {
                        total += grp.commands.length;
                        var tags = '';
                        $.each(grp.commands, function(k, cmd) {
                            tags += '<span class="tsc-cmd-tag">' + $('<div>').text(cmd).html() + '</span>';
                        });
                        groupsHtml += '<div class="tsc-cmd-group"><div class="tsc-cmd-group-title">' + $('<div>').text(grp.group).html() + '</div><div class="tsc-cmd-tags">' + tags + '</div></div>';
                    });
                    commandsHtml = '<div class="tsc-commands-toggle" data-toggle="cmd"><i class="fa fa-caret-right"></i>白名单命令（' + total + ' 个）</div>' +
                        '<div class="tsc-commands">' + groupsHtml + '</div>';
                }
                html += '<div class="tool-settings-card">' +
                    '<div class="tsc-name">' + name + '</div>' +
                    '<div class="tsc-desc" title="' + desc + '">' + desc.substring(0, 80) + '</div>' +
                    '<div class="tsc-switch"><label class="tsc-switch-label"><input type="checkbox" class="tool-toggle-check" data-tool="' + name + '" ' + checked + '><span class="tsc-switch-slider"></span></label></div>' +
                    '<div class="tsc-approval">' +
                    '<span class="tsc-approval-label">审批模式</span>' +
                    '<select lay-ignore class="tool-approval-select" data-tool="' + name + '">' +
                    '<option value="auto"' + (approvalMode === 'auto' ? ' selected' : '') + '>自动执行</option>' +
                    '<option value="confirm"' + (approvalMode === 'confirm' ? ' selected' : '') + ' class="appirm">需人工审批</option>' +
                    '</select>' +
                    '</div>' +
                    commandsHtml +
                    '</div>';
            });
            $('#toolSettingsList').html(html || '<div style="color:#999;padding:20px;">暂无工具</div>');
            // 绑定原生 checkbox 切换事件（不依赖 layui form 模块的 switch 渲染）
            bindToolToggle();
            bindToolApproval();
            bindCommandToggle();
        });
    }

    // 白名单命令分组展开/收起（run_command 卡片）
    function bindCommandToggle() {
        $('#toolSettingsList .tsc-commands-toggle').off('click').on('click', function() {
            var $toggle = $(this);
            var $panel = $toggle.siblings('.tsc-commands');
            var open = !$panel.hasClass('show');
            $panel.toggleClass('show', open);
            $toggle.toggleClass('open', open);
        });
    }

    // 工具审批模式切换：auto-自动执行 confirm-对话中挂起等待人工批准（原生 select change 事件）
    function bindToolApproval() {
        $('#toolSettingsList .tool-approval-select').off('change').on('change', function() {
            var toolName = $(this).data('tool');
            var approvalMode = $(this).val();
            $.post('/api/admin/cmspro/aidev/tool-settings/approval', {
                tool_name: toolName,
                approval_mode: approvalMode
            }, function(res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '切换失败', { icon: 2 });
                    loadToolSettings();
                } else {
                    layer.msg(approvalMode === 'confirm' ? '已设为需人工审批' : '已设为自动执行', { icon: 1, time: 1000 });
                }
            }).fail(function() {
                layer.msg('网络错误，切换失败', { icon: 2 });
                loadToolSettings();
            });
        });
    }

    // 工具开关切换：启停 AI 助手可用工具（原生 checkbox change 事件）
    function bindToolToggle() {
        $('#toolSettingsList .tool-toggle-check').off('change').on('change', function() {
            var toolName = $(this).data('tool');
            var enabled = $(this).prop('checked') ? 1 : 0;
            $.post('/api/admin/cmspro/aidev/tool-settings/toggle', {
                tool_name: toolName,
                enabled: enabled
            }, function(res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '切换失败', { icon: 2 });
                    $(this).prop('checked', !enabled);
                } else {
                    layer.msg(enabled ? '已启用' : '已禁用', { icon: 1, time: 1000 });
                }
            });
        });
    }

    renderTable();

    // Tab 切换到「可用工具」时加载工具设置（懒加载，避免页面初始化时多余请求）
    element.on('tab(modelPageTab)', function(data) {
        if (data.index === 1) {
            loadToolSettings();
        }
    });

    // 刷新
    $('#btnRefresh').on('click', function() {
        table.reload('modelTable');
    });

    // 刷新模型：差异化同步内置免费模型（新增/更新/删除）
    $('#btnSyncBuiltin').on('click', function() {
        var $btn = $(this);
        if ($btn.data('syncing')) return;
        $btn.data('syncing', true).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 刷新中...');
        $.post('/api/admin/cmspro/aidev/models/sync-builtin', function(res) {
            $btn.data('syncing', false).prop('disabled', false).html('<i class="fa fa-refresh"></i> 刷新模型');
            if (res.code === 0 && res.data) {
                var d = res.data;
                var parts = [];
                if (d.added > 0) parts.push('新增 ' + d.added);
                if (d.updated > 0) parts.push('更新 ' + d.updated);
                if (d.removed > 0) parts.push('删除 ' + d.removed);
                var msg = parts.length ? ('内置模型已同步：' + parts.join('，')) : '内置模型已是最新，无需更新';
                layer.msg(msg, { icon: 1, time: 2500 });
                table.reload('modelTable');
            } else {
                layer.msg(res.message || '刷新失败', { icon: 2, time: 3000 });
            }
        }).fail(function() {
            $btn.data('syncing', false).prop('disabled', false).html('<i class="fa fa-refresh"></i> 刷新模型');
            layer.msg('刷新请求失败', { icon: 2 });
        });
    });

    // 搜索类 provider 切换联动：隐藏对话专属字段，自动填充搜索配置默认值
    var SEARCH_PROVIDERS = ['tavily', 'searxng'];
    function applyProviderMode($form) {
        var provider = $form.find('select[name="provider"]').val() || 'openai';
        var isSearch = SEARCH_PROVIDERS.indexOf(provider) >= 0;
        $form.find('.chat-only')[isSearch ? 'hide' : 'show']();
        $form.find('.search-provider-tip')[isSearch ? 'show' : 'hide']();
        var $apiBase = $form.find('input[name="api_base"]');
        var $model = $form.find('input[name="model"]');
        if (isSearch) {
            $apiBase.attr('placeholder', provider === 'tavily'
                ? '留空使用默认地址 https://api.tavily.com'
                : '必填：SearXNG 实例地址，如 http://127.0.0.1:8080（需开启 JSON 输出格式）');
            // 搜索模型无模型标识语义：自动填充固定值并放开必填校验
            $model.val(provider === 'tavily' ? 'tavily-search' : 'searxng').removeAttr('lay-verify');
        } else {
            $apiBase.attr('placeholder', '留空使用提供商默认地址');
            $model.attr('lay-verify', 'required').attr('placeholder', '如：gpt-4o、deepseek-chat');
            // 从搜索切回对话时清掉自动填充的固定值，避免误提交
            if ($model.val() === 'tavily-search' || $model.val() === 'searxng') {
                $model.val('');
            }
        }
    }
    form.on('select(provider)', function(data) {
        applyProviderMode($(data.elem).closest('form'));
    });

    // 标题问号：查看渠道说明
    $('#btnModelHelp').on('click', function() {
        layer.open({
            type: 1,
            title: '渠道说明',
            area: ['460px', 'auto'],
            shade: 0.3,
            shadeClose: true,
            content: '<div class="channel-tips" style="border-bottom:none; padding: 15px 20px;">' +
                '<span class="tag">内置免费</span>系统内置免费模型无需密钥，用量按渠道统计（同 IP 全部请求合计）：<br>' +
                'Kilo 限 200 次/小时/IP；Zen 限 100 次/IP/UTC 天。内置模型不可编辑、删除，仅可设为默认。' +
                '</div>'
        });
    });

    // 新建
    $('#btnAdd').on('click', function() {
        openFormDialog({});
    });

    // 取消
    $(document).on('click', '#btnCancelForm', function() {
        layer.closeAll('page');
    });

    // 获取模型：从提供商 API 拉取模型列表，选择后自动填充模型标识
    $(document).on('click', '#btnFetchModels', function() {
        var $btn = $(this);
        var $form = $btn.closest('form');
        var payload = {
            provider: $form.find('select[name="provider"]').val() || 'openai',
            api_base: $form.find('input[name="api_base"]').val() || '',
            api_key: $form.find('input[name="api_key"]').val() || '',
            model_id: $form.find('input[name="id"]').val() || ''
        };
        var loading = layer.load();
        $.post('/api/admin/cmspro/aidev/models/available', payload, function(res) {
            layer.close(loading);
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '获取模型列表失败', { icon: 2, time: 3000 });
                return;
            }
            if (res.data.length === 0) {
                layer.msg('该服务未返回可用模型', { icon: 2 });
                return;
            }
            openModelPicker(res.data, $form);
        }).fail(function() {
            layer.close(loading);
            layer.msg('获取模型请求失败', { icon: 2 });
        });
    });

    // 模型选择弹层（带搜索），选中后填充模型标识
    function openModelPicker(modelList, $form) {
        var html = '<div class="fetch-models-wrap">' +
            '<div class="fetch-models-search"><input type="text" id="fetchModelSearch" class="layui-input" placeholder="输入关键字过滤模型..."></div>' +
            '<div class="fetch-models-list" id="fetchModelList"></div>' +
            '</div>';
        layer.open({
            type: 1,
            title: '选择模型（共 ' + modelList.length + ' 个）',
            area: ['480px', '460px'],
            shade: 0.3,
            shadeClose: true,
            content: html,
            success: function(layero, pickerIndex) {
                var renderList = function(filter) {
                    filter = (filter || '').toLowerCase();
                    var items = modelList;
                    if (filter) {
                        items = $.grep(modelList, function(m) { return m.toLowerCase().indexOf(filter) >= 0; });
                    }
                    var listHtml = '';
                    $.each(items, function(i, m) {
                        listHtml += '<div class="fetch-model-item" data-model="' + m + '">' + m + '</div>';
                    });
                    layero.find('#fetchModelList').html(listHtml || '<div class="fetch-models-empty">无匹配模型</div>');
                };
                renderList('');

                layero.find('#fetchModelSearch').on('input', function() {
                    renderList($(this).val());
                });
                layero.find('#fetchModelList').on('click', '.fetch-model-item', function() {
                    $form.find('input[name="model"]').val($(this).data('model'));
                    // 仅关闭选择层，保留底下的表单弹层
                    layer.close(pickerIndex);
                    layer.msg('已填充模型标识', { icon: 1, time: 800 });
                });
            }
        });
    }

    // 双击行查看模型详情
    table.on('rowDouble(modelTable)', function(obj) {
        if (obj.data.is_group) return;
        showDetailDialog(obj.data);
    });

    // 状态开关切换（无感知更新，仅更新当前行状态，不重新加载表格）
    form.on('switch(modelStatus)', function(obj) {
        var id = $(this).data('id');
        var newStatus = obj.elem.checked ? 1 : 0;
        var $tr = $(obj.elem).closest('tr');
        $.ajax({
            url: API.update(id),
            type: 'PUT',
            data: { status: newStatus },
            success: function(res) {
                if (res.code === 0) {
                    layer.msg(newStatus === 1 ? '已启用' : '已禁用', { icon: 1, time: 1000 });
                    // 更新当前行数据并重渲染，保持滚动位置不变
                    var rowData = table.cache['modelTable'].filter(function(item) { return item.id === id; })[0];
                    if (rowData) {
                        rowData.status = newStatus;
                        table.updateRow('modelTable', { index: $tr.data('index'), data: rowData });
                    }
                } else {
                    layer.msg(res.message || '操作失败', { icon: 2 });
                    // 失败回滚开关状态
                    obj.elem.checked = !obj.elem.checked;
                    form.render('switch');
                }
            },
            error: function() {
                layer.msg('请求失败', { icon: 2 });
                // 失败回滚开关状态
                obj.elem.checked = !obj.elem.checked;
                form.render('switch');
            }
        });
    });

    // 点击名称列「设为默认」标签
    $(document).on('click', '.model-default-tag:not(.is-default)', function() {
        var id = $(this).data('id');
        $.post(API.setDefault(id), function(res) {
            if (res.code === 0) {
                layer.msg('已设为默认', { icon: 1, time: 1000 });
                // 无感刷新：用本地缓存数据重载，过滤掉虚拟汇总行避免 parseData 重复添加
                var cacheData = $.grep(table.cache['modelTable'] || [], function(item) { return !item.is_group; });
                table.reload('modelTable', { data: cacheData });
            } else {
                layer.msg(res.message || '设置失败', { icon: 2 });
            }
        });
    });

    // 点击名称列「复制」图标：复制此模型为一条新记录
    $(document).on('click', '.model-copy-tag', function() {
        var id = $(this).data('id');
        var rowData = table.cache['modelTable'].filter(function(item) { return item.id == id; })[0];
        if (!rowData) return;
        var copyData = $.extend({}, rowData, {
            id: null,
            name: rowData.name + '-副本',
            is_default: 0
        });
        openFormDialog(copyData);
    });

    // 行操作
    table.on('tool(modelTable)', function(obj) {
        var data = obj.data;
        if (data.is_group) return;

        var event = obj.event;

        // 系统内置模型禁止编辑/删除/启停（仅可设为默认）
        if (data.is_builtin === 1 && (event === 'edit' || event === 'del' || event === 'toggleStatus')) {
            layer.msg('系统内置模型不可修改', { icon: 2 });
            return;
        }

        if (event === 'edit') {
            openFormDialog(data);
        } else if (event === 'del') {
            layer.confirm('确定删除模型「' + data.name + '」吗？', { title: '删除确认', icon: 3 }, function(index) {
                layer.close(index);
                $.ajax({
                    url: API.del(data.id),
                    type: 'DELETE',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            table.reload('modelTable');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    }
                });
            });
        }
    });

    // 双击行：模型详情弹层（含系统模型渠道用量详情）
    function showDetailDialog(d) {
        var isBuiltin = d.is_builtin === 1;
        var rows = [
            ['名称', d.name],
            ['提供商', isBuiltin ? 'CMSPRO' : d.provider],
            ['模型标识', d.model],
            ['API 地址', isBuiltin ? 'CMSPRO免费' : (d.api_base || '-')],
            ['API Key', isBuiltin ? '*****' : (d.api_key || '未设置')],
            ['Max Tokens', d.max_tokens],
            ['创造性参数', d.temperature],
            ['采样参数', d.top_p],
            ['上下文窗口', d.context_length],
            ['工具轮次上限', d.tool_rounds_limit],
            ['RPM上限', d.rpm_limit > 0 ? d.rpm_limit : '不限'],
            ['请求超时', d.timeout_seconds + ' 秒'],
            ['429重试次数', d.max_retries],
            ['支持图片', d.supports_vision === 1 ? '支持' : '不支持'],
            ['支持工具', d.supports_tools === 1 ? '支持' : '不支持'],
            ['状态', d.status === 1 ? '<span class="layui-badge layui-bg-green">启用</span>' : '<span class="layui-badge">禁用</span>'],
            ['默认模型', d.is_default === 1 ? '是' : '否'],
            ['系统内置', isBuiltin ? '是（不可编辑/删除）' : '否'],
            ['创建时间', d.create_time || '-']
        ];
        var html = '<div class="model-detail">';
        $.each(rows, function(i, row) {
            html += '<div class="detail-row"><div class="detail-label">' + row[0] + '</div><div class="detail-value">' + row[1] + '</div></div>';
        });
        html += '</div>';

        // 渠道用量详情（系统内置模型必显；自定义模型无渠道不显示）
        if (d.channel) {
            var u = d.usage || {};
            var usageRows = [
                ['渠道', (d.channel_name || d.channel)],
                ['小时请求', u.hour_limit > 0 ? (u.hour_requests + ' / ' + u.hour_limit) : '不限'],
                ['今日请求', u.day_limit > 0 ? (u.day_requests + ' / ' + u.day_limit) : (u.day_requests || 0)]
            ];
            html += '<div class="detail-usage-title"><i class="fa fa-bar-chart"></i> 渠道用量（同 IP 全部请求合计）</div>';
            html += '<div class="model-detail">';
            $.each(usageRows, function(i, row) {
                html += '<div class="detail-row"><div class="detail-label">' + row[0] + '</div><div class="detail-value">' + row[1] + '</div></div>';
            });
            html += '<div class="detail-row"><div class="detail-label">今日 Token</div><div class="detail-value">' + (u.day_tokens || 0) + '</div></div>';
            html += '</div>';
        }

        layer.open({
            type: 1,
            title: '模型详情 - ' + d.name,
            area: ['520px', '560px'],
            shade: 0.3,
            shadeClose: true,
            content: html
        });
    }

    // 打开表单弹窗
    function openFormDialog(data) {
        var isEdit = !!data.id;
        layer.open({
            type: 1,
            title: isEdit ? '编辑模型' : '新建模型',
            area: ['600px', '560px'],
            shade: 0.3,
            shadeClose: true,
            content: $('#modelFormDialog').html(),
            success: function(layero) {
                var $form = layero.find('form');
                // 有数据时填充表单（编辑和复制均走此分支，新建时 data 为空对象跳过）
                if (data && Object.keys(data).length > 0) {
                    $form.find('input[name="id"]').val(data.id || '');
                    $form.find('input[name="name"]').val(data.name || '');
                    $form.find('input[name="model"]').val(data.model || '');
                    $form.find('input[name="api_base"]').val(data.api_base || '');
                    $form.find('input[name="api_key"]').val(data.api_key || '');
                    $form.find('input[name="max_tokens"]').val(data.max_tokens || 4000);
                    $form.find('input[name="temperature"]').val(data.temperature || 0.7);
                    $form.find('input[name="top_p"]').val(data.top_p != null ? data.top_p : 1.0);
                    $form.find('input[name="context_length"]').val(data.context_length || 128000);
                    $form.find('input[name="tool_rounds_limit"]').val(data.tool_rounds_limit || 10);
                    $form.find('input[name="rpm_limit"]').val(data.rpm_limit || 0);
                    $form.find('input[name="timeout_seconds"]').val(data.timeout_seconds || 120);
                    $form.find('input[name="max_retries"]').val(data.max_retries || 2);
                    $form.find('select[name="provider"]').val(data.provider || 'openai');
                    $form.find('input[name="supports_vision"]').prop('checked', data.supports_vision === 1);
                    $form.find('input[name="supports_tools"]').prop('checked', data.supports_tools === 1);
                    $form.find('input[name="is_default"]').prop('checked', data.is_default === 1);
                    $form.find('input[name="status"]').prop('checked', data.status === 1);
                }
                // 按 provider 应用表单模式（搜索类隐藏对话专属字段；编辑搜索模型时保留其 model 值）
                applyProviderMode($form);
                if (data && (data.provider === 'tavily' || data.provider === 'searxng') && data.model) {
                    $form.find('input[name="model"]').val(data.model);
                }
                form.render(null, 'modelForm');
            }
        });
    }

    // 保存
    form.on('submit(saveModel)', function(data) {
        var field = data.field;
        var id = field.id;
        var payload = {
            name: field.name,
            provider: field.provider,
            model: field.model,
            api_base: field.api_base || null,
            max_tokens: parseInt(field.max_tokens) || 4000,
            temperature: parseFloat(field.temperature) || 0.7,
            top_p: field.top_p !== '' ? parseFloat(field.top_p) : 1.0,
            context_length: parseInt(field.context_length) || 128000,
            tool_rounds_limit: parseInt(field.tool_rounds_limit) || 10,
            rpm_limit: parseInt(field.rpm_limit) || 0,
            timeout_seconds: parseInt(field.timeout_seconds) || 120,
            max_retries: parseInt(field.max_retries) || 2,
            supports_vision: field.supports_vision === '1' ? 1 : 0,
            supports_tools: field.supports_tools === '1' ? 1 : 0,
            is_default: field.is_default === '1' ? 1 : 0,
            status: field.status === '1' ? 1 : 0
        };
        if (field.api_key) {
            payload.api_key = field.api_key;
        }

        var loading = layer.load();
        if (id) {
            $.ajax({
                url: API.update(id),
                type: 'PUT',
                data: payload,
                success: function(res) {
                    layer.close(loading);
                    if (res.code === 0) {
                        layer.msg('保存成功', { icon: 1, time: 1000 });
                        layer.closeAll('page');
                        table.reload('modelTable');
                    } else {
                        layer.msg(res.message || '保存失败', { icon: 2 });
                    }
                },
                error: function() {
                    layer.close(loading);
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        } else {
            $.post(API.save, payload, function(res) {
                layer.close(loading);
                if (res.code === 0) {
                    layer.msg('创建成功', { icon: 1, time: 1000 });
                    layer.closeAll('page');
                    table.reload('modelTable');
                } else {
                    layer.msg(res.message || '创建失败', { icon: 2 });
                }
            }).fail(function() {
                layer.close(loading);
                layer.msg('请求失败', { icon: 2 });
            });
        }
        return false;
    });
});
</script>
</body>
</html>
