<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Checkpoint;
use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\FileChange;
use App\Apps\CmsproAidev\Models\ToolLog;
use App\Helpers\AppPathHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 会话级检查点服务（v2.11.0）
 *
 * 职责：
 * 1. 每轮 AI 回复落库后自动创建检查点快照（审计用：消息数/文件清单）；
 * 2. 还原：以某条 AI 消息为锚点，删除其后所有对话（含工具日志/文件变更记录），
 *    并将工作区文件回滚到锚点消息完成时刻的状态；
 * 3. 还原不依赖 checkpoint 记录存在（升级前的旧消息可直接以消息 ID 为锚点还原），
 *    checkpoint 记录仅用于审计与列表展示。
 */
class CheckpointService
{
    public function __construct(
        private FileChangeService $fileChangeService
    ) {}

    /**
     * 创建检查点快照（AI 回复落库后调用，幂等：同一消息只保留一条）
     *
     * @param int $sessionId 会话 ID
     * @param int $conversationId 本轮 AI 消息 ID（还原锚点）
     * @param array $files 本轮文件变更清单（path/action）
     */
    public function createCheckpoint(int $sessionId, int $conversationId, array $files = []): ?Checkpoint
    {
        $exists = Checkpoint::where('conversation_id', $conversationId)->first();
        if ($exists !== null) {
            return $exists;
        }

        $messageCount = (int) Conversation::where('session_id', $sessionId)
            ->where('id', '<=', $conversationId)
            ->count();

        return Checkpoint::create([
            'session_id' => $sessionId,
            'conversation_id' => $conversationId,
            'message_count' => $messageCount,
            'files_json' => $files ?: null,
        ]);
    }

    /**
     * 会话检查点列表（时间倒序，供前端还原入口展示）
     */
    public function listBySession(int $sessionId): array
    {
        return Checkpoint::where('session_id', $sessionId)
            ->orderByDesc('conversation_id')
            ->get()
            ->map(fn (Checkpoint $cp) => [
                'id' => $cp->id,
                'conversation_id' => $cp->conversation_id,
                'message_count' => $cp->message_count,
                'files_json' => $cp->files_json,
                'create_time' => $cp->create_time?->format('Y-m-d H:i:s'),
            ])
            ->all();
    }

    /**
     * 还原到指定 AI 消息锚点
     *
     * 语义：保留锚点消息及之前的所有对话；删除其后所有对话（含工具日志/文件变更记录）；
     * 工作区文件按「锚点后每路径首次变更」回滚（create 删除文件，update/delete 恢复操作前快照）；
     * 锚点之后创建的检查点一并删除（失效快照）。
     *
     * @param int $conversationId AI 消息 ID（锚点）
     * @return array{success: bool, message: string, restored_files?: array, removed_messages?: int}
     */
    public function restoreByConversation(int $conversationId): array
    {
        $anchor = Conversation::find($conversationId);
        if ($anchor === null || $anchor->role !== 'assistant') {
            return ['success' => false, 'message' => '锚点消息不存在或非 AI 回复'];
        }
        $sessionId = (int) $anchor->session_id;

        // 锚点之后的消息（将被删除）
        $laterIds = Conversation::where('session_id', $sessionId)
            ->where('id', '>', $conversationId)
            ->pluck('id')
            ->all();

        DB::beginTransaction();
        try {
            // 1. 文件回滚（在删除记录前执行，快照路径仍可用）
            $restoredFiles = $this->rollbackFiles($laterIds);

            // 2. 删除锚点后消息的关联记录与消息
            if (!empty($laterIds)) {
                ToolLog::whereIn('conversation_id', $laterIds)->delete();
                FileChange::whereIn('conversation_id', $laterIds)->delete();
                Conversation::whereIn('id', $laterIds)->delete();
            }

            // 3. 删除锚点之后创建的检查点（失效快照）
            Checkpoint::where('session_id', $sessionId)
                ->where('conversation_id', '>', $conversationId)
                ->delete();

            DB::commit();

            return [
                'success' => true,
                'message' => sprintf('已还原到检查点（回滚 %d 个文件，删除 %d 条消息）', count($restoredFiles), count($laterIds)),
                'restored_files' => $restoredFiles,
                'removed_messages' => count($laterIds),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('检查点还原失败', ['conversation_id' => $conversationId, 'error' => $e->getMessage()]);
            return ['success' => false, 'message' => '还原失败：' . $e->getMessage()];
        }
    }

    /**
     * 按「每路径首次变更」回滚工作区文件到锚点时刻状态
     *
     * 锚点后同一路径可能被多次修改（多条记录）：首次变更的 backup_path 即锚点时刻状态——
     * create 首次 → 锚点后新建的文件，直接删除；
     * update/delete 首次 → 用其操作前快照恢复；
     * 首次变更无快照（旧记录）→ 跳过并记录失败原因。
     *
     * @param array $conversationIds 锚点之后的消息 ID 列表
     * @return array{path, action, status}[] 回滚结果清单
     */
    private function rollbackFiles(array $conversationIds): array
    {
        if (empty($conversationIds)) {
            return [];
        }

        $firstChanges = []; // path => FileChange（首次变更）
        FileChange::whereIn('conversation_id', $conversationIds)
            ->orderBy('id')
            ->get()
            ->each(function (FileChange $change) use (&$firstChanges) {
                $path = $change->file_path;
                if (!isset($firstChanges[$path])) {
                    $firstChanges[$path] = $change;
                }
            });

        $results = [];
        foreach ($firstChanges as $path => $change) {
            $fullPath = base_path($path);
            switch ($change->action) {
                case 'create':
                    if (file_exists($fullPath) && !@unlink($fullPath)) {
                        $results[] = ['path' => $path, 'action' => 'create', 'status' => 'failed'];
                        break;
                    }
                    $results[] = ['path' => $path, 'action' => 'create', 'status' => 'removed'];
                    break;
                case 'update':
                case 'delete':
                    $backupPath = AppPathHelper::storage($change->backup_path);
                    if (empty($backupPath) || !file_exists($backupPath)) {
                        $results[] = ['path' => $path, 'action' => $change->action, 'status' => 'no_snapshot'];
                        break;
                    }
                    $dir = dirname($fullPath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    if (!@copy($backupPath, $fullPath)) {
                        $results[] = ['path' => $path, 'action' => $change->action, 'status' => 'failed'];
                        break;
                    }
                    $results[] = ['path' => $path, 'action' => $change->action, 'status' => 'restored'];
                    break;
            }
        }

        return $results;
    }
}