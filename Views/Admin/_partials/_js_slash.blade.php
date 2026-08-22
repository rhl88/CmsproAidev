    window.aidev = Object.assign(window.aidev, {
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
    });
