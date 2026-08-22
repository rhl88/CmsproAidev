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
    <style>
        .aidev-container { display: flex; height: calc(100vh - 60px); }
        .aidev-sidebar { width: 260px; border-right: 1px solid var(--border, #ebeef5); background: var(--bg-gray, #f5f7fa); overflow-y: auto; flex-shrink: 0; }
        .aidev-main { flex: 1; display: flex; flex-direction: column; background: #fff; min-width: 0; }
        .aidev-header { padding: 12px 20px; border-bottom: 1px solid var(--border, #ebeef5); display: flex; justify-content: space-between; align-items: center; }
        .aidev-messages { flex: 1; overflow-y: auto; padding: 24px 20px 12px; scroll-behavior: smooth; }
        /* TRAE 式输入区：无边框分割，用渐变承接上方滚动内容 */
        .aidev-input-area { padding: 6px 20px 14px; position: relative; background: linear-gradient(rgba(255,255,255,0), #fff 36%); }
        .aidev-input { padding: 8px 12px; line-height: 1.5; font-size: 14px; }
        /* 输入框容器 - TRAE 式大圆角卡片，与消息流同宽居中 */
        .aidev-input-area .input-wrap { max-width: 860px; margin: 0 auto; box-shadow: 0 2px 12px rgba(31,35,41,0.05); }
        .input-wrap { position: relative; border: 1px solid #e5e6eb; border-radius: 12px; background: #fff; transition: border-color .2s, box-shadow .2s; }
        .input-wrap:focus-within { border-color: var(--global-primary-color, #16baaa); box-shadow: 0 2px 12px rgba(31,35,41,0.05), 0 0 0 3px rgba(22,186,170,0.12); }
        .input-wrap textarea { display: block; width: 100%; border: none; outline: none; resize: none; padding: 12px 14px 46px; font-size: 14px; line-height: 1.6; min-height: 76px; max-height: 160px; background: transparent; box-sizing: border-box; }
        .input-wrap textarea::-webkit-scrollbar { width: 6px; }
        .input-wrap textarea::-webkit-scrollbar-thumb { background: #d9d9d9; border-radius: 3px; }
        .input-actions { position: absolute; right: 8px; bottom: 8px; display: flex; align-items: center; gap: 4px; z-index: 2; }
        .input-actions .action-btn { width: 30px; height: 30px; border: none; background: transparent; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; color: #999; font-size: 14px; transition: color .15s, background .15s; }
        .input-actions .action-btn:hover { color: var(--global-primary-color, #16baaa); background: #f0f7f6; }
        .input-actions .action-btn:disabled { cursor: not-allowed; opacity: 0.4; }
        .input-actions .action-btn:disabled:hover { color: #999; background: transparent; }
        .input-actions .action-btn.active { color: var(--global-primary-color, #16baaa); background: #e8f8f5; border: 1px solid #b5e8e2; }
        .input-actions .send-btn { width: auto; padding: 0 16px; height: 30px; background: var(--global-primary-color, #16baaa); color: #fff; border: none; border-radius: 6px; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 4px; transition: background .15s; }
        .input-actions .send-btn:hover { background: #12a093; }
        .input-actions .send-btn:disabled { background: #d9d9d9; cursor: not-allowed; }
        /* 生成中：发送按钮切换为停止态 */
        .input-actions .send-btn.stopping { background: #ff4d4f; }
        .input-actions .send-btn.stopping:hover { background: #ff7875; }
        /* / 命令下拉框：与限宽输入卡片左对齐 */
        .slash-dropdown { position: absolute; left: max(20px, calc(50% - 414px)); bottom: 100%; margin-bottom: 4px; max-height: 320px; overflow-y: auto; background: #fff; border: 1px solid #e5e6eb; border-radius: 10px; box-shadow: 0 6px 16px rgba(0,0,0,0.12); z-index: 1000; display: none; }
        .slash-dropdown.show { display: block; }
        .slash-dropdown .slash-group { padding: 4px 0; }
        .slash-dropdown .slash-group-title { padding: 6px 14px; font-size: 11px; color: #999; text-transform: uppercase; letter-spacing: 0.5px; }
        .slash-dropdown .slash-item { padding: 8px 14px; cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 13px; transition: background 0.15s; }
        .slash-dropdown .slash-item:hover, .slash-dropdown .slash-item.active { background: #f0f7f6; }
        .slash-dropdown .slash-item .slash-icon { width: 24px; text-align: center; font-size: 14px; flex-shrink: 0; color: var(--global-primary-color, #16baaa); }
        .slash-dropdown .slash-item .slash-name { font-weight: 500; color: #333; white-space: nowrap; }
        .slash-dropdown .slash-item .slash-desc { color: #999; font-size: 12px; margin-left: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .slash-dropdown .slash-empty { padding: 16px 14px; text-align: center; color: #999; font-size: 13px; }

        /* 右侧文件树面板 */
        .aidev-filetree { width: 300px; border-left: 1px solid var(--border, #ebeef5); background: var(--bg-gray, #f5f7fa); display: flex; flex-direction: column; flex-shrink: 0; transition: width 0.2s ease; overflow: hidden; }
        .aidev-filetree.collapsed { width: 0; border-left: none; }
        .aidev-filetree-header { padding: 12px 15px; border-bottom: 1px solid var(--border, #ebeef5); display: flex; justify-content: space-between; align-items: center; white-space: nowrap; }
        .aidev-filetree-header h4 { margin: 0; font-size: 14px; overflow: hidden; text-overflow: ellipsis; }
        .aidev-filetree-body { flex: 1; overflow-y: auto; padding: 6px 0; }

        /* 应用预览面板（真实预览 + 控制台日志） */
        .aidev-preview { width: 480px; border-left: 1px solid var(--border, #ebeef5); background: var(--bg-gray, #f5f7fa); display: flex; flex-direction: column; flex-shrink: 0; transition: width 0.2s ease; overflow: hidden; }
        .aidev-preview.collapsed { width: 0; border-left: none; }
        .aidev-preview-header { padding: 10px 15px; border-bottom: 1px solid var(--border, #ebeef5); display: flex; align-items: center; gap: 10px; white-space: nowrap; }
        .preview-tabs { display: flex; gap: 4px; flex: 1; }
        .preview-tab { padding: 4px 12px; font-size: 13px; cursor: pointer; border-radius: 4px; color: #666; }
        .preview-tab.active { background: #1890ff; color: #fff; }
        .preview-tab-pane { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        .preview-url-bar { display: flex; gap: 6px; padding: 8px 10px; border-bottom: 1px solid var(--border, #ebeef5); }
        .preview-url-bar input { flex: 1; height: 30px; padding: 0 10px; border: 1px solid #dcdfe6; border-radius: 4px; font-size: 12px; outline: none; }
        .preview-url-bar input:focus { border-color: #1890ff; }
        .preview-frame { flex: 1; border: none; width: 100%; background: #fff; }
        .preview-logs { flex: 1; margin: 0; padding: 10px 12px; overflow-y: auto; font-size: 12px; font-family: Consolas, Monaco, monospace; line-height: 1.6; color: #333; background: #fff; white-space: pre-wrap; word-break: break-all; }
        .aidev-filetree-empty { text-align: center; color: #999; padding: 30px 15px; font-size: 13px; }

        /* 文件树项：圆角 hover 列表 */
        .tree-item { display: flex; align-items: center; padding: 5px 10px; margin: 1px 8px; border-radius: 6px; cursor: pointer; font-size: 13px; white-space: nowrap; position: relative; }
        .tree-item:hover { background: rgba(31,35,41,0.05); }
        .tree-item .tree-icon { width: 16px; text-align: center; margin-right: 6px; flex-shrink: 0; }
        .tree-item .tree-icon.fa-folder { color: #faad14; }
        .tree-item .tree-icon.fa-folder-open { color: #faad14; }
        .tree-item .tree-icon.fa-file-code-o { color: var(--global-primary-color, #16baaa); }
        .tree-item .tree-icon.fa-css3 { color: #1572b6; }
        .tree-item .tree-icon.fa-file-image-o { color: #52c41a; }
        .tree-item .tree-name { overflow: hidden; text-overflow: ellipsis; }
        .tree-item .tree-actions { display: none; margin-left: auto; padding-left: 8px; gap: 6px; flex-shrink: 0; }
        .tree-item .tree-actions i { font-size: 12px; padding: 2px; }
        .tree-item:hover .tree-actions { display: flex; }
        .tree-item .tree-actions .act-ref { color: var(--global-primary-color, #16baaa); }
        .tree-item .tree-actions .act-ref:hover { color: #0e8c81; }
        .tree-item .tree-actions .act-edit { color: #faad14; }
        .tree-item .tree-actions .act-edit:hover { color: #d48806; }
        .tree-children { padding-left: 16px; }
        .tree-children.collapsed { display: none; }

        /* 消息：TRAE SOLO 式全宽文档流（限宽居中） */
        .aidev-messages .message { max-width: 860px; margin: 0 auto 24px; position: relative; }
        /* 用户消息：全宽浅色圆角卡片 */
        .message-user .msg-content { background: #f2f4f8; color: #303133; border-radius: 10px; }
        /* AI 消息：无背景文档流 */
        .message-ai .msg-content { background: transparent; padding-left: 0; padding-right: 0; }
        .msg-content { padding: 12px 16px; word-break: break-word; }
        /* 角色行：小图标徽章 + 名称 */
        .msg-role { font-size: 12px; color: #999; margin-bottom: 6px; display: flex; align-items: center; gap: 6px; }
        .msg-role .fa { width: 22px; height: 22px; border-radius: 50%; background: var(--bg-gray, #f5f7fa); border: 1px solid var(--border, #ebeef5); display: inline-flex; align-items: center; justify-content: center; font-size: 11px; color: #86909c; flex-shrink: 0; }
        /* 流式输出光标 */
        .message-ai.streaming .stream-text::after { content: ''; display: inline-block; width: 2px; height: 14px; background: var(--global-primary-color, #16baaa); margin-left: 3px; vertical-align: -2px; animation: aidev-cursor-blink 1s steps(1) infinite; }
        @keyframes aidev-cursor-blink { 50% { opacity: 0; } }
        .msg-delete { position: absolute; top: 0; right: 0; cursor: pointer; color: #c9cdd4; font-size: 13px; padding: 4px 6px; display: none; line-height: 1; }
        .message:hover .msg-delete { display: block; }
        .msg-delete:hover { color: #ff4d4f; }
        .msg-files { margin-top: 8px; font-size: 12px; color: #666; }
        .msg-files .file-item { padding: 2px 0; }
        .msg-files .file-success { color: #52c41a; }
        .msg-files .file-error { color: #ff4d4f; }
        /* 用户消息引用标签（TRAE 式 @文件 参考卡片） */
        .ref-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
        .ref-chip { display: inline-flex; align-items: center; gap: 5px; max-width: 320px; padding: 3px 10px; background: #fff; border: 1px solid #dcdfe6; border-radius: 6px; font-size: 12px; color: #4e5969; line-height: 1.5; }
        .ref-chip .fa { color: #16baaa; flex-shrink: 0; }
        .ref-chip .ref-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ref-chip .ref-ext { color: #86909c; font-size: 11px; flex-shrink: 0; }

        /* 项目列表：圆角 hover 列表项 */
        .project-item { padding: 9px 12px; cursor: pointer; border-radius: 8px; margin: 2px 8px; position: relative; transition: background .15s; }
        .project-item:hover { background: rgba(31,35,41,0.05); }
        .project-item.active { background: rgba(22,186,170,0.10); }
        .project-item.active::before { content: ''; position: absolute; left: 0; top: 6px; bottom: 6px; width: 3px; border-radius: 2px; background: var(--global-primary-color, #16baaa); }
        .project-item .project-name { font-weight: 500; font-size: 13px; }
        .project-item .project-id { font-size: 12px; color: #999; }
        .project-item .project-actions { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); display: none; gap: 8px; align-items: center; }
        .project-item:hover .project-actions { display: flex; }
        .project-item .project-actions .btn-edit { color: var(--global-primary-color, #16baaa); cursor: pointer; font-size: 14px; }
        .project-item .project-actions .btn-edit:hover { color: #0e8c81; }
        .project-item .project-actions .btn-export { color: #52c41a; cursor: pointer; font-size: 14px; }
        .project-item .project-actions .btn-export:hover { color: #389e0d; }
        .project-item .project-actions .btn-del { color: #ff4d4f; cursor: pointer; font-size: 14px; }
        .project-item .project-actions .btn-del:hover { color: #cf1322; }
        /* 分区小标题（项目 / 会话） */
        .sidebar-section-title { padding: 10px 20px 4px; font-size: 11px; color: #999; letter-spacing: 1px; }
        .sidebar-header { padding: 14px 15px; border-bottom: 1px solid var(--border, #ebeef5); }
        .sidebar-nav { padding: 10px 15px; border-top: 1px solid var(--border, #ebeef5); }
        .sidebar-nav-item { display: block; padding: 8px 12px; color: #666; text-decoration: none; border-radius: 6px; font-size: 13px; }
        .sidebar-nav-item:hover { background: rgba(31,35,41,0.05); color: var(--global-primary-color, #16baaa); }
        .sidebar-nav-item i { margin-right: 6px; }
        .import-app-item { padding: 10px 12px; border: 1px solid #e8e8e8; border-radius: 6px; margin-bottom: 8px; cursor: pointer; transition: all 0.2s; }
        .import-app-item:hover { border-color: var(--primary, #1890ff); background: #e6f7ff; }
        .import-app-item .app-name { font-weight: 500; font-size: 14px; }
        .import-app-item .app-meta { font-size: 12px; color: #999; margin-top: 3px; }
        .import-app-item .app-desc { font-size: 12px; color: #666; margin-top: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .btn-group { display: flex; gap: 8px; }
        .loading-dots:after { content: '...'; animation: dots 1.5s steps(4, end) infinite; }
        @keyframes dots { 0%, 20% { content: '.'; } 40% { content: '..'; } 60%, 100% { content: '...'; } }
        .loading-hint { color: #999; }
        .new-project-form { padding: 20px 30px; }
        .new-project-form .layui-form-item { margin-bottom: 18px; }
        .new-project-form .layui-form-label { width: 80px; }
        .new-project-form .layui-input-block { margin-left: 100px; }
        .new-project-form .layui-input { width: 320px; }
        .new-project-form .layui-textarea { width: 320px; min-height: 80px; }

        /* Markdown 渲染样式 */
        .msg-markdown { line-height: 1.6; }
        .msg-markdown p { margin: 8px 0; }
        .msg-markdown p:first-child { margin-top: 0; }
        .msg-markdown p:last-child { margin-bottom: 0; }
        .msg-markdown pre { background: #f6f8fa; padding: 12px; border-radius: 6px; overflow-x: auto; margin: 8px 0; }
        .msg-markdown code { background: #f0f0f0; padding: 2px 4px; border-radius: 3px; font-size: 13px; font-family: Consolas, Monaco, 'Courier New', monospace; }
        .msg-markdown pre code { background: none; padding: 0; font-size: 13px; }
        /* 代码块折叠 */
        .code-block { position: relative; margin: 8px 0; border: 1px solid #e8e8e8; border-radius: 6px; overflow: hidden; }
        .code-block .code-block-header { display: flex; justify-content: space-between; align-items: center; padding: 6px 12px; background: #f0f2f5; border-bottom: 1px solid #e8e8e8; font-size: 12px; }
        .code-block .code-block-header .lang-tag { color: #666; font-family: Consolas, Monaco, monospace; }
        .code-block .code-block-header .btn-toggle { cursor: pointer; color: #1890ff; user-select: none; }
        .code-block .code-block-header .btn-toggle:hover { color: #096dd9; }
        .code-block.collapsed pre { max-height: 120px; overflow: hidden; position: relative; }
        .code-block.collapsed pre::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 40px; background: linear-gradient(transparent, #f6f8fa); pointer-events: none; }
        .code-block pre { margin: 0; border-radius: 0; border: none; }
        /* Artisan 命令执行按钮样式 */
        .artisan-cmd-line { display: flex; justify-content: space-between; align-items: center; padding: 2px 0; }
        .artisan-cmd-line + .artisan-cmd-line { border-top: 1px dashed #eee; }
        .artisan-cmd-text { flex: 1; font-family: Consolas, Monaco, monospace; white-space: pre-wrap; word-break: break-all; }
        .artisan-run-btn { margin-left: 12px; padding: 2px 10px; border: 1px solid #52c41a; background: #f6ffed; color: #52c41a; border-radius: 3px; cursor: pointer; font-size: 12px; white-space: nowrap; transition: all 0.2s; }
        .artisan-run-btn:hover { background: #52c41a; color: #fff; }
        .artisan-run-btn:disabled { cursor: not-allowed; opacity: 0.6; }
        .artisan-result { margin: 4px 0 8px; padding: 8px 12px; border-radius: 4px; font-size: 13px; }
        .artisan-result.success { background: #f6ffed; border: 1px solid #b7eb8f; }
        .artisan-result.error { background: #fff2f0; border: 1px solid #ffccc7; }
        .artisan-result-header { font-weight: 600; margin-bottom: 4px; }
        .artisan-result.success .artisan-result-header { color: #52c41a; }
        .artisan-result.error .artisan-result-header { color: #ff4d4f; }
        .artisan-result-output { margin: 4px 0 0; padding: 8px; background: #fff; border-radius: 3px; font-family: Consolas, Monaco, monospace; font-size: 12px; max-height: 300px; overflow-y: auto; white-space: pre-wrap; word-break: break-all; }
        .msg-markdown ul, .msg-markdown ol { padding-left: 20px; margin: 8px 0; }
        .msg-markdown li { margin: 4px 0; }
        .msg-markdown blockquote { border-left: 4px solid #ddd; padding-left: 12px; color: #666; margin: 8px 0; }
        .msg-markdown h1, .msg-markdown h2, .msg-markdown h3, .msg-markdown h4 { margin: 12px 0 8px; font-weight: 600; }
        .msg-markdown h1 { font-size: 1.4em; }
        .msg-markdown h2 { font-size: 1.2em; }
        .msg-markdown h3 { font-size: 1.1em; }
        .msg-markdown table { border-collapse: collapse; margin: 8px 0; width: 100%; }
        .msg-markdown th, .msg-markdown td { border: 1px solid #ddd; padding: 6px 10px; text-align: left; }
        .msg-markdown th { background: #f6f8fa; font-weight: 600; }
        .msg-markdown a { color: var(--primary, #1890ff); text-decoration: none; }
        .msg-markdown a:hover { text-decoration: underline; }
        .msg-markdown hr { border: none; border-top: 1px solid #ddd; margin: 12px 0; }
        .msg-markdown strong { font-weight: 600; }
        /* 继续生成按钮 */
        .msg-continue { display: flex; align-items: center; gap: 10px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #e8e8e8; }
        .msg-continue .continue-hint { font-size: 12px; color: #999; }
        @media (max-width: 480px) { .msg-continue { flex-direction: column; align-items: flex-start; } }

        /* 思考过程面板（始终显示，可滚动） */
        /* 工具/思考步骤组：TRAE 式浅色圆角分组，内部为轻量步骤行（完成自动折叠，点击展开细节） */
        .tool-calls-container { margin-bottom: 10px; background: #f7f8fa; border-radius: 10px; padding: 4px; }
        .tool-call-panel { background: transparent; border: none; border-radius: 6px; margin-bottom: 2px; }
        .tool-call-panel:last-child { margin-bottom: 0; }
        .tool-call-header { padding: 6px 10px; font-size: 12px; color: #4e5969; display: flex; align-items: center; gap: 8px; cursor: pointer; border-radius: 6px; }
        .tool-call-header:hover { background: rgba(31,35,41,0.04); }
        .tool-call-header > .fa { width: 22px; height: 22px; border-radius: 50%; background: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; color: var(--global-primary-color, #16baaa); flex-shrink: 0; box-shadow: 0 1px 2px rgba(31,35,41,0.06); }
        .tool-call-header .tool-call-title { color: #1f2329; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tool-call-header .tool-call-args { color: #999; font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 200px; }
        .tool-call-header .tool-call-status { margin-left: auto; font-size: 11px; color: #86909c; white-space: nowrap; }
        .tool-call-header .tool-call-cancel { margin-left: 8px; font-size: 11px; color: #cf1322; background: #fff; border: 1px solid #ffa39e; border-radius: 4px; padding: 1px 8px; cursor: pointer; line-height: 18px; }
        .tool-call-header .tool-call-cancel:hover { background: #fff1f0; }
        .tool-call-header .tool-call-cancel:disabled { color: #999; border-color: #d9d9d9; background: #f5f5f5; cursor: not-allowed; }
        .tool-call-header .tool-toggle { font-size: 11px; color: #86909c; flex-shrink: 0; }
        .tool-call-body { padding: 4px 12px 10px 40px; border: none; display: none; max-height: 320px; overflow-y: auto; font-size: 12px; }
        .tool-call-panel.expanded .tool-call-body { display: block; }
        .tool-call-panel.expanded .tool-toggle::before { content: '收起'; }
        .tool-call-panel .tool-toggle::before { content: '展开'; }
        .tool-call-body pre { margin: 0; white-space: pre-wrap; word-break: break-all; font-size: 12px; background: #fff; padding: 6px; border-radius: 6px; }
        /* 工具参数友好描述（替代裸 JSON）：一句自然语言，灰字与结果区分 */
        .tool-args-line { color: #57606f; line-height: 1.7; word-break: break-all; padding: 2px 0; }
        .tool-call-body > div { margin-bottom: 4px; }
        /* 子代理（Task）步骤：图标绿色区分 */
        .tool-call-panel.subtask .tool-call-header > .fa { color: #389e0d; }

        /* ===== 工具结果结构化渲染 ===== */
        .tool-kv { display: flex; flex-wrap: wrap; gap: 6px 16px; background: #fff; border-radius: 6px; padding: 6px 10px; }
        .tool-kv .kv-item { font-size: 12px; color: #4e5969; }
        .tool-kv .kv-item .kv-k { color: #86909c; margin-right: 4px; }
        .tool-kv .kv-item .kv-v { color: #1d2129; font-weight: 500; word-break: break-all; }
        .tool-diff-add { color: #389e0d; font-weight: 600; }
        .tool-diff-del { color: #cf1322; font-weight: 600; }
        .tool-code { margin: 0; white-space: pre-wrap; word-break: break-all; font-size: 12px; background: #fafafa; border: 1px solid #ebeef5; padding: 8px; border-radius: 6px; font-family: Consolas, Monaco, monospace; color: #1d2129; max-height: 280px; overflow-y: auto; }
        /* file_read 结果 ACE 只读代码视图（懒初始化，高度由 JS 按行数自适应） */
        .tool-ace { border-radius: 6px; overflow: hidden; border: 1px solid #2f3640; min-height: 160px; }
        .tool-terminal { margin: 0; white-space: pre-wrap; word-break: break-all; font-size: 12px; background: #1d2129; color: #c9d1d9; padding: 8px 10px; border-radius: 6px; font-family: Consolas, Monaco, monospace; max-height: 280px; overflow-y: auto; }
        .tool-list { background: #fff; border: 1px solid #ebeef5; border-radius: 6px; }
        .tool-list .tool-list-item { display: flex; align-items: center; gap: 8px; padding: 5px 10px; font-size: 12px; border-bottom: 1px solid #f5f7fa; }
        .tool-list .tool-list-item:last-child { border-bottom: none; }
        .tool-list .tool-list-item > .fa { width: 18px; text-align: center; color: #86909c; flex-shrink: 0; }
        .tool-list .tool-list-item.is-dir > .fa { color: var(--global-primary-color, #16baaa); }
        .tool-list .tool-list-name { color: #1d2129; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tool-list .tool-list-sub { color: #86909c; font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
        .tool-list .tool-list-size { margin-left: auto; color: #86909c; font-size: 11px; flex-shrink: 0; }
        .tool-web-item { background: #fff; border: 1px solid #ebeef5; border-radius: 6px; padding: 6px 10px; margin-bottom: 4px; }
        .tool-web-title { font-size: 12px; font-weight: 600; color: #1d2129; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tool-web-title .fa { color: var(--global-primary-color, #16baaa); margin-right: 4px; }
        .tool-web-url { font-size: 11px; color: #86909c; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tool-web-snippet { font-size: 11px; color: #4e5969; margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .tool-plain { background: #fff; border: 1px solid #ebeef5; border-radius: 6px; padding: 6px 10px; font-size: 12px; color: #1d2129; }

        /* ===== 欢迎区建议卡片（TRAE 式居中欢迎页） ===== */
        .welcome-suggest { min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 40px 20px; text-align: center; box-sizing: border-box; }
        .ws-greeting { font-size: 26px; font-weight: 700; color: #1d2129; margin-bottom: 10px; letter-spacing: .5px; }
        .ws-greeting .fa { color: var(--global-primary-color, #16baaa); margin-right: 10px; font-size: 24px; }
        .ws-subtitle { font-size: 14px; color: #86909c; margin-bottom: 36px; }
        .ws-cards { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
        .ws-card { width: 172px; padding: 16px 14px; background: #fff; border: 1px solid #e5e6eb; border-radius: 10px; cursor: pointer; text-align: left; transition: border-color .15s, box-shadow .15s; }
        .ws-card:hover { border-color: var(--global-primary-color, #16baaa); box-shadow: 0 2px 10px rgba(22,186,170,.10); }
        .ws-card .fa { font-size: 15px; color: var(--global-primary-color, #16baaa); width: 32px; height: 32px; border-radius: 8px; background: rgba(22,186,170,.08); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 10px; }
        .ws-card-title { font-size: 13px; color: #1d2129; font-weight: 600; margin-bottom: 4px; }
        .ws-card-desc { font-size: 12px; color: #86909c; line-height: 1.5; }
        .ws-tip { margin-top: 28px; font-size: 12px; color: #a9aeb8; }
        .ws-tip .fa { color: #a9aeb8; margin-right: 4px; }

        /* ===== 骨架屏（加载态） ===== */
        .skeleton-wrap { padding: 24px 20px; }
        .skeleton-line { height: 14px; border-radius: 4px; background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 200% 100%; margin-bottom: 14px; animation: skeleton-shine 1.2s infinite; }
        @keyframes skeleton-shine { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

        /* ===== ask_user 交互卡片 ===== */
        .ask-user-card { margin: 8px 0; border: 1px solid #91caff; border-radius: 8px; background: #f0f7ff; overflow: hidden; }
        .ask-user-card.readonly { border-color: var(--border, #ebeef5); background: #fafafa; }
        .ask-user-card.readonly .ask-user-choice { pointer-events: none; cursor: default; }
        .ask-user-card.readonly .ask-user-head { color: #8a94a6; }
        .ask-user-head { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--border, #ebeef5); color: #1677ff; font-size: 13px; font-weight: 600; }
        .ask-user-head .fa { font-size: 15px; }
        .ask-user-header-tag { background: #e6f4ff; border: 1px solid #91caff; border-radius: 3px; padding: 1px 8px; font-size: 12px; }
        .ask-user-status { margin-left: auto; font-size: 12px; font-weight: 400; color: #999; }
        .ask-user-question { padding: 12px 14px 4px; font-size: 14px; color: #333; font-weight: 500; }
        .ask-user-choices { padding: 8px 14px; display: flex; flex-direction: column; gap: 6px; }
        .ask-user-choice { display: flex; align-items: baseline; gap: 8px; padding: 8px 12px; border: 1px solid var(--border, #ebeef5); border-radius: 6px; background: #fff; cursor: pointer; transition: border-color .15s, background .15s; }
        .ask-user-card.interactive .ask-user-choice:hover { border-color: #1677ff; }
        .ask-user-choice.selected { border-color: #1677ff; background: #e6f4ff; }
        .ask-user-choice.selected > i { color: #1677ff; }
        .ask-user-choice > i { width: 16px; color: #bbb; }
        .ask-user-choice.disabled { cursor: default; opacity: .55; }
        .ask-user-choice-label { font-size: 13px; color: #333; }
        .ask-user-choice-desc { font-size: 12px; color: #999; }
        .ask-user-other { margin: 0 14px; padding: 8px 12px; border: 1px dashed #bbb; border-radius: 6px; color: #666; font-size: 13px; cursor: pointer; }
        .ask-user-card.interactive .ask-user-other:hover { border-color: #1677ff; color: #1677ff; }
        .ask-user-footer { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 10px 14px; }
        .ask-user-selected { font-size: 12px; color: #1677ff; }
        .ask-user-confirm { padding: 5px 16px; border: none; border-radius: 4px; background: #1677ff; color: #fff; font-size: 13px; cursor: pointer; }
        .ask-user-confirm:disabled { background: #bbb; cursor: not-allowed; }
        .ask-user-card.locked .ask-user-choices { padding-bottom: 12px; }
        /* 多步骤向导 */
        .ask-user-progress { padding: 8px 14px 0; font-size: 12px; color: #1677ff; font-weight: 500; }
        .ask-user-prev { padding: 5px 14px; border: 1px solid #d9d9d9; border-radius: 4px; background: #fff; color: #666; font-size: 13px; cursor: pointer; }
        .ask-user-prev:hover { border-color: #1677ff; color: #1677ff; }
        .ask-user-textarea { display: block; width: calc(100% - 28px); margin: 4px 14px 12px; min-height: 72px; padding: 8px 10px; border: 1px solid #d9d9d9; border-radius: 6px; font-size: 13px; color: #333; resize: vertical; box-sizing: border-box; font-family: inherit; }
        .ask-user-textarea:focus { outline: none; border-color: #1677ff; }
        .ask-user-text-note { margin: 4px 14px 12px; padding: 10px 12px; border: 1px dashed #d9d9d9; border-radius: 6px; color: #999; font-size: 12px; }
        .ask-user-step-static { padding: 10px 14px; border-top: 1px dashed #e5e5e5; }
        .ask-user-step-static:first-of-type { border-top: none; }
        .ask-user-step-title { font-size: 12px; color: #1677ff; font-weight: 500; margin-bottom: 4px; }
        .ask-user-results { padding: 8px 14px 4px; }
        .ask-user-step-result { display: flex; align-items: baseline; gap: 8px; padding: 4px 0; font-size: 13px; }
        .ask-user-step-result span { color: #8a94a6; }
        .ask-user-step-result strong { color: #333; font-weight: 500; word-break: break-all; }

        /* ===== 工具审批卡片（TRAE 式分级审批：confirm 模式工具挂起等人工批准） ===== */
        .tool-approval-card { margin: 8px 0; border: 1px solid #ffd591; border-radius: 8px; background: #fff7e6; overflow: hidden; }
        .tool-approval-card.locked { background: #fff; border-color: var(--border, #ebeef5); }
        .tool-approval-head { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #ffe7ba; color: #d46b08; font-size: 13px; font-weight: 600; }
        .tool-approval-card.locked .tool-approval-head { border-bottom-color: var(--border, #ebeef5); color: #8a94a6; }
        .tool-approval-head .fa { font-size: 15px; }
        .tool-approval-tool { background: #fff1d6; border: 1px solid #ffd591; border-radius: 3px; padding: 1px 8px; font-size: 12px; font-family: Consolas, Monaco, monospace; }
        .tool-approval-card.locked .tool-approval-tool { background: #f5f5f5; border-color: var(--border, #ebeef5); }
        .tool-approval-status { margin-left: auto; font-size: 12px; font-weight: 400; color: #999; }
        .tool-approval-args { padding: 10px 14px 4px; font-size: 13px; color: #333; }
        .tool-approval-args pre { margin: 6px 0 4px; max-height: 220px; overflow-y: auto; }
        .tool-approval-tip { padding: 0 14px 10px; font-size: 12px; color: #ad6800; }
        .tool-approval-card.locked .tool-approval-tip { display: none; }
        .tool-approval-footer { display: flex; align-items: center; justify-content: flex-end; gap: 10px; padding: 10px 14px; border-top: 1px dashed #ffe7ba; }
        .tool-approval-card.locked .tool-approval-footer { display: none; }
        .tool-approval-reject { padding: 5px 16px; border: 1px solid #d9d9d9; border-radius: 4px; background: #fff; color: #666; font-size: 13px; cursor: pointer; }
        .tool-approval-reject:hover:not(:disabled) { border-color: #ff7875; color: #ff4d4f; }
        .tool-approval-reject:disabled { background: #f5f5f5; border-color: #d9d9d9; color: #bbb; cursor: not-allowed; }
        .tool-approval-approve { padding: 5px 16px; border: none; border-radius: 4px; background: #fa8c16; color: #fff; font-size: 13px; cursor: pointer; }
        .tool-approval-approve:hover:not(:disabled) { background: #ffa940; }
        .tool-approval-approve:disabled { background: #bbb; cursor: not-allowed; }
        .tool-approval-result { display: none; padding: 10px 14px; font-size: 13px; color: #333; }
        .tool-approval-result pre { margin: 6px 0 0; max-height: 220px; overflow-y: auto; }
        .tool-approval-card.locked .tool-approval-result { display: block; }

        /* 时间线思考节点（TraeWork 式折叠）：进行中一行+spinner+计时，完成折叠为「已思考 Ns」 */
        .tl-thinking { border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 6px; margin-bottom: 6px; overflow: hidden; }
        .tl-thinking .tl-head { display: flex; align-items: center; gap: 7px; padding: 6px 12px; font-size: 12px; color: #8a94a6; cursor: pointer; user-select: none; }
        .tl-thinking .tl-head:hover { background: #f1f5f9; }
        .tl-thinking .tl-arrow { width: 0; height: 0; border-left: 5px solid #b6c0cf; border-top: 4px solid transparent; border-bottom: 4px solid transparent; transition: transform .15s ease; flex: none; }
        .tl-thinking.open .tl-arrow { transform: rotate(90deg); }
        .tl-thinking .tl-icon { color: #d9a441; flex: none; }
        .tl-thinking .tl-title { flex: 1; }
        .tl-thinking .tl-timer { font-variant-numeric: tabular-nums; margin-left: 4px; }
        .tl-thinking .tl-spin { width: 11px; height: 11px; border: 2px solid #e2e8f0; border-top-color: #d9a441; border-radius: 50%; animation: tl-rot .8s linear infinite; flex: none; }
        @keyframes tl-rot { to { transform: rotate(360deg); } }
        .tl-thinking .tl-body { display: none; padding: 2px 12px 10px; font-size: 12px; color: #8a94a6; font-style: italic; line-height: 1.7; }
        .tl-thinking.open .tl-body { display: block; }
        .tl-thinking .thinking-text { white-space: pre-wrap; word-break: break-word; max-height: 200px; overflow-y: auto; }
        /* 思考内容底部「收起」按钮：右对齐（tl-body 仅展开时可见，按钮随之显隐） */
        .tl-thinking .tl-collapse { text-align: right; padding: 6px 2px 0; font-size: 12px; color: #8a94a6; cursor: pointer; user-select: none; }
        .tl-thinking .tl-collapse:hover { color: #57606f; }
        .tl-thinking .tl-collapse i { margin-right: 3px; }
        /* 工具结果后的阶段反馈条（phase 事件）：静默期"正在分析"提示 */
        .stream-phase { display: flex; align-items: center; gap: 8px; padding: 6px 12px; font-size: 12px; color: #8a94a6; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 6px; }
        /* Auto Mode 换模提示条（model_switched 事件） */
        .model-switch-notice { display: flex; align-items: center; gap: 8px; padding: 6px 12px; font-size: 12px; color: #92700c; background: #fdf6e3; border: 1px solid #f0e0b0; border-radius: 6px; margin-bottom: 6px; }
        .model-switch-notice .fa-exchange { color: #c9980a; }
        /* Auto Mode 模型项：魔法棒图标高亮 */
        .model-dropdown .md-item.md-auto .md-check { color: #16a085; visibility: visible; }
        .model-dropdown .md-item.md-auto.selected { background: #f0f7f6; }

        /* SOLO 模式：完成报告卡片 */
        .summary-card { background: #fff; border: 1px solid #d9e6ff; border-radius: 8px; margin-top: 8px; overflow: hidden; }
        .summary-card-header { padding: 8px 14px; background: #f0f7ff; font-size: 13px; font-weight: 600; color: #1c3d6e; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .summary-card-header .summary-sub { font-weight: 400; font-size: 12px; color: #7d8ba3; }
        .summary-card-files { padding: 6px 8px; }
        .summary-file-row { display: flex; align-items: center; gap: 8px; padding: 5px 6px; border-radius: 4px; font-size: 12px; }
        .summary-file-row:hover { background: #f7fafd; }
        .summary-file-row .sf-icon { width: 16px; text-align: center; font-size: 12px; flex-shrink: 0; }
        .summary-file-row .sf-icon.create { color: #52c41a; }
        .summary-file-row .sf-icon.update { color: #1890ff; }
        .summary-file-row .sf-icon.delete { color: #ff4d4f; }
        .summary-file-row .sf-path { flex: 1; color: #333; font-family: Consolas, Monaco, monospace; word-break: break-all; }
        .summary-file-row .sf-path .sf-name { font-weight: 600; }
        .summary-file-row .sf-ops { display: flex; gap: 4px; flex-shrink: 0; }
        .summary-file-row .sf-op { padding: 1px 8px; border-radius: 3px; font-size: 11px; cursor: pointer; border: 1px solid #d9d9d9; color: #555; background: #fff; }
        .summary-file-row .sf-op:hover { border-color: #1890ff; color: #1890ff; }
        .summary-file-row .sf-op.op-undo:hover { border-color: #ff9c6e; color: #d46b08; }
        .summary-file-row .sf-op.disabled { opacity: 0.45; cursor: not-allowed; pointer-events: none; }
        .summary-file-row .sf-badge { font-size: 11px; padding: 1px 8px; border-radius: 10px; }
        .sf-badge.badge-pending { background: #f5f5f5; color: #999; }
        .sf-badge.badge-accepted { background: #f0ffe6; color: #52c41a; }
        .sf-badge.badge-undone { background: #f0f0f0; color: #8c8c8c; text-decoration: line-through; }
        .sf-badge.badge-redone { background: #fff7e6; color: #fa8c16; }
        .summary-card-footer { padding: 6px 14px 10px; display: flex; gap: 8px; border-top: 1px dashed #e8eef7; }
        .summary-card-footer .sf-bulk { padding: 3px 12px; border-radius: 4px; font-size: 12px; cursor: pointer; }
        .sf-bulk.bulk-accept { background: #1890ff; color: #fff; border: 1px solid #1890ff; }
        .sf-bulk.bulk-accept:hover { background: #40a9ff; }
        .sf-bulk.bulk-undo { background: #fff; color: #d46b08; border: 1px solid #ffd8bf; }
        .sf-bulk.bulk-undo:hover { background: #fff7e6; }

        /* SOLO 模式：行数统计徽标 */
        .summary-file-row .sf-lines { display: flex; gap: 4px; flex-shrink: 0; font-family: Consolas, Monaco, monospace; font-size: 11px; }
        .sf-lines-add { color: #52c41a; }
        .sf-lines-del { color: #ff4d4f; }
        .summary-file-row .sf-op.op-diff { border-color: #b7d7ff; color: #1890ff; }
        .summary-file-row .sf-op.op-diff:hover { background: #f0f7ff; }

        /* SOLO 模式：行内 diff 展开区 */
        .sf-diff { border: 1px solid #e3ecf7; border-radius: 4px; margin: 2px 6px 6px; overflow: hidden; }
        .sf-diff-header { padding: 4px 10px; background: #f7fafd; font-size: 12px; color: #1c3d6e; display: flex; align-items: center; gap: 8px; font-family: Consolas, Monaco, monospace; word-break: break-all; }
        .sf-diff-truncated { color: #fa8c16; font-size: 11px; }
        .sf-diff-body { max-height: 320px; overflow-y: auto; font-family: Consolas, Monaco, monospace; font-size: 12px; }
        .sf-diff-line { display: flex; padding: 0 8px; line-height: 20px; white-space: pre-wrap; word-break: break-all; }
        .sf-diff-line.add { background: #f6ffed; }
        .sf-diff-line.del { background: #fff2f0; }
        .sf-diff-line.ctx { color: #999; }
        .sf-diff-no { width: 38px; flex-shrink: 0; text-align: right; color: #b0b8c6; user-select: none; }
        .sf-diff-line.add .sf-diff-sign { color: #52c41a; }
        .sf-diff-line.del .sf-diff-sign { color: #ff4d4f; }
        .sf-diff-sign { width: 16px; flex-shrink: 0; text-align: center; }
        .sf-diff-text { flex: 1; padding-left: 4px; }
        .sf-diff-empty { padding: 8px 12px; font-size: 12px; color: #999; }

        /* SOLO 模式：任务计划卡片 */
        .plan-card { background: #fffdf5; border: 1px solid #ffe9b8; border-radius: 8px; margin-bottom: 8px; overflow: hidden; }
        .plan-card.plan-all-done { background: #f6ffed; border-color: #b7eb8f; }
        .plan-card-header { padding: 7px 12px; font-size: 13px; font-weight: 600; color: #874d00; display: flex; align-items: center; gap: 8px; }
        .plan-card.plan-all-done .plan-card-header { color: #389e0d; }
        .plan-card-header .plan-progress { margin-left: auto; font-size: 11px; font-weight: 400; color: #ad8b00; background: #fff7db; border-radius: 10px; padding: 1px 10px; }
        .plan-card.plan-all-done .plan-progress { color: #389e0d; background: #effbe4; }
        .plan-card-body { padding: 2px 12px 8px; }
        .plan-item { display: flex; align-items: flex-start; gap: 8px; padding: 3px 0; font-size: 12px; color: #595959; line-height: 1.6; }
        .plan-item i { width: 14px; flex-shrink: 0; margin-top: 4px; font-size: 12px; text-align: center; }
        .plan-item.plan-pending i { color: #c2c8d4; }
        .plan-item.plan-pending span { color: #8c8c8c; }
        .plan-item.plan-in_progress i { color: #1890ff; }
        .plan-item.plan-in_progress span { color: #1c3d6e; font-weight: 600; }
        .plan-item.plan-completed i { color: #52c41a; }
        .plan-item.plan-completed span { color: #8c8c8c; text-decoration: line-through; }

        /* 模型选择器 + 会话列表 */
        .header-toolbar { display: flex; align-items: center; gap: 10px; flex: 1; position: relative; }
        .header-toolbar .model-selector-wrap { display: flex; align-items: center; gap: 6px; margin: 0; padding: 0; }
        .header-toolbar .model-selector-wrap label { font-size: 13px; color: #666; white-space: nowrap; margin: 0; }
        .header-toolbar .model-selector-wrap .layui-form-select { width: 300px; }
        /* TRAE 式输入框内模型选择按钮：位于输入卡片左下角 */
        .input-bottom-left { position: absolute; left: 8px; bottom: 8px; display: flex; align-items: center; gap: 2px; z-index: 2; }
        .model-select-btn { height: 30px; max-width: 220px; display: none; align-items: center; gap: 5px; padding: 0 10px; border: none; background: transparent; border-radius: 6px; cursor: pointer; color: #86909c; font-size: 12px; transition: color .15s, background .15s; }
        .model-select-btn.show { display: inline-flex; }
        .model-select-btn:hover { color: var(--global-primary-color, #16baaa); background: #f0f7f6; }
        .model-select-btn .msb-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .model-select-btn .fa-caret-down { font-size: 11px; flex-shrink: 0; }
        /* 智能体选择按钮：紧邻模型按钮右侧（复用按钮样式，限宽更短） */
        .agent-select-btn { max-width: 150px; }
        /* 模型选择下拉浮层：紧贴模型按钮上方弹出（按钮 left:8px / bottom:8px / 高30px，浮层底部对齐按钮顶部留 4px 间距） */
        .model-dropdown { position: absolute; left: 8px; bottom: 42px; min-width: 260px; max-height: 320px; overflow-y: auto; background: #fff; border: 1px solid #e5e6eb; border-radius: 10px; box-shadow: 0 6px 16px rgba(0,0,0,0.12); z-index: 1000; display: none; }
        .branch-badge { display: none; align-items: center; gap: 5px; height: 26px; padding: 0 12px; margin-left: 4px; border: 1px solid #d9d9d9; border-radius: 13px; background: #fff; color: #555; font-size: 12px; cursor: pointer; white-space: nowrap; }
        .branch-badge:hover { border-color: var(--primary, #1890ff); color: var(--primary, #1890ff); }
        .branch-badge .fa-code-fork { color: #16b777; }
        .branch-badge .fa-caret-down { font-size: 11px; }
        .branch-dropdown { position: absolute; top: 46px; left: 0; width: 320px; background: #fff; border: 1px solid #e5e6eb; border-radius: 10px; box-shadow: 0 6px 16px rgba(0,0,0,0.12); z-index: 1100; display: none; }
        .branch-dropdown.show { display: block; }
        .branch-dropdown .branch-dd-head { padding: 10px 14px 6px; font-size: 12px; color: #999; }
        .branch-dropdown .branch-list { max-height: 220px; overflow-y: auto; }
        .branch-dropdown .branch-item { display: flex; align-items: center; justify-content: space-between; padding: 8px 14px; font-size: 13px; color: #333; cursor: pointer; }
        .branch-dropdown .branch-item:hover { background: #f5f7fa; }
        .branch-dropdown .branch-item.active { color: var(--primary, #1890ff); font-weight: 600; }
        .branch-dropdown .branch-item .fa-check { color: var(--primary, #1890ff); }
        .branch-dropdown .branch-dd-new { display: flex; gap: 6px; padding: 10px 14px; border-top: 1px solid #f0f0f0; }
        .branch-dropdown .branch-dd-new input { flex: 1; height: 30px; padding: 0 10px; border: 1px solid #d9d9d9; border-radius: 6px; font-size: 12px; outline: none; }
        .branch-dropdown .branch-dd-new input:focus { border-color: var(--primary, #1890ff); }
        .branch-dropdown .branch-dd-new button { height: 30px; padding: 0 12px; border: none; border-radius: 6px; background: var(--primary, #1890ff); color: #fff; font-size: 12px; cursor: pointer; }
        .branch-dropdown .branch-dd-tip { padding: 0 14px 10px; font-size: 11px; color: #bbb; }
        .model-dropdown.show { display: block; }
        .model-dropdown .md-title { padding: 8px 14px 4px; font-size: 11px; color: #999; letter-spacing: 0.5px; }
        .model-dropdown .md-item { padding: 8px 14px; cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 13px; transition: background 0.15s; }
        .model-dropdown .md-item:hover { background: #f0f7f6; }
        .model-dropdown .md-item.selected { background: #e8f8f5; }
        .model-dropdown .md-item .md-check { width: 16px; flex-shrink: 0; color: var(--global-primary-color, #16baaa); visibility: hidden; }
        .model-dropdown .md-item.selected .md-check { visibility: visible; }
        .model-dropdown .md-item .md-name { color: #333; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .model-dropdown .md-item .md-tag { font-size: 11px; color: #999; background: #f2f3f5; border-radius: 3px; padding: 1px 6px; flex-shrink: 0; }
        /* 模型分组：自定义模型平铺展示，系统内置模型默认收起可展开 */
        .model-dropdown .md-group-header { padding: 7px 14px; font-size: 11px; color: #999; letter-spacing: 0.5px; display: flex; align-items: center; gap: 6px; user-select: none; }
        .model-dropdown .md-group-header.toggleable { cursor: pointer; }
        .model-dropdown .md-group-header.toggleable:hover { background: #f0f7f6; color: #666; }
        .model-dropdown .md-group-arrow { width: 0; height: 0; border-left: 4px solid #b6c0cf; border-top: 3.5px solid transparent; border-bottom: 3.5px solid transparent; transition: transform .15s ease; flex-shrink: 0; }
        .model-dropdown .md-group-header.expanded .md-group-arrow { transform: rotate(90deg); }
        .model-dropdown .md-group-body.collapsed { display: none; }
        .model-dropdown .md-group-count { color: #bbb; }
        .model-dropdown .md-empty { padding: 16px 14px; text-align: center; color: #999; font-size: 13px; }
        /* 智能体下拉项：左侧场景图标 + 右侧名称/描述两行结构 */
        .model-dropdown .md-item.md-agent { align-items: flex-start; }
        .model-dropdown .md-item .md-agent-icon { width: 16px; flex-shrink: 0; color: var(--global-primary-color, #16baaa); margin-top: 2px; }
        .model-dropdown .md-item .md-agent-info { flex: 1; min-width: 0; }
        .model-dropdown .md-item .md-agent-row { display: flex; align-items: center; gap: 6px; }
        .model-dropdown .md-item .md-desc { font-size: 11px; color: #999; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .agent-dropdown { min-width: 320px; }
        .header-toolbar .search-box { display: flex; align-items: center; gap: 4px; margin-left: 12px; }
        .header-toolbar .search-box input { width: 180px; height: 32px; padding: 0 10px; border: 1px solid #d9d9d9; border-radius: 4px; font-size: 13px; }
        .header-toolbar .search-box button { height: 32px; }
        .context-progress-ring { width: 36px; height: 36px; border-radius: 50%; background: conic-gradient(var(--primary,#1890ff) calc(var(--p,0)*1%), #eee 0); display: flex; align-items: center; justify-content: center; position: relative; }
        .context-progress-ring::before { content: ''; position: absolute; inset: 4px; border-radius: 50%; background: #fff; }
        .context-progress-ring span { position: relative; z-index: 1; font-size: 10px; color: #666; }
        .context-progress-wrap { display: flex; align-items: center; gap: 6px; margin-left: 12px; }
        .context-progress-wrap.warning { color: #fa8c16; }

        .session-section { border-top: 1px solid var(--border, #ebeef5); }
        .session-section-header { padding: 8px 15px; font-size: 12px; color: #999; display: flex; justify-content: space-between; align-items: center; background: var(--bg-gray, #f5f7fa); }
        .session-section-header .btn-new-session { color: var(--primary, #1890ff); cursor: pointer; font-size: 12px; }
        .session-list { max-height: 240px; overflow-y: auto; }
        .session-card { padding: 10px 14px; cursor: pointer; border: 1px solid transparent; border-radius: 8px; margin: 0 8px 8px; transition: all 0.2s; position: relative; }
        .session-card:hover { background: var(--bg-gray, #f5f7fa); border-color: var(--border, #e6e6e6); }
        .session-card.active { background: #e6f7ff; border-color: var(--primary, #1890ff); }
        .session-card .sc-title { font-size: 13px; font-weight: 500; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding-right: 40px; }
        .session-card .sc-meta { font-size: 11px; color: #999; margin-top: 4px; display: flex; gap: 8px; align-items: center; }
        .session-card .sc-meta .sc-token { color: #bbb; }
        .session-card .sc-actions { position: absolute; right: 8px; top: 10px; display: none; gap: 6px; }
        .session-card:hover .sc-actions { display: flex; }
        .session-card .sc-actions i { font-size: 12px; padding: 2px; color: #999; cursor: pointer; }
        .session-card .sc-actions i:hover { color: var(--primary, #1890ff); }
        /* 会话搜索 */
        .session-search { padding: 8px 12px; }
        .session-search input { width: 100%; height: 30px; padding: 0 10px; border: 1px solid #d9d9d9; border-radius: 6px; font-size: 12px; box-sizing: border-box; }

        /* 消息操作栏 + token 显示 */
        .msg-actions { font-size: 11px; color: #999; margin-top: 6px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .msg-actions .act-item { cursor: pointer; display: inline-flex; align-items: center; gap: 3px; }
        .msg-actions .act-item:hover { color: var(--primary, #1890ff); }
        .msg-actions .act-token { color: #bbb; }
        .msg-actions .act-model { color: #bbb; font-style: italic; }
        .message-user .msg-actions { justify-content: flex-end; }

        /* 图片预览 */
        .image-preview-list { display: flex; gap: 8px; margin-bottom: 8px; flex-wrap: wrap; }
        .image-preview-item { position: relative; width: 80px; height: 80px; border-radius: 4px; overflow: hidden; border: 1px solid #e8e8e8; }
        .image-preview-item img { width: 100%; height: 100%; object-fit: cover; }
        .image-preview-remove { position: absolute; top: 2px; right: 2px; background: rgba(0,0,0,0.6); color: #fff; border-radius: 50%; width: 18px; height: 18px; text-align: center; line-height: 18px; cursor: pointer; font-size: 11px; }
        .image-preview-remove:hover { background: rgba(0,0,0,0.85); }
        .image-thumb-list { display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap; }
        .image-thumb-list img { width: 60px; height: 60px; object-fit: cover; border-radius: 4px; border: 1px solid #e8e8e8; cursor: zoom-in; }

        /* 输入区工具按钮 */
        .input-toolbar { display: flex; gap: 6px; align-items: center; }
        .input-toolbar .tool-btn { width: 32px; height: 32px; border: 1px solid #d9d9d9; background: #fff; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; color: #666; }
        .input-toolbar .tool-btn:hover { color: var(--primary, #1890ff); border-color: var(--primary, #1890ff); }
        .input-toolbar .tool-btn.active { color: var(--primary, #1890ff); border-color: var(--primary, #1890ff); }
        .input-wrap.dragover { border-color: var(--primary, #1890ff) !important; background: #e6f7ff; }

        /* @引用文件搜索弹窗 */
        .ref-dropdown { position: absolute; left: 20px; bottom: 100%; margin-bottom: 4px; max-height: 320px; overflow-y: auto; background: #fff; border: 1px solid #d9d9d9; border-radius: 8px; box-shadow: 0 6px 16px rgba(0,0,0,0.12); z-index: 1000; display: none; min-width: 360px; }
        .ref-dropdown.show { display: block; }
        .ref-dropdown .ref-item { padding: 8px 14px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .ref-dropdown .ref-item:hover, .ref-dropdown .ref-item.active { background: #e6f7ff; }
        .ref-dropdown .ref-item .ref-icon { color: #1890ff; width: 16px; text-align: center; }
        .ref-dropdown .ref-empty { padding: 16px 14px; text-align: center; color: #999; font-size: 13px; }

        /* Diff 预览面板 */
        .diff-viewer { position: fixed; top: 0; right: 0; bottom: 0; width: 60%; background: #fff; box-shadow: -4px 0 16px rgba(0,0,0,0.1); z-index: 10000; display: none; }
        .diff-viewer.show { display: flex; flex-direction: column; }
        .diff-viewer-header { padding: 12px 20px; border-bottom: 1px solid #ebeef5; display: flex; justify-content: space-between; align-items: center; }
        .diff-viewer-body { flex: 1; overflow-y: auto; font-family: Consolas, Monaco, monospace; font-size: 12px; }
        .diff-stats { padding: 8px 20px; background: #f5f7fa; font-size: 12px; color: #666; border-bottom: 1px solid #ebeef5; }
        .diff-line { padding: 2px 12px; font-family: monospace; font-size: 12px; white-space: pre-wrap; word-break: break-all; }
        .diff-line.added { background: #f6ffed; color: #52c41a; }
        .diff-line.removed { background: #fff2f0; color: #ff4d4f; }
        .diff-line.context { color: #999; }
        .diff-line.meta { background: #f0f2f5; color: #666; font-weight: 600; }

        /* 搜索高亮 */
        .search-highlight { background: #fffacd; padding: 0 2px; border-radius: 2px; }
        .message.search-match { box-shadow: 0 0 0 2px #faad14; }

        /* 语义色辅助类（替代内联色值） */
        .text-time { color: #bbb; font-size: 11px; }
        .text-success { color: var(--green, #52c41a); }
        .text-error { color: var(--red, #ff4d4f); }
        .stream-error-bar { display: flex; gap: 8px; align-items: flex-start; margin-top: 8px; padding: 10px 12px; background: #fff2f0; border: 1px solid #ffccc7; border-radius: 6px; color: #cf1322; font-size: 13px; line-height: 1.6; }
        .stream-error-bar .fa { color: #fa8c16; margin-top: 3px; }
        .stream-error-bar .stream-error-body strong { display: block; margin-bottom: 2px; }
        /* 频率超限：灰色「建议更换模型」提示 */
        .stream-error-bar .stream-error-hint { margin-top: 6px; font-size: 12px; color: #999; }
        .stream-error-bar .stream-error-hint .fa { color: #999; margin-top: 0; }
        /* 轮次超限：右侧继续/倒计时/取消操作区 */
        .stream-error-bar .stream-error-actions { margin-left: auto; display: flex; align-items: center; gap: 8px; flex-shrink: 0; align-self: center; }
        .stream-error-actions .se-continue-btn { padding: 4px 14px; background: #1677ff; color: #fff; border: none; border-radius: 4px; font-size: 12px; cursor: pointer; }
        .stream-error-actions .se-continue-btn:hover { background: #4096ff; }
        .stream-error-actions .se-countdown { font-size: 12px; color: #d46b08; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .stream-error-actions .se-cancel-btn { padding: 4px 12px; background: transparent; color: #999; border: 1px solid #d9d9d9; border-radius: 4px; font-size: 12px; cursor: pointer; }
        .stream-error-actions .se-cancel-btn:hover { color: #595959; border-color: #bfbfbf; }
        /* 收尾总结失败：温和灰色提示（主体内容已完整，区别于红色错误条） */
        .stream-finalize-error { margin-top: 8px; padding: 8px 12px; background: #fafafa; border: 1px solid #f0f0f0; border-radius: 6px; color: #999; font-size: 12px; line-height: 1.6; }
        .stream-finalize-error i { margin-right: 4px; color: #bbb; }
        .text-warning { color: #ad6800; }
        .text-time-ms { color: #bbb; font-size: 11px; margin-left: 8px; }
        .diff-stat-add { color: var(--green, #52c41a); }
        .diff-stat-del { color: var(--red, #ff4d4f); }

        /* 状态/空态辅助类（替代内联色值） */
        .empty-state-large { min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; color: #86909c; box-sizing: border-box; padding: 20px; }
        .empty-state-large .fa { font-size: 44px; color: #c9cdd4; margin-bottom: 16px; }
        .empty-state-large p { font-size: 14px; margin: 0; }
        .msg-loading-tip { text-align: center; color: #999; margin-top: 50px; }
        .app-list-empty { text-align: center; color: #999; padding: 20px; }
        .app-list-loading { text-align: center; color: #999; padding: 20px; }
        .session-list-empty { padding: 12px; color: #999; font-size: 12px; text-align: center; }
        .app-version-tag { font-size: 11px; color: #999; font-weight: normal; }
        .warning-box { background: #fffbe6; border: 1px solid #ffe58f; border-radius: var(--global-border-radius, 4px); padding: 8px 12px; margin-bottom: 12px; font-size: 13px; color: #ad6800; }
        .file-tree-close { cursor: pointer; color: #999; }
        .file-tree-rebuild { cursor: pointer; color: #999; margin-right: 8px; }
        .file-tree-rebuild:hover { color: #1890ff; }
        .disabled-input { background: #f5f5f5; color: #999; }
        .msg-error-content { background: #fff2f0; color: #ff4d4f; }
        .form-actions-right { text-align: right; padding-right: 30px; }
        .import-app-wrap { padding: 15px 20px; }
        .installed-app-list { max-height: 260px; overflow-y: auto; }
    </style>
    <style>
        /* ===== 沉浸模式样式 ===== */
        .aidev-immersive .pear-admin-nav,
        .aidev-immersive .pear-admin-sidebar-wrapper,
        .aidev-immersive .layui-side,
        .aidev-immersive .layui-nav-tree,
        .aidev-immersive .layui-body,
        .aidev-immersive .admin-header,
        .aidev-immersive .pear-admin-tab,
        .aidev-immersive .pear-admin-breadcrumb { display: none !important; }
        .aidev-immersive .pear-container { margin: 0 !important; padding: 0 !important; width: 100vw !important; height: 100vh !important; max-width: none !important; }
        .aidev-immersive .aidev-container { height: 100vh !important; }
        .aidev-immersive .layui-card,
        .aidev-immersive .layui-card-body { height: 100%; }
        .aidev-immersive .aidev-sidebar { height: 100vh; }
    </style>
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
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body" style="padding: 0;">
            <div class="aidev-container">
                <!-- 侧边栏 -->
                <div class="aidev-sidebar">
                    <div class="sidebar-header">
                        <div class="btn-group" style="width: 100%;">
                            <button class="pear-btn pear-btn-primary" style="flex: 1;" onclick="aidev.openNewProjectDialog()">
                                <i class="fa fa-plus"></i> 新建项目
                            </button>
                            <button class="pear-btn pear-btn-normal" style="flex: 1;" onclick="aidev.openImportAppDialog()">
                                <i class="fa fa-download"></i> 导入应用
                            </button>
                        </div>
                    </div>
                <div id="projectList"></div>
                <div class="session-section" id="sessionSection" style="display:none;">
                    <div class="session-section-header">
                        <span>会话列表</span>
                        <span class="btn-new-session" onclick="aidev.createNewSession()"><i class="fa fa-plus"></i> 新建</span>
                    </div>
                    <div class="session-search">
                        <input type="text" id="sessionSearchInput" placeholder="搜索会话..." class="layui-input">
                    </div>
                    <div class="session-list" id="sessionList"></div>
                </div>
                <div class="sidebar-nav">
                    <a href="javascript:;" class="sidebar-nav-item" title="管理规则和技能" onclick="aidev.openManagePanel()">
                        <i class="fa fa-cog"></i> 规则与技能管理
                    </a>
                </div>
                </div>

                <!-- 主对话区域 -->
                <div class="aidev-main">
                    <div class="aidev-header">
                        <div class="header-toolbar">
                            <h3 id="currentProjectName">请选择或创建一个项目</h3>
                            <button class="branch-badge" id="branchBadge" onclick="aidev.toggleBranchDropdown()" title="Git 分支（工作树隔离：新分支上进行 AI 改动，与主干互不干扰）"><i class="fa fa-code-fork"></i><span id="branchBadgeName">-</span><i class="fa fa-caret-down"></i></button>
                            <div class="search-box">
                                <input type="text" id="searchInput" placeholder="搜索当前会话..." class="layui-input">
                                <button class="pear-btn pear-btn-sm" id="searchBtn" title="搜索"><i class="fa fa-search"></i></button>
                                <button class="pear-btn pear-btn-sm" id="searchClearBtn" title="清除高亮" style="display:none;"><i class="fa fa-times"></i></button>
                            </div>
                            <div class="context-progress-wrap" id="contextProgressWrap" style="display:none;" title="上下文使用率">
                                <div class="context-progress-ring" id="contextProgressRing">
                                    <span id="contextProgressText">0%</span>
                                </div>
                                <button class="pear-btn pear-btn-xs" id="contextCompressBtn" onclick="aidev.compressContext()" title="压缩当前会话上下文">压缩</button>
                            </div>
                            <div class="branch-dropdown" id="branchDropdown"></div>
                        </div>
                        <div class="btn-group">
                            <button class="pear-btn pear-btn-sm pear-btn-default" onclick="aidev.openNewWindow()" title="新窗口打开（沉浸式）">
                                <i class="fa fa-external-link"></i>
                            </button>
                            <button class="pear-btn pear-btn-sm pear-btn-default" id="toggleFileTreeBtn" onclick="aidev.toggleFileTree()" title="文件树">
                                <i class="fa fa-folder"></i>
                            </button>
                            <button class="pear-btn pear-btn-sm pear-btn-default" id="togglePreviewBtn" onclick="aidev.togglePreview()" title="应用预览与日志">
                                <i class="fa fa-chrome"></i>
                            </button>
                        </div>
                    </div>
                    <div class="aidev-messages" id="messageList">
                        <div class="empty-state-large">
                            <i class="fa fa-magic"></i>
                            <p>在左侧选择项目，或创建新项目开始AI开发</p>
                        </div>
                    </div>
                    <div class="aidev-input-area">
                        <div class="image-preview-list" id="imagePreviewList" style="display:none;"></div>
                        <div class="input-wrap" id="inputDropzone">
                            <textarea id="messageInput" placeholder="描述你的需求，如：生成一个博客应用的骨架... 使用 @文件名 引用文件&#10;输入 / 选择规则、技能或指令模板，拖拽/粘贴图片，Ctrl+Enter发送，Enter换行" disabled></textarea>
                            <div class="input-bottom-left">
                                <button class="model-select-btn" id="modelSelectBtn" onclick="aidev.toggleModelDropdown()" title="选择模型"><i class="fa fa-cube"></i><span class="msb-name" id="modelSelectName">加载中...</span><i class="fa fa-caret-down"></i></button>
                                <button class="model-select-btn agent-select-btn" id="agentSelectBtn" onclick="aidev.toggleAgentDropdown()" title="选择智能体（场景预设：专属指令与工具集）"><i class="fa fa-user" id="agentSelectIcon"></i><span class="msb-name" id="agentSelectName">默认助手</span><i class="fa fa-caret-down"></i></button>
                            </div>
                            <div class="input-actions">
                                <button class="action-btn" id="uploadFileBtn" title="上传文件" onclick="aidev.uploadFile()" disabled><i class="fa fa-paperclip"></i></button>
                                <button class="action-btn" id="uploadImageBtn" title="上传图片" disabled><i class="fa fa-image"></i></button>
                                <button class="action-btn" id="optimizePromptBtn" title="优化 prompt" disabled><i class="fa fa-magic"></i></button>
                                <button class="action-btn active" id="smartModeBtn" title="智能模式（自动判断是否需要工具）" onclick="aidev.toggleSmartMode()" disabled><i class="fa fa-magic"></i></button>
                                <button class="action-btn" id="webSearchBtn" title="联网搜索（开启后 AI 可调用搜索引擎获取最新信息，需在「搜索设置」中配置 Tavily/SearXNG 搜索服务）" onclick="aidev.toggleWebSearch()" disabled><i class="fa fa-globe"></i></button>
                                <button class="send-btn" id="sendBtn" onclick="aidev.sendMessage()" disabled><i class="fa fa-paper-plane"></i> 发送</button>
                            </div>
                            <input type="file" id="imageFileInput" accept="image/*" multiple style="display:none;">
                            <input type="file" id="fileFileInput" multiple style="display:none;">
                            <div class="model-dropdown" id="modelDropdown"></div>
                            <div class="model-dropdown agent-dropdown" id="agentDropdown"></div>
                        </div>
                        <div class="slash-dropdown" id="slashDropdown"></div>
                        <div class="ref-dropdown" id="refDropdown"></div>
                    </div>
                </div>

                <!-- 右侧文件树面板 -->
                <div class="aidev-filetree collapsed" id="fileTreePanel">
                    <div class="aidev-filetree-header">
                        <h4 id="fileTreeTitle">文件浏览</h4>
                        <i class="fa fa-refresh file-tree-rebuild" onclick="aidev.rebuildCodeIndex()" title="重建代码符号索引"></i>
                        <i class="fa fa-times file-tree-close" onclick="aidev.toggleFileTree()" title="关闭"></i>
                    </div>
                    <div class="aidev-filetree-body" id="fileTreeContent">
                        <div class="aidev-filetree-empty">选择项目后加载文件列表</div>
                    </div>
                </div>

                <!-- 右侧应用预览面板（真实预览 + 控制台日志） -->
                <div class="aidev-preview collapsed" id="previewPanel">
                    <div class="aidev-preview-header">
                        <div class="preview-tabs">
                            <span class="preview-tab active" data-tab="page" onclick="aidev.switchPreviewTab('page')"><i class="fa fa-chrome"></i> 预览</span>
                            <span class="preview-tab" data-tab="logs" onclick="aidev.switchPreviewTab('logs')"><i class="fa fa-terminal"></i> 日志</span>
                        </div>
                        <i class="fa fa-refresh file-tree-rebuild" onclick="aidev.refreshPreview()" title="刷新"></i>
                        <i class="fa fa-times file-tree-close" onclick="aidev.togglePreview()" title="关闭"></i>
                    </div>
                    <div class="preview-tab-pane" id="previewPagePane">
                        <div class="preview-url-bar">
                            <input type="text" id="previewUrlInput" placeholder="应用前台地址（如 /cmspro-demo）">
                            <button class="pear-btn pear-btn-sm" onclick="aidev.navigatePreview()"><i class="fa fa-arrow-right"></i></button>
                        </div>
                        <iframe id="previewFrame" class="preview-frame" src="about:blank"></iframe>
                    </div>
                    <div class="preview-tab-pane" id="previewLogsPane" style="display:none;">
                        <pre class="preview-logs" id="previewLogsContent">点击右上角刷新加载 Laravel 日志尾部...</pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Diff 预览面板 -->
<div class="diff-viewer" id="diffViewer">
    <div class="diff-viewer-header">
        <h4 id="diffTitle" style="margin:0;">代码差异预览</h4>
        <button class="pear-btn pear-btn-sm" onclick="aidev.closeDiffViewer()"><i class="fa fa-times"></i> 关闭</button>
    </div>
    <div class="diff-stats" id="diffStats"></div>
    <div class="diff-viewer-body" id="diffBody"></div>
</div>

<!-- 新建项目弹窗 -->
<div id="newProjectDialog" style="display: none; padding: 0;">
    <form class="layui-form new-project-form" lay-filter="newProjectForm">
        <div class="layui-form-item">
            <label class="layui-form-label">项目名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" required lay-verify="required" placeholder="如：博客应用开发" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">应用ID</label>
            <div class="layui-input-block">
                <input type="text" name="app_id" required lay-verify="required" placeholder="如：cmspro.blog" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述</label>
            <div class="layui-input-block">
                <textarea name="description" placeholder="应用功能描述" class="layui-textarea"></textarea>
            </div>
        </div>
        <div class="layui-form-item" style="text-align: right; padding-right: 30px;">
            <button class="pear-btn" type="button" onclick="aidev.closeNewProjectDialog()">取消</button>
            <button class="pear-btn pear-btn-primary" lay-submit lay-filter="createProject">创建</button>
        </div>
    </form>
</div>

<!-- 编辑项目弹窗 -->
<div id="editProjectDialog" style="display: none; padding: 0;">
    <form class="layui-form new-project-form" lay-filter="editProjectForm">
        <input type="hidden" name="id">
        <div class="layui-form-item">
            <label class="layui-form-label">项目名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" required lay-verify="required" placeholder="如：博客应用开发" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">应用ID</label>
            <div class="layui-input-block">
                <input type="text" name="app_id" class="layui-input disabled-input" disabled>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述</label>
            <div class="layui-input-block">
                <textarea name="description" placeholder="应用功能描述" class="layui-textarea"></textarea>
            </div>
        </div>
        <div class="layui-form-item form-actions-right">
            <button class="layui-btn layui-btn-primary" type="button" onclick="aidev.closeEditProjectDialog()">取消</button>
            <button class="layui-btn" lay-submit lay-filter="editProject">保存</button>
        </div>
    </form>
</div>

<!-- 导入应用弹窗 -->
<div id="importAppDialog" style="display: none; padding: 0;">
    <div class="import-app-wrap">
        <div class="warning-box">
            <i class="fa fa-exclamation-triangle"></i>
            导入已安装应用后，如通过AI修改代码，将导致本地应用与应用市场版本不一致，后续应用市场更新可能覆盖您的修改。
        </div>
        <div class="layui-form-item" style="margin-bottom: 10px;" lay-filter="importAppForm">
            <div class="layui-input-block" style="margin-left: 0;">
                <input type="text" id="importAppSearch" class="layui-input" placeholder="搜索应用名称..." lay-affix="search" style="height: 32px; font-size: 13px;">
            </div>
        </div>
        <div id="installedAppList" class="installed-app-list">
            <div class="app-list-loading">加载中...</div>
        </div>
    </div>
</div>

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
        searchConfigured: false,
        autoActiveModelName: '',

        init: function() {
            this.loadProjects();
            this.loadModels();
            this.loadAgents();
            this.loadSearchConfigured();
            this.checkDevInfo();
            this.bindImageUpload();
            this.bindOptimizePrompt();
            this.bindSearchBox();
            this.bindSessionSearch();
            this.bindThinkingPanelEvents();
            this.bindImagePaste();
            this.bindRefTrigger();
        },

        /**
         * 新窗口打开页面，沉浸式使用
         * 自动隐藏 Pear Admin 侧边栏，仅保留对话界面
         */
        openNewWindow: function() {
            var url = window.location.href.split('?')[0] + '?immersive=1';
            window.open(url, '_blank', 'width='+screen.width+',height='+screen.height+',menubar=no,toolbar=no,location=no,status=no');
        },

        loadProjects: function() {
            var self = this;
            $.get('/api/admin/cmspro/aidev/projects', function(res) {
                if (res.code === 0) {
                    var html = '';
                    $.each(res.data, function(i, item) {
                        html += '<div class="project-item" data-id="' + item.id + '" data-name="' + self.escapeAttr(item.name) + '">' +
                            '<div class="project-name">' + self.escapeHtml(item.name) + '</div>' +
                            '<div class="project-id">' + self.escapeHtml(item.app_id) + '</div>' +
                            '<div class="project-actions">' +
                            '<i class="fa fa-download btn-export" title="导出对话" onclick="event.stopPropagation(); aidev.exportProject(' + item.id + ', \'' + self.escapeAttr(item.name) + '\')"></i>' +
                            '<i class="fa fa-pencil btn-edit" title="编辑名称" onclick="event.stopPropagation(); aidev.editProjectName(' + item.id + ', this)"></i>' +
                            '<i class="fa fa-trash-o btn-del" title="删除项目" onclick="event.stopPropagation(); aidev.deleteProject(' + item.id + ', \'' + self.escapeAttr(item.name) + '\')"></i>' +
                            '</div>' +
                            '</div>';
                    });
                    $('#projectList').html(html);

                    $('.project-item').on('click', function(e) {
                            if ($(e.target).hasClass('btn-del') || $(e.target).hasClass('btn-export')) return;
                        $('.project-item').removeClass('active');
                        $(this).addClass('active');
                        var id = $(this).data('id');
                        var name = $(this).data('name');
                        aidev.selectProject(id, name);
                    });

                    // 恢复当前选中项
                    if (self.currentProjectId) {
                        $('.project-item[data-id="' + self.currentProjectId + '"]').addClass('active');
                    }
                }
            });
        },

        selectProject: function(id, name) {
            this.currentProjectId = id;
            this.currentProjectName = name || ('项目 #' + id);
            this.currentSessionId = null;
            $('#messageInput').prop('disabled', false);
            $('#sendBtn').prop('disabled', false);
            $('#uploadImageBtn').prop('disabled', false);
            $('#uploadFileBtn').prop('disabled', false);
            $('#optimizePromptBtn').prop('disabled', false);
            $('#smartModeBtn').prop('disabled', false);
            $('#webSearchBtn').prop('disabled', false);
            $('#currentProjectName').text(this.currentProjectName);
            // 先显示加载中，等会话列表加载完成后再触发 loadHistory（按 session 维度）
            $('#messageList').html(
                '<div class="skeleton-wrap">' +
                '<div class="skeleton-line" style="width: 60%;"></div>' +
                '<div class="skeleton-line"></div>' +
                '<div class="skeleton-line" style="width: 80%;"></div>' +
                '<div class="skeleton-line"></div>' +
                '</div>'
            );
            this.loadSessions(id);
            this.loadFileTree(id);
            this.loadSlashCommands(); // 预加载 / 命令列表
            this.loadGitStatus(); // 加载 Git 分支状态（工作树隔离徽标）
            // 预览面板已展开时同步刷新预览地址
            if (!$('#previewPanel').hasClass('collapsed')) {
                this.previewLoaded = true;
                this.loadPreviewInfo();
            }
        },

        // =========== Git 工作树隔离（分支管理） ==========

        /**
         * 加载当前项目 Git 分支状态（非 Git 仓库或无项目时隐藏徽标）
         */
        loadGitStatus: function() {
            var self = this;
            self.gitStatus = null;
            if (!self.currentProjectId) {
                $('#branchBadge').css('display', 'none');
                $('#branchDropdown').removeClass('show');
                return;
            }
            $.get('/api/admin/cmspro/aidev/git/status', { project_id: self.currentProjectId }, function(res) {
                if (res.code === 0 && res.data.is_repo) {
                    self.gitStatus = res.data;
                    var label = res.data.current_branch + (res.data.dirty_count > 0 ? ' •' + res.data.dirty_count : '');
                    $('#branchBadgeName').text(label);
                    $('#branchBadge').css('display', 'inline-flex');
                } else {
                    $('#branchBadge').css('display', 'none');
                }
            });
        },

        /**
         * 切换分支浮层显示/隐藏
         */
        toggleBranchDropdown: function() {
            var dd = $('#branchDropdown');
            if (dd.hasClass('show')) {
                dd.removeClass('show');
                return;
            }
            this.renderBranchDropdown();
            dd.addClass('show');
        },

        /**
         * 渲染分支列表浮层（当前分支高亮 + 新建分支入口）
         */
        renderBranchDropdown: function() {
            var self = this;
            var st = self.gitStatus;
            if (!st) return;
            var dd = $('#branchDropdown');
            var html = '<div class="branch-dd-head">当前 ' + (st.dirty_count > 0 ? st.dirty_count + ' 个未提交改动（切换分支将被 git 拒绝）' : '工作区干净') + '</div>';
            html += '<div class="branch-list">';
            $.each(st.branches || [], function(i, b) {
                var active = b === st.current_branch;
                html += '<div class="branch-item' + (active ? ' active' : '') + '" data-branch="' + b.replace(/"/g, '&quot;') + '">' +
                    '<span><i class="fa fa-code-fork"></i> ' + b + '</span>' +
                    (active ? '<i class="fa fa-check"></i>' : '') +
                    '</div>';
            });
            html += '</div>';
            html += '<div class="branch-dd-new">' +
                '<input type="text" id="newBranchInput" placeholder="新分支名，如 feat/login" maxlength="60">' +
                '<button id="newBranchBtn">新建分支</button>' +
                '</div>';
            html += '<div class="branch-dd-tip">新建分支基于当前分支创建并自动切换，实现工作树隔离</div>';
            dd.html(html);
            dd.find('.branch-item').off('click.branchItem').on('click.branchItem', function() {
                var branch = $(this).data('branch');
                if (branch !== st.current_branch) {
                    self.checkoutBranch(branch);
                } else {
                    dd.removeClass('show');
                }
            });
            dd.find('#newBranchBtn').off('click.newBranch').on('click.newBranch', function() {
                self.createBranch();
            });
            dd.find('#newBranchInput').off('keydown.newBranch').on('keydown.newBranch', function(e) {
                if (e.keyCode === 13) { e.preventDefault(); self.createBranch(); }
            });
        },

        /**
         * 切换分支
         */
        checkoutBranch: function(branch) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/git/checkout', { project_id: self.currentProjectId, branch: branch }, function(res) {
                if (res.code === 0) {
                    layer.msg(res.message || '已切换', { icon: 1 });
                    $('#branchDropdown').removeClass('show');
                    self.loadGitStatus();
                } else {
                    layer.msg(res.message || '切换失败', { icon: 2 });
                }
            });
        },

        /**
         * 新建分支并切换
         */
        createBranch: function() {
            var self = this;
            var name = $.trim($('#newBranchInput').val() || '');
            if (!name) { layer.msg('请输入新分支名', { icon: 5 }); return; }
            $.post('/api/admin/cmspro/aidev/git/branch', { project_id: self.currentProjectId, branch: name }, function(res) {
                if (res.code === 0) {
                    layer.msg(res.message || '已创建', { icon: 1 });
                    $('#branchDropdown').removeClass('show');
                    self.loadGitStatus();
                } else {
                    layer.msg(res.message || '创建失败', { icon: 2 });
                }
            });
        },

        loadHistory: function(projectId, silent) {
            var self = this;
            var list = $('#messageList');
            // silent=true：无感加载（删除当前会话后自动切换场景）——跳过骨架屏，
            // 请求期间保留现有内容，数据到达后一次性替换，消除「重新加载」闪烁
            if (!silent) {
                list.html(
                    '<div class="skeleton-wrap">' +
                    '<div class="skeleton-line" style="width: 60%;"></div>' +
                    '<div class="skeleton-line"></div>' +
                    '<div class="skeleton-line" style="width: 80%;"></div>' +
                    '<div class="skeleton-line"></div>' +
                    '</div>'
                );
            }
            // 优先按 session 加载；若没有 currentSessionId，回退到项目维度
            var url, params;
            if (self.currentSessionId) {
                url = '/api/admin/cmspro/aidev/sessions/' + self.currentSessionId + '/conversations';
                params = {};
            } else {
                url = '/api/admin/cmspro/aidev/projects/' + projectId + '/conversations';
                params = {};
            }
            $.get(url, params, function(res) {
                if (res.code === 0 && res.data.length > 0) {
                    var html = '';
                    var assistantIds = [];
                    // 计算「已答复」集合：assistant 消息之后出现过 user 消息即视为已答复；
                    // 会话末尾的 ask_user 询问（无后续用户回复）回填时保持可交互
                    var pendingIds = [];
                    var answeredIds = [];
                    $.each(res.data, function(i, item) {
                        html += self.renderMessage(item.role, item.content, item.generated_files, item.id, {
                            thinkingContent: item.thinking_content || '',
                            model: item.model || '',
                            tokensUsed: item.tokens_used || 0,
                            inputImages: item.input_images || [],
                            createTime: item.create_time || '',
                            plan: item.plan || []
                        });
                        if (item.role === 'assistant' && item.id) {
                            assistantIds.push(item.id);
                            pendingIds.push(item.id);
                        } else if (item.role === 'user' && pendingIds.length) {
                            answeredIds = answeredIds.concat(pendingIds);
                            pendingIds = [];
                        }
                    });
                    list.html(html);
                    self.scrollToBottom();
                    // 回填各 AI 消息的文件变更报告卡片（含撤销/保存状态与行数统计）
                    self.restoreSummaryCards(assistantIds);
                    // 回填各 AI 消息的工具活动流面板（tool_logs 结构化重建，与实时流同构）
                    self.restoreToolPanels(assistantIds, answeredIds);
                    // 更新上下文使用率进度环
                    self.updateContextProgress();
                } else {
                    // 空态：TRAE 式居中欢迎页（点击填入输入框）
                    list.html(self.renderWelcome());
                }
            });
        },

        /**
         * 更新上下文使用率进度环（前端简易估算：字符数/2 近似 token 数）
         */
        updateContextProgress: function() {
            var $msgs = $('#messageList .message');
            var totalChars = 0;
            $msgs.each(function() {
                totalChars += ($(this).find('.msg-content').text().length);
            });
            var estTokens = Math.round(totalChars / 2);
            var threshold = 8000; // 与后端 COMPACT_TOKEN_THRESHOLD 对齐
            var pct = Math.min(100, Math.round(estTokens / threshold * 100));
            $('#contextProgressText').text(pct + '%');
            $('#contextProgressRing')[0].style.setProperty('--p', pct);
            var $wrap = $('#contextProgressWrap');
            $wrap.show();
            if (pct >= 90) {
                $wrap.addClass('warning');
            } else {
                $wrap.removeClass('warning');
            }
        },

        /**
         * 欢迎区建议卡片 HTML（点击填入输入框）
         */
        suggestionCard: function(icon, title, desc) {
            return '<div class="ws-card" onclick="aidev.useSuggestion(\'' + this.escapeAttr(title) + '\')">' +
                '<i class="fa ' + icon + '"></i>' +
                '<div class="ws-card-title">' + title + '</div>' +
                '<div class="ws-card-desc">' + desc + '</div>' +
                '</div>';
        },

        /**
         * TRAE 式居中欢迎页（无会话/无消息时的空态，与 loadHistory 空态共用）
         */
        renderWelcome: function() {
            return '<div class="welcome-suggest">' +
                '<div class="ws-greeting"><i class="fa fa-magic"></i>嗨，我是 AI 开发助手</div>' +
                '<div class="ws-subtitle">描述你的需求，我来完成设计、编码与验证</div>' +
                '<div class="ws-cards">' +
                this.suggestionCard('fa-file-code-o', '生成应用骨架', '描述需求，生成完整应用目录与代码') +
                this.suggestionCard('fa-bug', '修复一个 bug', '粘贴报错或描述异常现象') +
                this.suggestionCard('fa-puzzle-piece', '优化现有代码', '指出文件与优化方向') +
                this.suggestionCard('fa-question-circle', '解释代码逻辑', '粘贴代码，询问实现原理') +
                '</div>' +
                '<div class="ws-tip"><i class="fa fa-info-circle"></i> 输入 @ 引用文件，输入 / 选择规则或技能</div>' +
                '</div>';
        },

        /**
         * 点击建议卡片：将标题填入输入框并聚焦
         */
        useSuggestion: function(title) {
            $('#messageInput').val(title).trigger('input').focus();
        },

        /**
         * 上传文件：触发隐藏文件选择框
         */
        uploadFile: function() {
            $('#fileFileInput').click();
        },

        /**
         * 切换智能模式（自动判断是否需要工具）
         */
        toggleSmartMode: function() {
            this.smartMode = !this.smartMode;
            $('#smartModeBtn').toggleClass('active', this.smartMode);
            layer.msg(this.smartMode ? '智能模式已开启' : '智能模式已关闭', { icon: 0, time: 1000 });
        },

        /**
         * 加载搜索服务配置状态：已配置时自动开启联网搜索
         */
        loadSearchConfigured: function() {
            var self = this;
            $.get('/api/admin/cmspro/aidev/search-settings', function(res) {
                if (res.code !== 0 || !res.data) return;
                self.searchConfigured = !!res.data.configured;
                // 已配置搜索服务：自动开启联网搜索（用户仍可手动关闭）
                if (self.searchConfigured) {
                    self.webSearchMode = true;
                    $('#webSearchBtn').addClass('active');
                }
            });
        },

        /**
         * 首次使用检测：安装后未配置开发信息且未跳过时，弹窗引导填写实际
         * 站点地址/账号（保存后写入 CMSPRO.md 规则供 AI 按实际环境访问站点）
         */
        checkDevInfo: function() {
            $.get('/api/admin/cmspro/aidev/dev-settings', function(res) {
                if (res.code !== 0 || !res.data) return;
                if (res.data.configured || res.data.skipped) return;
                layer.open({
                    type: 1,
                    title: '补充开发信息',
                    area: ['480px', 'auto'],
                    shade: [0.5, '#000'],
                    shadeClose: 0,
                    closeBtn: 1,
                    content: '<div style="padding:18px 22px;">' +
                        '<div style="color:#999;font-size:12px;margin-bottom:14px;line-height:1.7;">' +
                        '当前 AI 规则中的开发环境信息为应用打包时的默认值，与你的站点不符。<br>' +
                        '填写实际信息后将同步更新 <b>CMSPRO.md</b> 规则，AI 对话即可按实际环境访问站点与账号。' +
                        '</div>' +
                        '<div class="layui-form-item"><label class="layui-form-label">访问地址<span style="color:#ff5722;">*</span></label>' +
                        '<div class="layui-input-block"><input type="text" id="devInfoSiteUrl" class="layui-input" placeholder="如 http://www.cmspro.com"></div></div>' +
                        '<div class="layui-form-item"><label class="layui-form-label">后台账号</label>' +
                        '<div class="layui-input-block"><input type="text" id="devInfoAdminAccount" class="layui-input" placeholder="如 admin / admin123"></div></div>' +
                        '<div class="layui-form-item"><label class="layui-form-label">前端账号</label>' +
                        '<div class="layui-input-block"><input type="text" id="devInfoFrontendAccount" class="layui-input" placeholder="如 test / 123456"></div></div>' +
                        '<div style="text-align:right;margin-top:6px;">' +
                        '<button class="layui-btn layui-btn-primary layui-btn-sm" id="devInfoSkipBtn">稍后再说</button>' +
                        '<button class="layui-btn layui-btn-sm" id="devInfoSaveBtn">保存并更新规则</button>' +
                        '</div>' +
                        '</div>',
                    success: function(layero) {
                        layero.find('#devInfoSaveBtn').on('click', function() {
                            var payload = {
                                site_url: $.trim(layero.find('#devInfoSiteUrl').val()),
                                admin_account: $.trim(layero.find('#devInfoAdminAccount').val()),
                                frontend_account: $.trim(layero.find('#devInfoFrontendAccount').val())
                            };
                            if (!payload.site_url) {
                                layer.msg('请填写开发环境访问地址', { icon: 5 });
                                return;
                            }
                            $.post('/api/admin/cmspro/aidev/dev-settings', payload, function(saveRes) {
                                if (saveRes.code === 0) {
                                    layer.closeAll('page');
                                    layer.msg('开发信息已更新到规则', { icon: 1 });
                                } else {
                                    layer.msg(saveRes.message || '保存失败', { icon: 2 });
                                }
                            }).fail(function() {
                                layer.msg('网络错误，保存失败', { icon: 2 });
                            });
                        });
                        layero.find('#devInfoSkipBtn').on('click', function() {
                            $.post('/api/admin/cmspro/aidev/dev-settings/skip', function() {
                                layer.closeAll('page');
                            }).fail(function() {
                                layer.closeAll('page');
                            });
                        });
                    }
                });
            });
        },

        /**
         * 切换联网搜索（开启后向模型下发 search_web 工具，AI 需要最新信息时自动搜索）
         */
        toggleWebSearch: function() {
            // 开启时校验搜索服务配置：未配置则弹提示引导前往搜索设置页
            if (!this.webSearchMode && !this.searchConfigured) {
                layer.confirm('尚未配置搜索服务（Tavily / SearXNG），开启联网搜索前需先完成配置。是否前往「搜索设置」页配置？', {
                    title: '联网搜索未配置',
                    btn: ['去配置', '取消'],
                    icon: 0,
                    shade: [0.5, '#000'],
                    shadeClose: 0,
                    closeBtn: 1
                }, function(index) {
                    layer.close(index);
                    window.location.href = '/admin/cmspro/aidev/search';
                });
                return;
            }
            this.webSearchMode = !this.webSearchMode;
            $('#webSearchBtn').toggleClass('active', this.webSearchMode);
            layer.msg(this.webSearchMode ? '联网搜索已开启' : '联网搜索已关闭', { icon: 0, time: 1000 });
        },

        /**
         * 手动压缩当前会话上下文（调用后端压缩接口）
         */
        compressContext: function() {
            var self = this;
            if (!self.currentSessionId) {
                layer.msg('请先选择会话', { icon: 0 });
                return;
            }
            layer.confirm('压缩后早前对话将替换为摘要，确定压缩当前会话吗？', {
                title: '上下文压缩',
                btn: ['压缩', '取消'],
                icon: 0
            }, function(index) {
                layer.close(index);
                var loading = layer.load();
                $.post('/api/admin/cmspro/aidev/compress-session', {
                    session_id: self.currentSessionId
                }, function(res) {
                    layer.close(loading);
                    if (res.code === 0) {
                        layer.msg(res.data.compressed ? '已压缩' : '当前无内容可压缩', { icon: 1, time: 1500 });
                        self.updateContextProgress();
                    } else {
                        layer.msg(res.message || '压缩失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loading);
                    layer.msg('压缩请求失败', { icon: 2 });
                });
            });
        },

        /**
         * 历史加载后回填文件变更报告卡片
         * 一次批量查询所有 AI 消息的变更记录，按消息 ID 分组渲染
         */
        restoreSummaryCards: function(assistantIds) {
            if (!assistantIds || assistantIds.length === 0) {
                return;
            }
            var self = this;
            $.get('/api/admin/cmspro/aidev/file-changes', {
                conversation_ids: assistantIds.join(',')
            }, function(res) {
                if (res.code !== 0 || !res.data) {
                    return;
                }
                $.each(res.data, function(msgId, changes) {
                    if (changes && changes.length > 0) {
                        self.renderSummaryCard(msgId, null, changes, parseInt(msgId, 10));
                    }
                });
                self.scrollToBottom();
            });
        },

        /**
         * 历史加载后回填工具活动流面板（SOLO 模式）
         * 一次批量查询所有 AI 消息的 tool_logs，按消息 ID 分组重建面板，
         * 结构与流式期间实时渲染的 tool_call/tool_result 面板同构
         * @param {Array} assistantIds AI 消息 ID 列表
         * @param {Array} answeredIds 已有用户回复的 AI 消息 ID 列表（其 ask_user 卡片渲染只读）
         */
        restoreToolPanels: function(assistantIds, answeredIds) {
            if (!assistantIds || assistantIds.length === 0) {
                return;
            }
            var self = this;
            var answeredSet = {};
            $.each(answeredIds || [], function(i, id) { answeredSet[String(id)] = true; });
            $.get('/api/admin/cmspro/aidev/tool-logs', {
                conversation_ids: assistantIds.join(',')
            }, function(res) {
                if (res.code !== 0 || !res.data) {
                    return;
                }
                $.each(res.data, function(msgId, logs) {
                    if (!logs || logs.length === 0) {
                        return;
                    }
                    var $msg = self.findMsgEl(msgId);
                    if (!$msg.length || $msg.find('.tool-call-panel').length) {
                        return;
                    }
                    // 已有时间线容器（历史回填先渲染了思考条目）则追加，否则新建
                    var $container = $msg.find('.tool-calls-container').first();
                    if (!$container.length) {
                        $msg.find('.msg-content').first().before('<div class="tool-calls-container"></div>');
                        $container = $msg.find('.tool-calls-container').first();
                    }
                    var panelsHtml = '';
                    var rejectedReasons = [];
                    $.each(logs, function(i, log) {
                        // todo_write 由计划卡片单独呈现，不进活动流
                        if (log.name === 'todo_write') {
                            return;
                        }
                        // ask_user 渲染为交互卡片：尚未答复（会话末尾）保持可交互，已有用户回复则只读
                        if (log.name === 'ask_user') {
                            var askId = log.call_id || ('hist_' + msgId + '_' + i);
                            var askInteractive = !answeredSet[String(msgId)];
                            panelsHtml += self.renderAskUserCard(askId, log.arguments || {}, askInteractive);
                            return;
                        }
                        // 工具审批日志：挂起（会话末尾未处理）渲染为可交互审批卡片；
                        // 已拒绝/执行中渲染为只读卡片（executing：批准后后台执行未完成，如 FPM 进程被重启）
                        if (log.status === 'pending_approval' || log.status === 'rejected' || log.status === 'executing') {
                            var apCallId = log.call_id || ('hist_' + msgId + '_' + i);
                            panelsHtml += self.renderToolApprovalCard(
                                apCallId,
                                log.name,
                                log.arguments || {},
                                (log.status === 'pending_approval' || log.status === 'executing') ? log.id : null,
                                log.status === 'pending_approval' ? 'pending' : (log.status === 'executing' ? 'executing' : 'rejected')
                            );
                            if (log.status === 'rejected' && log.error) {
                                // 只读卡片补充拒绝原因展示
                                rejectedReasons.push({ callId: apCallId, reason: log.error });
                            }
                            return;
                        }
                        var meta = self.toolMeta[log.name] || { icon: 'fa-wrench', verb: log.name, target: null };
                        var args = log.arguments || {};
                        var target = meta.target ? String(args[meta.target] || '') : '';
                        var shortTarget = target ? target.split(/[\/\\]/).pop() : '';
                        var argsStr = '';
                        try { argsStr = JSON.stringify(args, null, 2); } catch (e) { argsStr = String(args); }

                        // 标题：优先友好完成文案，回退动词 + 目标
                        var title = '';
                        try {
                            title = self.formatToolDoneLabel({ name: log.name, success: log.success, result: log.result });
                        } catch (e) { title = ''; }
                        if (!title) {
                            title = self.escapeHtml(meta.verb) +
                                (shortTarget ? ' <strong>' + self.escapeHtml(shortTarget.substring(0, 60)) + '</strong>' : '');
                        }

                        var resultHtml = '';
                        if (log.success && log.result) {
                            resultHtml = self.formatToolResult(log.name, log.result);
                        } else {
                            resultHtml = '<div class="tool-plain" style="color:#cf1322">错误：' + self.escapeHtml(log.error || '执行失败') + '</div>';
                        }

                        panelsHtml += '<div class="tool-call-panel' + (log.name === 'Task' ? ' subtask' : '') + '">' +
                            '<div class="tool-call-header" onclick="aidev.toggleToolPanel(this)">' +
                            '<i class="fa ' + meta.icon + '"></i> <span class="tool-call-title">' + title + '</span>' +
                            '<span class="tool-call-status">' +
                            (log.success
                                ? '<i class="fa fa-check-circle text-success"></i> 完成'
                                : '<i class="fa fa-times-circle text-error"></i> 失败') +
                            '</span>' +
                            '<span class="tool-toggle"></span>' +
                            '</div>' +
                            '<div class="tool-call-body">' +
                            (function() {
                                var desc = self.formatToolArgsDesc(log.name, args);
                                return desc
                                    ? '<div class="tool-args-line">' + self.escapeHtml(desc) + '</div>'
                                    : '<div><strong>参数：</strong><pre>' + self.escapeHtml(argsStr) + '</pre></div>';
                            })() +
                            '<div class="tool-call-result">' + resultHtml + '</div>' +
                            '</div>' +
                            '</div>';
                    });
                    // 无有效面板（仅 todo_write）且容器为本次新建的空容器时移除
                    if (panelsHtml) {
                        $container.append(panelsHtml);
                        // 初始化会话末尾未答复 ask_user 向导卡片的进度与按钮状态
                        $container.find('.ask-user-card.interactive').each(function() {
                            var st = self.askUserStates[$(this).data('call-id')];
                            if (st) {
                                self.refreshAskUserCard($(this), st);
                            }
                        });
                        // 已拒绝的历史审批卡片补充拒绝原因展示
                        $.each(rejectedReasons, function(i, r) {
                            $container.find('.tool-approval-card[data-call-id="' + r.callId + '"] .tool-approval-result')
                                .html('<em>拒绝原因：' + self.escapeHtml(r.reason) + '</em>');
                        });
                        // 执行中的历史审批卡片恢复轮询（批准后刷新页面：后台执行完成时自动渲染结果并续跑）
                        $container.find('.tool-approval-card').each(function() {
                            var $approvalCard = $(this);
                            var pollLogId = parseInt($approvalCard.attr('data-log-id'), 10);
                            if (pollLogId && $approvalCard.find('.tool-approval-status .fa-spinner').length) {
                                self.pollApprovalResult(pollLogId, $approvalCard, $approvalCard.find('.tool-approval-tool').text());
                            }
                        });
                    } else if (!$container.find('.tl-thinking').length) {
                        $container.remove();
                    }
                });
                self.scrollToBottom();
            });
        },

        /**
         * 构建用户消息的参考内容标签卡片（TRAE 式）
         * 从消息文本提取 @path 引用（与 resolveReferences 同一正则），去重后渲染为文件标签行
         * @param {string} content - 用户消息原文
         * @return {string} 标签行 HTML，无引用时返回空串
         */
        buildReferenceChips: function(content) {
            if (!content || typeof content !== 'string') {
                return '';
            }
            var refs = content.match(/@[\w\/\.\-]+/g);
            if (!refs || refs.length === 0) {
                return '';
            }
            // 去重（保持出现顺序）
            var seen = {};
            var unique = [];
            $.each(refs, function(i, ref) {
                if (!seen[ref]) {
                    seen[ref] = true;
                    unique.push(ref);
                }
            });
            var self = this;
            var chips = '';
            $.each(unique, function(i, ref) {
                var path = ref.substring(1); // 去掉 @
                var name = path.split(/[\/\\]/).pop() || path;
                var ext = (name.lastIndexOf('.') >= 0 ? name.substring(name.lastIndexOf('.') + 1) : '').toLowerCase();
                var icon = 'fa-file-o';
                if (['php', 'js', 'ts', 'vue', 'py', 'java'].indexOf(ext) >= 0) { icon = 'fa-file-code-o'; }
                else if (['css', 'scss', 'less'].indexOf(ext) >= 0) { icon = 'fa-css3'; }
                else if (['html', 'htm'].indexOf(ext) >= 0) { icon = 'fa-html5'; }
                else if (ext === 'json') { icon = 'fa-cubes'; }
                else if (['md', 'txt', 'log'].indexOf(ext) >= 0) { icon = 'fa-file-text-o'; }
                else if (ext === 'sql') { icon = 'fa-database'; }
                else if (['png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp'].indexOf(ext) >= 0) { icon = 'fa-file-image-o'; }
                chips += '<span class="ref-chip" title="' + self.escapeAttr(path) + '">' +
                    '<i class="fa ' + icon + '"></i>' +
                    '<span class="ref-name">' + self.escapeHtml(name) + '</span>' +
                    '</span>';
            });
            return chips ? '<div class="ref-chips">' + chips + '</div>' : '';
        },

        /**
         * 渲染单条消息（支持思考面板、操作按钮、token 显示、图片缩略图）
         * @param {string} role - user / assistant
         * @param {string} content - 正文
         * @param {Array|string} files - 生成的文件列表
         * @param {number} id - 对话 ID
         * @param {Object} opts - { thinkingContent, model, tokensUsed, inputImages, createTime }
         */
        renderMessage: function(role, content, files, id, opts) {
            opts = opts || {};
            var isUser = role === 'user';
            var icon = isUser ? 'fa fa-user' : 'layui-icon layui-icon-service';
            var roleName = isUser ? '我' : 'AI助手';
            var self = this;
            var filesHtml = '';

            if (files && files.length > 0) {
                filesHtml = '<div class="msg-files"><strong>生成文件：</strong>';
                $.each(files, function(i, file) {
                    if (typeof file === 'string') {
                        filesHtml += '<div class="file-item file-success"><i class="fa fa-check-circle"></i> ' + file + '</div>';
                    } else {
                        var status = file.status === 'success' ? 'file-success' : 'file-error';
                        var icon2 = file.status === 'success' ? 'fa-check-circle' : 'fa-times-circle';
                        filesHtml += '<div class="file-item ' + status + '"><i class="fa ' + icon2 + '"></i> ' + file.path + '</div>';
                    }
                });
                filesHtml += '</div>';
            }

            var contentHtml;
            if (isUser) {
                contentHtml = this.escapeHtml(content).replace(/\n/g, '<br>');
            } else {
                contentHtml = this.renderMarkdown(content);
            }

            // 活动时间线容器（仅 AI 消息）：思考折叠节点，历史回填时置于时间线首位
            // （实时流式中思考与工具交错折叠，落库的 thinking 为整体文本，无法还原交错顺序与耗时）
            var thinkingHtml = '';
            if (!isUser && opts.thinkingContent) {
                thinkingHtml = '<div class="tool-calls-container">' +
                    '<div class="tl-thinking">' +
                    '<div class="tl-head" onclick="aidev.toggleThinkingNode(this)">' +
                    '<span class="tl-arrow"></span>' +
                    '<span class="tl-title"><i class="fa fa-lightbulb-o tl-icon"></i> 已思考</span>' +
                    '</div>' +
                    '<div class="tl-body"><span class="thinking-text">' + self.escapeHtml(opts.thinkingContent) + '</span><div class="tl-collapse" onclick="aidev.toggleThinkingNode(this)"><i class="fa fa-angle-up"></i> 收起</div></div>' +
                    '</div>' +
                    '</div>';
            }

            // 任务计划卡片（仅 AI 消息，历史回填；与流式 plan_update 渲染同构）
            var planHtml = '';
            if (!isUser && opts.plan && opts.plan.length > 0) {
                var planDone = 0;
                var planItems = '';
                $.each(opts.plan, function(i, todo) {
                    var st = todo.status || 'pending';
                    if (st === 'completed') { planDone++; }
                    var pIcon = st === 'completed' ? 'fa-check-circle' :
                        (st === 'in_progress' ? 'fa-spinner fa-spin' : 'fa-circle-thin');
                    planItems += '<div class="plan-item plan-' + st + '">' +
                        '<i class="fa ' + pIcon + '"></i>' +
                        '<span>' + self.escapeHtml(todo.content || '') + '</span>' +
                        '</div>';
                });
                var planAllDone = planDone === opts.plan.length;
                planHtml = '<div class="plan-card' + (planAllDone ? ' plan-all-done' : '') + '">' +
                    '<div class="plan-card-header">' +
                    '<i class="fa ' + (planAllDone ? 'fa-check-square-o' : 'fa-list-ul') + '"></i> 任务计划' +
                    '<span class="plan-progress">' + planDone + '/' + opts.plan.length + '</span>' +
                    '</div>' +
                    '<div class="plan-card-body">' + planItems + '</div>' +
                    '</div>';
            }

            // 用户消息的图片缩略图
            var imagesHtml = '';
            if (isUser && opts.inputImages && opts.inputImages.length > 0) {
                imagesHtml = '<div class="image-thumb-list">';
                $.each(opts.inputImages, function(i, img) {
                    var src = (typeof img === 'string') ? img : (img.url || img.path || '');
                    if (src) {
                        imagesHtml += '<img src="' + self.escapeAttr(src) + '" onclick="aidev.previewImage(this.src)">';
                    }
                });
                imagesHtml += '</div>';
            }

            // 用户消息的参考内容标签（@文件引用卡片，TRAE 式）
            var refChipsHtml = isUser ? this.buildReferenceChips(content) : '';

            // 删除按钮（仅历史消息）
            var deleteBtn = '';
            if (id) {
                deleteBtn = '<i class="fa fa-times msg-delete" title="删除此对话" onclick="aidev.deleteConversation(' + id + ', event)"></i>';
            }

            // 操作栏
            var actionsHtml = self.renderMessageActions(role, id, opts);

            return '<div class="message message-' + (isUser ? 'user' : 'ai') + '" data-msg-id="' + (id || '') + '">' +
                '<div class="msg-role"><i class="' + icon + '"></i> ' + roleName +
                (opts.createTime ? ' <span class="text-time-ms">' + self.escapeHtml(opts.createTime) + '</span>' : '') +
                '</div>' +
                thinkingHtml +
                planHtml +
                refChipsHtml +
                '<div class="msg-content' + (isUser ? '' : ' msg-markdown') + '">' + contentHtml + '</div>' +
                imagesHtml +
                deleteBtn +
                filesHtml +
                actionsHtml +
                '</div>';
        },

        /**
         * 渲染消息底部操作栏：复制 / 重新生成（AI）/ 编辑（user）/ Fork（AI）+ token 显示
         */
        renderMessageActions: function(role, id, opts) {
            var isUser = role === 'user';
            var html = '<div class="msg-actions">';
            if (id) {
                html += '<span class="act-item" onclick="aidev.copyMessage(' + id + ')"><i class="fa fa-copy"></i> 复制</span>';
                if (isUser) {
                    html += '<span class="act-item" onclick="aidev.editMessage(' + id + ')"><i class="fa fa-pencil"></i> 编辑</span>';
                } else {
                    html += '<span class="act-item" onclick="aidev.regenerateMessage(' + id + ')"><i class="fa fa-refresh"></i> 重新生成</span>';
                    html += '<span class="act-item" onclick="aidev.forkFromMessage(' + id + ')"><i class="fa fa-code-fork"></i> Fork</span>';
                    html += '<span class="act-item" onclick="aidev.restoreCheckpoint(' + id + ')" title="保留此消息及之前的对话，删除其后消息并回滚文件变更"><i class="fa fa-history"></i> 还原到此检查点</span>';
                }
            }
            if (!isUser && opts.tokensUsed) {
                html += '<span class="act-token"><i class="fa fa-bolt"></i> ' + opts.tokensUsed + ' tokens</span>';
            }
            if (!isUser && opts.model) {
                html += '<span class="act-model">' + this.escapeHtml(opts.model) + '</span>';
            }
            html += '</div>';
            return html;
        },

        /**
         * 渲染/刷新任务计划卡片（SOLO 模式）
         * plan_update 事件与历史回填共用，保证实时与历史同构
         * @param {string} streamId - 消息元素 ID（流式 id 或历史 data-msg-id）
         * @param {Array} todos - [{content, status: pending|in_progress|completed}]
         */
        renderPlanCard: function(streamId, todos) {
            if (!todos || todos.length === 0) {
                return;
            }
            var self = this;
            var $msg = this.findMsgEl(streamId);
            if (!$msg.length) {
                return;
            }

            var completed = 0;
            var items = '';
            $.each(todos, function(i, todo) {
                var status = todo.status || 'pending';
                if (status === 'completed') { completed++; }
                var icon = status === 'completed' ? 'fa-check-circle' :
                    (status === 'in_progress' ? 'fa-spinner fa-spin' : 'fa-circle-thin');
                items += '<div class="plan-item plan-' + status + '">' +
                    '<i class="fa ' + icon + '"></i>' +
                    '<span>' + self.escapeHtml(todo.content || '') + '</span>' +
                    '</div>';
            });

            var allDone = completed === todos.length;
            var cardHtml = '<div class="plan-card' + (allDone ? ' plan-all-done' : '') + '">' +
                '<div class="plan-card-header">' +
                '<i class="fa ' + (allDone ? 'fa-check-square-o' : 'fa-list-ul') + '"></i> 任务计划' +
                '<span class="plan-progress">' + completed + '/' + todos.length + '</span>' +
                '</div>' +
                '<div class="plan-card-body">' + items + '</div>' +
                '</div>';

            var $existing = $msg.find('.plan-card');
            if ($existing.length) {
                $existing.replaceWith(cardHtml);
            } else {
                // 插入到活动时间线容器之前；无时间线则插到正文之前
                if ($msg.find('.tool-calls-container').length) {
                    $msg.find('.tool-calls-container').first().before(cardHtml);
                } else {
                    $msg.find('.msg-content').first().before(cardHtml);
                }
            }
            self.scrollToBottom();
        },

        bindThinkingPanelEvents: function() {
            // 思考面板始终可见，无需折叠切换
        },

        previewImage: function(src) {
            layer.open({
                type: 1,
                title: false,
                shadeClose: true,
                area: ['80%', '80%'],
                content: '<img src="' + src + '" style="width:100%;height:100%;object-fit:contain;">'
            });
        },

        renderMarkdown: function(text) {
            var html;
            if (typeof marked !== 'undefined' && typeof marked.parse === 'function') {
                try {
                    html = marked.parse(text);
                } catch (e) {
                    // Markdown 解析失败时降级为纯文本
                    return this.escapeHtml(text).replace(/\n/g, '<br>');
                }
            } else {
                html = this.escapeHtml(text).replace(/\n/g, '<br>');
            }
            // 包裹代码块，默认折叠
            html = this.wrapCodeBlocks(html);
            // 增强 Artisan 命令代码块，添加"执行"按钮
            html = this.enhanceArtisanBlocks(html);
            return html;
        },

        /**
         * 将 <pre><code> 包裹为可折叠的代码块
         */
        wrapCodeBlocks: function(html) {
            // 匹配 <pre><code class="language-xxx">...</code></pre>
            return html.replace(/<pre><code(\s[^>]*)?>([\s\S]*?)<\/code><\/pre>/g, function(match, attrs, code) {
                var lang = 'code';
                if (attrs) {
                    var m = attrs.match(/class="[^"]*language-(\w+)/);
                    if (m) { lang = m[1]; }
                }
                return '<div class="code-block collapsed">' +
                    '<div class="code-block-header">' +
                    '<span class="lang-tag">' + lang + '</span>' +
                    '<span class="btn-toggle" data-action="code-toggle">展开</span>' +
                    '</div>' +
                    '<pre><code' + (attrs || '') + '>' + code + '</code></pre>' +
                    '</div>';
            });
        },

        /**
         * 增强 Artisan 命令代码块，添加"执行"按钮
         * 检测代码块中是否包含 php artisan 命令，如果是则为每条命令添加执行按钮
         */
        enhanceArtisanBlocks: function(html) {
            var self = this;
            // 查找包含 php artisan 的代码块
            return html.replace(/<div class="code-block[^"]*">([\s\S]*?)<\/div>/g, function(match, inner) {
                // 检测代码块内容是否包含 php artisan 命令
                if (inner.indexOf('php artisan') === -1 && inner.indexOf('php&nbsp;artisan') === -1) {
                    return match;
                }

                // 为每行 php artisan 命令添加执行按钮
                var enhanced = inner.replace(/<code>([\s\S]*?)<\/code>/g, function(codeMatch, codeContent) {
                    var lines = codeContent.split('\n');
                    var result = [];
                    for (var i = 0; i < lines.length; i++) {
                        var line = lines[i];
                        // 解码 HTML 实体
                        var decoded = line.replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"');
                        // 匹配 php artisan 命令（可能带注释）
                        var cmdMatch = decoded.match(/^\s*(php\s+artisan\s+\S+(?:\s+[^\s#]*)*)\s*(?:#.*)?$/);
                        if (cmdMatch) {
                            var cmd = cmdMatch[1].trim();
                            var escapedCmd = self.escapeHtml(cmd);
                            result.push('<div class="artisan-cmd-line">' +
                                '<span class="artisan-cmd-text">' + line + '</span>' +
                                '<button class="artisan-run-btn" data-cmd="' + escapedCmd + '" onclick="aidev.runArtisanCmd(this)">' +
                                '<i class="fa fa-play"></i> 执行' +
                                '</button>' +
                                '</div>');
                        } else {
                            result.push(line);
                        }
                    }
                    return '<code>' + result.join('\n') + '</code>';
                });

                return enhanced;
            });
        },

        /**
         * 执行 Artisan 命令
         */
        runArtisanCmd: function(btn) {
            var cmd = btn.getAttribute('data-cmd');
            var $btn = $(btn);
            var $line = $btn.closest('.artisan-cmd-line');

            if (!cmd) return;

            // 防止重复点击
            if ($btn.prop('disabled')) return;

            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 执行中...');

            $.ajax({
                url: '/api/admin/cmspro/aidev/artisan/run',
                type: 'POST',
                dataType: 'json',
                data: { command: cmd },
                success: function(res) {
                    $btn.prop('disabled', false).html('<i class="fa fa-play"></i> 执行');
                    if (res.code === 0 && res.data) {
                        var output = res.data.output || '(无输出)';
                        var success = res.data.success;
                        var exitCode = res.data.exit_code;
                        var html = '<div class="artisan-result ' + (success ? 'success' : 'error') + '">' +
                            '<div class="artisan-result-header">' +
                            '<i class="fa ' + (success ? 'fa-check-circle' : 'fa-times-circle') + '"></i> ' +
                            (success ? '执行成功' : '执行失败') + ' (退出码: ' + exitCode + ')' +
                            '</div>' +
                            '<pre class="artisan-result-output">' + aidev.escapeHtml(output) + '</pre>' +
                            '</div>';
                        // 移除旧结果，添加新结果
                        $line.next('.artisan-result').remove();
                        $line.after(html);
                    } else {
                        layer.msg(res.message || '执行失败', { icon: 2 });
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html('<i class="fa fa-play"></i> 执行');
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        },

        // ========== 文件树相关方法 ==========

        toggleFileTree: function() {
            var $panel = $('#fileTreePanel');
            $panel.toggleClass('collapsed');
        },

        // ========== 应用预览面板（真实预览 + 控制台日志） ==========

        previewLoaded: false,

        togglePreview: function() {
            var self = this;
            var $panel = $('#previewPanel');
            $panel.toggleClass('collapsed');

            // 首次展开时加载预览地址
            if (!$panel.hasClass('collapsed') && !self.previewLoaded) {
                self.previewLoaded = true;
                self.loadPreviewInfo();
            }
        },

        loadPreviewInfo: function() {
            var self = this;
            if (!self.currentProjectId) {
                $('#previewUrlInput').val('').attr('placeholder', '选择项目后自动填充预览地址');
                return;
            }
            $.get('/api/admin/cmspro/aidev/preview-info', {
                project_id: self.currentProjectId
            }, function(res) {
                if (res.code === 0 && res.data) {
                    $('#previewUrlInput').val(res.data.url);
                    self.navigatePreview();
                } else {
                    $('#previewUrlInput').val('').attr('placeholder', res.message || '无法获取预览地址');
                }
            });
        },

        navigatePreview: function() {
            var url = $('#previewUrlInput').val().trim();
            if (!url) {
                layer.msg('请输入预览地址', { icon: 0 });
                return;
            }
            $('#previewFrame')[0].src = url;
        },

        switchPreviewTab: function(tab) {
            $('#previewPanel .preview-tab').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
            $('#previewPagePane').toggle(tab === 'page');
            $('#previewLogsPane').toggle(tab === 'logs');
            if (tab === 'logs' && $('#previewLogsContent').data('loaded') !== true) {
                aidev.loadAppLogs();
            }
        },

        loadAppLogs: function() {
            $.get('/api/admin/cmspro/aidev/app-logs', { lines: 200 }, function(res) {
                if (res.code === 0 && res.data) {
                    var text = res.data.lines && res.data.lines.length > 0
                        ? res.data.lines.join('\n')
                        : (res.data.message || '暂无日志');
                    $('#previewLogsContent').text(text).data('loaded', true);
                    $('#previewLogsContent').scrollTop($('#previewLogsContent')[0].scrollHeight);
                } else {
                    $('#previewLogsContent').text(res.message || '日志加载失败');
                }
            }).fail(function() {
                $('#previewLogsContent').text('日志请求失败');
            });
        },

        refreshPreview: function() {
            var activeTab = $('#previewPanel .preview-tab.active').data('tab');
            if (activeTab === 'logs') {
                this.loadAppLogs();
            } else {
                var frame = $('#previewFrame')[0];
                if (frame.src && frame.src !== 'about:blank') {
                    frame.contentWindow.location.reload();
                } else {
                    this.navigatePreview();
                }
            }
        },

        toggleToolPanel: function(el) {
            var $panel = $(el).closest('.tool-call-panel');
            $panel.toggleClass('expanded');
            // file_read 结果 ACE 视图：展开时懒初始化，收起时销毁实例释放资源
            if ($panel.hasClass('expanded')) {
                this.initToolAce($panel);
            } else {
                this.destroyToolAce($panel);
            }
        },

        /**
         * 初始化面板内 file_read 结果的 ACE 只读代码视图（面板展开时才创建实例）
         *
         * 原文为「行号→内容」格式：剥离行号前缀后按文件扩展名语法高亮，
         * gutter 行号从首行行号起始；ACE 环境不可用时回退纯文本展示
         */
        initToolAce: function($panel) {
            var self = this;
            $panel.find('.tool-ace').each(function() {
                if ($(this).data('ace-inited')) return;
                var $host = $(this);
                var raw = $host.siblings('.tool-ace-src').text() || '';

                if (typeof ace === 'undefined') {
                    $host.closest('.tool-ace-wrap')
                        .replaceWith('<pre class="tool-code">' + self.escapeHtml(raw) + '</pre>');
                    return;
                }

                // 剥离「N→」行号前缀（右对齐空格 + 数字 + →），首行行号作为 gutter 起始值
                var firstLine = parseInt($host.data('first-line'), 10);
                var codeLines = [];
                var lines = raw.split('\n');
                for (var i = 0; i < lines.length; i++) {
                    var m = lines[i].match(/^\s*(\d+)→(.*)$/);
                    if (m) {
                        if (isNaN(firstLine)) firstLine = parseInt(m[1], 10);
                        codeLines.push(m[2]);
                    } else {
                        codeLines.push(lines[i]);
                    }
                }

                var editor = ace.edit(this);
                editor.setTheme('ace/theme/monokai');
                editor.session.setMode(self.getAceMode($host.data('path') || ''));
                editor.setReadOnly(true);
                editor.setFontSize(12);
                editor.setShowPrintMargin(false);
                editor.setHighlightActiveLine(false);
                editor.setOption('firstLineNumber', isNaN(firstLine) ? 1 : firstLine);
                editor.setValue(codeLines.join('\n'), -1);
                editor.renderer.setScrollMargin(4, 4, 0, 0);
                editor.renderer.setPadding(6);
                // 高度按行数自适应（上限 280px，与原 tool-code 展示一致）
                this.style.height = Math.min(Math.max(Math.round(codeLines.length * editor.renderer.getLineHeight()) + 8, 60), 280) + 'px';
                // 延迟 resize：容器初始高度为 0，onResize 检测到 !height 会直接返回不渲染；
                // 需等浏览器重排（clientHeight 更新）后再触发渲染，与文件编辑弹窗一致
                setTimeout(function() { editor.resize(); }, 50);
                $host.data('ace-inited', true);
            });
        },

        /** 收起面板时销毁 ACE 实例释放内存（下次展开按原文重建） */
        destroyToolAce: function($panel) {
            $panel.find('.tool-ace').each(function() {
                if (this.env && this.env.editor) {
                    this.env.editor.destroy();
                    this.env = null;
                }
                $(this).empty().removeData('ace-inited');
            });
        },

        /**
         * 取消正在执行的工具调用
         * 通过独立请求写入 Redis 取消标志，工具执行循环检测到后终止子进程
         */
        cancelTool: function(callId, btn) {
            var $btn = $(btn);
            if ($btn.data('cancelling')) return;
            $btn.data('cancelling', true);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 取消中...');
            $.ajax({
                url: '/api/admin/cmspro/aidev/cancel-tool',
                type: 'POST',
                data: JSON.stringify({ call_id: callId }),
                contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'X-Requested-With': 'XMLHttpRequest' },
                success: function() {
                    $btn.html('<i class="fa fa-times"></i> 已请求取消');
                },
                error: function() {
                    $btn.prop('disabled', false).data('cancelling', false);
                    $btn.html('<i class="fa fa-times"></i> 取消失败，重试');
                }
            });
        },

        /**
         * 思考节点折叠切换（TraeWork 式时间线）
         * 进行中点击可暂时收起/展开；完成后点击回看思考全文
         */
        toggleThinkingNode: function(el) {
            $(el).closest('.tl-thinking').toggleClass('open');
        },

        // ========== SOLO 模式：工具活动文案 + 完成报告卡片 ==========

        /** 工具元信息：图标、动词、参数中作为展示目标的字段 */
        toolMeta: {
            file_read:      { icon: 'fa-file-text-o',    verb: '读取文件',     target: 'path' },
            file_write:     { icon: 'fa-pencil-square-o', verb: '写入文件',    target: 'path' },
            edit_file:      { icon: 'fa-pencil',         verb: '编辑文件',    target: 'path' },
            file_delete:    { icon: 'fa-trash-o',        verb: '删除文件',     target: 'path' },
            file_search:    { icon: 'fa-search',         verb: '搜索文件',     target: 'keyword' },
            code_search:    { icon: 'fa-code',           verb: '搜索代码',     target: 'query' },
            list_directory: { icon: 'fa-folder-o',       verb: '浏览目录',     target: 'path' },
            parse_file:     { icon: 'fa-sitemap',        verb: '解析文件',     target: 'path' },
            get_diagnostics:{ icon: 'fa-stethoscope',    verb: '语法检查',     target: 'path' },
            php_sandbox:    { icon: 'fa-flask',          verb: '执行沙盒代码', target: null },
            run_command:    { icon: 'fa-terminal',       verb: '执行命令',     target: 'command' },
            http_request:   { icon: 'fa-globe',          verb: 'HTTP 请求',    target: 'url' },
            search_web:     { icon: 'fa-globe',          verb: '联网搜索',     target: 'query' },
            generate_image: { icon: 'fa-picture-o',      verb: '生成图片',     target: 'path' },
            fetch_page:     { icon: 'fa-chrome',         verb: '模拟浏览器访问', target: 'url' },
            db_query:       { icon: 'fa-database',       verb: '查询数据库',   target: 'sql' },
            ask_user:       { icon: 'fa-question-circle', verb: '询问用户',    target: null },
            Task:           { icon: 'fa-sitemap',         verb: '子代理',      target: 'title' }
        },

        /**
         * 工具参数友好描述：将 JSON 参数转为一句话自然语言（替代裸 JSON 展示）
         * 返回空串表示无法生成（未知工具/缺关键字段），调用方回退 JSON 展示
         */
        formatToolArgsDesc: function(name, args) {
            args = args || {};
            var p = function(k) {
                return (args[k] !== undefined && args[k] !== null) ? String(args[k]) : '';
            };
            switch (name) {
                case 'file_read':
                    if (!p('path')) return '';
                    return '读取文件 ' + p('path') +
                        (p('offset') ? '（第 ' + p('offset') + ' 行起' + (p('limit') ? '，' + p('limit') + ' 行' : '') + '）' : '');
                case 'file_write':
                    if (!p('path')) return '';
                    return '写入文件 ' + p('path') + '（' + p('content').length + ' 字符）';
                case 'edit_file':
                    if (!p('path')) return '';
                    return '编辑文件 ' + p('path') + '（' + (args.replace_all ? '全部替换' : '替换一处') + '）';
                case 'file_delete':
                    return p('path') ? '删除文件 ' + p('path') : '';
                case 'file_search':
                    if (!p('keyword')) return '';
                    return '搜索文件名「' + p('keyword') + '」' + (p('glob') ? '（匹配 ' + p('glob') + '）' : '');
                case 'code_search':
                    if (!p('query')) return '';
                    return '搜索代码「' + p('query') + '」' + (args.regex ? '（正则模式）' : '');
                case 'list_directory':
                    return p('path') ? '打开文件夹 ' + p('path') : '';
                case 'parse_file':
                    return p('path') ? '解析文件 ' + p('path') : '';
                case 'get_diagnostics':
                    return p('path') ? '语法检查 ' + p('path') : '';
                case 'php_sandbox':
                    return '执行 PHP 沙盒代码' + (p('code') ? '（' + p('code').length + ' 字符）' : '');
                case 'run_command':
                    if (!p('command')) return '';
                    return '执行命令：' + p('command');
                case 'http_request':
                    if (!p('url')) return '';
                    return (p('method') || 'GET') + ' 请求 ' + p('url');
                case 'search_web':
                    return p('query') ? '联网搜索「' + p('query') + '」' : '';
                case 'generate_image':
                    return p('path') ? '生成图片到 ' + p('path') : '';
                case 'fetch_page':
                    return p('url') ? '访问页面 ' + p('url') : '';
                case 'db_query':
                    if (!p('sql')) return '';
                    return '执行 SQL：' + p('sql').substring(0, 80) + (p('sql').length > 80 ? '...' : '');
                case 'Task':
                    return p('title') ? '子任务：' + p('title') : '';
                default:
                    return '';
            }
        },

        // ask_user 向导状态缓存：call_id → { steps, idx, selections }
        // selections[stepIndex] = { labels: [...] }（choice 步）或 { text: '...' }（text 步）
        askUserStates: {},

        /**
         * 归一化 ask_user 参数为步骤数组
         * 多步模式：args.steps（每步 choice 选项 / text 文本补充）；
         * 单步模式：顶层 question/choices 包装为单元素数组
         */
        normalizeAskUserSteps: function(args) {
            if (Array.isArray(args.steps) && args.steps.length > 0) {
                return args.steps.map(function(s) {
                    return {
                        type: (s && s.type) === 'text' ? 'text' : 'choice',
                        question: (s && s.question) || '',
                        header: (s && s.header) || '',
                        choices: (s && Array.isArray(s.choices)) ? s.choices : [],
                        multi_select: !!(s && s.multi_select),
                        optional: !s || s.optional !== false
                    };
                });
            }
            return [{
                type: 'choice',
                question: args.question || '',
                header: args.header || '',
                choices: Array.isArray(args.choices) ? args.choices : [],
                multi_select: !!args.multi_select,
                optional: true
            }];
        },

        /**
         * 渲染 ask_user 交互卡片（单步 / 多步向导）
         * @param {string} callId 工具调用ID
         * @param {Object} args {question, header, choices, multi_select} 或 {header, steps}
         * @param {boolean} interactive true=流式可交互，false=历史回填只读
         * @returns {string} 卡片 HTML
         */
        renderAskUserCard: function(callId, args, interactive) {
            var self = this;
            var steps = self.normalizeAskUserSteps(args);
            var isWizard = steps.length > 1 || steps[0].type === 'text';
            var header = self.escapeHtml(args.header || steps[0].header || '请选择');

            var state = null;
            if (interactive) {
                state = { steps: steps, idx: 0, selections: [] };
                self.askUserStates[callId] = state;
            }

            var html = '<div class="ask-user-card ' + (interactive ? 'interactive' : 'readonly') + '" data-call-id="' + self.escapeHtml(String(callId)) + '" data-wizard="' + (isWizard ? 1 : 0) + '">' +
                '<div class="ask-user-head">' +
                '<i class="fa fa-question-circle"></i>' +
                '<span class="ask-user-header-tag">' + header + '</span>' +
                '<span class="ask-user-status">' + (interactive ? '等待选择' : '已询问') + '</span>' +
                '</div>';

            if (!interactive) {
                // 历史回填：平铺展示全部步骤问题与选项（tool_logs 未存用户选择，仅展示询问内容）
                $.each(steps, function(i, s) {
                    html += self.buildAskUserStepStatic(s, i, steps.length);
                });
                html += '</div>';
                return html;
            }

            if (isWizard) {
                html += '<div class="ask-user-progress"></div>' +
                    '<div class="ask-user-steps">' + self.buildAskUserStepHtml(state) + '</div>' +
                    '<div class="ask-user-footer">' +
                    '<button type="button" class="ask-user-prev">上一步</button>' +
                    '<span class="ask-user-selected"></span>' +
                    '<button type="button" class="ask-user-confirm">下一步</button>' +
                    '</div>';
            } else {
                // 单步纯选项：沿用简洁布局
                html += '<div class="ask-user-steps">' + self.buildAskUserStepHtml(state) + '</div>' +
                    '<div class="ask-user-other"><i class="fa fa-pencil"></i> 其他（点击输入框自由输入）</div>' +
                    '<div class="ask-user-footer">' +
                    '<span class="ask-user-selected"></span>' +
                    '<button type="button" class="ask-user-confirm" disabled>确认选择</button>' +
                    '</div>';
            }
            html += '</div>';
            return html;
        },

        /**
         * 渲染工具审批卡片（TRAE 式分级审批）
         * confirm 模式工具挂起后由 tool_approval 事件触发渲染，tool_logs_saved 事件回填 log_id 激活按钮
         * @param {string} callId 工具调用ID
         * @param {string} name 工具名
         * @param {Object} args 工具参数
         * @param {number|null} logId 日志ID（null 表示等待落库回填，按钮禁用）
         * @param {string} status 'waiting'（流式中等待log_id）| 'pending'（可审批）| 'executing'（已批准后台执行中）| 'rejected'（历史只读）
         * @returns {string} 卡片 HTML
         */
        renderToolApprovalCard: function(callId, name, args, logId, status) {
            var meta = this.toolMeta[name] || { icon: 'fa-wrench', verb: name };
            var argsStr = '';
            try { argsStr = JSON.stringify(args, null, 2); } catch (e) { argsStr = String(args); }

            var statusHtml = '';
            var footerHtml = '';
            if (status === 'waiting') {
                statusHtml = '<i class="fa fa-hourglass-half"></i> 等待审批';
                footerHtml = '<div class="tool-approval-footer">' +
                    '<button type="button" class="tool-approval-reject" disabled>拒绝</button>' +
                    '<button type="button" class="tool-approval-approve" disabled>批准执行</button>' +
                    '</div>';
            } else if (status === 'pending') {
                statusHtml = '<i class="fa fa-hand-pointer-o"></i> 等待你的审批';
                footerHtml = '<div class="tool-approval-footer">' +
                    '<button type="button" class="tool-approval-reject" onclick="aidev.approveTool(' + logId + ', \'reject\', this)">拒绝</button>' +
                    '<button type="button" class="tool-approval-approve" onclick="aidev.approveTool(' + logId + ', \'approve\', this)">批准执行</button>' +
                    '</div>';
            } else if (status === 'executing') {
                statusHtml = '<i class="fa fa-spinner fa-spin"></i> 已批准，执行中...';
            } else {
                statusHtml = '<i class="fa fa-ban"></i> 已拒绝';
            }

            return '<div class="tool-approval-card' + (status === 'rejected' || status === 'executing' ? ' locked' : '') + '" data-call-id="' + this.escapeHtml(String(callId)) + '"' +
                (logId ? ' data-log-id="' + logId + '"' : '') + '>' +
                '<div class="tool-approval-head">' +
                '<i class="fa ' + meta.icon + '"></i>' +
                '<span>工具执行需要审批</span>' +
                '<span class="tool-approval-tool">' + this.escapeHtml(name) + '</span>' +
                '<span class="tool-approval-status">' + statusHtml + '</span>' +
                '</div>' +
                '<div class="tool-approval-args"><strong>参数：</strong><pre>' + this.escapeHtml(argsStr) + '</pre></div>' +
                (status === 'rejected' || status === 'executing' ? '' : '<div class="tool-approval-tip"><i class="fa fa-shield"></i> 该工具已配置为需人工审批。批准后将立即执行并自动继续任务；拒绝后 AI 将收到拒绝信息并调整方案。</div>') +
                '<div class="tool-approval-result"></div>' +
                footerHtml +
                '</div>';
        },

        /**
         * 工具审批操作（批准执行 / 拒绝）
         * 批准：后端标记 executing 并立即受理（工具转后台执行，避免长命令同步等待触发网关 504）
         *       → 卡片锁定为"执行中" → 轮询日志状态 → 拿到终态后展示结果并自动续跑对话
         * 拒绝：标记 rejected → 卡片锁定 → 填入拒绝信息自动续跑（AI 据此调整方案）
         * @param {number} logId 挂起日志ID
         * @param {string} decision 'approve' | 'reject'
         * @param {Element} btn 触发按钮
         */
        approveTool: function(logId, decision, btn) {
            var self = this;
            var $card = $(btn).closest('.tool-approval-card');
            if (!logId || $card.hasClass('locked')) { return; }

            var toolName = $card.find('.tool-approval-tool').text();
            var $approve = $card.find('.tool-approval-approve');
            var $reject = $card.find('.tool-approval-reject');
            $approve.prop('disabled', true).text(decision === 'approve' ? '执行中...' : '批准执行');
            $reject.prop('disabled', true);

            $.post('/api/admin/cmspro/aidev/tools/' + logId + '/approve', { decision: decision })
                .done(function(res) {
                    if (res.code !== 0) {
                        layer.msg(res.message || '审批操作失败', { icon: 2 });
                        $approve.prop('disabled', false).text('批准执行');
                        $reject.prop('disabled', false);
                        return;
                    }
                    var data = res.data || {};
                    if (decision === 'approve' && data.status === 'executing') {
                        // 受理成功：工具在后台执行，锁定卡片进入轮询
                        $card.addClass('locked');
                        $card.find('.tool-approval-status').html('<i class="fa fa-spinner fa-spin"></i> 已批准，执行中...');
                        self.pollApprovalResult(logId, $card, toolName);
                        return;
                    }
                    // 同步终态（CLI 环境即时执行完成 / 幂等跳过 / 拒绝）：直接锁定渲染
                    self.lockApprovalCard($card, decision, toolName, data);
                })
                .fail(function() {
                    layer.msg('网络错误，审批操作未完成', { icon: 2 });
                    $approve.prop('disabled', false).text('批准执行');
                    $reject.prop('disabled', false);
                });
        },

        /**
         * 轮询审批工具执行结果（工具在后台执行，每3秒查询一次日志状态）
         * 拿到 done/rejected 终态后锁定卡片渲染结果并自动续跑；超时（330s，覆盖 test 命令300s）提示刷新查看
         * 会话切换导致卡片脱离文档时静默停止轮询（不触发续跑）
         */
        pollApprovalResult: function(logId, $card, toolName) {
            var self = this;
            var startedAt = Date.now();
            var timer = setInterval(function() {
                // 卡片已脱离文档（会话切换）：停止轮询，不渲染不续跑
                if (!$.contains(document, $card[0])) {
                    clearInterval(timer);
                    return;
                }
                // 超时保护：后台执行最长330秒（test 命令工具层超时300s + 余量）
                if (Date.now() - startedAt > 330000) {
                    clearInterval(timer);
                    $card.find('.tool-approval-status').html('<i class="fa fa-question-circle"></i> 执行超时');
                    $card.find('.tool-approval-result').html('<em>工具执行较久未返回结果，请稍后刷新页面查看日志状态。</em>');
                    return;
                }
                $.get('/api/admin/cmspro/aidev/tools/' + logId + '/status')
                    .done(function(res) {
                        if (res.code !== 0) { return; } // 网络抖动：下轮重试
                        var data = res.data || {};
                        if (data.status === 'executing') { return; } // 仍在执行
                        clearInterval(timer);
                        self.lockApprovalCard($card, 'approve', toolName, data);
                    });
            }, 3000);
        },

        /**
         * 审批完成后锁定卡片并自动续跑对话
         * 批准 → 展示执行结果；拒绝 → 展示拒绝说明
         * 续跑消息填入输入框并延迟自动发送（与 ask_user 打断续跑同构）
         */
        lockApprovalCard: function($card, decision, toolName, data) {
            var self = this;
            $card.addClass('locked');

            var resultHtml = '';
            var followUp = '';
            if (decision === 'approve') {
                $card.find('.tool-approval-status').html('<i class="fa fa-check-circle text-success"></i> 已批准');
                if (data.skipped && data.status !== 'done') {
                    // 幂等：日志已被别处处理且非完成态（另一页面刚批准还在执行），仅同步状态
                    resultHtml = '<em>该工具调用已在别处处理</em>';
                } else if (data.success) {
                    var resultText = '';
                    try { resultText = JSON.stringify(data.result, null, 2); } catch (e) { resultText = String(data.result); }
                    if (resultText.length > 1500) { resultText = resultText.substring(0, 1500) + '\n... (已截断)'; }
                    resultHtml = '<strong>执行结果：</strong><pre>' + self.escapeHtml(resultText) + '</pre>';
                    followUp = '已批准执行 ' + toolName + ' 工具，执行结果：\n' + resultText;
                } else {
                    resultHtml = '<strong>执行失败：</strong><pre>' + self.escapeHtml(data.error || '执行失败') + '</pre>';
                    followUp = '已批准执行 ' + toolName + ' 工具，但执行失败：' + (data.error || '执行失败');
                }
            } else {
                $card.find('.tool-approval-status').html('<i class="fa fa-ban"></i> 已拒绝');
                resultHtml = '<em>已拒绝执行该工具调用</em>';
                followUp = '已拒绝执行 ' + toolName + ' 工具，请调整方案或改用其他方式完成当前任务。';
            }
            $card.find('.tool-approval-result').html(resultHtml);

            // 填入续跑消息并自动发送：后端在挂起时已提前结束本轮流（isLoading 已复位）
            var input = $('#messageInput');
            var existing = $.trim(input.val());
            input.val((existing ? existing + '\n\n' : '') + followUp + '\n').trigger('input');
            setTimeout(function() {
                if (!self.isLoading) {
                    self.sendMessage();
                }
            }, 300);
        },

        /**
         * 生成向导当前步骤内容 HTML（依据 state.idx，恢复已选状态）
         */
        buildAskUserStepHtml: function(state) {
            var self = this;
            var i = state.idx;
            var s = state.steps[i];
            var sel = state.selections[i] || {};
            var html = '<div class="ask-user-question">' + self.escapeHtml(s.question || '') + '</div>';

            if (s.type === 'text') {
                var val = self.escapeHtml(sel.text || '');
                var ph = s.optional ? '选填，可留空' : '必填';
                html += '<textarea class="ask-user-textarea" placeholder="' + ph + '">' + val + '</textarea>';
                return html;
            }

            html += '<div class="ask-user-choices">';
            var multi = !!s.multi_select;
            var chosen = sel.labels || [];
            $.each(s.choices, function(ci, c) {
                var label = self.escapeHtml(c.label || ('选项' + (ci + 1)));
                var desc = c.description ? '<span class="ask-user-choice-desc">' + self.escapeHtml(c.description) + '</span>' : '';
                var isSel = chosen.indexOf(String(c.label)) !== -1;
                var icon = multi ? (isSel ? 'fa-check-square-o' : 'fa-square-o') : (isSel ? 'fa-dot-circle-o' : 'fa-circle-o');
                html += '<div class="ask-user-choice' + (isSel ? ' selected' : '') + '" data-index="' + ci + '">' +
                    '<i class="fa ' + icon + '"></i>' +
                    '<span class="ask-user-choice-label">' + label + '</span>' + desc +
                    '</div>';
            });
            html += '</div>';
            return html;
        },

        /**
         * 生成只读步骤展示 HTML（历史回填平铺）
         */
        buildAskUserStepStatic: function(step, index, total) {
            var self = this;
            var tag = total > 1 ? '第 ' + (index + 1) + '/' + total + ' 步 · ' : '';
            var html = '<div class="ask-user-step-static">' +
                '<div class="ask-user-step-title">' + self.escapeHtml(tag + (step.header || '')) + '</div>' +
                '<div class="ask-user-question">' + self.escapeHtml(step.question || '') + '</div>';
            if (step.type === 'choice') {
                html += '<div class="ask-user-choices">';
                var multi = !!step.multi_select;
                $.each(step.choices, function(ci, c) {
                    var label = self.escapeHtml(c.label || ('选项' + (ci + 1)));
                    var desc = c.description ? '<span class="ask-user-choice-desc">' + self.escapeHtml(c.description) + '</span>' : '';
                    html += '<div class="ask-user-choice">' +
                        '<i class="fa ' + (multi ? 'fa-square-o' : 'fa-circle-o') + '"></i>' +
                        '<span class="ask-user-choice-label">' + label + '</span>' + desc +
                        '</div>';
                });
                html += '</div>';
            } else {
                html += '<div class="ask-user-text-note">多行文本补充（' + (step.optional ? '选填' : '必填') + '）</div>';
            }
            html += '</div>';
            return html;
        },

        /**
         * 刷新向导卡片的当前步骤区 / 进度条 / 底部按钮状态
         */
        refreshAskUserCard: function($card, state) {
            var self = this;
            var total = state.steps.length;
            var i = state.idx;
            var s = state.steps[i];
            var isLast = i === total - 1;
            var isWizard = total > 1 || state.steps[0].type === 'text';

            $card.find('.ask-user-steps').html(self.buildAskUserStepHtml(state));
            $card.find('.ask-user-progress').text('第 ' + (i + 1) + '/' + total + ' 步 · ' + (s.header || ''));

            var $prev = $card.find('.ask-user-prev');
            if ($prev.length) {
                $prev.toggle(i > 0);
            }

            var $confirm = $card.find('.ask-user-confirm');
            var sel = state.selections[i] || {};
            var ready;
            if (s.type === 'text') {
                ready = s.optional || !!(sel.text && sel.text.trim());
            } else {
                ready = (sel.labels || []).length > 0;
            }
            $confirm.prop('disabled', !ready);
            $confirm.text(isLast ? '确认选择' : (isWizard ? '下一步' : '确认选择'));

            var $sel = $card.find('.ask-user-selected');
            if (s.type === 'choice' && (sel.labels || []).length > 0) {
                $sel.text('已选 ' + sel.labels.length + ' 项');
            } else if (s.type === 'text' && sel.text && sel.text.trim()) {
                $sel.text('已填写');
            } else {
                $sel.text('');
            }

            var $other = $card.find('.ask-user-other');
            if ($other.length) {
                $other.toggle(isLast);
            }
        },

        /**
         * 组装提交汇总文本（填入回复区）
         */
        buildAskUserSummary: function(state, cardTitle) {
            var lines = [];
            var single = state.steps.length === 1 && state.steps[0].type === 'choice';
            var s0 = state.selections[0] || {};

            if (single) {
                var head = '[选择] ' + cardTitle + '：';
                if ((s0.labels || []).length === 1) {
                    return head + s0.labels[0];
                }
                return head + '\n' + (s0.labels || []).map(function(l) { return '- ' + l; }).join('\n');
            }

            $.each(state.steps, function(i, s) {
                var sel = state.selections[i] || {};
                var label = s.header || ('步骤' + (i + 1));
                if (s.type === 'text') {
                    var text = (sel.text || '').trim();
                    if (text) {
                        lines.push((i + 1) + '. ' + label + '：' + text);
                    }
                    return;
                }
                var ls = sel.labels || [];
                if (ls.length === 1) {
                    lines.push((i + 1) + '. ' + label + '：' + ls[0]);
                } else if (ls.length > 1) {
                    lines.push((i + 1) + '. ' + label + '：');
                    $.each(ls, function(j, l) { lines.push('- ' + l); });
                }
            });
            return '[选择] ' + cardTitle + '：\n' + lines.join('\n');
        },

        /**
         * 工具执行完成后生成友好标题（如"已创建 Post.php"）
         * 依据 tool_result 事件的 result（含 path/backup/count 等字段）
         */
        formatToolDoneLabel: function(evt) {
            if (!evt.success) {
                return '执行失败';
            }
            var result = evt.result || {};
            var name = evt.name || '';
            var path = String(result.path || '').split(/[\/\\]/).pop();
            switch (name) {
                case 'file_read':
                    return '已读取 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'file_write':
                    return (result.backup ? '已修改 <strong>' : '已创建 <strong>') + this.escapeHtml(path) + '</strong>';
                case 'edit_file':
                    return '已编辑 <strong>' + this.escapeHtml(path) + '</strong>' +
                        (result.occurrences > 1 ? '（' + result.occurrences + ' 处）' : '');
                case 'file_delete':
                    // 批量删除：汇总展示删除/失败数；单文件：展示文件名
                    if (result.deleted_count != null) {
                        return '已删除 <strong>' + result.deleted_count + '</strong> 个文件' +
                            (result.failed_count > 0 ? '（失败 ' + result.failed_count + ' 个）' : '');
                    }
                    return '已删除 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'get_diagnostics':
                    return result.ok ? '语法检查通过' :
                        ('发现语法错误' + (result.error_line ? '（第 ' + this.escapeHtml(String(result.error_line)) + ' 行）' : ''));
                case 'file_search':
                case 'code_search':
                case 'list_directory':
                    var count = result.count != null ? result.count : (result.results ? result.results.length : 0);
                    return '找到 ' + count + ' 条结果';
                case 'db_query':
                    return '查询到 ' + (result.row_count != null ? result.row_count : '若干') + ' 行';
                case 'run_command':
                    return '命令执行完成';
                case 'parse_file':
                    return '已解析 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'php_sandbox':
                    return '沙盒执行完成';
                case 'http_request':
                    return '请求完成' + (result.status_code ? '（HTTP ' + this.escapeHtml(String(result.status_code)) + '）' : '');
                case 'search_web':
                    var n = result.results ? result.results.length : 0;
                    return '已搜索 <strong>' + this.escapeHtml(String(result.query || '')) + '</strong>，获得 ' + n + ' 条结果';
                case 'generate_image':
                    return '已生成图片 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'fetch_page':
                    return '已抓取页面' + (result.title ? '：<strong>' + this.escapeHtml(result.title) + '</strong>' : '') +
                        (result.status_code ? '（HTTP ' + this.escapeHtml(String(result.status_code)) + '）' : '');
                case 'Task':
                    return '子任务完成';
                default:
                    return '已完成';
            }
        },

        /**
         * 工具结果结构化渲染入口：按工具类型分发专用渲染器
         * 替代原先的裸 JSON.stringify 展示，渲染失败自动回退通用渲染
         */
        formatToolResult: function(name, result) {
            result = result || {};
            try {
                switch (name) {
                    case 'file_read':
                        return this.renderFileReadResult(result);
                    case 'file_write':
                    case 'edit_file':
                        return this.renderFileWriteResult(result);
                    case 'run_command':
                        return this.renderCommandResult(result);
                    case 'list_directory':
                    case 'file_search':
                    case 'code_search':
                        return this.renderListResult(name, result);
                    case 'search_web':
                    case 'http_request':
                    case 'fetch_page':
                        return this.renderWebResult(name, result);
                    default:
                        return this.renderGenericResult(result);
                }
            } catch (e) {
                return this.renderGenericResult(result);
            }
        },

        /** 文件读取结果：元信息条 + ACE 语法高亮代码视图（面板展开时懒初始化） */
        renderFileReadResult: function(result) {
            var html = '<div class="tool-kv">';
            if (result.start_line != null && result.end_line != null) {
                html += '<span class="kv-item"><span class="kv-k">行</span><span class="kv-v">' +
                    this.escapeHtml(String(result.start_line)) + '-' + this.escapeHtml(String(result.end_line)) +
                    (result.total_lines != null ? ' / ' + this.escapeHtml(String(result.total_lines)) : '') + '</span></span>';
            }
            if (result.size != null) {
                html += '<span class="kv-item"><span class="kv-k">大小</span><span class="kv-v">' + this.escapeHtml(this.formatBytes(Number(result.size))) + '</span></span>';
            }
            if (result.has_more) {
                html += '<span class="kv-item"><span class="kv-v" style="color:#fa8c16">还有更多内容，需分段读取</span></span>';
            }
            html += '</div>';
            var content = String(result.content || '');
            if (content.length > 20000) {
                content = content.substring(0, 20000) + '\n... (内容过长已截断，请分段读取)';
            }
            // ACE 挂载点 + 原文暂存节点：工具面板默认折叠，展开时才创建 ACE 实例（收起销毁），
            // 避免长会话大量 file_read 卡片常驻编辑器实例拖垮页面
            html += '<div class="tool-ace-wrap">' +
                '<div class="tool-ace"' +
                (result.path ? ' data-path="' + this.escapeAttr(String(result.path)) + '"' : '') +
                (result.start_line != null ? ' data-first-line="' + this.escapeAttr(String(result.start_line)) + '"' : '') +
                '></div>' +
                '<div class="tool-ace-src" style="display:none">' + this.escapeHtml(content) + '</div>' +
                '</div>';
            return html;
        },

        /** 文件写入/编辑结果：路径 + 大小 + 增删行统计（红绿着色） */
        renderFileWriteResult: function(result) {
            var html = '<div class="tool-kv">';
            html += '<span class="kv-item"><span class="kv-k">文件</span><span class="kv-v">' + this.escapeHtml(String(result.path || '')) + '</span></span>';
            if (result.size != null) {
                html += '<span class="kv-item"><span class="kv-k">大小</span><span class="kv-v">' + this.escapeHtml(this.formatBytes(Number(result.size))) + '</span></span>';
            }
            if (result.occurrences != null && result.occurrences > 1) {
                html += '<span class="kv-item"><span class="kv-k">替换</span><span class="kv-v">' + this.escapeHtml(String(result.occurrences)) + ' 处</span></span>';
            }
            html += '</div>';
            var add = Number(result.lines_added || 0), del = Number(result.lines_deleted || 0);
            if (add > 0 || del > 0) {
                html += '<div class="tool-kv" style="margin-top:4px">' +
                    (add > 0 ? '<span class="kv-item"><span class="tool-diff-add">+' + add + ' 行</span></span>' : '') +
                    (del > 0 ? '<span class="kv-item"><span class="tool-diff-del">-' + del + ' 行</span></span>' : '') +
                    '</div>';
            }
            return html;
        },

        /** 命令执行结果：退出码 + 终端风格输出 */
        renderCommandResult: function(result) {
            var html = '<div class="tool-kv">';
            html += '<span class="kv-item"><span class="kv-k">命令</span><span class="kv-v">' + this.escapeHtml(String(result.command || '')) + '</span></span>';
            if (result.exit_code != null) {
                html += '<span class="kv-item"><span class="kv-k">退出码</span><span class="kv-v' + (Number(result.exit_code) === 0 ? ' tool-diff-add' : ' tool-diff-del') + '">' +
                    this.escapeHtml(String(result.exit_code)) + '</span></span>';
            }
            html += '</div>';
            var output = String(result.output || '').trim();
            if (output === '') {
                output = '(无输出)';
            }
            if (output.length > 20000) {
                output = output.substring(0, 20000) + '\n... (输出过长已截断)';
            }
            html += '<pre class="tool-terminal">' + this.escapeHtml(output) + '</pre>';
            return html;
        },

        /** 目录/文件/代码搜索结果：统一列表（图标 + 名称 + 子信息 + 大小） */
        renderListResult: function(name, result) {
            var items = result.results || [];
            if (items.length === 0) {
                return '<div class="tool-plain">未找到匹配结果</div>';
            }
            var isCodeSearch = name === 'code_search';
            var html = '<div class="tool-list">';
            for (var i = 0; i < items.length; i++) {
                var it = items[i] || {};
                var isDir = !!it.is_dir;
                var icon = isCodeSearch ? 'fa-file-code-o' : (isDir ? 'fa-folder-o' : 'fa-file-o');
                var displayName = isCodeSearch ? String(it.path || '') : String(it.name || it.path || '');
                var sub = '';
                if (isCodeSearch) {
                    sub = (it.line_number != null ? '第 ' + it.line_number + ' 行' : '') +
                        (it.line_content ? '：' + it.line_content : '');
                } else if (!isDir) {
                    sub = String(it.path || '');
                }
                html += '<div class="tool-list-item' + (isDir ? ' is-dir' : '') + '">' +
                    '<i class="fa ' + icon + '"></i>' +
                    '<span class="tool-list-name">' + this.escapeHtml(displayName) + '</span>' +
                    (sub ? '<span class="tool-list-sub">' + this.escapeHtml(sub.substring(0, 120)) + '</span>' : '') +
                    (it.size != null ? '<span class="tool-list-size">' + this.escapeHtml(this.formatBytes(Number(it.size))) + '</span>' : '') +
                    '</div>';
            }
            html += '</div>';
            return html;
        },

        /** 联网搜索/HTTP/页面抓取结果：结果卡片（标题 + 链接 + 摘要） */
        renderWebResult: function(name, result) {
            // HTTP 请求与页面抓取：单页面结果，展示 URL 与内容摘要
            var items = result.results || null;
            if (!items && (name === 'http_request' || name === 'fetch_page')) {
                var url = String(result.url || '');
                var body = String(result.body || result.content || '');
                var html = '<div class="tool-kv">' +
                    '<span class="kv-item"><span class="kv-k">URL</span><span class="kv-v">' + this.escapeHtml(url) + '</span></span>' +
                    (result.status_code != null ? '<span class="kv-item"><span class="kv-k">状态</span><span class="kv-v">HTTP ' + this.escapeHtml(String(result.status_code)) + '</span></span>' : '') +
                    '</div>';
                if (body !== '') {
                    if (body.length > 5000) {
                        body = body.substring(0, 5000) + '\n... (内容过长已截断)';
                    }
                    html += '<pre class="tool-code">' + this.escapeHtml(body) + '</pre>';
                }
                return html;
            }
            // 联网搜索：结果条目列表
            if (!items || items.length === 0) {
                return '<div class="tool-plain">未获得搜索结果</div>';
            }
            var out = '';
            for (var i = 0; i < items.length; i++) {
                var r = items[i] || {};
                out += '<div class="tool-web-item">' +
                    '<div class="tool-web-title"><i class="fa fa-link"></i>' + this.escapeHtml(String(r.title || '(无标题)')) + '</div>' +
                    (r.url ? '<div class="tool-web-url">' + this.escapeHtml(String(r.url)) + '</div>' : '') +
                    (r.snippet || r.content ? '<div class="tool-web-snippet">' + this.escapeHtml(String(r.snippet || r.content).substring(0, 300)) + '</div>' : '') +
                    '</div>';
            }
            return out;
        },

        /** 通用结果渲染：键值对展示，非标量值回退 JSON 代码块 */
        renderGenericResult: function(result) {
            var scalarKeys = [], jsonParts = [];
            for (var k in result) {
                if (!result.hasOwnProperty(k) || k === 'success') {
                    continue;
                }
                var v = result[k];
                if (v === null || v === undefined) {
                    continue;
                }
                if (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean') {
                    scalarKeys.push('<span class="kv-item"><span class="kv-k">' + this.escapeHtml(k) + '</span><span class="kv-v">' +
                        this.escapeHtml(String(v).substring(0, 200)) + '</span></span>');
                } else {
                    try {
                        var json = JSON.stringify(v, null, 2);
                        if (json.length > 2000) {
                            json = json.substring(0, 2000) + '\n... (已截断)';
                        }
                        jsonParts.push('<div><strong style="color:#86909c">' + this.escapeHtml(k) + '：</strong></div><pre class="tool-code">' + this.escapeHtml(json) + '</pre>');
                    } catch (e) { /* 忽略序列化失败 */ }
                }
            }
            var html = '';
            if (scalarKeys.length > 0) {
                html += '<div class="tool-kv">' + scalarKeys.join('') + '</div>';
            }
            html += jsonParts.join('');
            if (html === '') {
                html = '<div class="tool-plain">执行成功</div>';
            }
            return html;
        },

        /** 字节数人性化展示（B/KB/MB） */
        formatBytes: function(bytes) {
            if (!isFinite(bytes) || bytes < 0) {
                return '0 B';
            }
            if (bytes < 1024) {
                return bytes + ' B';
            }
            if (bytes < 1024 * 1024) {
                return (bytes / 1024).toFixed(1) + ' KB';
            }
            return (bytes / 1024 / 1024).toFixed(1) + ' MB';
        },

        /**
         * 按流式 ID 或消息 ID 查找消息容器元素
         * 流式消息用 id 属性，历史消息（loadHistory 渲染）用 data-msg-id 属性
         */
        findMsgEl: function(streamId) {
            var $msg = $('#' + streamId);
            if (!$msg.length) {
                $msg = $('#messageList .message[data-msg-id="' + streamId + '"]');
            }
            return $msg;
        },

        /**
         * 渲染/刷新完成报告卡片（stats 为 null 时沿用已渲染卡片的统计）
         * @param {string} streamId - 消息元素 ID（流式 id 或历史 data-msg-id）
         * @param {Object|null} stats - { tool_calls, reads, writes, deletes, commands }
         * @param {Array} changes - 文件变更清单（file_changes 事件时含 id/status）
         * @param {number|null} conversationId - 变更落库后回传的对话消息 ID
         */
        renderSummaryCard: function(streamId, stats, changes, conversationId) {
            var self = this;
            var $msg = this.findMsgEl(streamId);
            if (!$msg.length || !changes || changes.length === 0) {
                return;
            }

            var creates = 0, updates = 0, deletes = 0;
            $.each(changes, function(i, c) {
                if (c.action === 'create') { creates++; }
                else if (c.action === 'update') { updates++; }
                else if (c.action === 'delete') { deletes++; }
            });

            // 已有卡片时保留原统计（file_changes 事件不重复计算）
            var $card = $msg.find('.summary-card');
            if (!stats && $card.length) {
                stats = $card.data('stats') || {};
            }
            stats = stats || {};

            var titleParts = [];
            var changedCount = creates + updates + deletes;
            if (changedCount > 0) { titleParts.push(changedCount + ' 个文件已更改'); }
            if (stats.lines_added || stats.lines_deleted) {
                titleParts.push('+' + (stats.lines_added || 0) + ' -' + (stats.lines_deleted || 0) + ' 行');
            }
            if (stats.commands) { titleParts.push('执行 ' + stats.commands + ' 条命令'); }
            if (stats.reads) { titleParts.push('读取 ' + stats.reads + ' 次'); }
            if (stats.tool_calls) { titleParts.push(stats.tool_calls + ' 次工具调用'); }

            var rows = '';
            $.each(changes, function(i, c) {
                var id = c.id || null;
                var status = c.status || 'pending';
                var iconChar = c.action === 'create' ? '+' : (c.action === 'update' ? '~' : '-');
                var pathStr = String(c.path || '');
                var slashIdx = Math.max(pathStr.lastIndexOf('/'), pathStr.lastIndexOf('\\'));
                var dirPart = slashIdx >= 0 ? pathStr.substring(0, slashIdx + 1) : '';
                var namePart = slashIdx >= 0 ? pathStr.substring(slashIdx + 1) : pathStr;

                // 行变更统计（新增/删除行数）
                var linesHtml = '';
                var added = parseInt(c.lines_added, 10) || 0;
                var deleted = parseInt(c.lines_deleted, 10) || 0;
                if (added > 0 || deleted > 0) {
                    linesHtml = '<span class="sf-lines">' +
                        (added > 0 ? '<span class="sf-lines-add">+' + added + '</span>' : '') +
                        (deleted > 0 ? '<span class="sf-lines-del">-' + deleted + '</span>' : '') +
                        '</span>';
                }

                var ops = '';
                if (!id) {
                    ops = '<span class="sf-op disabled">撤销</span><span class="sf-op disabled">保存</span>';
                } else if (status === 'undone') {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + id + ', \'redo\')">重做</span>';
                } else if (status !== 'accepted') {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>' +
                          '<span class="sf-op op-undo" onclick="aidev.fileChangeAction(' + id + ', \'undo\')">撤销</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + id + ', \'accept\')">保存</span>';
                } else {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>';
                }

                var badgeMap = { pending: '待保存', accepted: '已保存', undone: '已撤销', redone: '已重做' };
                var badge = '<span class="sf-badge badge-' + status + '">' + (badgeMap[status] || status) + '</span>';

                rows += '<div class="summary-file-row" data-change-id="' + (id || '') + '" data-status="' + status + '">' +
                    '<span class="sf-icon ' + c.action + '">' + iconChar + '</span>' +
                    '<span class="sf-path">' + self.escapeHtml(dirPart) + '<span class="sf-name">' + self.escapeHtml(namePart) + '</span></span>' +
                    linesHtml +
                    '<span class="sf-ops">' + ops + '</span>' + badge +
                    '</div>';
            });

            var footer = '';
            if (conversationId) {
                footer = '<div class="summary-card-footer">' +
                    '<span class="sf-bulk bulk-undo" onclick="aidev.undoAllFileChanges(\'' + streamId + '\')"><i class="fa fa-undo"></i> 全部撤销</span>' +
                    '<span class="sf-bulk bulk-accept" onclick="aidev.acceptAllFileChanges(\'' + streamId + '\', ' + conversationId + ')"><i class="fa fa-check"></i> 全部保存</span>' +
                    '</div>';
            }

            var cardHtml = '<div class="summary-card">' +
                '<div class="summary-card-header"><i class="fa fa-check-circle text-success"></i> 任务完成' +
                (titleParts.length ? ' <span class="summary-sub">· ' + titleParts.join(' · ') + '</span>' : '') +
                '</div>' +
                '<div class="summary-card-files">' + rows + '</div>' +
                footer +
                '</div>';

            if ($card.length) {
                $card.replaceWith(cardHtml);
            } else {
                $msg.append(cardHtml);
            }
            $msg.find('.summary-card').data('stats', stats);
            self.scrollToBottom();
        },

        /**
         * 单条文件变更操作（undo / redo / accept），成功后刷新对应行
         */
        fileChangeAction: function(changeId, action) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/file-changes/' + changeId + '/' + action, {})
                .done(function(res) {
                    if (res.code === 0 && res.data) {
                        layer.msg('操作成功');
                        self.refreshChangeRow(changeId, res.data.status);
                    } else {
                        layer.msg(res.message || '操作失败');
                    }
                })
                .fail(function() {
                    layer.msg('网络错误，操作失败');
                });
        },

        /**
         * 按最新状态刷新报告卡片中单行 UI（操作按钮 + 状态徽章）
         */
        refreshChangeRow: function(changeId, status) {
            var $row = $('.summary-file-row[data-change-id="' + changeId + '"]');
            if (!$row.length || !status) {
                return;
            }
            $row.attr('data-status', status);
            var opsHtml = '';
            if (status === 'undone') {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + changeId + ', \'redo\')">重做</span>';
            } else if (status !== 'accepted') {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>' +
                          '<span class="sf-op op-undo" onclick="aidev.fileChangeAction(' + changeId + ', \'undo\')">撤销</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + changeId + ', \'accept\')">保存</span>';
            } else {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>';
            }
            $row.find('.sf-ops').html(opsHtml);
            var badgeMap = { pending: '待保存', accepted: '已保存', undone: '已撤销', redone: '已重做' };
            $row.find('.sf-badge').attr('class', 'sf-badge badge-' + status).text(badgeMap[status] || status);
        },

        /**
         * 展开/收起单条文件变更的行级 diff（SOLO 模式）
         * 首次展开时请求 diff 接口并缓存，后续点击仅切换显示
         */
        toggleFileDiff: function(el, changeId) {
            var self = this;
            var $row = $(el).closest('.summary-file-row');
            var $diffBox = $row.next('.sf-diff');

            // 已渲染过：仅切换显示
            if ($diffBox.length) {
                $diffBox.toggle();
                return;
            }

            // 请求并渲染行级 diff
            $.get('/api/admin/cmspro/aidev/file-changes/' + changeId + '/diff', {}, function(res) {
                if (res.code !== 0 || !res.data || !res.data.diff) {
                    layer.msg(res.message || '无法获取 diff');
                    return;
                }
                var diff = res.data.diff;
                var html = '<div class="sf-diff">' +
                    '<div class="sf-diff-header">' +
                    '<i class="fa fa-code"></i> ' + self.escapeHtml(res.data.path || '') +
                    '<span class="sf-lines-add">+' + (diff.lines_added || 0) + '</span>' +
                    '<span class="sf-lines-del">-' + (diff.lines_deleted || 0) + '</span>' +
                    (diff.truncated ? '<span class="sf-diff-truncated">（文件过大，已省略逐行对比）</span>' : '') +
                    '</div>';

                if (diff.rows && diff.rows.length > 0) {
                    html += '<div class="sf-diff-body">';
                    $.each(diff.rows, function(i, r) {
                        var cls = r.type === 'add' ? 'add' : (r.type === 'del' ? 'del' : 'ctx');
                        var sign = r.type === 'add' ? '+' : (r.type === 'del' ? '-' : ' ');
                        var oldNo = r.old_no != null ? r.old_no : '';
                        var newNo = r.new_no != null ? r.new_no : '';
                        html += '<div class="sf-diff-line ' + cls + '">' +
                            '<span class="sf-diff-no">' + oldNo + '</span>' +
                            '<span class="sf-diff-no">' + newNo + '</span>' +
                            '<span class="sf-diff-sign">' + sign + '</span>' +
                            '<span class="sf-diff-text">' + self.escapeHtml(r.text || '') + '</span>' +
                            '</div>';
                    });
                    html += '</div>';
                } else if (!diff.truncated) {
                    html += '<div class="sf-diff-empty">无内容变更</div>';
                }
                html += '</div>';

                $row.after(html);
                self.scrollToBottom();
            }).fail(function() {
                layer.msg('网络错误，无法获取 diff');
            });
        },

        /**
         * 全部撤销：逐条撤销当前卡片中未撤销的变更（倒序执行，后写入的先撤）
         */
        undoAllFileChanges: function(streamId) {
            var self = this;
            var ids = [];
            this.findMsgEl(streamId).find('.summary-file-row').each(function() {
                var id = $(this).data('change-id');
                var status = $(this).attr('data-status');
                if (id && status !== 'undone') {
                    ids.push(id);
                }
            });
            if (ids.length === 0) {
                layer.msg('没有可撤销的变更');
                return;
            }
            // 倒序串行撤销
            ids.reverse();
            var undoNext = function(index) {
                if (index >= ids.length) {
                    layer.msg('已全部撤销');
                    return;
                }
                $.post('/api/admin/cmspro/aidev/file-changes/' + ids[index] + '/undo', {})
                    .done(function(res) {
                        if (res.code === 0 && res.data) {
                            self.refreshChangeRow(ids[index], res.data.status);
                        }
                    })
                    .always(function() {
                        undoNext(index + 1);
                    });
            };
            undoNext(0);
        },

        /**
         * 全部保存：批量确认当前消息下所有待处理变更
         */
        acceptAllFileChanges: function(streamId, conversationId) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/file-changes/accept-all', { conversation_id: conversationId })
                .done(function(res) {
                    if (res.code === 0) {
                        layer.msg(res.data.message || '已全部保存');
                        // 将所有非撤销行标记为已保存
                        self.findMsgEl(streamId).find('.summary-file-row').each(function() {
                            var $row = $(this);
                            if ($row.attr('data-status') !== 'undone') {
                                $row.attr('data-status', 'accepted');
                                $row.find('.sf-ops').html('');
                                $row.find('.sf-badge').attr('class', 'sf-badge badge-accepted').text('已保存');
                            }
                        });
                    } else {
                        layer.msg(res.message || '操作失败');
                    }
                })
                .fail(function() {
                    layer.msg('网络错误，操作失败');
                });
        },

        loadFileTree: function(projectId) {
            var self = this;
            var $content = $('#fileTreeContent');
            $content.html('<div class="aidev-filetree-empty">加载中...</div>');

            // 自动展开面板
            $('#fileTreePanel').removeClass('collapsed');

            $.get('/api/admin/cmspro/aidev/file-tree', { project_id: projectId }, function(res) {
                if (res.code !== 0 || !res.data || res.data.length === 0) {
                    $content.html('<div class="aidev-filetree-empty">该应用目录为空</div>');
                    return;
                }
                var html = self.renderFileTree(res.data, '');
                $content.html(html);
                self.bindFileTreeEvents();

                // 更新标题
                $('#fileTreeTitle').text(self.currentProjectName + ' - 文件');
            });
        },

        renderFileTree: function(items) {
            var self = this;
            var html = '';
            $.each(items, function(i, item) {
                if (item.type === 'directory') {
                    html += '<div class="tree-item tree-dir" data-path="' + self.escapeAttr(item.path) + '">';
                    html += '<i class="fa fa-folder tree-icon"></i>';
                    html += '<span class="tree-name">' + self.escapeHtml(item.name) + '</span>';
                    html += '<span class="tree-actions">';
                    html += '<i class="fa fa-commenting-o act-ref" title="引用目录到对话" data-action="reference"></i>';
                    html += '</span>';
                    html += '</div>';
                    html += '<div class="tree-children collapsed" data-parent="' + self.escapeAttr(item.path) + '">';
                    if (item.children && item.children.length > 0) {
                        html += self.renderFileTree(item.children);
                    }
                    html += '</div>';
                } else {
                    var icon = self.getFileIcon(item.name);
                    html += '<div class="tree-item tree-file" data-path="' + self.escapeAttr(item.path) + '">';
                    html += '<i class="fa ' + icon + ' tree-icon"></i>';
                    html += '<span class="tree-name">' + self.escapeHtml(item.name) + '</span>';
                    html += '<span class="tree-actions">';
                    html += '<i class="fa fa-commenting-o act-ref" title="引用到对话" data-action="reference"></i>';
                    html += '<i class="fa fa-pencil act-edit" title="编辑文件" data-action="edit"></i>';
                    html += '</span>';
                    html += '</div>';
                }
            });
            return html;
        },

        getFileIcon: function(fileName) {
            if (fileName.endsWith('.blade.php')) return 'fa-file-code-o';
            var ext = fileName.split('.').pop().toLowerCase();
            var iconMap = {
                'php': 'fa-file-code-o', 'css': 'fa-css3', 'js': 'fa-file-code-o',
                'json': 'fa-file-o', 'svg': 'fa-file-image-o', 'png': 'fa-file-image-o',
                'jpg': 'fa-file-image-o', 'jpeg': 'fa-file-image-o', 'gif': 'fa-file-image-o',
                'webp': 'fa-file-image-o', 'ico': 'fa-file-image-o', 'bmp': 'fa-file-image-o',
                'mp4': 'fa-file-video-o', 'webm': 'fa-file-video-o', 'mov': 'fa-file-video-o',
                'm4v': 'fa-file-video-o', 'avi': 'fa-file-video-o',
                'mp3': 'fa-file-audio-o', 'wav': 'fa-file-audio-o', 'flac': 'fa-file-audio-o',
                'aac': 'fa-file-audio-o', 'm4a': 'fa-file-audio-o', 'ogg': 'fa-file-audio-o', 'oga': 'fa-file-audio-o',
                'sql': 'fa-database',
                'md': 'fa-file-text-o', 'xml': 'fa-file-code-o', 'env': 'fa-cog',
                'txt': 'fa-file-text-o', 'lock': 'fa-lock'
            };
            return iconMap[ext] || 'fa-file-o';
        },

        bindFileTreeEvents: function() {
            var self = this;

            // 目录展开/折叠
            $('#fileTreeContent').off('click.treeDir').on('click.treeDir', '.tree-dir', function() {
                var $children = $(this).next('.tree-children');
                $children.toggleClass('collapsed');
                var $icon = $(this).find('.tree-icon');
                if ($children.hasClass('collapsed')) {
                    $icon.removeClass('fa-folder-open').addClass('fa-folder');
                } else {
                    $icon.removeClass('fa-folder').addClass('fa-folder-open');
                }
            });

            // 文件操作按钮
            $('#fileTreeContent').off('click.treeAction').on('click.treeAction', '.tree-actions i', function(e) {
                e.stopPropagation();
                var action = $(this).data('action');
                var path = $(this).closest('.tree-item').data('path');
                if (action === 'reference') {
                    self.referenceFile(path);
                } else if (action === 'edit') {
                    self.editFile(path);
                }
            });

            // 文件双击：图片/音视频直接预览，其余文件调起 Ace 编辑器
            $('#fileTreeContent').off('dblclick.treeFile').on('dblclick.treeFile', '.tree-file', function() {
                var path = $(this).data('path');
                var viewType = self.getFileViewType(path);
                if (viewType === 'image' || viewType === 'media') {
                    self.previewFileAsset(path, viewType);
                } else {
                    self.editFile(path);
                }
            });
        },

        rebuildCodeIndex: function() {
            var self = this;
            if (!self.currentProjectId) {
                layer.msg('请先选择项目', { icon: 0 });
                return;
            }
            layer.confirm('重建代码符号索引？<br>将全量扫描项目 PHP 文件并重建符号表，供 code_search 符号模式快速定位。', { title: '重建索引', btn: ['重建', '取消'], icon: 0 }, function(index) {
                layer.close(index);
                var loadIndex = layer.load(1, { shade: [0.5, '#000'] });
                $.post('/api/admin/cmspro/aidev/code-index/rebuild', {
                    project_id: self.currentProjectId
                }, function(res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        layer.msg(res.data.message || '索引重建完成', { icon: 1, time: 2500 });
                    } else {
                        layer.msg(res.message || '重建失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loadIndex);
                    layer.msg('网络请求失败', { icon: 2 });
                });
            });
        },

        referenceFile: function(path) {
            var input = $('#messageInput');
            var currentVal = input.val().trim();
            var refTag = '@' + path;

            if (currentVal) {
                input.val(currentVal + '\n' + refTag);
            } else {
                input.val(refTag);
            }
            input.focus();
            layer.msg('已引用：' + path, { icon: 1, time: 1000 });
        },

        /**
         * 判定文件查看方式：image（图片预览）/ media（音视频预览）/ text（编辑器打开）
         */
        getFileViewType: function(filePath) {
            var lower = String(filePath || '').toLowerCase();
            if (lower.endsWith('.blade.php')) return 'text';
            var ext = lower.split('.').pop();
            var imageExts = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'bmp'];
            var mediaExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mp3', 'wav', 'flac', 'aac', 'm4a', 'ogg', 'oga'];
            if (imageExts.indexOf(ext) >= 0) return 'image';
            if (mediaExts.indexOf(ext) >= 0) return 'media';
            return 'text';
        },

        /**
         * 弹窗预览项目文件资源（图片/音视频）
         * 通过 file-content 接口返回原生二进制流，供 <img>/<video>/<audio> 直接引用
         */
        previewFileAsset: function(path, viewType) {
            var self = this;
            var url = '/api/admin/cmspro/aidev/file-content?project_id=' +
                encodeURIComponent(self.currentProjectId) + '&path=' + encodeURIComponent(path);

            var ext = String(path).split('.').pop().toLowerCase();
            var isAudio = ['mp3', 'wav', 'flac', 'aac', 'm4a', 'ogg', 'oga'].indexOf(ext) >= 0;
            var titleIcon = 'fa-file-o';
            var content;
            var area;

            if (viewType === 'image') {
                titleIcon = 'fa-file-image-o';
                content = '<img src="' + url + '" style="width:100%;height:100%;object-fit:contain;background:#fff;">';
                area = ['70%', '70%'];
            } else if (isAudio) {
                titleIcon = 'fa-file-audio-o';
                content = '<div style="display:flex;align-items:center;justify-content:center;height:100%;background:#f7f8fa;">' +
                    '<audio src="' + url + '" controls autoplay style="width:80%;"></audio></div>';
                area = ['520px', '140px'];
            } else {
                titleIcon = 'fa-file-video-o';
                content = '<video src="' + url + '" controls autoplay style="width:100%;height:100%;object-fit:contain;background:#000;"></video>';
                area = ['70%', '70%'];
            }

            layer.open({
                type: 1,
                title: '<i class="fa ' + titleIcon + '"></i> ' + self.escapeHtml(path),
                area: area,
                shadeClose: true,
                content: '<div style="height:100%;">' + content + '</div>'
            });
        },

        editFile: function(path) {
            var self = this;
            var loading = layer.load();

            $.get('/api/admin/cmspro/aidev/file-read', {
                project_id: self.currentProjectId,
                path: path
            }, function(res) {
                layer.close(loading);
                if (res.code !== 0) {
                    layer.msg(res.message || '读取文件失败', { icon: 2 });
                    return;
                }

                var content = res.data.content;
                var filePath = res.data.path;

                layer.open({
                    type: 1,
                    title: '<i class="fa fa-file-code-o"></i> ' + self.escapeHtml(filePath),
                    area: ['90%', '90%'],
                    shadeClose: false,
                    content: '<div style="height:100%;position:relative;">' +
                        '<div id="aidev-code-editor" style="position:absolute;top:0;left:0;right:0;bottom:0;"></div>' +
                        '<div style="position:absolute;right:24px;bottom:20px;display:flex;gap:8px;z-index:10;' +
                        'background:rgba(30,30,30,0.85);border-radius:8px;padding:6px;box-shadow:0 4px 12px rgba(0,0,0,0.4);">' +
                        '<button class="pear-btn pear-btn-sm" id="btn-save-file" style="color:#ddd;border-color:#555;background:transparent;"><i class="fa fa-save"></i> 保存</button>' +
                        '<button class="pear-btn pear-btn-sm" id="btn-close-editor" style="color:#ddd;border-color:#555;background:transparent;">关闭</button>' +
                        '</div>' +
                        '</div>',
                    success: function(layero) {
                        // 初始化 Ace 编辑器（复用 CmsproFlow 的 ace 资源）
                        var editor = ace.edit(layero.find('#aidev-code-editor')[0]);
                        editor.setTheme('ace/theme/monokai');
                        editor.session.setMode(self.getAceMode(filePath));
                        editor.setFontSize(13);
                        editor.setValue(content, -1);
                        editor.focus();
                        setTimeout(function() { editor.resize(); }, 100);

                        // 保存按钮
                        layero.find('#btn-save-file').on('click', function() {
                            var newContent = editor.getValue();
                            var saveLoading = layer.load();
                            $.post('/api/admin/cmspro/aidev/file-save', {
                                project_id: self.currentProjectId,
                                path: path,
                                content: newContent
                            }, function(saveRes) {
                                layer.close(saveLoading);
                                if (saveRes.code === 0) {
                                    layer.msg('保存成功', { icon: 1, time: 1500 });
                                } else {
                                    layer.msg(saveRes.message || '保存失败', { icon: 2 });
                                }
                            }).fail(function() {
                                layer.close(saveLoading);
                                layer.msg('保存请求失败', { icon: 2 });
                            });
                        });

                        layero.find('#btn-close-editor').on('click', function() {
                            layer.closeAll('page');
                        });
                    },
                    end: function() {
                        // 弹窗关闭时销毁编辑器，释放 DOM 引用
                        var el = document.getElementById('aidev-code-editor');
                        if (el && el.env && el.env.editor) {
                            el.env.editor.destroy();
                        }
                    }
                });
            }).fail(function() {
                layer.close(loading);
                layer.msg('读取文件请求失败', { icon: 2 });
            });
        },

        /**
         * 根据文件扩展名返回 Ace 编辑器语法模式
         */
        getAceMode: function(filePath) {
            var ext = String(filePath || '').split('.').pop().toLowerCase();
            var modes = {
                php: 'ace/mode/php', blade: 'ace/mode/php', inc: 'ace/mode/php',
                js: 'ace/mode/javascript', json: 'ace/mode/json',
                css: 'ace/mode/css', less: 'ace/mode/less', scss: 'ace/mode/scss',
                html: 'ace/mode/html', vue: 'ace/mode/html', xml: 'ace/mode/xml', svg: 'ace/mode/xml',
                md: 'ace/mode/markdown', sql: 'ace/mode/sql',
                py: 'ace/mode/python', sh: 'ace/mode/sh', bat: 'ace/mode/batchfile', ps1: 'ace/mode/powershell',
                yml: 'ace/mode/yaml', yaml: 'ace/mode/yaml', env: 'ace/mode/ini', ini: 'ace/mode/ini'
            };
            return modes[ext] || 'ace/mode/text';
        },

        // ========== 消息发送 ==========

        currentXhr: null,

        sendMessage: function(forceMessage) {
            var input = $('#messageInput');
            var message = $.trim(forceMessage || input.val());

            if (!message || this.isLoading) return;

            var self = this;
            // 暂存本轮消息：流失败无任何输出时，重试按钮据此重新请求原始消息
            self.lastSentMessage = message;

            // 确保有会话：未选中会话但有项目时，自动创建一个
            var ensureSession = function(cb) {
                if (!self.currentSessionId && self.currentProjectId) {
                    var title = message.substring(0, 20) || '新会话';
                    $.post('/api/admin/cmspro/aidev/sessions', {
                        project_id: self.currentProjectId,
                        title: title
                    }, function(res) {
                        if (res.code === 0 && res.data) {
                            self.currentSessionId = res.data.id;
                            self.loadSessions(self.currentProjectId);
                        }
                        cb();
                    }).fail(function() { cb(); });
                } else {
                    cb();
                }
            };

            ensureSession(function() {
            self.isLoading = true;
            $('#sendBtn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 发送中');

            // 解析 @path 引用，获取文件内容
            self.resolveReferences(message, function(resolvedMessage) {
                // 显示用户消息（含图片缩略图）
                var userImages = self.pendingImages.slice();
                var userHtml = self.renderMessage('user', message, [], null, {
                    inputImages: userImages
                });
                $('#messageList').append(userHtml);
                self.scrollToBottom();
                if (!forceMessage) {
                    input.val('');
                    input.css('height', 'auto');
                }

                // 切换为停止按钮
                $('#sendBtn').prop('disabled', false).html('<i class="fa fa-stop"></i> 停止').off('click').on('click', function() {
                    self.stopStream();
                });

                // 创建 AI 消息气泡（包含思考面板占位）
                var streamId = 'stream-' + Date.now();
                var streamHtml = '<div class="message message-ai" id="' + streamId + '">' +
                    '<div class="msg-role"><i class="layui-icon layui-icon-service"></i> AI助手</div>' +
                    '<div class="msg-content msg-markdown"><span class="stream-text"><span class="loading-hint">思考中<span class="loading-dots"></span></span></span></div>' +
                    '</div>';
                $('#messageList').append(streamHtml);
                self.scrollToBottom();

                // 复制一份图片用于请求体（pendingImages 会在请求发出后清空）
                var imagesPayload = self.pendingImages.length > 0 ? self.pendingImages.slice() : undefined;

                // 流式请求 — 使用 XHR + onprogress，缓冲不完整行
                self.runStreamRequest('/api/admin/cmspro/aidev/chat/stream', {
                    message: resolvedMessage,
                    project_id: self.currentProjectId,
                    session_id: self.currentSessionId || null,
                    model_id: self.currentModelId !== null ? self.currentModelId : null,
                    agent_id: self.currentAgentId !== null ? self.currentAgentId : null,
                    images: imagesPayload,
                    smart: self.smartMode ? 1 : 0,
                    web_search: self.webSearchMode ? 1 : 0
                }, streamId);
                // 请求已发出，安全清空待上传图片预览
                self.clearImagePreviews();
            });
            }); // ensureSession 回调闭合
        },

        /**
         * 发起流式对话请求（sendMessage / regenerateMessage 共用）
         * XHR + onprogress 逐行解析 typed SSE，渲染思考/正文/工具活动流
         * @param {string} url - SSE 接口地址
         * @param {Object} payload - JSON 请求体
         * @param {string} streamId - 已创建的流式气泡元素 ID
         * @param {Object} [opts] - 选项：noAutoRetry=无输出失败时不自动重发原始消息
         */
        runStreamRequest: function(url, payload, streamId, opts) {
            opts = opts || {};
            var self = this;
            // 无输出失败时不自动重发原始消息（regenerate 场景原消息已删，重发语义不成立）
            self.streamNoAutoRetry = !!opts.noAutoRetry;
            self.autoActiveModelName = ''; // Auto Mode：本轮实际应答模型（model_switched 事件更新）
                var fullContent = '';
                var fullThinking = '';
                var lastOffset = 0;
                var pendingLine = '';
                var totalTokens = 0;
                var streamError = null; // 流中错误消息（模型不可用/上游异常），原位渲染错误条
                var activeThinking$ = null;   // 进行中的思考节点（jQuery 对象）
                var thinkingTimer = null;     // 思考计时器 interval

                // 折叠当前思考节点：标题改为「已思考 Ns」，移除 spinner 与计时器
                var collapseThinking = function() {
                    if (!activeThinking$ || !activeThinking$.length) return;
                    if (thinkingTimer) { clearInterval(thinkingTimer); thinkingTimer = null; }
                    var sec = Math.max(1, Math.round((Date.now() - activeThinking$.data('t-start')) / 1000));
                    activeThinking$.removeClass('open').removeClass('running');
                    activeThinking$.find('.tl-title').html('<i class="fa fa-lightbulb-o tl-icon"></i> 已思考 ' + sec + ' 秒');
                    activeThinking$.find('.tl-spin').remove();
                    activeThinking$.find('.tl-timer').remove();
                    activeThinking$ = null;
                };

                // 移除 phase 阶段反馈条（thinking/content/tool_call 等实质事件到来时调用）
                var removePhaseBar = function() {
                    $('#' + streamId + ' .stream-phase').remove();
                };

                // 处理 typed 事件
                var handleEvent = function(evt) {
                    if (!evt) return;
                    if (evt.type === 'error') {
                        // 无感错误处理：原位渲染错误提示条（保留已流出的内容/思考面板），不刷新对话
                        streamError = evt.message || 'AI服务错误';
                        removePhaseBar();
                        // 第三参：本轮是否已有输出（决定重试走「继续」还是「重新请求」）
                        self.showStreamError(streamId, streamError, fullContent !== '' || fullThinking !== '');
                        self.finishLoading();
                        return;
                    }
                    if (evt.type === 'model_switched') {
                        // Auto Mode 换模通知：记录实际应答模型 + 在活动流渲染切换提示条
                        self.autoActiveModelName = evt.to_name || '';
                        var $msgSw = $('#' + streamId);
                        if (!$msgSw.find('.tool-calls-container').length) {
                            $msgSw.find('.msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                        }
                        $('#tool-calls-' + streamId).append(
                            '<div class="model-switch-notice">' +
                            '<i class="fa fa-exchange"></i>' +
                            '<span>「' + self.escapeHtml(evt.from_name || '') + '」受限' +
                            (evt.message ? '（' + self.escapeHtml(evt.message) + '）' : '') +
                            '，已自动切换至「' + self.escapeHtml(evt.to_name || '') + '」</span>' +
                            '</div>'
                        );
                        self.scrollToBottom();
                        return;
                    }
                    if (evt.type === 'phase') {
                        // 工具结果后的静默期反馈：显示「正在分析」状态条（复用 spinner 视觉）
                        var $msgPh = $('#' + streamId);
                        if (!$msgPh.find('.tool-calls-container').length) {
                            $msgPh.find('.msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                        }
                        var $phaseBar = $msgPh.find('.stream-phase');
                        if ($phaseBar.length) {
                            $phaseBar.find('.phase-text').text(evt.message || '正在处理...');
                        } else {
                            $('#tool-calls-' + streamId).append(
                                '<div class="stream-phase"><span class="tl-spin"></span><span class="phase-text">' +
                                self.escapeHtml(evt.message || '正在处理...') + '</span></div>'
                            );
                        }
                        self.scrollToBottom();
                        return;
                    }
                    if (evt.type === 'thinking') {
                        // 实质事件到来：移除 phase 状态条
                        removePhaseBar();
                        // TraeWork 式折叠时间线：确保容器存在（思考与工具按到达顺序交错）
                        var $msgTl = $('#' + streamId);
                        if (!$msgTl.find('.tool-calls-container').length) {
                            $msgTl.find('.msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                        }
                        // 尚无正文输出：正文区保持「思考中」提示（思考节点默认收起，
                        // 仅靠一行小字反馈过弱，避免用户误以为流已结束；正文到达时整体替换自动消失）
                        if (fullContent === '') {
                            $('#' + streamId + ' .stream-text').html('<span class="loading-hint">思考中<span class="loading-dots"></span></span>');
                        }
                        fullThinking += evt.content;
                        // 无进行中思考节点 → 新建（默认收起，点击标题可展开；spinner + 计时）
                        if (!activeThinking$ || !activeThinking$.length) {
                            var nodeHtml = '<div class="tl-thinking running">' +
                                '<div class="tl-head" onclick="aidev.toggleThinkingNode(this)">' +
                                '<span class="tl-arrow"></span>' +
                                '<span class="tl-title"><i class="fa fa-lightbulb-o tl-icon"></i> 思考中<span class="tl-timer">1s</span></span>' +
                                '<span class="tl-spin"></span>' +
                                '</div>' +
                                '<div class="tl-body"><span class="thinking-text"></span><div class="tl-collapse" onclick="aidev.toggleThinkingNode(this)"><i class="fa fa-angle-up"></i> 收起</div></div>' +
                                '</div>';
                            $('#tool-calls-' + streamId).append(nodeHtml);
                            activeThinking$ = $('#tool-calls-' + streamId + ' .tl-thinking').last();
                            var startTs = Date.now();
                            activeThinking$.data('t-start', startTs);
                            var $timerEl = activeThinking$.find('.tl-timer');
                            thinkingTimer = setInterval(function() {
                                if (!activeThinking$ || !activeThinking$.length) return;
                                $timerEl.text(Math.max(1, Math.round((Date.now() - startTs) / 1000)) + 's');
                            }, 1000);
                        }
                        // 追加思考文本（自动滚动到该节点底部）
                        var $textEl = activeThinking$.find('.thinking-text');
                        $textEl.text($textEl.text() + evt.content);
                        $textEl.scrollTop($textEl[0].scrollHeight);
                        self.scrollToBottom();
                        return;
                    }
                    if (evt.type === 'content') {
                        // 实质事件到来：移除 phase 状态条；思考节点折叠为「已思考 Ns」
                        removePhaseBar();
                        collapseThinking();
                        // 第一次收到正文时，清掉占位符
                        var $streamText2 = $('#' + streamId + ' .stream-text');
                        $streamText2.find('.loading-dots').remove();
                        fullContent += evt.content;
                        var rendered = self.renderMarkdown(fullContent);
                        $streamText2.html(rendered);
                        self.scrollToBottom();
                        return;
                    }
                    if (evt.type === 'usage') {
                        totalTokens = evt.tokens || 0;
                    }

                    // 工具调用（TraeWork 式：执行中展开显示参数，完成后自动折叠为摘要）
                    if (evt.type === 'tool_call') {
                        // 实质事件到来：移除 phase 状态条
                        removePhaseBar();
                        // todo_write 单独渲染为计划卡片，不进工具活动流
                        if (evt.name === 'todo_write') {
                            return;
                        }
                        // ask_user 单独渲染为交互卡片（单步 / 多步向导），不进通用工具面板
                        if (evt.name === 'ask_user') {
                            collapseThinking();
                            var $msgEl = $('#' + streamId);
                            if (!$msgEl.find('.tool-calls-container').length) {
                                $msgEl.find('.msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                            }
                            var askHtml = self.renderAskUserCard(evt.call_id, evt.arguments || {}, true);
                            $('#tool-calls-' + streamId).append(askHtml);
                            // 初始化向导进度条与按钮状态（单步无进度条，刷新为幂等操作）
                            var askState = self.askUserStates[evt.call_id];
                            if (askState) {
                                self.refreshAskUserCard($('#tool-calls-' + streamId + ' .ask-user-card').last(), askState);
                            }
                            self.scrollToBottom();
                            return;
                        }
                        // 工具开始：打断思考节点（折叠为「已思考 Ns」）
                        collapseThinking();
                        var $msgEl = $('#' + streamId);
                        if (!$msgEl.find('.tool-calls-container').length) {
                            $msgEl.find('.msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                        }
                        var argsStr = '';
                        try { argsStr = JSON.stringify(evt.arguments, null, 2); } catch(e) { argsStr = String(evt.arguments); }
                        var meta = self.toolMeta[evt.name] || { icon: 'fa-wrench', verb: evt.name, target: null };
                        var target = meta.target ? String(evt.arguments[meta.target] || '') : '';
                        var shortTarget = target ? target.split(/[\/\\]/).pop() : '';
                        var callHtml = '<div class="tool-call-panel' + (evt.name === 'Task' ? ' subtask' : '') + ' expanded" data-call-id="' + evt.call_id + '">' +
                            '<div class="tool-call-header" onclick="aidev.toggleToolPanel(this)">' +
                            '<i class="fa ' + meta.icon + '"></i> <span class="tool-call-title">' +
                            self.escapeHtml(meta.verb) +
                            (shortTarget ? ' <strong>' + self.escapeHtml(shortTarget.substring(0, 60)) + '</strong>' : '') +
                            '</span>' +
                            '<span class="tool-call-status"><i class="fa fa-spinner fa-spin"></i> 执行中</span>' +
                            '<button type="button" class="tool-call-cancel" title="取消执行" onclick="event.stopPropagation(); aidev.cancelTool(\'' + evt.call_id + '\', this)">' +
                            '<i class="fa fa-times"></i> 取消</button>' +
                            '<span class="tool-toggle"></span>' +
                            '</div>' +
                            '<div class="tool-call-body">' +
                            (function() {
                                var desc = self.formatToolArgsDesc(evt.name, evt.arguments || {});
                                return desc
                                    ? '<div class="tool-args-line">' + self.escapeHtml(desc) + '</div>'
                                    : '<div><strong>参数：</strong><pre>' + self.escapeHtml(argsStr) + '</pre></div>';
                            })() +
                            '<div class="tool-call-result"><em>等待结果...</em></div>' +
                            '</div>' +
                            '</div>';
                        $('#tool-calls-' + streamId).append(callHtml);
                        self.scrollToBottom();
                        return;
                    }

                    // 工具审批：confirm 模式工具挂起，把通用执行面板升级为审批卡片（按钮待 log_id 激活）
                    if (evt.type === 'tool_approval') {
                        var $apPanel = $('#' + streamId + ' .tool-call-panel[data-call-id="' + evt.call_id + '"]');
                        if ($apPanel.length) {
                            $apPanel.replaceWith(self.renderToolApprovalCard(evt.call_id, evt.name, evt.arguments || {}, null, 'waiting'));
                        } else {
                            var $apContainer = $('#' + streamId + ' .tool-calls-container');
                            if (!$apContainer.length) {
                                $('#' + streamId + ' .msg-content').before('<div class="tool-calls-container" id="tool-calls-' + streamId + '"></div>');
                                $apContainer = $('#tool-calls-' + streamId);
                            }
                            $apContainer.append(self.renderToolApprovalCard(evt.call_id, evt.name, evt.arguments || {}, null, 'waiting'));
                        }
                        self.scrollToBottom();
                        return;
                    }

                    // 工具日志落库回填：pending_approval 日志携带 log_id，激活审批卡片的批准/拒绝按钮
                    if (evt.type === 'tool_logs_saved') {
                        $.each(evt.logs || [], function(i, log) {
                            if (log.status !== 'pending_approval') { return; }
                            var $apCard = $('#messageList .tool-approval-card[data-call-id="' + log.call_id + '"]');
                            if (!$apCard.length) { return; }
                            $apCard.attr('data-log-id', log.id);
                            $apCard.find('.tool-approval-status').html('<i class="fa fa-hand-pointer-o"></i> 等待你的审批');
                            $apCard.find('.tool-approval-reject')
                                .prop('disabled', false)
                                .attr('onclick', 'aidev.approveTool(' + log.id + ', \'reject\', this)');
                            $apCard.find('.tool-approval-approve')
                                .prop('disabled', false)
                                .attr('onclick', 'aidev.approveTool(' + log.id + ', \'approve\', this)');
                        });
                        self.scrollToBottom();
                        return;
                    }

                    // 工具结果：更新状态后自动折叠为一行摘要（TraeWork 式）
                    if (evt.type === 'tool_result') {
                        // 挂起结果：审批卡片已由 tool_approval 事件渲染，仅同步状态（幂等）
                        if (evt.pending_approval) {
                            var $pendingCard = $('#' + streamId + ' .tool-approval-card[data-call-id="' + evt.call_id + '"]');
                            if ($pendingCard.length) {
                                $pendingCard.find('.tool-approval-status').html('<i class="fa fa-hourglass-half"></i> 等待审批');
                            }
                            return;
                        }
                        // todo_write 结果由 plan_update 事件渲染计划卡片，这里跳过
                        if (evt.name === 'todo_write') {
                            return;
                        }
                        // ask_user 结果：卡片状态更新为已询问
                        if (evt.name === 'ask_user') {
                            var $askCard = $('#' + streamId + ' .ask-user-card[data-call-id="' + evt.call_id + '"]');
                            if ($askCard.length && !$askCard.hasClass('locked')) {
                                $askCard.find('.ask-user-status').html('<i class="fa fa-check-circle text-success"></i> 已询问');
                            }
                            return;
                        }
                        var $panel = $('#' + streamId + ' .tool-call-panel[data-call-id="' + evt.call_id + '"]');
                        if ($panel.length) {
                            // 执行结束：移除取消按钮
                            $panel.find('.tool-call-cancel').remove();
                            $panel.find('.tool-call-status').html(
                                evt.success
                                    ? '<i class="fa fa-check-circle text-success"></i> 完成'
                                    : '<i class="fa fa-times-circle text-error"></i> 失败'
                            );
                            // 完成后更新活动标题（如"已创建 xxx.php"）
                            var doneLabel = self.formatToolDoneLabel(evt);
                            if (doneLabel) {
                                $panel.find('.tool-call-title').html(doneLabel);
                            }
                            var resultHtml = '';
                            if (evt.success && evt.result) {
                                resultHtml = self.formatToolResult(evt.name, evt.result);
                            } else {
                                resultHtml = '<div class="tool-plain" style="color:#cf1322">错误：' + self.escapeHtml(evt.error || '执行失败') + '</div>';
                            }
                            $panel.find('.tool-call-result').html(resultHtml);
                            // 执行完成后自动折叠（点击可再展开查看参数/结果）
                            $panel.removeClass('expanded');
                        }
                        self.scrollToBottom();
                        return;
                    }

                    // SOLO 模式：任务计划更新（todo_write 成功后推送，渲染/刷新计划卡片）
                    if (evt.type === 'plan_update') {
                        self.renderPlanCard(streamId, evt.todos || []);
                        return;
                    }

                    // SOLO 模式：完成报告（统计 + 文件清单，按钮待 file_changes 事件激活）
                    if (evt.type === 'summary') {
                        self.renderSummaryCard(streamId, evt.stats || {}, evt.file_changes || [], null);
                        return;
                    }

                    // SOLO 模式：变更记录已落库（带 id），激活撤销/保存按钮
                    if (evt.type === 'file_changes') {
                        self.renderSummaryCard(streamId, null, evt.changes || [], evt.conversation_id || null);
                        return;
                    }

                    // 对话已落库：流式气泡原位补消息 id 与完整操作栏（无感完成，免全量重建）
                    if (evt.type === 'saved') {
                        var $msg = $('#' + streamId);
                        if ($msg.length && evt.conversation_id) {
                            $msg.attr('data-msg-id', evt.conversation_id);
                            $msg.find('.msg-actions').remove();
                            $msg.append(self.renderMessageActions('assistant', evt.conversation_id, {
                                tokensUsed: evt.tokens_used || 0,
                                // Auto Mode 优先显示本轮实际应答模型
                                model: self.autoActiveModelName || evt.model || ''
                            }));
                        }
                        return;
                    }
                    // 收尾总结失败：主体内容与工具执行已完整，仅灰色小字提示（可发「继续」补总结）
                    if (evt.type === 'finalize_error') {
                        removePhaseBar();
                        collapseThinking();
                        $('#' + streamId).find('.msg-content').append(
                            '<div class="stream-finalize-error"><i class="fa fa-info-circle"></i> 收尾总结生成失败（' + self.escapeHtml(evt.message || '') + '），主体内容已完整，可发送「继续」补总结</div>'
                        );
                        return;
                    }
                };

                var xhr = new XMLHttpRequest();
                self.currentXhr = xhr;
                xhr.open('POST', url, true);
                xhr.setRequestHeader('Content-Type', 'application/json');
                xhr.setRequestHeader('X-CSRF-TOKEN', '{{ csrf_token() }}');
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

                xhr.onprogress = function() {
                    if (!xhr.responseText) return;

                    var newData = xhr.responseText.substring(lastOffset);
                    lastOffset = xhr.responseText.length;

                    if (!newData) return;

                    // 拼接上次残留的不完整行
                    newData = pendingLine + newData;
                    pendingLine = '';

                    var lines = newData.split('\n');
                    pendingLine = lines.pop() || '';

                    self.parseSSELines(lines, streamId, handleEvent);
                };

                xhr.onload = function() {
                    // 非 200 响应：解析 JSON 错误响应原位显示错误条（不再降级重发非流式请求）
                    if (xhr.status !== 200) {
                        console.error('[AIDEV] Stream request failed with status:', xhr.status);
                        var errMsg = '服务错误 (HTTP ' + xhr.status + ')';
                        try {
                            var resJson = JSON.parse(xhr.responseText);
                            if (resJson && resJson.message) {
                                errMsg = resJson.message;
                            }
                        } catch (e) {}
                        if (xhr.status === 401) {
                            errMsg = '登录已过期，请刷新页面重新登录';
                        }
                        self.showStreamError(streamId, errMsg);
                        self.finishLoading();
                        return;
                    }

                    // HTTP 200 但响应为 JSON（非 SSE）：接口校验类错误（如 regenerate 消息不存在），显示错误条
                    if (!fullContent && !fullThinking && !streamError && xhr.responseText
                        && xhr.responseText.replace(/^\s+/, '').charAt(0) === '{') {
                        try {
                            var errJson = JSON.parse(xhr.responseText);
                            if (errJson && errJson.code !== 0) {
                                streamError = errJson.message || '请求失败';
                                removePhaseBar();
                                collapseThinking();
                                self.showStreamError(streamId, streamError, false);
                                self.finishLoading();
                                return;
                            }
                        } catch (e) {}
                    }

                    // 兜底：如果 onprogress 未正确处理（服务器缓冲），解析全部 responseText（错误场景已处理过则跳过）
                    if (!fullContent && !fullThinking && !streamError && xhr.responseText) {
                        var allLines = xhr.responseText.split('\n');
                        self.parseSSELines(allLines, streamId, handleEvent);
                        if (fullContent) {
                            var rendered = self.renderMarkdown(fullContent);
                            $('#' + streamId + ' .stream-text').html(rendered);
                            self.scrollToBottom();
                        }
                    } else if (pendingLine) {
                        // 处理最后残留的不完整行
                        var remaining = [pendingLine];
                        pendingLine = '';
                        self.parseSSELines(remaining, streamId, handleEvent);
                    }
                    // 流结束：最后一个思考节点折叠为「已思考 Ns」，移除残留 phase 状态条
                    collapseThinking();
                    removePhaseBar();
                    self.finalizeStream(streamId, fullContent, null, {
                        error: streamError,
                        thinkingContent: fullThinking,
                        tokensUsed: totalTokens,
                        model: self.getCurrentModelName()
                    });
                };

                xhr.onerror = function() {
                    console.error('流式请求失败');
                    // 网络层错误：原位显示错误条，不删除气泡；已输出则重试走「继续」
                    self.showStreamError(streamId, '网络连接失败，请检查网络后重试', fullContent !== '' || fullThinking !== '');
                    self.finishLoading();
                };

                xhr.send(JSON.stringify(payload));
        },

        stopStream: function() {
            if (this.currentXhr) {
                this.currentXhr.abort();
                this.currentXhr = null;
            }
            this.finishLoading();
        },

        /**
         * 解析 SSE 行数组（后端 typed 格式）
         * 后端输出格式：
         *   data: {"type":"content","content":"..."}
         *   data: {"type":"thinking","content":"..."}
         *   data: {"type":"usage","tokens":123}
         *   data: {"type":"error","message":"..."}
         *   data: [DONE]
         * @param {Array} lines - SSE 行数组
         * @param {string} streamId - 流元素 ID（未使用，保留兼容）
         * @param {Function} callback - 回调 callback(evt)，evt 为 {type, content, tokens, message}
         */
        parseSSELines: function(lines, streamId, callback) {
            for (var i = 0; i < lines.length; i++) {
                var line = lines[i].trim();
                if (!line) continue;

                if (line === 'data: [DONE]') continue;
                if (line.indexOf('data: ') !== 0) continue;

                var data = line.slice(6).trim();
                try {
                    var json = JSON.parse(data);
                    // 兼容旧上游格式（理论上后端已转换，但保留兜底）
                    if (json.choices && json.choices[0] && !json.type) {
                        var choice = json.choices[0];
                        var delta = choice.delta || {};
                        if (typeof delta.reasoning_content === 'string' && delta.reasoning_content) {
                            callback({ type: 'thinking', content: delta.reasoning_content });
                        }
                        if (typeof delta.content === 'string' && delta.content) {
                            callback({ type: 'content', content: delta.content });
                        }
                        if (json.error && json.error.message) {
                            callback({ type: 'error', message: json.error.message });
                        }
                        continue;
                    }
                    // 新 typed 格式
                    if (json.type === 'content' && typeof json.content === 'string') {
                        callback({ type: 'content', content: json.content });
                    } else if (json.type === 'thinking' && typeof json.content === 'string') {
                        callback({ type: 'thinking', content: json.content });
                    } else if (json.type === 'usage') {
                        callback({ type: 'usage', tokens: json.tokens || 0 });
                    } else if (json.type === 'tool_call') {
                        callback({ type: 'tool_call', name: json.name, arguments: json.arguments, call_id: json.call_id });
                    } else if (json.type === 'tool_approval') {
                        // 工具审批：confirm 模式工具挂起待人工审批
                        callback({ type: 'tool_approval', name: json.name, arguments: json.arguments, call_id: json.call_id });
                    } else if (json.type === 'tool_logs_saved') {
                        // 工具日志落库完成（含 log_id/call_id/status 映射，激活审批按钮）
                        callback({ type: 'tool_logs_saved', logs: json.logs || [] });
                    } else if (json.type === 'tool_result') {
                        callback({ type: 'tool_result', call_id: json.call_id, name: json.name, result: json.result, error: json.error, success: json.success, pending_approval: !!json.pending_approval });
                    } else if (json.type === 'summary') {
                        // SOLO 模式：完成报告（统计 + 文件清单）
                        callback({ type: 'summary', stats: json.stats || {}, file_changes: json.file_changes || [] });
                    } else if (json.type === 'plan_update') {
                        // SOLO 模式：任务计划更新
                        callback({ type: 'plan_update', todos: json.todos || [] });
                    } else if (json.type === 'file_changes') {
                        // SOLO 模式：变更记录已落库（带 id，激活撤销/保存按钮）
                        callback({ type: 'file_changes', conversation_id: json.conversation_id, changes: json.changes || [] });
                    } else if (json.type === 'saved') {
                        // 对话已落库：前端原位补消息 id 与完整操作栏（免全量 loadHistory 重建）
                        callback({ type: 'saved', conversation_id: json.conversation_id, tokens_used: json.tokens_used || 0, model: json.model || '' });
                    } else if (json.type === 'finalize_error') {
                        // 收尾总结失败：主体内容已完整，仅温和灰色提示（非红条、无重试按钮）
                        callback({ type: 'finalize_error', message: json.message || '收尾总结生成失败' });
                    } else if (json.type === 'error') {
                        callback({ type: 'error', message: json.message || 'AI服务错误' });
                    }
                } catch (e) {
                    console.warn('[AIDEV] JSON parse failed for line:', data.substring(0, 100));
                }
            }
        },

        /**
         * 解析消息中的 @path 引用，替换为文件内容
         */
        resolveReferences: function(message, callback) {
            var refs = message.match(/@[\w\/\.\-]+/g);
            if (!refs || refs.length === 0 || !this.currentProjectId) {
                callback(message);
                return;
            }

            var self = this;
            var resolved = message;
            var pending = refs.length;

            $.each(refs, function(i, ref) {
                var path = ref.substring(1); // 去掉 @
                $.get('/api/admin/cmspro/aidev/file-read', {
                    project_id: self.currentProjectId,
                    path: path
                }, function(res) {
                    pending--;
                    if (res.code === 0 && res.data && res.data.content) {
                        // 将 @path 替换为文件内容块
                        var fileBlock = '\n\n---\n文件 `' + path + '` 内容：\n```\n' + res.data.content + '\n```\n---\n\n';
                        resolved = resolved.replace(ref, fileBlock);
                    }
                    if (pending === 0) {
                        callback(resolved);
                    }
                }).fail(function() {
                    pending--;
                    if (pending === 0) {
                        callback(resolved);
                    }
                });
            });
        },

        finalizeStream: function(streamId, fullContent, finishReason, opts) {
            opts = opts || {};
            var self = this;

            // 最终渲染 Markdown（空内容置空即可，错误提示条独立于 .stream-text 不受影响）
            // 思考片段已在活动时间线中按到达顺序渲染，无需二次处理
            var rendered = self.renderMarkdown(fullContent || '');
            $('#' + streamId + ' .stream-text').html(rendered);

            // 流中错误：确保错误提示条存在（幂等），与后端落库的错误块保持一致
            if (opts.error) {
                self.showStreamError(streamId, opts.error);
            }

            // 如果因长度限制截断，显示继续按钮
            if (finishReason === 'length') {
                $('#' + streamId).append(
                    '<div class="msg-continue">' +
                    '<button class="pear-btn pear-btn-sm pear-btn-primary btn-continue" onclick="aidev.continueGeneration()">' +
                    '<i class="fa fa-forward"></i> 继续生成</button>' +
                    '<span class="continue-hint">内容因长度限制被截断</span>' +
                    '</div>'
                );
            }

            // 追加操作栏（实时消息无 id，仅显示 token/model 信息，刷新历史后会出现完整操作）
            var existingActions = $('#' + streamId + ' .msg-actions').length;
            if (!existingActions) {
                var actionsHtml = self.renderMessageActions('assistant', null, {
                    tokensUsed: opts.tokensUsed || 0,
                    model: opts.model || ''
                });
                $('#' + streamId).append(actionsHtml);
            }

            self.finishLoading();

            // 错误场景不刷新会话历史：避免 DOM 重建冲掉错误提示条
            // （错误消息后端已落库，切换会话再回来时按历史正常渲染，含错误块）
            if (opts.error) {
                if (self.currentProjectId) {
                    self.loadFileTree(self.currentProjectId);
                    self.loadSessions(self.currentProjectId);
                }
                return;
            }

            // 后端在流结束后会保存对话和生成文件，延迟刷新文件树和会话列表
            // 消息 id 已由 saved 事件原位回填（免会话历史重建，无感完成）
            setTimeout(function() {
                if (self.currentProjectId) {
                    self.loadFileTree(self.currentProjectId);
                    // 刷新当前会话列表（更新 token 累计、最新会话时间）
                    self.loadSessions(self.currentProjectId);
                }
            }, 600);
        },

        /**
         * 无感流式错误提示：在当前流式气泡内原位渲染错误条（幂等）
         * 保留已流出的内容/思考面板/工具活动流，不删除气泡、不刷新对话
         */
        showStreamError: function(streamId, message, hasOutput) {
            var $msg = $('#' + streamId);
            if (!$msg.length) return;
            // 清掉加载占位（仅占位时）
            var $streamText = $msg.find('.stream-text');
            if ($streamText.find('.loading-dots').length) {
                $streamText.html('');
            }
            var $bar = $msg.find('.stream-error-bar');
            if (!$bar.length) {
                $bar = $('<div class="stream-error-bar"><i class="fa fa-exclamation-triangle"></i><div class="stream-error-body"></div></div>');
                $msg.find('.msg-content').append($bar);
            }
            $bar.find('.stream-error-body').html(
                '<strong>模型调用失败</strong>' + this.escapeHtml(message)
            );
            // 频率超限/额度耗尽：追加灰色提示「建议更换模型」
            if (/频率超限|请求频率|限流|额度耗尽|后恢复|rate limit/i.test(String(message)) && !$bar.find('.stream-error-hint').length) {
                $bar.find('.stream-error-body').append(
                    '<div class="stream-error-hint"><i class="fa fa-exchange"></i> 建议更换模型</div>'
                );
            }
            // 工具调用轮次超限：右侧渲染 继续 + 6秒倒计时 + 取消（倒计时结束自动继续）
            if (String(message).indexOf('工具调用轮次超限') >= 0 && !$bar.find('.stream-error-actions').length) {
                this.renderContinueActions($bar);
            }
            // AI请求超时/网络失败：右侧渲染 重试(Ns) 按钮（6秒倒计时自动发起，可点击立即发起）
            // hasOutput 决定重试语义——已输出内容中断走「继续」（上下文含已落库的部分内容），无任何响应走「重新请求」
            if (/AI请求超时|网络连接失败/.test(String(message)) && !$bar.find('.stream-error-actions').length) {
                this.renderRetryActions($bar, hasOutput);
            }
            this.scrollToBottom();
        },

        /**
         * 超时/网络失败错误条右侧：重试按钮（按钮文本携带倒计时，6秒归零自动发起，点击立即发起）
         * hasOutput=true（已输出内容中断）→ 发送「继续」：后端上下文含已落库的部分内容，从中断处续写
         * hasOutput=false（无任何响应）→ 移除空流气泡，重新请求原始消息（lastSentMessage）
         */
        renderRetryActions: function($bar, hasOutput) {
            var self = this;
            // regenerate 等场景：无输出失败时原消息已删，自动重发语义不成立，仅提示
            if (self.streamNoAutoRetry && !hasOutput) {
                $bar.append(
                    '<div class="stream-error-actions"><span class="se-countdown">可重新发送消息推进任务</span></div>'
                );
                return;
            }
            $bar.append(
                '<div class="stream-error-actions">' +
                '<button type="button" class="se-continue-btn se-retry-btn"><i class="fa fa-repeat"></i> 重试(6s)</button>' +
                '</div>'
            );
            var $btn = $bar.find('.se-retry-btn');
            var remaining = 6;
            var timer = setInterval(function() {
                remaining--;
                if (remaining <= 0) {
                    doRetry();
                } else {
                    $btn.html('<i class="fa fa-repeat"></i> 重试(' + remaining + 's)');
                }
            }, 1000);

            var doRetry = function() {
                if (!timer) return; // 已触发/已发起
                clearInterval(timer);
                timer = null;
                // 正在加载（用户已手动发起新消息）则放弃自动重试
                if (self.isLoading) return;
                $bar.find('.stream-error-actions').remove();
                if (hasOutput) {
                    self.sendMessage('继续');
                } else {
                    // 移除空流气泡后重发原始消息（sendMessage 内部空消息保护兜底）
                    $bar.closest('.message').remove();
                    self.sendMessage(self.lastSentMessage || '');
                }
            };

            $btn.on('click', doRetry);
        },

        /**
         * 轮次超限错误条右侧：继续按钮 + 6秒倒计时 + 取消按钮
         * 倒计时归零自动触发继续；手动点继续立即触发；取消则终止倒计时并移除操作区
         */
        renderContinueActions: function($bar) {
            var self = this;
            $bar.append(
                '<div class="stream-error-actions">' +
                '<button type="button" class="se-continue-btn"><i class="fa fa-play"></i> 继续</button>' +
                '<span class="se-countdown">6s 后自动继续</span>' +
                '<button type="button" class="se-cancel-btn">取消</button>' +
                '</div>'
            );
            var $actions = $bar.find('.stream-error-actions');
            var $countdown = $actions.find('.se-countdown');
            var remaining = 6;
            var timer = setInterval(function() {
                remaining--;
                if (remaining <= 0) {
                    doContinue();
                } else {
                    $countdown.text(remaining + 's 后自动继续');
                }
            }, 1000);

            var cleanup = function() {
                if (timer) { clearInterval(timer); timer = null; }
                $actions.remove();
            };
            var doContinue = function() {
                if (!timer) return; // 已取消/已触发
                cleanup();
                self.sendMessage('继续');
            };

            $actions.find('.se-continue-btn').on('click', doContinue);
            $actions.find('.se-cancel-btn').on('click', function() {
                cleanup();
                layer.msg('已取消自动继续，可手动输入继续推进', { icon: 0, time: 2000 });
            });
        },

        finishLoading: function() {
            this.isLoading = false;
            this.currentXhr = null;
            this.streamNoAutoRetry = false;
            $('#sendBtn').prop('disabled', false).html('<i class="fa fa-paper-plane"></i> 发送').off('click').on('click', function() {
                aidev.sendMessage();
            });
        },

        /**
         * 继续生成：因长度限制截断时，快捷发起继续请求
         */
        continueGeneration: function() {
            if (this.isLoading) return;
            // 移除所有继续按钮
            $('.msg-continue').remove();
            $('#messageInput').val('请继续完成未完成的内容');
            this.sendMessage();
        },

        deleteConversation: function(id, event) {
            if (event) {
                event.stopPropagation();
            }
            var self = this;
            layer.confirm('确定要删除此对话吗？<br>删除用户消息会同时删除对应的AI回复。', {
                title: '删除确认',
                btn: ['确定删除', '取消'],
                icon: 3
            }, function(index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/conversations/' + id,
                    type: 'DELETE',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            // 无感移除：按后端返回的 deleted_ids（用户消息 + 连带删除的AI回复）
                            // 直接淡出对应 DOM，不重新加载会话历史
                            var deletedIds = (res.data && res.data.deleted_ids) || [id];
                            var remaining = 0;
                            $.each(deletedIds, function(i, mid) {
                                var $msg = $('#messageList .message[data-msg-id="' + mid + '"]');
                                if ($msg.length) {
                                    $msg.fadeOut(150, function() {
                                        $(this).remove();
                                        // 移除完更新上下文进度环；全部删空则回到欢迎页
                                        remaining = $('#messageList .message').length;
                                        if (remaining === 0) {
                                            $('#messageList').html(self.renderWelcome());
                                        } else {
                                            self.updateContextProgress();
                                        }
                                    });
                                }
                            });
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    },
                    error: function() {
                        layer.msg('请求失败', { icon: 2 });
                    }
                });
            });
        },

        // ========== 任务 B：多模型切换 + 多会话管理 ==========

        /**
         * 加载启用的模型列表到输入框内模型下拉（TRAE 式）
         */
        loadModels: function() {
            var self = this;
            $.get('/api/admin/cmspro/aidev/models', function(res) {
                if (res.code !== 0 || !res.data) {
                    $('#modelSelectName').text('暂无可用模型');
                    return;
                }
                self.models = res.data;
                // 按 is_builtin 分组：自定义模型平铺展示，系统内置模型默认收起（可展开选择）
                var custom = [], builtin = [];
                $.each(res.data, function(i, m) {
                    (parseInt(m.is_builtin) === 1 ? builtin : custom).push(m);
                });
                var html = '<div class="md-title">选择模型</div>';
                if (custom.length > 0) {
                    html += '<div class="md-group-header">自定义模型</div>';
                    $.each(custom, function(i, m) {
                        html += self.renderModelItem(m);
                    });
                } else {
                    html += '<div class="md-empty">暂无自定义模型，可在「模型管理」中添加</div>';
                }
                html += '<div class="md-group-header toggleable" id="builtinGroupToggle" onclick="aidev.toggleBuiltinGroup()">' +
                    '<span class="md-group-arrow"></span>系统内置模型<span class="md-group-count">（' + builtin.length + '）</span>' +
                    '</div>' +
                    '<div class="md-group-body collapsed" id="builtinGroupBody">';
                // Auto Mode：内置组第一位，自动匹配可用模型（受限时自动切换）
                html += '<div class="md-item md-auto" data-id="0" data-name="Auto Mode">' +
                    '<i class="fa fa-magic md-check"></i>' +
                    '<span class="md-name" title="自动匹配可用模型，受限时自动切换">Auto Mode</span>' +
                    '<span class="md-tag">智能切换</span>' +
                    '</div>';
                $.each(builtin, function(i, m) {
                    html += self.renderModelItem(m);
                });
                html += '</div>';
                $('#modelDropdown').html(html);
                // 默认选中 is_default 模型（无论内置或自定义，均自动选中）
                $.each(res.data, function(i, m) {
                    if (m.is_default) {
                        self.currentModelId = parseInt(m.id);
                        self.updateModelBtnText(m.name);
                        return false;
                    }
                });
                $('#modelSelectBtn').addClass('show');
                self.bindModelDropdown();
                self.updateImageUploadUI();
            });
        },

        /**
         * 渲染单个模型下拉项
         */
        renderModelItem: function(m) {
            var selected = m.is_default ? 'selected' : '';
            return '<div class="md-item ' + selected + '" data-id="' + m.id + '" data-name="' + this.escapeAttr(m.name) + '">' +
                '<i class="fa fa-check md-check"></i>' +
                '<span class="md-name" title="' + this.escapeAttr(m.name) + '">' + this.escapeHtml(m.name) + '</span>' +
                (m.is_default ? '<span class="md-tag">默认</span>' : '') +
                '</div>';
        },

        /**
         * 展开/收起系统内置模型分组（默认收起，点击组头切换）
         */
        toggleBuiltinGroup: function() {
            $('#builtinGroupBody').toggleClass('collapsed');
            $('#builtinGroupToggle').toggleClass('expanded');
        },

        /**
         * 更新输入框内模型按钮显示名
         */
        updateModelBtnText: function(name) {
            $('#modelSelectName').text(name || '选择模型');
        },

        /**
         * 绑定模型下拉项点击与外部点击关闭
         */
        bindModelDropdown: function() {
            var self = this;
            $('#modelDropdown .md-item').off('click.modelItem').on('click.modelItem', function() {
                self.selectModel($(this).data('id'));
            });
            // 点击外部关闭下拉
            $(document).off('click.modelDropdown').on('click.modelDropdown', function(e) {
                if (!$(e.target).closest('#modelDropdown').length && !$(e.target).closest('#modelSelectBtn').length) {
                    $('#modelDropdown').removeClass('show');
                }
            });
            // 点击外部关闭分支下拉
            $(document).off('click.branchDropdown').on('click.branchDropdown', function(e) {
                if (!$(e.target).closest('#branchDropdown').length && !$(e.target).closest('#branchBadge').length) {
                    $('#branchDropdown').removeClass('show');
                }
            });
        },

        /**
         * 切换模型下拉显示/隐藏
         */
        toggleModelDropdown: function() {
            $('#modelDropdown').toggleClass('show');
        },

        /**
         * 选择模型：更新当前模型并同步按钮文本
         */
        selectModel: function(modelId) {
            modelId = parseInt(modelId);
            if (isNaN(modelId) || modelId === this.currentModelId) {
                $('#modelDropdown').removeClass('show');
                return;
            }
            var self = this;
            var name = modelId === 0 ? 'Auto Mode' : '';
            $.each(this.models, function(i, m) {
                if (parseInt(m.id) === modelId) { name = m.name; return false; }
            });
            this.currentModelId = modelId;
            $('#modelDropdown .md-item').removeClass('selected');
            $('#modelDropdown .md-item[data-id="' + modelId + '"]').addClass('selected');
            this.updateModelBtnText(name);
            $('#modelDropdown').removeClass('show');
            this.updateImageUploadUI();
        },

        /**
         * 获取当前模型显示名（Auto Mode 显示实际应答模型）
         */
        getCurrentModelName: function() {
            var self = this;
            if (self.currentModelId === 0) {
                return self.autoActiveModelName || 'Auto Mode';
            }
            if (!self.currentModelId) return '';
            var m = null;
            $.each(self.models, function(i, item) {
                if (parseInt(item.id) === parseInt(self.currentModelId)) { m = item; return false; }
            });
            return m ? m.model : '';
        },

        /**
         * 加载智能体列表（场景预设：专属指令与工具集）
         * 仅展示启用的智能体；默认助手（agent_id=null）始终在第一位
         */
        loadAgents: function() {
            var self = this;
            $.get('/api/admin/cmspro/aidev/agents', function(res) {
                if (res.code !== 0 || !res.data) {
                    return;
                }
                self.agents = [];
                $.each(res.data, function(i, a) {
                    if (parseInt(a.enabled) === 1) {
                        self.agents.push(a);
                    }
                });
                var html = '<div class="md-title">选择智能体</div>';
                html += '<div class="md-item md-agent selected" data-id="" data-name="默认助手">' +
                    '<i class="fa fa-user md-agent-icon"></i>' +
                    '<div class="md-agent-info">' +
                    '<div class="md-agent-row"><span class="md-name">默认助手</span></div>' +
                    '<div class="md-desc">通用开发助手，全量工具集</div>' +
                    '</div>' +
                    '<i class="fa fa-check md-check"></i>' +
                    '</div>';
                $.each(self.agents, function(i, a) {
                    html += '<div class="md-item md-agent" data-id="' + a.id + '" data-name="' + self.escapeAttr(a.name) + '">' +
                        '<i class="fa ' + self.escapeAttr(a.icon || 'fa-rocket') + ' md-agent-icon"></i>' +
                        '<div class="md-agent-info">' +
                        '<div class="md-agent-row"><span class="md-name">' + self.escapeHtml(a.name) + '</span>' +
                        (parseInt(a.is_builtin) === 1 ? '<span class="md-tag">内置</span>' : '') +
                        '</div>' +
                        '<div class="md-desc" title="' + self.escapeAttr(a.description || '') + '">' + self.escapeHtml(a.description || '') + '</div>' +
                        '</div>' +
                        '<i class="fa fa-check md-check"></i>' +
                        '</div>';
                });
                $('#agentDropdown').html(html);
                $('#agentSelectBtn').addClass('show');
                self.bindAgentDropdown();
            });
        },

        /**
         * 切换智能体下拉显示/隐藏
         */
        toggleAgentDropdown: function() {
            $('#agentDropdown').toggleClass('show');
        },

        /**
         * 更新输入框内智能体按钮图标与显示名
         */
        updateAgentBtnText: function(name, icon) {
            $('#agentSelectName').text(name || '默认助手');
            if (icon) {
                $('#agentSelectIcon').attr('class', 'fa ' + icon);
            }
        },

        /**
         * 绑定智能体下拉项点击与外部点击关闭
         */
        bindAgentDropdown: function() {
            var self = this;
            $('#agentDropdown .md-item').off('click.agentItem').on('click.agentItem', function() {
                self.selectAgent($(this).data('id'));
            });
            $(document).off('click.agentDropdown').on('click.agentDropdown', function(e) {
                if (!$(e.target).closest('#agentDropdown').length && !$(e.target).closest('#agentSelectBtn').length) {
                    $('#agentDropdown').removeClass('show');
                }
            });
        },

        /**
         * 选择智能体：更新当前智能体并同步按钮图标/文本
         * agent_id=null 表示默认助手；发送消息时后端会同步更新会话关联
         */
        selectAgent: function(agentId) {
            var id = (agentId === '' || agentId === null || agentId === undefined) ? null : parseInt(agentId);
            if (id !== null && isNaN(id)) id = null;
            if (id === this.currentAgentId) {
                $('#agentDropdown').removeClass('show');
                return;
            }
            var self = this;
            this.currentAgentId = id;
            var name = '默认助手', icon = 'fa-user';
            $.each(this.agents, function(i, a) {
                if (parseInt(a.id) === id) { name = a.name; icon = a.icon || 'fa-rocket'; return false; }
            });
            this.updateAgentBtnText(name, icon);
            $('#agentDropdown .md-item').removeClass('selected');
            var sel = id === null ? '#agentDropdown .md-item[data-id=""]' : '#agentDropdown .md-item[data-id="' + id + '"]';
            $(sel).addClass('selected');
            $('#agentDropdown').removeClass('show');
        },

        /**
         * 切换会话时自动选中该会话关联的智能体
         * 智能体已被禁用/删除时回退为默认助手
         */
        syncAgentBySession: function(sessionId) {
            var session = null;
            $.each(this.sessions, function(i, s) {
                if (parseInt(s.id) === parseInt(sessionId)) { session = s; return false; }
            });
            if (!session) return;
            var agentId = (session.agent_id === null || session.agent_id === undefined || session.agent_id === '') ? null : parseInt(session.agent_id);
            if (agentId === this.currentAgentId) return;
            var name = '默认助手', icon = 'fa-user';
            if (agentId !== null) {
                var found = null;
                $.each(this.agents, function(i, a) {
                    if (parseInt(a.id) === agentId) { found = a; return false; }
                });
                if (found) {
                    name = found.name;
                    icon = found.icon || 'fa-rocket';
                } else {
                    agentId = null;
                }
            }
            this.currentAgentId = agentId;
            this.updateAgentBtnText(name, icon);
            $('#agentDropdown .md-item').removeClass('selected');
            var sel = agentId === null ? '#agentDropdown .md-item[data-id=""]' : '#agentDropdown .md-item[data-id="' + agentId + '"]';
            $(sel).addClass('selected');
        },

        /**
         * 加载项目的会话列表
         */
        loadSessions: function(projectId) {
            var self = this;
            if (!projectId) {
                $('#sessionSection').hide();
                return;
            }
            $.get('/api/admin/cmspro/aidev/sessions', { project_id: projectId }, function(res) {
                if (res.code !== 0 || !res.data || res.data.length === 0) {
                    $('#sessionSection').show();
                    $('#sessionList').html('<div style="padding: 12px; color: #999; font-size: 12px; text-align:center;">暂无会话，点击右上角新建</div>');
                    self.sessions = [];
                    // 无会话时显示 TRAE 式居中欢迎页
                    $('#messageList').html(self.renderWelcome());
                    return;
                }
                self.sessions = res.data;
                var html = '';
                $.each(res.data, function(i, s) {
                    var active = (s.id === self.currentSessionId) ? 'active' : '';
                    var tokens = s.token_count || s.total_tokens || 0;
                    var time = (s.update_time || s.create_time || '').substring(0, 16);
                    html += '<div class="session-card ' + active + '" data-id="' + s.id + '">' +
                        '<div class="sc-title">' + self.escapeHtml(s.title || ('会话 #' + s.id)) + '</div>' +
                        '<div class="sc-meta">' +
                        (tokens ? '<span class="sc-token"><i class="fa fa-bolt"></i> ' + tokens + '</span>' : '') +
                        '<span>' + time + '</span>' +
                        '</div>' +
                        '<div class="sc-actions">' +
                        '<i class="fa fa-download" title="导出" onclick="event.stopPropagation(); aidev.exportSession(' + s.id + ')"></i>' +
                        '<i class="fa fa-pencil" title="重命名" onclick="event.stopPropagation(); aidev.renameSession(' + s.id + ')"></i>' +
                        '<i class="fa fa-trash-o" title="删除" onclick="event.stopPropagation(); aidev.deleteSession(' + s.id + ')"></i>' +
                        '</div>' +
                        '</div>';
                });
                $('#sessionList').html(html);
                $('#sessionSection').show();

                // 绑定点击事件
                $('#sessionList .session-card').off('click.session').on('click.session', function() {
                    var sid = $(this).data('id');
                    aidev.selectSession(sid);
                });

                // 若当前没有选中会话，自动选中第一个（会触发 loadHistory 按 session 维度加载）
                if (!self.currentSessionId && res.data.length > 0) {
                    self.selectSession(res.data[0].id);
                }
            });
        },

        /**
         * 选择会话
         */
        selectSession: function(sessionId, silent) {
            this.currentSessionId = sessionId;
            $('#sessionList .session-card').removeClass('active');
            $('#sessionList .session-card[data-id="' + sessionId + '"]').addClass('active');
            this.syncModelBySession(sessionId);
            this.syncAgentBySession(sessionId);
            this.loadHistory(this.currentProjectId, silent);
        },

        /**
         * 切换会话时自动选中该会话使用的模型
         * 会话未记录模型或模型已删除时保持当前选择不变
         */
        syncModelBySession: function(sessionId) {
            var session = null;
            $.each(this.sessions, function(i, s) {
                if (parseInt(s.id) === parseInt(sessionId)) { session = s; return false; }
            });
            if (!session || session.model_id === null || session.model_id === undefined || session.model_id === '') return;
            // Auto Mode（model_id=0）：直接选中内置组第一位的智能切换项
            if (parseInt(session.model_id) === 0) {
                if (this.currentModelId === 0) return;
                this.currentModelId = 0;
                this.updateModelBtnText('Auto Mode');
                $('#modelDropdown .md-item').removeClass('selected');
                $('#modelDropdown .md-item[data-id="0"]').addClass('selected');
                this.updateImageUploadUI();
                return;
            }
            var modelExists = false;
            $.each(this.models, function(i, m) {
                if (parseInt(m.id) === parseInt(session.model_id)) { modelExists = true; return false; }
            });
            if (!modelExists || parseInt(this.currentModelId) === parseInt(session.model_id)) return;
            this.currentModelId = parseInt(session.model_id);
            // 同步输入框内模型按钮与下拉选中态
            var name = '';
            $.each(this.models, function(i, m) {
                if (parseInt(m.id) === parseInt(session.model_id)) { name = m.name; return false; }
            });
            this.updateModelBtnText(name);
            $('#modelDropdown .md-item').removeClass('selected');
            $('#modelDropdown .md-item[data-id="' + session.model_id + '"]').addClass('selected');
            this.updateImageUploadUI();
        },

        /**
         * 新建会话
         */
        createNewSession: function() {
            var self = this;
            if (!self.currentProjectId) {
                layer.msg('请先选择项目', { icon: 2 });
                return;
            }
            layer.prompt({ title: '新建会话标题', value: '新会话 ' + new Date().toLocaleString().replace(/[/\s:]/g, '-').substring(0, 19) }, function(val, index) {
                layer.close(index);
                $.post('/api/admin/cmspro/aidev/sessions', {
                    project_id: self.currentProjectId,
                    title: val || '新会话',
                    model_id: self.currentModelId !== null ? self.currentModelId : null,
                    agent_id: self.currentAgentId !== null ? self.currentAgentId : null
                }, function(res) {
                    if (res.code === 0) {
                        layer.msg('会话已创建', { icon: 1, time: 1000 });
                        self.loadSessions(self.currentProjectId);
                        self.selectSession(res.data.id);
                    } else {
                        layer.msg(res.message || '创建失败', { icon: 2 });
                    }
                });
            });
        },

        /**
         * 重命名会话
         */
        renameSession: function(sessionId) {
            var self = this;
            var session = null;
            $.each(self.sessions, function(i, s) { if (s.id === sessionId) { session = s; return false; } });
            if (!session) return;
            layer.prompt({ title: '重命名会话', value: session.title || '' }, function(val, index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/sessions/' + sessionId,
                    type: 'PUT',
                    data: { title: val },
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已重命名', { icon: 1, time: 1000 });
                            self.loadSessions(self.currentProjectId);
                        } else {
                            layer.msg(res.message || '重命名失败', { icon: 2 });
                        }
                    }
                });
            });
        },

        /**
         * 导出会话为 Markdown
         */
        exportSession: function(sessionId) {
            window.open('/api/admin/cmspro/aidev/sessions/' + sessionId + '/export', '_blank');
        },

        /**
         * 删除会话
         */
        deleteSession: function(sessionId) {
            var self = this;
            layer.confirm('确定删除此会话及其全部对话吗？', { title: '删除确认', btn: ['确定', '取消'], icon: 3 }, function(index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/sessions/' + sessionId,
                    type: 'DELETE',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            self.removeSessionLocally(sessionId);
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    }
                });
            });
        },

        /**
         * 会话无感删除：本地移除列表项，不整体刷新会话列表与消息区
         * 删除当前会话时切换到剩余首个会话（加载其历史）；无剩余会话则回到欢迎页
         */
        removeSessionLocally: function(sessionId) {
            var self = this;
            // 从内存数组移除（id 可能是数字或字符串，统一 parseInt 比较）
            self.sessions = $.grep(self.sessions, function(s) {
                return parseInt(s.id, 10) !== parseInt(sessionId, 10);
            });
            // DOM 项淡出后移除，避免列表闪烁
            var $card = $('#sessionList .session-card[data-id="' + sessionId + '"]');
            $card.fadeOut(150, function() {
                $(this).remove();
                // 列表空时显示占位提示（与 loadSessions 空态一致）
                if ($('#sessionList .session-card').length === 0) {
                    $('#sessionList').html('<div style="padding: 12px; color: #999; font-size: 12px; text-align:center;">暂无会话，点击右上角新建</div>');
                }
            });
            // 删除的是当前会话：无缝切换到剩余首个会话（silent 免骨架屏闪烁），或回到欢迎页
            if (self.currentSessionId !== null && parseInt(self.currentSessionId, 10) === parseInt(sessionId, 10)) {
                self.currentSessionId = null;
                if (self.sessions.length > 0) {
                    self.selectSession(self.sessions[0].id, true);
                } else {
                    $('#messageList').html(self.renderWelcome());
                }
            }
        },

        // ========== 任务 C：消息操作（复制 / 重新生成 / 编辑 / Fork） ==========

        copyMessage: function(id) {
            var $msg = $('.message[data-msg-id="' + id + '"]');
            if (!$msg.length) return;
            var text = $msg.find('.msg-content').text();
            var input = document.createElement('textarea');
            input.value = text;
            document.body.appendChild(input);
            input.select();
            try {
                document.execCommand('copy');
                layer.msg('已复制', { icon: 1, time: 1000 });
            } catch (e) {
                layer.msg('复制失败', { icon: 2 });
            }
            document.body.removeChild(input);
        },

        /**
         * 编辑用户消息（调用 editMessage API 后重新加载历史）
         */
        editMessage: function(id) {
            var self = this;
            var $msg = $('.message[data-msg-id="' + id + '"]');
            var currentText = $msg.find('.msg-content').text();
            layer.prompt({ title: '编辑消息', value: currentText, formType: 2, area: ['600px', '200px'] }, function(val, index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/conversations/' + id + '/edit',
                    type: 'PUT',
                    data: { content: val },
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已保存', { icon: 1, time: 1000 });
                            self.loadHistory(self.currentProjectId);
                        } else {
                            layer.msg(res.message || '保存失败', { icon: 2 });
                        }
                    }
                });
            });
        },

        /**
         * 重新生成 AI 回复（流式，与新增对话体验一致：思考中提示、逐字输出、工具活动流）
         * 原位替换原 AI 气泡为流式气泡；后端删除原回复（含工具日志/文件变更）后重新流式生成
         */
        regenerateMessage: function(id) {
            var self = this;
            if (self.isLoading) {
                layer.msg('正在生成中，请稍候', { icon: 0 });
                return;
            }

            // 原位替换：原 AI 气泡 → 流式气泡（含思考中占位）
            var streamId = 'stream-' + Date.now();
            var streamHtml = '<div class="message message-ai" id="' + streamId + '">' +
                '<div class="msg-role"><i class="layui-icon layui-icon-service"></i> AI助手</div>' +
                '<div class="msg-content msg-markdown"><span class="stream-text"><span class="loading-hint">思考中<span class="loading-dots"></span></span></span></div>' +
                '</div>';
            var $origin = $('.message[data-msg-id="' + id + '"]');
            if ($origin.length) {
                $origin.replaceWith(streamHtml);
            } else {
                $('#messageList').append(streamHtml);
            }
            self.scrollToBottom();

            // 切换为停止按钮
            self.isLoading = true;
            $('#sendBtn').prop('disabled', false).html('<i class="fa fa-stop"></i> 停止').off('click').on('click', function() {
                self.stopStream();
            });

            // 流式重新生成（原消息后端已删，无输出失败时不自动重发原始消息）
            self.runStreamRequest('/api/admin/cmspro/aidev/conversations/' + id + '/regenerate', {
                model_id: self.currentModelId !== null ? self.currentModelId : null
            }, streamId, { noAutoRetry: true });
        },

        /**
         * 从指定 AI 消息 Fork 出新会话
         */
        forkFromMessage: function(id) {
            var self = this;
            if (!self.currentSessionId) {
                layer.msg('当前未选中会话', { icon: 2 });
                return;
            }
            layer.confirm('从此处分叉出新会话？<br>新会话将包含到此为止的全部对话。', { title: 'Fork 确认', btn: ['确认 Fork', '取消'], icon: 0 }, function(index) {
                layer.close(index);
                $.post('/api/admin/cmspro/aidev/sessions/' + self.currentSessionId + '/fork', {
                    from_message_id: id
                }, function(res) {
                    if (res.code === 0) {
                        layer.msg('已 Fork 出新会话', { icon: 1, time: 1000 });
                        self.loadSessions(self.currentProjectId);
                        self.selectSession(res.data.id || res.data.session_id);
                    } else {
                        layer.msg(res.message || 'Fork 失败', { icon: 2 });
                    }
                });
            });
        },

        /**
         * 还原到此检查点（v2.11.0 会话级检查点）
         * 保留该 AI 消息及之前的全部对话；删除其后所有消息并回滚对应文件变更
         */
        restoreCheckpoint: function(id) {
            var self = this;
            if (self.isLoading) {
                layer.msg('正在生成中，请稍候', { icon: 0 });
                return;
            }
            layer.confirm('还原到此检查点？<br>将保留此消息及之前的对话，<b>删除其后所有消息</b>并把文件变更回滚到该时刻。', { title: '还原确认', btn: ['确认还原', '取消'], icon: 0 }, function(index) {
                layer.close(index);
                var loadIndex = layer.load(1, { shade: [0.5, '#000'] });
                $.post('/api/admin/cmspro/aidev/checkpoints/restore', {
                    conversation_id: id
                }, function(res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        layer.msg(res.message || res.data.message || '已还原', { icon: 1, time: 2000 });
                        self.loadHistory(self.currentProjectId);
                    } else {
                        layer.msg(res.message || '还原失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loadIndex);
                    layer.msg('网络请求失败', { icon: 2 });
                });
            });
        },

        // ========== 任务 D：图片输入 + 优化 prompt ==========


        bindImageUpload: function() {
            var self = this;
            // 点击按钮触发文件选择
            $('#uploadImageBtn').on('click', function() {
                if ($(this).prop('disabled')) return;
                $('#imageFileInput').click();
            });

            // 文件选择
            $('#imageFileInput').on('change', function() {
                var files = this.files;
                if (!files || files.length === 0) return;
                for (var i = 0; i < files.length; i++) {
                    self.uploadImageFile(files[i]);
                }
                this.value = '';
            });

            // 文件上传：仅在前端读取文件名，以 @文件名 形式引用到输入框
            $('#fileFileInput').on('change', function() {
                var files = this.files;
                if (!files || files.length === 0) return;
                var input = $('#messageInput');
                var current = $.trim(input.val());
                var refs = [];
                for (var i = 0; i < files.length; i++) {
                    refs.push('@' + files[i].name);
                }
                input.val(current ? current + '\n' + refs.join(' ') : refs.join(' ')).trigger('input').focus();
                this.value = '';
                layer.msg('已引用 ' + files.length + ' 个文件', { icon: 1, time: 1000 });
            });

            // 拖拽上传
            var $drop = $('#inputDropzone');
            $drop.on('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $drop.addClass('dragover');
            }).on('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $drop.removeClass('dragover');
            }).on('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $drop.removeClass('dragover');
                var files = e.originalEvent.dataTransfer.files;
                if (!files || files.length === 0) return;
                for (var i = 0; i < files.length; i++) {
                    if (files[i].type.indexOf('image/') === 0) {
                        self.uploadImageFile(files[i]);
                    }
                }
            });
        },

        /**
         * 粘贴图片：监听 paste 事件
         */
        bindImagePaste: function() {
            var self = this;
            $('#messageInput').on('paste', function(e) {
                var items = (e.originalEvent.clipboardData || e.clipboardData).items;
                if (!items) return;
                for (var i = 0; i < items.length; i++) {
                    if (items[i].type.indexOf('image/') === 0) {
                        var file = items[i].getAsFile();
                        if (file) {
                            self.uploadImageFile(file);
                            e.preventDefault();
                        }
                    }
                }
            });
        },

        /**
         * 上传单个图片文件：前端转 base64，不存储服务器
         */
        uploadImageFile: function(file) {
            var self = this;
            if (!self.currentProjectId) {
                layer.msg('请先选择项目', { icon: 2 });
                return;
            }
            if (!self.currentModelSupportsVision()) {
                layer.msg('当前模型不支持图片输入，请切换支持图片的模型', { icon: 2 });
                return;
            }
            var reader = new FileReader();
            reader.onload = function(e) {
                self.pendingImages.push(e.target.result);
                self.renderImagePreviews();
                layer.msg('图片已添加', { icon: 1, time: 800 });
            };
            reader.onerror = function() {
                layer.msg('图片读取失败', { icon: 2 });
            };
            reader.readAsDataURL(file);
        },

        /**
         * 当前选中模型是否支持图片输入
         */
        currentModelSupportsVision: function() {
            var self = this;
            var supported = false;
            $.each(self.models, function(i, item) {
                if (parseInt(item.id) === parseInt(self.currentModelId)) {
                    supported = parseInt(item.supports_vision) === 1;
                    return false;
                }
            });
            return supported;
        },

        /**
         * 根据当前模型是否支持图片，显示/隐藏图片上传按钮
         */
        updateImageUploadUI: function() {
            var show = !!this.currentProjectId && this.currentModelSupportsVision();
            $('#uploadImageBtn').toggle(show);
            // 模型不支持图片时清空待发送图片，避免误发
            if (!show && this.pendingImages.length > 0) {
                this.clearImagePreviews();
            }
        },

        /**
         * 渲染待上传图片缩略图
         */
        renderImagePreviews: function() {
            var self = this;
            var $list = $('#imagePreviewList');
            if (self.pendingImages.length === 0) {
                $list.hide().empty();
                return;
            }
            var html = '';
            $.each(self.pendingImages, function(i, url) {
                html += '<div class="image-preview-item">' +
                    '<img src="' + self.escapeAttr(url) + '">' +
                    '<span class="image-preview-remove" data-index="' + i + '">&times;</span>' +
                    '</div>';
            });
            $list.html(html).show();
            $list.find('.image-preview-remove').off('click').on('click', function() {
                var idx = parseInt($(this).data('index'));
                self.pendingImages.splice(idx, 1);
                self.renderImagePreviews();
            });
        },

        clearImagePreviews: function() {
            this.pendingImages = [];
            this.renderImagePreviews();
        },

        /**
         * 优化 prompt
         */
        bindOptimizePrompt: function() {
            var self = this;
            $('#optimizePromptBtn').on('click', function() {
                if ($(this).prop('disabled')) return;
                var text = $.trim($('#messageInput').val());
                if (!text) {
                    layer.msg('请先输入要优化的内容', { icon: 0 });
                    return;
                }
                var loading = layer.load();
                $.post('/api/admin/cmspro/aidev/optimize-prompt', {
                    text: text,
                    model_id: self.currentModelId !== null ? self.currentModelId : null
                }, function(res) {
                    layer.close(loading);
                    if (res.code === 0 && res.data && res.data.optimized) {
                        $('#messageInput').val(res.data.optimized).trigger('input');
                        layer.msg('已优化', { icon: 1, time: 1000 });
                    } else {
                        layer.msg(res.message || '优化失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loading);
                    layer.msg('请求失败', { icon: 2 });
                });
            });
        },

        // ========== 任务 D：@引用增强（输入 @ 触发文件模糊搜索） ==========

        refActiveIndex: -1,

        bindRefTrigger: function() {
            var self = this;
            $('#messageInput').on('input', function() {
                self.checkRefTrigger(this);
            }).on('keydown', function(e) {
                var $dd = $('#refDropdown');
                if (!$dd.hasClass('show')) return;
                if (e.keyCode === 38) { e.preventDefault(); self.navigateRefDropdown('up'); return; }
                if (e.keyCode === 40) { e.preventDefault(); self.navigateRefDropdown('down'); return; }
                if (e.keyCode === 13 && !e.shiftKey) {
                    e.preventDefault();
                    self.selectRefItem();
                    return;
                }
                if (e.keyCode === 27) {
                    e.preventDefault();
                    self.hideRefDropdown();
                }
            });

            // 点击外部关闭
            $(document).on('mousedown', function(e) {
                var $dd = $('#refDropdown');
                if ($dd.hasClass('show') && !$(e.target).closest('#refDropdown').length && !$(e.target).is('#messageInput')) {
                    self.hideRefDropdown();
                }
            });
        },

        checkRefTrigger: function(input) {
            var val = input.value;
            var cursorPos = input.selectionStart;

            // 找到光标前最近的 @（必须在行首或空格后）
            var atPos = -1;
            for (var i = cursorPos - 1; i >= 0; i--) {
                if (val[i] === '@') {
                    if (i === 0 || val[i - 1] === ' ' || val[i - 1] === '\n') {
                        atPos = i;
                    }
                    break;
                }
                if (val[i] === ' ' || val[i] === '\n') break;
            }

            if (atPos < 0) {
                this.hideRefDropdown();
                return;
            }

            var keyword = val.substring(atPos + 1, cursorPos);
            // 仅当 keyword 不含空格或换行时才搜索
            if (/[\s\n]/.test(keyword)) {
                this.hideRefDropdown();
                return;
            }
            this.showRefDropdown(keyword);
        },

        showRefDropdown: function(keyword) {
            var self = this;
            var $dd = $('#refDropdown');
            $dd.width($('#messageInput').outerWidth());

            if (!self.currentProjectId) {
                self.hideRefDropdown();
                return;
            }

            // 防抖
            if (self._refSearchTimer) clearTimeout(self._refSearchTimer);
            self._refSearchTimer = setTimeout(function() {
                $.get('/api/admin/cmspro/aidev/file-search', {
                    q: keyword,
                    project_id: self.currentProjectId
                }, function(res) {
                    if (res.code !== 0 || !res.data || res.data.length === 0) {
                        $dd.html('<div class="ref-empty">未找到匹配的文件</div>');
                        self.refActiveIndex = -1;
                        $dd.addClass('show');
                        return;
                    }
                    var html = '';
                    $.each(res.data, function(i, item) {
                        var icon = item.is_dir ? 'fa-folder' : 'fa-file-code-o';
                        html += '<div class="ref-item" data-path="' + self.escapeAttr(item.path) + '">' +
                            '<i class="fa ' + icon + ' ref-icon"></i>' +
                            '<span>' + self.escapeHtml(item.path) + '</span>' +
                            '</div>';
                    });
                    $dd.html(html);
                    self.refActiveIndex = 0;
                    self.updateRefActive();
                    $dd.addClass('show');

                    $dd.find('.ref-item').on('mousedown', function(e) {
                        e.preventDefault();
                        self.insertRef($(this).data('path'));
                    });
                });
            }, 200);
        },

        hideRefDropdown: function() {
            $('#refDropdown').removeClass('show').empty();
            this.refActiveIndex = -1;
        },

        navigateRefDropdown: function(direction) {
            var $items = $('#refDropdown .ref-item');
            if ($items.length === 0) return;
            if (direction === 'up') {
                this.refActiveIndex = this.refActiveIndex <= 0 ? $items.length - 1 : this.refActiveIndex - 1;
            } else {
                this.refActiveIndex = this.refActiveIndex >= $items.length - 1 ? 0 : this.refActiveIndex + 1;
            }
            this.updateRefActive();
            var $active = $items.eq(this.refActiveIndex);
            if ($active.length) $active[0].scrollIntoView({ block: 'nearest' });
        },

        updateRefActive: function() {
            $('#refDropdown .ref-item').removeClass('active').eq(this.refActiveIndex).addClass('active');
        },

        selectRefItem: function() {
            var $active = $('#refDropdown .ref-item.active');
            if ($active.length) {
                this.insertRef($active.data('path'));
            }
        },

        insertRef: function(path) {
            var input = $('#messageInput')[0];
            var val = input.value;
            var cursorPos = input.selectionStart;
            var atPos = cursorPos;
            while (atPos > 0 && val[atPos - 1] !== '@') {
                atPos--;
                if (val[atPos] === ' ' || val[atPos] === '\n') break;
            }
            if (atPos > 0 && val[atPos - 1] === '@') atPos--;
            var before = val.substring(0, atPos);
            var after = val.substring(cursorPos);
            var newVal = before + '@' + path + ' ' + after;
            $(input).val(newVal);
            input.focus();
            var newPos = before.length + path.length + 2;
            input.setSelectionRange(newPos, newPos);
            $(input).trigger('input');
            this.hideRefDropdown();
        },

        // ========== 任务 E：对话搜索 ==========

        bindSearchBox: function() {
            var self = this;
            $('#searchBtn').on('click', function() {
                self.searchConversations();
            });
            $('#searchInput').on('keydown', function(e) {
                if (e.keyCode === 13) {
                    e.preventDefault();
                    self.searchConversations();
                }
            });
            $('#searchClearBtn').on('click', function() {
                self.clearSearchHighlight();
            });
        },

        /**
         * 绑定会话列表搜索框（本地标题过滤，不触发后端请求）
         */
        bindSessionSearch: function() {
            $('#sessionSearchInput').off('input.sessionSearch').on('input.sessionSearch', function() {
                var kw = $.trim($(this).val()).toLowerCase();
                $('#sessionList .session-card').each(function() {
                    var title = $(this).find('.sc-title').text().toLowerCase();
                    $(this).toggle(kw === '' || title.indexOf(kw) >= 0);
                });
            });
        },

        searchConversations: function() {
            var self = this;
            var keyword = $.trim($('#searchInput').val());
            if (!keyword) {
                layer.msg('请输入搜索关键词', { icon: 0 });
                return;
            }
            if (!self.currentSessionId) {
                layer.msg('请先选择会话', { icon: 0 });
                return;
            }
            $.post('/api/admin/cmspro/aidev/sessions/' + self.currentSessionId + '/search', {
                keyword: keyword
            }, function(res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '搜索失败', { icon: 2 });
                    return;
                }
                var matches = res.data || [];
                if (matches.length === 0) {
                    layer.msg('未找到匹配消息', { icon: 0 });
                    self.clearSearchHighlight();
                    return;
                }
                self.searchKeyword = keyword;
                self.searchMatchIds = matches.map(function(m) { return m.id; });
                self.searchMatchIndex = 0;
                $('#searchClearBtn').show();
                self.highlightSearchMatches();
                self.jumpToMatch();
                layer.msg('找到 ' + matches.length + ' 条匹配', { icon: 1, time: 1500 });
            });
        },

        highlightSearchMatches: function() {
            var self = this;
            $('.message').removeClass('search-match');
            $('.msg-content .search-highlight').each(function() {
                var $p = $(this).parent();
                $(this).replaceWith($(this).text());
            });
            if (!self.searchKeyword) return;
            $.each(self.searchMatchIds, function(i, mid) {
                var $msg = $('.message[data-msg-id="' + mid + '"]');
                if ($msg.length === 0) return;
                $msg.addClass('search-match');
                var $content = $msg.find('.msg-content');
                var html = $content.html();
                // 在文本节点中高亮关键词（避免破坏标签）
                var re = new RegExp('(' + self.escapeRegex(self.searchKeyword) + ')', 'gi');
                // 仅对纯文本部分替换：粗暴方式是替换 text() 后再渲染
                var text = $content.text();
                $content.html('<span>' + self.escapeHtml(text).replace(re, '<span class="search-highlight">$1</span>') + '</span>');
            });
        },

        jumpToMatch: function() {
            var self = this;
            if (self.searchMatchIds.length === 0) return;
            if (self.searchMatchIndex >= self.searchMatchIds.length) self.searchMatchIndex = 0;
            var id = self.searchMatchIds[self.searchMatchIndex];
            var $msg = $('.message[data-msg-id="' + id + '"]');
            if ($msg.length) {
                $msg[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        },

        clearSearchHighlight: function() {
            this.searchKeyword = '';
            this.searchMatchIds = [];
            this.searchMatchIndex = -1;
            $('#searchInput').val('');
            $('#searchClearBtn').hide();
            // 重新加载历史以清除高亮
            if (this.currentProjectId) {
                this.loadHistory(this.currentProjectId);
            }
        },

        escapeRegex: function(str) {
            return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        },

        // ========== Diff 预览 ==========

        closeDiffViewer: function() {
            $('#diffViewer').removeClass('show');
        },

        /**
         * 显示 Diff 预览
         * @param {string} filePath
         * @param {string} newContent
         */
        showDiffPreview: function(filePath, newContent) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/diff-preview', {
                file_path: filePath,
                new_content: newContent
            }, function(res) {
                if (res.code !== 0) {
                    layer.msg(res.message || 'Diff 生成失败', { icon: 2 });
                    return;
                }
                var data = res.data || {};
                $('#diffTitle').text('代码差异：' + filePath);
                var stats = data.stats || {};
                $('#diffStats').html('新增 <span class="diff-stat-add">' + (stats.added || 0) + '</span> 行 · ' +
                    '删除 <span class="diff-stat-del">' + (stats.removed || 0) + '</span> 行');
                var html = '';
                $.each((data.diff || []), function(i, line) {
                    var cls = 'context';
                    if (line.type === 'added') cls = 'added';
                    else if (line.type === 'removed') cls = 'removed';
                    else if (line.type === 'meta') cls = 'meta';
                    html += '<div class="diff-line ' + cls + '">' + self.escapeHtml(line.content || '') + '</div>';
                });
                $('#diffBody').html(html);
                $('#diffViewer').addClass('show');
            });
        },

        editProjectName: function(id, btnEl) {
            var $item = $(btnEl).closest('.project-item');
            var name = $item.data('name');
            var appId = $item.find('.project-id').text();

            // 获取完整项目信息（含description）
            $.get('/api/admin/cmspro/aidev/projects', function(res) {
                if (res.code !== 0) return;
                var project = null;
                $.each(res.data, function(i, item) {
                    if (item.id === id) { project = item; return false; }
                });
                if (!project) return;

                layer.open({
                    type: 1,
                    title: '编辑项目',
                    area: ['520px', '340px'],
                    shade: 0.3,
                    shadeClose: true,
                    content: $('#editProjectDialog').html(),
                    success: function(layero, index) {
                        layero.find('input[name="id"]').val(project.id);
                        layero.find('input[name="name"]').val(project.name);
                        layero.find('input[name="app_id"]').val(project.app_id);
                        layero.find('textarea[name="description"]').val(project.description || '');
                        form.render();
                    }
                });
            });
        },

        closeEditProjectDialog: function() {
            layer.closeAll('page');
        },

        openImportAppDialog: function() {
            var self = this;
            layer.open({
                type: 1,
                title: '导入已安装应用',
                area: ['500px', '480px'],
                shade: 0.3,
                shadeClose: true,
                content: $('#importAppDialog').html(),
                success: function(layero, index) {
                    form.render(null, 'importAppForm');
                    self.loadInstalledApps(layero);
                }
            });
        },

        loadInstalledApps: function(layero) {
            var self = this;
            var $list = layero.find('#installedAppList');
            var $search = layero.find('#importAppSearch');
            var allApps = [];
            $list.html('<div style="text-align: center; color: #999; padding: 20px;">加载中...</div>');

            function renderApps(filter) {
                filter = (filter || '').toLowerCase();
                var filtered = allApps;
                if (filter) {
                    filtered = $.grep(allApps, function(app) {
                        return app.name.toLowerCase().indexOf(filter) >= 0 || app.app_id.toLowerCase().indexOf(filter) >= 0;
                    });
                }
                if (filtered.length === 0) {
                    $list.html('<div style="text-align: center; color: #999; padding: 20px;">' + (filter ? '未找到匹配的应用' : '未找到已安装的应用') + '</div>');
                    return;
                }
                var html = '';
                $.each(filtered, function(i, app) {
                    html += '<div class="import-app-item" data-app-id="' + self.escapeAttr(app.app_id) + '" data-name="' + self.escapeAttr(app.name) + '" data-desc="' + self.escapeAttr(app.description) + '">' +
                        '<div class="app-name">' + self.escapeHtml(app.name) +
                        ' <span style="font-size: 11px; color: #999; font-weight: normal;">v' + self.escapeHtml(app.version) + '</span></div>' +
                        '<div class="app-meta">' + self.escapeHtml(app.app_id) + '</div>' +
                        (app.description ? '<div class="app-desc">' + self.escapeHtml(app.description) + '</div>' : '') +
                        '</div>';
                });
                $list.html(html);

                // 点击选择应用
                $list.find('.import-app-item').on('click', function() {
                    var appId = $(this).data('app-id');
                    var appName = $(this).data('name');
                    var appDesc = $(this).data('desc');

                    layer.confirm(
                        '导入应用「' + self.escapeHtml(appName) + '」后，AI 对话中将可查看和修改该应用的代码。<br><br>' +
                        '<span class="text-warning"><i class="fa fa-exclamation-triangle"></i> 注意：修改后的应用与应用市场版本将不一致，后续更新可能覆盖您的修改。</span>',
                        {
                            title: '确认导入',
                            btn: ['确认导入', '取消'],
                            icon: 0
                        },
                        function(confirmIndex) {
                            layer.close(confirmIndex);
                            $.post('/api/admin/cmspro/aidev/projects', {
                                name: appName,
                                app_id: appId,
                                description: appDesc || '导入已安装应用：' + appName
                            }, function(projectRes) {
                                if (projectRes.code === 0) {
                                    layer.closeAll('page');
                                    self.loadProjects();
                                    self.selectProject(projectRes.data.id, projectRes.data.name);
                                    layer.msg('导入成功', { icon: 1, time: 1500 });
                                } else {
                                    layer.msg(projectRes.message || '创建项目失败', { icon: 2 });
                                }
                            });
                        }
                    );
                });
            }

            $.get('/api/admin/cmspro/aidev/installed-apps', function(res) {
                if (res.code !== 0 || !res.data || res.data.length === 0) {
                    $list.html('<div style="text-align: center; color: #999; padding: 20px;">未找到已安装的应用</div>');
                    return;
                }
                allApps = res.data;
                renderApps('');
            });

            // 搜索输入事件
            $search.off('input').on('input', function() {
                renderApps($(this).val());
            });
        },

        saveEditProject: function(data) {
            var self = this;
            $.ajax({
                url: '/api/admin/cmspro/aidev/projects/' + data.id,
                type: 'PUT',
                data: { name: data.name, description: data.description || '' },
                success: function(res) {
                    if (res.code === 0) {
                        self.closeEditProjectDialog();
                        self.loadProjects();
                        // 更新当前选中项目标题
                        if (self.currentProjectId === parseInt(data.id)) {
                            self.currentProjectName = data.name;
                            $('#currentProjectName').text(data.name);
                        }
                    } else {
                        layer.msg(res.message || '修改失败', { icon: 2 });
                    }
                },
                error: function() {
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        },

        exportProject: function(id, name) {
            window.open('/api/admin/cmspro/aidev/projects/' + id + '/export', '_blank');
        },

        deleteProject: function(id, name) {
            var self = this;
            layer.confirm('确定要删除项目"' + name + '"吗？<br>删除后对话记录将不可恢复。', {
                title: '删除确认',
                btn: ['确定删除', '取消'],
                icon: 3
            }, function(index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/projects/' + id,
                    type: 'DELETE',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1500 });
                            // 如果删除的是当前项目，清空对话区
                            if (self.currentProjectId === id) {
                                self.currentProjectId = null;
                                self.currentProjectName = '';
                                $('#currentProjectName').text('请选择或创建一个项目');
                                $('#messageInput').prop('disabled', true);
                                $('#sendBtn').prop('disabled', true);
                                $('#messageList').html(
                                    '<div style="text-align: center; color: #999; margin-top: 100px;">' +
                                    '<i class="fa fa-magic" style="font-size: 48px; display: block; margin-bottom: 20px;"></i>' +
                                    '<p>在左侧选择项目，或创建新项目开始AI开发</p></div>'
                                );
                            }
                            self.loadProjects();
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    },
                    error: function() {
                        layer.msg('请求失败', { icon: 2 });
                    }
                });
            });
        },

        openManagePanel: function() {
            layer.open({
                type: 2,
                title: '规则与技能管理',
                area: ['100%', '100%'],
                shade: 0.3,
                shadeClose: false,
                maxmin: true,
                content: '/admin/cmspro/aidev/manage'
            });
        },

        openNewProjectDialog: function() {
            layer.open({
                type: 1,
                title: '新建项目',
                area: ['520px', '340px'],
                shade: 0.3,
                shadeClose: true,
                content: $('#newProjectDialog').html(),
                success: function() {
                    form.render();
                }
            });
        },

        closeNewProjectDialog: function() {
            layer.closeAll('page');
        },

        createProject: function(data) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/projects', {
                name: data.name,
                app_id: data.app_id,
                description: data.description || ''
            }, function(res) {
                if (res.code === 0) {
                    self.closeNewProjectDialog();
                    self.loadProjects();
                    self.selectProject(res.data.id, res.data.name);
                } else {
                    layer.msg(res.message || '创建失败', { icon: 2 });
                }
            });
        },

        scrollToBottom: function() {
            var list = $('#messageList')[0];
            list.scrollTop = list.scrollHeight;
        },

        escapeHtml: function(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        escapeAttr: function(text) {
            return String(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        },

        // ========== / 命令下拉框 ==========
        slashItems: [],
        slashActiveIndex: -1,
        slashLoading: false,

        loadSlashCommands: function(callback) {
            var self = this;
            if (self.slashItems.length > 0) {
                if (callback) callback();
                return;
            }
            if (self.slashLoading) {
                // 正在加载中，轮询等待
                var check = setInterval(function() {
                    if (!self.slashLoading) {
                        clearInterval(check);
                        if (callback) callback();
                    }
                }, 50);
                return;
            }
            self.slashLoading = true;
            $.when(
                $.get('/api/admin/cmspro/aidev/rules'),
                $.get('/api/admin/cmspro/aidev/skills'),
                $.get('/api/admin/cmspro/aidev/prompts')
            ).done(function(rulesRes, skillsRes, promptsRes) {
                var items = [];
                if (rulesRes[0].code === 0) {
                    $.each(rulesRes[0].data, function(i, r) {
                        if (r.enabled) {
                            items.push({ type: 'rule', name: r.name, desc: r.source || '', id: r.id });
                        }
                    });
                }
                if (skillsRes[0].code === 0) {
                    $.each(skillsRes[0].data, function(i, s) {
                        if (s.enabled) {
                            items.push({ type: 'skill', name: s.name, desc: s.description || s.trigger_condition || '', id: s.id });
                        }
                    });
                }
                if (promptsRes[0].code === 0) {
                    $.each(promptsRes[0].data, function(i, p) {
                        if (p.enabled) {
                            items.push({ type: 'prompt', name: p.name, desc: p.description || '', id: p.id, content: p.content });
                        }
                    });
                }
                self.slashItems = items;
                self.slashLoading = false;
                if (callback) callback();
            });
        },

        showSlashDropdown: function(filter) {
            var self = this;
            var $dd = $('#slashDropdown');
            filter = (filter || '').toLowerCase();

            // 宽度跟随输入框
            $dd.width($('#messageInput').outerWidth());

            var filtered = self.slashItems;
            if (filter) {
                filtered = $.grep(self.slashItems, function(item) {
                    return item.name.toLowerCase().indexOf(filter) >= 0 || item.desc.toLowerCase().indexOf(filter) >= 0;
                });
            }

            if (filtered.length === 0) {
                $dd.html('<div class="slash-empty">未找到匹配的规则、技能或指令模板</div>');
            } else {
                // 分组
                var rulesHtml = '';
                var skillsHtml = '';
                var promptsHtml = '';
                $.each(filtered, function(i, item) {
                    var icon = item.type === 'rule' ? '<i class="fa fa-list"></i>' : (item.type === 'prompt' ? '<i class="fa fa-bolt"></i>' : '<i class="fa fa-wrench"></i>');
                    var li = '<div class="slash-item" data-index="' + i + '" data-type="' + item.type + '" data-name="' + self.escapeAttr(item.name) + '">' +
                        '<span class="slash-icon">' + icon + '</span>' +
                        '<span class="slash-name">' + self.escapeHtml(item.name) + '</span>' +
                        (item.desc ? '<span class="slash-desc">' + self.escapeHtml(item.desc) + '</span>' : '') +
                        '</div>';
                    if (item.type === 'rule') rulesHtml += li;
                    else if (item.type === 'prompt') promptsHtml += li;
                    else skillsHtml += li;
                });
                var html = '';
                if (rulesHtml) html += '<div class="slash-group"><div class="slash-group-title">规则</div>' + rulesHtml + '</div>';
                if (skillsHtml) html += '<div class="slash-group"><div class="slash-group-title">技能</div>' + skillsHtml + '</div>';
                if (promptsHtml) html += '<div class="slash-group"><div class="slash-group-title">指令模板</div>' + promptsHtml + '</div>';
                $dd.html(html);

                // 点击选中（prompt 插入模板内容，rule/skill 插入名称）
                $dd.find('.slash-item').on('mousedown', function(e) {
                    e.preventDefault();
                    var $item = $(this);
                    if ($item.data('type') === 'prompt') {
                        var item = filtered[$item.data('index')];
                        if (item && item.content) {
                            self.insertPromptContent(item.content);
                            return;
                        }
                    }
                    self.insertSlashCommand($item.data('name'));
                });
            }

            self.slashActiveIndex = filtered.length > 0 ? 0 : -1;
            self.updateSlashActive();
            $dd.addClass('show');
        },

        hideSlashDropdown: function() {
            $('#slashDropdown').removeClass('show').empty();
            this.slashActiveIndex = -1;
        },

        navigateSlashDropdown: function(direction) {
            var $items = $('#slashDropdown .slash-item');
            if ($items.length === 0) return;
            if (direction === 'up') {
                this.slashActiveIndex = this.slashActiveIndex <= 0 ? $items.length - 1 : this.slashActiveIndex - 1;
            } else {
                this.slashActiveIndex = this.slashActiveIndex >= $items.length - 1 ? 0 : this.slashActiveIndex + 1;
            }
            this.updateSlashActive();
            // 滚动到可见区域
            var $active = $items.eq(this.slashActiveIndex);
            if ($active.length) {
                $active[0].scrollIntoView({ block: 'nearest' });
            }
        },

        updateSlashActive: function() {
            $('#slashDropdown .slash-item').removeClass('active').eq(this.slashActiveIndex).addClass('active');
        },

        selectSlashItem: function() {
            var $active = $('#slashDropdown .slash-item.active');
            if (!$active.length) {
                return;
            }
            // 指令模板：插入模板内容而非名称
            if ($active.data('type') === 'prompt') {
                var match = $.grep(this.slashItems, function(item) {
                    return item.type === 'prompt' && item.name === $active.data('name');
                })[0];
                if (match && match.content) {
                    this.insertPromptContent(match.content);
                    return;
                }
            }
            this.insertSlashCommand($active.data('name'));
        },

        /**
         * 插入指令模板内容到输入框（替换触发浮层的 / 前缀文本）
         */
        insertPromptContent: function(content) {
            var input = $('#messageInput')[0];
            var val = input.value;
            var cursorPos = input.selectionStart;

            // 找到 / 的起始位置（光标前最近的 /）
            var slashStart = cursorPos;
            while (slashStart > 0 && val[slashStart - 1] !== '/') {
                slashStart--;
                if (val[slashStart] === ' ' || val[slashStart] === '\n') break;
            }
            if (slashStart > 0 && val[slashStart - 1] === '/') {
                slashStart--;
            }

            var before = val.substring(0, slashStart);
            var after = val.substring(cursorPos);
            var newVal = before + content + after;
            $(input).val(newVal);
            input.focus();
            var newPos = before.length + content.length;
            input.setSelectionRange(newPos, newPos);
            $(input).trigger('input');

            this.hideSlashDropdown();
        },

        insertSlashCommand: function(name) {
            var input = $('#messageInput')[0];
            var val = input.value;
            var cursorPos = input.selectionStart;

            // 找到 / 的起始位置（光标前最近的 /）
            var slashStart = cursorPos;
            while (slashStart > 0 && val[slashStart - 1] !== '/') {
                slashStart--;
            }
            if (slashStart > 0 && val[slashStart - 1] === '/') {
                slashStart--;
            }

            // 替换 / 及其后面的文本为选中名称
            var before = val.substring(0, slashStart);
            var after = val.substring(cursorPos);
            var newVal = before + name + ' ' + after;
            $(input).val(newVal);
            input.focus();
            // 光标定位到插入名称后面
            var newPos = before.length + name.length + 1;
            input.setSelectionRange(newPos, newPos);
            // 触发 input 事件更新高度
            $(input).trigger('input');

            this.hideSlashDropdown();
        },

        // 检查输入框中的 / 触发
        checkSlashTrigger: function(input) {
            var val = input.value;
            var cursorPos = input.selectionStart;

            // 找到光标前最近的 /
            var slashPos = -1;
            for (var i = cursorPos - 1; i >= 0; i--) {
                if (val[i] === '/') {
                    // / 必须在一行的开头或空格后面
                    if (i === 0 || val[i - 1] === ' ' || val[i - 1] === '\n') {
                        slashPos = i;
                    }
                    break;
                }
                if (val[i] === ' ' || val[i] === '\n') break;
            }

            if (slashPos >= 0) {
                var filter = val.substring(slashPos + 1, cursorPos);
                var self = this;
                // 如果尚未加载，显示加载中
                if (self.slashItems.length === 0 && !self.slashLoading) {
                    $('#slashDropdown').html('<div class="slash-empty">加载中...</div>').addClass('show');
                }
                self.loadSlashCommands(function() {
                    self.showSlashDropdown(filter);
                });
            } else {
                this.hideSlashDropdown();
            }
        }
    };

    // ===== ask_user 交互卡片：选项点选（单选互斥/多选切换，向导按当前步骤维护状态） =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-choice', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var callId = String($card.data('call-id'));
        var state = aidev.askUserStates[callId];
        if (!state) { return; }

        var step = state.steps[state.idx];
        var $choice = $(this);
        var label = String($choice.find('.ask-user-choice-label').text());
        var sel = state.selections[state.idx] || { labels: [] };
        var labels = sel.labels || [];

        if (step.multi_select) {
            var pos = labels.indexOf(label);
            if (pos === -1) { labels.push(label); } else { labels.splice(pos, 1); }
        } else {
            labels = [label];
        }
        state.selections[state.idx] = { labels: labels };
        aidev.refreshAskUserCard($card, state);
    });

    // ===== ask_user 交互卡片：text 步骤输入实时记录 =====
    $(document).on('input', '.ask-user-card.interactive .ask-user-textarea', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var state = aidev.askUserStates[String($card.data('call-id'))];
        if (!state) { return; }
        state.selections[state.idx] = { text: $(this).val() };
        // 仅刷新按钮/计数状态，避免重渲染导致输入焦点丢失
        var step = state.steps[state.idx];
        var ready = step.optional || !!$.trim($(this).val());
        $card.find('.ask-user-confirm').prop('disabled', !ready);
        $card.find('.ask-user-selected').text($.trim($(this).val()) ? '已填写' : '');
    });

    // ===== ask_user 交互卡片：上一步 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-prev', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var state = aidev.askUserStates[String($card.data('call-id'))];
        if (!state || state.idx <= 0) { return; }
        state.idx--;
        aidev.refreshAskUserCard($card, state);
    });

    // ===== ask_user 交互卡片：下一步 / 确认选择 → 最后一步汇总锁定 + 自动发送 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-confirm', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var callId = String($card.data('call-id'));
        var state = aidev.askUserStates[callId];
        if (!state) { return; }

        // 非最后一步：进入下一步
        if (state.idx < state.steps.length - 1) {
            state.idx++;
            aidev.refreshAskUserCard($card, state);
            return;
        }

        // 最后一步：汇总提交
        var cardTitle = $card.find('.ask-user-header-tag').text() || '请选择';
        var text = aidev.buildAskUserSummary(state, cardTitle);

        // 锁定卡片并展示各步骤选择结果
        $card.addClass('locked');
        var summaryHtml = '';
        $.each(state.steps, function(i, s) {
            var sel = state.selections[i] || {};
            var val = '';
            if (s.type === 'text') {
                var t = $.trim(sel.text || '');
                if (t) { val = aidev.escapeHtml(t); }
            } else if ((sel.labels || []).length) {
                val = aidev.escapeHtml(sel.labels.join('、'));
            }
            if (val) {
                summaryHtml += '<div class="ask-user-step-result"><span>' +
                    aidev.escapeHtml(s.header || ('步骤' + (i + 1))) + '</span><strong>' + val + '</strong></div>';
            }
        });
        $card.find('.ask-user-progress, .ask-user-steps, .ask-user-footer, .ask-user-other').remove();
        if (summaryHtml) {
            $card.find('.ask-user-head').after('<div class="ask-user-results">' + summaryHtml + '</div>');
        }
        $card.find('.ask-user-status').html('<i class="fa fa-check-circle text-success"></i> 已选择');

        // 填入回复区并自动发送：后端在 ask_user 后已提前结束本轮流（按钮恢复「发送」），
        // 稍作延迟让用户看清锁定状态；若仍在运行中则保留草稿由用户手动发送
        var input = $('#messageInput');
        var existing = $.trim(input.val());
        input.val((existing ? existing + '\n\n' : '') + text + '\n').trigger('input');
        delete aidev.askUserStates[callId];

        setTimeout(function() {
            if (!aidev.isLoading) {
                aidev.sendMessage();
            }
        }, 300);
    });

    // ===== ask_user 交互卡片：其他（自由输入）→ 聚焦输入框 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-other', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        $('#messageInput')[0].focus();
    });

    // Ctrl+Enter发送，Enter换行；/ 下拉框、@ 引用下拉框导航
    $('#messageInput').on('keydown', function(e) {
        var $dd = $('#slashDropdown');
        var $ref = $('#refDropdown');
        if ($dd.hasClass('show')) {
            if (e.keyCode === 38) { // 上箭头
                e.preventDefault();
                aidev.navigateSlashDropdown('up');
                return;
            }
            if (e.keyCode === 40) { // 下箭头
                e.preventDefault();
                aidev.navigateSlashDropdown('down');
                return;
            }
            if (e.keyCode === 13 && !e.shiftKey) { // Enter 选中
                e.preventDefault();
                aidev.selectSlashItem();
                return;
            }
            if (e.keyCode === 27) { // Escape 关闭
                e.preventDefault();
                aidev.hideSlashDropdown();
                return;
            }
        }
        // @ 引用下拉框显示时，Enter/方向键交给引用逻辑处理
        if ($ref.hasClass('show') && (e.keyCode === 13 || e.keyCode === 38 || e.keyCode === 40 || e.keyCode === 27)) {
            return;
        }
        // Ctrl/Cmd+Enter 发送，Enter 默认换行
        if (e.keyCode === 13 && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            aidev.sendMessage();
        }
    });

    // textarea 自适应高度 + / 触发检测
    $('#messageInput').on('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 160) + 'px';
        aidev.checkSlashTrigger(this);
    });

    // 点击外部关闭 / 下拉框
    $(document).on('mousedown', function(e) {
        var $dd = $('#slashDropdown');
        if ($dd.hasClass('show') && !$(e.target).closest('#slashDropdown').length && !$(e.target).is('#messageInput')) {
            aidev.hideSlashDropdown();
        }
    });

    // 新建项目表单提交
    form.on('submit(createProject)', function(data) {
        aidev.createProject(data.field);
        return false;
    });

    // 编辑项目表单提交
    form.on('submit(editProject)', function(data) {
        aidev.saveEditProject(data.field);
        return false;
    });

    // 代码块展开/折叠（事件委托）
    $('#messageList').on('click', '.btn-toggle', function() {
        var $block = $(this).closest('.code-block');
        var $btn = $(this);
        if ($block.hasClass('collapsed')) {
            $block.removeClass('collapsed');
            $btn.text('收起');
        } else {
            $block.addClass('collapsed');
            $btn.text('展开');
        }
    });

    aidev.init();
});
</script>
</body>
</html>
