    window.aidev = Object.assign(window.aidev, {

        // ========== Diff 预览 ==========

        closeDiffViewer: function() {
            $('#diffViewer').removeClass('show');
        },

        /**
         * 显示 Diff 预览
         * @param {string} filePath
         * @param {string} newContent
         */
        showDiffPreview: function(filePath, newContent) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/diff-preview', {
                file_path: filePath,
                new_content: newContent
            }, function(res) {
                if (res.code !== 0) {
                    layer.msg(res.message || 'Diff 生成失败', { icon: 2 });
                    return;
                }
                var data = res.data || {};
                $('#diffTitle').text('代码差异：' + filePath);
                var stats = data.stats || {};
                $('#diffStats').html('新增 <span class="diff-stat-add">' + (stats.added || 0) + '</span> 行 · ' +
                    '删除 <span class="diff-stat-del">' + (stats.removed || 0) + '</span> 行');
                var html = '';
                $.each((data.diff || []), function(i, line) {
                    var cls = 'context';
                    if (line.type === 'added') cls = 'added';
                    else if (line.type === 'removed') cls = 'removed';
                    else if (line.type === 'meta') cls = 'meta';
                    html += '<div class="diff-line ' + cls + '">' + self.escapeHtml(line.content || '') + '</div>';
                });
                $('#diffBody').html(html);
                $('#diffViewer').addClass('show');
            });
        },

        editProjectName: function(id, btnEl) {
            var $item = $(btnEl).closest('.project-item');
            var name = $item.data('name');
            var appId = $item.find('.project-id').text();

            // 获取完整项目信息（含description）
            $.get('/api/admin/cmspro/aidev/projects', function(res) {
                if (res.code !== 0) return;
                var project = null;
                $.each(res.data, function(i, item) {
                    if (item.id === id) { project = item; return false; }
                });
                if (!project) return;

                layer.open({
                    type: 1,
                    title: '编辑项目',
                    area: ['520px', '340px'],
                    shade: 0.3,
                    shadeClose: true,
                    content: $('#editProjectDialog').html(),
                    success: function(layero, index) {
                        layero.find('input[name="id"]').val(project.id);
                        layero.find('input[name="name"]').val(project.name);
                        layero.find('input[name="app_id"]').val(project.app_id);
                        layero.find('textarea[name="description"]').val(project.description || '');
                        form.render();
                    }
                });
            });
        },

        closeEditProjectDialog: function() {
            layer.closeAll('page');
        },

        openImportAppDialog: function() {
            var self = this;
            layer.open({
                type: 1,
                title: '导入已安装应用',
                area: ['500px', '480px'],
                shade: 0.3,
                shadeClose: true,
                content: $('#importAppDialog').html(),
                success: function(layero, index) {
                    form.render(null, 'importAppForm');
                    self.loadInstalledApps(layero);
                }
            });
        },

        loadInstalledApps: function(layero) {
            var self = this;
            var $list = layero.find('#installedAppList');
            var $search = layero.find('#importAppSearch');
            var allApps = [];
            $list.html('<div style="text-align: center; color: #999; padding: 20px;">加载中...</div>');

            function renderApps(filter) {
                filter = (filter || '').toLowerCase();
                var filtered = allApps;
                if (filter) {
                    filtered = $.grep(allApps, function(app) {
                        return app.name.toLowerCase().indexOf(filter) >= 0 || app.app_id.toLowerCase().indexOf(filter) >= 0;
                    });
                }
                if (filtered.length === 0) {
                    $list.html('<div style="text-align: center; color: #999; padding: 20px;">' + (filter ? '未找到匹配的应用' : '未找到已安装的应用') + '</div>');
                    return;
                }
                var html = '';
                $.each(filtered, function(i, app) {
                    html += '<div class="import-app-item" data-app-id="' + self.escapeAttr(app.app_id) + '" data-name="' + self.escapeAttr(app.name) + '" data-desc="' + self.escapeAttr(app.description) + '">' +
                        '<div class="app-name">' + self.escapeHtml(app.name) +
                        ' <span style="font-size: 11px; color: #999; font-weight: normal;">v' + self.escapeHtml(app.version) + '</span></div>' +
                        '<div class="app-meta">' + self.escapeHtml(app.app_id) + '</div>' +
                        (app.description ? '<div class="app-desc">' + self.escapeHtml(app.description) + '</div>' : '') +
                        '</div>';
                });
                $list.html(html);

                // 点击选择应用
                $list.find('.import-app-item').on('click', function() {
                    var appId = $(this).data('app-id');
                    var appName = $(this).data('name');
                    var appDesc = $(this).data('desc');

                    layer.confirm(
                        '导入应用「' + self.escapeHtml(appName) + '」后，AI 对话中将可查看和修改该应用的代码。<br><br>' +
                        '<span class="text-warning"><i class="fa fa-exclamation-triangle"></i> 注意：修改后的应用与应用市场版本将不一致，后续更新可能覆盖您的修改。</span>',
                        {
                            title: '确认导入',
                            btn: ['确认导入', '取消'],
                            icon: 0
                        },
                        function(confirmIndex) {
                            layer.close(confirmIndex);
                            $.post('/api/admin/cmspro/aidev/projects', {
                                name: appName,
                                app_id: appId,
                                description: appDesc || '导入已安装应用：' + appName
                            }, function(projectRes) {
                                if (projectRes.code === 0) {
                                    layer.closeAll('page');
                                    self.loadProjects();
                                    self.selectProject(projectRes.data.id, projectRes.data.name);
                                    layer.msg('导入成功', { icon: 1, time: 1500 });
                                } else {
                                    layer.msg(projectRes.message || '创建项目失败', { icon: 2 });
                                }
                            });
                        }
                    );
                });
            }

            $.get('/api/admin/cmspro/aidev/installed-apps', function(res) {
                if (res.code !== 0 || !res.data || res.data.length === 0) {
                    $list.html('<div style="text-align: center; color: #999; padding: 20px;">未找到已安装的应用</div>');
                    return;
                }
                allApps = res.data;
                renderApps('');
            });

            // 搜索输入事件
            $search.off('input').on('input', function() {
                renderApps($(this).val());
            });
        },

        saveEditProject: function(data) {
            var self = this;
            $.ajax({
                url: '/api/admin/cmspro/aidev/projects/' + data.id,
                type: 'PUT',
                data: { name: data.name, description: data.description || '' },
                success: function(res) {
                    if (res.code === 0) {
                        self.closeEditProjectDialog();
                        self.loadProjects();
                        // 更新当前选中项目标题
                        if (self.currentProjectId === parseInt(data.id)) {
                            self.currentProjectName = data.name;
                            $('#currentProjectName').text(data.name);
                        }
                    } else {
                        layer.msg(res.message || '修改失败', { icon: 2 });
                    }
                },
                error: function() {
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        },

        exportProject: function(id, name) {
            window.open('/api/admin/cmspro/aidev/projects/' + id + '/export', '_blank');
        },

        deleteProject: function(id, name) {
            var self = this;
            layer.confirm('确定要删除项目"' + name + '"吗？<br>删除后对话记录将不可恢复。', {
                title: '删除确认',
                btn: ['确定删除', '取消'],
                icon: 3
            }, function(index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/aidev/projects/' + id,
                    type: 'DELETE',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1500 });
                            // 如果删除的是当前项目，清空对话区
                            if (self.currentProjectId === id) {
                                self.currentProjectId = null;
                                self.currentProjectName = '';
                                $('#currentProjectName').text('请选择或创建一个项目');
                                $('#messageInput').prop('disabled', true);
                                $('#sendBtn').prop('disabled', true);
                                $('#messageList').html(
                                    '<div style="text-align: center; color: #999; margin-top: 100px;">' +
                                    '<i class="fa fa-magic" style="font-size: 48px; display: block; margin-bottom: 20px;"></i>' +
                                    '<p>在左侧选择项目，或创建新项目开始AI开发</p></div>'
                                );
                            }
                            self.loadProjects();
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

        openManagePanel: function() {
            layer.open({
                type: 2,
                title: '规则与技能管理',
                area: ['100%', '100%'],
                shade: 0.3,
                shadeClose: false,
                maxmin: true,
                content: '/admin/cmspro/aidev/manage'
            });
        },

        openNewProjectDialog: function() {
            layer.open({
                type: 1,
                title: '新建项目',
                area: ['520px', '340px'],
                shade: 0.3,
                shadeClose: true,
                content: $('#newProjectDialog').html(),
                success: function() {
                    form.render();
                }
            });
        },

        closeNewProjectDialog: function() {
            layer.closeAll('page');
        },

        createProject: function(data) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/projects', {
                name: data.name,
                app_id: data.app_id,
                description: data.description || ''
            }, function(res) {
                if (res.code === 0) {
                    self.closeNewProjectDialog();
                    self.loadProjects();
                    self.selectProject(res.data.id, res.data.name);
                } else {
                    layer.msg(res.message || '创建失败', { icon: 2 });
                }
            });
        },

        // 判断消息区是否已滚动到底部附近（距离底部 80px 内视为在底部）
        // 流式输出中用户上翻查看历史时返回 false，配合 scrollToBottom(force) 避免打扰
        isNearBottom: function() {
            var list = $('#messageList')[0];
            if (!list) return true;
            return list.scrollHeight - list.scrollTop - list.clientHeight < 80;
        },

        scrollToBottom: function(force) {
            var list = $('#messageList')[0];
            if (!list) return;
            // 非强制且用户已上翻查看历史时，不自动拉回底部，保证历史对话可读
            if (!force && !this.isNearBottom()) return;
            list.scrollTop = list.scrollHeight;
        },

        escapeHtml: function(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        escapeAttr: function(text) {
            return String(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        },

    });
