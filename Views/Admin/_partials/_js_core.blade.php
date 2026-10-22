    window.aidev = Object.assign(window.aidev, {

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
            // 优先按 session 加载（游标分页：只取最近一页，向上滚动加载更早）；
            // 若没有 currentSessionId，回退到项目维度（保持全量加载的旧行为）
            var url, params;
            if (self.currentSessionId) {
                url = '/api/admin/cmspro/aidev/sessions/' + self.currentSessionId + '/conversations';
                params = { limit: self.winPage };
            } else {
                url = '/api/admin/cmspro/aidev/projects/' + projectId + '/conversations';
                params = {};
            }
            $.get(url, params, function(res) {
                if (res.code !== 0) {
                    if (!silent) list.html(self.renderWelcome());
                    return;
                }
                var items = self.currentSessionId ? (res.data.items || []) : res.data;
                self.noMorePrev = self.currentSessionId ? !!res.data.has_more : false;
                self.renderInitWindow(items, silent);
            });
        },

        /**
         * 将消息数组渲染为 HTML 字符串，并收集 assistant / answered 消息 ID 集合
         * （loadHistory 首屏与 loadOlder 更早历史共用）
         */
        buildMessagesHtml: function(items) {
            var self = this;
            var html = '';
            var assistantIds = [];
            var answeredIds = [];
            // 计算「已答复」集合：assistant 消息之后出现过 user 消息即视为已答复；
            // 会话末尾的 ask_user 询问（无后续用户回复）回填时保持可交互
            var pendingIds = [];
            $.each(items, function(i, item) {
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
            return { html: html, assistantIds: assistantIds, answeredIds: answeredIds };
        },

        /**
         * 初始化渲染会话窗口（最近一页）。
         * 首屏置顶「加载更早消息」占位条（若还有更早历史），随后回填变更报告/工具面板并滚动到底。
         */
        renderInitWindow: function(items, silent) {
            var self = this;
            var list = $('#messageList');
            if (!items || items.length === 0) {
                self.noMorePrev = false;
                list.html(self.renderWelcome());
                self.updateContextProgress();
                self.bindHistoryScroll();
                return;
            }
            var built = self.buildMessagesHtml(items);
            list.html(self.historyTriggerHtml() + built.html);
            if (!silent) self.scrollToBottom(true);
            // 回填文件变更报告卡片与工具活动流面板（仅本次加载的「最近一页」，即时回填后滚动到底）
            if (built.assistantIds.length) {
                self.restoreInitBatch(built.assistantIds, built.answeredIds);
            }
            self.syncHistoryTrigger();
            self.updateContextProgress();
            self.bindHistoryScroll();
        },

        /** 顶部「加载更早消息」占位条（常驻，触顶时触发 loadOlder；无更多历史时隐藏） */
        historyTriggerHtml: function() {
            return '<div id="historyTrigger" class="history-trigger" style="display:none;">' +
                '<span class="ht-spinner" style="display:none;"><i class="fa fa-spinner fa-spin"></i> 正在加载更早对话…</span>' +
                '<span class="ht-btn">向上滚动加载更早对话</span>' +
                '</div>';
        },

        /** 依据 noMorePrev 同步顶部占位条的显示/隐藏 */
        syncHistoryTrigger: function() {
            var $t = $('#historyTrigger');
            if (!$t.length) return;
            if (this.noMorePrev) {
                $t.show();
            } else {
                $t.hide();
            }
        },

        /** 顶部占位条加载态与按钮文案切换 */
        showHistoryLoading: function(on) {
            var $t = $('#historyTrigger');
            if (!$t.length) return;
            $t.find('.ht-spinner').toggle(on);
            $t.find('.ht-btn').toggle(!on);
        },

        /**
         * 向上滚动触顶时加载更早对话（游标分页：before_id = 当前最旧一条消息 id）
         * 插入时保持正序，并回填该批消息的变更报告与工具面板。
         */
        loadOlder: function() {
            var self = this;
            if (!self.currentSessionId || self.historyLoading || !self.noMorePrev) return;
            var $list = $('#messageList');
            var $trigger = $('#historyTrigger');
            if (!$trigger.length || $trigger.is(':hidden')) return;
            var firstId = $list.children('.message').first().attr('data-msg-id');
            if (!firstId) {
                self.noMorePrev = false;
                self.syncHistoryTrigger();
                return;
            }
            self.historyLoading = true;
            self.showHistoryLoading(true);
            var node = $list[0];
            var prevScrollTop = node.scrollTop;
            var prevScrollHeight = node.scrollHeight;
            $.get('/api/admin/cmspro/aidev/sessions/' + self.currentSessionId + '/conversations', {
                before_id: firstId,
                limit: self.winPage
            }, function(res) {
                self.historyLoading = false;
                if (res.code !== 0) {
                    self.showHistoryLoading(false);
                    return;
                }
                var items = (res.data && res.data.items) || [];
                if (items.length === 0) {
                    self.noMorePrev = false;
                    self.showHistoryLoading(false);
                    self.syncHistoryTrigger();
                    return;
                }
                var built = self.buildMessagesHtml(items);
                self.noMorePrev = !!res.data.has_more;
                // 插入到占位条之后（即现有最早消息之前），保持正序
                $trigger.after(built.html);
                self.showHistoryLoading(false);
                self.syncHistoryTrigger();
                // 该批「更早历史」滚动到视口前不立即回填，交给懒加载兜底（减少上翻时的空转请求与 DOM 渲染）
                if (built.assistantIds.length) {
                    self.restoreLazyBatch(built.assistantIds, built.answeredIds);
                }
                // 瞬时补偿滚动位置，让视线锚定在被插入内容之后（顶部无感多出旧消息）：
                // node 具备 CSS scroll-behavior:smooth，直接赋 scrollTop 会触发平滑滚动动画，
                // 临时改为 auto 做到瞬时定位，下一帧再恢复 class 的平滑（不影响首屏/新消息滚到底的平滑）。
                node.style.scrollBehavior = 'auto';
                node.scrollTop = prevScrollTop + (node.scrollHeight - prevScrollHeight);
                window.requestAnimationFrame(function() {
                    node.style.scrollBehavior = '';
                });
            });
        },

        /**
         * 懒回填一「批」上翻加载的更早历史：以该批最早一条 assistant 消息为锚点，
         * 当其滚入 messageList 视口时整批复填变更报告与工具面板。
         * 找不到锚点或不支持 IntersectionObserver 时退化为立即回填（保证语义不变）。
         */
        restoreLazyBatch: function(assistantIds, answeredIds) {
            var self = this;
            if (!assistantIds || !assistantIds.length) return;
            var anchor = self.findMsgEl(assistantIds[0]);
            var hasObserver = typeof IntersectionObserver !== 'undefined';
            if (!anchor.length || !hasObserver) {
                self.restoreBatch(assistantIds, answeredIds);
                return;
            }
            self.initLazyObserver();
            if (!self._lazyObserver) {
                self.restoreBatch(assistantIds, answeredIds);
                return;
            }
            var batchId = self._lazySeq++;
            anchor.attr('data-batch-id', batchId);
            self._lazyBatches[batchId] = { assistantIds: assistantIds, answeredIds: answeredIds || [] };
            self._lazyObserver.observe(anchor[0]);
        },

        /** 惰性初始化的历史批 IntersectionObserver（root = messageList，滚动前 150px 提前触发） */
        initLazyObserver: function() {
            var self = this;
            if (self._lazyObserver) return;
            var root = $('#messageList')[0];
            if (!root) return;
            self._lazyObserver = new IntersectionObserver(function(entries) {
                $.each(entries, function(i, entry) {
                    if (!entry.isIntersecting) return;
                    var $anchor = $(entry.target);
                    var batchId = $anchor.attr('data-batch-id');
                    var batch = self._lazyBatches[batchId];
                    if (!batch) return;
                    self._lazyObserver.unobserve(entry.target);
                    delete self._lazyBatches[batchId];
                    self.restoreBatch(batch.assistantIds, batch.answeredIds);
                });
            }, { root: root, rootMargin: '150px', threshold: 0 });
        },

        /** 批量回填一处消息：变更报告卡片 + 工具活动流面板（首屏即时与懒回填共用） */
        restoreBatch: function(assistantIds, answeredIds) {
            // 此处承载上翻历史批回填（懒加载/触顶加载），不滚动到底，视口位置由 loadOlder 锚点补偿维持
            this.restoreSummaryCards(assistantIds, true);
            this.restoreToolPanels(assistantIds, answeredIds, true);
        },

        /** 首屏/会话切换即时回填（当前查看最近一页，渲染后滚动到底） */
        restoreInitBatch: function(assistantIds, answeredIds) {
            this.restoreSummaryCards(assistantIds);
            this.restoreToolPanels(assistantIds, answeredIds);
        },

        /** 持续对话新增消息后调用：若消息节点超上限，回收顶部最早的历史（数据在服务端，向上滚动可重拉） */
        trimTopIfOverflow: function() {
            var self = this;
            var $msgs = $('#messageList').children('.message');
            var excess = $msgs.length - self.winMax;
            if (excess > 0) {
                $msgs.slice(0, excess).remove();
            }
        },

        /** 绑定 messageList 滚动：触顶时加载更早对话（每次窗口变化后重绑，防重复监听） */
        bindHistoryScroll: function() {
            var self = this;
            var $list = $('#messageList');
            $list.off('scroll.aidevHistory');
            $list.on('scroll.aidevHistory', function() {
                if (this.scrollTop <= 8) {
                    self.loadOlder();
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
         * 压缩成功后重置上下文进度环为 0。
         * 手动压缩后端只写 session.summary，本地 DOM 旧消息仍保留（下次发送才真正替换），
         * 故不能按 DOM 重算进度（否则压缩后仍显示 100%），此处直接归零提供即时反馈。
         */
        resetContextProgress: function() {
            $('#contextProgressText').text('0%');
            $('#contextProgressRing')[0].style.setProperty('--p', 0);
            var $wrap = $('#contextProgressWrap');
            $wrap.show();
            $wrap.removeClass('warning');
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
         * 会话级命令批准控制：手动批准 / 自动通过（localStorage 记忆，跨会话生效）
         * auto 模式下所有工具（含 run_command、文件写入等高危操作）跳过审批直接执行
         */
        toggleApprovalMode: function() {
            this.approvalMode = this.approvalMode === 'manual' ? 'auto' : 'manual';
            this.applyApprovalMode();
            try { localStorage.setItem('aidev_approval_mode', this.approvalMode); } catch (e) {}
            layer.msg(this.approvalMode === 'auto'
                ? '已切换为自动通过：本会话工具调用不再询问，请确认当前任务可信'
                : '已切换为手动批准：高危工具执行前需你确认', { icon: 0, time: 2500 });
        },

        /**
         * 应用批准模式到按钮显示（init 时从 localStorage 恢复）
         */
        applyApprovalMode: function() {
            var isAuto = this.approvalMode === 'auto';
            $('#approvalModeName').text(isAuto ? '自动通过' : '手动批准');
            $('#approvalModeIcon')
                .toggleClass('fa-shield text-danger', !isAuto)
                .toggleClass('fa-bolt', isAuto);
            $('#approvalModeBtn').toggleClass('active', isAuto);
        },

        /**
         * 恢复上次选择的命令批准模式
         */
        restoreApprovalMode: function() {
            try {
                var saved = localStorage.getItem('aidev_approval_mode');
                if (saved === 'auto' || saved === 'manual') { this.approvalMode = saved; }
            } catch (e) {}
            this.applyApprovalMode();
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
                        if (res.data.compressed) {
                            // 压缩成功：早前对话已转为摘要，本地旧消息仍保留，不能按 DOM 重算进度，
                            // 直接归零进度环并提示（即时反馈，避免压缩后仍显示 100%）
                            self.resetContextProgress();
                            layer.msg('已压缩，早前对话已转换为摘要', { icon: 1, time: 1500 });
                        } else {
                            layer.msg('当前无内容可压缩', { icon: 0, time: 1500 });
                        }
                    } else {
                        layer.msg(res.message || '压缩失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loading);
                    layer.msg('压缩请求失败', { icon: 2 });
                });
            });
        },
    });
