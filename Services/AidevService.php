<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Agent;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\Project;
use App\Apps\CmsproAidev\Models\Rule;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Support\BaseAiBridge;
use App\Apps\CmsproAidev\Support\TokenplanBridge;
use App\Models\ConfigItem;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Apps\CmsproAidev\Support\ModelRetryHandler;

class AidevService
{
    protected array $config = [];

    /**
     * 限流重试处理器（优化点 6 拆分：请求发送/重试策略/错误文案）
     */
    private ModelRetryHandler $retry;

    /** AI 基座桥接（source=aibase 的模型统一经此转发） */
    private BaseAiBridge $baseBridge;

    public function __construct()
    {
        // 不在构造函数中加载配置，改为懒加载
        $this->retry = app(ModelRetryHandler::class);
        $this->baseBridge = app(BaseAiBridge::class);
    }

    protected function getConfigData(): array
    {
        if (empty($this->config)) {
            $this->loadConfig();
        }
        return $this->config;
    }

    public function refreshConfig(): void
    {
        $this->config = [];
    }

    protected function loadConfig(): void
    {
        $apiKey = $this->getConfig('ai_api_key', '');
        // 尝试解密 API Key
        if (!empty($apiKey)) {
            try {
                $apiKey = \Illuminate\Support\Facades\Crypt::decryptString($apiKey);
            } catch (\Throwable $e) {
                // 兼容未加密的旧数据
            }
        }

        $this->config = [
            'provider' => $this->getConfig('ai_provider', 'openai'),
            'api_key' => $apiKey,
            'api_base' => $this->getConfig('ai_api_base', ''),
            'model' => $this->getConfig('ai_model', 'gpt-4o'),
            'max_tokens' => (int) $this->getConfig('ai_max_tokens', 4000),
            'temperature' => (float) $this->getConfig('ai_temperature', 0.7),
            'system_prompt' => $this->getConfig('ai_system_prompt', ''),
        ];
    }

    protected function getConfig(string $key, string $default = ''): string
    {
        try {
            $item = ConfigItem::where('code', 'app_cmspro_aidev_' . $key)->first();
            return $item ? $item->value : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function isConfigured(): bool
    {
        // 全局密钥已配置
        if (!empty($this->getConfigData()['api_key'])) {
            return true;
        }

        // models 表中存在任一启用模型即视为已配置：
        // - AI基座来源无需在本应用配置密钥（密钥在基座里管理）
        // - 自建模型需配置了密钥
        try {
            return \App\Apps\CmsproAidev\Models\ModelConfig::query()
                ->where('status', 1)
                ->where(function ($q) {
                    $q->where('source', ModelConfig::SOURCE_AIBASE)
                        ->orWhere(fn ($q2) => $q2->whereNotNull('api_key')->where('api_key', '!=', ''));
                })
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** 当前会话激活的智能体（null=通用助手，全量工具与基础提示词） */
    protected ?Agent $activeAgent = null;

    /**
     * 设置当前会话激活的智能体（chatStream 前调用，影响系统提示词与工具集）
     */
    public function setActiveAgent(?Agent $agent): void
    {
        $this->activeAgent = $agent;
    }

    /**
     * 获取经智能体工具集过滤后的工具定义
     * 智能体 tools_json 为空/null 时返回全量；否则仅保留白名单内的工具
     */
    protected function getFilteredToolDefinitions(): array
    {
        $tools = app(ToolService::class)->getToolDefinitions();
        if ($this->activeAgent === null) {
            return $tools;
        }
        $visible = $this->activeAgent->visibleTools();
        if ($visible === null) {
            return $tools;
        }
        return array_values(array_filter($tools, function ($tool) use ($visible) {
            return in_array($tool['function']['name'] ?? '', $visible, true);
        }));
    }
    public function getSystemPrompt(string $projectContext = '', array $activeSkillNames = []): string
    {
        $activeSkillNames = array_map('strtolower', $activeSkillNames);
        // 使用 ServiceProvider 注册的配置命名空间，避免每次 include 文件
        $systemPrompt = (string) config('apps.cmspro.aidev.system_prompt', '');

        // 注入动态「当前开发环境」段（替换 aidev.php 中的占位符 {{ENV_SNAPSHOT}}）
        $systemPrompt = str_replace('{{ENV_SNAPSHOT}}', $this->buildEnvSnapshot(), $systemPrompt);

        // 追加启用的规则
        $rules = Rule::where('enabled', 1)
            ->orderBy('priority', 'desc')
            ->get(['name', 'content']);

        if ($rules->isNotEmpty()) {
            $systemPrompt .= "\n\n## 项目行为规范\n";
            foreach ($rules as $rule) {
                $systemPrompt .= "\n### " . $rule->name . "\n" . $rule->content;
            }
        }

        // 技能：按需注入，避免浪费 token
        $allSkills = Skill::where('enabled', 1)
            ->orderBy('priority', 'desc')
            ->get(['name', 'trigger_condition', 'content']);

        if ($allSkills->isNotEmpty()) {
            $hasActive = !empty($activeSkillNames);

            // 技能索引（轻量）
            $systemPrompt .= "\n\n## 可用技能\n";
            $systemPrompt .= "以下技能可按需调用，调用时使用技能名称即可。如需某个技能的详细指引，AI 会在需要时获知其完整内容。\n\n";
            $systemPrompt .= "| 技能名称 | 触发条件 |\n";
            $systemPrompt .= "| --- | --- |\n";

            $expandedSkills = [];

            foreach ($allSkills as $skill) {
                $systemPrompt .= "| " . $skill->name . " | " . ($skill->trigger_condition ?: '-') . " |\n";

                // 检查是否在活跃列表中
                if ($hasActive && in_array(strtolower($skill->name), $activeSkillNames)) {
                    $expandedSkills[] = $skill;
                }
            }

            // 注入被引用技能的完整内容
            if (!empty($expandedSkills)) {
                $systemPrompt .= "\n## 当前调用的技能详细指引\n";
                foreach ($expandedSkills as $skill) {
                    $systemPrompt .= "\n### " . $skill->name;
                    if ($skill->trigger_condition) {
                        $systemPrompt .= "\n触发条件：" . $skill->trigger_condition;
                    }
                    $systemPrompt .= "\n" . $skill->content;
                }
            }
        }

        if (!empty($projectContext)) {
            $systemPrompt .= "\n\n## 当前项目状态\n" . $projectContext;
        }

        // 追加工具使用说明
        $toolService = app(ToolService::class);
        $tools = $this->getFilteredToolDefinitions();
        if (!empty($tools)) {
            $systemPrompt .= "\n\n## 可用工具\n";
            $systemPrompt .= "你可以通过 function calling 调用以下工具来完成任务，无需用户确认：\n\n";
            foreach ($tools as $tool) {
                $fn = $tool['function'];
                $systemPrompt .= "- **{$fn['name']}**：{$fn['description']}\n";
                if (!empty($fn['parameters']['properties'])) {
                    $required = $fn['parameters']['required'] ?? [];
                    foreach ($fn['parameters']['properties'] as $paramName => $paramInfo) {
                        $isRequired = in_array($paramName, $required, true) ? '必填' : '可选';
                        $systemPrompt .= "  - `{$paramName}`（{$paramInfo['type']}，{$isRequired}）：{$paramInfo['description']}\n";
                    }
                }
            }
            $systemPrompt .= "\n优先使用工具完成任务（如读取文件、写入文件、搜索代码等），而不是凭记忆生成可能不准确的内容。使用工具时，不需要在回复中说明你要调用工具，直接调用即可。\n";
            $systemPrompt .= "路径说明：file_read/file_write/edit_file/code_search/list_directory 的 path 参数可使用相对于应用根目录的路径（如 Controllers/Admin/Api/X.php），或以 app/Apps/ 开头的项目根路径（如 app/Apps/CmsproAidev/manifest.json）。\n";
            $systemPrompt .= "符号检索：需要快速定位类/接口/Trait/方法/常量的定义位置时，优先使用 code_search 并传 symbol=true（走代码符号索引，返回符号类型、签名与行号），仅查找普通文本或跨文件引用时再用默认文本模式。\n";
            $systemPrompt .= "编辑策略：修改已有文件优先使用 edit_file（局部替换，old_string 应与文件内容完全一致；轻微空白差异时系统会自动回退模糊匹配，响应 match_strategy 标注实际策略），避免 file_write 整文件重写误改无关代码；写入/编辑 PHP 文件后建议立即用 get_diagnostics 检查语法。\n";
            $systemPrompt .= "\n## 任务计划（todo_write）\n";
            $systemPrompt .= "对于需要 2 个及以上步骤完成的任务，必须先用 todo_write 列出完整步骤清单（status 均为 pending），再逐步执行；每开始一步先把该步状态改为 in_progress，完成一步立即改为 completed 后再进行下一步。todo_write 为整表覆盖式更新，每次传入全部步骤的最新状态。简单单步任务（如单次问答、读一个文件）无需使用 todo_write。\n";
        }

        // 智能体角色指令追加（场景化智能体：应用开发/Code Review/Bug 排查等）
        if ($this->activeAgent !== null && $this->activeAgent->system_prompt_addition) {
            $systemPrompt .= "\n\n" . $this->activeAgent->system_prompt_addition;
        }

        return $systemPrompt;
    }

    /**
     * 动态生成「当前开发环境」信息段
     *
     * 项目根、框架版本、PHP 版本、数据库驱动、操作系统均运行时动态获取，
     * 避免在 Config/aidev.php 中写死导致版本升级后提示过期误导 AI。
     */
    private function buildEnvSnapshot(): string
    {
        $dbConnection = (string) config('database.default', 'mysql');
        $dbDriver = (string) config('database.connections.' . $dbConnection . '.driver', $dbConnection);
        $dbLabels = ['mysql' => 'MySQL', 'sqlite' => 'SQLite', 'pgsql' => 'PostgreSQL', 'sqlsrv' => 'SQL Server'];
        $dbLabel = $dbLabels[strtolower($dbDriver)] ?? strtoupper($dbDriver);

        return implode("\n", [
            '**当前开发环境**：',
            '- 项目根：`' . base_path() . '`（' . PHP_OS_FAMILY . ' 环境）',
            '- 框架：Laravel ' . app()->version() . '（精简结构：无 app/Exceptions/Handler.php、app/Http/Kernel.php、app/Providers/RouteServiceProvider.php）',
            '- PHP：' . PHP_VERSION . '（CLI）',
            '- 数据库：' . $dbLabel . '（禁止 SQLite/PostgreSQL 方言）',
            '- 前端：Layui + jQuery（后台应用视图）、FontAwesome 4.7 图标',
            '- 需要完整环境概览时用 `about`',
        ]);
    }

    /** 循环异常检测：连续 N 轮 assistant 输出完全一致则停止 */
    private const LOOP_DETECTION_ROUNDS = 3;

    /**
     * 检测循环异常：连续 N 轮 assistant 输出完全一致
     */
    private function checkLoopAnomaly(array $messages): bool
    {
        $assistantContents = [];
        foreach ($messages as $msg) {
            // 仅统计有实际正文的 assistant 消息（工具调用轮次 content 为空，不参与循环判定）
            if (($msg['role'] ?? '') === 'assistant' && !empty($msg['content']) && is_string($msg['content'])) {
                $assistantContents[] = $msg['content'];
            }
        }
        if (count($assistantContents) < self::LOOP_DETECTION_ROUNDS) {
            return false;
        }
        $last = array_slice($assistantContents, -self::LOOP_DETECTION_ROUNDS);
        return count(array_unique($last)) === 1;
    }

    /**
     * 注入缓存控制：为 system 消息、最后一个 user 消息添加 cache_control 标记
     * 提升多轮工具调用的缓存命中率（不支持的提供商忽略该字段）
     */
    private function injectCacheControl(array $messages): array
    {
        $count = count($messages);
        for ($i = 0; $i < $count; $i++) {
            $role = $messages[$i]['role'] ?? '';
            $isSystem = $role === 'system' && $i === 0;
            $isLastUser = $role === 'user' && $i === $count - 1;
            if ($isSystem || $isLastUser) {
                if (is_string($messages[$i]['content'] ?? '')) {
                    $messages[$i]['cache_control'] = ['type' => 'ephemeral'];
                }
            }
        }
        return $messages;
    }

    /**
     * 轻量单轮对话（无工具、无流式）：供记忆提炼等内部任务复用
     * 返回 ['success' => bool, 'content' => string, 'message' => string|null]
     */
    public function chatLite(array $messages, ?int $modelId = null): array
    {
        $config = $this->loadModelConfig($modelId);
        if ($config === null) {
            return ['success' => false, 'content' => '', 'message' => 'AI模型未配置'];
        }

        // AI基座来源：轻量对话同样经基座转发
        if ($this->isBaseConfig($config)) {
            if (empty($config['base_model_id'])) {
                return ['success' => false, 'content' => '', 'message' => '模型未关联 AI 基座，请在模型管理中重新同步'];
            }
            try {
                $result = $this->baseBridge->chat((int) $config['base_model_id'], $messages, [
                    'max_tokens' => min((int) $config['max_tokens'], 1024),
                    'temperature' => 0.1,
                ]);
                return ['success' => true, 'content' => (string) $result->text, 'message' => null];
            } catch (\Throwable $e) {
                return [
                    'success' => false,
                    'content' => '',
                    'message' => $this->retry->formatErrorMessage($e),
                ];
            }
        }

        $payload = [
            'model' => $config['model'],
            'messages' => $messages,
            'max_tokens' => min((int) $config['max_tokens'], 1024),
            'temperature' => 0.1,
        ];
        if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
            $payload['top_p'] = (float) $config['top_p'];
        }

        $response = $this->retry->sendChatRequest($config, $payload);
        if (!$response['success']) {
            return ['success' => false, 'content' => '', 'message' => $response['message'] ?? '调用失败'];
        }

        $content = $response['body']['choices'][0]['message']['content'] ?? '';
        return ['success' => true, 'content' => is_string($content) ? $content : '', 'message' => null];
    }

    public function chat(array $messages, ?int $modelId = null, ?int $projectId = null): array
    {
        $config = $this->loadModelConfig($modelId);
        if ($config === null) {
            return [
                'success' => false,
                'message' => 'AI模型未配置',
            ];
        }

        // AI基座来源：工具循环交由基座统一编排，工具执行仍回到本应用
        if ($this->isBaseConfig($config)) {
            return $this->chatViaBase($config, $messages, $projectId);
        }

        $tools = ($config['supports_tools'] ?? true) ? $this->getFilteredToolDefinitions() : [];
        $maxToolRounds = (int) ($config['tool_rounds_limit'] ?? 10);
        $toolCallsLog = [];

        // 首轮注入缓存控制（后续轮次 messages 已含 tool 消息，不重复标记）
        $messages = $this->injectCacheControl($messages);

        $payload = [
            'model' => $config['model'],
            'messages' => $messages,
            'max_tokens' => $config['max_tokens'],
            'temperature' => $config['temperature'],
        ];
        if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
            $payload['top_p'] = (float) $config['top_p'];
        }
        if (!empty($tools)) {
            $payload['tools'] = $tools;
        }

        for ($round = 0; $round < $maxToolRounds; $round++) {
            // 循环异常检测：连续 3 轮输出一致则强制停止
            if ($this->checkLoopAnomaly($messages)) {
                return ['success' => false, 'message' => '检测到对话循环，已自动停止（请补充新指令或换一种方式提问）'];
            }

            $response = $this->retry->sendChatRequest($config, $payload);
            if (!$response['success']) {
                return $response;
            }

            $body = $response['body'];
            $choice = $body['choices'][0] ?? [];
            $finishReason = $choice['finish_reason'] ?? 'stop';
            $message = $choice['message'] ?? [];

            if ($finishReason !== 'tool_calls') {
                $thinking = $message['reasoning_content'] ?? ($message['reasoning'] ?? '');
                return [
                    'success' => true,
                    'content' => $message['content'] ?? '',
                    'thinking' => is_string($thinking) && $thinking !== '' ? $thinking : null,
                    'usage' => $body['usage'] ?? [],
                    'duration' => $response['duration'],
                    'tool_calls_log' => $toolCallsLog,
                ];
            }

            // 处理 tool_calls
            $toolCalls = $message['tool_calls'] ?? [];
            $messages[] = $message;

            $toolService = app(ToolService::class);
            foreach ($toolCalls as $toolCall) {
                $toolName = $toolCall['function']['name'];
                $arguments = json_decode($toolCall['function']['arguments'], true) ?? [];
                $callId = $toolCall['id'];

                $result = $toolService->executeTool($toolName, $arguments, $projectId ?? 0);
                $toolCallsLog[] = ['name' => $toolName, 'arguments' => $arguments, 'success' => $result['success']];

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $callId,
                    'content' => json_encode($result['success'] ? $result : ['error' => $result['error'] ?? '执行失败']),
                ];
            }

            // 更新 payload 中的 messages
            $payload['messages'] = $messages;
        }

        // 软收尾：轮次用尽仍未得到最终回答时，移除工具注入收尾提示，让模型总结已完成工作
        return $this->finalizeWithoutTools($config, $messages, $toolCallsLog, $maxToolRounds);
    }

    /**
     * 非流式对话（AI基座来源）
     *
     * 工具循环由基座统一编排：基座负责“模型请求 → 工具调用 → 回填结果 → 继续请求”，
     * 工具本身仍执行在本应用（ToolService），保证文件操作、命令执行等能力不迁移。
     */
    protected function chatViaBase(array $config, array $messages, ?int $projectId): array
    {
        if (empty($config['base_model_id'])) {
            return ['success' => false, 'message' => '模型未关联 AI 基座，请在模型管理中重新同步'];
        }

        // TokenPlan 准入：额度不足/未绑定直接返回原因
        $tpCheck = TokenplanBridge::begin((int) $config['base_model_id'], (string) ($projectId ?? ''));
        $tpLogKey = (string) ($tpCheck['log_key'] ?? '');
        if (!($tpCheck['allowed'] ?? true)) {
            return ['success' => false, 'message' => (string) ($tpCheck['reason'] ?? '额度不足')];
        }

        $tools = ($config['supports_tools'] ?? true) ? $this->getFilteredToolDefinitions() : [];
        $toolCallsLog = [];
        $toolService = app(ToolService::class);

        $executor = function (string $name, array $arguments) use ($toolService, $projectId, &$toolCallsLog): string {
            $result = $toolService->executeTool($name, $arguments, $projectId ?? 0);
            $toolCallsLog[] = ['name' => $name, 'arguments' => $arguments, 'success' => $result['success']];

            return json_encode(
                $result['success'] ? $result : ['error' => $result['error'] ?? '执行失败'],
                JSON_UNESCAPED_UNICODE
            );
        };

        $options = [
            'max_tokens' => (int) $config['max_tokens'],
            'temperature' => (float) $config['temperature'],
            'max_steps' => max(1, (int) $config['tool_rounds_limit']),
        ];
        if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
            $options['top_p'] = (float) $config['top_p'];
        }

        $started = microtime(true);
        try {
            $result = $this->baseBridge->tools(
                (int) $config['base_model_id'],
                $this->injectCacheControl($messages),
                $tools,
                $executor,
                $options
            );
        } catch (\Throwable $e) {
            Log::error('AI基座对话失败', [
                'base_model_id' => $config['base_model_id'],
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $this->retry->formatErrorMessage($e)];
        }

        if ($tpLogKey !== '') {
            TokenplanBridge::addUsage($tpLogKey, $result->usage->toArray());
            TokenplanBridge::finish($tpLogKey);
        }

        return [
            'success' => true,
            'content' => (string) $result->text,
            'thinking' => isset($result->meta['reasoning']) && $result->meta['reasoning'] !== ''
                ? (string) $result->meta['reasoning']
                : null,
            'usage' => $result->usage->toArray(),
            'duration' => round((microtime(true) - $started) * 1000),
            'tool_calls_log' => $toolCallsLog,
        ];
    }

    /**
     * 软收尾：工具轮次用尽后的总结请求（不带 tools，注入收尾提示）
     */
    protected function finalizeWithoutTools(array $config, array $messages, array $toolCallsLog, int $maxToolRounds): array
    {
        $messages[] = [
            'role' => 'user',
            'content' => '【系统提示】工具调用轮次已达到上限（' . $maxToolRounds . '轮）。请勿再调用任何工具，基于已完成的操作总结：当前进度、已产出的文件变更、尚未完成的部分与后续建议。',
        ];
        $payload = [
            'model' => $config['model'],
            'messages' => $messages,
            'max_tokens' => $config['max_tokens'],
            'temperature' => $config['temperature'],
        ];
        if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
            $payload['top_p'] = (float) $config['top_p'];
        }

        $response = $this->retry->sendChatRequest($config, $payload);
        if (!$response['success']) {
            return ['success' => false, 'message' => '工具调用轮次超限，且收尾总结请求失败：' . $response['message']];
        }

        $choice = $response['body']['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        $thinking = $message['reasoning_content'] ?? ($message['reasoning'] ?? '');
        return [
            'success' => true,
            'content' => ($message['content'] ?? '') ?: '（工具调用轮次已达上限，模型未返回总结内容）',
            'thinking' => is_string($thinking) && $thinking !== '' ? $thinking : null,
            'usage' => $response['body']['usage'] ?? [],
            'duration' => $response['duration'],
            'tool_calls_log' => $toolCallsLog,
        ];
    }


    /**
     * 加载模型配置：优先使用指定模型，回退到默认模型，再回退到全局配置
     * 返回的 api_base 已是解析后的最终 URL
     */
    private function loadModelConfig(?int $modelId): ?array
    {
        // 优先使用指定的模型配置
        if ($modelId) {
            $modelConfig = \App\Apps\CmsproAidev\Models\ModelConfig::find($modelId);
            if ($modelConfig && $modelConfig->status === 1) {
                return $this->modelConfigToArray($modelConfig);
            }
        }

        // 回退到默认模型配置（models 表中 is_default=1）
        $default = \App\Apps\CmsproAidev\Models\ModelConfig::where('is_default', 1)->where('status', 1)->first();
        if ($default) {
            return $this->modelConfigToArray($default);
        }

        // 回退到全局配置（ConfigItem 表）
        if (!$this->isConfigured()) {
            return null;
        }
        $globalConfig = $this->getConfigData();
        return [
            'source' => ModelConfig::SOURCE_LOCAL,
            'base_model_id' => 0,
            'api_key' => $globalConfig['api_key'],
            'api_base' => $this->resolveApiBase(),
            'model' => $globalConfig['model'],
            'max_tokens' => $globalConfig['max_tokens'],
            'temperature' => $globalConfig['temperature'],
            'top_p' => 1.0,
            'context_length' => 128000,
            'tool_rounds_limit' => 10,
            'rpm_limit' => 0,
            'timeout_seconds' => 120,
            'max_retries' => 2,
            'provider' => $globalConfig['provider'],
            'supports_vision' => false,
            'supports_tools' => true,
        ];
    }

    /**
     * ModelConfig 模型转运行时配置数组（附加 id/name 供 Auto Mode 切换事件展示）
     *
     * AI基座来源的模型不携带密钥与接口地址：调用统一经基座门面，由基座解析供应商。
     */
    private function modelConfigToArray(\App\Apps\CmsproAidev\Models\ModelConfig $modelConfig): array
    {
        $globalConfig = $this->getConfigData();
        $isBase = $modelConfig->isFromBase();

        return [
            'id' => (int) $modelConfig->id,
            'name' => (string) $modelConfig->name,
            'source' => $isBase ? ModelConfig::SOURCE_AIBASE : ModelConfig::SOURCE_LOCAL,
            'base_model_id' => (int) ($modelConfig->base_model_id ?? 0),
            'api_key' => $isBase ? null : ($modelConfig->getDecryptedApiKey() ?: $globalConfig['api_key']),
            'api_base' => $isBase ? null : ($modelConfig->api_base ?: $this->resolveApiBase()),
            'model' => $modelConfig->model,
            'max_tokens' => $modelConfig->max_tokens,
            'temperature' => (float) $modelConfig->temperature,
            'top_p' => (float) ($modelConfig->top_p ?? 1.0),
            'context_length' => (int) ($modelConfig->context_length ?? 128000),
            'tool_rounds_limit' => max(1, (int) ($modelConfig->tool_rounds_limit ?? 10)),
            'rpm_limit' => max(0, (int) ($modelConfig->rpm_limit ?? 0)),
            'timeout_seconds' => max(10, (int) ($modelConfig->timeout_seconds ?? 120)),
            'max_retries' => max(0, (int) ($modelConfig->max_retries ?? 2)),
            'provider' => $isBase ? ModelConfig::SOURCE_AIBASE : $modelConfig->provider,
            'supports_vision' => (bool) $modelConfig->supports_vision,
            'supports_tools' => (bool) $modelConfig->supports_tools,
        ];
    }

    /**
     * 当前运行时配置是否来自 AI 基座
     */
    private function isBaseConfig(array $config): bool
    {
        return ($config['source'] ?? ModelConfig::SOURCE_LOCAL) === ModelConfig::SOURCE_AIBASE;
    }

    /**
     * 将本地存储的图片转为 Base64 Data URI，用于多模态消息
     * 支持传入相对路径（local disk）或 /uploads/ 开头的公开 URL
     */
    public function imageToBase64(string $path): ?string
    {
        try {
            // 前端直传 base64（不落盘），直接透传
            if (str_starts_with($path, 'data:image/')) {
                return $path;
            }

            // 处理 /uploads/ 开头的公开 URL（public_uploads 盘）
            if (str_starts_with($path, '/uploads/')) {
                $uploadPath = public_path('uploads/' . substr($path, strlen('/uploads/')));
                if (!file_exists($uploadPath)) {
                    return null;
                }
                $content = file_get_contents($uploadPath);
                $mime = mime_content_type($uploadPath) ?: 'image/png';
                return 'data:' . $mime . ';base64,' . base64_encode($content);
            }

            $disk = \Illuminate\Support\Facades\Storage::disk('local');
            if (!$disk->exists($path)) {
                return null;
            }
            $content = $disk->get($path);
            $mime = $disk->mimeType($path);
            return 'data:' . $mime . ';base64,' . base64_encode($content);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function resolveApiBase(): string
    {
        $config = $this->getConfigData();
        if (!empty($config['api_base'])) {
            return rtrim($config['api_base'], '/');
        }

        $defaults = [
            'openai' => 'https://api.openai.com/v1',
            'deepseek' => 'https://api.deepseek.com/v1',
            'custom' => '',
        ];

        return $defaults[$config['provider']] ?? 'https://api.openai.com/v1';
    }




    /**
     * Auto Mode 模型不可用判定：此类错误触发自动切换下一候选模型
     * 429 限频/额度耗尽、402 需付费、503 服务过载均为「当前模型暂时不可用」，
     * 换模型可恢复；404/500 等属于配置或服务问题，切换无意义
     *
     * （优化点 6 拆分：实现迁至 Support/ModelRetryHandler，此处保留委托签名）
     */
    protected function isModelUnavailableError(\Throwable $e): bool
    {
        return $this->retry->isModelUnavailableError($e);
    }


    /**
     * Auto Mode 候选模型列表：全部启用模型，默认模型优先、其余按 ID 升序
     *
     * @return array[] 模型配置数组（loadModelConfig 同构），空数组表示无可用模型
     */
    private function loadAutoModelCandidates(): array
    {
        $models = \App\Apps\CmsproAidev\Models\ModelConfig::where('status', 1)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $candidates = [];
        foreach ($models as $modelConfig) {
            $candidates[] = $this->modelConfigToArray($modelConfig);
        }
        return $candidates;
    }





    /**
     * 流式 AI 调用，返回 Generator 逐块输出 SSE 数据
     * 支持流式 tool_calls 循环
     *
     * @param bool $webSearch 联网搜索开关：开启时向模型追加下发 search_web 工具定义，
     *                        模型输出 tool_call 后由 WebSearchService 调用 Tavily/SearXNG
     *                        执行搜索并回填结果（统一 Function-Call，所有对话模型通用）
     */
    public function chatStream(array $messages, ?int $modelId = null, array $images = [], ?int $projectId = null, bool $webSearch = false, string $sessionApprovalMode = ToolService::SESSION_APPROVAL_MANUAL): \Generator
    {
        // Auto Mode（modelId=0）：加载全部启用模型作为候选，默认模型优先；
        // 连接阶段遭遇 429/402/503 等不可用错误时自动切换下一候选重试
        $autoMode = ($modelId === 0);
        $autoCandidates = $autoMode ? $this->loadAutoModelCandidates() : [];
        $autoCandidateIndex = 0;

        $config = $autoMode ? ($autoCandidates[0] ?? null) : $this->loadModelConfig($modelId);
        if ($config === null) {
            yield 'data: ' . json_encode(['type' => 'error', 'message' => 'AI模型未配置']) . "\n\n";
            yield 'data: [DONE]' . "\n\n";
            return;
        }

        // 处理图片输入：将最后一条 user 消息的 content 转为多模态格式
        if (!empty($images)) {
            $lastIdx = count($messages) - 1;
            if ($lastIdx >= 0 && $messages[$lastIdx]['role'] === 'user') {
                $originalText = $messages[$lastIdx]['content'];
                $contentParts = [['type' => 'text', 'text' => $originalText]];
                foreach ($images as $imgPath) {
                    $base64 = $this->imageToBase64($imgPath);
                    if ($base64) {
                        $contentParts[] = ['type' => 'image_url', 'image_url' => ['url' => $base64]];
                    }
                }
                $messages[$lastIdx]['content'] = $contentParts;
            }
        }

        $tools = ($config['supports_tools'] ?? true) ? $this->getFilteredToolDefinitions() : [];
        $maxToolRounds = (int) ($config['tool_rounds_limit'] ?? 10);

        // 联网搜索：开关开启且搜索设置已配置就绪时，追加 search_web 工具定义
        // （统一 Function-Call，与项目工具并存下发；搜索未配置时静默降级为普通对话）
        $webSearchService = app(WebSearchService::class);
        $webSearchEnabled = $webSearch && $webSearchService->isSearchConfigured();
        if ($webSearchEnabled && !empty($tools)) {
            $tools[] = $webSearchService->getToolDefinition();
        }

        $toolService = app(ToolService::class);
        // 会话级命令批准模式：manual=按工具设置审批（默认），auto=全部自动通过
        $toolService->setSessionApprovalMode($sessionApprovalMode);

        // SOLO 模式：文件变更与工具统计（供 summary 汇总事件）
        $fileChanges = [];
        $stats = ['tool_calls' => 0, 'reads' => 0, 'writes' => 0, 'deletes' => 0, 'commands' => 0, 'lines_added' => 0, 'lines_deleted' => 0];

        // 首轮注入缓存控制（后续轮次 messages 已含 tool 消息，不重复标记）
        $messages = $this->injectCacheControl($messages);

        // TokenPlan 计费：仅基座来源模型参与（CMSPRO官方模型本身也在基座内）。
        // 准入失败直接下发错误事件；请求本身仍由基座经 Go 通道转发，本应用不代理。
        $tpLogKey = '';
        if ($this->isBaseConfig($config) && (int) ($config['base_model_id'] ?? 0) > 0) {
            $tpCheck = TokenplanBridge::begin((int) $config['base_model_id'], (string) ($projectId ?? ''));
            if (!($tpCheck['allowed'] ?? true)) {
                yield 'data: ' . json_encode([
                    'type' => 'error',
                    'message' => (string) ($tpCheck['reason'] ?? '额度不足'),
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
                yield 'data: [DONE]' . "\n\n";
                return;
            }
            $tpLogKey = (string) ($tpCheck['log_key'] ?? '');
        }

        for ($round = 0; $round < $maxToolRounds; $round++) {
            // Auto Mode 换模重试：连接阶段整轮失败（无任何内容产出）且为模型不可用错误
            // （429 限频/额度耗尽、402 需付费、503 过载）时，切换下一候选模型重试本轮
            while (true) {
                $payload = [
                    'model' => $config['model'],
                    'messages' => $messages,
                    'max_tokens' => $config['max_tokens'],
                    'temperature' => $config['temperature'],
                    'stream' => true,
                    'stream_options' => ['include_usage' => true],
                ];
                if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
                    $payload['top_p'] = (float) $config['top_p'];
                }
                if (!empty($tools)) {
                    $payload['tools'] = $tools;
                }

                $stream = $this->processStreamRound($config, $payload);
                // 实时转发：思考/正文事件边读边发，前端即时渲染（无需等轮次结束）
                foreach ($stream as $event) {
                    yield $event;
                }
                $streamResult = $stream->getReturn();

                // TokenPlan 计费：本轮实际用量 × 倍率，累加到同一对话行并即时收尾
                if ($tpLogKey !== '' && is_array($streamResult['usage'] ?? null)) {
                    TokenplanBridge::addUsage($tpLogKey, $streamResult['usage']);
                    TokenplanBridge::finish($tpLogKey);
                }

                $failedException = $streamResult['exception'] ?? null;
                $roundProducedOutput = ($streamResult['full_content'] !== '' || $streamResult['full_thinking'] !== '');
                if ($autoMode && $failedException !== null && !$roundProducedOutput
                    && $this->isModelUnavailableError($failedException)
                    && isset($autoCandidates[$autoCandidateIndex + 1])) {
                    $failedName = $config['name'] ?? $config['model'];
                    $autoCandidateIndex++;
                    $config = $autoCandidates[$autoCandidateIndex];
                    // 候选模型能力不同，重算工具定义（新模型可能不支持工具）
                    $tools = ($config['supports_tools'] ?? true) ? $this->getFilteredToolDefinitions() : [];
                    if ($webSearchEnabled && !empty($tools)) {
                        $tools[] = $webSearchService->getToolDefinition();
                    }
                    Log::warning('Auto Mode 模型不可用，自动切换', [
                        'from' => $failedName,
                        'to' => $config['name'] ?? $config['model'],
                        'error' => $failedException->getMessage(),
                    ]);
                    yield 'data: ' . json_encode([
                        'type' => 'model_switched',
                        'from_name' => $failedName,
                        'to_name' => $config['name'] ?? $config['model'],
                        'message' => $this->retry->formatErrorMessage($failedException),
                    ], JSON_UNESCAPED_UNICODE) . "\n\n";
                    continue; // 用新候选模型重试本轮（旧轮 error_event 随重试覆盖丢弃，不透出）
                }
                break;
            }

            // 未触发换模重试：下发本轮异常错误事件（若有）
            if (!empty($streamResult['error_event'])) {
                yield $streamResult['error_event'];
            }

            $finishReason = $streamResult['finish_reason'];

            if ($finishReason !== 'tool_calls') {
                // SOLO 模式：输出 summary 汇总事件（文件清单 + 工具统计）
                yield 'data: ' . json_encode([
                    'type' => 'summary',
                    'file_changes' => array_values($fileChanges),
                    'stats' => $stats,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                yield 'data: [DONE]' . "\n\n";
                return;
            }

            // 有 tool_calls，执行工具
            $toolCalls = $streamResult['accumulated_tool_calls'];

            // 构建 assistant message
            $assistantMessage = ['role' => 'assistant', 'tool_calls' => []];
            if ($streamResult['full_content'] !== '') {
                $assistantMessage['content'] = $streamResult['full_content'];
            }
            foreach ($toolCalls as $tc) {
                $assistantMessage['tool_calls'][] = [
                    'id' => $tc['id'],
                    'type' => 'function',
                    'function' => [
                        'name' => $tc['function']['name'],
                        'arguments' => $tc['function']['arguments'],
                    ],
                ];
            }
            $messages[] = $assistantMessage;

            // 执行工具并 yield tool_call / tool_result 事件
            $lastToolName = null;
            foreach ($toolCalls as $tc) {
                $toolName = $tc['function']['name'];
                $lastToolName = $toolName;
                $arguments = json_decode($tc['function']['arguments'], true) ?? [];
                $callId = $tc['id'];

                // 通知前端 AI 正在调用工具
                yield 'data: ' . json_encode([
                    'type' => 'tool_call',
                    'name' => $toolName,
                    'arguments' => $arguments,
                    'call_id' => $callId,
                ]) . "\n\n";

                // 联网搜索：search_web 由 WebSearchService 执行（调用 Tavily/SearXNG），
                // 不走 ToolService（与项目文件无关、无审批需求），结果回填后进入下一轮请求
                if ($toolName === 'search_web') {
                    $searchResult = $webSearchService->searchWeb(
                        (string) ($arguments['query'] ?? ''),
                        (int) ($arguments['max_results'] ?? 5)
                    );

                    yield 'data: ' . json_encode([
                        'type' => 'tool_result',
                        'call_id' => $callId,
                        'name' => $toolName,
                        'result' => $searchResult['success'] ? $searchResult : null,
                        'error' => $searchResult['success'] ? null : ($searchResult['error'] ?? '搜索失败'),
                        'success' => $searchResult['success'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";

                    $stats['tool_calls']++;
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'content' => json_encode($searchResult, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];
                    continue;
                }

                // 工具审批：confirm 模式工具挂起等待人工审批（与 ask_user 同构的打断续跑模式）。
                // 本轮流式立即结束，用户在审批卡片上批准/拒绝后由前端携带结果自动续跑。
                if ($toolService->needsApproval($toolName)) {
                    yield 'data: ' . json_encode([
                        'type' => 'tool_approval',
                        'name' => $toolName,
                        'arguments' => $arguments,
                        'call_id' => $callId,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";

                    // 挂起结果（不执行工具）：前端工具面板显示「等待审批」，日志按 pending_approval 落库
                    yield 'data: ' . json_encode([
                        'type' => 'tool_result',
                        'call_id' => $callId,
                        'name' => $toolName,
                        'result' => ['message' => '已挂起，等待用户审批后执行'],
                        'error' => null,
                        'success' => true,
                        'pending_approval' => true,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";

                    // 追加 tool result message（保持消息序列完整，续跑时上下文不丢）
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'content' => json_encode([
                            'success' => true,
                            'result' => ['message' => '工具调用已挂起，等待用户审批。用户将在下一步消息中告知审批结果'],
                            'pending_approval' => true,
                        ], JSON_UNESCAPED_UNICODE),
                    ];

                    yield 'data: ' . json_encode([
                        'type' => 'summary',
                        'file_changes' => array_values($fileChanges),
                        'stats' => $stats,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                    yield 'data: [DONE]' . "\n\n";
                    return;
                }

                // 执行工具（传入 callId 支持取消检测；onProgress 回调用于长任务 SSE keep-alive）
                $result = $toolService->executeTool($toolName, $arguments, $projectId ?? 0, $callId, function () {
                    // 心跳事件直接写入输出缓冲并冲刷：维持连接，避免代理/浏览器空闲超时断开
                    // （generator 阻塞在 executeTool 期间无法 yield，只能绕过 generator 直接输出）
                    echo 'data: ' . json_encode(['type' => 'keepalive']) . "\n\n";
                    @ob_flush();
                    @flush();
                });

                // 通知前端工具执行结果
                yield 'data: ' . json_encode([
                    'type' => 'tool_result',
                    'call_id' => $callId,
                    'name' => $toolName,
                    'result' => $result['success'] ? ($result ?? null) : null,
                    'error' => $result['success'] ? null : ($result['error'] ?? '执行失败'),
                    'success' => $result['success'],
                ]) . "\n\n";

                // SOLO 模式：收集文件变更与工具统计
                $this->trackToolActivity($toolName, $result, $fileChanges, $stats);

                // 任务计划：todo_write 成功后推送 plan_update 事件（前端渲染/刷新计划卡片）
                if ($toolName === 'todo_write' && !empty($result['success']) && !empty($result['todos'])) {
                    yield 'data: ' . json_encode([
                        'type' => 'plan_update',
                        'todos' => $result['todos'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                }

                // 追加 tool result message
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $callId,
                    'content' => json_encode($result['success'] ? $result : ['error' => $result['error'] ?? '执行失败']),
                ];

                // ask_user：等待用户选择，本轮流式立即结束（不回传上游继续生成废话）。
                // 交互卡片已由前端依据 tool_call 事件渲染，用户确认选择后自动发送进入下一轮。
                if ($toolName === 'ask_user' && $result['success']) {
                    yield 'data: ' . json_encode([
                        'type' => 'summary',
                        'file_changes' => array_values($fileChanges),
                        'stats' => $stats,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                    yield 'data: [DONE]' . "\n\n";
                    return;
                }
            }

            // 工具结果展示后到下一轮模型输出之间存在静默期（首 token 可达 5-20s），
            // 推送 phase 状态事件让前端显示「正在分析」反馈条，避免用户误以为无响应
            $phaseMessage = $lastToolName === 'search_web'
                ? '正在分析搜索结果...'
                : '工具执行完成，正在继续处理...';
            yield 'data: ' . json_encode([
                'type' => 'phase',
                'message' => $phaseMessage,
            ], JSON_UNESCAPED_UNICODE) . "\n\n";
        }

        // 软收尾：轮次用尽仍未得到最终回答时，移除工具注入收尾提示，让模型流式输出总结
        $messages[] = [
            'role' => 'user',
            'content' => '【系统提示】工具调用轮次已达到上限（' . $maxToolRounds . '轮）。请勿再调用任何工具，基于已完成的操作总结：当前进度、已产出的文件变更、尚未完成的部分与后续建议。',
        ];
        $finalizePayload = [
            'model' => $config['model'],
            'messages' => $messages,
            'max_tokens' => $config['max_tokens'],
            'temperature' => $config['temperature'],
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];
        if (!empty($config['top_p']) && (float) $config['top_p'] < 1.0) {
            $finalizePayload['top_p'] = (float) $config['top_p'];
        }

        $finalizeStream = $this->processStreamRound($config, $finalizePayload);
        // 实时转发收尾总结（与主循环一致，边读边发）
        foreach ($finalizeStream as $event) {
            yield $event;
        }
        $finalizeResult = $finalizeStream->getReturn();
        if (!empty($finalizeResult['error_event'])) {
            // 总结失败降级为温和提示（finalize_error）：主体内容与工具执行已完整，
            // 总结仅是锦上添花——按普通 error 弹红条+重试会让用户误以为整个对话失败
            $errorMsg = '收尾总结生成失败';
            if ($finalizeResult['exception'] instanceof \Throwable) {
                $errorMsg = $this->retry->formatErrorMessage($finalizeResult['exception']);
            } else {
                // 流内 error（上游返回 error JSON）：从 error_event 提取原始消息
                $decoded = json_decode(substr($finalizeResult['error_event'], 6), true);
                if (is_array($decoded) && isset($decoded['message'])) {
                    $errorMsg = (string) $decoded['message'];
                }
            }
            yield 'data: ' . json_encode([
                'type' => 'finalize_error',
                'message' => $errorMsg,
            ], JSON_UNESCAPED_UNICODE) . "\n\n";
        }
        yield 'data: ' . json_encode([
            'type' => 'summary',
            'file_changes' => array_values($fileChanges),
            'stats' => $stats,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        yield 'data: [DONE]' . "\n\n";
    }

    /**
     * SOLO 模式：根据工具执行结果收集文件变更记录与统计数据
     *
     * @param array $result 工具执行结果（须包含 success）
     * @param array $fileChanges 引用收集箱：每项 [action, path, backup]
     * @param array $stats 引用统计：tool_calls/reads/writes/deletes/commands
     */
    private function trackToolActivity(string $toolName, array $result, array &$fileChanges, array &$stats): void
    {
        $stats['tool_calls']++;

        // 批量删除部分失败（success=false）时仍需记录成功删除的文件，不在此提前返回
        $isBatchDelete = $toolName === 'file_delete' && !empty($result['results']);
        if (!$result['success'] && !$isBatchDelete) {
            return;
        }

        // 文件变更：file_write（区分新建/修改）、edit_file（恒为修改）、file_delete（单个或批量）、generate_image（新建资源）
        if (in_array($toolName, ['file_write', 'edit_file', 'file_delete', 'generate_image'], true) && !empty($result['path'])) {
            $fileChanges[$result['path']] = [
                'action' => $toolName === 'file_delete'
                    ? 'delete'
                    : (empty($result['backup']) ? 'create' : 'update'),
                'path' => $result['path'],
                'backup' => $result['backup'] ?? null,
                'lines_added' => (int) ($result['lines_added'] ?? 0),
                'lines_deleted' => (int) ($result['lines_deleted'] ?? 0),
            ];
            $stats[$toolName === 'file_delete' ? 'deletes' : 'writes']++;
            $stats['lines_added'] += (int) ($result['lines_added'] ?? 0);
            $stats['lines_deleted'] += (int) ($result['lines_deleted'] ?? 0);
            return;
        }

        // 批量删除：遍历 results 记录每个成功删除的文件
        if ($toolName === 'file_delete' && !empty($result['results'])) {
            foreach ($result['results'] as $single) {
                if (empty($single['success']) || empty($single['path'])) {
                    continue;
                }
                $fileChanges[$single['path']] = [
                    'action' => 'delete',
                    'path' => $single['path'],
                    'backup' => $single['backup'] ?? null,
                    'lines_added' => 0,
                    'lines_deleted' => (int) ($single['lines_deleted'] ?? 0),
                ];
            }
            $stats['deletes'] += (int) ($result['deleted_count'] ?? 0);
            $stats['lines_deleted'] += (int) ($result['lines_deleted'] ?? 0);
            return;
        }

        // 读类 / 命令类统计
        $category = match (true) {
            in_array($toolName, ['file_read', 'file_search', 'code_search', 'list_directory', 'parse_file'], true) => 'reads',
            $toolName === 'run_command' => 'commands',
            default => null,
        };
        if ($category !== null) {
            $stats[$category]++;
        }
    }


    /**
     * 处理单轮流式请求（Generator：SSE 事件边读边 yield，前端实时渲染思考/正文）
     *
     * 轮次异常的错误事件不在此 yield（经 getReturn()['error_event'] 返回），
     * 由调用方在 Auto Mode 换模判定后决定下发或随重试丢弃——换模轮次的旧错误
     * 不透出前端，避免「先报错再换模」的误导体验。
     *
     * @return \Generator yield SSE 事件行；getReturn() 返回轮次统计
     */
    private function processStreamRound(array $config, array $payload): \Generator
    {
        // AI基座来源：经基座门面流式转发，保持本应用 SSE 事件协议不变
        if ($this->isBaseConfig($config)) {
            return yield from $this->processBaseStreamRound($config, $payload);
        }

        $fullContent = '';
        $fullThinking = '';
        $usage = null;
        $finishReason = 'stop';
        $accumulatedToolCalls = [];
        $streamException = null;
        $errorEvent = null;

        try {
            $response = $this->retry->requestStreamWithRetry($config, $payload);

            $body = $response->getBody();
            $buffer = '';

            while (!$body->eof()) {
                $chunk = $body->read(1024);
                $buffer .= $chunk;

                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 1);
                    $line = trim($line);

                    if (empty($line) || !str_starts_with($line, 'data: ')) {
                        continue;
                    }

                    $data = substr($line, 6);
                    if ($data === '[DONE]') {
                        continue;
                    }

                    $json = json_decode($data, true);
                    if (!is_array($json)) {
                        continue;
                    }

                    if (isset($json['error']['message'])) {
                        // 流内 error 记入 error_event 统一交调用方决定（主循环下发红条 / 软收尾降级 finalize_error）
                        $errorEvent = 'data: ' . json_encode(['type' => 'error', 'message' => $json['error']['message']]) . "\n\n";
                        continue;
                    }

                    $choice = $json['choices'][0] ?? [];
                    $delta = $choice['delta'] ?? [];

                    if (isset($choice['finish_reason']) && $choice['finish_reason'] !== null) {
                        $finishReason = $choice['finish_reason'];
                    }

                    // thinking（兼容 DeepSeek 的 reasoning_content 与 OpenRouter 等网关的 reasoning 字段）
                    $thinkingDelta = $delta['reasoning_content'] ?? ($delta['reasoning'] ?? '');
                    if (is_string($thinkingDelta) && $thinkingDelta !== '') {
                        $fullThinking .= $thinkingDelta;
                        yield 'data: ' . json_encode(['type' => 'thinking', 'content' => $thinkingDelta]) . "\n\n";
                    }

                    // content
                    if (isset($delta['content']) && $delta['content'] !== null && $delta['content'] !== '') {
                        $fullContent .= $delta['content'];
                        yield 'data: ' . json_encode(['type' => 'content', 'content' => $delta['content']]) . "\n\n";
                    }

                    // tool_calls 累积
                    if (!empty($delta['tool_calls'])) {
                        foreach ($delta['tool_calls'] as $tc) {
                            $idx = $tc['index'] ?? 0;
                            if (!isset($accumulatedToolCalls[$idx])) {
                                $accumulatedToolCalls[$idx] = [
                                    'id' => $tc['id'] ?? '',
                                    'type' => $tc['type'] ?? 'function',
                                    'function' => ['name' => '', 'arguments' => ''],
                                ];
                            }
                            if (!empty($tc['id'])) {
                                $accumulatedToolCalls[$idx]['id'] = $tc['id'];
                            }
                            if (isset($tc['function']['name']) && $tc['function']['name'] !== '') {
                                $accumulatedToolCalls[$idx]['function']['name'] .= $tc['function']['name'];
                            }
                            if (isset($tc['function']['arguments']) && $tc['function']['arguments'] !== '') {
                                $accumulatedToolCalls[$idx]['function']['arguments'] .= $tc['function']['arguments'];
                            }
                        }
                    }

                    // usage
                    if (isset($json['usage']['total_tokens'])) {
                        $usage = $json['usage'];
                        yield 'data: ' . json_encode(['type' => 'usage', 'tokens' => $json['usage']['total_tokens']]) . "\n\n";
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('AI流式调用失败', [
                'provider' => $config['provider'],
                'model' => $config['model'],
                'error' => $e->getMessage(),
            ]);
            $errorEvent = 'data: ' . json_encode(['type' => 'error', 'message' => $this->retry->formatErrorMessage($e)]) . "\n\n";
            $streamException = $e;
        }

        ksort($accumulatedToolCalls);

        return [
            'finish_reason' => $finishReason,
            'accumulated_tool_calls' => array_values($accumulatedToolCalls),
            'full_content' => $fullContent,
            'full_thinking' => $fullThinking,
            'usage' => $usage,
            // 整轮失败的原始异常（Auto Mode 据此判定是否切换模型重试）
            'exception' => $streamException ?? null,
            // 异常错误事件（调用方在换模判定后决定下发或丢弃）
            'error_event' => $errorEvent,
        ];
    }

    /**
     * 处理单轮流式请求（AI基座来源）
     *
     * 基座的流式接口是回调式（onDelta），本应用的 SSE 是生成器式（yield）。
     * 用 Fiber 在回调中挂起、在主流程中恢复并 yield，实现真正的边读边发，
     * 而不是把整轮内容收集完再一次性下发。
     *
     * @return \Generator yield SSE 事件行；getReturn() 返回轮次统计（与直连路径同构）
     */
    protected function processBaseStreamRound(array $config, array $payload): \Generator
    {
        $fullContent = '';
        $fullThinking = '';
        $usage = null;
        $finishReason = 'stop';
        $accumulatedToolCalls = [];
        $exception = null;
        $errorEvent = null;

        if (empty($config['base_model_id'])) {
            return [
                'finish_reason' => 'stop',
                'accumulated_tool_calls' => [],
                'full_content' => '',
                'full_thinking' => '',
                'usage' => null,
                'exception' => new \RuntimeException('模型未关联 AI 基座'),
                'error_event' => 'data: ' . json_encode([
                    'type' => 'error',
                    'message' => '模型未关联 AI 基座，请在模型管理中重新同步',
                ], JSON_UNESCAPED_UNICODE) . "\n\n",
            ];
        }

        $options = [
            'max_tokens' => (int) ($payload['max_tokens'] ?? $config['max_tokens']),
            'temperature' => (float) ($payload['temperature'] ?? $config['temperature']),
            'tools' => $payload['tools'] ?? [],
            'tool_choice' => $payload['tool_choice'] ?? 'auto',
        ];
        if (!empty($payload['top_p']) && (float) $payload['top_p'] < 1.0) {
            $options['top_p'] = (float) $payload['top_p'];
        }

        $baseModelId = (int) $config['base_model_id'];
        $messages = $payload['messages'] ?? [];

        $fiber = new \Fiber(function () use ($baseModelId, $messages, $options, &$fullContent, &$fullThinking) {
            return $this->baseBridge->stream(
                $baseModelId,
                $messages,
                function (string $text, array $meta) use (&$fullContent, &$fullThinking) {
                    if (!empty($meta['reasoning'])) {
                        $fullThinking .= $text;
                    } else {
                        $fullContent .= $text;
                    }

                    \Fiber::suspend([
                        'type' => !empty($meta['reasoning']) ? 'thinking' : 'content',
                        'content' => $text,
                    ]);
                },
                $options
            );
        });

        try {
            $delta = $fiber->start();
            while ($fiber->isSuspended()) {
                yield 'data: ' . json_encode($delta, JSON_UNESCAPED_UNICODE) . "\n\n";
                $delta = $fiber->resume();
            }

            $result = $fiber->getReturn();
            $finishReason = $result->finishReason;
            $accumulatedToolCalls = $result->meta['tool_calls'] ?? [];
            $usage = $result->usage->toArray();

            if (!empty($usage['total_tokens'])) {
                yield 'data: ' . json_encode([
                    'type' => 'usage',
                    'tokens' => (int) $usage['total_tokens'],
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
            }
        } catch (\Throwable $e) {
            Log::error('AI基座流式调用失败', [
                'base_model_id' => $baseModelId,
                'error' => $e->getMessage(),
            ]);
            $exception = $e;
            $errorEvent = 'data: ' . json_encode([
                'type' => 'error',
                'message' => $this->retry->formatErrorMessage($e),
            ], JSON_UNESCAPED_UNICODE) . "\n\n";
        }

        return [
            'finish_reason' => $finishReason,
            'accumulated_tool_calls' => array_values($accumulatedToolCalls),
            'full_content' => $fullContent,
            'full_thinking' => $fullThinking,
            'usage' => $usage,
            'exception' => $exception,
            'error_event' => $errorEvent,
        ];
    }

    /**
     * 测试 API 连通性
     */
    public function testConnection(?int $modelId = null): array
    {
        $config = $this->loadModelConfig($modelId);
        if ($config === null) {
            return ['success' => false, 'message' => 'AI模型未配置，请先在模型管理中添加模型'];
        }

        try {
            // AI基座来源：用一次极短的对话验证基座到上游整条链路
            if ($this->isBaseConfig($config)) {
                if (empty($config['base_model_id'])) {
                    return ['success' => false, 'message' => '模型未关联 AI 基座，请在模型管理中重新同步'];
                }

                $this->baseBridge->chat((int) $config['base_model_id'], [
                    ['role' => 'user', 'content' => 'ping'],
                ], ['max_tokens' => 8, 'temperature' => 0]);

                return [
                    'success' => true,
                    'message' => 'AI 基座调用正常（模型：' . $config['model'] . '）',
                ];
            }

            $client = new Client(['timeout' => 10, 'verify' => false]);
            $endpoint = rtrim($config['api_base'], '/') . '/models';

            $response = $client->get($endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $config['api_key'],
                ],
            ]);

            $data = json_decode($response->getBody()->getContents(), true);
            $modelCount = count($data['data'] ?? []);

            return [
                'success' => true,
                'message' => '连接成功，可用模型数：' . $modelCount,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => '连接失败：' . $this->retry->formatErrorMessage($e),
            ];
        }
    }

    public function parseGeneratedFiles(string $content): array
    {
        $files = [];

        // 处理 AI 输出中可能出现的转义反引号 \`（部分 AI 模型会转义 markdown 特殊字符）
        $content = str_replace('\\`', '`', $content);

        $patterns = [
            // 标准格式：`path/to/file.php` + ```code```（允许路径前后有空格）
            '/`\s*([^`\r\n]+?\.\w+(?:\.\w+)*)\s*`\s*```[\w-]*\s*([\s\S]*?)```/u',
            // 宽松格式：文件路径：path/to/file.php + ```code```
            '/(?:文件路径|文件|路径|File(?:\s+Path)?)\s*[：:]\s*`?\s*([^\r\n`]+?\.\w+(?:\.\w+)*)\s*`?\s*```[\w-]*\s*([\s\S]*?)```/iu',
            // 标题格式：### app/Apps/xxx/file.php + ```code```（必须以 app/Apps/ 开头）
            '/(?:^|\R)#{1,6}\s*`?\s*((?:app\/Apps\/|app\\\\Apps\\\\)[^\r\n`]+?\.\w+(?:\.\w+)*)\s*`?\s*\R```[\w-]*\s*([\s\S]*?)```/u',
            // 标题格式：### xxx/yyy/file.ext + ```code```（任意含斜杠的相对路径）
            '/(?:^|\R)#{1,6}\s*`?\s*([^\r\n`]+?[\/\\\\][^\r\n`]+?\.\w+(?:\.\w+)*)\s*`?\s*\R```[\w-]*\s*([\s\S]*?)```/u',
            // 代码块语言位置带绝对路径：```C:/path/to/file.php
            '/```([a-zA-Z]:[\/\\\\][^\r\n`]+?\.\w+(?:\.\w+)*)\s*\R([\s\S]*?)```/u',
            // 代码块语言位置带相对路径：```php path/to/file.php 或 ```path/to/file.php
            '/```[\w-]*\s+([^\r\n`]+?[\/\\\\][^\r\n`]+?\.\w+(?:\.\w+)*)[^\r\n]*\s*\R([\s\S]*?)```/u',
            // 加粗路径：**path/to/file.php** + ```code```
            '/\*\*\s*([^\*\r\n]+?\.\w+(?:\.\w+)*)\s*\*\*\s*\R```[\w-]*\s*([\s\S]*?)```/u',
            // 代码块后跟路径声明：```code``` + 空行 + `path/to/file.php` 或 文件路径：
            '/```[\w-]*\s*([\s\S]*?)```\s*\R+(?:文件位置|文件路径|文件|路径|Path)\s*[：:]\s*`?\s*([^\r\n`]+?\.\w+(?:\.\w+)*)\s*`?/iu',
            // 双反引号包裹路径：``path/to/file.php`` + ```code```
            // 注意：`` 与 ``` 之间允许任意非 ``` 字符（含中文标点），避免全角冒号等破坏匹配
            '/``\s*([^`\r\n]+?\.\w+(?:\.\w+)*)\s*``.+\R```[\w-]*\s*([\s\S]*?)```/us',
            // 路径作为代码块内首行注释：```php\n// path/to/file.php\n<code>\n```
            '/```[\w-]*\s*\R?\/\/\s*([^\r\n`]+?\.\w+(?:\.\w+)*)\s*\R([\s\S]*?)```/u',
        ];

        foreach ($patterns as $pattern) {
            if (!preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                // 模式 8（代码块后跟路径）的捕获组顺序是 [code, path]，其他是 [path, content]
                // 通过路径包含斜杠和扩展名识别
                $candidate1 = $match[1] ?? '';
                $candidate2 = $match[2] ?? '';

                // 判断哪个是路径：包含 .扩展名 + / 或 \ 的为路径
                $looksLikePath1 = (preg_match('/\.\w+(?:\.\w+)*$/', $candidate1) && (str_contains($candidate1, '/') || str_contains($candidate1, '\\')));
                $looksLikePath2 = (preg_match('/\.\w+(?:\.\w+)*$/', $candidate2) && (str_contains($candidate2, '/') || str_contains($candidate2, '\\')));

                if ($looksLikePath1 && !$looksLikePath2) {
                    $path = $candidate1;
                    $fileContent = $candidate2;
                } elseif ($looksLikePath2 && !$looksLikePath1) {
                    $path = $candidate2;
                    $fileContent = $candidate1;
                } else {
                    // 两者都像或都不像，默认按 [path, content] 处理
                    $path = $candidate1;
                    $fileContent = $candidate2;
                }

                $path = trim($path);
                $fileContent = trim($fileContent);

                // 清理路径两侧的引号、空格、制表符
                $path = trim($path, '"\' \t`');

                // 过滤掉非文件路径（如纯变量名、无路径的文件名、含注释前缀的）
                if (!str_contains($path, '/') && !str_contains($path, '\\')) {
                    continue;
                }

                // 跳过明显非文件路径的匹配（如包含两个以上连续空格的描述性文字）
                if (preg_match('/\s{2,}/', $path)) {
                    continue;
                }

                // 过滤明显的注释行（路径以 // 开头，但实际不应作为路径）
                if (str_starts_with($path, '//') || str_starts_with($path, '#')) {
                    continue;
                }

                // 同一路径以最后出现的内容为准（避免被前面的低质量匹配覆盖）
                $files[$path] = [
                    'path' => $path,
                    'content' => $fileContent,
                ];
            }
        }

        return array_values($files);
    }

    public function normalizeGeneratedFilePath(string $filePath, ?string $projectRootPath = null): string
    {
        $normalizedPath = trim(str_replace('\\', '/', $filePath));

        if ($normalizedPath === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z]:\//', $normalizedPath) || str_starts_with($normalizedPath, '/')) {
            return str_replace('/', DIRECTORY_SEPARATOR, $normalizedPath);
        }

        if (str_starts_with($normalizedPath, 'app/Apps/')) {
            return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, base_path($normalizedPath));
        }

        if ($projectRootPath) {
            return str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                rtrim($projectRootPath, '/\\') . '/' . ltrim($normalizedPath, '/\\')
            );
        }

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, base_path($normalizedPath));
    }

    public function writeFiles(array $files, int $projectId): array
    {
        $results = [];
        $appsDir = base_path('app/Apps');
        $allowedPrefix = realpath($appsDir) ?: str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsDir);
        $normalizedAllowed = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $allowedPrefix);
        $projectRootPath = $projectId > 0 ? $this->resolveProjectRootPath($projectId) : null;

        foreach ($files as $file) {
            $filePath = $this->normalizeGeneratedFilePath($file['path'], $projectRootPath);
            $content = $file['content'];

            if ($filePath === '') {
                $results[] = [
                    'path' => $file['path'],
                    'status' => 'error',
                    'message' => '文件路径为空',
                ];
                continue;
            }

            // 规范化路径分隔符
            $filePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $filePath);

            $dir = dirname($filePath);
            $realDir = realpath($dir);

            // 目录不存在时先做字符串前缀安全校验，再创建目录
            if ($realDir === false) {
                $normalizedDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $dir);
                if (!str_starts_with($normalizedDir, $normalizedAllowed)) {
                    $results[] = [
                        'path' => $file['path'],
                        'status' => 'error',
                        'message' => '非法文件路径，只能写入 app/Apps/ 目录',
                    ];
                    continue;
                }

                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $realDir = realpath($dir);
            }

            // 二次验证 realpath 在允许范围内
            if ($realDir !== false) {
                $normalizedRealDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $realDir);
                if (!str_starts_with($normalizedRealDir, $normalizedAllowed)) {
                    $results[] = [
                        'path' => $file['path'],
                        'status' => 'error',
                        'message' => '非法文件路径，只能写入 app/Apps/ 目录',
                    ];
                    continue;
                }
            }

            // 写入前备份已有文件（is_new/backup 供文件变更撤销记录使用）
            $isNew = !file_exists($filePath);
            $backup = null;
            if (!$isNew) {
                $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
                if (!is_dir($backupDir)) {
                    mkdir($backupDir, 0755, true);
                }
                $relativePath = str_replace(base_path(), '', $filePath);
                $backupPath = $backupDir . '/' . str_replace(['/', '\\'], '_', $relativePath);
                copy($filePath, $backupPath);
                $backup = $backupPath;
            }

            // 写入文件
            try {
                file_put_contents($filePath, $content);
                $results[] = [
                    'path' => $file['path'],
                    'status' => 'success',
                    'message' => '写入成功',
                    'is_new' => $isNew,
                    'backup' => $backup,
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'path' => $file['path'],
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    private function resolveProjectRootPath(int $projectId): ?string
    {
        $project = Project::find($projectId);
        if (!$project || empty($project->app_id)) {
            return null;
        }

        return base_path('app/Apps/' . $this->appIdToDirectoryName($project->app_id));
    }

    private function appIdToDirectoryName(string $appId): string
    {
        return str_replace('_', '', ucwords(str_replace('.', '_', $appId), '_'));
    }
}
