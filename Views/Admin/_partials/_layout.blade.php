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
                                <button class="model-select-btn show" id="approvalModeBtn" onclick="aidev.toggleApprovalMode()" title="命令批准控制：手动批准=高危工具需你确认后执行（安全默认）；自动通过=本会话所有工具自动执行（信任模式）"><i class="fa fa-shield" id="approvalModeIcon"></i><span class="msb-name" id="approvalModeName">手动批准</span><i class="fa fa-caret-down"></i></button>
                            </div>
                            <div class="input-actions">
                                <button class="action-btn" id="uploadFileBtn" title="上传文件" onclick="aidev.uploadFile()" disabled><i class="fa fa-paperclip"></i></button>
                                <button class="action-btn" id="uploadImageBtn" title="上传图片" disabled><i class="fa fa-image"></i></button>
                                <button class="action-btn" id="optimizePromptBtn" title="优化描述" disabled><i class="fa fa-magic"></i></button>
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
