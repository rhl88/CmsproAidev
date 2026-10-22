<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\Agent;
use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Project;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\GitService;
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
        protected ProjectService $projectService,
        protected GitService $gitService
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
            'agent_id' => 'nullable|integer',
            'approval_mode' => 'nullable|string|in:manual,auto',
            'attachments' => 'nullable|array',
            'attachments.*' => 'string|max:500',
        ]);

        $message = $request->input('message');
        $attachments = $request->input('attachments', []);
        $projectId = $request->input('project_id');
        $sessionId = $request->input('session_id');
        $modelId = $request->input('model_id');
        $images = $request->input('images', []);
        $webSearch = (int) $request->input('web_search', 0) === 1;
        $agentId = $request->input('agent_id') !== null ? (int) $request->input('agent_id') : null;
        // 会话级命令批准控制：manual=手动批准（默认）/ auto=自动通过
        $approvalMode = (string) $request->input('approval_mode', 'manual');

        // 激活智能体：影响系统提示词追加与工具集过滤（禁用的智能体按通用助手处理）
        $agent = null;
        if ($agentId !== null && $agentId > 0) {
            $agent = Agent::where('id', $agentId)->where('enabled', 1)->first();
        }
        $this->aidevService->setActiveAgent($agent);

        // 加载 session：优先用 session_id；若没有 session_id 但有 project_id，查找项目的第一个 session
        if (!$sessionId && $projectId) {
            $session = \App\Apps\CmsproAidev\Models\Session::where('project_id', $projectId)
                ->orderBy('id')
                ->first();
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

        $messages = $this->buildMessages($message, $projectId, $sessionId, $modelId, $agentId, $attachments);

        // 更新会话的 model_id（用于判断后续对话是否需要重新发送 system prompt）
        // model_id=0 表示 Auto Mode（自动匹配模型），同样需要记录
        if ($sessionId && $modelId !== null) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
            if ($session && ($session->model_id != $modelId || (int) $session->agent_id !== (int) $agentId)) {
                $session->update(['model_id' => $modelId, 'agent_id' => $agentId]);
            }
        }

        $generator = $this->aidevService->chatStream($messages, $modelId, $images, $projectId, $webSearch, $approvalMode);

        return $this->streamConversationResponse($generator, $projectId, $sessionId, $modelId, $message, $images, true, $attachments);
    }

    /**
     * 流式对话公共响应（chatStream / regenerate 共用）
     * 消费 AidevService::chatStream 生成器：逐行转发 typed SSE 事件，流结束后统一落库
     * $saveUserMessage=false 时仅落库 AI 回复（regenerate 场景用户消息已存在）
     */
    private function streamConversationResponse(
        \Generator $generator,
        ?int $projectId,
        ?int $sessionId,
        ?int $modelId,
        string $userMessage,
        array $images,
        bool $saveUserMessage,
        array $attachments = []
    ) {
        $projectService = $this->projectService;
        $aidevService = $this->aidevService;

        return response()->stream(function () use ($generator, $projectId, $sessionId, $modelId, $userMessage, $images, $projectService, $aidevService, $saveUserMessage, $attachments) {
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

            // 兜底捕获：Generator 消费中途的任何未捕获异常（如上游协议变更导致的新事件形态）
            // 不得让对话历史随流失联——已产出的内容照常落库，错误透传前端并计入 streamError
            try {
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
            } catch (\Throwable $streamException) {
                \Illuminate\Support\Facades\Log::error('SSE 流消费异常', [
                    'session_id' => $sessionId,
                    'error' => $streamException->getMessage(),
                ]);
                $streamError = $streamError ?? ('流处理异常：' . $streamException->getMessage());
                echo 'data: ' . json_encode(['type' => 'error', 'message' => $streamError], JSON_UNESCAPED_UNICODE) . "\n\n";
                @ob_flush();
                @flush();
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
                            'name' => mb_substr($userMessage, 0, 30) ?: '临时项目',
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
                    // regenerate 场景用户消息已存在，仅落库 AI 回复
                    if ($saveUserMessage) {
                        $projectService->addConversation($projectId, 'user', $userMessage, [
                            'session_id' => $sessionId,
                            'input_images' => $images ?: null,
                            'attachments' => $this->extractAttachmentPaths($userMessage, $attachments, $projectId),
                            'tokens_used' => 0,
                        ]);
                    }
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

                // 提炼式记忆：由模型从本轮对话提炼稳定事实入库（替代原文全量落库，控制记忆体积）
                // regenerate 场景（saveUserMessage=false）用户消息未变、旧提炼仍有效，跳过
                if ($sessionId && $saveUserMessage) {
                    $this->dispatchMemoryExtraction(
                        (int) $sessionId,
                        (string) $userMessage,
                        (string) $fullContent,
                        $modelId
                    );
                }

                // 自动标题：首轮对话且标题为「新会话」时，用首条用户消息生成
                if ($sessionId && !empty($userMessage)) {
                    try {
                        $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
                        if ($session && ($session->title === '新会话' || str_starts_with($session->title, '新会话'))) {
                            $session->update(['title' => app(\App\Apps\CmsproAidev\Services\MemoryService::class)
                                ->generateTitleFromMessage($userMessage)]);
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

                // v2.11.0 会话级检查点：本轮回复落库后自动快照（审计用，还原以消息 ID 为锚点）
                if ($assistantConversation && $sessionId) {
                    try {
                        app(\App\Apps\CmsproAidev\Services\CheckpointService::class)
                            ->createCheckpoint((int) $sessionId, (int) $assistantConversation->id, $fileChanges);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::debug('检查点创建失败', ['error' => $e->getMessage()]);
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
            // 工具静默期状态条（phase）与 Auto Mode 换模提示（model_switched）：
            // 前端有对应渲染逻辑，直接原样透传；不透传会导致前端收不到状态反馈
            if ($json['type'] === 'phase' || $json['type'] === 'model_switched') {
                echo 'data: ' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                if (ob_get_level()) { ob_flush(); }
                flush();
                return null;
            }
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

        // 兜底：未匹配任何分支的事件静默忽略。
        // 缺少此 return 时 PHP 8 严格返回类型会抛 TypeError（?string 无返回值），
        // 且异常发生在流式闭包内无人捕获——直接导致 SSE 流中断、对话不落库
        return null;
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
     * 读取会话关联的智能体ID（无会话或未设置时返回 null）
     */
    private function resolveSessionAgentId(?int $sessionId): ?int
    {
        if (!$sessionId) {
            return null;
        }
        $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
        if (!$session || $session->agent_id === null || (int) $session->agent_id <= 0) {
            return null;
        }
        return (int) $session->agent_id;
    }

    /**
     * 加载启用状态的智能体（禁用或不存在时返回 null，按通用助手处理）
     */
    private function resolveEnabledAgent(?int $agentId): ?Agent
    {
        if ($agentId === null || $agentId <= 0) {
            return null;
        }
        return Agent::where('id', $agentId)->where('enabled', 1)->first();
    }

    /**
     * 构建对话上下文消息，含历史截断
     * 优先按 session_id 加载历史，回退到 project_id
     */
    /**
     * 构造附加上下文（v2.11.0 显式上下文附加）
     * 读取 @ 引用与显式附件的文件内容注入用户消息，提升首轮回答精准度；
     * 单文件超 50KB 截断，避免撑爆上下文窗口
     */
    private function buildAttachmentContext(string $message, array $attachments, ?int $projectId = null): string
    {
        $paths = $this->extractAttachmentPaths($message, $attachments, $projectId);
        if (empty($paths)) {
            return '';
        }

        $context = "\n\n## 引用文件（用户附加，内容如下）\n";
        foreach ($paths as $path) {
            $fullPath = $this->resolveAttachmentFullPath($path, $projectId);
            if ($fullPath === null) {
                continue;
            }
            $content = (string) file_get_contents($fullPath);
            if (mb_strlen($content) > 51200) {
                $content = mb_substr($content, 0, 51200) . "\n...（内容过长，已截断）";
            }
            $context .= "### {$path}\n```\n{$content}\n```\n";
        }

        return $context;
    }

    /**
     * 提取消息中的 @ 引用路径与显式附件路径（去重，仅保留可解析的真实文件）
     * 支持两种路径基准：相对 Laravel 根（如 app/Apps/Xxx/a.php）与相对项目应用根（如 Controllers/a.php）
     * 安全：拒绝绝对路径、盘符与含 .. 的路径穿越
     */
    private function extractAttachmentPaths(string $message, array $attachments, ?int $projectId = null): array
    {
        $candidates = [];
        if (preg_match_all('/@([^\s@]+)/u', $message, $matches)) {
            foreach ($matches[1] as $raw) {
                $candidates[] = $raw;
            }
        }
        foreach ($attachments as $raw) {
            if (is_string($raw) && $raw !== '') {
                $candidates[] = $raw;
            }
        }

        $valid = [];
        foreach (array_unique($candidates) as $path) {
            $path = str_replace('\\', '/', trim($path));
            if ($path === '' || str_starts_with($path, '/') || preg_match('/^[a-zA-Z]:/', $path)) {
                continue;
            }
            if (in_array('..', explode('/', $path), true)) {
                continue;
            }
            if ($this->resolveAttachmentFullPath($path, $projectId) !== null && !in_array($path, $valid, true)) {
                $valid[] = $path;
            }
        }

        return $valid;
    }

    /**
     * 解析附件相对路径为绝对路径（两级基准：先 Laravel 根，再项目应用根），无法解析返回 null
     */
    private function resolveAttachmentFullPath(string $path, ?int $projectId): ?string
    {
        if (is_file(base_path($path))) {
            return base_path($path);
        }
        if ($projectId !== null) {
            $appRoot = $this->projectService->getAppRootPath((int) $projectId);
            if ($appRoot !== null && is_file($appRoot . '/' . $path)) {
                return $appRoot . '/' . $path;
            }
        }
        return null;
    }

    /**
     * 读取项目目录级规则 AGENTS.md（v2.11.0）
     * 查找顺序：项目应用根 AGENTS.md → doc/AGENTS.md；超 10KB 截断；不存在返回空串
     */
    private function readAgentsMarkdown(int $projectId): string
    {
        $appRoot = $this->projectService->getAppRootPath($projectId);
        if ($appRoot === null) {
            return '';
        }

        foreach (['AGENTS.md', 'doc/AGENTS.md'] as $candidate) {
            $fullPath = $appRoot . '/' . $candidate;
            if (is_file($fullPath)) {
                $content = (string) file_get_contents($fullPath);
                if ($content === '') {
                    return '';
                }
                if (mb_strlen($content) > 10240) {
                    $content = mb_substr($content, 0, 10240) . "\n...（内容过长，已截断）";
                }
                return rtrim($content);
            }
        }

        return '';
    }

    private function buildMessages(string $message, ?int $projectId, ?int $sessionId = null, ?int $modelId = null, ?int $agentId = null, array $attachments = []): array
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

                // 目录级规则：项目应用根 AGENTS.md（存在时注入，优先级最高）
                $agentsMd = $this->readAgentsMarkdown((int) $projectId);
                if ($agentsMd !== '') {
                    $projectContext .= "\n## 项目专属规则（AGENTS.md，必须严格遵守）\n" . $agentsMd . "\n";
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
            if ($session && $session->model_id == $modelId && (int) $session->agent_id === (int) $agentId) {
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

        // 附加上下文：@文件引用与显式附件内容注入（仅影响发送给模型的消息，落库保存原文）
        $userContent = $message . $this->buildAttachmentContext($message, $attachments, $projectId);
        $messages[] = ['role' => 'user', 'content' => $userContent];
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
     * 重新生成 AI 回复（流式 SSE，与新增对话体验一致：思考中提示、逐字输出、工具活动流）
     * 找到指定 assistant 消息的上一条 user 消息，删除原 AI 回复（含关联工具日志/文件变更）后重新流式生成
     */
    public function regenerate(Request $request, $id)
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

        // 删除原 AI 回复及关联数据（工具日志/文件变更），避免历史回填出现幽灵活动流
        $conversation->delete();
        \App\Apps\CmsproAidev\Models\ToolLog::where('conversation_id', $id)->delete();
        \App\Apps\CmsproAidev\Models\FileChange::where('conversation_id', $id)->delete();

        // 激活会话关联的智能体（影响系统提示词追加与工具集过滤）
        $sessionAgentId = $this->resolveSessionAgentId($sessionId);
        $this->aidevService->setActiveAgent($this->resolveEnabledAgent($sessionAgentId));

        // 模型：优先前端指定的当前模型，未指定时回退会话记录的模型（含 Auto Mode 的 0）
        $rawModelId = $request->input('model_id');
        if ($rawModelId === null && $sessionId) {
            $session = \App\Apps\CmsproAidev\Models\Session::find($sessionId);
            $rawModelId = $session?->model_id;
        }
        $modelId = $rawModelId !== null ? (int) $rawModelId : null;

        // 重新流式生成（用户消息已存在，仅落库新的 AI 回复）
        $messages = $this->buildMessages($userMessage->content, $projectId, $sessionId, $modelId, $sessionAgentId);
        $approvalMode = (string) $request->input('approval_mode', 'manual');
        $generator = $this->aidevService->chatStream($messages, $modelId, [], $projectId, false, $approvalMode);

        return $this->streamConversationResponse($generator, $projectId, $sessionId, $modelId, $userMessage->content, [], false);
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

        // 激活会话关联的智能体（影响系统提示词追加与工具集过滤）
        $sessionAgentId = $this->resolveSessionAgentId($sessionId);
        $this->aidevService->setActiveAgent($this->resolveEnabledAgent($sessionAgentId));

        // 重新调用 AI
        $messages = $this->buildMessages($request->input('content'), $projectId, $sessionId, null, $sessionAgentId);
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
     * 获取项目应用的预览地址（v2.11.0 真实预览）
     * 依据应用 access_mode 配置构造：path → /{access_path}；root → /；domain → http://{access_domain}
     */
    public function previewInfo(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
        ]);

        $project = Project::find((int) $request->input('project_id'));
        $appId = (string) ($project->app_id ?? '');
        if ($appId === '') {
            return ApiResponse::error(400, '项目未关联应用，无法预览');
        }

        $configPrefix = 'app_' . str_replace('.', '_', $appId) . '_';
        $accessMode = $this->readAppConfigValue($configPrefix . 'access_mode', 'path');
        $accessPath = $this->readAppConfigValue($configPrefix . 'access_path', '');

        $url = match ($accessMode) {
            'root' => '/',
            'domain' => 'http://' . $this->readAppConfigValue($configPrefix . 'access_domain', ''),
            default => '/' . trim(($accessPath !== '' ? $accessPath : str_replace('.', '-', $appId)), '/'),
        };

        return ApiResponse::success([
            'url' => $url,
            'mode' => $accessMode,
            'app_id' => $appId,
        ]);
    }

    /**
     * 读取 Laravel 应用日志尾部（v2.11.0 控制台日志）
     */
    public function appLogs(Request $request): array
    {
        $request->validate([
            'lines' => 'nullable|integer|min:10|max:500',
        ]);

        $logFile = storage_path('logs/laravel.log');
        if (!is_file($logFile)) {
            return ApiResponse::success(['lines' => [], 'total' => 0, 'message' => '暂无日志文件']);
        }

        $wanted = (int) $request->input('lines', 200);
        $handle = @fopen($logFile, 'r');
        if ($handle === false) {
            return ApiResponse::error(500, '日志文件读取失败');
        }

        // 从文件尾部向前取 N 行（避免大文件全量加载）
        $chunk = 8192;
        $tail = '';
        $lineCount = 0;
        fseek($handle, 0, SEEK_END);
        $position = ftell($handle);
        while ($position > 0 && $lineCount <= $wanted) {
            $readSize = min($chunk, $position);
            $position -= $readSize;
            fseek($handle, $position);
            $tail = fread($handle, $readSize) . $tail;
            $lineCount = substr_count($tail, "\n") - 1;
        }
        fclose($handle);

        $lines = explode("\n", rtrim($tail));
        if (count($lines) > $wanted) {
            $lines = array_slice($lines, -$wanted);
        }

        return ApiResponse::success([
            'lines' => array_values($lines),
            'total' => count($lines),
        ]);
    }

    /**
     * 读取应用配置项（ConfigItem，读取失败返回默认值）
     */
    private function readAppConfigValue(string $code, string $default): string
    {
        try {
            $value = ConfigItem::where('code', $code)->value('value');
            return ($value === null || $value === '') ? $default : (string) $value;
        } catch (\Throwable $e) {
            return $default;
        }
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
     * - approve：标记 executing 后立即发送受理响应并结束 HTTP 请求（fastcgi_finish_request），
     *   工具转后台继续执行并回写 done 结果——同步执行会被 Nginx fastcgi_read_timeout（约60s）
     *   先于工具超时（test 命令300s）掐断连接产生 504；CLI 环境无 finish 能力，保持同步执行
     * - reject：标记 rejected 与拒绝原因
     * 前端收到受理响应后轮询 toolLogStatus 拿最终结果，再携带结果/拒绝信息自动续跑对话
     */
    public function approveTool(Request $request, $id)
    {
        $request->validate([
            'decision' => 'required|string|in:approve,reject',
            'reason' => 'nullable|string|max:500',
        ]);

        $log = \App\Apps\CmsproAidev\Models\ToolLog::find((int) $id);
        if (!$log) {
            return ApiResponse::error(400, '工具调用记录不存在');
        }

        // 幂等：非挂起状态直接返回当前状态（含结果字段），不重复执行
        if ($log->status !== \App\Apps\CmsproAidev\Models\ToolLog::STATUS_PENDING_APPROVAL) {
            return ApiResponse::success([
                'log_id' => $log->id,
                'status' => $log->status,
                'success' => (bool) $log->success,
                'error' => $log->error,
                'result' => $log->result,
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

        // 标记执行中：受理响应携带该状态，前端据此进入轮询模式
        $log->update(['status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_EXECUTING]);

        // 运行环境三分支派发，确保三种环境前端都能先收到 executing 受理态再轮询：
        // - PHP-FPM：先发送受理响应并结束 HTTP 请求，工具在同进程后台执行（连接不再受 Nginx 超时约束）；
        // - CLI（测试/artisan）：无 finish 能力，同步执行完由框架正常返回响应；
        // - php-cgi 等 FastCGI 环境（Windows 宝塔）：无 fastcgi_finish_request 且脚本结束前无法
        //   发送响应，长命令会阻塞到 fastcgi_read_timeout 触发 504。故派生独立后台进程执行
        //   artisan aidev:run-tool，本请求立即返回 executing 受理态，工具脱离请求继续执行。
        if (function_exists('fastcgi_finish_request')) {
            response()->json(ApiResponse::success([
                'log_id' => $log->id,
                'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_EXECUTING,
            ]))->send();
            fastcgi_finish_request();
            // 后台执行不设 PHP 超时（test 命令工具层超时 300s）
            set_time_limit(0);
        } elseif (!app()->runningInConsole()) {
            // php-cgi 等无 finish 能力环境：派生后台进程，立即返回受理态
            \App\Apps\CmsproAidev\Support\BackgroundJobLauncher::launch(
                'aidev:run-tool',
                $log->id,
                [
                    'project_id' => $projectId,
                    'session_id' => (int) $log->session_id,
                ],
                \App\Apps\CmsproAidev\Console\Commands\RunToolCommand::PARAMS_CACHE_KEY
            );

            return ApiResponse::success([
                'log_id' => $log->id,
                'status' => \App\Apps\CmsproAidev\Models\ToolLog::STATUS_EXECUTING,
            ]);
        }

        return $this->executeApprovedTool($log, $projectId);
    }

    /**
     * 派发记忆提炼：CLI（测试/artisan）环境同步执行；Web 环境派生后台进程异步执行，
     * 避免提炼的模型调用阻塞 SSE 请求（每轮对话在流内多等一次 LLM 调用）；
     * 后台派生失败时降级同步执行，保证记忆不丢失
     */
    private function dispatchMemoryExtraction(int $sessionId, string $userMessage, string $aiReply, ?int $modelId): void
    {
        if (app()->runningInConsole()) {
            app(\App\Apps\CmsproAidev\Services\MemoryExtractionService::class)
                ->extractAndStore($sessionId, $userMessage, $aiReply, $modelId);

            return;
        }

        try {
            \App\Apps\CmsproAidev\Support\BackgroundJobLauncher::launch(
                'aidev:extract-memory',
                $sessionId,
                [
                    'user_message' => $userMessage,
                    'ai_reply' => $aiReply,
                    'model_id' => $modelId,
                ],
                \App\Apps\CmsproAidev\Console\Commands\ExtractMemoryCommand::PARAMS_CACHE_KEY
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::debug('记忆提炼后台派发失败，降级同步执行', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);
            app(\App\Apps\CmsproAidev\Services\MemoryExtractionService::class)
                ->extractAndStore($sessionId, $userMessage, $aiReply, $modelId);
        }
    }

    /**
     * 执行已批准的工具并回写日志/文件变更（approveTool 后台阶段，兼容同步路径复用）
     * 工具执行异常兜底回写 done+error，防止日志永久卡在 executing 状态
     */
    private function executeApprovedTool(\App\Apps\CmsproAidev\Models\ToolLog $log, int $projectId): array
    {
        $toolService = app(ToolService::class);
        if ($log->session_id) {
            $toolService->setSessionId((int) $log->session_id);
        }

        try {
            $result = $toolService->executeTool($log->name, $log->arguments ?? [], $projectId);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('审批执行工具异常', [
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ]);
            $result = ['success' => false, 'error' => '执行异常：' . $e->getMessage()];
        }

        // 结果字段存工具返回的完整结构：run_command 等工具的结果位于顶层（output/exit_code 等），
        // 而非 result 键下——若仅取 result['result']，run_command 恒为 null，前端无法展示执行结果
        $log->update([
            'result' => !empty($result['success']) ? $result : null,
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
            'result' => !empty($result['success']) ? $result : null,
            'changes' => $savedChanges,
        ]);
    }

    /**
     * 查询单条工具日志状态（审批批准后的轮询接口）
     * executing：仍在后台执行；done/rejected：终态（前端据此渲染结果并续跑对话）
     */
    public function toolLogStatus(Request $request, $id): array
    {
        $log = \App\Apps\CmsproAidev\Models\ToolLog::find((int) $id);
        if (!$log) {
            return ApiResponse::error(400, '工具调用记录不存在');
        }

        return ApiResponse::success([
            'log_id' => $log->id,
            'status' => $log->status,
            'success' => (bool) $log->success,
            'error' => $log->error,
            'result' => $log->result,
        ]);
    }

    // fileTree(), fileRead(), fileSave(), resolveSecurePath(), scanDirectory() 已移至 FileApiController

    // runArtisan(), artisanCommands(), ARTISAN_WHITELIST 已移至 ArtisanApiController

    // =========== Git 工作树隔离（v2.11.0 分支管理） ==========

    /**
     * 查询项目 Git 状态：当前分支、分支列表、未提交文件数
     */
    public function gitStatus(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
        ]);

        return ApiResponse::success($this->gitService->status((int) $request->input('project_id')));
    }

    /**
     * 切换分支（工作区有未提交改动时 git 自动拒绝，保障变更不丢失）
     */
    public function gitCheckout(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
            'branch' => 'required|string|max:100',
        ]);

        $result = $this->gitService->checkout(
            (int) $request->input('project_id'),
            trim((string) $request->input('branch'))
        );
        if (!$result['success']) {
            return ApiResponse::error(400, $result['message']);
        }

        return ApiResponse::success($result, $result['message']);
    }

    /**
     * 从基线分支（默认当前分支）新建并切换分支
     */
    public function gitBranch(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
            'branch' => 'required|string|max:100',
            'base_branch' => 'nullable|string|max:100',
        ]);

        $result = $this->gitService->createBranch(
            (int) $request->input('project_id'),
            trim((string) $request->input('branch')),
            trim((string) $request->input('base_branch', ''))
        );
        if (!$result['success']) {
            return ApiResponse::error(400, $result['message']);
        }

        return ApiResponse::success($result, $result['message']);
    }
}

