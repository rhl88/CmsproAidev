<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProjectService
{
    public function create(array $data): Project
    {
        $project = Project::create([
            'name' => $data['name'],
            'app_id' => $data['app_id'] ?? '',
            'description' => $data['description'] ?? '',
            'status' => 0,
        ]);

        // 自动创建默认会话
        \App\Apps\CmsproAidev\Models\Session::create([
            'project_id' => $project->id,
            'title' => '默认会话',
            'status' => 1,
        ]);

        return $project;
    }

    public function list(): array
    {
        return Project::orderBy('create_time', 'desc')
            ->get(['id', 'name', 'app_id', 'description', 'status', 'create_time'])
            ->toArray();
    }

    public function find(int $id): ?Project
    {
        return Project::with('conversations')->find($id);
    }

    public function update(int $id, array $data): bool
    {
        $project = Project::find($id);
        if (!$project) {
            return false;
        }

        return $project->update($data);
    }

    public function delete(int $id): bool
    {
        $project = Project::find($id);
        if (!$project) {
            return false;
        }

        DB::beginTransaction();
        try {
            $project->conversations()->delete();
            $project->delete();
            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('删除项目失败', ['id' => $id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 添加对话记录
     * 支持通过 session_id 关联会话；若未提供则回退到项目的默认会话
     */
    public function addConversation(int $projectId, string $role, string $content, array $options = []): Conversation
    {
        // 如果没有 session_id，查找项目的默认会话
        $sessionId = $options['session_id'] ?? null;
        if (!$sessionId) {
            $session = \App\Apps\CmsproAidev\Models\Session::where('project_id', $projectId)->first();
            $sessionId = $session?->id;
        }

        return Conversation::create([
            'project_id' => $projectId,
            'session_id' => $sessionId,
            'role' => $role,
            'model' => $options['model'] ?? null,
            'content' => $content,
            'thinking_content' => $options['thinking_content'] ?? null,
            'generated_files' => $options['generated_files'] ?? null,
            'input_images' => $options['input_images'] ?? null,
            'attachments' => $options['attachments'] ?? null,
            'plan' => $options['plan'] ?? null,
            'tokens_used' => $options['tokens_used'] ?? 0,
        ]);
    }

    /**
     * 获取项目的对话记录
     */
    public function getConversations(int $projectId, int $limit = 40)
    {
        return Conversation::where('project_id', $projectId)
            ->orderBy('create_time', 'asc')
            ->limit($limit)
            ->get();
    }

    /**
     * 将 app_id 转换为目录名
     * cmspro.blog → CmsproBlog
     * cmspro.ai_proxy → CmsproAiProxy
     */
    public function appIdToDirectoryName(string $appId): string
    {
        return str_replace('_', '', ucwords(str_replace('.', '_', $appId), '_'));
    }

    /**
     * 获取项目对应应用的根目录绝对路径
     */
    public function getAppRootPath(int $projectId): ?string
    {
        $project = Project::find($projectId);
        if (!$project || empty($project->app_id)) {
            return null;
        }

        $appName = $this->appIdToDirectoryName($project->app_id);
        $rootPath = base_path('app/Apps/' . $appName);

        if (!is_dir($rootPath)) {
            return null;
        }

        return $rootPath;
    }

    public function getProjectContext(): string
    {
        $context = "当前项目已有应用：\n";

        $apps = scandir(base_path('app/Apps'));
        $apps = array_filter($apps, function ($dir) {
            return $dir !== '.' && $dir !== '..' && is_dir(base_path('app/Apps/' . $dir));
        });

        if (!empty($apps)) {
            $context .= implode(', ', $apps) . "\n";
        } else {
            $context .= "（暂无应用）\n";
        }

        $context .= "\n已有数据表：\n";
        try {
            $tables = DB::select("SHOW TABLES LIKE 'app_%'");
            if (!empty($tables)) {
                $tableNames = array_map(function ($row) {
                    return array_values((array) $row)[0];
                }, $tables);
                $context .= implode(', ', $tableNames) . "\n";
            } else {
                $context .= "（暂无数据表）\n";
            }
        } catch (\Throwable $e) {
            $context .= "（查询失败）\n";
        }

        return $context;
    }
}
