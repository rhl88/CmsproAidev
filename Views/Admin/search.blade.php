<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - 联网搜索设置</title>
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
        .search-setting-wrap { padding: 20px; }
        .search-setting-card { background: #fff; border: 1px solid var(--border, #ebeef5); border-radius: 4px; margin-bottom: 20px; }
        .search-setting-card .card-title { padding: 12px 20px; border-bottom: 1px solid var(--border, #ebeef5); font-size: 14px; font-weight: 600; color: var(--text-1, #333); }
        .search-setting-card .card-title i { margin-right: 6px; color: var(--global-primary-color); }
        .search-setting-card .card-body { padding: 20px 25px; }
        .layui-form .tips { color: #999; font-size: 12px; padding-top: 4px; }
        /* 内置免Key搜索引擎多选框组 */
        .builtin-engine-box { display: flex; flex-wrap: wrap; gap: 4px 20px; padding-top: 8px; }
        .builtin-engine-box .layui-form-checkbox { margin-top: 0; }
        .layui-form-label { white-space: nowrap; }
        .form-actions { text-align: right; padding-top: 10px; }
        .status-bar { display: flex; align-items: center; gap: 8px; padding: 10px 15px; border-radius: 4px; font-size: 13px; margin-bottom: 15px; }
        .status-bar.on { background: #f0f9eb; color: #67c23a; }
        .status-bar.off { background: #f8f9fb; color: #999; }
        /* 测试搜索结果列表 */
        .test-result-list { margin-top: 15px; }
        .test-result-item { padding: 10px 12px; border: 1px solid var(--border, #ebeef5); border-radius: 4px; margin-bottom: 10px; font-size: 13px; }
        .test-result-item .result-title { font-weight: 600; }
        .test-result-item .result-title a { color: #1677ff; text-decoration: none; }
        .test-result-item .result-url { color: #16b777; font-size: 12px; margin: 3px 0; word-break: break-all; }
        .test-result-item .result-content { color: #666; line-height: 1.7; }
        .test-empty { text-align: center; color: #999; padding: 20px; font-size: 13px; }
        /* 连通性测试：逐源抓取状态汇总与结果来源标签 */
        .test-source-summary { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 15px; }
        .test-source-tag { font-size: 12px; padding: 3px 10px; border-radius: 3px; border: 1px solid var(--border, #ebeef5); background: #f8f9fb; color: #999; }
        .test-source-tag.ok { background: #f0f9eb; border-color: #e1f3d8; color: #67c23a; }
        .test-source-tag.fail { background: #fef0f0; border-color: #fde2e2; color: #f56c6c; }
        .test-result-item .result-source { display: inline-block; font-size: 12px; padding: 1px 8px; border-radius: 3px; background: #ecf5ff; color: #1677ff; margin-right: 8px; vertical-align: middle; }
    </style>
</head>
<body class="pear-container">
<div class="page-toolbar">
    <div class="toolbar-title"><i class="fa fa-globe"></i>联网搜索设置</div>
</div>

<div class="search-setting-wrap">
    <div class="search-setting-card">
        <div class="card-title"><i class="fa fa-cog"></i>搜索服务配置</div>
        <div class="card-body">
            <div class="layui-fluid">
                <div class="status-bar off" id="searchStatus">
                    <i class="fa fa-circle-o-notch"></i><span id="searchStatusText">检测中...</span>
                </div>
                <form class="layui-form" id="searchSettingForm" lay-filter="searchSettingForm">
                    <div class="layui-form-item">
                        <label class="layui-form-label">内置搜索源</label>
                        <div class="layui-input-block">
                            <div class="builtin-engine-box" id="builtinEngineBox"></div>
                            <div class="tips">免 API Key 的公开搜索接口，可多选，与下方「搜索服务」并行生效：多源同时启用时结果条数按源均分并跨源去重，单源失败自动跳过。Google 新闻 / 维基百科 / Hacker News 为境外服务，上线前请确认生产环境可访问。</div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">搜索服务</label>
                        <div class="layui-input-block">
                            <select name="provider" lay-filter="provider">
                                <option value="">未启用（关闭联网搜索）</option>
                                <option value="tavily">Tavily（推荐，免费额度每月 1000 次）</option>
                                <option value="searxng">SearXNG（开源自建实例）</option>
                                <option value="baidu">百度搜索（百度智能云 AI 搜索，免费额度每月 1500 次、按天发放）</option>
                            </select>
                            <div class="tips">对话页开启「联网搜索」后，AI 需要最新信息时自动调用所选搜索服务。与对话模型无关，所有模型通用。</div>
                        </div>
                    </div>
                    <div class="layui-form-item provider-only apikey-only" style="display:none;">
                        <label class="layui-form-label">API Key</label>
                        <div class="layui-input-block" style="display:flex;gap:10px;align-items:center;">
                            <input type="text" name="api_key" id="apiKeyInput" placeholder="API Key" class="layui-input" autocomplete="off" style="flex:1;">
                            <div style="display:flex;align-items:center;gap:6px;white-space:nowrap;">
                                <span style="font-size:12px;color:#666;">多Key模式</span>
                                <input type="checkbox" name="is_multi_key" lay-skin="switch" lay-text="开启|关闭" value="1" lay-filter="multiKeySwitch">
                            </div>
                        </div>
                        <div class="tips" style="margin-left:110px;">必填。Tavily 在 <a href="https://app.tavily.com" target="_blank">app.tavily.com</a> 注册获取；百度搜索在 <a href="https://console.bce.baidu.com/iam/#/iam/apikey/list" target="_blank">百度智能云控制台</a> 申请 API Key。系统将加密存储，编辑时留空表示不修改。</div>
                    </div>
                    <div class="layui-form-item provider-only apikey-only" id="multiKeySection" style="display:none;">
                        <label class="layui-form-label">密钥列表</label>
                        <div class="layui-input-block">
                            <div id="multiKeyRows"></div>
                            <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAddKeyRow"><i class="fa fa-plus"></i> 增加密钥</button>
                            <div class="tips">多Key模式：每个密钥可配置次数上限与备注，系统自动使用第一个未用完的密钥，达到上限或失效（认证失败）后自动切换下一个；上限填 0 表示不限次数，已用次数由系统记录、不可编辑。百度搜索免费额度按天发放，可配置多个账号密钥轮换扩容。</div>
                        </div>
                    </div>
                    <div class="layui-form-item provider-only">
                        <label class="layui-form-label">API 地址</label>
                        <div class="layui-input-block">
                            <input type="text" name="api_base" placeholder="Tavily / 百度搜索留空使用默认地址；SearXNG 必填实例地址" class="layui-input">
                            <div class="tips">Tavily 留空使用 https://api.tavily.com；百度搜索留空使用 https://qianfan.baidubce.com/v2/ai_search；SearXNG 必须填写实例地址（如 http://127.0.0.1:8080），且实例需开启 JSON 输出格式。</div>
                        </div>
                    </div>
                    <div class="layui-form-item form-actions">
                        <button type="button" class="layui-btn" id="btnSaveSettings"><i class="fa fa-save"></i> 保存配置</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="search-setting-card">
        <div class="card-title"><i class="fa fa-search"></i>连通性测试</div>
        <div class="card-body">
            <form class="layui-form" onsubmit="return false;">
                <div class="layui-form-item">
                    <label class="layui-form-label">测试关键词</label>
                    <div class="layui-input-block" style="display:flex;gap:10px;">
                        <input type="text" id="testQuery" placeholder="输入关键词测试搜索是否正常，如：PHP 最新版本" class="layui-input" style="flex:1;">
                        <button type="button" class="layui-btn" id="btnTestSearch"><i class="fa fa-play"></i> 测试搜索</button>
                    </div>
                    <div class="tips" style="margin-left:110px;">同时命中已勾选的内置搜索源与下方搜索服务，结果按源标注来源，并逐源显示抓取条数或失败原因。</div>
                </div>
            </form>
            <div class="test-source-summary" id="testSourceSummary"></div>
            <div class="test-result-list" id="testResultList">
                <div class="test-empty">保存配置后，输入关键词进行测试</div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'layer', 'form'], function() {
    var $ = layui.jquery;
    var layer = layui.layer;
    var form = layui.form;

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

    var API = {
        settings: '/api/admin/cmspro/aidev/search-settings',
        test: '/api/admin/cmspro/aidev/search-settings/test'
    };

    // 以 API Key 鉴权的 provider（标识 => 显示名）；SearXNG 只需实例地址，不在此列
    var KEY_PROVIDERS = { tavily: 'Tavily', baidu: '百度搜索' };

    // 各 provider 的密钥输入提示（示例格式不同，避免用户填错）
    var KEY_PLACEHOLDERS = {
        tavily: 'Tavily API Key，如 tvly-xxx',
        baidu: '百度智能云 API Key，如 bce-v3/ALTAK-xxx/xxx'
    };

    // 按 provider 切换字段显示：Tavily / 百度搜索显示 API Key，SearXNG 仅地址
    function applyProviderMode() {
        var provider = $('select[name="provider"]').val() || '';
        $('.provider-only')[provider !== '' ? 'show' : 'hide']();
        $('.apikey-only')[KEY_PROVIDERS[provider] ? 'show' : 'hide']();
        $('#apiKeyInput').attr('placeholder', KEY_PLACEHOLDERS[provider] || 'API Key');
        applyMultiKeyMode();
    }
    form.on('select(provider)', function() {
        applyProviderMode();
    });

    // ============ 多Key模式（与 Aiproxy 渠道表单同构的密钥行管理） ============

    // 多Key模式：创建密钥行（key + 备注 + 次数上限 + 已用只读）
    function createKeyRow(keyValue, remark, maxUses, usedCount) {
        return $('<div class="multi-key-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">' +
            '<input type="text" class="layui-input key-input" placeholder="API密钥" style="flex:1.4;" value="' + escapeHtml(keyValue || '') + '">' +
            '<input type="text" class="layui-input remark-input" placeholder="备注（如：主号）" style="flex:1;" value="' + escapeHtml(remark || '') + '">' +
            '<input type="number" class="layui-input max-uses-input" placeholder="次数上限" min="0" style="width:100px;flex:none;" value="' + (maxUses !== undefined && maxUses !== null ? maxUses : 1000) + '">' +
            '<span class="used-count-tag" style="font-size:12px;color:#999;white-space:nowrap;">已用 ' + (parseInt(usedCount, 10) || 0) + ' 次</span>' +
            '<button type="button" class="layui-btn layui-btn-sm btn-add-key-row"><i class="fa fa-plus"></i></button>' +
            '<button type="button" class="layui-btn layui-btn-danger layui-btn-sm btn-remove-key-row"><i class="fa fa-trash"></i></button>' +
            '</div>');
    }

    // 多Key模式：绑定密钥行事件（+ 在当前行下方新增，删除移除当前行）
    function bindKeyRowEvents($row) {
        $row.find('.btn-add-key-row').on('click', function() {
            var $newRow = createKeyRow();
            bindKeyRowEvents($newRow);
            $row.after($newRow);
        });
        $row.find('.btn-remove-key-row').on('click', function() {
            $row.remove();
        });
    }

    // 多Key模式：追加密钥行
    function addKeyRow(keyValue, remark, maxUses, usedCount) {
        var $row = createKeyRow(keyValue, remark, maxUses, usedCount);
        bindKeyRowEvents($row);
        $('#multiKeyRows').append($row);
    }

    // 收集多Key模式的密钥列表（含备注与次数上限，已用次数由后端按 key 保留）
    function collectMultiKeys() {
        var keys = [];
        $('#multiKeyRows .multi-key-row').each(function() {
            var key = $.trim($(this).find('.key-input').val());
            if (key !== '') {
                keys.push({
                    key: key,
                    remark: $.trim($(this).find('.remark-input').val()),
                    max_uses: parseInt($(this).find('.max-uses-input').val(), 10) || 0
                });
            }
        });
        return keys;
    }

    // 增加密钥按钮
    $('#btnAddKeyRow').on('click', function() {
        addKeyRow();
    });

    // 多Key开关切换：单Key输入与密钥列表互斥显示
    function applyMultiKeyMode() {
        var isMulti = $('input[name="is_multi_key"]').is(':checked');
        var isKeyProvider = !!KEY_PROVIDERS[$('select[name="provider"]').val() || ''];
        $('#apiKeyInput').closest('.layui-input-block').find('#apiKeyInput').prop('disabled', isMulti);
        $('#apiKeyInput').css('opacity', isMulti ? 0.5 : 1);
        $('#multiKeySection')[isMulti && isKeyProvider ? 'show' : 'hide']();
    }
    form.on('switch(multiKeySwitch)', function(obj) {
        var isMulti = obj.elem.checked;
        if (isMulti && $('#multiKeyRows .multi-key-row').length === 0) {
            addKeyRow('', '', 1000, 0);
        }
        applyMultiKeyMode();
    });

    // ============ 内置免Key搜索引擎多选（与 provider 并行，显隐互不影响） ============

    // 内置引擎可选清单（标识 => 显示名），由后端配置注册表下发
    var builtinEngineOptions = {};

    // 渲染内置引擎勾选框，selected 为已启用引擎标识数组
    function renderBuiltinEngines(selected) {
        var html = '';
        $.each(builtinEngineOptions, function(value, label) {
            var checked = $.inArray(value, selected || []) > -1 ? ' checked' : '';
            html += '<input type="checkbox" name="builtin_engines" value="' + value + '" title="' + label + '" lay-skin="primary"' + checked + '>';
        });
        $('#builtinEngineBox').html(html || '<span class="tips">当前无可用内置搜索源</span>');
        form.render('checkbox');
    }

    // 收集已勾选的内置引擎标识
    function collectBuiltinEngines() {
        var engines = [];
        $('#builtinEngineBox input[name="builtin_engines"]:checked').each(function() {
            engines.push($(this).val());
        });
        return engines;
    }

    // 状态栏展示
    function renderStatus(configured) {
        var $bar = $('#searchStatus');
        if (configured) {
            $bar.removeClass('off').addClass('on')
                .html('<i class="fa fa-check-circle"></i><span>联网搜索已启用，对话页开启「联网搜索」开关即可使用</span>');
        } else {
            $bar.removeClass('on').addClass('off')
                .html('<i class="fa fa-circle-o-notch"></i><span>联网搜索未启用：勾选内置搜索源，或选择搜索服务并完成配置</span>');
        }
    }

    // 加载配置
    function loadSettings() {
        $.getJSON(API.settings, function(res) {
            if (res.code !== 0) {
                layer.msg(res.message || '加载配置失败', { icon: 2 });
                return;
            }
            var data = res.data || {};
            // 内置搜索源：可选清单与勾选状态一并回填
            builtinEngineOptions = data.builtin_engine_options || {};
            renderBuiltinEngines(data.builtin_engines || []);
            $('select[name="provider"]').val(data.provider || '');
            $('input[name="api_key"]').val(data.api_key || '');
            $('input[name="api_base"]').val(data.api_base || '');
            // 多Key模式回显：开关 + 密钥行（含已用次数）
            var isMulti = !!data.is_multi_key;
            $('input[name="is_multi_key"]').prop('checked', isMulti);
            $('#multiKeyRows').empty();
            if (isMulti) {
                $.each(data.multi_keys || [], function(i, item) {
                    addKeyRow(item.key || '', item.remark || '', item.max_uses, item.used_count);
                });
            }
            form.render('checkbox');
            form.render('select');
            applyProviderMode();
            renderStatus(!!data.configured);
        });
    }

    // 保存配置
    $('#btnSaveSettings').on('click', function() {
        var provider = $('select[name="provider"]').val() || '';
        var isMulti = $('input[name="is_multi_key"]').is(':checked') && !!KEY_PROVIDERS[provider];
        var apiKey = $.trim($('input[name="api_key"]').val());
        var apiBase = $.trim($('input[name="api_base"]').val());
        var multiKeys = isMulti ? collectMultiKeys() : [];
        var builtinEngines = collectBuiltinEngines();

        // 内置搜索源与搜索服务二者至少启用一项，否则联网搜索完全不可用
        if (provider === '' && builtinEngines.length === 0) {
            layer.msg('请勾选内置搜索源，或选择搜索服务并完成配置', { icon: 2 });
            return;
        }
        if (provider === 'searxng' && apiBase === '') {
            layer.msg('SearXNG 必须填写实例地址', { icon: 2 });
            return;
        }
        if (isMulti && multiKeys.length === 0) {
            layer.msg('多Key模式至少需要填写一个有效密钥', { icon: 2 });
            return;
        }

        var loading = layer.load(1);
        $.post(API.settings, {
            provider: provider,
            api_key: isMulti ? '' : apiKey,
            api_base: apiBase,
            is_multi_key: isMulti ? 1 : 0,
            multi_keys: isMulti ? JSON.stringify(multiKeys) : '[]',
            builtin_engines: JSON.stringify(builtinEngines)
        }, function(res) {
            layer.close(loading);
            if (res.code !== 0) {
                layer.msg(res.message || '保存失败', { icon: 2 });
                return;
            }
            layer.msg('保存成功', { icon: 1 });
            loadSettings();
        }).fail(function() {
            layer.close(loading);
            layer.msg('保存失败，请重试', { icon: 2 });
        });
    });

    // 搜索源标识转显示名：内置引擎取注册表 label，provider 用固定名称
    function sourceLabel(source) {
        var providerNames = { tavily: 'Tavily', searxng: 'SearXNG', baidu: '百度搜索' };
        return builtinEngineOptions[source] || providerNames[source] || source || '未知源';
    }

    // 逐源汇总：成功显示抓到几条，失败显示原因（超时/被墙/无结果同属实际效果）
    function renderSourceSummary(sources) {
        var html = '';
        $.each(sources || [], function(i, item) {
            var ok = !item.error;
            // 错误串自带引擎标识前缀，此处已由标签显示来源，故剥掉避免重复
            var reason = ok ? item.count + ' 条' : String(item.error).replace(item.source + ' ', '');
            html += '<span class="test-source-tag ' + (ok ? 'ok' : 'fail') + '">'
                + escapeHtml(sourceLabel(item.source)) + '：' + escapeHtml(reason)
                + '</span>';
        });
        $('#testSourceSummary').html(html);
    }

    // 测试搜索
    $('#btnTestSearch').on('click', function() {
        var query = $.trim($('#testQuery').val());
        if (query === '') {
            layer.msg('请输入测试关键词', { icon: 2 });
            return;
        }
        var $list = $('#testResultList').html('<div class="test-empty"><i class="fa fa-spinner fa-spin"></i> 搜索中...</div>');
        $('#testSourceSummary').empty();
        $.post(API.test, { query: query }, function(res) {
            var data = res.data || {};
            renderSourceSummary(data.sources);
            if (res.code !== 0) {
                $list.html('<div class="test-empty" style="color:#f56c6c;">' + escapeHtml(res.message || '搜索失败') + '</div>');
                return;
            }
            var html = '';
            $.each(data.results || [], function(i, item) {
                html += '<div class="test-result-item">'
                    + '<div class="result-title"><span class="result-source">' + escapeHtml(sourceLabel(item.source)) + '</span>'
                    + '<a href="' + item.url + '" target="_blank">' + escapeHtml(item.title || '(无标题)') + '</a></div>'
                    + '<div class="result-url"><i class="fa fa-link"></i> ' + escapeHtml(item.url) + '</div>'
                    + '<div class="result-content">' + escapeHtml(item.content || '') + '</div>'
                    + '</div>';
            });
            $list.html(html || '<div class="test-empty">搜索成功但无结果，请更换关键词</div>');
        }).fail(function() {
            $list.html('<div class="test-empty" style="color:#f56c6c;">搜索请求失败，请重试</div>');
        });
    });

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function(c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    loadSettings();
});
</script>
</body>
</html>
