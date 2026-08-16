<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ToolLog;

/**
 * 工具调用日志服务
 *
 * 职责：
 * 1. 流式对话结束后，将累积的 tool_call/tool_result 事件配对落库（每次调用一条记录）；
 * 2. 按消息 ID 批量查询日志（历史回填重建活动流面板用）。
 */
class ToolLogService
{
    /**
     * 配对并批量写入工具调用日志
     *
     * @param array $toolCallsLog 流式过程中累积的事件列表，每项含 type(tool_call|tool_result) 及相应字段
     * @return int 写入条数
     */
    public function saveLogs(?int $sessionId, int $conversationId, array $toolCallsLog): int
    {
        // 按 call_id 配对调用与结果
        $calls = [];
        $results = [];
        foreach ($toolCallsLog as $entry) {
            $callId = $entry['call_id'] ?? '';
            if ($callId === '') {
                continue;
            }
            if ($entry['type'] === 'tool_call') {
                $calls[$callId] = $entry;
            } else {
                $results[$callId] = $entry;
            }
        }

        $count = 0;
        foreach ($calls as $callId => $call) {
            $result = $results[$callId] ?? null;
            ToolLog::create([
                'session_id' => $sessionId,
                'conversation_id' => $conversationId,
                'name' => $call['name'] ?? '',
                'arguments' => $call['arguments'] ?? null,
                'result' => ($result !== null && !empty($result['success'])) ? ($result['result'] ?? null) : null,
                'success' => $result !== null && (bool) ($result['success'] ?? false),
                'error' => ($result !== null && empty($result['success'])) ? ($result['error'] ?? '执行失败') : null,
                'status' => ToolLog::STATUS_DONE,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * 批量查询多条消息的工具日志，按 conversation_id 分组（历史回填用）
     *
     * @return array 以 conversation_id 为键的分组结果
     */
    public function getByConversationIds(array $conversationIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $conversationIds)));
        if (empty($ids)) {
            return [];
        }

        return ToolLog::whereIn('conversation_id', $ids)
            ->orderBy('id')
            ->get()
            ->groupBy('conversation_id')
            ->map(fn ($records) => $records->map(fn (ToolLog $log) => [
                'id' => $log->id,
                'name' => $log->name,
                'arguments' => $log->arguments ?? [],
                'result' => $log->result,
                'success' => $log->success,
                'error' => $log->error,
            ])->all())
            ->all();
    }
}
