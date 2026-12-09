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
        /* 优化描述时局部遮罩输入卡片（对话记录仍可查看） */
        .input-wrap.optimizing::after { content: '正在优化描述…'; position: absolute; top: 0; left: 0; right: 0; bottom: 0; border-radius: 12px; background: rgba(255,255,255,0.88); display: flex; align-items: center; justify-content: center; color: var(--global-primary-color, #16baaa); font-size: 14px; z-index: 60; cursor: wait; }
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
        .tree-item .tree-label { color: #999; font-size: 11px; font-weight: 400; white-space: nowrap; }
        /* app/Apps 应用目录手风琴分隔区 */
        .aidev-filetree-divider { display: flex; align-items: center; gap: 6px; padding: 7px 10px; margin: 6px 8px 2px; border-top: 1px solid var(--border, #ebeef5); border-bottom: 1px solid var(--border, #ebeef5); background: var(--bg-gray, #f7f8fa); font-size: 12px; font-weight: 600; color: #555; cursor: pointer; user-select: none; white-space: nowrap; }
        .aidev-filetree-divider:hover { background: rgba(31,35,41,0.06); }
        .aidev-apps-tree { border-bottom: 1px solid var(--border, #ebeef5); }
        .aidev-apps-tree.collapsed { display: none; }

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
        /* 未绑定 CMSPRO 官方账号：官方模型置灰不可选 */
        .model-dropdown .md-item.disabled { cursor: not-allowed; opacity: 0.55; }
        .model-dropdown .md-item.disabled:hover { background: transparent; }
        .model-dropdown .md-item.disabled .md-name { cursor: not-allowed; }
        /* 模型分组：自建模型平铺展示，AI 基座模型默认收起可展开 */
        .model-dropdown .md-group-header { padding: 7px 14px; font-size: 11px; color: #999; letter-spacing: 0.5px; display: flex; align-items: center; gap: 6px; user-select: none; }
        .model-dropdown .md-group-header.toggleable { cursor: pointer; }
        .model-dropdown .md-group-header.toggleable:hover { background: #f0f7f6; color: #666; }
        .model-dropdown .md-group-arrow { width: 0; height: 0; border-left: 4px solid #b6c0cf; border-top: 3.5px solid transparent; border-bottom: 3.5px solid transparent; transition: transform .15s ease; flex-shrink: 0; }
        .model-dropdown .md-group-header.expanded .md-group-arrow { transform: rotate(90deg); }
        .model-dropdown .md-group-body.collapsed { display: none; }
        .model-dropdown .md-group-count { color: #bbb; }
        /* 分组右侧动作（订阅与额度）：点击打开弹层，不参与分组折叠 */
        .model-dropdown .md-group-action { margin-left: auto; font-size: 11px; line-height: 18px; padding: 0 8px; border: 1px solid #d9e5ea; border-radius: 9px; background: #fff; color: var(--global-primary-color, #16baaa); cursor: pointer; flex-shrink: 0; }
        .model-dropdown .md-group-action:hover { background: #f0f7f6; border-color: #b9dcd6; }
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

        /* 对话窗口：顶部「加载更早对话」占位条（触顶加载历史） */
        .history-trigger { padding: 14px 0; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 12px; color: #999; user-select: none; }
        .history-trigger .ht-spinner { color: #1677ff; }
        .history-trigger .ht-spinner i { margin-right: 4px; }
        .history-trigger .ht-btn { cursor: default; }
    </style>
