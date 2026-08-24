    window.aidev = Object.assign(window.aidev, {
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
                // 局部遮罩输入卡片，对话记录仍可查看
                $('#inputDropzone').addClass('optimizing');
                $.post('/api/admin/cmspro/aidev/optimize-prompt', {
                    text: text,
                    model_id: self.currentModelId !== null ? self.currentModelId : null
                }, function(res) {
                    $('#inputDropzone').removeClass('optimizing');
                    if (res.code === 0 && res.data && res.data.optimized) {
                        $('#messageInput').val(res.data.optimized).trigger('input');
                        layer.msg('已优化', { icon: 1, time: 1000 });
                    } else {
                        layer.msg(res.message || '优化失败', { icon: 2 });
                    }
                }).fail(function() {
                    $('#inputDropzone').removeClass('optimizing');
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
    });
