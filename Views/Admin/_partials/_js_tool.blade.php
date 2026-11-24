    window.aidev = Object.assign(window.aidev, {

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
            git_commit:     { icon: 'fa-code-fork',      verb: 'Git 提交',    target: null },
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
                case 'git_commit':
                    if (!args.paths || !args.paths.length) return '';
                    return 'Git 提交 ' + args.paths.length + ' 个文件：' + p('message');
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
                    // run_command 等含 output 字段的工具直接展示原始输出（真实换行生效），
                    // 避免 JSON.stringify 把 \n 转义成字面 "\\n"。其余结果回落 JSON 美化展示。
                    if (data.result && typeof data.result.output === 'string') {
                        resultText = data.result.output;
                    } else {
                        try { resultText = JSON.stringify(data.result, null, 2); } catch (e) { resultText = String(data.result); }
                    }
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
    });
