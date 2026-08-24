    window.aidev = Object.assign(window.aidev, {

        loadFileTree: function(projectId) {
            var self = this;
            var $content = $('#fileTreeContent');
            $content.html('<div class="aidev-filetree-empty">加载中...</div>');

            // 自动展开面板
            $('#fileTreePanel').removeClass('collapsed');

            $.get('/api/admin/cmspro/aidev/file-tree', { project_id: projectId }, function(res) {
                if (res.code !== 0 || !res.data || res.data.length === 0) {
                    $content.html('<div class="aidev-filetree-empty">该应用目录为空</div>');
                    return;
                }
                // 将 app/Apps 节点从当前应用树中拆出，作为独立手风琴分区展示（上方用分隔标题栏隔开）
                var appsNode = null;
                var normalItems = [];
                $.each(res.data, function(idx, item) {
                    if (item && item.path === 'app/Apps') {
                        appsNode = item;
                    } else {
                        normalItems.push(item);
                    }
                });

                var html = self.renderFileTree(normalItems, '');
                if (appsNode) {
                    // 应用目录分区默认收起，点击分隔条展开（手风琴）
                    html += '<div class="aidev-filetree-divider" title="展开/折叠应用目录">' +
                        '<i class="fa fa-folder" style="color:#faad14;"></i>' +
                        '<span>应用目录（app/Apps）</span></div>' +
                        '<div class="aidev-apps-tree collapsed" id="aidevAppsTree">' +
                        self.renderFileTree(appsNode.children) +
                        '</div>';
                }
                $content.html(html);
                self.bindFileTreeEvents();

                // 更新标题
                $('#fileTreeTitle').text(self.currentProjectName + ' - 文件');
            });
        },

        renderFileTree: function(items) {
            var self = this;
            var html = '';
            $.each(items, function(i, item) {
                if (item.type === 'directory') {
                    html += '<div class="tree-item tree-dir" data-path="' + self.escapeAttr(item.path) + '">';
                    html += '<i class="fa fa-folder tree-icon"></i>';
                    html += '<span class="tree-name">' + self.escapeHtml(item.name);
                    if (item.label) {
                        html += '<span class="tree-label" title="' + self.escapeAttr(item.label) + '"> - ' + self.escapeHtml(item.label) + '</span>';
                    }
                    html += '</span>';
                    html += '<span class="tree-actions">';
                    html += '<i class="fa fa-commenting-o act-ref" title="引用目录到对话" data-action="reference"></i>';
                    html += '</span>';
                    html += '</div>';
                    html += '<div class="tree-children collapsed" data-parent="' + self.escapeAttr(item.path) + '">';
                    if (item.children && item.children.length > 0) {
                        html += self.renderFileTree(item.children);
                    }
                    html += '</div>';
                } else {
                    // app/Apps 子树节点以项目根相对路径为基准，不参与当前项目内的后端编辑（fileRead 按项目相对路径解析会错位）
                    var inApps = (item.path === 'app/Apps' || item.path.indexOf('app/Apps/') === 0);
                    var icon = self.getFileIcon(item.name);
                    html += '<div class="tree-item tree-file" data-path="' + self.escapeAttr(item.path) + '">';
                    html += '<i class="fa ' + icon + ' tree-icon"></i>';
                    html += '<span class="tree-name">' + self.escapeHtml(item.name) + '</span>';
                    html += '<span class="tree-actions">';
                    html += '<i class="fa fa-commenting-o act-ref" title="引用到对话" data-action="reference"></i>';
                    if (!inApps) {
                        html += '<i class="fa fa-pencil act-edit" title="编辑文件" data-action="edit"></i>';
                    }
                    html += '</span>';
                    html += '</div>';
                }
            });
            return html;
        },

        getFileIcon: function(fileName) {
            if (fileName.endsWith('.blade.php')) return 'fa-file-code-o';
            var ext = fileName.split('.').pop().toLowerCase();
            var iconMap = {
                'php': 'fa-file-code-o', 'css': 'fa-css3', 'js': 'fa-file-code-o',
                'json': 'fa-file-o', 'svg': 'fa-file-image-o', 'png': 'fa-file-image-o',
                'jpg': 'fa-file-image-o', 'jpeg': 'fa-file-image-o', 'gif': 'fa-file-image-o',
                'webp': 'fa-file-image-o', 'ico': 'fa-file-image-o', 'bmp': 'fa-file-image-o',
                'mp4': 'fa-file-video-o', 'webm': 'fa-file-video-o', 'mov': 'fa-file-video-o',
                'm4v': 'fa-file-video-o', 'avi': 'fa-file-video-o',
                'mp3': 'fa-file-audio-o', 'wav': 'fa-file-audio-o', 'flac': 'fa-file-audio-o',
                'aac': 'fa-file-audio-o', 'm4a': 'fa-file-audio-o', 'ogg': 'fa-file-audio-o', 'oga': 'fa-file-audio-o',
                'sql': 'fa-database',
                'md': 'fa-file-text-o', 'xml': 'fa-file-code-o', 'env': 'fa-cog',
                'txt': 'fa-file-text-o', 'lock': 'fa-lock'
            };
            return iconMap[ext] || 'fa-file-o';
        },

        bindFileTreeEvents: function() {
            var self = this;

            // 目录展开/折叠
            $('#fileTreeContent').off('click.treeDir').on('click.treeDir', '.tree-dir', function() {
                var $children = $(this).next('.tree-children');
                $children.toggleClass('collapsed');
                var $icon = $(this).find('.tree-icon');
                if ($children.hasClass('collapsed')) {
                    $icon.removeClass('fa-folder-open').addClass('fa-folder');
                } else {
                    $icon.removeClass('fa-folder').addClass('fa-folder-open');
                }
            });

            // 手风琴分隔条：展开/折叠 app/Apps 应用目录分区（文件夹图标随展开/收起切换）
            $('#fileTreeContent').off('click.treeDivider').on('click.treeDivider', '.aidev-filetree-divider', function() {
                var $tree = $('#aidevAppsTree');
                var $icon = $(this).find('.fa-folder');
                $tree.toggleClass('collapsed');
                $icon.toggleClass('fa-folder-open', !$tree.hasClass('collapsed'));
                $icon.toggleClass('fa-folder', $tree.hasClass('collapsed'));
            });

            // 文件操作按钮
            $('#fileTreeContent').off('click.treeAction').on('click.treeAction', '.tree-actions i', function(e) {
                e.stopPropagation();
                var action = $(this).data('action');
                var path = $(this).closest('.tree-item').data('path');
                if (action === 'reference') {
                    self.referenceFile(path);
                } else if (action === 'edit') {
                    self.editFile(path);
                }
            });

            // 文件双击：图片/音视频直接预览，其余文件调起 Ace 编辑器
            $('#fileTreeContent').off('dblclick.treeFile').on('dblclick.treeFile', '.tree-file', function() {
                var path = $(this).data('path');
                // app/Apps 子树文件仅支持「引用到对话」（相对项目根基准），不在此编辑/预览
                if (String(path).indexOf('app/Apps') === 0) {
                    self.referenceFile(path);
                    return;
                }
                var viewType = self.getFileViewType(path);
                if (viewType === 'image' || viewType === 'media') {
                    self.previewFileAsset(path, viewType);
                } else {
                    self.editFile(path);
                }
            });
        },

        rebuildCodeIndex: function() {
            var self = this;
            if (!self.currentProjectId) {
                layer.msg('请先选择项目', { icon: 0 });
                return;
            }
            layer.confirm('重建代码符号索引？<br>将全量扫描项目 PHP 文件并重建符号表，供 code_search 符号模式快速定位。', { title: '重建索引', btn: ['重建', '取消'], icon: 0 }, function(index) {
                layer.close(index);
                var loadIndex = layer.load(1, { shade: [0.5, '#000'] });
                $.post('/api/admin/cmspro/aidev/code-index/rebuild', {
                    project_id: self.currentProjectId
                }, function(res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        layer.msg(res.data.message || '索引重建完成', { icon: 1, time: 2500 });
                    } else {
                        layer.msg(res.message || '重建失败', { icon: 2 });
                    }
                }).fail(function() {
                    layer.close(loadIndex);
                    layer.msg('网络请求失败', { icon: 2 });
                });
            });
        },

        referenceFile: function(path) {
            var input = $('#messageInput');
            var currentVal = input.val().trim();
            var refTag = '@' + path;

            if (currentVal) {
                input.val(currentVal + '\n' + refTag);
            } else {
                input.val(refTag);
            }
            input.focus();
            layer.msg('已引用：' + path, { icon: 1, time: 1000 });
        },

        /**
         * 判定文件查看方式：image（图片预览）/ media（音视频预览）/ text（编辑器打开）
         */
        getFileViewType: function(filePath) {
            var lower = String(filePath || '').toLowerCase();
            if (lower.endsWith('.blade.php')) return 'text';
            var ext = lower.split('.').pop();
            var imageExts = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'bmp'];
            var mediaExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mp3', 'wav', 'flac', 'aac', 'm4a', 'ogg', 'oga'];
            if (imageExts.indexOf(ext) >= 0) return 'image';
            if (mediaExts.indexOf(ext) >= 0) return 'media';
            return 'text';
        },

        /**
         * 弹窗预览项目文件资源（图片/音视频）
         * 通过 file-content 接口返回原生二进制流，供 <img>/<video>/<audio> 直接引用
         */
        previewFileAsset: function(path, viewType) {
            var self = this;
            var url = '/api/admin/cmspro/aidev/file-content?project_id=' +
                encodeURIComponent(self.currentProjectId) + '&path=' + encodeURIComponent(path);

            var ext = String(path).split('.').pop().toLowerCase();
            var isAudio = ['mp3', 'wav', 'flac', 'aac', 'm4a', 'ogg', 'oga'].indexOf(ext) >= 0;
            var titleIcon = 'fa-file-o';
            var content;
            var area;

            if (viewType === 'image') {
                titleIcon = 'fa-file-image-o';
                content = '<img src="' + url + '" style="width:100%;height:100%;object-fit:contain;background:#fff;">';
                area = ['70%', '70%'];
            } else if (isAudio) {
                titleIcon = 'fa-file-audio-o';
                content = '<div style="display:flex;align-items:center;justify-content:center;height:100%;background:#f7f8fa;">' +
                    '<audio src="' + url + '" controls autoplay style="width:80%;"></audio></div>';
                area = ['520px', '140px'];
            } else {
                titleIcon = 'fa-file-video-o';
                content = '<video src="' + url + '" controls autoplay style="width:100%;height:100%;object-fit:contain;background:#000;"></video>';
                area = ['70%', '70%'];
            }

            layer.open({
                type: 1,
                title: '<i class="fa ' + titleIcon + '"></i> ' + self.escapeHtml(path),
                area: area,
                shadeClose: true,
                content: '<div style="height:100%;">' + content + '</div>'
            });
        },

        editFile: function(path) {
            var self = this;
            var loading = layer.load();

            $.get('/api/admin/cmspro/aidev/file-read', {
                project_id: self.currentProjectId,
                path: path
            }, function(res) {
                layer.close(loading);
                if (res.code !== 0) {
                    layer.msg(res.message || '读取文件失败', { icon: 2 });
                    return;
                }

                var content = res.data.content;
                var filePath = res.data.path;

                layer.open({
                    type: 1,
                    title: '<i class="fa fa-file-code-o"></i> ' + self.escapeHtml(filePath),
                    area: ['90%', '90%'],
                    shadeClose: false,
                    content: '<div style="height:100%;position:relative;">' +
                        '<div id="aidev-code-editor" style="position:absolute;top:0;left:0;right:0;bottom:0;"></div>' +
                        '<div style="position:absolute;right:24px;bottom:20px;display:flex;gap:8px;z-index:10;' +
                        'background:rgba(30,30,30,0.85);border-radius:8px;padding:6px;box-shadow:0 4px 12px rgba(0,0,0,0.4);">' +
                        '<button class="pear-btn pear-btn-sm" id="btn-save-file" style="color:#ddd;border-color:#555;background:transparent;"><i class="fa fa-save"></i> 保存</button>' +
                        '<button class="pear-btn pear-btn-sm" id="btn-close-editor" style="color:#ddd;border-color:#555;background:transparent;">关闭</button>' +
                        '</div>' +
                        '</div>',
                    success: function(layero) {
                        // 初始化 Ace 编辑器（复用 CmsproFlow 的 ace 资源）
                        var editor = ace.edit(layero.find('#aidev-code-editor')[0]);
                        editor.setTheme('ace/theme/monokai');
                        editor.session.setMode(self.getAceMode(filePath));
                        editor.setFontSize(13);
                        editor.setValue(content, -1);
                        editor.focus();
                        setTimeout(function() { editor.resize(); }, 100);

                        // 保存按钮
                        layero.find('#btn-save-file').on('click', function() {
                            var newContent = editor.getValue();
                            var saveLoading = layer.load();
                            $.post('/api/admin/cmspro/aidev/file-save', {
                                project_id: self.currentProjectId,
                                path: path,
                                content: newContent
                            }, function(saveRes) {
                                layer.close(saveLoading);
                                if (saveRes.code === 0) {
                                    layer.msg('保存成功', { icon: 1, time: 1500 });
                                } else {
                                    layer.msg(saveRes.message || '保存失败', { icon: 2 });
                                }
                            }).fail(function() {
                                layer.close(saveLoading);
                                layer.msg('保存请求失败', { icon: 2 });
                            });
                        });

                        layero.find('#btn-close-editor').on('click', function() {
                            layer.closeAll('page');
                        });
                    },
                    end: function() {
                        // 弹窗关闭时销毁编辑器，释放 DOM 引用
                        var el = document.getElementById('aidev-code-editor');
                        if (el && el.env && el.env.editor) {
                            el.env.editor.destroy();
                        }
                    }
                });
            }).fail(function() {
                layer.close(loading);
                layer.msg('读取文件请求失败', { icon: 2 });
            });
        },

        /**
         * 根据文件扩展名返回 Ace 编辑器语法模式
         */
        getAceMode: function(filePath) {
            var ext = String(filePath || '').split('.').pop().toLowerCase();
            var modes = {
                php: 'ace/mode/php', blade: 'ace/mode/php', inc: 'ace/mode/php',
                js: 'ace/mode/javascript', json: 'ace/mode/json',
                css: 'ace/mode/css', less: 'ace/mode/less', scss: 'ace/mode/scss',
                html: 'ace/mode/html', vue: 'ace/mode/html', xml: 'ace/mode/xml', svg: 'ace/mode/xml',
                md: 'ace/mode/markdown', sql: 'ace/mode/sql',
                py: 'ace/mode/python', sh: 'ace/mode/sh', bat: 'ace/mode/batchfile', ps1: 'ace/mode/powershell',
                yml: 'ace/mode/yaml', yaml: 'ace/mode/yaml', env: 'ace/mode/ini', ini: 'ace/mode/ini'
            };
            return modes[ext] || 'ace/mode/text';
        },

    });
