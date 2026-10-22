<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpServer;
use App\Apps\CmsproAidev\Services\Mcp\LocalServiceMcp;
use App\Apps\CmsproLocalservice\Models\McpKey;
use App\Enums\AppStatus;
use App\Models\AdminUser;
use App\Models\AppModel;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 本地服务 MCP 无缝接入测试。
 *
 * 覆盖：detect 的各状态分支（未安装/未启用/MCP 未开/可接入/已接入）、
 * integrate 全链路（开启开关、凭据全工具授权+永不过期、服务器注册与令牌加密、
 * 工具发现与默认审批）、既有凭据复用修复、本地服务离线时的部分成功降级。
 */
class LocalServiceMcpTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        (new Install())->createTables();
        (new \App\Apps\CmsproLocalservice\Install())->install();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();
    }

    private function installLocalApp(AppStatus $status = AppStatus::ENABLED): void
    {
        AppModel::create([
            'app_id' => LocalServiceMcp::SERVICE_APP_ID,
            'name' => '本地服务',
            'version' => '1.3.0',
            'path' => 'app/Apps/CmsproLocalservice',
            'status' => $status,
            'is_system' => true,
        ]);
    }

    /**
     * 预置本地服务「服务设置」配置组（生产由迁移 add_mcp_config_items 保证，
     * writeConfigItem 补建依赖该组存在，缺组时静默跳过）。
     */
    private function seedConfigGroup(): void
    {
        DB::table('config_groups')->insert([
            'name' => '服务设置',
            'code' => 'app_cmspro_localservice_service_settings',
            'app_id' => LocalServiceMcp::SERVICE_APP_ID,
            'sort' => 0,
            'status' => 1,
        ]);
    }

    /**
     * 统一伪造 HTTP：本地服务管理端点不可用（触发工具快照回落），MCP 协议端点正常。
     */
    private function fakeHttp(array $tools = null): void
    {
        $tools = $tools ?? [
            ['name' => 'SystemInfo', 'description' => '系统信息', 'inputSchema' => ['type' => 'object', 'properties' => []]],
            ['name' => 'FileList', 'description' => '列出目录', 'inputSchema' => ['type' => 'object', 'properties' => []]],
        ];

        Http::fake(function ($request) use ($tools) {
            $path = $request->url();

            // 本地服务 Go 管理端点不可用 → McpService 回落内置快照
            if (str_contains($path, '/api/mcp/')) {
                return Http::response('', 500);
            }

            $payload = json_decode($request->body(), true);
            $method = $payload['method'] ?? '';

            if ($method === 'notifications/initialized') {
                return Http::response('', 202);
            }
            if ($method === 'initialize') {
                return Http::response([
                    'jsonrpc' => '2.0', 'id' => $payload['id'],
                    'result' => ['protocolVersion' => '2025-03-26', 'capabilities' => (object) [], 'serverInfo' => ['name' => 'cmspro-local-service', 'version' => '1.0.0']],
                ], 200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => 's-ls']);
            }

            return Http::response([
                'jsonrpc' => '2.0', 'id' => $payload['id'],
                'result' => ['tools' => $tools],
            ], 200, ['Content-Type' => 'application/json']);
        });
    }

    public function test_detect_reports_not_installed(): void
    {
        $state = app(LocalServiceMcp::class)->detect();

        $this->assertFalse($state['installed']);
        $this->assertFalse($state['available']);
        $this->assertStringContainsString('未安装', $state['reason']);
    }

    public function test_detect_reports_disabled_app(): void
    {
        $this->installLocalApp(AppStatus::INSTALLED);

        $state = app(LocalServiceMcp::class)->detect();

        $this->assertTrue($state['installed']);
        $this->assertFalse($state['enabled']);
        $this->assertStringContainsString('未启用', $state['reason']);
    }

    public function test_detect_reports_mcp_off(): void
    {
        $this->installLocalApp();

        $state = app(LocalServiceMcp::class)->detect();

        $this->assertTrue($state['enabled']);
        $this->assertFalse($state['mcp_ready']);
        $this->assertStringContainsString('未开启', $state['reason']);
    }

    public function test_detect_ready_when_mcp_enabled(): void
    {
        $this->installLocalApp();
        $this->seedConfigGroup();
        app(\App\Apps\CmsproLocalservice\Services\McpService::class)->saveConfig(['enabled' => true]);

        $state = app(LocalServiceMcp::class)->detect();

        $this->assertTrue($state['available']);
        $this->assertTrue($state['mcp_ready']);
        $this->assertFalse($state['integrated']);
        $this->assertStringContainsString('/mcp-', $state['endpoint']);
        $this->assertStringContainsString('/mcp', $state['endpoint']);
    }

    public function test_detect_reports_integrated(): void
    {
        $this->installLocalApp();
        $this->seedConfigGroup();
        app(\App\Apps\CmsproLocalservice\Services\McpService::class)->saveConfig(['enabled' => true]);
        McpServer::create([
            'name' => LocalServiceMcp::SERVER_NAME,
            'transport_type' => 'http',
            'endpoint_url' => 'http://127.0.0.1:9501/mcp-abc/mcp',
            'enabled' => 1,
        ]);

        $state = app(LocalServiceMcp::class)->detect();

        $this->assertTrue($state['integrated']);
        $this->assertTrue($state['available']);
    }

    public function test_integrate_full_flow(): void
    {
        $this->installLocalApp();
        $this->seedConfigGroup();
        $this->fakeHttp();

        $result = app(LocalServiceMcp::class)->integrate();

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertTrue($result['created_key']);
        $this->assertSame(2, $result['tool_count']);

        // MCP 开关已自动开启
        $this->assertSame('1', DB::table('config_items')->where('code', 'app_cmspro_localservice_mcp_enabled')->value('value'));

        // 专属凭据：全工具授权 + 永不过期
        $key = McpKey::where('name', LocalServiceMcp::KEY_NAME)->first();
        $this->assertNotNull($key);
        $this->assertSame(-1, (int) $key->expires_days);
        $this->assertSame(1, (int) $key->active);
        $this->assertCount(32, $key->grantedTools());

        // 服务器注册：端点正确、令牌加密存储（明文不落库）
        $server = McpServer::where('name', LocalServiceMcp::SERVER_NAME)->first();
        $this->assertNotNull($server);
        $this->assertSame(1, (int) $server->enabled);
        $this->assertStringContainsString('http://127.0.0.1:', $server->endpoint_url);
        $this->assertStringContainsString('/mcp', $server->endpoint_url);
        $this->assertDatabaseMissing('app_cmspro_aidev_mcp_servers', ['headers_json' => 'Bearer '.$key->token]);
        $headers = $server->getDecryptedHeaders();
        $this->assertSame('Bearer '.$key->token, $headers['Authorization'] ?? '');

        // 工具缓存与默认审批
        $this->assertCount(2, $server->getToolsCache());
        $this->assertDatabaseHas('app_cmspro_aidev_tool_settings', [
            'tool_name' => 'mcp__local-service__SystemInfo',
            'approval_mode' => 'confirm',
        ]);
    }

    public function test_integrate_reuses_existing_key_and_repairs(): void
    {
        $this->installLocalApp();
        $this->seedConfigGroup();
        app(\App\Apps\CmsproLocalservice\Services\McpService::class)->saveConfig(['enabled' => true]);
        $this->fakeHttp();

        // 预置同名凭据：低授权 + 短有效期
        app(\App\Apps\CmsproLocalservice\Services\McpService::class)->createKey([
            'name' => LocalServiceMcp::KEY_NAME,
            'expires_days' => 7,
        ]);
        $this->assertSame(1, McpKey::count());

        $result = app(LocalServiceMcp::class)->integrate();

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertFalse($result['created_key']);
        $this->assertSame(1, McpKey::count());

        $key = McpKey::where('name', LocalServiceMcp::KEY_NAME)->first();
        $this->assertCount(32, $key->grantedTools());
        $this->assertSame(-1, (int) $key->expires_days);
        $this->assertSame(1, (int) $key->active);
    }

    public function test_integrate_partial_failure_when_local_service_down(): void
    {
        $this->installLocalApp();

        // 本地服务完全离线：管理端点与 MCP 协议端点均不可达
        Http::fake(['*' => Http::response('', 500)]);

        $result = app(LocalServiceMcp::class)->integrate();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('工具发现失败', $result['error'] ?? '');

        // 配置与凭据不回滚（部分成功，便于恢复后重试工具发现）
        $this->assertSame(1, McpKey::count());
        $this->assertNotNull(McpServer::where('name', LocalServiceMcp::SERVER_NAME)->first());
    }

    public function test_detect_endpoint_requires_auth(): void
    {
        $this->getJson('/api/admin/cmspro/aidev/mcp-servers/local-service/detect')->assertStatus(401);
    }

    public function test_detect_api_returns_state(): void
    {
        $this->installLocalApp();

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/mcp-servers/local-service/detect');

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $this->assertTrue($response->json('data.installed'));
        $this->assertTrue($response->json('data.enabled'));
    }

    public function test_integrate_api_rejects_when_not_installed(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/mcp-servers/local-service/integrate');

        $response->assertOk();
        $response->assertJsonPath('code', 50020);
        $this->assertStringContainsString('未安装', $response->json('message') ?? '');
    }
}
