<?php

namespace App\Apps\CmsproAidev\Services\Mcp;

use App\Apps\CmsproAidev\Models\McpServer;
use App\Enums\AppStatus;
use App\Models\AppModel;
use Illuminate\Support\Facades\Log;

/**
 * 本地服务 MCP 无缝接入。
 *
 * 当「CmsPro 本地服务」应用已安装启用时，一键完成 AI 开发助手侧的 MCP 接入：
 * 1. 必要时开启本地服务的 MCP 服务开关
 * 2. 创建（或复用）名为「AI开发助手」的专属访问凭据，全工具授权、永不过期
 * 3. 在本应用注册 MCP 服务器 local-service（端点 + 鉴权头，令牌加密存储）
 * 4. 立即执行工具发现并登记默认人工审批
 *
 * 跨应用协作约定：本地服务侧全部通过其 McpService / ServiceManager 的 public
 * 接口操作，CmsproLocalservice 不做任何改动；本类所有跨应用调用均做降级防御，
 * 本地服务缺失或异常时返回可读错误，绝不影响 AI 助手自身功能。
 *
 * 安全说明：全工具授权是管理员点击「一键接入」的明确授权动作；工具实际执行时
 * 仍受两层防护——本应用「新工具默认人工审批」+ 本地服务 MCP 高风险确认门。
 */
class LocalServiceMcp
{
    /** 本地服务应用标识（apps.app_id） */
    public const SERVICE_APP_ID = 'cmspro.localservice';

    /** 本应用侧 MCP 服务器标识（工具命名空间 mcp__local-service__{tool}） */
    public const SERVER_NAME = 'local-service';

    /** 本地服务侧专属凭据名 */
    public const KEY_NAME = 'AI开发助手';

    /**
     * 接入状态检测（供界面渲染检测条）。
     *
     * @return array{available: bool, installed: bool, enabled: bool, mcp_ready: bool,
     *     integrated: bool, endpoint: string, tool_count: int, reason: string}
     */
    public function detect(): array
    {
        $state = [
            'available' => false,
            'installed' => false,
            'enabled' => false,
            'mcp_ready' => false,
            'integrated' => false,
            'endpoint' => '',
            'tool_count' => 0,
            'reason' => '',
        ];

        // 应用安装/启用状态
        $app = null;
        try {
            $app = AppModel::where('app_id', self::SERVICE_APP_ID)->first();
        } catch (\Throwable $e) {
            $state['reason'] = '无法读取应用列表';

            return $state;
        }

        if ($app === null) {
            $state['reason'] = '本地服务未安装';

            return $state;
        }
        $state['installed'] = true;
        $state['enabled'] = $app->status === AppStatus::ENABLED;
        if (! $state['enabled']) {
            $state['reason'] = '本地服务已安装但未启用';

            return $state;
        }

        // 本地服务 MCP 组件与开关状态
        $mcp = $this->resolveLocalMcp($state);
        if ($mcp === null) {
            return $state;
        }

        try {
            $config = $mcp->config();
        } catch (\Throwable $e) {
            Log::debug('[mcp] 读取本地服务 MCP 配置失败', ['error' => $e->getMessage()]);
            $state['reason'] = '本地服务 MCP 组件不可用（版本过旧？）';

            return $state;
        }

        $state['mcp_ready'] = (bool) $config['enabled'];
        $state['endpoint'] = $this->buildEndpoint($config);
        if (! $state['mcp_ready']) {
            $state['reason'] = '本地服务 MCP 服务未开启';

            return $state;
        }

        // 本应用侧接入状态
        $server = McpServer::where('name', self::SERVER_NAME)->first();
        if ($server !== null) {
            $state['integrated'] = true;
            $state['tool_count'] = count($server->getToolsCache());
            $state['available'] = true;

            return $state;
        }

        $state['available'] = true;
        $state['reason'] = '可一键接入';

        return $state;
    }

    /**
     * 一键接入：开启 MCP（如未开）→ 专属凭据（全工具/永不过期）→ 注册服务器 → 同步工具。
     *
     * @return array{success: bool, server?: array, tool_count?: int, created_key?: bool, error?: string}
     */
    public function integrate(): array
    {
        $state = $this->detect();
        if (! $state['installed'] || ! $state['enabled']) {
            return ['success' => false, 'error' => '本地服务未安装或未启用，请先在应用管理中安装启用'];
        }

        $mcp = $this->resolveLocalMcp($state);
        if ($mcp === null) {
            return ['success' => false, 'error' => $state['reason']];
        }

        // 1. 开启本地服务 MCP 服务（用户点击接入即视为明确开启授权）
        try {
            $config = $mcp->config();
            if (empty($config['enabled'])) {
                $mcp->saveConfig(['enabled' => true]);
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '开启本地服务 MCP 失败：'.$e->getMessage()];
        }

        // 2. 专属凭据：全工具授权 + 永不过期（已存在则同步到该状态）
        try {
            $toolIds = $mcp->registeredToolIds();
            $key = \App\Apps\CmsproLocalservice\Models\McpKey::where('name', self::KEY_NAME)->first();
            $createdKey = false;

            if ($key === null) {
                $mcp->createKey([
                    'name' => self::KEY_NAME,
                    'tool_ids' => $toolIds,
                    'expires_days' => -1,
                ]);
                $createdKey = true;
            } else {
                $mcp->updateKey((int) $key->id, [
                    'tool_ids' => $toolIds,
                    'expires_days' => -1,
                    'active' => true,
                ]);
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '创建本地服务访问凭据失败：'.$e->getMessage()];
        }

        // 3. 读取端点（开启 MCP 后重新读取，确保拿到最新前缀）
        try {
            $config = $mcp->config();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '读取本地服务 MCP 端点失败：'.$e->getMessage()];
        }
        $endpoint = $this->buildEndpoint($config);

        // 4. 本应用侧注册/更新 MCP 服务器（凭据 Token 经本地服务模型直读，加密存储）
        try {
            $token = (string) \App\Apps\CmsproLocalservice\Models\McpKey::where('name', self::KEY_NAME)->value('token');
            if ($token === '') {
                return ['success' => false, 'error' => '本地服务凭据令牌为空'];
            }

            $server = McpServer::where('name', self::SERVER_NAME)->first();
            if ($server === null) {
                $server = new McpServer(['name' => self::SERVER_NAME]);
            }
            $server->transport_type = McpServer::TRANSPORT_HTTP;
            $server->endpoint_url = $endpoint;
            $server->timeout_seconds = 45;
            $server->enabled = 1;
            $server->setEncryptedHeaders(['Authorization' => 'Bearer '.$token]);
            $server->save();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '注册 MCP 服务器失败：'.$e->getMessage()];
        }

        // 5. 立即工具发现 + 默认审批（失败不回滚配置，返回部分成功提示便于排障）
        $client = app(McpClientService::class);
        $result = $client->listTools($server);
        if (! $result['success']) {
            return [
                'success' => false,
                'error' => '接入配置已完成，但工具发现失败：'.($result['error'] ?? '未知错误')
                    .'。请确认本地服务正在运行，稍后可在列表中点「工具」重试。',
            ];
        }

        $tools = $result['tools'] ?? [];
        $server->setToolsCache($tools);
        $server->last_synced_at = date('Y-m-d H:i:s');
        $server->last_error = null;
        $server->save();

        $client->registerDefaultApproval(self::SERVER_NAME, $tools);

        return [
            'success' => true,
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'endpoint_url' => $server->endpoint_url,
                'enabled' => (int) $server->enabled,
            ],
            'tool_count' => count($tools),
            'created_key' => $createdKey,
        ];
    }

    /**
     * 解析本地服务 MCP 管理服务（应用未启用或组件缺失时返回 null 并填充原因）。
     *
     * @param  array<string, mixed>  $state  detect 状态数组，失败时回填 reason
     */
    protected function resolveLocalMcp(array &$state): ?object
    {
        if (! class_exists(\App\Apps\CmsproLocalservice\Services\McpService::class)) {
            $state['reason'] = '本地服务组件不可用';

            return null;
        }

        try {
            return app(\App\Apps\CmsproLocalservice\Services\McpService::class);
        } catch (\Throwable $e) {
            Log::debug('[mcp] 本地服务 McpService 实例化失败', ['error' => $e->getMessage()]);
            $state['reason'] = '本地服务组件不可用';

            return null;
        }
    }

    /**
     * 拼接 MCP 端点：本机中继地址 + MCP 路径（形如 http://127.0.0.1:9501/mcp-xxx/mcp）。
     *
     * @param  array<string, mixed>  $config  McpService::config() 结果
     */
    protected function buildEndpoint(array $config): string
    {
        $base = '';
        try {
            $base = app(\App\Apps\CmsproLocalservice\Services\ServiceManager::class)->relayBaseUrl();
        } catch (\Throwable $e) {
            Log::debug('[mcp] 读取本地服务中继地址失败', ['error' => $e->getMessage()]);
        }

        return rtrim($base, '/').(string) ($config['mcp_path'] ?? '');
    }
}
