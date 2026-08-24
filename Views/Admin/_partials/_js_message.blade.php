    window.aidev = Object.assign(window.aidev, {

        /**
         * 历史加载后回填文件变更报告卡片
         * 一次批量查询所有 AI 消息的变更记录，按消息 ID 分组渲染
         */
        restoreSummaryCards: function(assistantIds, skipScroll) {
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
                // skipScroll=true 用于上翻历史批回填：保持视口不跳动（由 loadOlder 锚点补偿维持位置）
                if (!skipScroll) {
                    self.scrollToBottom();
                }
            });
        },

        /**
         * 历史加载后回填工具活动流面板（SOLO 模式）
         * 一次批量查询所有 AI 消息的 tool_logs，按消息 ID 分组重建面板，
         * 结构与流式期间实时渲染的 tool_call/tool_result 面板同构
         * @param {Array} assistantIds AI 消息 ID 列表
         * @param {Array} answeredIds 已有用户回复的 AI 消息 ID 列表（其 ask_user 卡片渲染只读）
         */
        restoreToolPanels: function(assistantIds, answeredIds, skipScroll) {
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
                // skipScroll=true 用于上翻历史批回填：保持视口不跳动（由 loadOlder 锚点补偿维持位置）
                if (!skipScroll) {
                    self.scrollToBottom();
                }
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

    });
