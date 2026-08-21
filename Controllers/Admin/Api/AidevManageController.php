<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\Agent;
use App\Apps\CmsproAidev\Models\Memory;
use App\Apps\CmsproAidev\Models\Prompt;
use App\Apps\CmsproAidev\Models\Rule;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Services\RagService;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AidevManageController extends Controller
{
    public function __construct(protected RagService $ragService) {}

    // =========== 规则管理 ===========

    public function ruleList()
    {
        $rules = Rule::orderBy('priority', 'desc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'source', 'priority', 'enabled', 'is_builtin', 'create_time']);

        return ApiResponse::success($rules);
    }

    public function ruleShow($id)
    {
        $rule = Rule::find($id);
        if (!$rule) {
            return ApiResponse::error(404, '规则不存在');
        }
        return ApiResponse::success($rule);
    }

    public function ruleSave(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'content' => 'required|string',
        ]);

        $rule = Rule::create([
            'name' => $request->input('name'),
            'source' => $request->input('source', '自定义'),
            'content' => $request->input('content'),
            'priority' => (int) $request->input('priority', 0),
            'enabled' => (int) $request->input('enabled', 1),
            'is_builtin' => 0,
        ]);

        return ApiResponse::success($rule, '创建成功');
    }

    public function ruleUpdate(Request $request, $id)
    {
        $rule = Rule::find($id);
        if (!$rule) {
            return ApiResponse::error(404, '规则不存在');
        }

        $rule->update([
            'name' => $request->input('name', $rule->name),
            'content' => $request->input('content', $rule->content),
            'priority' => (int) $request->input('priority', $rule->priority),
            'enabled' => (int) $request->input('enabled', $rule->enabled),
        ]);

        return ApiResponse::success($rule, '更新成功');
    }

    public function ruleDelete($id)
    {
        $rule = Rule::find($id);
        if (!$rule) {
            return ApiResponse::error(404, '规则不存在');
        }

        $rule->delete();
        return ApiResponse::success(null, '删除成功');
    }

    public function ruleToggle($id)
    {
        $rule = Rule::find($id);
        if (!$rule) {
            return ApiResponse::error(404, '规则不存在');
        }

        $rule->update(['enabled' => $rule->enabled ? 0 : 1]);
        return ApiResponse::success($rule, $rule->enabled ? '已启用' : '已禁用');
    }

    // =========== 技能管理 ===========

    public function skillList()
    {
        $skills = Skill::orderBy('priority', 'desc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'trigger_condition', 'priority', 'enabled', 'is_builtin', 'create_time']);

        return ApiResponse::success($skills);
    }

    public function skillShow($id)
    {
        $skill = Skill::find($id);
        if (!$skill) {
            return ApiResponse::error(404, '技能不存在');
        }
        return ApiResponse::success($skill);
    }

    public function skillSave(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'content' => 'required|string',
        ]);

        $skill = Skill::create([
            'name' => $request->input('name'),
            'trigger_condition' => $request->input('trigger_condition', ''),
            'description' => $request->input('description', ''),
            'content' => $request->input('content'),
            'priority' => (int) $request->input('priority', 0),
            'enabled' => (int) $request->input('enabled', 1),
            'is_builtin' => 0,
        ]);

        return ApiResponse::success($skill, '创建成功');
    }

    public function skillUpdate(Request $request, $id)
    {
        $skill = Skill::find($id);
        if (!$skill) {
            return ApiResponse::error(404, '技能不存在');
        }

        $skill->update([
            'name' => $request->input('name', $skill->name),
            'trigger_condition' => $request->input('trigger_condition', $skill->trigger_condition),
            'description' => $request->input('description', $skill->description),
            'content' => $request->input('content', $skill->content),
            'priority' => (int) $request->input('priority', $skill->priority),
            'enabled' => (int) $request->input('enabled', $skill->enabled),
        ]);

        return ApiResponse::success($skill, '更新成功');
    }

    public function skillDelete($id)
    {
        $skill = Skill::find($id);
        if (!$skill) {
            return ApiResponse::error(404, '技能不存在');
        }

        $skill->delete();
        return ApiResponse::success(null, '删除成功');
    }

    public function skillToggle($id)
    {
        $skill = Skill::find($id);
        if (!$skill) {
            return ApiResponse::error(404, '技能不存在');
        }

        $skill->update(['enabled' => $skill->enabled ? 0 : 1]);
        return ApiResponse::success($skill, $skill->enabled ? '已启用' : '已禁用');
    }

    // =========== 工具设置管理 ===========

    /**
     * 工具列表（含启用状态与审批模式）
     */
    public function toolSettings()
    {
        // 取全量定义（含禁用工具），保证禁用后列表仍可见、可重新启用
        $tools = app(ToolService::class)->getToolDefinitions(true);
        $settings = ToolSetting::query()->get()->keyBy('tool_name');

        $data = [];
        foreach ($tools as $tool) {
            $fn = $tool['function'] ?? [];
            $name = $fn['name'] ?? '';
            if ($name === '') {
                continue;
            }
            $setting = $settings->get($name);
            $data[] = [
                'name' => $name,
                'description' => $fn['description'] ?? '',
                // 无设置记录时默认启用
                'enabled' => $setting ? (int) $setting->enabled : 1,
                // 审批模式：无记录时默认 auto（自动执行）
                'approval_mode' => $setting ? ($setting->approval_mode ?: 'auto') : 'auto',
                // run_command 附加白名单命令分组（设置页展开展示）
                'command_groups' => $name === 'run_command' ? ToolService::getCommandGroups() : null,
            ];
        }
        return ApiResponse::success($data);
    }

    /**
     * 切换工具启用状态
     */
    public function toggleToolSetting(Request $request)
    {
        $request->validate([
            'tool_name' => 'required|string|max:100',
            'enabled' => 'required|boolean',
        ]);

        $toolName = $request->input('tool_name');
        $enabled = (int) $request->input('enabled');

        ToolSetting::updateOrCreate(
            ['tool_name' => $toolName],
            ['enabled' => $enabled]
        );

        return ApiResponse::success(['tool_name' => $toolName, 'enabled' => $enabled]);
    }

    /**
     * 设置工具审批模式（auto=自动执行 confirm=需人工审批）
     */
    public function setToolApprovalMode(Request $request)
    {
        $request->validate([
            'tool_name' => 'required|string|max:100',
            'approval_mode' => 'required|string|in:auto,confirm',
        ]);

        $toolName = $request->input('tool_name');
        $approvalMode = $request->input('approval_mode');

        ToolSetting::updateOrCreate(
            ['tool_name' => $toolName],
            ['approval_mode' => $approvalMode]
        );

        return ApiResponse::success([
            'tool_name' => $toolName,
            'approval_mode' => $approvalMode,
        ]);
    }

    // =========== 智能体管理（v2.11.0 场景化智能体） ==========

    /**
     * 智能体列表（含内置与自定义，对话页与管理页共用）
     */
    public function agentList()
    {
        $agents = Agent::orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'code', 'icon', 'description', 'tools_json', 'model_id', 'sort', 'enabled', 'is_builtin', 'create_time']);

        return ApiResponse::success($agents);
    }

    public function agentShow($id)
    {
        $agent = Agent::find($id);
        if (!$agent) {
            return ApiResponse::error(404, '智能体不存在');
        }
        return ApiResponse::success($agent);
    }

    /**
     * 新建自定义智能体（code 自动生成，避免与内置冲突）
     */
    public function agentSave(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'icon' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:500',
            'system_prompt_addition' => 'required|string',
            'tools_json' => 'nullable|array',
            'tools_json.*' => 'string',
            'model_id' => 'nullable|integer',
            'sort' => 'nullable|integer',
        ]);

        $agent = Agent::create([
            'name' => $request->input('name'),
            'code' => 'custom_' . uniqid(),
            'icon' => $request->input('icon', 'fa-rocket'),
            'description' => $request->input('description', ''),
            'system_prompt_addition' => $request->input('system_prompt_addition'),
            'tools_json' => $request->input('tools_json'),
            'model_id' => $request->input('model_id'),
            'sort' => (int) $request->input('sort', 100),
            'enabled' => 1,
            'is_builtin' => 0,
        ]);

        return ApiResponse::success($agent, '创建成功');
    }

    public function agentUpdate(Request $request, $id)
    {
        $agent = Agent::find($id);
        if (!$agent) {
            return ApiResponse::error(404, '智能体不存在');
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'icon' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:500',
            'system_prompt_addition' => 'sometimes|required|string',
            'tools_json' => 'nullable|array',
            'tools_json.*' => 'string',
            'model_id' => 'nullable|integer',
            'sort' => 'nullable|integer',
        ]);

        // 请求中出现的字段取请求值；tools_json 传 null 表示恢复全量工具（局部更新语义）
        $fields = ['name', 'icon', 'description', 'system_prompt_addition', 'sort'];
        $data = [];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $data[$field] = $request->input($field);
            }
        }
        if ($request->has('tools_json')) {
            $data['tools_json'] = $request->input('tools_json');
        }
        if ($request->has('model_id')) {
            $data['model_id'] = $request->input('model_id');
        }
        $agent->update($data);

        return ApiResponse::success($agent, '更新成功');
    }

    public function agentDelete($id)
    {
        $agent = Agent::find($id);
        if (!$agent) {
            return ApiResponse::error(404, '智能体不存在');
        }
        if ($agent->is_builtin) {
            return ApiResponse::error(400, '内置智能体不可删除，可禁用');
        }

        // 解绑引用该智能体的会话（回退为通用助手）
        \App\Apps\CmsproAidev\Models\Session::where('agent_id', $agent->id)->update(['agent_id' => null]);
        $agent->delete();
        return ApiResponse::success(null, '删除成功');
    }

    public function agentToggle($id)
    {
        $agent = Agent::find($id);
        if (!$agent) {
            return ApiResponse::error(404, '智能体不存在');
        }

        $agent->update(['enabled' => $agent->enabled ? 0 : 1]);
        return ApiResponse::success($agent, $agent->enabled ? '已启用' : '已禁用');
    }

    // =========== 提示词模板管理（v2.11.0 指令文件） ==========

    /**
     * 模板列表（对话页 / 命令浮层与管理页共用）
     */
    public function promptList()
    {
        $prompts = Prompt::orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'description', 'content', 'sort', 'enabled', 'is_builtin', 'create_time']);

        return ApiResponse::success($prompts);
    }

    public function promptShow($id)
    {
        $prompt = Prompt::find($id);
        if (!$prompt) {
            return ApiResponse::error(404, '模板不存在');
        }
        return ApiResponse::success($prompt);
    }

    public function promptSave(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'content' => 'required|string',
            'sort' => 'nullable|integer',
        ]);

        $prompt = Prompt::create([
            'name' => $request->input('name'),
            'description' => $request->input('description', ''),
            'content' => $request->input('content'),
            'sort' => (int) $request->input('sort', 100),
            'enabled' => 1,
            'is_builtin' => 0,
        ]);

        return ApiResponse::success($prompt, '创建成功');
    }

    public function promptUpdate(Request $request, $id)
    {
        $prompt = Prompt::find($id);
        if (!$prompt) {
            return ApiResponse::error(404, '模板不存在');
        }

        $prompt->update($request->only(['name', 'description', 'content', 'sort']));
        return ApiResponse::success($prompt, '更新成功');
    }

    public function promptDelete($id)
    {
        $prompt = Prompt::find($id);
        if (!$prompt) {
            return ApiResponse::error(404, '模板不存在');
        }
        if ($prompt->is_builtin) {
            return ApiResponse::error(400, '内置模板不可删除，可禁用');
        }

        $prompt->delete();
        return ApiResponse::success(null, '删除成功');
    }

    public function promptToggle($id)
    {
        $prompt = Prompt::find($id);
        if (!$prompt) {
            return ApiResponse::error(404, '模板不存在');
        }

        $prompt->update(['enabled' => $prompt->enabled ? 0 : 1]);
        return ApiResponse::success($prompt, $prompt->enabled ? '已启用' : '已禁用');
    }

    // =========== 记忆库透明化管理（v2.11.0） ==========

    /**
     * 记忆列表：AI 自动积累 + 手动添加的会话记忆（embedding 向量不返回）
     */
    public function memoryList(Request $request)
    {
        $query = Memory::query()->orderBy('id', 'desc');
        if ($request->filled('session_id')) {
            $query->where('session_id', (int) $request->input('session_id'));
        }
        $memories = $query->limit(500)->get(['id', 'session_id', 'content_type', 'content', 'create_time']);

        // 批量关联会话标题（会话可能已删除，回退显示 ID）
        $sessionIds = $memories->pluck('session_id')->unique()->values()->all();
        $titles = \DB::table('app_cmspro_aidev_sessions')
            ->whereIn('id', $sessionIds)
            ->pluck('title', 'id');

        return ApiResponse::success($memories->map(static function (Memory $m) use ($titles) {
            return [
                'id' => $m->id,
                'session_id' => $m->session_id,
                'session_title' => $titles[$m->session_id] ?? ('会话 #' . $m->session_id),
                'content_type' => $m->content_type,
                'content' => $m->content,
                'create_time' => $m->create_time ? $m->create_time->format('Y-m-d H:i:s') : null,
            ];
        })->values());
    }

    /**
     * 手动添加记忆（走 RagService 统一入口，可用时自动向量化）
     */
    public function memorySave(Request $request)
    {
        $request->validate([
            'session_id' => 'required|integer|exists:app_cmspro_aidev_sessions,id',
            'content' => 'required|string|max:5000',
            'content_type' => 'nullable|string|in:qa,summary,manual',
        ]);

        $this->ragService->addMemory(
            (int) $request->input('session_id'),
            (string) $request->input('content'),
            (string) $request->input('content_type', 'manual')
        );

        return ApiResponse::success(null, '记忆已添加');
    }

    /**
     * 删除单条记忆
     */
    public function memoryDelete($id)
    {
        $memory = Memory::find($id);
        if (!$memory) {
            return ApiResponse::error(404, '记忆不存在');
        }

        $memory->delete();
        return ApiResponse::success(null, '删除成功');
    }

    /**
     * 批量删除记忆（列表多选）
     */
    public function memoryBatchDelete(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
        ]);

        $ids = array_map('intval', (array) $request->input('ids'));
        $deleted = Memory::whereIn('id', $ids)->delete();

        return ApiResponse::success(['deleted' => $deleted], '已删除 ' . $deleted . ' 条记忆');
    }

    /**
     * 清空记忆（传 session_id 清空该会话，否则清空全部）
     */
    public function memoryClear(Request $request)
    {
        $request->validate([
            'session_id' => 'nullable|integer',
        ]);

        $query = Memory::query();
        $scope = '全部会话';
        if ($request->filled('session_id')) {
            $sessionId = (int) $request->input('session_id');
            $query->where('session_id', $sessionId);
            $scope = '会话 #' . $sessionId;
        }

        $deleted = $query->delete();
        return ApiResponse::success(['deleted' => $deleted, 'scope' => $scope], '已清空 ' . $scope . ' 的 ' . $deleted . ' 条记忆');
    }
}
