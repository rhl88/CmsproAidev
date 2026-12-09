<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Support\ModelRetryHandler;
use PHPUnit\Framework\TestCase;

class AidevServiceTest extends TestCase
{
    public function test_parse_generated_files_supports_standard_file_blocks(): void
    {
        $service = new AidevService();

        $content = <<<'TEXT'
`app/Apps/CmsproDemo/Controllers/Admin/DemoController.php`
```php
<?php

class DemoController {}
```
TEXT;

        $files = $service->parseGeneratedFiles($content);

        $this->assertCount(1, $files);
        $this->assertSame('app/Apps/CmsproDemo/Controllers/Admin/DemoController.php', $files[0]['path']);
        $this->assertStringContainsString('class DemoController', $files[0]['content']);
    }

    public function test_parse_generated_files_supports_relaxed_path_headers(): void
    {
        $service = new AidevService();

        $content = <<<'TEXT'
文件路径：app/Apps/CmsproDemo/Views/Admin/index.blade.php
```blade
<div>demo</div>
```
TEXT;

        $files = $service->parseGeneratedFiles($content);

        $this->assertCount(1, $files);
        $this->assertSame('app/Apps/CmsproDemo/Views/Admin/index.blade.php', $files[0]['path']);
        $this->assertSame('<div>demo</div>', $files[0]['content']);
    }

    public function test_normalize_generated_file_path_anchors_relative_paths_to_project_root(): void
    {
        $service = new AidevService();

        $projectRoot = 'E:/wwwroot/cmspro/code/app/Apps/CmsproDemo';
        $normalizedPath = $service->normalizeGeneratedFilePath(
            'Controllers/Admin/DemoController.php',
            $projectRoot
        );

        $this->assertSame(
            str_replace('/', DIRECTORY_SEPARATOR, 'E:/wwwroot/cmspro/code/app/Apps/CmsproDemo/Controllers/Admin/DemoController.php'),
            $normalizedPath
        );
    }

    public function test_system_prompt_requires_new_projects_to_output_initial_app_files(): void
    {
        $config = include $this->basePath() . '/app/Apps/CmsproAidev/Config/aidev.php';
        $prompt = $config['system_prompt'] ?? '';

        $this->assertStringContainsString('第一次回复时必须通过 file_write 工具直接创建应用文件', $prompt);
        $this->assertStringContainsString('manifest.json', $prompt);
        $this->assertStringContainsString('ServiceProvider.php', $prompt);
    }

    public function test_index_view_uses_css_fallback_for_user_message_bubble(): void
    {
        $view = $this->getIndexView();

        $this->assertNotFalse($view);
        $this->assertStringContainsString('var(--global-primary-color, #16baaa)', $view);
        $this->assertStringContainsString('background: var(--bg-gray, #f5f7fa);', $view);
    }

    /**
     * 对话头像图标必须在 FA 4.7 中存在（fa-robot 为 FA 5+ 图标，4.7 不渲染导致 AI 头像空白）
     */
    public function test_index_view_avatar_icons_exist_in_fontawesome_47(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 视图中不允许再出现 FA 5+ 专有图标（头像场景）
        $this->assertStringNotContainsString('fa-robot', $view);

        // AI 头像使用 layui-icon-service（客服头像），用户头像 fa-user
        $this->assertStringContainsString("isUser ? 'fa fa-user' : 'layui-icon layui-icon-service'", $view);
        $this->assertStringContainsString('<i class="layui-icon layui-icon-service"></i> AI助手', $view);

        // 双重保险：图标类必须存在于本地 CSS（用户头像 FA 4.7 / AI 头像 layui）
        $css = file_get_contents($this->basePath() . '/public/CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css');
        $this->assertNotFalse($css);
        $this->assertStringContainsString('.fa-user:before', $css);

        $layuiCss = file_get_contents($this->basePath() . '/public/CmsProUi/component/layui/css/layui.css');
        $this->assertNotFalse($layuiCss);
        $this->assertStringContainsString('layui-icon-service', $layuiCss);
    }

    /**
     * 工具结果必须结构化 UI 渲染（formatToolResult），不允许裸 JSON 展示
     */
    public function test_index_view_renders_tool_results_as_structured_ui(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 核心渲染函数存在，覆盖文件读写/命令/目录/搜索/网络五类工具
        $this->assertStringContainsString('formatToolResult: function(name, result)', $view);
        $this->assertStringContainsString('renderFileReadResult', $view);
        $this->assertStringContainsString('renderFileWriteResult', $view);
        $this->assertStringContainsString('renderCommandResult', $view);
        $this->assertStringContainsString('renderListResult', $view);
        $this->assertStringContainsString('renderWebResult', $view);

        // 流式与历史回填两处调用点均接入结构化渲染（不再 JSON.stringify 直出）
        $this->assertSame(
            2,
            substr_count($view, 'self.formatToolResult(') + substr_count($view, 'this.formatToolResult('),
            '流式结果与历史回填两处均需调用 formatToolResult'
        );

        // 终端输出、键值对、代码块、列表的专用样式类
        foreach (['tool-terminal', 'tool-kv', 'tool-code', 'tool-list', 'tool-diff-add', 'tool-diff-del'] as $cls) {
            $this->assertStringContainsString($cls, $view);
        }
    }

    /**
     * file_read 结果必须用 ACE 只读视图语法高亮渲染（复用应用内 ace 资源）
     * 懒初始化：面板展开时才创建实例、收起销毁，避免长会话常驻编辑器实例
     */
    public function test_index_view_renders_file_read_result_with_ace_code_view(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // ACE 资源已引入且结果渲染输出挂载点与原文暂存节点
        $this->assertStringContainsString("asset('apps/cmspro.aidev/ace/ace.js')", $view);
        $this->assertStringContainsString('class="tool-ace"', $view);
        $this->assertStringContainsString('tool-ace-src', $view);

        // ACE 动态加载路径已配置：setMode 需按 basePath 推断 mode-*.js 的加载 URL，
        // 未配置时语法高亮加载失败会中断渲染导致代码不显示
        $this->assertStringContainsString("ace.config.set('basePath'", $view);
        $this->assertStringContainsString("asset('apps/cmspro.aidev/ace/')", $view);

        // 懒初始化/销毁函数存在，且 toggleToolPanel 展开收起时分别接入
        $this->assertStringContainsString('initToolAce: function($panel)', $view);
        $this->assertStringContainsString('destroyToolAce: function($panel)', $view);
        $this->assertStringContainsString('this.initToolAce($panel)', $view);
        $this->assertStringContainsString('this.destroyToolAce($panel)', $view);

        // 行号前缀剥离（原文为「N→」格式），gutter 从首行行号起始；按路径选择语法模式
        $this->assertStringContainsString("match(/^\\s*(\\d+)→(.*)$/)", $view);
        $this->assertStringContainsString("setOption('firstLineNumber'", $view);
        $this->assertStringContainsString('self.getAceMode($host.data(\'path\')', $view);

        // 只读 + ACE 环境缺失时回退纯文本展示
        $this->assertStringContainsString('editor.setReadOnly(true)', $view);
        $this->assertStringContainsString("typeof ace === 'undefined'", $view);

        // 延迟 resize：容器初始高度为 0，onResize 检测到 !height 会直接返回不渲染，
        // 需等浏览器重排（clientHeight 更新）后再触发渲染，与文件编辑弹窗一致
        $this->assertStringContainsString('setTimeout(function() { editor.resize(); }, 50)', $view);
        // 容器最小高度兜底：确保 Renderer 创建时容器高度非 0，onResize 能正常渲染
        $this->assertStringContainsString('.tool-ace { border-radius: 6px; overflow: hidden; border: 1px solid #2f3640; min-height: 160px; }', $view);
    }

    /**
     * 删除会话必须无感处理：本地移除 DOM 项，不整体刷新会话列表与消息区
     */
    public function test_index_view_deletes_session_without_full_reload(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 本地移除函数存在：数组过滤 + fadeOut 动画 + 占位填充
        $this->assertStringContainsString('removeSessionLocally: function(sessionId)', $view);
        $this->assertStringContainsString('$.grep(self.sessions', $view);
        $this->assertStringContainsString('fadeOut(150', $view);

        // 删除当前会话：无缝切换到剩余首个会话（silent 免骨架屏闪烁）；无剩余时渲染欢迎页
        $this->assertStringContainsString('self.selectSession(self.sessions[0].id, true)', $view);
        $this->assertStringContainsString("self.renderWelcome()", $view);

        // 无感加载链路：loadHistory/selectSession 支持 silent 参数，silent 时跳过骨架屏
        $this->assertStringContainsString('loadHistory: function(projectId, silent)', $view);
        $this->assertStringContainsString('selectSession: function(sessionId, silent)', $view);
        $this->assertStringContainsString('this.loadHistory(this.currentProjectId, silent)', $view);
        $this->assertStringContainsString('if (!silent) {', $view);

        // 提取 deleteSession 函数体，断言其中不再触发整体刷新（loadSessions/loadHistory）
        $start = strpos($view, 'deleteSession: function(sessionId)');
        $this->assertNotFalse($start);
        $end = strpos($view, 'removeSessionLocally: function(sessionId)');
        $this->assertNotFalse($end);
        $body = substr($view, $start, $end - $start);
        $this->assertStringNotContainsString('self.loadSessions(', $body, '删除回调不得整体重载会话列表');
        $this->assertStringNotContainsString('self.loadHistory(', $body, '删除回调不得整体重载消息区');
        $this->assertStringContainsString('self.removeSessionLocally(sessionId)', $body);
    }

    /**
     * 工具结果后的静默期必须有反馈：后端发 phase 事件，前端显示状态条并在下个事件到来时移除
     */
    public function test_tool_result_gap_has_phase_feedback(): void
    {
        // 后端：工具轮结束后、下一轮请求前 yield phase 状态事件
        $service = new \ReflectionClass(AidevService::class);
        $source = file_get_contents($service->getFileName());
        $this->assertNotFalse($source);
        $this->assertStringContainsString("'type' => 'phase'", $source, 'chatStream 须在工具轮结束后发送 phase 状态事件');
        $this->assertStringContainsString('正在分析搜索结果', $source, 'search_web 完成后须有针对性状态文案');

        // 前端：phase 事件渲染状态条；thinking/content/tool_call 到来时移除
        $view = $this->getIndexView();
        $this->assertNotFalse($view);
        $this->assertStringContainsString("evt.type === 'phase'", $view, '前端须处理 phase 事件');
        $this->assertStringContainsString('stream-phase', $view, '须有 phase 状态条样式');
        $this->assertStringContainsString('removePhaseBar', $view, 'thinking/content/tool_call 到来时须移除状态条');
    }

    /**
     * 联网搜索自动开启：已配置自动激活；未配置点击弹提示引导配置
     */
    public function test_index_view_web_search_auto_enable_with_config(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 初始化加载搜索配置状态：state 字段 + init 调用 + 查询函数
        $this->assertStringContainsString('searchConfigured: false', $view);
        $this->assertStringContainsString('this.loadSearchConfigured()', $view);
        $this->assertStringContainsString('loadSearchConfigured: function()', $view);
        // 查询已配置搜索设置接口并读取 configured 标志
        $this->assertStringContainsString("'/api/admin/cmspro/aidev/search-settings'", $view);
        $this->assertStringContainsString('res.data.configured', $view);

        // 已配置：自动开启（webSearchMode = true + 按钮高亮）
        $start = strpos($view, 'loadSearchConfigured: function()');
        $this->assertNotFalse($start);
        $end = strpos($view, 'toggleWebSearch: function()');
        $this->assertNotFalse($end);
        $body = substr($view, $start, $end - $start);
        $this->assertStringContainsString('self.webSearchMode = true', $body, '已配置时须自动开启联网搜索');
        $this->assertStringContainsString("$('#webSearchBtn').addClass('active')", $body);

        // 未配置点击开启：弹确认框引导前往搜索设置页，不开启
        $ts = strpos($view, 'toggleWebSearch: function()');
        $this->assertNotFalse($ts);
        $te = strpos($view, 'toggleSmartMode: function()');
        if ($te === false) {
            $te = strpos($view, 'compressContext: function()');
        }
        $tBody = substr($view, $ts, $te - $ts);
        $this->assertStringContainsString('!this.searchConfigured', $tBody, '开启前须校验搜索配置');
        $this->assertStringContainsString('/admin/cmspro/aidev/search', $tBody, '未配置须引导跳转搜索设置页');
    }

    /**
     * 模型选择器分组：自建模型平铺、AI 基座模型默认收起可展开
     */
    public function test_index_view_model_dropdown_groups_base_models(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // loadModels 内按 source 分组
        $start = strpos($view, 'loadModels: function()');
        $this->assertNotFalse($start);
        $end = strpos($view, 'updateModelBtnText: function(');
        $this->assertNotFalse($end);
        $body = substr($view, $start, $end - $start);
        $this->assertStringContainsString("m.source === 'aibase'", $body, '须按 source 区分 AI 基座模型与自建模型');
        $this->assertStringContainsString('AI 基座模型', $body, '须有 AI 基座模型分组标题');
        $this->assertStringContainsString('自建模型', $body, '须有自建模型分组标题');
        // 基座组默认收起：collapsed 初始类
        $this->assertStringContainsString('md-group-body collapsed', $body, 'AI 基座模型组默认收起');

        // 组头展开/收起交互
        $this->assertStringContainsString('toggleBaseGroup', $view, '须有基座组展开/收起交互');
        // 分组样式
        $this->assertStringContainsString('.md-group-header', $view);
        $this->assertStringContainsString('.md-group-body.collapsed', $view);
    }

    /**
     * 空分组不出占位提示：没有自建模型/基座模型就不显示该组
     */
    public function test_index_view_hides_empty_model_groups(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        $start = strpos($view, 'loadModels: function()');
        $end = strpos($view, 'updateModelBtnText: function(');
        $body = substr($view, (int) $start, (int) $end - (int) $start);

        // 旧的「暂无自建模型」占位提示已移除
        $this->assertStringNotContainsString('暂无自建模型，可在「模型管理」中添加', $body);

        // 三组都空时才给一句总提示
        $this->assertStringContainsString(
            'official.length === 0 && local.length === 0 && base.length === 0',
            $body,
            '仅在没有任何模型时给总提示'
        );
        $this->assertStringContainsString('暂无可用模型，可在「模型管理」中添加', $body);

        // 基座分组整块包在 base.length > 0 条件里（无基座模型时不渲染组头与 Auto Mode）
        $this->assertStringContainsString('if (base.length > 0) {', $body);
        $this->assertStringContainsString('if (local.length > 0) {', $body);
    }

    public function test_check_loop_anomaly_detects_repetition(): void
    {
        $service = new AidevService();

        $messages = [
            ['role' => 'user', 'content' => '开始'],
            ['role' => 'assistant', 'content' => '重复内容'],
            ['role' => 'assistant', 'content' => '重复内容'],
            ['role' => 'assistant', 'content' => '重复内容'],
        ];

        $this->assertTrue($this->invokePrivate($service, 'checkLoopAnomaly', [$messages]));
    }

    public function test_check_loop_anomaly_ignores_empty_tool_calls(): void
    {
        $service = new AidevService();

        // 模拟工具调用轮次：assistant 消息 content 为空，仅含 tool_calls
        $messages = [
            ['role' => 'user', 'content' => '开始'],
            ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'call_1']]],
            ['role' => 'tool', 'content' => '工具结果1'],
            ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'call_2']]],
            ['role' => 'tool', 'content' => '工具结果2'],
            ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'call_3']]],
            ['role' => 'tool', 'content' => '工具结果3'],
            ['role' => 'assistant', 'content' => '最终回答'],
        ];

        $this->assertFalse($this->invokePrivate($service, 'checkLoopAnomaly', [$messages]));
    }

    public function test_check_loop_anomaly_normal(): void
    {
        $service = new AidevService();

        $messages = [
            ['role' => 'user', 'content' => '你好'],
            ['role' => 'assistant', 'content' => '第一轮回答'],
            ['role' => 'user', 'content' => '继续'],
            ['role' => 'assistant', 'content' => '第二轮回答'],
        ];

        $this->assertFalse($this->invokePrivate($service, 'checkLoopAnomaly', [$messages]));
    }

    public function test_inject_cache_control(): void
    {
        $service = new AidevService();

        $messages = [
            ['role' => 'system', 'content' => '系统提示'],
            ['role' => 'user', 'content' => '问题一'],
            ['role' => 'assistant', 'content' => '回答一'],
            ['role' => 'user', 'content' => '问题二'],
        ];

        $result = $this->invokePrivate($service, 'injectCacheControl', [$messages]);

        $this->assertSame(['type' => 'ephemeral'], $result[0]['cache_control']);
        $this->assertSame(['type' => 'ephemeral'], $result[3]['cache_control']);
        $this->assertArrayNotHasKey('cache_control', $result[1]);
        $this->assertArrayNotHasKey('cache_control', $result[2]);
    }

    private function invokePrivate(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        return $reflection->invokeArgs($object, $args);
    }

    /**
     * Auto Mode 模型不可用判定：429/402/503 触发自动切换，其余错误不切换
     */
    public function test_is_model_unavailable_error_detects_switchable_errors(): void
    {
        $service = new AidevService();

        $make = function (int $status, string $body = '') {
            $request = new \GuzzleHttp\Psr7\Request('POST', 'https://api.test/v1/chat/completions');
            $response = new \GuzzleHttp\Psr7\Response($status, [], $body);
            return new \GuzzleHttp\Exception\RequestException($status . ' error', $request, $response);
        };

        // 429（额度耗尽/限流）→ 切换
        $this->assertTrue($this->invokePrivate($service, 'isModelUnavailableError', [
            $make(429, '{"error":{"message":"Daily free limit reached"}}'),
        ]));
        // 402（需付费）→ 切换
        $this->assertTrue($this->invokePrivate($service, 'isModelUnavailableError', [$make(402)]));
        // 503（服务过载）→ 切换
        $this->assertTrue($this->invokePrivate($service, 'isModelUnavailableError', [$make(503)]));
        // 404（模型不存在）→ 不切换（配置问题，换模型应显式处理）
        $this->assertFalse($this->invokePrivate($service, 'isModelUnavailableError', [$make(404)]));
        // 500（服务内部错误）→ 不切换
        $this->assertFalse($this->invokePrivate($service, 'isModelUnavailableError', [$make(500)]));
    }

    /**
     * chatStream 须支持 Auto Mode：modelId=0 加载候选列表，连接失败时换模型重试并推送 model_switched 事件
     */
    public function test_chat_stream_supports_auto_mode_model_switch(): void
    {
        $service = new \ReflectionClass(AidevService::class);
        $source = file_get_contents($service->getFileName());
        $this->assertNotFalse($source);

        // 候选加载：modelId=0 进入 auto 模式，加载全部启用模型（默认优先）
        $this->assertStringContainsString('loadAutoModelCandidates', $source, '须有 Auto Mode 候选模型加载方法');
        $this->assertStringContainsString('orderByDesc(\'is_default\')', $source, '候选须默认模型优先');

        // 切换事件与重试循环
        $this->assertStringContainsString("'type' => 'model_switched'", $source, '切换模型时须推送 model_switched 事件');
        $this->assertStringContainsString('isModelUnavailableError', $source, '须按不可用错误类型判定是否切换');
    }

    /**
     * 前端 Auto Mode：内置组第一位渲染、model_id=0 透传、model_switched 提示
     */
    public function test_index_view_renders_auto_mode_item(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 基座组第一位渲染 Auto Mode（data-id=0）
        $start = strpos($view, 'loadModels: function()');
        $this->assertNotFalse($start);
        $end = strpos($view, 'updateModelBtnText: function(');
        $body = substr($view, $start, $end - $start);
        $this->assertStringContainsString('Auto Mode', $body, '须渲染 Auto Mode 选项');
        $autoPos = strpos($body, 'data-id="0"');
        $baseBodyPos = strpos($body, 'baseGroupBody');
        $this->assertNotFalse($autoPos, 'Auto Mode 项 data-id 须为 0');
        $this->assertGreaterThan($baseBodyPos, $autoPos, 'Auto Mode 须位于 AI 基座模型组内第一位');

        // model_id 透传不能吞掉 0（|| null 会把 0 变 null）
        $this->assertStringContainsString('self.currentModelId !== null ? self.currentModelId : null', $view);

        // model_switched 事件：渲染切换提示 + 记录实际应答模型
        $this->assertStringContainsString("evt.type === 'model_switched'", $view);
        $this->assertStringContainsString('autoActiveModelName', $view);

        // getCurrentModelName：auto 模式显示实际应答模型
        $this->assertStringContainsString('Auto Mode', $view);
    }

    /**
     * 构造带响应体的 429 RequestException（模拟免费渠道限流响应）
     */
    private function makeRateLimitException(string $body, array $headers = []): \GuzzleHttp\Exception\RequestException
    {
        $request = new \GuzzleHttp\Psr7\Request('POST', 'https://api.test/v1/chat/completions');
        $response = new \GuzzleHttp\Psr7\Response(429, $headers, $body);
        return new \GuzzleHttp\Exception\RequestException('429 Too Many Requests', $request, $response);
    }

    public function test_parse_rate_limit_detail_detects_daily_quota_exhausted_from_body(): void
    {
        $service = new ModelRetryHandler();

        $e = $this->makeRateLimitException(
            '{"error":{"code":"INFERENCE_CAP_ERROR","message":"Error 429: Daily free limit reached on model deepseek-v4-flash"}}'
        );
        $detail = $this->invokePrivate($service, 'parseRateLimitDetail', [$e]);

        $this->assertSame('unretryable', $detail['type']);
        $this->assertNotSame('', $detail['wait_hint']);
    }

    public function test_parse_rate_limit_detail_detects_hours_retry_hint_as_unretryable(): void
    {
        $service = new ModelRetryHandler();

        $e = $this->makeRateLimitException(
            '{"error":{"message":"Error 429: Try again in 22h 30m"}}'
        );
        $detail = $this->invokePrivate($service, 'parseRateLimitDetail', [$e]);

        $this->assertSame('unretryable', $detail['type']);
        $this->assertStringContainsString('22', $detail['wait_hint']);
    }

    public function test_parse_rate_limit_detail_takes_short_seconds_hint_as_retryable(): void
    {
        $service = new ModelRetryHandler();

        $e = $this->makeRateLimitException('{"error":{"message":"Rate limit hit. Try again in 20s"}}');
        $detail = $this->invokePrivate($service, 'parseRateLimitDetail', [$e]);

        $this->assertSame('retryable', $detail['type']);
    }

    public function test_parse_rate_limit_detail_defaults_to_retryable(): void
    {
        $service = new ModelRetryHandler();

        // 无响应体（连接类异常 message 含 429 关键词）
        $e = new \RuntimeException('Client error: 429 Too Many Requests');
        $detail = $this->invokePrivate($service, 'parseRateLimitDetail', [$e]);

        $this->assertSame('retryable', $detail['type']);
    }

    public function test_should_retry_on_rate_limit_rejects_quota_exhausted(): void
    {
        $service = new ModelRetryHandler();

        $exhausted = $this->makeRateLimitException('{"error":{"message":"Daily free limit reached"}}');
        $temporary = $this->makeRateLimitException('');

        $this->assertFalse($this->invokePrivate($service, 'shouldRetryOnRateLimit', [$exhausted]));
        $this->assertTrue($this->invokePrivate($service, 'shouldRetryOnRateLimit', [$temporary]));
    }

    public function test_resolve_retry_delay_prefers_retry_after_header(): void
    {
        $service = new ModelRetryHandler();

        $e = $this->makeRateLimitException('', ['Retry-After' => '7']);
        $delay = $this->invokePrivate($service, 'resolveRetryDelay', [$e, 1]);

        $this->assertSame(7, $delay);
    }

    public function test_resolve_retry_delay_applies_jitter_within_bounds(): void
    {
        $service = new ModelRetryHandler();

        // 无 Retry-After：attempt=2 基础退避 4s，jitter 幅度 [0, 2]s
        $e = $this->makeRateLimitException('');
        for ($i = 0; $i < 20; $i++) {
            $delay = $this->invokePrivate($service, 'resolveRetryDelay', [$e, 2]);
            $this->assertGreaterThanOrEqual(4, $delay);
            $this->assertLessThanOrEqual(6, $delay);
        }
    }

    public function test_format_error_message_distinguishes_quota_exhausted(): void
    {
        $service = new ModelRetryHandler();

        $exhausted = $this->makeRateLimitException(
            '{"error":{"message":"Error 429: Try again in 22h 30m"}}'
        );
        $message = $this->invokePrivate($service, 'formatErrorMessage', [$exhausted]);
        $this->assertStringContainsString('建议更换模型', $message);
        $this->assertStringNotContainsString('请稍后重试', $message);

        $temporary = $this->makeRateLimitException('');
        $message = $this->invokePrivate($service, 'formatErrorMessage', [$temporary]);
        $this->assertSame('API请求频率超限，请稍后重试', $message);
    }

    public function test_models_view_and_api_include_trae_style_model_params(): void
    {
        $view = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Views/Admin/models.blade.php');
        $this->assertNotFalse($view);
        // 模型表单包含 TRAE 式模型参数字段
        foreach (['top_p', 'context_length', 'tool_rounds_limit', 'rpm_limit', 'timeout_seconds', 'max_retries'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $view);
        }

        $controller = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Controllers/Admin/Api/ModelApiController.php');
        $this->assertNotFalse($controller);
        // store/update 接口对新字段的校验规则
        foreach (['top_p', 'context_length', 'tool_rounds_limit', 'rpm_limit', 'timeout_seconds', 'max_retries'] as $field) {
            $this->assertStringContainsString("'" . $field . "' =>", $controller);
        }
    }

    public function test_format_error_message_recognizes_stream_read_timeout(): void
    {
        $service = new ModelRetryHandler();

        // Guzzle 流读取被中断的典型报错应映射为超时提示，而非原始错误透出
        $e = new \RuntimeException('Unable to read from stream');
        $message = $this->invokePrivate($service, 'formatErrorMessage', [$e]);
        $this->assertSame('AI请求超时，请稍后重试', $message);

        $e = new \RuntimeException('cURL error 28: Operation timed out');
        $message = $this->invokePrivate($service, 'formatErrorMessage', [$e]);
        $this->assertSame('AI请求超时，请稍后重试', $message);
    }

    public function test_stream_client_uses_read_timeout_semantics(): void
    {
        // 优化点 6 拆分：流式客户端构建随 requestStreamWithRetry 迁至 ModelRetryHandler
        $source = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Support/ModelRetryHandler.php');
        $this->assertNotFalse($source);

        // 流式客户端：总时长不限 + 连接超时 + 读空闲超时（对齐 OpenAI SDK 读超时语义）
        $this->assertStringContainsString("'timeout' => 0", $source);
        $this->assertStringContainsString("'connect_timeout' => 15", $source);
        $this->assertStringContainsString("'read_timeout' => \$readTimeout", $source);
    }

    public function test_stream_events_are_forwarded_realtime(): void
    {
        $source = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Services/AidevService.php');
        $this->assertNotFalse($source);

        // processStreamRound 为 Generator：SSE 事件边读边 yield（思考/正文实时下发前端）
        $this->assertStringContainsString(
            'private function processStreamRound(array $config, array $payload): \Generator',
            $source
        );

        // chatStream 实时转发：逐事件透传，不得回退为整轮收集后批量下发
        $this->assertStringContainsString('foreach ($stream as $event)', $source);
        $this->assertStringNotContainsString('sse_events', $source);

        // 轮次异常错误事件延后到换模判定后下发（Auto Mode 换模轮次的旧错误不透出）
        $this->assertStringContainsString("'error_event' => \$errorEvent", $source);
    }

    public function test_stream_finishes_without_full_history_reload(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);
        $controller = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Controllers/Admin/Api/AidevApiController.php');
        $this->assertNotFalse($controller);

        // 后端落库后推送 saved 事件（携带消息 id 与统计）
        $this->assertStringContainsString("'type' => 'saved'", $controller);
        $this->assertStringContainsString("'conversation_id' => \$assistantConversation->id", $controller);

        // 前端：saved 事件原位打 data-msg-id 并补完整操作栏
        $this->assertStringContainsString("evt.type === 'saved'", $view);
        $this->assertStringContainsString('$msg.attr(\'data-msg-id\', evt.conversation_id)', $view);

        // 流结束后不再全量 loadHistory（骨架屏 + 整屏重建导致闪烁）
        $start = strpos($view, 'finalizeStream: function(');
        $this->assertNotFalse($start);
        $end = strpos($view, 'showStreamError: function(');
        $this->assertNotFalse($end);
        $finalizeBody = substr($view, $start, $end - $start);
        $this->assertStringNotContainsString('loadHistory', $finalizeBody);
    }

    public function test_thinking_keeps_placeholder_until_content_arrives(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // thinking 事件：尚无正文输出时正文区保持「思考中」提示（思考节点默认收起，避免界面无反馈）
        $this->assertStringContainsString("if (fullContent === '') {", $view);
        $this->assertStringContainsString("html('<span class=\"loading-hint\">思考中<span class=\"loading-dots\"></span></span>')", $view);

        // 不再出现「时间线出现后清掉占位」的旧逻辑
        $this->assertStringNotContainsString('时间线出现后，若正文区只有占位，清掉占位', $view);
    }

    public function test_timeout_error_renders_retry_with_countdown(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 超时/网络失败错误：右侧渲染重试按钮（倒计时 6 秒，点击立即发起）
        $this->assertStringContainsString('/AI请求超时|网络连接失败/.test(String(message))', $view);
        $this->assertStringContainsString('renderRetryActions', $view);
        $this->assertStringContainsString('重试(6s)', $view);

        // 重试语义按是否有输出区分：已输出 → 发送「继续」续写；无输出 → 移除空气泡重发原始消息
        $this->assertStringContainsString("self.sendMessage('继续');", $view);
        $this->assertStringContainsString('self.sendMessage(self.lastSentMessage', $view);

        // sendMessage 暂存原始消息供重试；error 分支传入本轮输出标志
        $this->assertStringContainsString('self.lastSentMessage = message;', $view);
        $this->assertStringContainsString("fullContent !== '' || fullThinking !== ''", $view);
    }

    public function test_finalize_summary_failure_degrades_gently(): void
    {
        $service = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Services/AidevService.php');
        $this->assertNotFalse($service);
        $controller = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Controllers/Admin/Api/AidevApiController.php');
        $this->assertNotFalse($controller);
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 软收尾总结失败：降级 finalize_error 温和提示（主体内容已完整，不弹红条+重试）
        $this->assertStringContainsString("'type' => 'finalize_error'", $service);
        $this->assertStringContainsString('finalize_error', $controller);
        $this->assertStringContainsString("evt.type === 'finalize_error'", $view);
        $this->assertStringContainsString('stream-finalize-error', $view);

        // 流内 error 记入 error_event 统一交调用方决定（不再实时 yield）
        $this->assertStringContainsString('// 流内 error 记入 error_event 统一交调用方决定', $service);
    }

    public function test_thinking_body_has_collapse_footer(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 思考内容展开后右下角「收起」按钮：流式与历史回填两处节点均带 tl-collapse
        $this->assertEquals(2, substr_count($view, 'tl-collapse" onclick="aidev.toggleThinkingNode(this)"'));
        $this->assertStringContainsString('.tl-thinking .tl-collapse { text-align: right;', $view);
    }

    public function test_tool_args_rendered_as_friendly_description(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 工具参数一句话自然语言（list_directory → 打开文件夹），流式与历史回填两处均接入
        $this->assertStringContainsString('formatToolArgsDesc: function(name, args)', $view);
        $this->assertStringContainsString("'打开文件夹 ' + p('path')", $view);
        $this->assertEquals(2, substr_count($view, 'self.formatToolArgsDesc('));

        // 无法生成友好描述（未知工具/缺关键字段）时回退 JSON 展示
        $this->assertStringContainsString("? '<div class=\"tool-args-line\">'", $view);
        $this->assertStringContainsString('.tool-args-line { color: #57606f;', $view);
    }

    public function test_delete_conversation_removes_dom_without_reload(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);

        // 删除消息：按后端 deleted_ids 淡出移除 DOM，不重新加载会话历史
        $start = strpos($view, 'deleteConversation: function(id, event)');
        $this->assertNotFalse($start);
        $body = substr($view, $start, 2200);
        $this->assertStringContainsString('res.data.deleted_ids', $body);
        $this->assertStringContainsString('fadeOut(150', $body);
        $this->assertStringContainsString('self.updateContextProgress()', $body);

        // deleteConversation 函数体内不得再调用 loadHistory（无感删除）
        $this->assertStringNotContainsString('loadHistory(', $body);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * 读取拆分后的 index.blade.php 并就地展开应用内 partial（@include cmspro.aidev::Admin._xxx），
     * 返回与拆分前等价的完整视图源码，供 JS 片段断言使用。
     */
    private function getIndexView(): string
    {
        $base = $this->basePath() . '/app/Apps/CmsproAidev/Views/Admin/';
        $view = file_get_contents($base . 'index.blade.php');
        $this->assertNotFalse($view);

        return preg_replace_callback(
            "/@include\('cmspro\.aidev::Admin\._partials\.([^']+)'\)/",
            function (array $m) use ($base): string {
                $partial = file_get_contents($base . '_partials/' . $m[1] . '.blade.php');
                return $partial === false ? '' : $partial;
            },
            $view
        );
    }
}
