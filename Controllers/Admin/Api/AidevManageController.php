<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\Rule;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AidevManageController extends Controller
{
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
}
