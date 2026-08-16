<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>规则与技能管理 - AI开发助手</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
<link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
<link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
<link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
<link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
<style>
    .manage-container { padding: 20px; }
    .manage-tabs { display: flex; gap: 0; margin-bottom: 20px; border-bottom: 2px solid var(--global-border-color, #e6e6e6); }
    .manage-tab { padding: 10px 24px; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -2px; color: #5f5f5f; font-size: 14px; }
    .manage-tab:hover { color: var(--global-primary-color); }
    .manage-tab.active { color: var(--global-primary-color); border-bottom-color: var(--global-primary-color); font-weight: 600; }
    .manage-panel { display: none; }
    .manage-panel.active { display: block; }
    .builtin-badge { display: inline-block; padding: 2px 8px; border-radius: var(--global-border-radius); font-size: 11px; background: #e8f4ff; color: #1e9fff; margin-left: 6px; cursor: default; }
    .layui-textarea { min-height: 200px; font-family: 'SF Mono', 'Fira Code', monospace; font-size: 13px; line-height: 1.6; }
    .filter-btn { border: 1px solid #e6e6e6; background: #fff; color: #5f5f5f; }
    .filter-btn.active { background: var(--global-primary-color); color: #fff; border-color: var(--global-primary-color); }
    .rule-status-tag { display: inline-block; padding: 2px 8px; border-radius: var(--global-border-radius); font-size: 11px; }
    .rule-status-tag.enabled { background: #e8f8f1; color: #16b777; border: 1px solid #a8e0c1; }
    .rule-status-tag.disabled { background: #feeded; color: #ff5722; border: 1px solid #fccfcf; }
    .manage-tips { color: #999; font-size: 12px; }
    .muted-text { color: #999; font-size: 12px; }
    .manage-empty { text-align: center; }
    .manage-toolbar { display: flex; align-items: center; gap: 10px; margin-bottom: 15px; }
    .manage-toolbar .rule-filter { margin-left: auto; }
    .manage-info-bar { margin-bottom: 10px; }
    .manage-tips-inline { margin-left: 10px; }
    .col-id { width: 60px; }
    .col-source { width: 100px; }
    .col-priority { width: 80px; }
    .col-status { width: 80px; }
    .col-actions { width: 160px; }
    .pear-container.manage-page { padding: 15px; }
    .manage-form { padding: 10px; }
    .manage-priority-input { width: 100px; }
    .rule-toggle-switch { margin-left: 8px; }
</style>
@include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container manage-page">
<div class="manage-container">
    <div class="manage-tabs">
        <div class="manage-tab active" onclick="switchTab('rules')"><i class="fa fa-list"></i> 规则管理</div>
        <div class="manage-tab" onclick="switchTab('skills')"><i class="fa fa-wrench"></i> 技能管理</div>
    </div>

    <div class="manage-panel active" id="panel-rules">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openRuleForm()">
                <i class="fa fa-plus"></i> 新增规则
            </button>
            <div class="rule-filter">
                <button class="layui-btn layui-btn-sm filter-btn active" data-filter="all" onclick="filterRules('all')">全部</button>
                <button class="layui-btn layui-btn-sm filter-btn" data-filter="enabled" onclick="filterRules('enabled')">仅启用</button>
                <button class="layui-btn layui-btn-sm filter-btn" data-filter="disabled" onclick="filterRules('disabled')">仅禁用</button>
            </div>
        </div>
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 只有启用状态的规则才会自动加载到 AI 的 system prompt 中
        </div>
        <table class="layui-table" lay-skin="line">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th>名称</th>
                    <th class="col-source">来源</th>
                    <th class="col-priority">优先级</th>
                    <th class="col-status">状态</th>
                    <th class="col-actions">操作</th>
                </tr>
            </thead>
            <tbody id="ruleTableBody">
                <tr><td colspan="6" class="manage-empty">加载中...</td></tr>
            </tbody>
        </table>
    </div>

    <div class="manage-panel" id="panel-skills">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openSkillForm()">
                <i class="fa fa-plus"></i> 新增技能
            </button>
            <span class="muted-text manage-tips-inline">所有技能均可编辑、删除或启用/禁用</span>
        </div>
        <table class="layui-table" lay-skin="line">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th>名称</th>
                    <th>触发条件</th>
                    <th class="col-priority">优先级</th>
                    <th class="col-status">状态</th>
                    <th class="col-actions">操作</th>
                </tr>
            </thead>
            <tbody id="skillTableBody">
                <tr><td colspan="6" class="manage-empty">加载中...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script type="text/html" id="formTpl">
<div class="layui-form manage-form" lay-filter="manageForm">
    <div class="layui-form-item">
        <label class="layui-form-label">名称</label>
        <div class="layui-input-block">
            <input type="text" name="name" class="layui-input" placeholder="请输入名称" lay-verify="required">
        </div>
    </div>
    <div class="layui-form-item" id="formFieldSource" style="display:none">
        <label class="layui-form-label">来源</label>
        <div class="layui-input-block">
            <input type="text" name="source" class="layui-input" placeholder="来源文件名">
        </div>
    </div>
    <div class="layui-form-item" id="formFieldTrigger" style="display:none">
        <label class="layui-form-label">触发条件</label>
        <div class="layui-input-block">
            <input type="text" name="trigger_condition" class="layui-input" placeholder="触发条件描述">
        </div>
    </div>
    <div class="layui-form-item" id="formFieldDesc" style="display:none">
        <label class="layui-form-label">描述</label>
        <div class="layui-input-block">
            <input type="text" name="description" class="layui-input" placeholder="技能描述">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">优先级</label>
        <div class="layui-input-block">
            <input type="number" name="priority" class="layui-input manage-priority-input" value="0">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">内容</label>
        <div class="layui-input-block">
            <textarea name="content" class="layui-textarea" lay-verify="required" placeholder="请输入规则/技能内容（支持Markdown）"></textarea>
        </div>
    </div>
</div>
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer'], function() {
    var form = layui.form;
    var layer = layui.layer;
    var $ = layui.$;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function() {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 2000 }, function() {
                    location.reload();
                });
            },
            403: function() {
                layer.msg('没有权限执行此操作', { icon: 2 });
            }
        }
    });

    var currentEditId = null;
    var currentRuleFilter = 'all';
    var allRulesData = [];

    window.filterRules = function(filter) {
        currentRuleFilter = filter;
        $('.filter-btn').removeClass('active');
        $('.filter-btn[data-filter="' + filter + '"]').addClass('active');
        renderRulesTable();
    };

    function renderRulesTable() {
        var filtered = allRulesData;
        if (currentRuleFilter === 'enabled') {
            filtered = filtered.filter(function(item) { return item.enabled; });
        } else if (currentRuleFilter === 'disabled') {
            filtered = filtered.filter(function(item) { return !item.enabled; });
        }

        var html = '';
        if (filtered.length === 0) {
            html = '<tr><td colspan="6" class="manage-empty">' + (currentRuleFilter === 'all' ? '暂无规则' : '没有' + (currentRuleFilter === 'enabled' ? '启用' : '禁用') + '的规则') + '</td></tr>';
        } else {
            $.each(filtered, function(i, item) {
                html += '<tr>' +
                    '<td>' + item.id + '</td>' +
                    '<td>' + escapeHtml(item.name) + (item.is_builtin ? '<span class="builtin-badge">内置</span>' : '') + '</td>' +
                    '<td>' + escapeHtml(item.source || '-') + '</td>' +
                    '<td>' + item.priority + '</td>' +
                    '<td><span class="rule-status-tag ' + (item.enabled ? 'enabled' : 'disabled') + '">' + (item.enabled ? '已加载' : '未加载') + '</span><input type="checkbox" lay-filter="ruleToggle" lay-skin="switch" lay-text="启用|禁用" data-id="' + item.id + '" ' + (item.enabled ? 'checked' : '') + ' class="rule-toggle-switch"></td>' +
                    '<td>' +
                        '<button class="layui-btn layui-btn-xs" onclick="editRule(' + item.id + ')"><i class="fa fa-pencil"></i> 编辑</button>' +
                        '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="deleteRule(' + item.id + ')"><i class="fa fa-trash-o"></i> 删除</button>' +
                    '</td>' +
                    '</tr>';
            });
        }
        $('#ruleTableBody').html(html);
        form.render('checkbox');
    }

    window.switchTab = function(tab) {
        $('.manage-tab').removeClass('active');
        $('.manage-tab').each(function() {
            if ($(this).text().indexOf(tab === 'rules' ? '规则' : '技能') >= 0) {
                $(this).addClass('active');
            }
        });
        $('.manage-panel').removeClass('active');
        $('#panel-' + tab).addClass('active');
    };

    function loadRules() {
        $.get('/api/admin/cmspro/aidev/rules', function(res) {
            if (res.code === 0) {
                allRulesData = res.data;
                renderRulesTable();
            }
        });
    }

    window.openRuleForm = function() {
        openManageForm('rule', null);
    };
    window.editRule = function(id) {
        $.get('/api/admin/cmspro/aidev/rules/' + id, function(res) {
            if (res.code === 0) {
                openManageForm('rule', res.data);
            } else {
                layer.msg(res.message || '加载失败', {icon: 2});
            }
        });
    };
    window.deleteRule = function(id) {
        layer.confirm('确定删除此规则？', {icon: 3, title: '删除确认'}, function(index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/aidev/rules/' + id,
                type: 'DELETE',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', {icon: 1});
                        loadRules();
                    } else {
                        layer.msg(res.message || '删除失败', {icon: 2});
                    }
                }
            });
        });
    };

    function loadSkills() {
        $.get('/api/admin/cmspro/aidev/skills', function(res) {
            if (res.code === 0) {
                var html = '';
                if (res.data.length === 0) {
                    html = '<tr><td colspan="6" class="manage-empty">暂无技能</td></tr>';
                } else {
                    $.each(res.data, function(i, item) {
                        html += '<tr>' +
                            '<td>' + item.id + '</td>' +
                            '<td>' + escapeHtml(item.name) + (item.is_builtin ? '<span class="builtin-badge">内置</span>' : '') + '</td>' +
                            '<td>' + escapeHtml(item.trigger_condition || '-') + '</td>' +
                            '<td>' + item.priority + '</td>' +
                            '<td><input type="checkbox" lay-filter="skillToggle" lay-skin="switch" lay-text="启用|禁用" data-id="' + item.id + '" ' + (item.enabled ? 'checked' : '') + '></td>' +
                            '<td>' +
                                '<button class="layui-btn layui-btn-xs" onclick="editSkill(' + item.id + ')"><i class="fa fa-pencil"></i> 编辑</button>' +
                                '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="deleteSkill(' + item.id + ')"><i class="fa fa-trash-o"></i> 删除</button>' +
                            '</td>' +
                            '</tr>';
                    });
                }
                $('#skillTableBody').html(html);
                form.render('checkbox');
            }
        });
    }

    window.openSkillForm = function() {
        openManageForm('skill', null);
    };
    window.editSkill = function(id) {
        $.get('/api/admin/cmspro/aidev/skills/' + id, function(res) {
            if (res.code === 0) {
                openManageForm('skill', res.data);
            } else {
                layer.msg(res.message || '加载失败', {icon: 2});
            }
        });
    };
    window.deleteSkill = function(id) {
        layer.confirm('确定删除此技能？', {icon: 3, title: '删除确认'}, function(index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/aidev/skills/' + id,
                type: 'DELETE',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', {icon: 1});
                        loadSkills();
                    } else {
                        layer.msg(res.message || '删除失败', {icon: 2});
                    }
                }
            });
        });
    };

    function openManageForm(type, item) {
        currentEditId = item ? item.id : null;
        var title = (item ? '编辑' : '新增') + (type === 'rule' ? '规则' : '技能');
        var html = $('#formTpl').html();

        var layerIndex = layer.open({
            type: 1,
            title: title,
            area: ['700px', '520px'],
            content: html,
            btn: ['保存', '取消'],
            yes: function(index) {
                doSaveManageForm(type);
            },
            success: function(layero) {
                form.render(null, 'manageForm');
                if (type === 'rule') {
                    layero.find('#formFieldSource').show();
                    layero.find('#formFieldTrigger').hide();
                    layero.find('#formFieldDesc').hide();
                } else {
                    layero.find('#formFieldSource').hide();
                    layero.find('#formFieldTrigger').show();
                    layero.find('#formFieldDesc').show();
                }
                if (item) {
                    form.val('manageForm', {
                        name: item.name,
                        source: item.source || '',
                        trigger_condition: item.trigger_condition || '',
                        description: item.description || '',
                        priority: item.priority,
                        content: item.content
                    });
                }
            }
        });
    }

    window.doSaveManageForm = function(type) {
        var $form = $('.layui-form[lay-filter="manageForm"]');
        var data = {
            name: $form.find('[name="name"]').val(),
            content: $form.find('[name="content"]').val(),
            priority: parseInt($form.find('[name="priority"]').val()) || 0
        };
        if (type === 'rule') {
            data.source = $form.find('[name="source"]').val() || '';
        } else {
            data.trigger_condition = $form.find('[name="trigger_condition"]').val() || '';
            data.description = $form.find('[name="description"]').val() || '';
        }
        if (!data.name) { layer.msg('请输入名称', {icon: 5}); return; }
        if (!data.content) { layer.msg('请输入内容', {icon: 5}); return; }

        var url = '/api/admin/cmspro/aidev/' + (type === 'rule' ? 'rules' : 'skills');
        var method = currentEditId ? 'PUT' : 'POST';
        if (currentEditId) url += '/' + currentEditId;

        $.ajax({
            url: url, type: method, data: data,
            success: function(res) {
                if (res.code === 0) {
                    layer.msg(currentEditId ? '更新成功' : '创建成功', {icon: 1});
                    layer.closeAll();
                    if (type === 'rule') loadRules(); else loadSkills();
                } else {
                    layer.msg(res.message || '保存失败', {icon: 2});
                }
            },
            error: function() { layer.msg('请求失败', {icon: 2}); }
        });
    };

    form.on('switch(ruleToggle)', function(obj) {
        var id = $(this).data('id');
        $.post('/api/admin/cmspro/aidev/rules/' + id + '/toggle', function(res) {
            if (res.code === 0) {
                // 更新本地数据并重新渲染
                $.each(allRulesData, function(i, item) {
                    if (item.id == id) { item.enabled = !item.enabled; return false; }
                });
                renderRulesTable();
                layer.msg(item_enabled_msg(id), {icon: 1, time: 1000});
            } else {
                layer.msg(res.message || '操作失败', {icon: 2});
                loadRules();
            }
        });
    });

    function item_enabled_msg(id) {
        var item = allRulesData.find(function(r) { return r.id == id; });
        return item && item.enabled ? '规则已启用，将自动加载到 AI 上下文' : '规则已禁用，已从 AI 上下文移除';
    }
    form.on('switch(skillToggle)', function(obj) {
        var id = $(this).data('id');
        $.post('/api/admin/cmspro/aidev/skills/' + id + '/toggle', function(res) {
            if (res.code !== 0) { layer.msg(res.message || '操作失败', {icon: 2}); loadSkills(); }
        });
    });

    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    loadRules();
    loadSkills();
});
</script>
</div>
</body>
</html>
