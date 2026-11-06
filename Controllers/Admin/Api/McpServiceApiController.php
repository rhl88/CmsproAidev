<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\McpAudit;
use App\Apps\CmsproAidev\Models\McpKey;
use App\Apps\CmsproAidev\Models\McpServiceSetting;
use App\Apps\CmsproAidev\Models\Project;
use App\Apps\CmsproAidev\Services\McpServer\ToolMapper;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * MCP 服务端管理 API 控制器。
 *
 * 服务配置（开关/前缀/白名单/限流/确认 TTL）、访问凭据 CRUD 与权限矩阵、审计查询。
 * 全部端点位于 auth:admin 域内。
 */
class McpServiceApiController extends Controller
{
    public function __construct(protected ToolMapper $mapper = new ToolMapper())
    {
    }

    /**
     * 服务配置 + 端点地址 + 工具清单（按风险分组）。
     */
    public function config(): array
    {
        $setting = McpServiceSetting::fetch();

        return ApiResponse::success($this->settingPayload($setting));
    }

    /**
     * 保存服务配置。
     */
    public function saveConfig(Request $request): array
    {
        $validated = $request->validate([
            'enabled' => 'nullable|boolean',
            'ip_allowlist' => 'nullable|array|max:100',
            'ip_allowlist.*' => 'string|max:64',
            'rate_limit_max' => 'nullable|integer|min:1|max:100000',
            'rate_limit_window' => 'nullable|integer|min:1|max:86400',
            'confirm_ttl' => 'nullable|integer|min:10|max:86400',
            'result_max_bytes' => 'nullable|integer|min:1024|max:10485760',
        ]);

        $setting = McpServiceSetting::fetch();

        if (array_key_exists('enabled', $validated)) {
            $setting->enabled = !empty($validated['enabled']) ? 1 : 0;
        }
        if (array_key_exists('ip_allowlist', $validated)) {
            $setting->setIpAllowlist((array) $validated['ip_allowlist']);
        }
        foreach (['rate_limit_max', 'rate_limit_window', 'confirm_ttl', 'result_max_bytes'] as $field) {
            if (array_key_exists($field, $validated)) {
                $setting->{$field} = (int) $validated[$field];
            }
        }
        $setting->save();

        return ApiResponse::success($this->settingPayload($setting), '保存成功');
    }

    /**
     * 重新生成随机路由前缀（更换后所有客户端需同步更新端点地址）。
     */
    public function regeneratePrefix(): array
    {
        $setting = McpServiceSetting::fetch();
        $setting->regeneratePrefix();

        return ApiResponse::success($this->settingPayload($setting), '前缀已重新生成');
    }

    /**
     * 凭据列表（令牌掩码，不回传哈希）。
     */
    public function keys(): array
    {
        $keys = McpKey::orderBy('id', 'asc')->get()->map(fn (McpKey $key) => $key->toListItem());

        return ApiResponse::success($keys);
    }

    /**
     * 创建凭据（明文令牌仅本次响应返回一次）。
     */
    public function storeKey(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'project_id' => 'nullable|integer|min:1',
            'expires_in_days' => 'nullable|integer|in:7,30,90',
            'tool_ids' => 'nullable|array',
            'tool_ids.*' => 'string|max:64',
        ]);

        if (McpKey::where('name', trim((string) $validated['name']))->exists()) {
            return ApiResponse::error(40101, '该凭据名称已存在');
        }
        if (($validated['project_id'] ?? null) !== null && !Project::find((int) $validated['project_id'])) {
            return ApiResponse::error(40102, '绑定的项目不存在');
        }

        $token = McpKey::generateToken();
        $key = new McpKey([
            'name' => trim((string) $validated['name']),
            'token_hash' => $token['hash'],
            'project_id' => $validated['project_id'] ?? null,
            'tool_ids' => $this->sanitizeToolIds((array) ($validated['tool_ids'] ?? [])),
            'expires_at' => isset($validated['expires_in_days'])
                ? date('Y-m-d H:i:s', time() + ((int) $validated['expires_in_days']) * 86400)
                : null,
            'enabled' => 1,
        ]);
        $key->save();

        $payload = $key->toListItem();
        $payload['token'] = $token['token'];

        return ApiResponse::success($payload, '创建成功（令牌仅显示一次，请立即复制保存）');
    }

    /**
     * 更新凭据（名称/项目/有效期/启停/授权工具；不涉及令牌）。
     */
    public function updateKey(Request $request, int $id): array
    {
        $key = McpKey::find($id);
        if ($key === null) {
            return ApiResponse::error(404, '凭据不存在');
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:50',
            'project_id' => 'nullable|integer|min:1',
            'clear_project' => 'nullable|boolean',
            'expires_in_days' => 'nullable|integer|in:0,7,30,90',
            'enabled' => 'nullable|boolean',
            'tool_ids' => 'nullable|array',
            'tool_ids.*' => 'string|max:64',
        ]);

        if (array_key_exists('name', $validated)) {
            $name = trim((string) $validated['name']);
            if ($name !== '' && McpKey::where('name', $name)->where('id', '!=', $id)->exists()) {
                return ApiResponse::error(40101, '该凭据名称已存在');
            }
            $key->name = $name;
        }
        if (!empty($validated['clear_project'])) {
            $key->project_id = null;
        } elseif (array_key_exists('project_id', $validated)) {
            $projectId = $validated['project_id'] !== null ? (int) $validated['project_id'] : null;
            if ($projectId !== null && !Project::find($projectId)) {
                return ApiResponse::error(40102, '绑定的项目不存在');
            }
            $key->project_id = $projectId;
        }
        if (array_key_exists('expires_in_days', $validated)) {
            $days = (int) $validated['expires_in_days'];
            $key->expires_at = $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
        }
        if (array_key_exists('enabled', $validated)) {
            $key->enabled = !empty($validated['enabled']) ? 1 : 0;
        }
        if (array_key_exists('tool_ids', $validated)) {
            $key->tool_ids = $this->sanitizeToolIds((array) $validated['tool_ids']);
        }

        $key->save();

        return ApiResponse::success($key->toListItem(), '更新成功');
    }

    /**
     * 删除凭据。
     */
    public function destroyKey(int $id): array
    {
        $key = McpKey::find($id);
        if ($key === null) {
            return ApiResponse::error(404, '凭据不存在');
        }

        $key->delete();

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * 切换凭据启停。
     */
    public function toggleKey(int $id): array
    {
        $key = McpKey::find($id);
        if ($key === null) {
            return ApiResponse::error(404, '凭据不存在');
        }

        $key->enabled = (int) $key->enabled === 1 ? 0 : 1;
        $key->save();

        return ApiResponse::success($key->toListItem(), (int) $key->enabled === 1 ? '已启用' : '已停用');
    }

    /**
     * 仅授权低风险工具（安全默认）。
     */
    public function lowRiskOnly(int $id): array
    {
        $key = McpKey::find($id);
        if ($key === null) {
            return ApiResponse::error(404, '凭据不存在');
        }

        $lowRisk = array_keys(array_filter(
            ToolMapper::EXPOSED,
            fn (array $meta) => $meta[0] === ToolMapper::RISK_LOW
        ));
        $key->tool_ids = array_values(array_intersect($this->mapper->exposedToolIds(), $lowRisk));
        $key->save();

        return ApiResponse::success($key->toListItem(), '已恢复为仅授权低风险工具');
    }

    /**
     * 审计列表（分页，最新在前）。
     */
    public function audits(Request $request): array
    {
        $validated = $request->validate([
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'key_id' => 'nullable|integer|min:1',
        ]);

        $query = McpAudit::query()->orderBy('id', 'desc');
        if (!empty($validated['key_id'])) {
            $query->where('mcp_key_id', (int) $validated['key_id']);
        }

        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get()->map(fn (McpAudit $audit) => [
            'id' => $audit->id,
            'ip' => $audit->ip,
            'mcp_key_id' => $audit->mcp_key_id,
            'tool' => $audit->tool,
            'action' => $audit->action,
            'message' => $audit->message,
            'duration_ms' => (float) $audit->duration_ms,
            'create_time' => $audit->create_time?->format('Y-m-d H:i:s'),
        ]);

        return ApiResponse::success([
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'items' => $rows,
        ]);
    }

    /**
     * 配置响应载荷（含端点地址与工具清单分组）。
     */
    protected function settingPayload(McpServiceSetting $setting): array
    {
        $riskGroups = [];
        foreach ($this->mapper->exposedToolIds() as $toolId) {
            $meta = ToolMapper::EXPOSED[$toolId] ?? [ToolMapper::RISK_LOW, false];
            $riskGroups[$meta[0]][] = [
                'name' => $toolId,
                'needs_confirm' => (bool) $meta[1],
            ];
        }

        return [
            'enabled' => (int) $setting->enabled,
            'path_prefix' => $setting->path_prefix,
            'endpoint_url' => $setting->endpointUrl(),
            'ip_allowlist' => $setting->getIpAllowlist(),
            'rate_limit_max' => (int) $setting->rate_limit_max,
            'rate_limit_window' => (int) $setting->rate_limit_window,
            'confirm_ttl' => (int) $setting->confirm_ttl,
            'result_max_bytes' => (int) $setting->result_max_bytes,
            'risk_groups' => $riskGroups,
            'exposed_tool_count' => count($this->mapper->exposedToolIds()),
        ];
    }

    /**
     * 工具授权清单规范化：去重 + 仅保留暴露清单内的工具。
     *
     * @param  array<int, string>  $toolIds
     * @return array<int, string>
     */
    protected function sanitizeToolIds(array $toolIds): array
    {
        return array_values(array_intersect(
            $this->mapper->exposedToolIds(),
            array_values(array_unique(array_map('strval', $toolIds)))
        ));
    }
}
