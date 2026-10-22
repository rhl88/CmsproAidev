<?php

namespace App\Apps\CmsproAidev\Services\Mcp;

use App\Apps\CmsproAidev\Models\McpServer;
use Illuminate\Support\Facades\Log;

/**
 * MCP 客户端服务（门面）。
 *
 * 编排 MCP 协议生命周期并归一化结果，供 ToolService 与后台管理端调用：
 * - initialize 握手（含 protocolVersion / clientInfo / capabilities）→ notifications/initialized
 * - tools/list（支持 nextCursor 分页）
 * - tools/call（content[] 归一化为文本输出）
 *
 * 统一返回结构与内置工具同构：成功 `['success' => true, ...]`，
 * 失败 `['success' => false, 'error' => string]`——单服务器故障只影响该次调用，
 * 不向调用方抛异常，保证 agent 对话流不中断。
 *
 * MVP 仅支持 Streamable HTTP 传输；调用前强制端点安全校验
 * （https 或本机回环 http），并强制服务器级超时。
 */
class McpClientService
{
    /** MCP 协议版本（2025-03-26 修订版） */
    public const PROTOCOL_VERSION = '2025-03-26';

    /** tools/list 分页最大轮次（防异常服务器无限翻页） */
    private const MAX_LIST_PAGES = 20;

    /** 工具输出截断上限（字节），防止远端超大返回撑爆对话上下文 */
    public const MAX_OUTPUT_BYTES = 32768;

    public function __construct(protected ?McpHttpTransport $transport = null)
    {
        $this->transport = $transport ?? new McpHttpTransport();
    }

    /**
     * 工具发现：initialize 握手 → tools/list（含分页）。
     *
     * @return array{success: bool, tools?: array, server_info?: array, error?: string}
     */
    public function listTools(McpServer $server): array
    {
        $handshake = $this->handshake($server);
        if (!$handshake['success']) {
            return $handshake;
        }
        $sessionId = $handshake['session_id'];

        try {
            $tools = [];
            $cursor = null;
            $pages = 0;

            do {
                $params = $cursor !== null ? ['cursor' => $cursor] : new \stdClass();
                $response = $this->rpc($server, 'tools/list', $params, $sessionId, $handshake['session_id']);

                if (!$response['success']) {
                    return $response;
                }

                $result = $response['result'] ?? [];
                foreach ((array) ($result['tools'] ?? []) as $tool) {
                    if (is_array($tool) && isset($tool['name'])) {
                        $tools[] = $tool;
                    }
                }

                $cursor = $result['nextCursor'] ?? null;
                $pages++;
            } while (!empty($cursor) && $pages < self::MAX_LIST_PAGES);

            return [
                'success' => true,
                'tools' => $tools,
                'server_info' => $handshake['server_info'],
                'session_id' => $handshake['session_id'],
            ];
        } catch (\Throwable $e) {
            return $this->failure($server, '工具发现失败：'.$e->getMessage());
        }
    }

    /**
     * 调用远端工具。
     *
     * @return array{success: bool, output?: string, error?: string}
     */
    public function callTool(McpServer $server, string $toolName, array $arguments): array
    {
        if ((int) $server->enabled !== 1) {
            return ['success' => false, 'error' => "MCP 服务器 {$server->name} 未启用"];
        }

        $handshake = $this->handshake($server);
        if (!$handshake['success']) {
            return $handshake;
        }

        try {
            $response = $this->rpc(
                $server,
                'tools/call',
                ['name' => $toolName, 'arguments' => (object) $arguments],
                $handshake['session_id']
            );

            if (!$response['success']) {
                return $response;
            }

            $result = $response['result'] ?? [];
            $output = $this->normalizeContent((array) ($result['content'] ?? []));

            // MCP 执行错误与协议错误分离：isError 标记为业务失败但保留输出供 AI 参考
            if (!empty($result['isError'])) {
                return [
                    'success' => false,
                    'error' => $output !== '' ? $output : 'MCP 工具执行返回错误',
                ];
            }

            return ['success' => true, 'output' => $this->truncate($output)];
        } catch (\Throwable $e) {
            return $this->failure($server, '调用 MCP 工具失败：'.$e->getMessage());
        }
    }

    /**
     * 连接测试：握手 + 工具发现，返回服务器信息与工具数。
     *
     * @return array{success: bool, server_info?: array, tool_count?: int, tools?: array, error?: string}
     */
    public function testConnection(McpServer $server): array
    {
        $result = $this->listTools($server);
        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'server_info' => $result['server_info'] ?? [],
            'tool_count' => count($result['tools'] ?? []),
            'tools' => $result['tools'] ?? [],
        ];
    }

    /**
     * 执行 initialize 握手（initialize 请求 + initialized 通知）。
     *
     * @return array{success: bool, session_id?: string|null, server_info?: array, error?: string}
     */
    protected function handshake(McpServer $server): array
    {
        $endpointError = $this->validateEndpoint($server);
        if ($endpointError !== null) {
            return ['success' => false, 'error' => $endpointError];
        }

        try {
            $params = [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => new \stdClass(),
                'clientInfo' => ['name' => 'cmspro-aidev', 'version' => '2.11.10'],
            ];
            $response = $this->rpc($server, 'initialize', $params, null, null, true);

            if (!$response['success']) {
                return $response;
            }

            $sessionId = $response['session_id'] ?? null;

            // 握手完成通知（无响应体，失败不致命——部分服务器实现忽略该通知）
            try {
                $this->transport->send($server, [
                    'jsonrpc' => '2.0',
                    'method' => 'notifications/initialized',
                ], $sessionId);
            } catch (\Throwable $e) {
                Log::debug('[mcp] initialized 通知发送失败（忽略）', ['server' => $server->name, 'error' => $e->getMessage()]);
            }

            return [
                'success' => true,
                'session_id' => $sessionId,
                'server_info' => (array) ($response['result']['serverInfo'] ?? []),
            ];
        } catch (\Throwable $e) {
            return $this->failure($server, $e->getMessage());
        }
    }

    /**
     * 发送一次 JSON-RPC 请求并归一化响应。
     *
     * @param  bool  $handshakePhase  握手阶段（initialize 时服务器仅在成功后返回会话 ID）
     * @return array{success: bool, result?: array, session_id?: string|null, error?: string}
     */
    protected function rpc(
        McpServer $server,
        string $method,
        mixed $params,
        ?string $sessionId,
        ?string $fallbackSessionId = null,
        bool $handshakePhase = false
    ): array {
        $message = [
            'jsonrpc' => '2.0',
            'id' => $this->nextId(),
            'method' => $method,
            'params' => $params,
        ];

        $response = $this->transport->send($server, $message, $sessionId);
        $body = $response['body'];
        $effectiveSession = $response['session_id'] ?: $fallbackSessionId;

        if ($body === null) {
            return [
                'success' => false,
                'error' => 'MCP 服务器未返回响应内容',
                'session_id' => $effectiveSession,
            ];
        }

        // 协议错误（JSON-RPC error）与执行错误分离
        if (isset($body['error'])) {
            $error = $body['error'];
            $message = is_array($error) ? (string) ($error['message'] ?? '未知协议错误') : (string) $error;
            $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
            $this->recordError($server, $message);

            return [
                'success' => false,
                'error' => $code !== 0 ? "MCP 协议错误（{$code}）：{$message}" : "MCP 协议错误：{$message}",
                'session_id' => $effectiveSession,
            ];
        }

        return [
            'success' => true,
            'result' => (array) ($body['result'] ?? []),
            'session_id' => $effectiveSession,
        ];
    }

    /**
     * 端点安全校验（MVP）：允许 https，或本机回环的 http。
     *
     * 公网明文 http 一律拒绝——避免鉴权头以明文在网络上传输。
     *
     * @return string|null 错误信息，通过校验时返回 null
     */
    public function validateEndpoint(McpServer $server): ?string
    {
        if ($server->transport_type === McpServer::TRANSPORT_STDIO) {
            return 'stdio 传输将在后续版本支持，当前仅支持 Streamable HTTP';
        }

        $url = trim((string) $server->endpoint_url);
        if ($url === '') {
            return 'MCP 服务器未配置端点地址';
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return 'MCP 端点地址格式不合法';
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);

        if ($scheme === 'https') {
            return null;
        }

        if ($scheme === 'http') {
            $loopback = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
            if ($loopback) {
                return null;
            }

            return '出于安全考虑，非本机地址的 MCP 端点必须使用 https';
        }

        return '不支持的端点协议：'.$scheme.'（仅支持 https 或本机 http）';
    }

    /**
     * 为新发现的 MCP 工具建立默认 confirm 审批（人工在环，符合 MCP 安全建议）。
     *
     * 已有配置的工具保持用户设置不变，仅补建缺失项。
     *
     * @param  array<int, mixed>  $tools
     * @return int  新建的审批配置数
     */
    public function registerDefaultApproval(string $serverName, array $tools): int
    {
        $created = 0;
        $now = date('Y-m-d H:i:s');

        foreach ($tools as $tool) {
            if (!is_array($tool) || empty($tool['name'])) {
                continue;
            }
            $toolName = McpServer::buildToolName($serverName, (string) $tool['name']);

            try {
                if (\App\Apps\CmsproAidev\Models\ToolSetting::where('tool_name', $toolName)->exists()) {
                    continue;
                }
                \App\Apps\CmsproAidev\Models\ToolSetting::create([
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
     * 归一化 MCP content[] 为文本输出。
     *
     * text 直取；image 转为摘要标记（不内联 base64 全文）；
     * resource 取 uri/名称摘要；其余类型取 JSON 摘要。
     *
     * @param  array<int, mixed>  $content
     */
    protected function normalizeContent(array $content): string
    {
        $parts = [];
        foreach ($content as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string) ($item['type'] ?? '');
            switch ($type) {
                case 'text':
                    $parts[] = (string) ($item['text'] ?? '');
                    break;
                case 'image':
                    $mime = (string) ($item['mimeType'] ?? 'image');
                    $bytes = strlen((string) ($item['data'] ?? ''));
                    $parts[] = "[image: {$mime}, {$bytes} bytes]";
                    break;
                case 'resource':
                    $resource = (array) ($item['resource'] ?? []);
                    $uri = (string) ($resource['uri'] ?? '');
                    $parts[] = $uri !== '' ? "[resource: {$uri}]" : '[resource]';
                    break;
                default:
                    $parts[] = $type !== '' ? '['.$type.']' : '[unknown content]';
                    break;
            }
        }

        return trim(implode("\n", array_filter($parts, fn ($p) => $p !== '')));
    }

    /**
     * 输出截断（超出上限时截断并追加标记）。
     */
    protected function truncate(string $output): string
    {
        if (strlen($output) <= self::MAX_OUTPUT_BYTES) {
            return $output;
        }

        return substr($output, 0, self::MAX_OUTPUT_BYTES)."\n\n...[truncated 输出已截断，原长 ".strlen($output).' 字节]';
    }

    /**
     * 记录失败并归一化返回（同时落 last_error 供运维排障）。
     *
     * @return array{success: bool, error: string}
     */
    protected function failure(McpServer $server, string $error): array
    {
        $this->recordError($server, $error);

        return ['success' => false, 'error' => $error];
    }

    /**
     * 写回最近错误（失败静默，不影响主流程）。
     */
    protected function recordError(McpServer $server, string $error): void
    {
        try {
            $server->forceFill(['last_error' => mb_substr($error, 0, 1000)])->save();
        } catch (\Throwable $e) {
            Log::debug('[mcp] 记录错误失败（忽略）', ['server' => $server->name ?? '', 'error' => $e->getMessage()]);
        }
    }

    /**
     * 生成请求 ID（递增整数，单进程内唯一即可）。
     */
    protected function nextId(): int
    {
        static $id = 0;

        return ++$id;
    }
}