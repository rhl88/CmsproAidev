<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Project;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\ProjectService;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AidevApiController extends Controller
{
    public function __construct(
        protected AidevService $aidevService,
        protected ProjectService $projectService
    ) {}

    public function chat(Request $request): array
    {
        $request->validate([
            'message' => 'required|string|max:200000',
            'project_id' => 'nullable|integer|exists:app_cmspro_aidev_projects,id',
        ]);

        if (!$this->aidevService->isConfigured()) {
            return ApiResponse::error(1001, 'AI服务未配置，请先在设置中填写API密钥');
        }

        $message = $request->input('message');
        $projectId = $request->input('project_id');
        $messages = $this->buildMessages($message, $projectId);

        // 调用 AI
        $response = $this->aidevService->chat($messages, null, $projectId);

        if (!$response['success']) {
            return ApiResponse::error(1002, $response['message']);
        }

        $aiContent = $response['content'];

        // 解析生成的文件
        $generatedFiles = $this->aidevService->parseGeneratedFiles($aiContent);

        // 写入文件
        $writeResults = [];
        if (!empty($generatedFiles)) {
            $writeResults = $this->aidevService->writeFiles($generatedFiles, $projectId ?? 0);
        }

        // 保存对话历史
        if ($projectId) {
            $this->projectService->addConversation($projectId, 'user', $message, [
                'tokens_used' => $response['usage']['prompt_tokens'] ?? 0,
            ]);

            $this->projectService->addConversation($projectId, 'assistant', $aiContent, [
                'generated_files' => array_column($writeResults, 'path'),
                'tokens_used' => $response['usage']['total_tokens'] ?? 0,
                'thinking_content' => $response['thinking'] ?? null,
            ]);
        }

        return ApiResponse::success([
            'content' => $aiContent,
            'thinking' => $response['thinking'] ?? null,
            'files' => $writeResults,
            'usage' => $response['usage'] ?? [],
            'duration' => $response['duration'] ?? 0,
        ]);
    }

    /**
     * 流式对话 API，返回 SSE 响应
     * SSE 数据格式按 type 分离：thinking / content / usage / error / [DONE]
     */
    public function chatStream(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:200000',
            'session_id' => 'nullable|integer',
            'project_id' => 'nullable|integer|exists:app_cmspro_aidev_projects,id',
            'model_id' => 'nullable|integer',
            'images' => 'nullable|array',
            'images.*' => 'string',
            'web_search' => 'nullable|integer|in:0,1',
        ]);

        $message = $request->input('message');
        $projectId = $request->input('project_id');
        $sessionId = $request->input('session_id');
        $modelId = $request->input('model_id');
        $images = $request->input('images', []);
        $webSearch = (int) $request->input('web_search', 0) === 1;

        // 加载 session：优先用 session_id；若没有 session_id 但有 project_id，查找项目的第一个 session
        if (!$sessionId && $projectId) {
            $session = \App\Apps\CmsproAidev\Models\Session::where('project_id', $projectId)->first();
            if ($session) {
                $sessionId = $session->id;
            }
        }

        // 如果 projectId 为空但 sessionId 有，从 session 反查 projectId
        if (!$projectId && $sessionId) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
            if ($session) {
                $projectId = $session->project_id;
            }
        }

        // 注：不再在此处做 isConfigured() 早返回，因为用户可能指定 model_id 使用模型自带 api_key
        // 配置缺失由 AidevService::chatStream 内部的 loadModelConfig 处理，会 yield 错误 SSE

        $messages = $this->buildMessages($message, $projectId, $sessionId, $modelId);

        // 更新会话的 model_id（用于判断后续对话是否需要重新发送 system prompt）
        // model_id=0 表示 Auto Mode（自动匹配模型），同样需要记录
        if ($sessionId && $modelId !== null) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
            if ($session && $session->model_id != $modelId) {
                $session->update(['model_id' => $modelId]);
            }
        }

        $generator = $this->aidevService->chatStream($messages, $modelId, $images, $projectId, $webSearch);
        $projectService = $this->projectService;
        $aidevService = $this->aidevService;

        return response()->stream(function () use ($generator, $projectId, $sessionId, $modelId, $message, $images, $projectService, $aidevService) {
            // 真停止：断开后脚本不猝死，走完落库逻辑；配合 connection_aborted() 停止消费 Generator
            ignore_user_abort(true);

            // 长工具执行（如 test）可能耗数十秒，解除 PHP max_execution_time 限制
            set_time_limit(0);

            // 安全清除输出缓冲，确保数据即时发送
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }
            @ob_implicit_flush(true);

            $fullContent = '';
            $fullThinking = '';
            $usage = null;
            $toolCallsLog = []; // 累积工具调用记录
            $fileChanges = []; // SOLO 模式：summary 事件携带的文件变更（工具路径）
            $plan = null; // SOLO 模式：todo_write 最终步骤清单（落库供历史回填）
            $doneReceived = false; // [DONE] 是否已收到（延迟到 file_changes 之后发送）
            $buffer = ''; // 用于处理跨 chunk 的不完整 SSE 行
            $aborted = false; // 客户端是否已断开（真停止）
            $streamError = null; // 流中错误消息（模型不可用/上游异常等，落库供历史回填）

            foreach ($generator as $chunk) {
                // 拼接缓冲，按行处理（兼容跨 chunk 的不完整行）
                $buffer .= $chunk;
                $lines = explode("\n", $buffer);
                // 最后一段可能是不完整行，保留到下次处理
                $buffer = array_pop($lines);

                foreach ($lines as $line) {
                    if ($this->emitTypedSse($line, $fullContent, $fullThinking, $usage, $toolCallsLog, $fileChanges, $plan, $streamError) === 'done') {
                        $doneReceived = true;
                    }
                    @ob_flush();
                    @flush();
                    // 真停止：客户端断开后立即停止消费 Generator（工具循环随之停止，后续文件不再写入）
                    if (connection_aborted()) {
                        $aborted = true;
                        break 2;
                    }
                }
            }

            // 处理 buffer 中残留的最后一段
            if ($buffer !== '' && !$aborted) {
                if ($this->emitTypedSse($buffer, $fullContent, $fullThinking, $usage, $toolCallsLog, $fileChanges, $plan, $streamError) === 'done') {
                    $doneReceived = true;
                }
                @ob_flush();
                @flush();
            }

            // 有内容、思考过程、工具调用或流中错误时保存（避免工具调用/错误场景下丢失对话记录）
            if (!empty($fullContent) || !empty($fullThinking) || !empty($toolCallsLog) || $streamError !== null) {
                // 如果没有项目 ID，自动创建一个临时项目，确保对话和文件能保存
                if (!$projectId) {
                    try {
                        $project = $projectService->create([
                            'name' => mb_substr($message, 0, 30) ?: '临时项目',
                            'app_id' => '',
                            'description' => '自动创建的临时项目',
                        ]);
                        $projectId = $project->id;
                        // 项目创建时会自动创建默认会话，回填 sessionId
                        if (!$sessionId) {
                            $session = \App\Apps\CmsproAidev\Models\Session::where('project_id', $projectId)->first();
                            if ($session) {
                                $sessionId = $session->id;
                            }
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('创建临时项目失败', [
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                // 解析并写入文件
                $generatedFiles = $aidevService->parseGeneratedFiles($fullContent);
                $writeResults = [];
                if (!empty($generatedFiles)) {
                    $writeResults = $aidevService->writeFiles($generatedFiles, (int) $projectId);
                }

                // 兜底路径（代码块解析写入）的文件变更并入收集箱
                foreach ($writeResults as $writeResult) {
                    if (($writeResult['status'] ?? '') === 'success') {
                        $fileChanges[] = [
                            'action' => !empty($writeResult['is_new']) ? 'create' : 'update',
                            'path' => $writeResult['path'],
                            'backup' => $writeResult['backup'] ?? null,
                        ];
                    }
                }

                // 工具调用过程不再拼接 Markdown：历史回填由 tool_logs 结构化重建，保证与实时流同构
                $contentToSave = $fullContent;
                // 流中错误追加到正文尾部（前端实时渲染错误卡片，历史回填同样可见，保证一致性）
                if ($streamError !== null) {
                    $errorBlock = '> ⚠️ **模型调用失败**：' . $streamError;
                    $contentToSave = $contentToSave === '' ? $errorBlock : rtrim($contentToSave) . "\n\n" . $errorBlock;
                }

                // 保存对话
                $assistantConversation = null;
                $modelUsed = $modelId ? (\App\Apps\CmsproAidev\Models\ModelConfig::find($modelId)?->model) : null;
                if ($projectId) {
                    $projectService->addConversation($projectId, 'user', $message, [
                        'session_id' => $sessionId,
                        'input_images' => $images ?: null,
                        'tokens_used' => 0,
                    ]);
                    $assistantConversation = $projectService->addConversation($projectId, 'assistant', $contentToSave, [
                        'session_id' => $sessionId,
                        'model' => $modelUsed,
                        'thinking_content' => $fullThinking ?: null,
                        'generated_files' => array_column($writeResults, 'path'),
                        'tokens_used' => $usage['total_tokens'] ?? 0,
                        'plan' => $plan ?: null,
                    ]);
                }

                // 更新会话 token 累计
                if ($sessionId) {
                    try {
                        app(\App\Apps\CmsproAidev\Services\MemoryService::class)
                            ->updateSessionTokenCount((int) $sessionId);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::debug('会话token累计失败', ['error' => $e->getMessage()]);
                    }
                }

                // 记录会话记忆（用户消息 + AI 回复）
                if ($sessionId && !empty($message)) {
                    try {
                        app(\App\Apps\CmsproAidev\Services\RagService::class)
                            ->addMemory((int) $sessionId, $message, 'qa');
                        if (!empty($fullContent)) {
                            app(\App\Apps\CmsproAidev\Services\RagService::class)
                                ->addMemory((int) $sessionId, mb_substr($fullContent, 0, 500), 'qa');
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::debug('记忆记录失败', ['error' => $e->getMessage()]);
                    }
                }

                // 自动标题：首轮对话且标题为「新会话」时，用首条用户消息生成
                if ($sessionId && !empty($message)) {
                    try {
                        $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
                        if ($session && ($session->title === '新会话' || str_starts_with($session->title, '新会话'))) {
                            $session->update(['title' => app(\App\Apps\CmsproAidev\Services\MemoryService::class)
                                ->generateTitleFromMessage($message)]);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::debug('自动标题生成失败', ['error' => $e->getMessage()]);
                    }
                }

                // SOLO 模式：工具调用日志落库（回填重建活动流面板）
                if (!empty($toolCallsLog) && $assistantConversation) {
                    try {
                        $savedToolLogs = app(\App\Apps\CmsproAidev\Services\ToolLogService::class)
                            ->saveLogs($sessionId, (int) $assistantConversation->id, $toolCallsLog);
                        // 工具审批：推送日志 id/call_id 映射事件（前端审批卡片据此绑定 log_id 激活批准/拒绝按钮）
                        if (!empty($savedToolLogs)) {
                            echo 'data: ' . json_encode([
                                'type' => 'tool_logs_saved',
                                'conversation_id' => $assistantConversation->id,
                                'logs' => array_map(fn ($log) => [
                                    'id' => $log->id,
                                    'call_id' => $log->call_id,
                                    'name' => $log->name,
                                    'status' => $log->status,
                                ], $savedToolLogs),
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                            @ob_flush();
                            @flush();
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('工具日志落库失败', ['error' => $e->getMessage()]);
                    }
                }

                // SOLO 模式：落库文件变更记录，并向前端发送带 id 的 file_changes 事件（激活撤销/保存按钮）
                if (!empty($fileChanges) && $assistantConversation) {
                    try {
                        $savedChanges = app(\App\Apps\CmsproAidev\Services\FileChangeService::class)
                            ->recordChanges((int) $projectId, (int) $assistantConversation->id, $fileChanges);
                        if (!empty($savedChanges)) {
                            echo 'data: ' . json_encode([
                                'type' => 'file_changes',
                                'conversation_id' => $assistantConversation->id,
                                'changes' => $savedChanges,
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                            @ob_flush();
                            @flush();
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('文件变更记录失败', ['error' => $e->getMessage()]);
                    }
                }
            }

            // 对话已落库：推送 saved 事件（携带消息 id 与统计），前端原位打标记补操作栏，
            // 免去流结束后全量 loadHistory 重建消息列表（无感完成，避免整屏闪烁）
            if ($assistantConversation) {
                echo 'data: ' . json_encode([
                    'type' => 'saved',
                    'conversation_id' => $assistantConversation->id,
                    'tokens_used' => (int) ($usage['total_tokens'] ?? 0),
                    'model' => $modelUsed,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                @ob_flush();
                @flush();
            }

            // [DONE] 延迟到 file_changes 事件之后发送
            if ($doneReceived) {
                echo 'data: [DONE]' . "\n\n";
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 手动压缩当前会话上下文
     */
    public function compressSession(Request $request): array
    {
        $request->validate([
            'session_id' => 'required|integer',
        ]);

        $sessionId = (int) $request->input('session_id');
        $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
        if (!$session) {
            return ApiResponse::error(400, '会话不存在');
        }

        // 读取全部历史
        $history = \App\Apps\CmsproAidev\Models\Conversation::where('session_id', $sessionId)
            ->orderBy('id', 'asc')
            ->get(['role', 'content']);

        $historyMessages = $history->map(fn ($item) => ['role' => $item['role'], 'content' => $item['content']])->all();

        $compactor = app(\App\Apps\CmsproAidev\Services\ContextCompactorService::class);
        $summary = $session->summary ?? '';

        if (!$summary && !empty($historyMessages)) {
            try {
                $summaryMessages = $compactor->buildSummaryMessages($historyMessages);
                $response = $this->aidevService->chat($summaryMessages, null, $session->project_id);
                if ($response['success']) {
                    $summary = $compactor->extractSummary($response['content'] ?? '');
                }
            } catch (\Throwable $e) {
                return ApiResponse::error(500, '压缩失败：' . $e->getMessage());
            }
            $session->update(['summary' => $summary]);
        }

        return ApiResponse::success([
            'session_id' => $sessionId,
            'summary' => $summary,
            'compressed' => !empty($summary),
        ]);
    }

    /**
     * 解析上游 SSE 行并按 type 重新组装输出
     * - delta.reasoning_content -> type=thinking
     * - delta.content           -> type=content
     * - usage.total_tokens      -> type=usage
     * - error.message           -> type=error
     * - tool_call/tool_result   -> 透传并累积到 toolCallsLog
     * - summary                 -> 透传并收集文件变更到 fileChanges
     * - [DONE]                  -> 返回 'done' 标记，由调用方在 file_changes 事件之后统一发送
     *
     * @return string|null 'done' 表示收到 [DONE]，null 表示正常处理
     */
    private function emitTypedSse(string $line, string &$fullContent, string &$fullThinking, ?array &$usage, array &$toolCallsLog, array &$fileChanges, ?array &$plan = null, ?string &$streamError = null): ?string
    {
        $line = trim($line);
        if (empty($line) || !str_starts_with($line, 'data: ')) {
            return null;
        }
        $jsonStr = substr($line, 6);
        if ($jsonStr === '[DONE]') {
            return 'done';
        }
        $json = json_decode($jsonStr, true);
        if (!is_array($json)) {
            return null;
        }

        // SOLO 模式计划事件：透传给前端（渲染计划卡片）并记录最终清单（落库供历史回填）
        if (isset($json['type']) && $json['type'] === 'plan_update') {
            echo 'data: ' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            if (ob_get_level()) { ob_flush(); }
            flush();
            if (!empty($json['todos']) && is_array($json['todos'])) {
                $plan = $json['todos'];
            }
            return null;
        }

        // SOLO 模式汇总事件：透传给前端（渲染完成报告卡片）并收集文件变更
        if (isset($json['type']) && $json['type'] === 'summary') {
            echo 'data: ' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            if (ob_get_level()) { ob_flush(); }
            flush();
            foreach ($json['file_changes'] ?? [] as $change) {
                if (!empty($change['path'])) {
                    $fileChanges[] = $change;
                }
            }
            return null;
        }

        // 工具调用类型：透传给前端并累积到日志
        if (isset($json['type']) && in_array($json['type'], ['tool_call', 'tool_result', 'tool_approval'])) {
            echo 'data: ' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            if (ob_get_level()) { ob_flush(); }
            flush();

            if ($json['type'] === 'tool_call') {
                $toolCallsLog[] = [
                    'type' => 'tool_call',
                    'name' => $json['name'] ?? '',
                    'arguments' => $json['arguments'] ?? [],
                    'call_id' => $json['call_id'] ?? '',
                ];
            } elseif ($json['type'] === 'tool_approval') {
                $toolCallsLog[] = [
                    'type' => 'tool_approval',
                    'name' => $json['name'] ?? '',
                    'arguments' => $json['arguments'] ?? [],
                    'call_id' => $json['call_id'] ?? '',
                ];
            } else {
                $toolCallsLog[] = [
                    'type' => 'tool_result',
                    'call_id' => $json['call_id'] ?? '',
                    'name' => $json['name'] ?? '',
                    'result' => $json['result'] ?? null,
                    'error' => $json['error'] ?? null,
                    'success' => $json['success'] ?? false,
                    'pending_approval' => !empty($json['pending_approval']),
                ];
            }
            return null;
        }

        // typed 格式：processStreamRound 已将数据解析为 type 分离格式
        if (isset($json['type'])) {
            if ($json['type'] === 'error' && isset($json['message'])) {
                $streamError = (string) $json['message'];
                echo 'data: ' . json_encode(['type' => 'error', 'message' => $json['message']]) . "\n\n";
                return null;
            }
            // 收尾总结失败：仅透传前端（温和提示），不计入 streamError 落库——主体内容已完整
            if ($json['type'] === 'finalize_error' && isset($json['message'])) {
                echo 'data: ' . json_encode(['type' => 'finalize_error', 'message' => $json['message']]) . "\n\n";
                return null;
            }
            if ($json['type'] === 'thinking' && isset($json['content'])) {
                $fullThinking .= $json['content'];
                echo 'data: ' . json_encode($json) . "\n\n";
                return null;
            }
            if ($json['type'] === 'content' && isset($json['content'])) {
                $fullContent .= $json['content'];
                echo 'data: ' . json_encode($json) . "\n\n";
                return null;
            }
            if ($json['type'] === 'usage' && isset($json['tokens'])) {
                $usage['total_tokens'] = (int) $json['tokens'];
                echo 'data: ' . json_encode($json) . "\n\n";
                return null;
            }
        }

        // 兼容原始 API 响应格式（有 choices 字段）
        if (isset($json['error']['message'])) {
            $streamError = (string) $json['error']['message'];
            echo 'data: ' . json_encode(['type' => 'error', 'message' => $json['error']['message']]) . "\n\n";
            return null;
        }
        $delta = $json['choices'][0]['delta'] ?? [];
        $thinkingDelta = $delta['reasoning_content'] ?? ($delta['reasoning'] ?? '');
        if (is_string($thinkingDelta) && $thinkingDelta !== '') {
            $fullThinking .= $thinkingDelta;
            echo 'data: ' . json_encode(['type' => 'thinking', 'content' => $thinkingDelta]) . "\n\n";
        }
        if (!empty($delta['content'])) {
            $fullContent .= $delta['content'];
            echo 'data: ' . json_encode(['type' => 'content', 'content' => $delta['content']]) . "\n\n";
        }
        if (isset($json['usage']['total_tokens'])) {
            $usage['total_tokens'] = (int) $json['usage']['total_tokens'];
            echo 'data: ' . json_encode(['type' => 'usage', 'tokens' => $usage['total_tokens']]) . "\n\n";
        }
    }

    /**
     * 查询工具调用日志（历史回填重建活动流面板用）
     * 支持 conversation_id（单条）或 conversation_ids（逗号分隔批量，按消息分组返回）
     */
    public function toolLogs(Request $request): array
    {
        $request->validate([
            'conversation_id' => 'nullable|integer',
            'conversation_ids' => 'nullable|string|max:5000',
        ]);

        $idsParam = (string) $request->input('conversation_ids', '');
        $ids = [];
        if ($idsParam !== '') {
            $ids = array_filter(array_map('intval', explode(',', $idsParam)));
        } else {
            $singleId = (int) $request->input('conversation_id', 0);
            if ($singleId > 0) {
                $ids = [$singleId];
            }
        }
        if (empty($ids)) {
            return ApiResponse::error(400, '请提供 conversation_id 或 conversation_ids 参数');
        }

        return ApiResponse::success(
            app(\App\Apps\CmsproAidev\Services\ToolLogService::class)->getByConversationIds($ids)
        );
    }

    /**
     * 构建对话上下文消息，含历史截断
     * 优先按 session_id 加载历史，回退到 project_id
     */
    private function buildMessages(string $message, ?int $projectId, ?int $sessionId = null, ?int $modelId = null): array
    {
        $projectContext = '';

        if ($projectId) {
            $project = Project::find($projectId);
            if ($project) {
                $appName = $this->projectService->appIdToDirectoryName($project->app_id);
                $projectContext = "当前项目信息（必须严格遵守）：\n";
                $projectContext .= "- 项目名称：{$project->name}\n";
                $projectContext .= "- 应用ID（app_id）：{$project->app_id}\n";
                $projectContext .= "- 目录名：{$appName}\n";
                $projectContext .= "- 所有文件必须生成在 app/Apps/{$appName}/ 目录下\n";
                $projectContext .= "- 严禁编造或使用其他 app_id 和目录名\n";
                if (!empty($project->description)) {
                    $projectContext .= "- 项目描述：{$project->description}\n";
                }
            }
        }

        $maxRounds = 20;   // 保留最近20轮对话
        $maxChars = 30000; // 约8k token估算

        if ($sessionId) {
            $history = Conversation::where('session_id', $sessionId)
                ->orderBy('id', 'desc')
                ->limit($maxRounds * 2)
                ->get(['role', 'content'])
                ->reverse()
                ->values();
        } elseif ($projectId) {
            $history = Conversation::where('project_id', $projectId)
                ->orderBy('create_time', 'desc')
                ->limit($maxRounds * 2)
                ->get(['role', 'content'])
                ->reverse()
                ->values();
        } else {
            $history = collect();
        }

        $messages = [];

        // 同一会话+同一模型下，有历史消息时不重复发送 system prompt（节省 token）
        $needSystemPrompt = true;
        if ($sessionId && $modelId && $history->isNotEmpty()) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
            if ($session && $session->model_id == $modelId) {
                $needSystemPrompt = false;
            }
        }

        if ($needSystemPrompt) {
            $messages[] = ['role' => 'system', 'content' => $this->aidevService->getSystemPrompt($projectContext, $this->extractSkillNames($message))];
        }

        // 已持久化历史转为消息数组
        $historyMessages = [];
        foreach ($history as $item) {
            $historyMessages[] = ['role' => $item['role'], 'content' => $item['content']];
        }

        // RAG 记忆：查询会话历史记忆，注入为上下文（失败不影响对话）
        $ragContext = '';
        if ($sessionId) {
            try {
                $memories = app(\App\Apps\CmsproAidev\Services\RagService::class)
                    ->search($sessionId, $message, 5);
                if (!empty($memories)) {
                    $ragContext = "\n\n## 相关历史记忆\n";
                    foreach ($memories as $m) {
                        $ragContext .= "- " . $m['content'] . "\n";
                    }
                }
            } catch (\Throwable $e) {
                // RAG 失败不影响对话
            }
        }

        // 上下文压缩：消息超过阈值时自动压缩（保留最近 N 轮 + 摘要）
        if (!empty($historyMessages)) {
            $compactor = app(\App\Apps\CmsproAidev\Services\ContextCompactorService::class);
            if ($compactor->shouldCompact($historyMessages)) {
                $summary = '';
                $session = $sessionId ? \App\Apps\CmsproAidev\Models\Session::find($sessionId) : null;
                if ($session && $session->summary) {
                    // 已有历史摘要，直接复用
                    $summary = $session->summary;
                } else {
                    // 交给 AI 生成摘要（失败时回退截断）
                    try {
                        $summaryMessages = $compactor->buildSummaryMessages($historyMessages);
                        $summaryResponse = $this->aidevService->chat($summaryMessages, null, $projectId);
                        if ($summaryResponse['success']) {
                            $summary = $compactor->extractSummary($summaryResponse['content'] ?? '');
                        }
                    } catch (\Throwable $e) {
                        $summary = '';
                    }
                    // 保存摘要到会话
                    if ($session && $summary) {
                        $session->update(['summary' => $summary]);
                    }
                }
                if ($summary) {
                    $kept = $compactor->preserveLastRounds($historyMessages, 1);
                    $historyMessages = array_merge(
                        [['role' => 'system', 'content' => "以下是本会话早前对话的摘要（已压缩）：\n" . $summary]],
                        $kept
                    );
                }
            }
        }

        $totalChars = 0;
        foreach ($historyMessages as $item) {
            $totalChars += mb_strlen($item['content']);
            if ($totalChars > $maxChars) {
                break;
            }
            $messages[] = ['role' => $item['role'], 'content' => $item['content']];
        }

        // 注入 RAG 记忆上下文（追加到 system prompt 之后、user 消息之前）
        if ($ragContext !== '') {
            $messages[] = ['role' => 'system', 'content' => $ragContext];
        }

        $messages[] = ['role' => 'user', 'content' => $message];
        return $messages;
    }

    /**
     * 从用户消息中提取引用的技能名称
     */
    private function extractSkillNames(string $message): array
    {
        $enabledSkills = Skill::where('enabled', 1)->pluck('name')->toArray();
        $found = [];

        foreach ($enabledSkills as $skillName) {
            // 使用词边界匹配，避免部分匹配
            if (preg_match('/\b' . preg_quote($skillName, '/') . '\b/i', $message)) {
                $found[] = $skillName;
            }
        }

        return $found;
    }

    public function projects(): array
    {
        $projects = $this->projectService->list();
        return ApiResponse::success($projects);
    }

    /**
     * 获取系统中已安装的应用列表（用于导入）
     * 排除系统应用与 AI开发助手 自身（导入自身或系统应用可能导致框架损坏）
     */
    public function installedApps(): array
    {
        $apps = [];
        $appsDir = base_path('app/Apps');

        if (!is_dir($appsDir)) {
            return ApiResponse::success($apps);
        }

        // 从 apps 表读取系统应用标记（is_system），目录中无记录的应用视为非系统应用
        $systemAppIds = \App\Models\AppModel::where('is_system', 1)
            ->pluck('app_id')
            ->all();
        $systemAppIds[] = 'cmspro.aidev'; // AI开发助手自身禁止导入

        $dirs = scandir($appsDir);
        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            $manifestPath = $appsDir . '/' . $dir . '/manifest.json';
            if (!file_exists($manifestPath)) {
                continue;
            }

            $manifest = json_decode(file_get_contents($manifestPath), true);
            if (!$manifest) {
                continue;
            }

            $appId = $manifest['id'] ?? '';
            if (in_array($appId, $systemAppIds, true)) {
                continue;
            }

            $apps[] = [
                'app_id' => $appId,
                'name' => $manifest['name'] ?? $dir,
                'description' => $manifest['description'] ?? '',
                'version' => $manifest['version'] ?? '',
                'directory' => $dir,
            ];
        }

        return ApiResponse::success($apps);
    }

    public function createProject(Request $request): array
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'app_id' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:500',
        ]);

        $project = $this->projectService->create($request->all());
        return ApiResponse::success($project);
    }

    public function updateProject(Request $request, $id): array
    {
        $request->validate([
            'name' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'status' => 'nullable|integer|in:0,1,2',
        ]);

        $result = $this->projectService->update($id, $request->only(['name', 'description', 'status']));
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '更新失败');
    }

    public function deleteProject($id): array
    {
        $result = $this->projectService->delete($id);
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '删除失败');
    }

    public function conversations($id): array
    {
        $project = $this->projectService->find($id);
        if (!$project) {
            return ApiResponse::error(400, '项目不存在');
        }

        $conversations = $project->conversations()
            ->orderBy('create_time', 'asc')
            ->get(['id', 'role', 'content', 'generated_files', 'plan', 'create_time'])
            ->map(function ($item) {
                $item->generated_files = $item->generated_files ?? [];
                $item->plan = $item->plan ?? [];
                return $item;
            })
            ->toArray();

        return ApiResponse::success($conversations);
    }

    /**
     * 删除对话消息及其回复
     * - 删除用户消息时，同时删除紧随其后的 AI 回复
     * - 删除 AI 消息时，仅删除该条消息
     *
     * 注意：使用 id（自增主键）而非 create_time 来确定消息顺序，
     * 因为 timestamp 字段精度为秒级，同一秒内插入的多条消息无法通过 create_time 区分先后。
     */
    public function deleteConversation($id): array
    {
        $conversation = Conversation::find($id);
        if (!$conversation) {
            return ApiResponse::error(400, '对话记录不存在');
        }

        $deletedIds = [$id];

        // 如果删除的是用户消息，同时删除紧随其后的 AI 回复（按 id 升序取下一条 assistant 消息）
        if ($conversation->role === 'user') {
            $reply = Conversation::where('project_id', $conversation->project_id)
                ->where('id', '>', $conversation->id)
                ->where('role', 'assistant')
                ->orderBy('id', 'asc')
                ->first();

            if ($reply) {
                $deletedIds[] = $reply->id;
                $reply->delete();
            }
        }

        $conversation->delete();

        return ApiResponse::success([
            'deleted_ids' => $deletedIds,
        ]);
    }

    /**
     * 重新生成 AI 回复
     * 找到指定 assistant 消息的上一条 user 消息，删除原 AI 回复后重新调用 AI
     */
    public function regenerate(Request $request, $id): array
    {
        $conversation = Conversation::find($id);
        if (!$conversation || $conversation->role !== 'assistant') {
            return ApiResponse::error(400, '消息不存在或非AI回复');
        }

        $sessionId = $conversation->session_id;
        $projectId = $conversation->project_id;

        // 找到上一条用户消息
        $userMessage = Conversation::where('session_id', $sessionId)
            ->where('id', '<', $id)
            ->where('role', 'user')
            ->orderBy('id', 'desc')
            ->first();

        if (!$userMessage) {
            return ApiResponse::error(400, '找不到对应的用户消息');
        }

        // 删除原 AI 回复
        $conversation->delete();

        // 重新调用 AI（非流式）
        $messages = $this->buildMessages($userMessage->content, $projectId, $sessionId);
        $response = $this->aidevService->chat($messages, null, $projectId);

        if (!$response['success']) {
            return ApiResponse::error(1002, $response['message']);
        }

        $aiContent = $response['content'];
        $generatedFiles = $this->aidevService->parseGeneratedFiles($aiContent);
        $writeResults = [];
        if (!empty($generatedFiles)) {
            $writeResults = $this->aidevService->writeFiles($generatedFiles, $projectId ?? 0);
        }

        // 保存新的 AI 回复
        $this->projectService->addConversation($projectId ?? 0, 'assistant', $aiContent, [
            'session_id' => $sessionId,
            'generated_files' => array_column($writeResults, 'path'),
            'tokens_used' => $response['usage']['total_tokens'] ?? 0,
        ]);

        return ApiResponse::success([
            'content' => $aiContent,
            'files' => $writeResults,
            'usage' => $response['usage'] ?? [],
        ]);
    }

    /**
     * 编辑用户消息后重发
     * 更新用户消息内容，删除该消息之后的所有消息，重新调用 AI
     */
    public function editMessage(Request $request, $id): array
    {
        $request->validate([
            'content' => 'required|string|max:200000',
        ]);

        $conversation = Conversation::find($id);
        if (!$conversation || $conversation->role !== 'user') {
            return ApiResponse::error(400, '消息不存在或非用户消息');
        }

        $sessionId = $conversation->session_id;
        $projectId = $conversation->project_id;

        // 更新消息内容
        $conversation->update(['content' => $request->input('content')]);

        // 删除该消息之后的所有消息
        Conversation::where('session_id', $sessionId)
            ->where('id', '>', $id)
            ->delete();

        // 重新调用 AI
        $messages = $this->buildMessages($request->input('content'), $projectId, $sessionId);
        $response = $this->aidevService->chat($messages, null, $projectId);

        if (!$response['success']) {
            return ApiResponse::error(1002, $response['message']);
        }

        $aiContent = $response['content'];
        $generatedFiles = $this->aidevService->parseGeneratedFiles($aiContent);
        $writeResults = [];
        if (!empty($generatedFiles)) {
            $writeResults = $this->aidevService->writeFiles($generatedFiles, $projectId ?? 0);
        }

        // 保存新的 AI 回复
        $this->projectService->addConversation($projectId ?? 0, 'assistant', $aiContent, [
            'session_id' => $sessionId,
            'generated_files' => array_column($writeResults, 'path'),
            'tokens_used' => $response['usage']['total_tokens'] ?? 0,
        ]);

        return ApiResponse::success([
            'content' => $aiContent,
            'files' => $writeResults,
            'usage' => $response['usage'] ?? [],
        ]);
    }

    /**
     * 导出项目对话记录为 ZIP（每个会话一个 MD 文件）
     */
    public function exportConversations($id)
    {
        $project = $this->projectService->find($id);
        if (!$project) {
            return ApiResponse::error(400, '项目不存在');
        }

        $sessions = $project->sessions()->orderBy('id', 'asc')->get();

        // 创建临时 ZIP 文件
        $zip = new \ZipArchive();
        $zipFilename = tempnam(sys_get_temp_dir(), 'aidev_export_') . '.zip';

        if ($zip->open($zipFilename, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ApiResponse::error(500, '创建 ZIP 文件失败');
        }

        foreach ($sessions as $session) {
            $conversations = Conversation::where('session_id', $session->id)
                ->orderBy('id', 'asc')
                ->get(['role', 'content', 'thinking_content', 'model', 'tokens_used', 'create_time']);

            $md = $this->buildExportMd($session->title ?? ('会话 #' . $session->id), $conversations);

            $entryName = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}_-]/u', '_', $session->title ?? ('session_' . $session->id)) . '.md';
            $zip->addFromString($entryName, $md);
        }

        $zip->close();

        $downloadName = 'conversations_' . preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}]/u', '_', $project->name) . '_' . date('Ymd_His') . '.zip';
        $downloadName = preg_replace('/\s+/', '_', $downloadName);

        return response()->download($zipFilename, $downloadName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * 生成会话 Markdown 内容（导出用）
     */
    private function buildExportMd(string $title, $conversations): string
    {
        $md = "# {$title} - 对话记录\n\n";
        $md .= "> 导出时间：" . date('Y-m-d H:i:s') . "\n\n---\n\n";

        foreach ($conversations as $item) {
            $role = $item['role'] === 'user' ? '## 用户' : '## AI助手';
            $md .= $role . "\n\n";

            if (!empty($item['thinking_content'])) {
                $md .= "<details>\n<summary>思考过程</summary>\n\n" . $item['thinking_content'] . "\n\n</details>\n\n";
            }

            $md .= $item['content'] . "\n\n";

            $meta = [];
            if (!empty($item['model'])) {
                $meta[] = '模型：' . $item['model'];
            }
            if (!empty($item['tokens_used'])) {
                $meta[] = '消耗：' . $item['tokens_used'] . ' tokens';
            }
            if (!empty($meta)) {
                $md .= '> ' . implode(' | ', $meta) . "\n\n";
            }

            $md .= "---\n\n";
        }

        return $md;
    }

    // settings() 和 saveSettings() 已移至 SettingApiController

    /**
     * 测试 API 连通性
     */
    public function testConnection(Request $request): array
    {
        $modelId = $request->input('model_id') ? (int) $request->input('model_id') : null;
        $result = $this->aidevService->testConnection($modelId);
        return ApiResponse::success($result);
    }

    /**
     * 取消正在执行的工具调用
     */
    public function cancelTool(Request $request): array
    {
        $request->validate([
            'call_id' => 'required|string',
        ]);

        $callId = $request->input('call_id');
        ToolService::markCancel($callId);

        return ApiResponse::success(['call_id' => $callId, 'cancelled' => true]);
    }

    /**
     * 工具调用审批（批准执行 / 拒绝）
     *
     * 仅 pending_approval 状态的日志可审批：
     * - approve：解析会话项目上下文后立即执行工具，回写结果并把文件变更落库（激活撤销/保存）
     * - reject：标记 rejected 与拒绝原因
     * 前端在收到审批结果后携带工具结果/拒绝信息自动续跑对话
     */
    public function approveTool(Request $request, $id): array
    {
        $request->validate([
            'decision' => 'required|string|in:approve,reject',
            'reason' => 'nullable|string|max:500',
        ]);

        $log = \App\Apps\CmsproAidev\Models\ToolLog::find((int) $id);
        if (!$log) {
            return ApiResponse::error(400, '工具调用记录不存在');
        }

        // 幂等：非挂起状态直接返回当前状态，不重复执行
        if ($log->status !== \App\Apps\CmsproAidev\Models\ToolLog::STATUS_PENDING_APPROVAL) {
            return ApiResponse::success([
                'log_id' => $log->id,
                'status' => $log->status,
                'skipped' => true,
            ]);
        }

        if ($request->input('decision') === 'reject') {
            $log->update([
                'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_REJECTED,
                'error' => $request->input('reason') ?: '用户拒绝执行',
            ]);
            return ApiResponse::success([
                'log_id' => $log->id,
                'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_REJECTED,
            ]);
        }

        // 批准：从会话反查项目上下文（会话缺失时回退 0，走工具默认根路径）
        $projectId = 0;
        if ($log->session_id) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($log->session_id);
            if ($session) {
                $projectId = (int) $session->project_id;
            }
        }

        $toolService = app(ToolService::class);
        if ($log->session_id) {
            $toolService->setSessionId((int) $log->session_id);
        }
        $result = $toolService->executeTool($log->name, $log->arguments ?? [], $projectId);

        $log->update([
            'result' => !empty($result['success']) ? ($result['result'] ?? null) : null,
            'success' => (bool) ($result['success'] ?? false),
            'error' => empty($result['success']) ? ($result['error'] ?? '执行失败') : null,
            'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_DONE,
        ]);

        // 批准执行的文件写入/删除同步落变更记录（与流式链路 trackToolActivity 同构，激活撤销/保存按钮）
        $savedChanges = [];
        if (in_array($log->name, ['file_write', 'file_delete'], true)
            && !empty($result['success']) && !empty($result['path'])) {
            try {
                $savedChanges = app(\App\Apps\CmsproAidev\Services\FileChangeService::class)
                    ->recordChanges($projectId, (int) $log->conversation_id, [[
                        'action' => $log->name === 'file_delete'
                            ? 'delete'
                            : (empty($result['backup']) ? 'create' : 'update'),
                        'path' => $result['path'],
                        'backup' => $result['backup'] ?? null,
                        'lines_added' => (int) ($result['lines_added'] ?? 0),
                        'lines_deleted' => (int) ($result['lines_deleted'] ?? 0),
                    ]]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('审批执行文件变更记录失败', ['error' => $e->getMessage()]);
            }
        }

        return ApiResponse::success([
            'log_id' => $log->id,
            'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_DONE,
            'success' => (bool) ($result['success'] ?? false),
            'error' => empty($result['success']) ? ($result['error'] ?? '执行失败') : null,
            'result' => !empty($result['success']) ? ($result['result'] ?? null) : null,
            'changes' => $savedChanges,
        ]);
    }

    // fileTree(), fileRead(), fileSave(), resolveSecurePath(), scanDirectory() 已移至 FileApiController

    // runArtisan(), artisanCommands(), ARTISAN_WHITELIST 已移至 ArtisanApiController
}

