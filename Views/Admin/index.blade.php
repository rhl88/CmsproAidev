<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - 对话开发</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <link rel="stylesheet" href="{{ asset('apps/cmspro.aidev/css/highlight-github.min.css') }}">
    @include('cmspro.aidev::Admin._partials._styles')
    @include('cmspro.aidev::Admin._partials._styles_immersive')
    @include('admin.partials.permission-script')
</head>
<body>
<script>
    // 沉浸模式检测：URL 含 ?immersive=1 时隐藏 Pear Admin 布局（普通新窗口，不调用浏览器全屏 API）
    (function() {
        if (window.location.search.indexOf('immersive=1') !== -1) {
            document.documentElement.classList.add('aidev-immersive');
            document.body.classList.add('aidev-immersive');
        }
    })();
</script>
@include('cmspro.aidev::Admin._partials._layout')
@include('cmspro.aidev::Admin._partials._dialogs')

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script src="{{ asset('apps/cmspro.aidev/js/marked.min.js') }}"></script>
<script src="{{ asset('apps/cmspro.aidev/js/highlight.min.js') }}"></script>
<script src="{{ asset('apps/cmspro.aidev/ace/ace.js') }}"></script>
<script>
// 配置 ACE 动态加载路径：mode/theme 资源与 ace.js 同目录（apps/cmspro.aidev/ace/）
// 未配置 basePath 时 setMode 无法推断 mode-*.js 的加载 URL，导致语法高亮加载失败
if (typeof ace !== 'undefined' && ace.config) {
    ace.config.set('basePath', '{{ asset('apps/cmspro.aidev/ace/') }}');
}
</script>
<script>
layui.use(['jquery', 'form', 'layer', 'table', 'upload'], function(){
    var $ = layui.jquery;
    var form = layui.form;
    var layer = layui.layer;
    var table = layui.table;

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

    // 配置 marked
    if (typeof marked !== 'undefined') {
        marked.setOptions({
            breaks: true,
            gfm: true,
            highlight: function(code, lang) {
                if (typeof hljs !== 'undefined') {
                    if (lang && hljs.getLanguage(lang)) {
                        return hljs.highlight(code, { language: lang }).value;
                    }
                    return hljs.highlightAuto(code).value;
                }
                return code;
            }
        });
    }

    window.aidev = {
        currentProjectId: null,
        currentProjectName: '',
        currentSessionId: null,
        currentModelId: null,
        // CMSPRO官方账号绑定状态：null 未知 / true 已绑定 / false 未绑定
        officialConnected: null,
        currentAgentId: null,
        models: [],
        agents: [],
        sessions: [],
        pendingImages: [],
        searchKeyword: '',
        searchMatchIds: [],
        searchMatchIndex: -1,
        isLoading: false,
        smartMode: true,
        webSearchMode: false,
        // 会话级命令批准控制：manual=手动批准（默认）/ auto=自动通过；localStorage 记忆用户选择
        approvalMode: 'manual',
        searchConfigured: false,
        autoActiveModelName: '',
        // 对话窗口机制：默认只加载最近一页，向上滚动加载更早，超阈值回收顶部历史
        winPage: 40,          // 每次/初始加载的消息条数（含 user + assistant，约等价 20 轮）
        winMax: 60,           // messageList 内消息节点上限，超过则回收顶部历史
        noMorePrev: false,    // 当前会话是否还有更早未被加载的历史
        historyLoading: false, // 正在加载更早历史（防重复请求）
        // 历史批「懒回填」：上翻加载的更早消息滚入视口后才回填变更报告/工具面板
        _lazyObserver: null,  // 单一 IntersectionObserver（root = messageList）
        _lazyBatches: {},     // batchId -> {assistantIds, answeredIds} 待回填批次
        _lazySeq: 0,          // 批次自增 id

        init: function() {
            this.loadProjects();
            this.loadModels();
            this.loadAgents();
            this.loadSearchConfigured();
            this.restoreApprovalMode();
            this.checkDevInfo();
            this.bindImageUpload();
            this.bindOptimizePrompt();
            this.bindSearchBox();
            this.bindSessionSearch();
            this.bindThinkingPanelEvents();
            this.bindImagePaste();
            this.bindRefTrigger();
        },
    };
    @include('cmspro.aidev::Admin._partials._js_core')
    @include('cmspro.aidev::Admin._partials._js_message')
    @include('cmspro.aidev::Admin._partials._js_panel')
    @include('cmspro.aidev::Admin._partials._js_tool')
    @include('cmspro.aidev::Admin._partials._js_tool_result')
    @include('cmspro.aidev::Admin._partials._js_change')
    @include('cmspro.aidev::Admin._partials._js_filetree')
    @include('cmspro.aidev::Admin._partials._js_chat')
    @include('cmspro.aidev::Admin._partials._js_model')
    @include('cmspro.aidev::Admin._partials._js_session')
    @include('cmspro.aidev::Admin._partials._js_input')
    @include('cmspro.aidev::Admin._partials._js_dialog')
    @include('cmspro.aidev::Admin._partials._js_slash')
    @include('cmspro.aidev::Admin._partials._js_events')
});
</script>
</body>
</html>
