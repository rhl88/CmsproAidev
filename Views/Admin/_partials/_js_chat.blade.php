    window.aidev = Object.assign(window.aidev, {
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
                self.scrollToBottom(true);

                // 复制一份图片用于请求体（pendingImages 会在请求发出后清空）
                var imagesPayload = self.pendingImages.length > 0 ? self.pendingImages.slice() : undefined;

                // 流式请求 — 使用 XHR + onprogress，缓冲不完整行
                self.runStreamRequest('/api/admin/cmspro/aidev/chat/stream', {
                    message: resolvedMessage,
                    project_id: self.currentProjectId,
                    session_id: self.currentSessionId || null,
                    model_id: self.currentModelId !== null ? self.currentModelId : null,
                    agent_id: self.currentAgentId !== null ? self.currentAgentId : null,
                    approval_mode: self.approvalMode || 'manual',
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
                        // 新消息落库后若窗口超限，回收顶部最早历史
                        self.trimTopIfOverflow();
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
                '<button type="button" class="se-cancel-btn se-retry-cancel" title="取消自动重试"><i class="fa fa-times"></i></button>' +
                '</div>'
            );
            var $btn = $bar.find('.se-retry-btn');
            var $cancel = $bar.find('.se-retry-cancel');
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
            // 关闭按钮：终止倒计时并移除操作区，取消自动重试
            $cancel.on('click', function() {
                clearInterval(timer);
                timer = null;
                $bar.find('.stream-error-actions').remove();
                layer.msg('已取消自动重试', { icon: 0, time: 2000 });
            });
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

    });
