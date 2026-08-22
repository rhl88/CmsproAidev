    window.aidev = Object.assign(window.aidev, {

        /**
         * 工具执行完成后生成友好标题（如"已创建 Post.php"）
         * 依据 tool_result 事件的 result（含 path/backup/count 等字段）
         */
        formatToolDoneLabel: function(evt) {
            if (!evt.success) {
                return '执行失败';
            }
            var result = evt.result || {};
            var name = evt.name || '';
            var path = String(result.path || '').split(/[\/\\]/).pop();
            switch (name) {
                case 'file_read':
                    return '已读取 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'file_write':
                    return (result.backup ? '已修改 <strong>' : '已创建 <strong>') + this.escapeHtml(path) + '</strong>';
                case 'edit_file':
                    return '已编辑 <strong>' + this.escapeHtml(path) + '</strong>' +
                        (result.occurrences > 1 ? '（' + result.occurrences + ' 处）' : '');
                case 'file_delete':
                    // 批量删除：汇总展示删除/失败数；单文件：展示文件名
                    if (result.deleted_count != null) {
                        return '已删除 <strong>' + result.deleted_count + '</strong> 个文件' +
                            (result.failed_count > 0 ? '（失败 ' + result.failed_count + ' 个）' : '');
                    }
                    return '已删除 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'get_diagnostics':
                    return result.ok ? '语法检查通过' :
                        ('发现语法错误' + (result.error_line ? '（第 ' + this.escapeHtml(String(result.error_line)) + ' 行）' : ''));
                case 'file_search':
                case 'code_search':
                case 'list_directory':
                    var count = result.count != null ? result.count : (result.results ? result.results.length : 0);
                    return '找到 ' + count + ' 条结果';
                case 'db_query':
                    return '查询到 ' + (result.row_count != null ? result.row_count : '若干') + ' 行';
                case 'run_command':
                    return '命令执行完成';
                case 'parse_file':
                    return '已解析 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'php_sandbox':
                    return '沙盒执行完成';
                case 'http_request':
                    return '请求完成' + (result.status_code ? '（HTTP ' + this.escapeHtml(String(result.status_code)) + '）' : '');
                case 'search_web':
                    var n = result.results ? result.results.length : 0;
                    return '已搜索 <strong>' + this.escapeHtml(String(result.query || '')) + '</strong>，获得 ' + n + ' 条结果';
                case 'generate_image':
                    return '已生成图片 <strong>' + this.escapeHtml(path) + '</strong>';
                case 'fetch_page':
                    return '已抓取页面' + (result.title ? '：<strong>' + this.escapeHtml(result.title) + '</strong>' : '') +
                        (result.status_code ? '（HTTP ' + this.escapeHtml(String(result.status_code)) + '）' : '');
                case 'Task':
                    return '子任务完成';
                default:
                    return '已完成';
            }
        },

        /**
         * 工具结果结构化渲染入口：按工具类型分发专用渲染器
         * 替代原先的裸 JSON.stringify 展示，渲染失败自动回退通用渲染
         */
        formatToolResult: function(name, result) {
            result = result || {};
            try {
                switch (name) {
                    case 'file_read':
                        return this.renderFileReadResult(result);
                    case 'file_write':
                    case 'edit_file':
                        return this.renderFileWriteResult(result);
                    case 'run_command':
                        return this.renderCommandResult(result);
                    case 'list_directory':
                    case 'file_search':
                    case 'code_search':
                        return this.renderListResult(name, result);
                    case 'search_web':
                    case 'http_request':
                    case 'fetch_page':
                        return this.renderWebResult(name, result);
                    default:
                        return this.renderGenericResult(result);
                }
            } catch (e) {
                return this.renderGenericResult(result);
            }
        },

        /** 文件读取结果：元信息条 + ACE 语法高亮代码视图（面板展开时懒初始化） */
        renderFileReadResult: function(result) {
            var html = '<div class="tool-kv">';
            if (result.start_line != null && result.end_line != null) {
                html += '<span class="kv-item"><span class="kv-k">行</span><span class="kv-v">' +
                    this.escapeHtml(String(result.start_line)) + '-' + this.escapeHtml(String(result.end_line)) +
                    (result.total_lines != null ? ' / ' + this.escapeHtml(String(result.total_lines)) : '') + '</span></span>';
            }
            if (result.size != null) {
                html += '<span class="kv-item"><span class="kv-k">大小</span><span class="kv-v">' + this.escapeHtml(this.formatBytes(Number(result.size))) + '</span></span>';
            }
            if (result.has_more) {
                html += '<span class="kv-item"><span class="kv-v" style="color:#fa8c16">还有更多内容，需分段读取</span></span>';
            }
            html += '</div>';
            var content = String(result.content || '');
            if (content.length > 20000) {
                content = content.substring(0, 20000) + '\n... (内容过长已截断，请分段读取)';
            }
            // ACE 挂载点 + 原文暂存节点：工具面板默认折叠，展开时才创建 ACE 实例（收起销毁），
            // 避免长会话大量 file_read 卡片常驻编辑器实例拖垮页面
            html += '<div class="tool-ace-wrap">' +
                '<div class="tool-ace"' +
                (result.path ? ' data-path="' + this.escapeAttr(String(result.path)) + '"' : '') +
                (result.start_line != null ? ' data-first-line="' + this.escapeAttr(String(result.start_line)) + '"' : '') +
                '></div>' +
                '<div class="tool-ace-src" style="display:none">' + this.escapeHtml(content) + '</div>' +
                '</div>';
            return html;
        },

        /** 文件写入/编辑结果：路径 + 大小 + 增删行统计（红绿着色） */
        renderFileWriteResult: function(result) {
            var html = '<div class="tool-kv">';
            html += '<span class="kv-item"><span class="kv-k">文件</span><span class="kv-v">' + this.escapeHtml(String(result.path || '')) + '</span></span>';
            if (result.size != null) {
                html += '<span class="kv-item"><span class="kv-k">大小</span><span class="kv-v">' + this.escapeHtml(this.formatBytes(Number(result.size))) + '</span></span>';
            }
            if (result.occurrences != null && result.occurrences > 1) {
                html += '<span class="kv-item"><span class="kv-k">替换</span><span class="kv-v">' + this.escapeHtml(String(result.occurrences)) + ' 处</span></span>';
            }
            html += '</div>';
            var add = Number(result.lines_added || 0), del = Number(result.lines_deleted || 0);
            if (add > 0 || del > 0) {
                html += '<div class="tool-kv" style="margin-top:4px">' +
                    (add > 0 ? '<span class="kv-item"><span class="tool-diff-add">+' + add + ' 行</span></span>' : '') +
                    (del > 0 ? '<span class="kv-item"><span class="tool-diff-del">-' + del + ' 行</span></span>' : '') +
                    '</div>';
            }
            return html;
        },

        /** 命令执行结果：退出码 + 终端风格输出 */
        renderCommandResult: function(result) {
            var html = '<div class="tool-kv">';
            html += '<span class="kv-item"><span class="kv-k">命令</span><span class="kv-v">' + this.escapeHtml(String(result.command || '')) + '</span></span>';
            if (result.exit_code != null) {
                html += '<span class="kv-item"><span class="kv-k">退出码</span><span class="kv-v' + (Number(result.exit_code) === 0 ? ' tool-diff-add' : ' tool-diff-del') + '">' +
                    this.escapeHtml(String(result.exit_code)) + '</span></span>';
            }
            html += '</div>';
            var output = String(result.output || '').trim();
            if (output === '') {
                output = '(无输出)';
            }
            if (output.length > 20000) {
                output = output.substring(0, 20000) + '\n... (输出过长已截断)';
            }
            html += '<pre class="tool-terminal">' + this.escapeHtml(output) + '</pre>';
            return html;
        },

        /** 目录/文件/代码搜索结果：统一列表（图标 + 名称 + 子信息 + 大小） */
        renderListResult: function(name, result) {
            var items = result.results || [];
            if (items.length === 0) {
                return '<div class="tool-plain">未找到匹配结果</div>';
            }
            var isCodeSearch = name === 'code_search';
            var html = '<div class="tool-list">';
            for (var i = 0; i < items.length; i++) {
                var it = items[i] || {};
                var isDir = !!it.is_dir;
                var icon = isCodeSearch ? 'fa-file-code-o' : (isDir ? 'fa-folder-o' : 'fa-file-o');
                var displayName = isCodeSearch ? String(it.path || '') : String(it.name || it.path || '');
                var sub = '';
                if (isCodeSearch) {
                    sub = (it.line_number != null ? '第 ' + it.line_number + ' 行' : '') +
                        (it.line_content ? '：' + it.line_content : '');
                } else if (!isDir) {
                    sub = String(it.path || '');
                }
                html += '<div class="tool-list-item' + (isDir ? ' is-dir' : '') + '">' +
                    '<i class="fa ' + icon + '"></i>' +
                    '<span class="tool-list-name">' + this.escapeHtml(displayName) + '</span>' +
                    (sub ? '<span class="tool-list-sub">' + this.escapeHtml(sub.substring(0, 120)) + '</span>' : '') +
                    (it.size != null ? '<span class="tool-list-size">' + this.escapeHtml(this.formatBytes(Number(it.size))) + '</span>' : '') +
                    '</div>';
            }
            html += '</div>';
            return html;
        },

        /** 联网搜索/HTTP/页面抓取结果：结果卡片（标题 + 链接 + 摘要） */
        renderWebResult: function(name, result) {
            // HTTP 请求与页面抓取：单页面结果，展示 URL 与内容摘要
            var items = result.results || null;
            if (!items && (name === 'http_request' || name === 'fetch_page')) {
                var url = String(result.url || '');
                var body = String(result.body || result.content || '');
                var html = '<div class="tool-kv">' +
                    '<span class="kv-item"><span class="kv-k">URL</span><span class="kv-v">' + this.escapeHtml(url) + '</span></span>' +
                    (result.status_code != null ? '<span class="kv-item"><span class="kv-k">状态</span><span class="kv-v">HTTP ' + this.escapeHtml(String(result.status_code)) + '</span></span>' : '') +
                    '</div>';
                if (body !== '') {
                    if (body.length > 5000) {
                        body = body.substring(0, 5000) + '\n... (内容过长已截断)';
                    }
                    html += '<pre class="tool-code">' + this.escapeHtml(body) + '</pre>';
                }
                return html;
            }
            // 联网搜索：结果条目列表
            if (!items || items.length === 0) {
                return '<div class="tool-plain">未获得搜索结果</div>';
            }
            var out = '';
            for (var i = 0; i < items.length; i++) {
                var r = items[i] || {};
                out += '<div class="tool-web-item">' +
                    '<div class="tool-web-title"><i class="fa fa-link"></i>' + this.escapeHtml(String(r.title || '(无标题)')) + '</div>' +
                    (r.url ? '<div class="tool-web-url">' + this.escapeHtml(String(r.url)) + '</div>' : '') +
                    (r.snippet || r.content ? '<div class="tool-web-snippet">' + this.escapeHtml(String(r.snippet || r.content).substring(0, 300)) + '</div>' : '') +
                    '</div>';
            }
            return out;
        },

        /** 通用结果渲染：键值对展示，非标量值回退 JSON 代码块 */
        renderGenericResult: function(result) {
            var scalarKeys = [], jsonParts = [];
            for (var k in result) {
                if (!result.hasOwnProperty(k) || k === 'success') {
                    continue;
                }
                var v = result[k];
                if (v === null || v === undefined) {
                    continue;
                }
                if (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean') {
                    scalarKeys.push('<span class="kv-item"><span class="kv-k">' + this.escapeHtml(k) + '</span><span class="kv-v">' +
                        this.escapeHtml(String(v).substring(0, 200)) + '</span></span>');
                } else {
                    try {
                        var json = JSON.stringify(v, null, 2);
                        if (json.length > 2000) {
                            json = json.substring(0, 2000) + '\n... (已截断)';
                        }
                        jsonParts.push('<div><strong style="color:#86909c">' + this.escapeHtml(k) + '：</strong></div><pre class="tool-code">' + this.escapeHtml(json) + '</pre>');
                    } catch (e) { /* 忽略序列化失败 */ }
                }
            }
            var html = '';
            if (scalarKeys.length > 0) {
                html += '<div class="tool-kv">' + scalarKeys.join('') + '</div>';
            }
            html += jsonParts.join('');
            if (html === '') {
                html = '<div class="tool-plain">执行成功</div>';
            }
            return html;
        },

        /** 字节数人性化展示（B/KB/MB） */
        formatBytes: function(bytes) {
            if (!isFinite(bytes) || bytes < 0) {
                return '0 B';
            }
            if (bytes < 1024) {
                return bytes + ' B';
            }
            if (bytes < 1024 * 1024) {
                return (bytes / 1024).toFixed(1) + ' KB';
            }
            return (bytes / 1024 / 1024).toFixed(1) + ' MB';
        },

        /**
         * 按流式 ID 或消息 ID 查找消息容器元素
         * 流式消息用 id 属性，历史消息（loadHistory 渲染）用 data-msg-id 属性
         */
        findMsgEl: function(streamId) {
            var $msg = $('#' + streamId);
            if (!$msg.length) {
                $msg = $('#messageList .message[data-msg-id="' + streamId + '"]');
            }
            return $msg;
        },

    });
