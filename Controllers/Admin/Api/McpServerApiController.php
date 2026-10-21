<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\McpServer;
use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Services\Mcp\McpClientService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * MCP 服务器管理 API 控制器。
 *
 * 外部 MCP 服务器的接入配置管理：增删改查、连接测试、工具发现。
 * 工具发现结果写入 tools_cache，ToolService 据此把 mcp__{server}__{tool}
 * 并入对话的工具体系。
 */
class McpServerApiController extends Controller
{
    public function __construct(protected McpClientService $client)
    {
    }

    /**
     * 服务器列表（鉴权头以掩码形式返回，不回传明文）。
     */
    public function index(): array
    {
        $servers = McpServer::orderBy('id', 'asc')->get()->map(fn (McpServer $server) => $this->format($server));

        return ApiResponse::success($servers);
    }

    /**
     * 新建服务器。
     */
    public function store(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'transport_type' => 'nullable|string|in:http,stdio',
            'endpoint_url' => 'nullable|string|max:500',
            'headers' => 'nullable|array|max:20',
            'timeout_seconds' => 'nullable|integer|min:1|max:300',
            'enabled' => 'nullable|boolean',
        ]);

        $name = strtolower(trim((string) $validated['name']));
        if (!McpServer::isNameValid($name)) {
            return ApiResponse::error(40001, '服务器标识仅允许小写字母、数字与连字符（1-50 字符）');
        }
        if (McpServer::where('name', $name)->exists()) {
            return ApiResponse::error(40002, '该服务器标识已存在');
        }

        $endpoint = trim((string) ($validated['endpoint_url'] ?? ''));
        $endpointError = $this->validateEndpointUrl($endpoint);
        if ($endpointError !== null) {
            return ApiResponse::error(40003, $endpointError);
        }

        $server = new McpServer([
            'name' => $name,
            'transport_type' => $validated['transport_type'] ?? McpServer::TRANSPORT_HTTP,
            'endpoint_url' => $endpoint,
            'timeout_seconds' => (int) ($validated['timeout_seconds'] ?? 30),
            'enabled' => !empty($validated['enabled']) ? 1 : 0,
        ]);
        $server->setEncryptedHeaders((array) ($validated['headers'] ?? []));
        $server->save();

        return ApiResponse::success($this->format($server), '创建成功');
    }

    /**
     * 更新服务器（headers 缺省时保持原值，避免误清空鉴权配置）。
     */
    public function update(Request $request, int $id): array
    {
        $server = McpServer::find($id);
        if ($server === null) {
            return ApiResponse::error(404, 'MCP 服务器不存在');
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:50',
            'transport_type' => 'nullable|string|in:http,stdio',
            'endpoint_url' => 'nullable|string|max:500',
            'headers' => 'nullable|array|max:20',
            'timeout_seconds' => 'nullable|integer|min:1|max:300',
            'enabled' => 'nullable|boolean',
        ]);

        if (array_key_exists('name', $validated)) {
            $name = strtolower(trim((string) $validated['name']));
            if (!McpServer::isNameValid($name)) {
                return ApiResponse::error(40001, '服务器标识仅允许小写字母、数字与连字符（1-50 字符）');
            }
            if (McpServer::where('name', $name)->where('id', '!=', $id)->exists()) {
                return ApiResponse::error(40002, '该服务器标识已存在');
            }
            $server->name = $name;
        }

        if (array_key_exists('endpoint_url', $validated)) {
            $endpoint = trim((string) $validated['endpoint_url']);
            $endpointError = $this->validateEndpointUrl($endpoint);
            if ($endpointError !== null) {
                return ApiResponse::error(40003, $endpointError);
            }
            $server->endpoint_url = $endpoint;
        }

        if (array_key_exists('transport_type', $validated)) {
            $server->transport_type = $validated['transport_type'];
        }
        if (array_key_exists('timeout_seconds', $validated)) {
            $server->timeout_seconds = (int) $validated['timeout_seconds'];
        }
        if (array_key_exists('enabled', $validated)) {
            $server->enabled = !empty($validated['enabled']) ? 1 : 0;
        }
        if (array_key_exists('headers', $validated)) {
            $server->setEncryptedHeaders((array) $validated['headers']);
        }

        $server->save();

        return ApiResponse::success($this->format($server), '更新成功');
    }

    /**
     * 切换启用状态。
     */
    public function toggle(int $id): array
    {
        $server = McpServer::find($id);
        if ($server === null) {
            return ApiResponse::error(404, 'MCP 服务器不存在');
        }

        $server->enabled = (int) $server->enabled === 1 ? 0 : 1;
        $server->save();

        return ApiResponse::success($this->format($server), (int) $server->enabled === 1 ? '已启用' : '已禁用');
    }

    /**
     * 删除服务器。
     */
    public function destroy(int $id): array
    {
        $server = McpServer::find($id);
        if ($server === null) {
            return ApiResponse::error(404, 'MCP 服务器不存在');
        }

        $server->delete();

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * 连接测试：initialize 握手 + tools/list，返回服务器信息与工具数。
     */
    public function test(int $id): array
    {
        $server = McpServer::find($id);
        if ($server === null) {
            return ApiResponse::error(404, 'MCP 服务器不存在');
        }

        $result = $this->client->testConnection($server);
        if (!$result['success']) {
            return ApiResponse::error(50010, $result['error'] ?? '连接失败');
        }

        return ApiResponse::success([
            'server_info' => $result['server_info'],
            'tool_count' => $result['tool_count'],
            'tools' => $this->summarizeTools($result['tools'] ?? []),
        ], '连接成功');
    }

    /**
     * 工具发现：拉取远端工具清单并写入缓存，同时为新工具建立默认 confirm 审批。
     */
    public function sync(int $id): array
    {
        $server = McpServer::find($id);
        if ($server === null) {
            return ApiResponse::error(404, 'MCP 服务器不存在');
        }

        $result = $this->client->listTools($server);
        if (!$result['success']) {
            // 记录最近错误，便于运维排障（service 内部已写 last_error）
            return ApiResponse::error(50010, $result['error'] ?? '工具发现失败');
        }

        $tools = $result['tools'] ?? [];
        $server->setToolsCache($tools);
        $server->last_synced_at = date('Y-m-d H:i:s');
        $server->last_error = null;
        $server->save();

        $registered = $this->registerDefaultApproval($server->name, $tools);

        return ApiResponse::success([
            'tool_count' => count($tools),
            'tools' => $this->summarizeTools($tools),
            'registered_default_approval' => $registered,
        ], '工具发现完成');
    }

    /**
     * 为新发现的 MCP 工具建立默认 confirm 审批（人工在环，符合 MCP 安全建议）。
     *
     * 已有配置的工具保持用户设置不变，仅补建缺失项。
     *
     * @param  array<int, mixed>  $tools
     * @return int  新建的审批配置数
     */
    protected function registerDefaultApproval(string $serverName, array $tools): int
    {
        $created = 0;
        $now = date('Y-m-d H:i:s');

        foreach ($tools as $tool) {
            if (!is_array($tool) || empty($tool['name'])) {
                continue;
            }
            $toolName = McpServer::buildToolName($serverName, (string) $tool['name']);

            try {
                if (ToolSetting::where('tool_name', $toolName)->exists()) {
                    continue;
                }
                ToolSetting::create([
                    'tool_name' => $toolName,
                    'enabled' => 1,
                    'approval_mode' => 'confirm',
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
                $created++;
            } catch (\Throwable $e) {
                Log::warning('[mcp] 默认审批配置创建失败', ['tool' => $toolName, 'error' => $e->getMessage()]);
            }
        }

        return $created;
    }

    /**
     * 端点安全校验：允许 https 或本机回环 http。
     */
    protected function validateEndpointUrl(string $url): ?string
    {
        if ($url === '') {
            return '请填写 MCP 端点地址';
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '端点地址格式不合法（需形如 https://host/path）';
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);

        if ($scheme === 'https') {
            return null;
        }
        if ($scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return null;
        }

        return '出于安全考虑，非本机地址的 MCP 端点必须使用 https';
    }

    /**
     * 工具清单摘要（供界面展示，不返回完整 inputSchema 以控制响应体量）。
     *
     * @param  array<int, mixed>  $tools
     * @return array<int, array{name:string, description:string}>
     */
    protected function summarizeTools(array $tools): array
    {
        $summary = [];
        foreach ($tools as $tool) {
            if (!is_array($tool) || empty($tool['name'])) {
                continue;
            }
            $summary[] = [
                'name' => (string) $tool['name'],
                'description' => (string) ($tool['description'] ?? ''),
            ];
        }

        return $summary;
    }

    /**
     * 格式化服务器输出（鉴权头掩码，绝不回传明文）。
     */
    protected function format(McpServer $server): array
    {
        return [
            'id' => $server->id,
            'name' => $server->name,
            'transport_type' => $server->transport_type,
            'endpoint_url' => $server->endpoint_url,
            'headers_masked' => $server->getMaskedHeaders(),
            'enabled' => (int) $server->enabled,
            'timeout_seconds' => (int) $server->timeout_seconds,
            'tool_count' => count($server->getToolsCache()),
            'tools' => $this->summarizeTools($server->getToolsCache()),
            'last_error' => (string) ($server->last_error ?? ''),
            'last_synced_at' => $server->last_synced_at?->format('Y-m-d H:i:s'),
            'create_time' => $server->create_time?->format('Y-m-d H:i:s'),
        ];
    }
}