<?php

namespace App\Apps\CmsproAidev\Services\Mcp;

use App\Apps\CmsproAidev\Models\McpServer;
use Illuminate\Support\Facades\Http;

/**
 * MCP Streamable HTTP 传输层。
 *
 * 按 MCP 2025-03-26 规范的 Streamable HTTP 传输实现：单端点 POST，
 * 请求头 `Accept: application/json, text/event-stream`；响应体可能是
 * 单个 JSON 对象（application/json），也可能是 SSE 流（text/event-stream，
 * 事件 data 内即最终 JSON-RPC 响应）。会话经响应头 `Mcp-Session-Id` 建立，
 * 后续请求回带。
 *
 * 仅负责「发一次请求、取回一个 JSON-RPC 报文」，协议语义（握手/发现/调用）
 * 由 McpClientService 编排。
 */
class McpHttpTransport
{
    /**
     * 发送一次 JSON-RPC 报文并返回解析后的数组。
     *
     * @param  McpServer  $server   目标服务器（提供端点、鉴权头、超时）
     * @param  array      $message  JSON-RPC 请求报文
     * @param  string|null $sessionId 会话 ID（首次为 null）
     * @return array{body: array|null, session_id: string|null, status: int}
     *
     * @throws \RuntimeException 网络异常、HTTP 非 2xx、响应体无法解析时
     */
    public function send(McpServer $server, array $message, ?string $sessionId = null): array
    {
        $url = (string) $server->endpoint_url;
        if ($url === '') {
            throw new \RuntimeException('MCP 服务器未配置端点地址');
        }

        $timeout = max(1, (int) $server->timeout_seconds);
        $headers = array_merge(
            [
                'Accept' => 'application/json, text/event-stream',
                'Content-Type' => 'application/json',
            ],
            $server->getDecryptedHeaders()
        );
        if ($sessionId !== null && $sessionId !== '') {
            $headers['Mcp-Session-Id'] = $sessionId;
        }

        try {
            $response = Http::withOptions([
                'verify' => false,
                'connect_timeout' => min(10, $timeout),
                'timeout' => $timeout,
            ])
                ->withHeaders($headers)
                ->withBody(json_encode($message, JSON_UNESCAPED_UNICODE), 'application/json')
                ->post($url);
        } catch (\Throwable $e) {
            // 网络层异常（连接超时/拒绝/DNS 失败）统一转为可读错误
            throw new \RuntimeException('连接 MCP 服务器失败：'.$e->getMessage());
        }

        $status = $response->status();
        $newSessionId = $response->header('Mcp-Session-Id') ?: $sessionId;
        $contentType = (string) $response->header('Content-Type');

        if ($status < 200 || $status >= 300) {
            // 202 常用于通知类请求（无响应体），此处已排除在错误外
            throw new \RuntimeException('MCP 服务器返回异常状态（HTTP '.$status.'）');
        }

        $raw = (string) $response->body();
        if (trim($raw) === '') {
            // 通知类请求无响应体，属正常情况
            return ['body' => null, 'session_id' => $newSessionId, 'status' => $status];
        }

        $body = str_contains(strtolower($contentType), 'text/event-stream')
            ? $this->parseSseBody($raw)
            : $this->parseJsonBody($raw);

        return ['body' => $body, 'session_id' => $newSessionId, 'status' => $status];
    }

    /**
     * 解析 SSE 响应体，取首个含 JSON-RPC 响应的事件数据。
     *
     * @return array|null
     *
     * @throws \RuntimeException 无可用事件数据、或数据非法 JSON 时
     */
    protected function parseSseBody(string $raw): ?array
    {
        foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if (!str_starts_with($line, 'data:')) {
                continue;
            }

            $payload = trim(substr($line, 5));
            if ($payload === '' || $payload === '[DONE]') {
                continue;
            }

            $decoded = json_decode($payload, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new \RuntimeException('MCP 服务器返回的流式响应中未找到有效数据');
    }

    /**
     * 解析 JSON 响应体。
     *
     * @return array|null
     *
     * @throws \RuntimeException 非法 JSON 时
     */
    protected function parseJsonBody(string $raw): ?array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('MCP 服务器返回内容不是有效的 JSON');
        }

        return $decoded;
    }
}