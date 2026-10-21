<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpServer;
use App\Apps\CmsproAidev\Services\Mcp\McpClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * MCP 客户端服务测试（Streamable HTTP 传输）。
 *
 * 覆盖：initialize 握手与会话 ID、tools/list（含 nextCursor 分页）、tools/call 结果归一化、
 * JSON 与 SSE 两种响应形态、协议错误与执行错误分离、超时/网络故障归一化、端点安全校验、
 * 输出截断。
 *
 * 用 Http::fake 拦截外部请求，测试不依赖真实 MCP 服务器。
 */
class McpClientServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->createTables();
    }

    /**
     * 构造一个启用的 HTTP MCP 服务器。
     */
    private function makeServer(array $overrides = []): McpServer
    {
        return McpServer::create(array_merge([
            'name' => 'octop',
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
            'enabled' => 1,
            'timeout_seconds' => 30,
        ], $overrides));
    }

    /**
     * 构造单个 JSON-RPC 响应的 SSE 报文。
     */
    private function sseBody(array $jsonRpcResponse): string
    {
        return "event: message\ndata: ".json_encode($jsonRpcResponse, JSON_UNESCAPED_UNICODE)."\n\n";
    }

    /**
     * 伪造一个完整的 MCP 服务器：initialize + tools/list + tools/call。
     */
    private function fakeMcpServer(array $tools, array $callResult): void
    {
        $callCount = 0;
        Http::fake(function ($request) use ($tools, $callResult, &$callCount) {
            $payload = json_decode($request->body(), true);
            $method = $payload['method'] ?? '';
            $id = $payload['id'] ?? null;

            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => '2025-03-26',
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'fake-mcp', 'version' => '1.0.0'],
                ],
                'tools/list' => ['tools' => $tools],
                'tools/call' => $callResult,
                'notifications/initialized' => null,
                default => null,
            };

            if ($result === null) {
                // 通知类无响应体
                return Http::response('', 202, [
                    'Mcp-Session-Id' => 'sess-abc',
                ]);
            }

            $callCount++;

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ], 200, [
                'Content-Type' => 'application/json',
                'Mcp-Session-Id' => 'sess-abc',
            ]);
        });
    }

    public function test_list_tools_returns_discovered_tools(): void
    {
        $this->fakeMcpServer([
            ['name' => 'search', 'description' => '搜索', 'inputSchema' => ['type' => 'object', 'properties' => []]],
            ['name' => 'summarize', 'description' => '摘要', 'inputSchema' => ['type' => 'object', 'properties' => []]],
        ], ['content' => []]);

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['tools']);
        $this->assertSame('search', $result['tools'][0]['name']);
    }

    public function test_list_tools_follows_next_cursor_pagination(): void
    {
        $page = 0;
        Http::fake(function ($request) use (&$page) {
            $payload = json_decode($request->body(), true);
            $method = $payload['method'] ?? '';

            if ($method === 'initialize') {
                return Http::response([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'serverInfo' => ['name' => 'p', 'version' => '1']],
                ], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 's1']);
            }
            if ($method === 'notifications/initialized') {
                return Http::response('', 202);
            }
            if ($method === 'tools/list') {
                $page++;
                if ($page === 1) {
                    return Http::response([
                        'jsonrpc' => '2.0', 'id' => $payload['id'],
                        'result' => ['tools' => [['name' => 'a', 'inputSchema' => ['type' => 'object']]], 'nextCursor' => 'cursor-2'],
                    ], 200, ['Content-Type' => 'application/json']);
                }

                return Http::response([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['tools' => [['name' => 'b', 'inputSchema' => ['type' => 'object']]]],
                ], 200, ['Content-Type' => 'application/json']);
            }

            return Http::response('', 202);
        });

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['tools']);
        $this->assertSame(['a', 'b'], array_column($result['tools'], 'name'));
        $this->assertSame(2, $page);
    }

    public function test_call_tool_normalizes_text_content(): void
    {
        $this->fakeMcpServer([], [
            'content' => [
                ['type' => 'text', 'text' => '执行结果：成功'],
            ],
        ]);

        $result = app(McpClientService::class)->callTool($this->makeServer(), 'search', ['q' => 'x']);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('执行结果：成功', $result['output']);
    }

    public function test_call_tool_marks_is_error_as_failure(): void
    {
        $this->fakeMcpServer([], [
            'content' => [['type' => 'text', 'text' => '参数 q 缺失']],
            'isError' => true,
        ]);

        $result = app(McpClientService::class)->callTool($this->makeServer(), 'search', []);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('参数 q 缺失', (string) $result['error']);
    }

    public function test_call_tool_handles_image_content_as_summary(): void
    {
        $this->fakeMcpServer([], [
            'content' => [
                ['type' => 'image', 'mimeType' => 'image/png', 'data' => str_repeat('A', 200)],
            ],
        ]);

        $result = app(McpClientService::class)->callTool($this->makeServer(), 'screenshot', []);

        $this->assertTrue($result['success']);
        // 图片不内联全文，转为摘要标记
        $this->assertStringContainsString('image/png', $result['output']);
        $this->assertLessThan(500, strlen($result['output']));
    }

    public function test_accepts_sse_response_body(): void
    {
        Http::fake(function ($request) {
            $payload = json_decode($request->body(), true);
            if (($payload['method'] ?? '') === 'initialize') {
                return Http::response($this->sseBody([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'serverInfo' => ['name' => 's', 'version' => '1']],
                ]), 200, ['Content-Type' => 'text/event-stream', 'Mcp-Session-Id' => 'sse-1']);
            }
            if (($payload['method'] ?? '') === 'notifications/initialized') {
                return Http::response('', 202);
            }
            if (($payload['method'] ?? '') === 'tools/list') {
                return Http::response($this->sseBody([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['tools' => [['name' => 'sse_tool', 'inputSchema' => ['type' => 'object']]]],
                ]), 200, ['Content-Type' => 'text/event-stream']);
            }

            return Http::response('', 202);
        });

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertTrue($result['success']);
        $this->assertSame('sse_tool', $result['tools'][0]['name']);
    }

    public function test_protocol_error_is_normalized(): void
    {
        Http::fake(function ($request) {
            $payload = json_decode($request->body(), true);
            if (($payload['method'] ?? '') === 'initialize') {
                return Http::response(['jsonrpc' => '2.0', 'id' => $payload['id'], 'result' => []], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 'e1']);
            }
            if (($payload['method'] ?? '') === 'notifications/initialized') {
                return Http::response('', 202);
            }
            // tools/list 返回 JSON-RPC error
            return Http::response([
                'jsonrpc' => '2.0', 'id' => $payload['id'],
                'error' => ['code' => -32601, 'message' => 'Method not found'],
            ], 200, ['Content-Type' => 'application/json']);
        });

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Method not found', (string) $result['error']);
    }

    public function test_http_failure_is_normalized(): void
    {
        Http::fake([
            '*' => Http::response('Internal Server Error', 500),
        ]);

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('500', (string) $result['error']);
    }

    public function test_network_exception_is_normalized(): void
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $result = app(McpClientService::class)->listTools($this->makeServer());

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('timed out', (string) $result['error']);
    }

    public function test_disabled_server_is_rejected(): void
    {
        $server = $this->makeServer(['enabled' => 0]);

        $result = app(McpClientService::class)->callTool($server, 'search', []);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('未启用', (string) $result['error']);
    }

    public function test_plain_http_endpoint_outside_loopback_is_rejected(): void
    {
        // MVP 安全约束：内网 http 明文仅允许本机回环，公网强制 https
        $server = $this->makeServer(['endpoint_url' => 'http://mcp.example.com/mcp']);

        $result = app(McpClientService::class)->listTools($server);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('https', (string) $result['error']);
    }

    public function test_loopback_http_endpoint_is_allowed(): void
    {
        $this->fakeMcpServer([['name' => 't', 'inputSchema' => ['type' => 'object']]], ['content' => []]);

        $server = $this->makeServer(['endpoint_url' => 'http://127.0.0.1/mcp/agents']);
        $result = app(McpClientService::class)->listTools($server);

        $this->assertTrue($result['success']);
    }

    public function test_output_is_truncated_over_limit(): void
    {
        $this->fakeMcpServer([], [
            'content' => [['type' => 'text', 'text' => str_repeat('X', 50000)]],
        ]);

        $result = app(McpClientService::class)->callTool($this->makeServer(), 'big', []);

        $this->assertTrue($result['success']);
        $this->assertLessThanOrEqual(33000, strlen($result['output']));
        $this->assertStringContainsString('truncated', $result['output']);
    }

    public function test_test_connection_reports_server_info(): void
    {
        $this->fakeMcpServer([['name' => 'a', 'inputSchema' => ['type' => 'object']]], ['content' => []]);

        $result = app(McpClientService::class)->testConnection($this->makeServer());

        $this->assertTrue($result['success']);
        $this->assertSame('fake-mcp', $result['server_info']['name']);
        $this->assertSame(1, $result['tool_count']);
    }

    public function test_auth_headers_are_sent(): void
    {
        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            $header = $request->header('Authorization');
            // Laravel 请求头取值为数组形式，取首个
            $captured = is_array($header) ? ($header[0] ?? null) : $header;
            $payload = json_decode($request->body(), true);
            if (($payload['method'] ?? '') === 'initialize') {
                return Http::response(['jsonrpc' => '2.0', 'id' => $payload['id'], 'result' => ['capabilities' => (object) [], 'serverInfo' => ['name' => 'a', 'version' => '1']]], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 'h1']);
            }
            if (($payload['method'] ?? '') === 'notifications/initialized') {
                return Http::response('', 202);
            }

            return Http::response(['jsonrpc' => '2.0', 'id' => $payload['id'], 'result' => ['tools' => []]], 200, ['Content-Type' => 'application/json']);
        });

        $server = $this->makeServer();
        $server->setEncryptedHeaders(['Authorization' => 'Bearer my-token']);
        $server->save();

        app(McpClientService::class)->listTools($server);

        $this->assertSame('Bearer my-token', $captured);
    }
}