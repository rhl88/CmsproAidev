<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpServer;
use App\Models\AdminUser;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * MCP 服务器管理端点测试。
 *
 * 覆盖：列表/新建/详情/更新/删除、名称与端点校验、鉴权头加密落库与掩码返回、
 * 启停切换、连接测试、工具发现（写入 tools_cache）、未认证拦截。
 */
class McpServerApiTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->createTables();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();
    }

    private function url(string $path = ''): string
    {
        return '/api/admin/cmspro/aidev/mcp-servers'.($path !== '' ? '/'.$path : '');
    }

    /**
     * 伪造完整 MCP 服务器响应。
     */
    private function fakeServer(array $tools = null): void
    {
        $tools = $tools ?? [
            ['name' => 'search', 'description' => '搜索', 'inputSchema' => ['type' => 'object', 'properties' => []]],
            ['name' => 'read', 'description' => '读取', 'inputSchema' => ['type' => 'object', 'properties' => []]],
        ];

        Http::fake(function ($request) use ($tools) {
            $payload = json_decode($request->body(), true);
            $method = $payload['method'] ?? '';
            if ($method === 'notifications/initialized') {
                return Http::response('', 202);
            }
            if ($method === 'initialize') {
                return Http::response([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'serverInfo' => ['name' => 'demo-mcp', 'version' => '2.0']],
                ], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 's1']);
            }

            return Http::response([
                'jsonrpc' => '2.0', 'id' => $payload['id'],
                'result' => ['tools' => $tools],
            ], 200, ['Content-Type' => 'application/json']);
        });
    }

    public function test_requires_authentication(): void
    {
        $this->getJson($this->url())->assertStatus(401);
    }

    public function test_index_lists_servers(): void
    {
        McpServer::create(['name' => 'a', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        McpServer::create(['name' => 'b', 'transport_type' => 'http', 'endpoint_url' => 'https://b.com/mcp']);

        $response = $this->actingAs($this->admin, 'admin')->getJson($this->url());

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_store_creates_server(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url(), [
            'name' => 'octop',
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
            'timeout_seconds' => 45,
            'enabled' => 1,
        ]);

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $this->assertDatabaseHas('app_cmspro_aidev_mcp_servers', [
            'name' => 'octop',
            'timeout_seconds' => 45,
        ]);
    }

    public function test_store_rejects_invalid_name(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url(), [
            'name' => 'bad_name',
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
        ]);

        $response->assertOk();
        $response->assertJsonPath('code', 40001);
    }

    public function test_store_rejects_duplicate_name(): void
    {
        McpServer::create(['name' => 'dup', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);

        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url(), [
            'name' => 'dup',
            'transport_type' => 'http',
            'endpoint_url' => 'https://b.com/mcp',
        ]);

        $response->assertOk();
        $response->assertJsonPath('code', 40002);
    }

    public function test_store_rejects_plain_http_public_endpoint(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url(), [
            'name' => 'insecure',
            'transport_type' => 'http',
            'endpoint_url' => 'http://mcp.example.com/mcp',
        ]);

        $response->assertOk();
        $response->assertJsonPath('code', 40003);
    }

    public function test_store_encrypts_auth_headers(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url(), [
            'name' => 'withauth',
            'transport_type' => 'http',
            'endpoint_url' => 'https://mcp.example.com/mcp',
            'headers' => ['Authorization' => 'Bearer super-secret-9999'],
        ]);

        $response->assertOk();

        $raw = (string) McpServer::where('name', 'withauth')->value('headers_json');
        $this->assertStringNotContainsString('super-secret-9999', $raw);

        // 返回体中的鉴权头应掩码（仅尾 4 位）
        $data = $response->json('data');
        $this->assertArrayHasKey('headers_masked', $data);
        $this->assertStringContainsString('9999', $data['headers_masked']['Authorization']);
        $this->assertStringNotContainsString('super-secret', $data['headers_masked']['Authorization']);
    }

    public function test_update_server(): void
    {
        $server = McpServer::create(['name' => 'upd', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);

        $response = $this->actingAs($this->admin, 'admin')->putJson($this->url((string) $server->id), [
            'endpoint_url' => 'https://new.example.com/mcp',
            'timeout_seconds' => 60,
        ]);

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $this->assertDatabaseHas('app_cmspro_aidev_mcp_servers', [
            'id' => $server->id,
            'endpoint_url' => 'https://new.example.com/mcp',
            'timeout_seconds' => 60,
        ]);
    }

    public function test_update_keeps_headers_when_not_provided(): void
    {
        $server = McpServer::create(['name' => 'keep', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        $server->setEncryptedHeaders(['Authorization' => 'Bearer keep-me']);
        $server->save();

        $this->actingAs($this->admin, 'admin')->putJson($this->url((string) $server->id), [
            'endpoint_url' => 'https://b.com/mcp',
        ])->assertOk();

        $this->assertSame('Bearer keep-me', $server->fresh()->getDecryptedHeaders()['Authorization']);
    }

    public function test_toggle_enabled(): void
    {
        $server = McpServer::create(['name' => 'tg', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp', 'enabled' => 1]);

        $this->actingAs($this->admin, 'admin')->postJson($this->url($server->id.'/toggle'))->assertOk();

        $this->assertSame(0, (int) $server->fresh()->enabled);
    }

    public function test_destroy_removes_server(): void
    {
        $server = McpServer::create(['name' => 'gone', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);

        $this->actingAs($this->admin, 'admin')->deleteJson($this->url((string) $server->id))->assertOk();

        $this->assertDatabaseMissing('app_cmspro_aidev_mcp_servers', ['id' => $server->id]);
    }

    public function test_test_connection_endpoint(): void
    {
        $server = McpServer::create(['name' => 'conn', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        $this->fakeServer();

        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url($server->id.'/test'));

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $response->assertJsonPath('data.server_info.name', 'demo-mcp');
        $response->assertJsonPath('data.tool_count', 2);
    }

    public function test_test_connection_reports_failure(): void
    {
        $server = McpServer::create(['name' => 'bad', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        Http::fake(['*' => Http::response('nope', 502)]);

        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url($server->id.'/test'));

        $response->assertOk();
        $response->assertJsonPath('code', 50010);
    }

    public function test_sync_endpoint_caches_tools(): void
    {
        $server = McpServer::create(['name' => 'sync', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        $this->fakeServer();

        $response = $this->actingAs($this->admin, 'admin')->postJson($this->url($server->id.'/sync'));

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $response->assertJsonPath('data.tool_count', 2);

        $cached = $server->fresh()->getToolsCache();
        $this->assertCount(2, $cached);
        $this->assertSame('search', $cached[0]['name']);
        $this->assertNotNull($server->fresh()->last_synced_at);

        // 新发现的 MCP 工具应默认 confirm 审批
        $this->assertDatabaseHas('app_cmspro_aidev_tool_settings', [
            'tool_name' => 'mcp__sync__search',
            'approval_mode' => 'confirm',
        ]);
    }

    public function test_sync_records_last_error_on_failure(): void
    {
        $server = McpServer::create(['name' => 'errcase', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp']);
        Http::fake(['*' => Http::response('err', 500)]);

        $this->actingAs($this->admin, 'admin')->postJson($this->url($server->id.'/sync'))->assertOk();

        $this->assertNotEmpty($server->fresh()->last_error);
    }
}