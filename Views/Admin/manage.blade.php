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
    /* 智能体表单：工具复选框网格 */
    .agent-tools-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 14px; padding: 6px 0; }
    .agent-tools-grid .layui-form-checkbox { margin: 0; }
    .agent-tool-cn { color: #999; font-size: 11px; padding-left: 27px; margin-top: -3px; line-height: 1.3; }
    .agent-tools-tip { color: #999; font-size: 12px; margin-bottom: 6px; }
    .col-agent-desc { max-width: 320px; }
    .agent-desc-cell { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 320px; }
    /* 记忆库 Tab */
    .memory-content-cell { max-width: 420px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .memory-type-tag { display: inline-block; padding: 2px 8px; border-radius: var(--global-border-radius); font-size: 11px; background: #f0f9ff; color: #1e9fff; }
    .memory-type-tag.summary { background: #e8f8f1; color: #16b777; }
    .memory-type-tag.manual { background: #f8f8f8; color: #999; }
    .memory-type-tag.fact { background: #fdf2e9; color: #ff8321; }
    .col-time { width: 150px; }
</style>

@include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container manage-page">
<div class="manage-container">
    <div class="manage-tabs">
        <div class="manage-tab active" data-tab="rules" onclick="switchTab('rules')"><i class="fa fa-list"></i> 规则管理</div>
        <div class="manage-tab" data-tab="skills" onclick="switchTab('skills')"><i class="fa fa-wrench"></i> 技能管理</div>
        <div class="manage-tab" data-tab="agents" onclick="switchTab('agents')"><i class="fa fa-user-secret"></i> 智能体管理</div>
        <div class="manage-tab" data-tab="prompts" onclick="switchTab('prompts')"><i class="fa fa-bolt"></i> 指令模板</div>
        <div class="manage-tab" data-tab="memories" onclick="switchTab('memories')"><i class="fa fa-database"></i> 记忆库</div>
        <div class="manage-tab" data-tab="devinfo" onclick="switchTab('devinfo')"><i class="fa fa-cog"></i> 开发信息</div>
    </div>


    <div class="manage-panel active" id="panel-rules">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openRuleForm()">
                <i class="fa fa-plus"></i> 新增规则
            </button>
            <button class="layui-btn layui-btn-sm" id="checkRulesPkgBtn" onclick="checkRulesPackage()">
                <i class="fa fa-cloud-download"></i> 检查更新
            </button>
            <button class="layui-btn layui-btn-warm layui-btn-sm" data-permission="cmspro.aidev.manage" id="syncRulesPkgBtn" onclick="syncRulesPackage()">
                <i class="fa fa-refresh"></i> 同步规则技能包
            </button>
            <button class="layui-btn layui-btn-primary layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="restoreFromAppPackage()">
                <i class="fa fa-undo"></i> 从应用包恢复
            </button>
            <div class="rule-filter">
                <button class="layui-btn layui-btn-sm filter-btn active" data-filter="all" onclick="filterRules('all')">全部</button>
                <button class="layui-btn layui-btn-sm filter-btn" data-filter="enabled" onclick="filterRules('enabled')">仅启用</button>
                <button class="layui-btn layui-btn-sm filter-btn" data-filter="disabled" onclick="filterRules('disabled')">仅禁用</button>
            </div>
        </div>
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 只有启用状态的规则才会自动加载到 AI 的 system prompt 中
            <span id="rulesPkgStatus" style="margin-left:8px;"></span>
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

    <div class="manage-panel" id="panel-agents">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openAgentForm()">
                <i class="fa fa-plus"></i> 新增智能体
            </button>
            <span class="muted-text manage-tips-inline">内置智能体可编辑/禁用不可删除；会话在对话页输入框左下角切换智能体</span>
        </div>
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 智能体=场景预设：绑定后自动追加专属系统提示词并过滤可见工具集（不勾选工具=全量可见）
        </div>
        <table class="layui-table" lay-skin="line">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th>名称</th>
                    <th class="col-agent-desc">描述</th>
                    <th class="col-source">绑定模型</th>
                    <th class="col-status">状态</th>
                    <th class="col-actions">操作</th>
                </tr>
            </thead>
            <tbody id="agentTableBody">
                <tr><td colspan="6" class="manage-empty">加载中...</td></tr>
            </tbody>
        </table>
    </div>

    <div class="manage-panel" id="panel-prompts">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openPromptForm()">
                <i class="fa fa-plus"></i> 新增模板
            </button>
            <span class="muted-text manage-tips-inline">对话页输入框键入 / 可唤起模板浮层</span>
        </div>
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 指令模板=高频任务预设文案：对话页输入框键入 / 按名称选择，模板内容将替换斜杠命令插入输入框
        </div>
        <table class="layui-table" lay-skin="line">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th>名称</th>
                    <th class="col-agent-desc">描述</th>
                    <th class="col-priority">排序</th>
                    <th class="col-status">状态</th>
                    <th class="col-actions">操作</th>
                </tr>
            </thead>
            <tbody id="promptTableBody">
                <tr><td colspan="6" class="manage-empty">加载中...</td></tr>
            </tbody>
        </table>
    </div>

    <div class="manage-panel" id="panel-memories">
        <div class="manage-toolbar">
            <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="openMemoryForm()">
                <i class="fa fa-plus"></i> 添加记忆
            </button>
            <button class="layui-btn layui-btn-danger layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="batchDeleteMemories()">
                <i class="fa fa-trash-o"></i> 删除记忆
            </button>
            <button class="layui-btn layui-btn-warm layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="clearMemories()">
                <i class="fa fa-eraser"></i> 清空记忆
            </button>
            <select id="memorySessionFilter" lay-ignore class="layui-input" style="width: 280px; margin-left: auto;" onchange="filterMemories()">
                <option value="0">全部会话</option>
            </select>
        </div>
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 记忆=AI 每轮对话后提炼的稳定事实/偏好/决策（非原文存储），后续对话自动检索注入上下文；每会话上限 200 条，超出自动淘汰最旧；此处可查看、手动补充或删除
        </div>
        <table class="layui-table" lay-skin="line">
            <thead>
                <tr>
                    <th style="width: 36px;"><input type="checkbox" id="memoryCheckAll" onchange="toggleMemoryCheckAll(this)" title="全选/取消全选"></th>
                    <th class="col-id">ID</th>
                    <th class="col-source">会话</th>
                    <th class="col-source">类型</th>
                    <th>内容</th>
                    <th class="col-time">时间</th>
                    <th class="col-actions">操作</th>
                </tr>
            </thead>
            <tbody id="memoryTableBody">
                <tr><td colspan="7" class="manage-empty">加载中...</td></tr>
            </tbody>
        </table>
    </div>

    <div class="manage-panel" id="panel-devinfo">
        <div class="manage-tips manage-info-bar">
            <i class="fa fa-info-circle"></i> 开发信息=本站点实际的访问地址与账号，保存后自动重写 CMSPRO.md 规则的「当前开发信息」段（AI 对话即可按实际环境访问站点）；对话页首次使用时也会弹窗引导填写
        </div>
        <div class="layui-form manage-form" lay-filter="devInfoForm" style="max-width: 560px;">
            <div class="layui-form-item">
                <label class="layui-form-label">访问地址<span style="color:#ff5722;">*</span></label>
                <div class="layui-input-block">
                    <input type="text" id="devInfoSiteUrl" class="layui-input" placeholder="如 http://www.cmspro.com">
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">后台账号</label>
                <div class="layui-input-block">
                    <input type="text" id="devInfoAdminAccount" class="layui-input" placeholder="如 admin / admin123">
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">前端账号</label>
                <div class="layui-input-block">
                    <input type="text" id="devInfoFrontendAccount" class="layui-input" placeholder="如 test / 123456">
                </div>
            </div>
            <div class="layui-form-item">
                <div class="layui-input-block">
                    <button class="layui-btn layui-btn-normal layui-btn-sm" data-permission="cmspro.aidev.manage" onclick="saveDevInfo()">
                        <i class="fa fa-check"></i> 保存并更新规则
                    </button>
                    <span class="muted-text manage-tips-inline" id="devInfoStatus"></span>
                </div>
            </div>
        </div>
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

<script type="text/html" id="agentFormTpl">
<div class="layui-form manage-form" lay-filter="agentForm">
    <div class="layui-form-item">
        <label class="layui-form-label">名称</label>
        <div class="layui-input-block">
            <input type="text" name="name" class="layui-input" placeholder="智能体名称，如：Code Review" lay-verify="required">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">图标</label>
        <div class="layui-input-block">
            <input type="text" name="icon" class="layui-input" placeholder="FontAwesome 4.7 图标类名，如 fa-code" value="fa-rocket">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">描述</label>
        <div class="layui-input-block">
            <input type="text" name="description" class="layui-input" placeholder="一句话场景描述（下拉浮层展示）">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">提示词增量</label>
        <div class="layui-input-block">
            <textarea name="system_prompt_addition" class="layui-textarea" lay-verify="required" placeholder="追加到系统提示词的场景指令（角色、约束、输出要求）"></textarea>
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">可见工具集</label>
        <div class="layui-input-block">
            <div class="agent-tools-tip">不勾选任何工具 = 全量工具可见</div>
            <div class="agent-tools-grid" id="agentToolsGrid">
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="file_search" title="file_search" lay-skin="primary"><div class="agent-tool-cn">文件搜索</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="file_read" title="file_read" lay-skin="primary"><div class="agent-tool-cn">读取文件</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="file_write" title="file_write" lay-skin="primary"><div class="agent-tool-cn">写入文件</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="edit_file" title="edit_file" lay-skin="primary"><div class="agent-tool-cn">编辑文件</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="file_delete" title="file_delete" lay-skin="primary"><div class="agent-tool-cn">删除文件</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="code_search" title="code_search" lay-skin="primary"><div class="agent-tool-cn">代码搜索</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="list_directory" title="list_directory" lay-skin="primary"><div class="agent-tool-cn">浏览目录</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="parse_file" title="parse_file" lay-skin="primary"><div class="agent-tool-cn">解析文件</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="get_diagnostics" title="get_diagnostics" lay-skin="primary"><div class="agent-tool-cn">语法检查</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="php_sandbox" title="php_sandbox" lay-skin="primary"><div class="agent-tool-cn">PHP 沙盒</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="run_command" title="run_command" lay-skin="primary"><div class="agent-tool-cn">执行命令</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="http_request" title="http_request" lay-skin="primary"><div class="agent-tool-cn">HTTP 请求</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="db_query" title="db_query" lay-skin="primary"><div class="agent-tool-cn">数据库查询</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="generate_image" title="generate_image" lay-skin="primary"><div class="agent-tool-cn">生成图片</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="fetch_page" title="fetch_page" lay-skin="primary"><div class="agent-tool-cn">网页访问</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="todo_write" title="todo_write" lay-skin="primary"><div class="agent-tool-cn">任务清单</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="ask_user" title="ask_user" lay-skin="primary"><div class="agent-tool-cn">询问用户</div></div>
                <div class="agent-tool-item"><input type="checkbox" name="tools" value="Task" title="Task" lay-skin="primary"><div class="agent-tool-cn">子代理</div></div>
            </div>
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">绑定模型ID</label>
        <div class="layui-input-block">
            <input type="number" name="model_id" class="layui-input manage-priority-input" placeholder="可选，0=不限" value="">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">排序</label>
        <div class="layui-input-block">
            <input type="number" name="sort" class="layui-input manage-priority-input" value="100">
        </div>
    </div>
</div>
</script>

<script type="text/html" id="promptFormTpl">
<div class="layui-form manage-form" lay-filter="promptForm">
    <div class="layui-form-item">
        <label class="layui-form-label">名称</label>
        <div class="layui-input-block">
            <input type="text" name="name" class="layui-input" placeholder="模板名称，如：代码审查（输入框用 /名称 唤起）" lay-verify="required">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">描述</label>
        <div class="layui-input-block">
            <input type="text" name="description" class="layui-input" placeholder="一句话用途描述（浮层展示）">
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">内容</label>
        <div class="layui-input-block">
            <textarea name="content" class="layui-textarea" lay-verify="required" placeholder="选中模板后插入输入框的完整指令文案（支持Markdown）"></textarea>
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">排序</label>
        <div class="layui-input-block">
            <input type="number" name="sort" class="layui-input manage-priority-input" value="100">
        </div>
    </div>
</div>
</script>

<script type="text/html" id="memoryFormTpl">
<div class="layui-form manage-form" lay-filter="memoryForm">
    <div class="layui-form-item">
        <label class="layui-form-label">所属项目</label>
        <div class="layui-input-block">
            <select name="project_id" id="memoryProjectSelect" lay-ignore onchange="loadMemorySessions()">
                <option value="">请选择项目</option>
            </select>
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">目标会话</label>
        <div class="layui-input-block">
            <select name="session_id" id="memorySessionSelect" lay-ignore>
                <option value="">请先选择项目</option>
            </select>
        </div>
    </div>
    <div class="layui-form-item">
        <label class="layui-form-label">记忆内容</label>
        <div class="layui-input-block">
            <textarea name="content" class="layui-textarea" lay-verify="required" placeholder="要 AI 牢记的信息，如：项目使用 SQLite 数据库、登录接口在 AuthController"></textarea>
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
        $('.manage-tab[data-tab="' + tab + '"]').addClass('active');
        $('.manage-panel').removeClass('active');
        $('#panel-' + tab).addClass('active');
    };

    // ===== 规则技能包在线同步（规则更新不再需要重发应用） =====

    /**
     * 渲染本地已同步版本状态
     */
    function renderRulesPackageStatus() {
        $.get('/api/admin/cmspro/aidev/rules-package/status', function(res) {
            if (res.code === 0 && res.data.local_version) {
                $('#rulesPkgStatus').html(
                    '<span class="builtin-badge">规则包 v' + escapeHtml(res.data.local_version) + '</span>' +
                    (res.data.synced_at ? '<span class="muted-text">（' + escapeHtml(res.data.synced_at) + ' 同步）</span>' : '')
                );
            } else {
                $('#rulesPkgStatus').html('<span class="muted-text">尚未同步规则技能包</span>');
            }
        });
    }

    /**
     * 检查规则技能包更新，展示远端与本地差异
     */
    window.checkRulesPackage = function() {
        var loadIdx = layer.load(1, { content: '正在检查...' });
        $.get('/api/admin/cmspro/aidev/rules-package/check', function(res) {
            layer.close(loadIdx);
            if (res.code !== 0) {
                layer.msg(res.message || '检查失败', { icon: 2 });
                return;
            }
            var d = res.data;
            if (d.error) {
                layer.alert(d.error, { icon: 2, title: '检查失败' });
                return;
            }
            if (!d.has_update) {
                layer.msg('已是最新版本（v' + (d.local_version || d.remote_version) + '）', { icon: 1 });
                return;
            }
            var rules = (d.manifest && d.manifest.rules) || [];
            var skills = (d.manifest && d.manifest.skills) || [];
            var html = '远端版本：<b>v' + escapeHtml(d.remote_version) + '</b><br>' +
                '本地版本：' + (d.local_version ? 'v' + escapeHtml(d.local_version) : '<span class="muted-text">未同步</span>') + '<br>' +
                '包含规则 ' + d.rule_count + ' 条、技能 ' + d.skill_count + ' 个<br>' +
                (d.changelog ? '更新说明：' + escapeHtml(d.changelog) + '<br>' : '') +
                '<div class="muted-text" style="margin-top:6px;">规则：' + escapeHtml(rules.join('、')) + '</div>' +
                '<div class="muted-text">技能：' + escapeHtml(skills.join('、')) + '</div>' +
                '<div style="margin-top:8px;color:#ff5722;">同步将清空全部内置规则与技能后按规则包全量重建（同步前自动备份），请确认后再执行。</div>';
            layer.open({
                type: 0,
                title: '发现规则技能包更新',
                area: ['620px', 'auto'],
                content: html,
                btn: ['立即同步', '取消'],
                yes: function(idx) {
                    layer.close(idx);
                    doSyncRulesPackage();
                }
            });
        }).fail(function() {
            layer.close(loadIdx);
            layer.msg('检查失败，请稍后重试', { icon: 2 });
        });
    };

    /**
     * 执行同步
     */
    window.syncRulesPackage = function() {
        layer.confirm(
            '同步将清空全部内置规则与技能，并按版本服务发布的规则包全量重建。<br>用户自定义规则/技能不受影响；同步前会自动备份被清空的内容。<br>确认执行同步？',
            { icon: 3, title: '同步规则技能包' },
            function(idx) {
                layer.close(idx);
                doSyncRulesPackage();
            }
        );
    };

    function doSyncRulesPackage() {
        var loadIdx = layer.load(1, { content: '正在同步...' });
        $.post('/api/admin/cmspro/aidev/rules-package/sync', {}, function(res) {
            layer.close(loadIdx);
            if (res.code === 0) {
                var d = res.data;
                layer.msg('同步完成：v' + d.version + '（规则 ' + d.rules + ' / 技能 ' + d.skills + '）', { icon: 1, time: 2500 }, function() {
                    location.reload();
                });
            } else {
                layer.alert(res.message || '同步失败', { icon: 2, title: '同步失败' });
            }
        }).fail(function() {
            layer.close(loadIdx);
            layer.msg('同步失败，请稍后重试', { icon: 2 });
        });
    }

    /**
     * 从应用包源文件恢复内置规则/技能
     *
     * 规则包同步会清空全部内置项；若备份目录损坏或需要找回应用自带内容，
     * 可由应用包内 Rules/ 与 Skills/ 源文件重建（仅补建缺失项，不覆盖已有）。
     */
    window.restoreFromAppPackage = function() {
        layer.confirm(
            '将扫描应用包内的 <code>Rules/</code> 与 <code>Skills/</code> 源文件，补建缺失的内置规则与技能。<br>已存在的记录不会被覆盖。<br><br>说明：恢复出的内容若不在规则包内，下次「同步规则技能包」时会再次被清空。<br>确认执行恢复？',
            { icon: 3, title: '从应用包恢复' },
            function(idx) {
                layer.close(idx);
                var loadIdx = layer.load(1, { content: '正在恢复...' });
                $.post('/api/admin/cmspro/aidev/rules-package/restore', {}, function(res) {
                    layer.close(loadIdx);
                    if (res.code === 0) {
                        layer.msg(res.message, { icon: 1, time: 3000 }, function() { location.reload(); });
                    } else {
                        layer.alert(res.message || '恢复失败', { icon: 2, title: '恢复失败' });
                    }
                }).fail(function() {
                    layer.close(loadIdx);
                    layer.msg('恢复失败，请稍后重试', { icon: 2 });
                });
            }
        );
    };

    renderRulesPackageStatus();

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
        if (str === null || str === undefined) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // =========== 智能体管理 ==========
    var currentAgentEditId = null;
    var allAgentsData = [];

    function renderAgentsTable() {
        var html = '';
        if (allAgentsData.length === 0) {
            html = '<tr><td colspan="6" class="manage-empty">暂无智能体</td></tr>';
        } else {
            $.each(allAgentsData, function(i, item) {
                var toolsCount = (item.tools_json && item.tools_json.length) ? item.tools_json.length : '全部';
                html += '<tr>' +
                    '<td>' + item.id + '</td>' +
                    '<td><i class="fa ' + escapeHtml(item.icon || 'fa-rocket') + '"></i> ' + escapeHtml(item.name) + (parseInt(item.is_builtin) === 1 ? '<span class="builtin-badge">内置</span>' : '') + '</td>' +
                    '<td class="agent-desc-cell" title="' + escapeHtml(item.description || '') + '">' + escapeHtml(item.description || '-') + '</td>' +
                    '<td>' + (item.model_id ? item.model_id : '不限') + ' / 工具:' + toolsCount + '</td>' +
                    '<td><input type="checkbox" lay-filter="agentToggle" lay-skin="switch" lay-text="启用|禁用" data-id="' + item.id + '" ' + (parseInt(item.enabled) === 1 ? 'checked' : '') + '></td>' +
                    '<td>' +
                        '<button class="layui-btn layui-btn-xs" onclick="editAgent(' + item.id + ')"><i class="fa fa-pencil"></i> 编辑</button>' +
                        (parseInt(item.is_builtin) === 1 ? '' : '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="deleteAgent(' + item.id + ')"><i class="fa fa-trash-o"></i> 删除</button>') +
                    '</td>' +
                    '</tr>';
            });
        }
        $('#agentTableBody').html(html);
        form.render('checkbox');
    }

    function loadAgents() {
        $.get('/api/admin/cmspro/aidev/agents', function(res) {
            if (res.code === 0) {
                allAgentsData = res.data;
                renderAgentsTable();
            }
        });
    }

    window.openAgentForm = function() {
        openAgentLayer(null);
    };
    window.editAgent = function(id) {
        $.get('/api/admin/cmspro/aidev/agents/' + id, function(res) {
            if (res.code === 0) {
                openAgentLayer(res.data);
            } else {
                layer.msg(res.message || '加载失败', {icon: 2});
            }
        });
    };

    function openAgentLayer(item) {
        currentAgentEditId = item ? item.id : null;
        var html = $('#agentFormTpl').html();
        layer.open({
            type: 1,
            title: (item ? '编辑' : '新增') + '智能体',
            area: ['720px', '640px'],
            content: html,
            btn: ['保存', '取消'],
            yes: function(index) {
                doSaveAgentForm(index);
            },
            success: function(layero) {
                form.render(null, 'agentForm');
                if (item) {
                    form.val('agentForm', {
                        name: item.name,
                        icon: item.icon || 'fa-rocket',
                        description: item.description || '',
                        system_prompt_addition: item.system_prompt_addition,
                        model_id: item.model_id || '',
                        sort: item.sort
                    });
                    // 回填工具复选框
                    var tools = item.tools_json || [];
                    layero.find('input[name="tools"]').each(function() {
                        if (tools.indexOf($(this).val()) >= 0) {
                            $(this).prop('checked', true);
                        }
                    });
                    form.render('checkbox', 'agentForm');
                }
            }
        });
    }

    window.doSaveAgentForm = function(layerIndex) {
        var $form = $('.layui-form[lay-filter="agentForm"]');
        var name = $form.find('[name="name"]').val();
        var prompt = $form.find('[name="system_prompt_addition"]').val();
        if (!name) { layer.msg('请输入名称', {icon: 5}); return; }
        if (!prompt) { layer.msg('请输入提示词增量', {icon: 5}); return; }

        var tools = [];
        $form.find('input[name="tools"]:checked').each(function() {
            tools.push($(this).val());
        });
        var modelIdRaw = $form.find('[name="model_id"]').val();
        var data = {
            name: name,
            icon: $form.find('[name="icon"]').val() || 'fa-rocket',
            description: $form.find('[name="description"]').val() || '',
            system_prompt_addition: prompt,
            tools_json: tools,
            model_id: modelIdRaw ? parseInt(modelIdRaw) : null,
            sort: parseInt($form.find('[name="sort"]').val()) || 100
        };

        var url = '/api/admin/cmspro/aidev/agents';
        var method = 'POST';
        if (currentAgentEditId) {
            url += '/' + currentAgentEditId;
            method = 'PUT';
        }

        $.ajax({
            url: url, type: method, data: JSON.stringify(data),
            contentType: 'application/json',
            success: function(res) {
                if (res.code === 0) {
                    layer.msg(currentAgentEditId ? '更新成功' : '创建成功', {icon: 1});
                    layer.closeAll();
                    loadAgents();
                } else {
                    layer.msg(res.message || '保存失败', {icon: 2});
                }
            },
            error: function() { layer.msg('请求失败', {icon: 2}); }
        });
    };

    window.deleteAgent = function(id) {
        layer.confirm('确定删除此智能体？<br>引用该智能体的会话将回退为默认助手。', {icon: 3, title: '删除确认'}, function(index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/aidev/agents/' + id,
                type: 'DELETE',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', {icon: 1});
                        loadAgents();
                    } else {
                        layer.msg(res.message || '删除失败', {icon: 2});
                    }
                }
            });
        });
    };

    form.on('switch(agentToggle)', function(obj) {
        var id = $(this).data('id');
        $.post('/api/admin/cmspro/aidev/agents/' + id + '/toggle', function(res) {
            if (res.code !== 0) { layer.msg(res.message || '操作失败', {icon: 2}); loadAgents(); }
        });
    });

    // =========== 指令模板管理 ===========
    var currentPromptEditId = null;

    function loadPrompts() {
        $.get('/api/admin/cmspro/aidev/prompts', function(res) {
            if (res.code === 0) {
                var html = '';
                if (res.data.length === 0) {
                    html = '<tr><td colspan="6" class="manage-empty">暂无模板</td></tr>';
                } else {
                    $.each(res.data, function(i, item) {
                        html += '<tr>' +
                            '<td>' + item.id + '</td>' +
                            '<td>' + escapeHtml(item.name) + (parseInt(item.is_builtin) === 1 ? '<span class="builtin-badge">内置</span>' : '') + '</td>' +
                            '<td class="agent-desc-cell" title="' + escapeHtml(item.description || '') + '">' + escapeHtml(item.description || '-') + '</td>' +
                            '<td>' + item.sort + '</td>' +
                            '<td><input type="checkbox" lay-filter="promptToggle" lay-skin="switch" lay-text="启用|禁用" data-id="' + item.id + '" ' + (parseInt(item.enabled) === 1 ? 'checked' : '') + '></td>' +
                            '<td>' +
                                '<button class="layui-btn layui-btn-xs" onclick="editPrompt(' + item.id + ')"><i class="fa fa-pencil"></i> 编辑</button>' +
                                (parseInt(item.is_builtin) === 1 ? '' : '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="deletePrompt(' + item.id + ')"><i class="fa fa-trash-o"></i> 删除</button>') +
                            '</td>' +
                            '</tr>';
                    });
                }
                $('#promptTableBody').html(html);
                form.render('checkbox');
            }
        });
    }

    window.openPromptForm = function() {
        openPromptLayer(null);
    };
    window.editPrompt = function(id) {
        $.get('/api/admin/cmspro/aidev/prompts/' + id, function(res) {
            if (res.code === 0) {
                openPromptLayer(res.data);
            } else {
                layer.msg(res.message || '加载失败', {icon: 2});
            }
        });
    };

    function openPromptLayer(item) {
        currentPromptEditId = item ? item.id : null;
        var html = $('#promptFormTpl').html();
        layer.open({
            type: 1,
            title: (item ? '编辑' : '新增') + '指令模板',
            area: ['700px', '560px'],
            content: html,
            btn: ['保存', '取消'],
            yes: function(index) {
                doSavePromptForm(index);
            },
            success: function() {
                form.render(null, 'promptForm');
                if (item) {
                    form.val('promptForm', {
                        name: item.name,
                        description: item.description || '',
                        content: item.content,
                        sort: item.sort
                    });
                }
            }
        });
    }

    window.doSavePromptForm = function(layerIndex) {
        var $form = $('.layui-form[lay-filter="promptForm"]');
        var name = $form.find('[name="name"]').val();
        var content = $form.find('[name="content"]').val();
        if (!name) { layer.msg('请输入名称', {icon: 5}); return; }
        if (!content) { layer.msg('请输入内容', {icon: 5}); return; }

        var data = {
            name: name,
            description: $form.find('[name="description"]').val() || '',
            content: content,
            sort: parseInt($form.find('[name="sort"]').val()) || 100
        };

        var url = '/api/admin/cmspro/aidev/prompts';
        var method = 'POST';
        if (currentPromptEditId) {
            url += '/' + currentPromptEditId;
            method = 'PUT';
        }

        $.ajax({
            url: url, type: method, data: JSON.stringify(data),
            contentType: 'application/json',
            success: function(res) {
                if (res.code === 0) {
                    layer.msg(currentPromptEditId ? '更新成功' : '创建成功', {icon: 1});
                    layer.closeAll();
                    loadPrompts();
                } else {
                    layer.msg(res.message || '保存失败', {icon: 2});
                }
            },
            error: function() { layer.msg('请求失败', {icon: 2}); }
        });
    };

    window.deletePrompt = function(id) {
        layer.confirm('确定删除此模板？', {icon: 3, title: '删除确认'}, function(index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/aidev/prompts/' + id,
                type: 'DELETE',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', {icon: 1});
                        loadPrompts();
                    } else {
                        layer.msg(res.message || '删除失败', {icon: 2});
                    }
                }
            });
        });
    };

    form.on('switch(promptToggle)', function(obj) {
        var id = $(this).data('id');
        $.post('/api/admin/cmspro/aidev/prompts/' + id + '/toggle', function(res) {
            if (res.code !== 0) { layer.msg(res.message || '操作失败', {icon: 2}); loadPrompts(); }
        });
    });

    // =========== 记忆库管理 ===========
    var allMemoriesData = [];

    function loadMemories() {
        $.get('/api/admin/cmspro/aidev/memories', function(res) {
            if (res.code === 0) {
                allMemoriesData = res.data;
                renderMemoryFilter();
                renderMemoriesTable();
            }
        });
    }

    /**
     * 记忆列表中出现的会话生成本地筛选项（去重，保留最新）
     */
    function renderMemoryFilter() {
        var seen = {};
        var html = '<option value="0">全部会话</option>';
        $.each(allMemoriesData, function(i, item) {
            if (!seen[item.session_id]) {
                seen[item.session_id] = true;
                html += '<option value="' + item.session_id + '">' + escapeHtml(item.session_title) + '</option>';
            }
        });
        var current = $('#memorySessionFilter').val() || '0';
        $('#memorySessionFilter').html(html).val(current);
    }

    window.filterMemories = function() {
        renderMemoriesTable();
    };

    function memoryTypeLabel(type) {
        if (type === 'fact') return '提炼';
        if (type === 'qa') return '问答';
        if (type === 'summary') return '摘要';
        if (type === 'manual') return '手动';
        return type || '-';
    }

    function renderMemoriesTable() {
        var filter = String($('#memorySessionFilter').val() || '0');
        var list = allMemoriesData;
        if (filter !== '0') {
            list = list.filter(function(m) { return String(m.session_id) === filter; });
        }
        var html = '';
        if (list.length === 0) {
            html = '<tr><td colspan="7" class="manage-empty">暂无记忆</td></tr>';
            $('#memoryCheckAll').prop('checked', false);
        } else {
            $.each(list, function(i, item) {
                html += '<tr>' +
                    '<td><input type="checkbox" class="memory-item-check" value="' + item.id + '" onchange="syncMemoryCheckAll()"></td>' +
                    '<td>' + item.id + '</td>' +
                    '<td title="会话 #' + item.session_id + '">' + escapeHtml(item.session_title) + '</td>' +
                    '<td><span class="memory-type-tag ' + escapeHtml(item.content_type || '') + '">' + memoryTypeLabel(item.content_type) + '</span></td>' +
                    '<td class="memory-content-cell" title="' + escapeHtml(item.content) + '">' + escapeHtml(item.content) + '</td>' +
                    '<td>' + (item.create_time || '-') + '</td>' +
                    '<td>' +
                        '<button class="layui-btn layui-btn-xs" onclick="viewMemory(' + item.id + ')"><i class="fa fa-eye"></i> 查看</button>' +
                        '<button class="layui-btn layui-btn-xs layui-btn-danger" onclick="deleteMemory(' + item.id + ')"><i class="fa fa-trash-o"></i> 删除</button>' +
                    '</td>' +
                    '</tr>';
            });
        }
        $('#memoryTableBody').html(html);
        syncMemoryCheckAll();
    }

    /**
     * 全选/取消全选当前筛选范围的记忆
     */
    window.toggleMemoryCheckAll = function(checkbox) {
        $('.memory-item-check').prop('checked', $(checkbox).prop('checked'));
    };

    /**
     * 单个复选框变化时同步全选框状态
     */
    window.syncMemoryCheckAll = function() {
        var checks = $('.memory-item-check');
        $('#memoryCheckAll').prop('checked', checks.length > 0 && checks.filter(':checked').length === checks.length);
    };

    /**
     * 批量删除选中的记忆
     */
    window.batchDeleteMemories = function() {
        var ids = $('.memory-item-check:checked').map(function() { return parseInt(this.value, 10); }).get();
        if (ids.length === 0) {
            layer.msg('请先勾选要删除的记忆', {icon: 5});
            return;
        }
        layer.confirm('删除选中的 ' + ids.length + ' 条记忆后，AI 将不再检索注入这些内容。', {icon: 3, title: '批量删除确认'}, function(index) {
            layer.close(index);
            $.post('/api/admin/cmspro/aidev/memories/batch-delete', {ids: ids}, function(res) {
                if (res.code === 0) {
                    layer.msg(res.message || '删除成功', {icon: 1});
                    loadMemories();
                } else {
                    layer.msg(res.message || '删除失败', {icon: 2});
                }
            });
        });
    };

    /**
     * 清空记忆：按当前筛选范围（选定会话/全部会话）清空
     */
    window.clearMemories = function() {
        var filter = String($('#memorySessionFilter').val() || '0');
        var scopeText = filter === '0' ? '全部会话' : '当前会话';
        var params = {};
        if (filter !== '0') {
            params.session_id = filter;
        }
        layer.confirm('将清空「' + scopeText + '」的全部记忆，AI 后续对话将无法再检索注入这些内容。', {icon: 3, title: '清空确认'}, function(index) {
            layer.close(index);
            $.post('/api/admin/cmspro/aidev/memories/clear', params, function(res) {
                if (res.code === 0) {
                    layer.msg(res.message || '已清空', {icon: 1});
                    loadMemories();
                } else {
                    layer.msg(res.message || '清空失败', {icon: 2});
                }
            });
        });
    };

    window.openMemoryForm = function() {
        layer.open({
            type: 1,
            title: '添加记忆',
            area: ['620px', '500px'],
            content: $('#memoryFormTpl').html(),
            btn: ['保存', '取消'],
            yes: function(index) {
                doSaveMemoryForm(index);
            },
            success: function() {
                loadMemoryProjects();
            }
        });
    };

    function loadMemoryProjects() {
        $.get('/api/admin/cmspro/aidev/projects', function(res) {
            if (res.code === 0) {
                var html = '<option value="">请选择项目</option>';
                $.each(res.data, function(i, proj) {
                    html += '<option value="' + proj.id + '">' + escapeHtml(proj.name) + '</option>';
                });
                $('#memoryProjectSelect').html(html);
            } else {
                $('#memoryProjectSelect').html('<option value="">' + escapeHtml(res.message || '项目加载失败') + '</option>');
            }
        });
    }

    window.loadMemorySessions = function() {
        var projectId = $('#memoryProjectSelect').val();
        if (!projectId) {
            $('#memorySessionSelect').html('<option value="">请先选择项目</option>');
            return;
        }
        $.get('/api/admin/cmspro/aidev/sessions', { project_id: projectId }, function(res) {
            if (res.code === 0) {
                var html = '<option value="">请选择会话</option>';
                $.each(res.data, function(i, sess) {
                    html += '<option value="' + sess.id + '">' + escapeHtml(sess.title) + '（#' + sess.id + '）</option>';
                });
                $('#memorySessionSelect').html(html);
            } else {
                $('#memorySessionSelect').html('<option value="">' + escapeHtml(res.message || '会话加载失败') + '</option>');
            }
        });
    };

    window.doSaveMemoryForm = function(layerIndex) {
        var sessionId = $('#memorySessionSelect').val();
        var content = $('.layui-form[lay-filter="memoryForm"]').find('[name="content"]').val();
        if (!sessionId) { layer.msg('请选择目标会话', {icon: 5}); return; }
        if (!content) { layer.msg('请输入记忆内容', {icon: 5}); return; }

        $.post('/api/admin/cmspro/aidev/memories', { session_id: sessionId, content: content }, function(res) {
            if (res.code === 0) {
                layer.msg('记忆已添加', {icon: 1});
                layer.closeAll();
                loadMemories();
            } else {
                layer.msg(res.message || '保存失败', {icon: 2});
            }
        });
    };

    window.viewMemory = function(id) {
        var item = null;
        $.each(allMemoriesData, function(i, m) {
            if (m.id === id) { item = m; return false; }
        });
        if (!item) {
            layer.msg('记录不存在，请刷新列表', {icon: 5});
            return;
        }
        var esc = escapeHtml;
        var html = '<div class="layui-form manage-form" style="padding: 14px 18px;">' +
            '<div style="margin-bottom: 12px;">' +
                '<span class="memory-type-tag ' + esc(item.content_type || '') + '">' + esc(memoryTypeLabel(item.content_type)) + '</span>' +
                '<span class="muted-text" style="margin-left: 10px;">会话 #' + esc(item.session_id) + '：' + esc(item.session_title) + '</span>' +
                '<span class="muted-text" style="margin-left: 10px;">' + esc(item.create_time || '-') + '</span>' +
            '</div>' +
            '<div class="manage-tips" style="margin-bottom: 8px;"><i class="fa fa-info-circle"></i> 以下为完整记忆内容</div>' +
            '<div class="layui-textarea" style="min-height: 260px; max-height: 70vh; overflow: auto; white-space: pre-wrap; word-break: break-word;">' + esc(item.content) + '</div>' +
            '</div>';
        layer.open({
            type: 1,
            title: '查看记忆（ID #' + item.id + '）',
            area: ['680px', '520px'],
            content: html,
            btn: ['关闭'],
            yes: function(index) { layer.close(index); }
        });
    };

    window.deleteMemory = function(id) {
        layer.confirm('删除此记忆后，AI 将不再检索注入该条内容。', {icon: 3, title: '删除确认'}, function(index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/aidev/memories/' + id,
                type: 'DELETE',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('删除成功', {icon: 1});
                        loadMemories();
                    } else {
                        layer.msg(res.message || '删除失败', {icon: 2});
                    }
                }
            });
        });
    };

    // =========== 开发信息管理 ===========

    // 加载回显：未配置时提示引导，已配置时展示当前值与状态
    function loadDevInfo() {
        $.get('/api/admin/cmspro/aidev/dev-settings', function(res) {
            if (res.code !== 0 || !res.data) return;
            $('#devInfoSiteUrl').val(res.data.site_url || '');
            $('#devInfoAdminAccount').val(res.data.admin_account || '');
            $('#devInfoFrontendAccount').val(res.data.frontend_account || '');
            $('#devInfoStatus').text(res.data.configured ? '已配置，规则中为当前值' : '未配置，规则中为打包默认值');
        });
    }

    window.saveDevInfo = function() {
        var payload = {
            site_url: $.trim($('#devInfoSiteUrl').val()),
            admin_account: $.trim($('#devInfoAdminAccount').val()),
            frontend_account: $.trim($('#devInfoFrontendAccount').val())
        };
        if (!payload.site_url) { layer.msg('请填写开发环境访问地址', {icon: 5}); return; }
        $.post('/api/admin/cmspro/aidev/dev-settings', payload, function(res) {
            if (res.code === 0) {
                layer.msg('开发信息已更新到规则', {icon: 1});
                $('#devInfoStatus').text('已配置，规则中为当前值');
            } else {
                layer.msg(res.message || '保存失败', {icon: 2});
            }
        }).fail(function() {
            layer.msg('请求失败', {icon: 2});
        });
    };

    loadRules();
    loadSkills();
    loadAgents();
    loadPrompts();
    loadMemories();
    loadDevInfo();
});
</script>
</div>
</body>
</html>
