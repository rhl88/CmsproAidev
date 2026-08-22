<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\FileChange;
use App\Helpers\AppPathHelper;
use Illuminate\Support\Facades\Log;

/**
 * 文件变更管理服务
 *
 * 职责：
 * 1. 记录 AI 对话过程中产生的文件变更（新建/修改/删除），关联对话消息；
 * 2. 提供撤销（undo）/ 重做（redo）/ 保存（accept）能力，基于操作前快照恢复；
 * 3. 快照存放于 storage/aidev_backups/undoredo/，与工具执行备份目录隔离。
 */
class FileChangeService
{
    /** 撤销/重做快照目录 */
    private string $snapshotDir;

    public function __construct()
    {
        $this->snapshotDir = storage_path('aidev_backups/undoredo');
    }

    /**
     * 批量记录文件变更（同一路径只保留最后一条，工具写入优先于代码块兜底解析）
     *
     * @param array $changes 每项包含：action(create/update/delete)、path、backup(操作前快照绝对路径，可为 null)
     * @return array 已入库的记录（含 id，供前端操作）
     */
    public function recordChanges(int $projectId, int $conversationId, array $changes): array
    {
        $deduped = [];
        foreach ($changes as $change) {
            $path = $this->normalizePath($change['path'] ?? '');
            $action = $change['action'] ?? '';
            if ($path === '' || !in_array($action, ['create', 'update', 'delete'], true)) {
                continue;
            }
            $deduped[$path] = [
                'action' => $action,
                'backup' => $change['backup'] ?? null,
                'lines_added' => (int) ($change['lines_added'] ?? 0),
                'lines_deleted' => (int) ($change['lines_deleted'] ?? 0),
            ];
        }

        $records = [];
        foreach ($deduped as $path => $item) {
            $record = FileChange::create([
                'project_id' => $projectId,
                'conversation_id' => $conversationId,
                'file_path' => $path,
                'action' => $item['action'],
                'backup_path' => AppPathHelper::toStorageRelative($item['backup']),
                'lines_added' => $item['lines_added'],
                'lines_deleted' => $item['lines_deleted'],
                'status' => FileChange::STATUS_PENDING,
            ]);
            $records[] = $this->toPublicArray($record);
        }

        return $records;
    }

    /**
     * 撤销单条变更：恢复操作前状态（create 删除文件；update/delete 恢复快照）
     */
    public function undo(int $id): array
    {
        $record = FileChange::find($id);
        if ($record === null) {
            return ['success' => false, 'message' => '变更记录不存在'];
        }
        if ($record->status === FileChange::STATUS_UNDONE) {
            return ['success' => false, 'message' => '该变更已撤销'];
        }

        $fullPath = base_path($record->file_path);

        try {
            // 撤销前保存当前文件状态，供"重做"恢复
            $this->snapshotBeforeUndo($record, $fullPath);

            switch ($record->action) {
                case 'create':
                    if (file_exists($fullPath) && !@unlink($fullPath)) {
                        return ['success' => false, 'message' => '文件删除失败，无法撤销'];
                    }
                    break;
                case 'update':
                case 'delete':
                    $backupPath = AppPathHelper::storage($record->backup_path);
                    if (empty($backupPath) || !file_exists($backupPath)) {
                        return ['success' => false, 'message' => '操作前快照不存在，无法撤销'];
                    }
                    $this->ensureDirectory(dirname($fullPath));
                    if (!@copy($backupPath, $fullPath)) {
                        return ['success' => false, 'message' => '快照恢复失败，无法撤销'];
                    }
                    break;
            }

            $record->status = FileChange::STATUS_UNDONE;
            $record->save();

            return ['success' => true, 'message' => '已撤销', 'change' => $this->toPublicArray($record)];
        } catch (\Throwable $e) {
            Log::error('文件变更撤销失败', ['id' => $id, 'error' => $e->getMessage()]);
            return ['success' => false, 'message' => '撤销失败：' . $e->getMessage()];
        }
    }

    /**
     * 重做已撤销的变更：用撤销前保存的状态快照恢复
     */
    public function redo(int $id): array
    {
        $record = FileChange::find($id);
        if ($record === null) {
            return ['success' => false, 'message' => '变更记录不存在'];
        }
        if ($record->status !== FileChange::STATUS_UNDONE) {
            return ['success' => false, 'message' => '仅已撤销的变更可以重做'];
        }
        $undoPath = AppPathHelper::storage($record->undo_backup_path);
        if (empty($undoPath) || !file_exists($undoPath)) {
            return ['success' => false, 'message' => '撤销时未保存状态快照，无法重做'];
        }

        $fullPath = base_path($record->file_path);

        try {
            $this->ensureDirectory(dirname($fullPath));
            if (!@copy($undoPath, $fullPath)) {
                return ['success' => false, 'message' => '重做失败：快照恢复失败'];
            }

            $record->status = FileChange::STATUS_REDONE;
            $record->save();

            return ['success' => true, 'message' => '已重做', 'change' => $this->toPublicArray($record)];
        } catch (\Throwable $e) {
            Log::error('文件变更重做失败', ['id' => $id, 'error' => $e->getMessage()]);
            return ['success' => false, 'message' => '重做失败：' . $e->getMessage()];
        }
    }

    /**
     * 保存（确认）单条变更：仅标记状态，不改动文件
     */
    public function accept(int $id): array
    {
        $record = FileChange::find($id);
        if ($record === null) {
            return ['success' => false, 'message' => '变更记录不存在'];
        }
        if ($record->status === FileChange::STATUS_UNDONE) {
            return ['success' => false, 'message' => '已撤销的变更无需保存'];
        }

        $record->status = FileChange::STATUS_ACCEPTED;
        $record->save();

        return ['success' => true, 'message' => '已保存', 'change' => $this->toPublicArray($record)];
    }

    /**
     * 批量保存某条消息下所有待处理的变更
     */
    public function acceptAll(int $conversationId): array
    {
        $count = FileChange::where('conversation_id', $conversationId)
            ->whereIn('status', [FileChange::STATUS_PENDING, FileChange::STATUS_REDONE])
            ->update(['status' => FileChange::STATUS_ACCEPTED, 'update_time' => now()]);

        return ['success' => true, 'message' => "已保存 {$count} 条变更", 'count' => $count];
    }

    /**
     * 查询某条消息的变更清单（历史消息回填用）
     */
    public function getByConversation(int $conversationId): array
    {
        return FileChange::where('conversation_id', $conversationId)
            ->orderBy('id')
            ->get()
            ->map(fn (FileChange $record) => $this->toPublicArray($record))
            ->all();
    }

    /**
     * 批量查询多条消息的变更清单，按 conversation_id 分组（历史加载回填用）
     *
     * @param array $conversationIds 消息 ID 列表
     * @return array 以 conversation_id 为键的分组结果，如 ["12" => [[...change]], "15" => [[...]]]
     */
    public function getByConversationIds(array $conversationIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $conversationIds)));
        if (empty($ids)) {
            return [];
        }

        return FileChange::whereIn('conversation_id', $ids)
            ->orderBy('id')
            ->get()
            ->groupBy('conversation_id')
            ->map(fn ($records) => $records->map(fn (FileChange $record) => $this->toPublicArray($record))->all())
            ->all();
    }

    /**
     * 撤销前快照当前文件状态（文件存在时），供重做恢复
     */
    private function snapshotBeforeUndo(FileChange $record, string $fullPath): void
    {
        if (!file_exists($fullPath)) {
            return;
        }

        if (!is_dir($this->snapshotDir)) {
            mkdir($this->snapshotDir, 0755, true);
        }

        $snapshotPath = $this->snapshotDir . DIRECTORY_SEPARATOR
            . 'change_' . $record->id . '_' . date('His') . '.snapshot';

        if (@copy($fullPath, $snapshotPath)) {
            $record->undo_backup_path = AppPathHelper::toStorageRelative($snapshotPath);
        }
    }

    /**
     * 生成单条变更的行级 diff（操作前快照 vs 当前文件）
     *
     * @return array{success: bool, message?: string, diff?: array, action?: string, path?: string}
     */
    public function getDiff(int $id): array
    {
        $record = FileChange::find($id);
        if ($record === null) {
            return ['success' => false, 'message' => '变更记录不存在'];
        }

        // 旧内容：create 无快照；update/delete 取操作前快照
        $oldText = '';
        if ($record->action !== 'create') {
            $backupPath = AppPathHelper::storage($record->backup_path);
            if (empty($backupPath) || !file_exists($backupPath)) {
                return ['success' => false, 'message' => '操作前快照不存在，无法生成 diff'];
            }
            $oldText = (string) file_get_contents($backupPath);
        }

        // 新内容：文件被删除（或撤销 create）时为空
        $fullPath = base_path($record->file_path);
        $newText = (file_exists($fullPath) && is_file($fullPath))
            ? (string) file_get_contents($fullPath)
            : '';

        $diff = app(DiffService::class)->diff($oldText, $newText);

        return [
            'success' => true,
            'diff' => $diff,
            'action' => $record->action,
            'path' => $record->file_path,
        ];
    }

    /**
     * 将任意输入路径规范化为相对项目根的正斜杠路径
     */
    private function normalizePath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') {
            return '';
        }

        // 绝对路径：转为相对项目根
        $baseReal = str_replace('\\', '/', (string) realpath(base_path()));
        if (str_starts_with($path, $baseReal . '/')) {
            $path = substr($path, strlen($baseReal) + 1);
        } elseif (preg_match('/^[a-zA-Z]:\//', $path)) {
            // 项目根外的绝对路径不允许
            return '';
        }

        // 含路径穿越段（..）一律拒绝（在 ltrim 之前检查，避免前导 ../ 被剥离后绕过）
        if (in_array('..', explode('/', $path), true)) {
            return '';
        }

        $path = ltrim($path, './');
        return $path;
    }

    private function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    private function toPublicArray(FileChange $record): array
    {
        return [
            'id' => $record->id,
            'conversation_id' => $record->conversation_id,
            'path' => $record->file_path,
            'action' => $record->action,
            'status' => $record->status,
            'lines_added' => (int) $record->lines_added,
            'lines_deleted' => (int) $record->lines_deleted,
        ];
    }
}
