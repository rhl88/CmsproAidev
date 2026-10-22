    window.aidev = Object.assign(window.aidev, {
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
            self.scrollToBottom(true);

            // 切换为停止按钮
            self.isLoading = true;
            $('#sendBtn').prop('disabled', false).html('<i class="fa fa-stop"></i> 停止').off('click').on('click', function() {
                self.stopStream();
            });

            // 流式重新生成（原消息后端已删，无输出失败时不自动重发原始消息）
            self.runStreamRequest('/api/admin/cmspro/aidev/conversations/' + id + '/regenerate', {
                model_id: self.currentModelId !== null ? self.currentModelId : null,
                approval_mode: self.approvalMode || 'manual'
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

    });
