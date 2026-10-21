<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpServer;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ToolService 与 MCP 工具的集成测试。
 *
 * 覆盖：工具定义合并（mcp__{server}__{tool} 命名空间 + Redis 缓存工具转换）、
 * executeTool 的 mcp__ 前缀分发、禁用过滤对 MCP 工具同样生效、
 * 单服务器故障不抛异常。
 */
class McpToolIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->createTables();
    }

    /**
     * 构造启用且已缓存工具清单的服务器。
     */
    private function makeServerWithTools(string $name = 'octop', array $tools = []): McpServer
    {
        $tools = $tools ?: [
            [
                'name' => 'search',
                'description' => '在 MCP 服务器上搜索',
                'inputSchema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string']], 'required' => ['q']],
            ],
            [
                'name' => 'summarize',
                'description' => '生成摘要',
                'inputSchema' => ['type' => 'object', 'properties' => []],
            ],
        ];

        $server = McpServer::create([
            'name' => $name,
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
            'enabled' => 1,
            'timeout_seconds' => 30,
        ]);
        $server->setToolsCache($tools);
        $server->save();

        return $server;
    }

    public function test_definitions_include_mcp_tools_when_server_enabled(): void
    {
        $this->makeServerWithTools();

        $definitions = app(ToolService::class)->getToolDefinitions();
        $names = array_column(array_column($definitions, 'function'), 'name');

        $this->assertContains('mcp__octop__search', $names);
        $this->assertContains('mcp__octop__summarize', $names);
    }

    public function test_mcp_tool_definition_is_openai_shape(): void
    {
        $this->makeServerWithTools();

        $definitions = app(ToolService::class)->getToolDefinitions();
        $mcpDef = null;
        foreach ($definitions as $def) {
            if (($def['function']['name'] ?? '') === 'mcp__octop__search') {
                $mcpDef = $def;
                break;
            }
        }

        $this->assertNotNull($mcpDef);
        $this->assertSame('function', $mcpDef['type']);
        $this->assertSame('object', $mcpDef['function']['parameters']['type']);
        $this->assertSame(['q'], $mcpDef['function']['parameters']['required']);
        // 描述带来源服务器标识，便于 AI 与审计辨识
        $this->assertStringContainsString('octop', $mcpDef['function']['description']);
    }

    public function test_disabled_server_tools_are_not_included(): void
    {
        $server = $this->makeServerWithTools('off');
        $server->update(['enabled' => 0]);

        $definitions = app(ToolService::class)->getToolDefinitions();
        $names = array_column(array_column($definitions, 'function'), 'name');

        $this->assertNotContains('mcp__off__search', $names);
    }

    public function test_server_without_tools_cache_is_not_included(): void
    {
        McpServer::create([
            'name' => 'nosync',
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
            'enabled' => 1,
        ]);

        $definitions = app(ToolService::class)->getToolDefinitions();
        $names = array_column(array_column($definitions, 'function'), 'name');

        $this->assertNotContains('mcp__nosync__search', $names);
    }

    public function test_execute_tool_dispatches_mcp_prefix_to_client(): void
    {
        $this->makeServerWithTools();
        $this->fakeCallSuccess('远端执行结果');

        $result = app(ToolService::class)->executeTool('mcp__octop__search', ['q' => 'hello'], 0);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('远端执行结果', $result['output']);
    }

    public function test_execute_tool_unknown_mcp_server_returns_error(): void
    {
        $result = app(ToolService::class)->executeTool('mcp__ghost__search', [], 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('ghost', (string) $result['error']);
    }

    public function test_execute_tool_mcp_failure_does_not_throw(): void
    {
        $this->makeServerWithTools();
        Http::fake([
            '*' => Http::response('boom', 500),
        ]);

        $result = app(ToolService::class)->executeTool('mcp__octop__search', ['q' => 'x'], 0);

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['error']);
    }

    public function test_mcp_tool_can_be_disabled_via_tool_setting(): void
    {
        $this->makeServerWithTools();

        \App\Apps\CmsproAidev\Models\ToolSetting::create([
            'tool_name' => 'mcp__octop__search',
            'enabled' => 0,
            'approval_mode' => 'auto',
        ]);

        // 定义中应被过滤
        $definitions = app(ToolService::class)->getToolDefinitions();
        $names = array_column(array_column($definitions, 'function'), 'name');
        $this->assertNotContains('mcp__octop__search', $names);

        // 直接调用也应被拒绝
        $result = app(ToolService::class)->executeTool('mcp__octop__search', ['q' => 'x'], 0);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('禁用', (string) $result['error']);
    }

    public function test_mcp_tool_needs_approval_when_confirm_mode(): void
    {
        $this->makeServerWithTools();

        \App\Apps\CmsproAidev\Models\ToolSetting::create([
            'tool_name' => 'mcp__octop__search',
            'enabled' => 1,
            'approval_mode' => 'confirm',
        ]);

        $this->assertTrue(app(ToolService::class)->needsApproval('mcp__octop__search'));
    }

    public function test_include_disabled_returns_mcp_definitions_too(): void
    {
        $this->makeServerWithTools();
        \App\Apps\CmsproAidev\Models\ToolSetting::create([
            'tool_name' => 'mcp__octop__search',
            'enabled' => 0,
            'approval_mode' => 'auto',
        ]);

        $definitions = app(ToolService::class)->getToolDefinitions(true);
        $names = array_column(array_column($definitions, 'function'), 'name');

        $this->assertContains('mcp__octop__search', $names);
    }

    /**
     * 伪造 MCP 调用成功响应。
     */
    private function fakeCallSuccess(string $text): void
    {
        Http::fake(function ($request) use ($text) {
            $payload = json_decode($request->body(), true);
            $method = $payload['method'] ?? '';

            if ($method === 'notifications/initialized') {
                return Http::response('', 202);
            }
            if ($method === 'initialize') {
                return Http::response([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'serverInfo' => ['name' => 'fake', 'version' => '1']],
                ], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 's']);
            }

            return Http::response([
                'jsonrpc' => '2.0', 'id' => $payload['id'],
                'result' => ['content' => [['type' => 'text', 'text' => $text]]],
            ], 200, ['Content-Type' => 'application/json']);
        });
    }
}