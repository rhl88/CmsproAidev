    // ===== ask_user 交互卡片：选项点选（单选互斥/多选切换，向导按当前步骤维护状态） =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-choice', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var callId = String($card.data('call-id'));
        var state = aidev.askUserStates[callId];
        if (!state) { return; }

        var step = state.steps[state.idx];
        var $choice = $(this);
        var label = String($choice.find('.ask-user-choice-label').text());
        var sel = state.selections[state.idx] || { labels: [] };
        var labels = sel.labels || [];

        if (step.multi_select) {
            var pos = labels.indexOf(label);
            if (pos === -1) { labels.push(label); } else { labels.splice(pos, 1); }
        } else {
            labels = [label];
        }
        state.selections[state.idx] = { labels: labels };
        aidev.refreshAskUserCard($card, state);
    });

    // ===== ask_user 交互卡片：text 步骤输入实时记录 =====
    $(document).on('input', '.ask-user-card.interactive .ask-user-textarea', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var state = aidev.askUserStates[String($card.data('call-id'))];
        if (!state) { return; }
        state.selections[state.idx] = { text: $(this).val() };
        // 仅刷新按钮/计数状态，避免重渲染导致输入焦点丢失
        var step = state.steps[state.idx];
        var ready = step.optional || !!$.trim($(this).val());
        $card.find('.ask-user-confirm').prop('disabled', !ready);
        $card.find('.ask-user-selected').text($.trim($(this).val()) ? '已填写' : '');
    });

    // ===== ask_user 交互卡片：上一步 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-prev', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var state = aidev.askUserStates[String($card.data('call-id'))];
        if (!state || state.idx <= 0) { return; }
        state.idx--;
        aidev.refreshAskUserCard($card, state);
    });

    // ===== ask_user 交互卡片：下一步 / 确认选择 → 最后一步汇总锁定 + 自动发送 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-confirm', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        var callId = String($card.data('call-id'));
        var state = aidev.askUserStates[callId];
        if (!state) { return; }

        // 非最后一步：进入下一步
        if (state.idx < state.steps.length - 1) {
            state.idx++;
            aidev.refreshAskUserCard($card, state);
            return;
        }

        // 最后一步：汇总提交
        var cardTitle = $card.find('.ask-user-header-tag').text() || '请选择';
        var text = aidev.buildAskUserSummary(state, cardTitle);

        // 锁定卡片并展示各步骤选择结果
        $card.addClass('locked');
        var summaryHtml = '';
        $.each(state.steps, function(i, s) {
            var sel = state.selections[i] || {};
            var val = '';
            if (s.type === 'text') {
                var t = $.trim(sel.text || '');
                if (t) { val = aidev.escapeHtml(t); }
            } else if ((sel.labels || []).length) {
                val = aidev.escapeHtml(sel.labels.join('、'));
            }
            if (val) {
                summaryHtml += '<div class="ask-user-step-result"><span>' +
                    aidev.escapeHtml(s.header || ('步骤' + (i + 1))) + '</span><strong>' + val + '</strong></div>';
            }
        });
        $card.find('.ask-user-progress, .ask-user-steps, .ask-user-footer, .ask-user-other').remove();
        if (summaryHtml) {
            $card.find('.ask-user-head').after('<div class="ask-user-results">' + summaryHtml + '</div>');
        }
        $card.find('.ask-user-status').html('<i class="fa fa-check-circle text-success"></i> 已选择');

        // 填入回复区并自动发送：后端在 ask_user 后已提前结束本轮流（按钮恢复「发送」），
        // 稍作延迟让用户看清锁定状态；若仍在运行中则保留草稿由用户手动发送
        var input = $('#messageInput');
        var existing = $.trim(input.val());
        input.val((existing ? existing + '\n\n' : '') + text + '\n').trigger('input');
        delete aidev.askUserStates[callId];

        setTimeout(function() {
            if (!aidev.isLoading) {
                aidev.sendMessage();
            }
        }, 300);
    });

    // ===== ask_user 交互卡片：其他（自由输入）→ 聚焦输入框 =====
    $(document).on('click', '.ask-user-card.interactive .ask-user-other', function() {
        var $card = $(this).closest('.ask-user-card');
        if ($card.hasClass('locked')) { return; }
        $('#messageInput')[0].focus();
    });

    // Ctrl+Enter发送，Enter换行；/ 下拉框、@ 引用下拉框导航
    $('#messageInput').on('keydown', function(e) {
        var $dd = $('#slashDropdown');
        var $ref = $('#refDropdown');
        if ($dd.hasClass('show')) {
            if (e.keyCode === 38) { // 上箭头
                e.preventDefault();
                aidev.navigateSlashDropdown('up');
                return;
            }
            if (e.keyCode === 40) { // 下箭头
                e.preventDefault();
                aidev.navigateSlashDropdown('down');
                return;
            }
            if (e.keyCode === 13 && !e.shiftKey) { // Enter 选中
                e.preventDefault();
                aidev.selectSlashItem();
                return;
            }
            if (e.keyCode === 27) { // Escape 关闭
                e.preventDefault();
                aidev.hideSlashDropdown();
                return;
            }
        }
        // @ 引用下拉框显示时，Enter/方向键交给引用逻辑处理
        if ($ref.hasClass('show') && (e.keyCode === 13 || e.keyCode === 38 || e.keyCode === 40 || e.keyCode === 27)) {
            return;
        }
        // Ctrl/Cmd+Enter 发送，Enter 默认换行
        if (e.keyCode === 13 && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            aidev.sendMessage();
        }
    });

    // textarea 自适应高度 + / 触发检测
    $('#messageInput').on('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 160) + 'px';
        aidev.checkSlashTrigger(this);
    });

    // 点击外部关闭 / 下拉框
    $(document).on('mousedown', function(e) {
        var $dd = $('#slashDropdown');
        if ($dd.hasClass('show') && !$(e.target).closest('#slashDropdown').length && !$(e.target).is('#messageInput')) {
            aidev.hideSlashDropdown();
        }
    });

    // 新建项目表单提交
    form.on('submit(createProject)', function(data) {
        aidev.createProject(data.field);
        return false;
    });

    // 编辑项目表单提交
    form.on('submit(editProject)', function(data) {
        aidev.saveEditProject(data.field);
        return false;
    });

    // 代码块展开/折叠（事件委托）
    $('#messageList').on('click', '.btn-toggle', function() {
        var $block = $(this).closest('.code-block');
        var $btn = $(this);
        if ($block.hasClass('collapsed')) {
            $block.removeClass('collapsed');
            $btn.text('收起');
        } else {
            $block.addClass('collapsed');
            $btn.text('展开');
        }
    });

    aidev.init();
