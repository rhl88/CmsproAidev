    window.aidev = Object.assign(window.aidev, {
        /**
         * 渲染/刷新完成报告卡片（stats 为 null 时沿用已渲染卡片的统计）
         * @param {string} streamId - 消息元素 ID（流式 id 或历史 data-msg-id）
         * @param {Object|null} stats - { tool_calls, reads, writes, deletes, commands }
         * @param {Array} changes - 文件变更清单（file_changes 事件时含 id/status）
         * @param {number|null} conversationId - 变更落库后回传的对话消息 ID
         */
        renderSummaryCard: function(streamId, stats, changes, conversationId) {
            var self = this;
            var $msg = this.findMsgEl(streamId);
            if (!$msg.length || !changes || changes.length === 0) {
                return;
            }

            var creates = 0, updates = 0, deletes = 0;
            $.each(changes, function(i, c) {
                if (c.action === 'create') { creates++; }
                else if (c.action === 'update') { updates++; }
                else if (c.action === 'delete') { deletes++; }
            });

            // 已有卡片时保留原统计（file_changes 事件不重复计算）
            var $card = $msg.find('.summary-card');
            if (!stats && $card.length) {
                stats = $card.data('stats') || {};
            }
            stats = stats || {};

            var titleParts = [];
            var changedCount = creates + updates + deletes;
            if (changedCount > 0) { titleParts.push(changedCount + ' 个文件已更改'); }
            if (stats.lines_added || stats.lines_deleted) {
                titleParts.push('+' + (stats.lines_added || 0) + ' -' + (stats.lines_deleted || 0) + ' 行');
            }
            if (stats.commands) { titleParts.push('执行 ' + stats.commands + ' 条命令'); }
            if (stats.reads) { titleParts.push('读取 ' + stats.reads + ' 次'); }
            if (stats.tool_calls) { titleParts.push(stats.tool_calls + ' 次工具调用'); }

            var rows = '';
            $.each(changes, function(i, c) {
                var id = c.id || null;
                var status = c.status || 'pending';
                var iconChar = c.action === 'create' ? '+' : (c.action === 'update' ? '~' : '-');
                var pathStr = String(c.path || '');
                var slashIdx = Math.max(pathStr.lastIndexOf('/'), pathStr.lastIndexOf('\\'));
                var dirPart = slashIdx >= 0 ? pathStr.substring(0, slashIdx + 1) : '';
                var namePart = slashIdx >= 0 ? pathStr.substring(slashIdx + 1) : pathStr;

                // 行变更统计（新增/删除行数）
                var linesHtml = '';
                var added = parseInt(c.lines_added, 10) || 0;
                var deleted = parseInt(c.lines_deleted, 10) || 0;
                if (added > 0 || deleted > 0) {
                    linesHtml = '<span class="sf-lines">' +
                        (added > 0 ? '<span class="sf-lines-add">+' + added + '</span>' : '') +
                        (deleted > 0 ? '<span class="sf-lines-del">-' + deleted + '</span>' : '') +
                        '</span>';
                }

                var ops = '';
                if (!id) {
                    ops = '<span class="sf-op disabled">撤销</span><span class="sf-op disabled">保存</span>';
                } else if (status === 'undone') {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + id + ', \'redo\')">重做</span>';
                } else if (status !== 'accepted') {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>' +
                          '<span class="sf-op op-undo" onclick="aidev.fileChangeAction(' + id + ', \'undo\')">撤销</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + id + ', \'accept\')">保存</span>';
                } else {
                    ops = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + id + ')">diff</span>';
                }

                var badgeMap = { pending: '待保存', accepted: '已保存', undone: '已撤销', redone: '已重做' };
                var badge = '<span class="sf-badge badge-' + status + '">' + (badgeMap[status] || status) + '</span>';

                rows += '<div class="summary-file-row" data-change-id="' + (id || '') + '" data-status="' + status + '">' +
                    '<span class="sf-icon ' + c.action + '">' + iconChar + '</span>' +
                    '<span class="sf-path">' + self.escapeHtml(dirPart) + '<span class="sf-name">' + self.escapeHtml(namePart) + '</span></span>' +
                    linesHtml +
                    '<span class="sf-ops">' + ops + '</span>' + badge +
                    '</div>';
            });

            var footer = '';
            if (conversationId) {
                footer = '<div class="summary-card-footer">' +
                    '<span class="sf-bulk bulk-undo" onclick="aidev.undoAllFileChanges(\'' + streamId + '\')"><i class="fa fa-undo"></i> 全部撤销</span>' +
                    '<span class="sf-bulk bulk-accept" onclick="aidev.acceptAllFileChanges(\'' + streamId + '\', ' + conversationId + ')"><i class="fa fa-check"></i> 全部保存</span>' +
                    '</div>';
            }

            var cardHtml = '<div class="summary-card">' +
                '<div class="summary-card-header"><i class="fa fa-check-circle text-success"></i> 任务完成' +
                (titleParts.length ? ' <span class="summary-sub">· ' + titleParts.join(' · ') + '</span>' : '') +
                '</div>' +
                '<div class="summary-card-files">' + rows + '</div>' +
                footer +
                '</div>';

            if ($card.length) {
                $card.replaceWith(cardHtml);
            } else {
                $msg.append(cardHtml);
            }
            $msg.find('.summary-card').data('stats', stats);
            self.scrollToBottom();
        },

        /**
         * 单条文件变更操作（undo / redo / accept），成功后刷新对应行
         */
        fileChangeAction: function(changeId, action) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/file-changes/' + changeId + '/' + action, {})
                .done(function(res) {
                    if (res.code === 0 && res.data) {
                        layer.msg('操作成功');
                        self.refreshChangeRow(changeId, res.data.status);
                    } else {
                        layer.msg(res.message || '操作失败');
                    }
                })
                .fail(function() {
                    layer.msg('网络错误，操作失败');
                });
        },

        /**
         * 按最新状态刷新报告卡片中单行 UI（操作按钮 + 状态徽章）
         */
        refreshChangeRow: function(changeId, status) {
            var $row = $('.summary-file-row[data-change-id="' + changeId + '"]');
            if (!$row.length || !status) {
                return;
            }
            $row.attr('data-status', status);
            var opsHtml = '';
            if (status === 'undone') {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + changeId + ', \'redo\')">重做</span>';
            } else if (status !== 'accepted') {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>' +
                          '<span class="sf-op op-undo" onclick="aidev.fileChangeAction(' + changeId + ', \'undo\')">撤销</span>' +
                          '<span class="sf-op" onclick="aidev.fileChangeAction(' + changeId + ', \'accept\')">保存</span>';
            } else {
                opsHtml = '<span class="sf-op op-diff" onclick="aidev.toggleFileDiff(this, ' + changeId + ')">diff</span>';
            }
            $row.find('.sf-ops').html(opsHtml);
            var badgeMap = { pending: '待保存', accepted: '已保存', undone: '已撤销', redone: '已重做' };
            $row.find('.sf-badge').attr('class', 'sf-badge badge-' + status).text(badgeMap[status] || status);
        },

        /**
         * 展开/收起单条文件变更的行级 diff（SOLO 模式）
         * 首次展开时请求 diff 接口并缓存，后续点击仅切换显示
         */
        toggleFileDiff: function(el, changeId) {
            var self = this;
            var $row = $(el).closest('.summary-file-row');
            var $diffBox = $row.next('.sf-diff');

            // 已渲染过：仅切换显示
            if ($diffBox.length) {
                $diffBox.toggle();
                return;
            }

            // 请求并渲染行级 diff
            $.get('/api/admin/cmspro/aidev/file-changes/' + changeId + '/diff', {}, function(res) {
                if (res.code !== 0 || !res.data || !res.data.diff) {
                    layer.msg(res.message || '无法获取 diff');
                    return;
                }
                var diff = res.data.diff;
                var html = '<div class="sf-diff">' +
                    '<div class="sf-diff-header">' +
                    '<i class="fa fa-code"></i> ' + self.escapeHtml(res.data.path || '') +
                    '<span class="sf-lines-add">+' + (diff.lines_added || 0) + '</span>' +
                    '<span class="sf-lines-del">-' + (diff.lines_deleted || 0) + '</span>' +
                    (diff.truncated ? '<span class="sf-diff-truncated">（文件过大，已省略逐行对比）</span>' : '') +
                    '</div>';

                if (diff.rows && diff.rows.length > 0) {
                    html += '<div class="sf-diff-body">';
                    $.each(diff.rows, function(i, r) {
                        var cls = r.type === 'add' ? 'add' : (r.type === 'del' ? 'del' : 'ctx');
                        var sign = r.type === 'add' ? '+' : (r.type === 'del' ? '-' : ' ');
                        var oldNo = r.old_no != null ? r.old_no : '';
                        var newNo = r.new_no != null ? r.new_no : '';
                        html += '<div class="sf-diff-line ' + cls + '">' +
                            '<span class="sf-diff-no">' + oldNo + '</span>' +
                            '<span class="sf-diff-no">' + newNo + '</span>' +
                            '<span class="sf-diff-sign">' + sign + '</span>' +
                            '<span class="sf-diff-text">' + self.escapeHtml(r.text || '') + '</span>' +
                            '</div>';
                    });
                    html += '</div>';
                } else if (!diff.truncated) {
                    html += '<div class="sf-diff-empty">无内容变更</div>';
                }
                html += '</div>';

                $row.after(html);
                self.scrollToBottom();
            }).fail(function() {
                layer.msg('网络错误，无法获取 diff');
            });
        },

        /**
         * 全部撤销：逐条撤销当前卡片中未撤销的变更（倒序执行，后写入的先撤）
         */
        undoAllFileChanges: function(streamId) {
            var self = this;
            var ids = [];
            this.findMsgEl(streamId).find('.summary-file-row').each(function() {
                var id = $(this).data('change-id');
                var status = $(this).attr('data-status');
                if (id && status !== 'undone') {
                    ids.push(id);
                }
            });
            if (ids.length === 0) {
                layer.msg('没有可撤销的变更');
                return;
            }
            // 倒序串行撤销
            ids.reverse();
            var undoNext = function(index) {
                if (index >= ids.length) {
                    layer.msg('已全部撤销');
                    return;
                }
                $.post('/api/admin/cmspro/aidev/file-changes/' + ids[index] + '/undo', {})
                    .done(function(res) {
                        if (res.code === 0 && res.data) {
                            self.refreshChangeRow(ids[index], res.data.status);
                        }
                    })
                    .always(function() {
                        undoNext(index + 1);
                    });
            };
            undoNext(0);
        },

        /**
         * 全部保存：批量确认当前消息下所有待处理变更
         */
        acceptAllFileChanges: function(streamId, conversationId) {
            var self = this;
            $.post('/api/admin/cmspro/aidev/file-changes/accept-all', { conversation_id: conversationId })
                .done(function(res) {
                    if (res.code === 0) {
                        layer.msg(res.data.message || '已全部保存');
                        // 将所有非撤销行标记为已保存
                        self.findMsgEl(streamId).find('.summary-file-row').each(function() {
                            var $row = $(this);
                            if ($row.attr('data-status') !== 'undone') {
                                $row.attr('data-status', 'accepted');
                                $row.find('.sf-ops').html('');
                                $row.find('.sf-badge').attr('class', 'sf-badge badge-accepted').text('已保存');
                            }
                        });
                    } else {
                        layer.msg(res.message || '操作失败');
                    }
                })
                .fail(function() {
                    layer.msg('网络错误，操作失败');
                });
        },
    });
