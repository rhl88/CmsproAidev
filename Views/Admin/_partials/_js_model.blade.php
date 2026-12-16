    window.aidev = Object.assign(window.aidev, {
        // ========== 任务 B：多模型切换 + 多会话管理 ==========

        /**
         * 加载启用的模型列表到输入框内模型下拉（TRAE 式）
         */
        loadModels: function() {
            var self = this;
            // 空态统一收口：没有模型或接口失败时，按钮停在「暂无可用模型」而不是初始的「加载中...」
            var showEmpty = function(text) {
                self.models = [];
                self.currentModelId = null;
                $('#modelDropdown').html(
                    '<div class="md-title">选择模型</div>'
                    + '<div class="md-empty">' + self.escapeHtml(text) + '</div>'
                );
                $('#modelSelectName').text('暂无可用模型');
                $('#modelSelectBtn').addClass('show');
                self.updateImageUploadUI();
            };
            $.get('/api/admin/cmspro/aidev/models', function(res) {
                if (!res || res.code !== 0 || !res.data || !res.data.length) {
                    // 接口成功但一个模型都没有：这也是空态，不再往下走（否则按钮文字没人改）
                    showEmpty('暂无可用模型，可在「模型管理」中添加');
                    return;
                }
                self.models = res.data;
                // 分组：CMSPRO官方（TokenPlan）置顶 → 自建模型 → AI 基座模型（默认收起，可展开）
                var official = [], local = [], base = [];
                $.each(res.data, function(i, m) {
                    if (m.source === 'tokenplan') {
                        official.push(m);
                    } else if (m.source === 'aibase') {
                        base.push(m);
                    } else {
                        local.push(m);
                    }
                });
                var html = '<div class="md-title">选择模型</div>';
                if (official.length > 0) {
                    html += '<div class="md-group-header md-official">' +
                        '<span class="md-group-arrow"></span>CMSPRO官方<span class="md-group-count">（' + official.length + '）</span>' +
                        '<em class="tp-bind-hint" style="display:none;font-style:normal;margin-left:6px;padding:1px 6px;border-radius:3px;background:#fffbe6;color:#ad6800;font-size:11px;">未绑定官方账号</em>' +
                        '<button type="button" class="md-group-action" onclick="aidev.openTokenplan(event)" title="查看订阅与剩余额度">订阅与额度</button>' +
                        '</div><div class="md-group-body">';
                    $.each(official, function(i, m) {
                        html += self.renderModelItem(m);
                    });
                    html += '</div>';
                }
                if (local.length > 0) {
                    html += '<div class="md-group-header">自建模型</div>';
                    $.each(local, function(i, m) {
                        html += self.renderModelItem(m);
                    });
                }
                // 空分组不占位：没有自建模型就不出这一组，避免下拉里堆「暂无…」提示
                if (base.length > 0) {
                    html += '<div class="md-group-header toggleable" id="baseGroupToggle" onclick="aidev.toggleBaseGroup()">' +
                        '<span class="md-group-arrow"></span>AI 基座模型<span class="md-group-count">（' + base.length + '）</span>' +
                        '</div>' +
                        '<div class="md-group-body collapsed" id="baseGroupBody">';
                    // Auto Mode：基座组第一位，自动匹配可用模型（受限时自动切换）
                    html += '<div class="md-item md-auto" data-id="0" data-name="Auto Mode">' +
                        '<i class="fa fa-magic md-check"></i>' +
                        '<span class="md-name" title="自动匹配可用模型，受限时自动切换">Auto Mode</span>' +
                        '<span class="md-tag">智能切换</span>' +
                        '</div>';
                    $.each(base, function(i, m) {
                        html += self.renderModelItem(m);
                    });
                    html += '</div>';
                }
                // 三组都空时才给一句总提示
                if (official.length === 0 && local.length === 0 && base.length === 0) {
                    html += '<div class="md-empty">暂无可用模型，可在「模型管理」中添加</div>';
                }
                $('#modelDropdown').html(html);
                // 默认选中 is_default 模型（无论来源，均自动选中）
                var picked = false;
                $.each(res.data, function(i, m) {
                    if (m.is_default) {
                        picked = true;
                        self.currentModelId = parseInt(m.id);
                        self.updateModelBtnText(m.name);
                        return false;
                    }
                });
                // 没有任何默认模型（如原默认模型被停用）时回退到第一个：
                // 否则按钮文字没人写，会一直停在初始的「加载中...」
                if (!picked) {
                    self.currentModelId = parseInt(res.data[0].id);
                    self.updateModelBtnText(res.data[0].name);
                    $('#modelDropdown .md-item[data-id="' + res.data[0].id + '"]').addClass('selected');
                }
                $('#modelSelectBtn').addClass('show');
                self.bindModelDropdown();
                self.updateImageUploadUI();

                // CMSPRO官方连接状态：未连接时在「CMSPRO官方」组头提示，并禁止选中官方模型
                $.ajax({
                    url: '/admin/cmspro/aidev/tokenplan/status',
                    type: 'GET',
                    success: function(r) {
                        var d = (r && r.code === 0) ? r.data : null;
                        var connected = !!(d && d.connected);
                        $('#modelDropdown .tp-bind-hint').toggle(!connected);
                        self.applyOfficialBinding(connected);
                    },
                    error: function() {
                        // 状态取不到时不误禁，保持可用
                        $('#modelDropdown .tp-bind-hint').hide();
                        self.applyOfficialBinding(true);
                    }
                });
            }).fail(function() {
                // 接口本身没通（网络/500/非 JSON）：同样给空态，不能一直卡在「加载中...」
                showEmpty('模型列表加载失败，请刷新页面重试');
            });
        },

        /**
         * 渲染单个模型下拉项
         */
        renderModelItem: function(m) {
            var selected = m.is_default ? 'selected' : '';
            var badge = '';
            if (m.source === 'tokenplan') {
                // 倍率/免费来自官网清单同步，缺失时不臆造 ×1；免费模型不显示倍数
                if (Number(m.is_free) === 1) {
                    badge = '<span class="md-tag" style="background:#f0f9eb;color:#52c41a;">免费</span>';
                } else if (m.multiplier !== null && m.multiplier !== undefined && m.multiplier !== '') {
                    badge = '<span class="md-tag" style="background:#fff1f0;color:#d4380d;">×' + m.multiplier + '</span>';
                }
            }
            return '<div class="md-item ' + selected + '" data-id="' + m.id + '" data-source="' + (m.source || '') + '" data-name="' + this.escapeAttr(m.name) + '">' +
                '<i class="fa fa-check md-check"></i>' +
                '<span class="md-name" title="' + this.escapeAttr(m.name) + '">' + this.escapeHtml(m.name) + '</span>' +
                badge +
                (m.is_default ? '<span class="md-tag">默认</span>' : '') +
                '</div>';
        },

        /**
         * 应用官方绑定状态：未绑定官方账号时官方模型置灰且不可选
         *
         * - 官方分组项目加 disabled，点击由 selectModel 拦截并提示
         * - 若当前选中的是官方模型，自动回退到可用的非官方模型
         */
        applyOfficialBinding: function(connected) {
            this.officialConnected = !!connected;
            var items = $('#modelDropdown .md-item[data-source="tokenplan"]');
            items.toggleClass('disabled', !connected).attr('aria-disabled', connected ? 'false' : 'true');
            items.attr('title', connected ? '' : '未绑定 CMSPRO 官方账号，请先在「订阅与额度」中绑定后选用');

            if (connected) {
                return;
            }
            // 回退：当前选中的是官方模型 → 换到非官方可用模型
            var self = this;
            var isOfficial = false;
            $.each(this.models, function(i, m) {
                if (parseInt(m.id) === parseInt(self.currentModelId) && m.source === 'tokenplan') {
                    isOfficial = true;
                    return false;
                }
            });
            if (!isOfficial) {
                return;
            }
            var fallback = null;
            $.each(this.models, function(i, m) {
                if (m.source !== 'tokenplan' && (!fallback || m.is_default === 1)) {
                    fallback = m;
                    if (m.is_default === 1) {
                        return false;
                    }
                }
            });
            $('#modelDropdown .md-item').removeClass('selected');
            if (fallback) {
                self.currentModelId = parseInt(fallback.id);
                self.updateModelBtnText(fallback.name);
                $('#modelDropdown .md-item[data-id="' + fallback.id + '"]').addClass('selected');
            } else {
                self.currentModelId = null;
                self.updateModelBtnText('');
            }
            self.updateImageUploadUI();
        },

        /**
         * 展开/收起 AI 基座模型分组（默认收起，点击组头切换）
         */
        toggleBaseGroup: function() {
            $('#baseGroupBody').toggleClass('collapsed');
            $('#baseGroupToggle').toggleClass('expanded');
        },

        /**
         * 订阅与额度：从「CMSPRO官方」组头打开，弹层内嵌订阅/额度页
         *
         * 阻止冒泡，避免触发下拉的「点击外部关闭」
         */
        openTokenplan: function(e) {
            if (e) {
                e.stopPropagation();
                e.preventDefault();
            }

            $('#modelDropdown').removeClass('show');

            if (window.layer) {
                layer.open({
                    type: 2,
                    title: '订阅与额度',
                    area: ['92%', '88%'],
                    maxmin: true,
                    shadeClose: false,
                    content: '/admin/cmspro/aidev/tokenplan'
                });
            } else {
                window.open('/admin/cmspro/aidev/tokenplan', '_blank');
            }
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
            // 未绑定官方账号时，官方模型不允许选中（先拦截，避免命中「当前模型」分支静默关闭）
            if (this.officialConnected === false) {
                var blocked = false;
                $.each(this.models, function(i, m) {
                    if (parseInt(m.id) === modelId && m.source === 'tokenplan') {
                        blocked = true;
                        return false;
                    }
                });
                if (blocked) {
                    $('#modelDropdown').removeClass('show');
                    if (window.layer) {
                        layer.msg('未绑定 CMSPRO 官方账号，请先在「订阅与额度」中绑定后再选用', { icon: 0, time: 2200 });
                    }
                    return;
                }
            }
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
            // 切换智能体时即时记录到当前会话，保证下次加载该会话默认选中（无需等待发送消息）
            this.persistAgentToSession(id);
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
         * 将当前选择的智能体即时写入当前会话（后端持久化，'0' 表示默认助手）
         * 无当前会话或与会话现有记录一致时跳过；下次加载该会话时按记录的 agent_id 自动回填
         */
        persistAgentToSession: function(agentId) {
            var self = this;
            if (!self.currentSessionId) return;
            var session = null;
            $.each(this.sessions, function(i, s) {
                if (parseInt(s.id) === parseInt(self.currentSessionId)) { session = s; return false; }
            });
            if (!session) return;
            var cur = (session.agent_id === null || session.agent_id === undefined || session.agent_id === '') ? null : parseInt(session.agent_id);
            if (cur === agentId) return;
            $.ajax({
                url: '/api/admin/cmspro/aidev/sessions/' + self.currentSessionId,
                type: 'PUT',
                data: { agent_id: agentId === null ? '0' : agentId },
                success: function() {
                    // 同步内存中的会话记录，避免后续误判重复更新
                    session.agent_id = agentId;
                }
            });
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

    });
