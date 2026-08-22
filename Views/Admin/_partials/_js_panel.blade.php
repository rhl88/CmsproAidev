    window.aidev = Object.assign(window.aidev, {
        // ========== 文件树相关方法 ==========

        toggleFileTree: function() {
            var $panel = $('#fileTreePanel');
            $panel.toggleClass('collapsed');
        },

        // ========== 应用预览面板（真实预览 + 控制台日志） ==========

        previewLoaded: false,

        togglePreview: function() {
            var self = this;
            var $panel = $('#previewPanel');
            $panel.toggleClass('collapsed');

            // 首次展开时加载预览地址
            if (!$panel.hasClass('collapsed') && !self.previewLoaded) {
                self.previewLoaded = true;
                self.loadPreviewInfo();
            }
        },

        loadPreviewInfo: function() {
            var self = this;
            if (!self.currentProjectId) {
                $('#previewUrlInput').val('').attr('placeholder', '选择项目后自动填充预览地址');
                return;
            }
            $.get('/api/admin/cmspro/aidev/preview-info', {
                project_id: self.currentProjectId
            }, function(res) {
                if (res.code === 0 && res.data) {
                    $('#previewUrlInput').val(res.data.url);
                    self.navigatePreview();
                } else {
                    $('#previewUrlInput').val('').attr('placeholder', res.message || '无法获取预览地址');
                }
            });
        },

        navigatePreview: function() {
            var url = $('#previewUrlInput').val().trim();
            if (!url) {
                layer.msg('请输入预览地址', { icon: 0 });
                return;
            }
            $('#previewFrame')[0].src = url;
        },

        switchPreviewTab: function(tab) {
            $('#previewPanel .preview-tab').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
            $('#previewPagePane').toggle(tab === 'page');
            $('#previewLogsPane').toggle(tab === 'logs');
            if (tab === 'logs' && $('#previewLogsContent').data('loaded') !== true) {
                aidev.loadAppLogs();
            }
        },

        loadAppLogs: function() {
            $.get('/api/admin/cmspro/aidev/app-logs', { lines: 200 }, function(res) {
                if (res.code === 0 && res.data) {
                    var text = res.data.lines && res.data.lines.length > 0
                        ? res.data.lines.join('\n')
                        : (res.data.message || '暂无日志');
                    $('#previewLogsContent').text(text).data('loaded', true);
                    $('#previewLogsContent').scrollTop($('#previewLogsContent')[0].scrollHeight);
                } else {
                    $('#previewLogsContent').text(res.message || '日志加载失败');
                }
            }).fail(function() {
                $('#previewLogsContent').text('日志请求失败');
            });
        },

        refreshPreview: function() {
            var activeTab = $('#previewPanel .preview-tab.active').data('tab');
            if (activeTab === 'logs') {
                this.loadAppLogs();
            } else {
                var frame = $('#previewFrame')[0];
                if (frame.src && frame.src !== 'about:blank') {
                    frame.contentWindow.location.reload();
                } else {
                    this.navigatePreview();
                }
            }
        },
    });
