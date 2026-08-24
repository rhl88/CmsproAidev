<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SessionService
{
    /**
     * 获取项目的会话列表
     */
    public function listByProject(int $projectId): array
    {
        return Session::where('project_id', $projectId)
            ->orderBy('create_time', 'desc')
            ->get(['id', 'project_id', 'title', 'parent_id', 'model_id', 'agent_id', 'status', 'create_time'])
            ->toArray();
    }

    /**
     * 创建会话
     */
    public function create(int $projectId, string $title = '新会话', ?int $modelId = null, ?int $agentId = null): Session
    {
        return Session::create([
            'project_id' => $projectId,
            'title' => $title,
            'model_id' => $modelId,
            'agent_id' => $agentId,
            'status' => 1,
        ]);
    }

    /**
     * 查找会话
     */
    public function find(int $id): ?Session
    {
        return Session::find($id);
    }

    /**
     * 更新会话
     */
    public function update(int $id, array $data): bool
    {
        $session = Session::find($id);
        if (!$session) {
            return false;
        }
        return $session->update($data);
    }

    /**
     * 删除会话（含消息）
     */
    public function delete(int $id): bool
    {
        $session = Session::find($id);
        if (!$session) {
            return false;
        }

        DB::beginTransaction();
        try {
            $session->conversations()->delete();
            $session->delete();
            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('删除会话失败', ['id' => $id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Fork 会话（从指定消息创建分支）
     */
    public function fork(int $sessionId, int $fromMessageId): ?Session
    {
        $sourceSession = Session::find($sessionId);
        if (!$sourceSession) {
            return null;
        }

        $sourceMessages = Conversation::where('session_id', $sessionId)
            ->where('id', '<=', $fromMessageId)
            ->orderBy('id', 'asc')
            ->get();

        if ($sourceMessages->isEmpty()) {
            return null;
        }

        DB::beginTransaction();
        try {
            $newSession = Session::create([
                'project_id' => $sourceSession->project_id,
                'title' => 'Fork: ' . $sourceSession->title,
                'parent_id' => $sessionId,
                'model_id' => $sourceSession->model_id,
                'status' => 1,
            ]);

            foreach ($sourceMessages as $msg) {
                Conversation::create([
                    'project_id' => $msg->project_id,
                    'session_id' => $newSession->id,
                    'role' => $msg->role,
                    'model' => $msg->model,
                    'content' => $msg->content,
                    'thinking_content' => $msg->thinking_content,
                    'generated_files' => $msg->generated_files,
                    'input_images' => $msg->input_images,
                    'tokens_used' => $msg->tokens_used,
                ]);
            }

            DB::commit();
            return $newSession;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fork会话失败', ['session_id' => $sessionId, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * 搜索会话内消息
     */
    public function search(int $sessionId, string $keyword): array
    {
        $messages = Conversation::where('session_id', $sessionId)
            ->where(function ($query) use ($keyword) {
                $query->where('content', 'LIKE', "%{$keyword}%")
                    ->orWhere('thinking_content', 'LIKE', "%{$keyword}%");
            })
            ->orderBy('id', 'asc')
            ->get(['id', 'role', 'content', 'create_time']);

        return $messages->map(function ($msg) use ($keyword) {
            $msg->highlight = str_replace(
                $keyword,
                '<mark>' . e($keyword) . '</mark>',
                e($msg->content)
            );
            return $msg;
        })->toArray();
    }

    /**
     * 获取会话累计 token 数
     */
    public function getTotalTokens(int $sessionId): int
    {
        return (int) Conversation::where('session_id', $sessionId)->sum('tokens_used');
    }
}
