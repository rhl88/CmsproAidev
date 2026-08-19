<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Subtask;

/**
 * 子代理服务（单层简化版）
 * - 管理子代理任务的数据层与消息层（创建/校验/消息构建/状态流转）
 * - 子代理的实际工具循环由调用方（ToolService 的 Task 工具）驱动
 */
class SubAgentService
{
    /** 子代理工具循环最大轮数 */
    public const MAX_TOOL_ROUNDS = 5;

    /**
     * 创建子任务记录
     */
    public function create(int $sessionId, string $title, ?string $instruction = null, ?int $conversationId = null): Subtask
    {
        return Subtask::create([
            'session_id' => $sessionId,
            'conversation_id' => $conversationId,
            'title' => $title,
            'status' => 'pending',
            'instruction' => $instruction,
        ]);
    }

    /**
     * 校验子代理参数
     */
    public function validate(string $title, ?string $instruction = null): array
    {
        if (trim($title) === '') {
            return ['valid' => false, 'error' => '子任务标题不能为空'];
        }
        if ($instruction !== null && mb_strlen($instruction) > 5000) {
            return ['valid' => false, 'error' => '子任务指令过长（最多5000字）'];
        }
        return ['valid' => true];
    }

    /**
     * 构建子代理对话消息（独立上下文，注入父会话关键背景）
     */
    public function buildMessages(string $title, ?string $instruction, array $parentMessages = []): array
    {
        $systemPrompt = "你是一个子代理助手，正在执行主助手分配的子任务。\n"
            . "子任务标题：{$title}\n"
            . "请专注完成该子任务，使用可用工具（file_read/file_write/file_search/list_directory 等）获取信息并产出结果。\n"
            . "完成后用简洁的 Markdown 汇总结果。\n";

        $messages = [['role' => 'system', 'content' => $systemPrompt]];

        // 注入父会话最近 6 条消息作为背景（过滤 system/tool 消息）
        $background = array_slice($parentMessages, -6);
        foreach ($background as $msg) {
            if (in_array($msg['role'], ['user', 'assistant'], true)) {
                $messages[] = ['role' => $msg['role'], 'content' => $msg['content']];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $instruction ?: $title];
        return $messages;
    }

    /**
     * 标记子任务状态并保存结果
     */
    public function finish(int $subtaskId, string $status, ?string $result = null): void
    {
        $subtask = Subtask::find($subtaskId);
        if ($subtask) {
            $subtask->update([
                'status' => $status,
                'result' => $result,
            ]);
        }
    }
}