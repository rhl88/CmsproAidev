<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpKey;
use App\Apps\CmsproAidev\Models\McpServiceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * MCP 服务端（Streamable HTTP）端点测试。
 *
 * 覆盖：服务开关（未启用 404）、Bearer 鉴权、IP 白名单、限流、
 * initialize 握手、tools/list 授权过滤、tools/call 执行与归一化、
 * 高风险二段式确认门（waiting / confirmed / 参数变化 / 原子消费）、
 * 项目绑定约束、管理端点（配置读写 / 前缀重生成 / 凭据 CRUD / 审计）。
 */
class McpServiceServerTest extends TestCase
{
    use RefreshDatabase;

    private McpServiceSetting $setting;

    private string $endpoint;

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->createTables();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        Cache::flush();

        $this->setting = McpServiceSetting::fetch();
        $this->setting->enabled = 1;
        $this->setting->setIpAllowlist(['*']);
        $this->setting->save();
        $this->endpoint = '/api/aidev'.$this->setting->path_prefix.'/mcp';
    }

    /**
     * 创建凭据（直接落库，绕过管理端点）。
     *
     * @param  array<int, string>|null  $toolIds
     */
    private function makeKey(?array $toolIds = null, ?int $projectId = null): array
    {
        $token = McpKey::generateToken();
        $key = new McpKey([
            'name' => 'test-key-'.uniqid(),
            'token_hash' => $token['hash'],
            'project_id' => $projectId,
            'tool_ids' => $toolIds ?? (new \App\Apps\CmsproAidev\Services\McpServer\ToolMapper)->exposedToolIds(),
            'enabled' => 1,
        ]);
        $key->save();

        return ['key' => $key, 'token' => $token['token']];
    }

    /**
     * 发起 JSON-RPC 调用。
     */
    private function rpc(string $token, string $method, array $params = [], $id = 1)
    {
        return $this->postJson($this->endpoint, [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => $method,
            'params' => $params === [] ? (object) [] : $params,
        ], ['Authorization' => 'Bearer '.$token]);
    }

    // ===== 服务开关与鉴权 =====

    public function test_disabled_service_returns_404(): void
    {
        $this->setting->enabled = 0;
        $this->setting->save();

        $this->postJson($this->endpoint, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => (object) []])
            ->assertStatus(404);
    }

    public function test_missing_token_returns_401(): void
    {
        $this->postJson($this->endpoint, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => (object) []])
            ->assertStatus(401)
            ->assertJsonPath('error.code', -32001);
    }

    public function test_invalid_token_returns_401(): void
    {
        $this->rpc('aidev_not_exists', 'initialize')
            ->assertStatus(401);
    }

    public function test_expired_key_returns_401(): void
    {
        $made = $this->makeKey();
        $made['key']->expires_at = date('Y-m-d H:i:s', time() - 10);
        $made['key']->save();

        $this->rpc($made['token'], 'initialize')->assertStatus(401);
    }

    public function test_empty_allowlist_denies_all(): void
    {
        $this->setting->setIpAllowlist([]);
        $this->setting->save();

        $made = $this->makeKey();
        $this->rpc($made['token'], 'initialize')
            ->assertStatus(403)
            ->assertJsonPath('error.code', -32002);
    }

    public function test_rate_limit_returns_429(): void
    {
        $this->setting->rate_limit_max = 1;
        $this->setting->rate_limit_window = 60;
        $this->setting->save();

        $made = $this->makeKey();
        $this->rpc($made['token'], 'initialize')->assertOk();
        $this->rpc($made['token'], 'initialize')->assertStatus(429);
    }

    // ===== 协议 =====

    public function test_initialize_handshake(): void
    {
        $made = $this->makeKey();

        $response = $this->rpc($made['token'], 'initialize');
        $response->assertOk();
        $response->assertJsonPath('result.protocolVersion', '2025-03-26');
        $response->assertJsonPath('result.serverInfo.name', 'cmspro-aidev-mcp');
        $this->assertNotEmpty($response->json('result.instructions'));
    }

    public function test_unknown_method_returns_protocol_error(): void
    {
        $made = $this->makeKey();

        $this->rpc($made['token'], 'no/such/method')
            ->assertOk()
            ->assertJsonPath('error.code', -32601);
    }

    public function test_notification_returns_202(): void
    {
        $made = $this->makeKey();

        $this->postJson($this->endpoint, [
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ], ['Authorization' => 'Bearer '.$made['token']])->assertStatus(202);
    }

    // ===== tools/list =====

    public function test_tools_list_filtered_by_key_authorization(): void
    {
        // 仅授权低风险
        $made = $this->makeKey(['file_search', 'file_read', 'list_directory', 'code_search', 'parse_file', 'get_diagnostics', 'todo_write']);

        $response = $this->rpc($made['token'], 'tools/list');
        $response->assertOk();

        $names = array_column($response->json('result.tools'), 'name');
        $this->assertCount(7, $names);
        $this->assertContains('file_search', $names);
        $this->assertNotContains('db_query', $names);
        $this->assertNotContains('ask_user', $names);
        $this->assertNotContains('Task', $names);
    }

    public function test_high_risk_tool_schema_injects_confirm_param(): void
    {
        $made = $this->makeKey(); // 全工具

        $response = $this->rpc($made['token'], 'tools/list');
        $tools = array_column($response->json('result.tools'), null, 'name');

        $this->assertArrayHasKey('confirm', $tools['db_query']['inputSchema']['properties']);
        $this->assertArrayNotHasKey('confirm', $tools['file_read']['inputSchema']['properties']);
    }

    // ===== tools/call =====

    public function test_call_unauthorized_tool_is_rejected(): void
    {
        $made = $this->makeKey(['file_search']); // 仅授权 file_search

        $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => ['sql' => 'SELECT 1']])
            ->assertOk()
            ->assertJsonPath('error.code', -32602);
    }

    public function test_call_unexposed_tool_is_rejected(): void
    {
        $made = $this->makeKey();

        $this->rpc($made['token'], 'tools/call', ['name' => 'ask_user', 'arguments' => ['question' => 'x']])
            ->assertOk()
            ->assertJsonPath('error.code', -32602);
    }

    public function test_call_project_tool_without_bound_project(): void
    {
        // 未绑定项目的凭据调用项目类工具 → isError 提示绑定
        $made = $this->makeKey(['list_directory', 'file_search']);

        $response = $this->rpc($made['token'], 'tools/call', ['name' => 'list_directory', 'arguments' => []]);

        $response->assertOk();
        $this->assertTrue($response->json('result.isError'));
        $this->assertStringContainsString('未绑定项目', $response->json('result.content.0.text'));
    }

    public function test_call_project_free_tool_executes(): void
    {
        $made = $this->makeKey(['todo_write']);

        $response = $this->rpc($made['token'], 'tools/call', [
            'name' => 'todo_write',
            'arguments' => ['todos' => [['content' => '步骤一', 'status' => 'pending']]],
        ]);

        $response->assertOk();
        $this->assertFalse($response->json('result.isError'));
        $text = $response->json('result.content.0.text');
        $payload = json_decode($text, true);
        $this->assertTrue($payload['success'] ?? false);
    }

    // ===== 确认门（二段式） =====

    public function test_high_risk_first_call_waits_for_confirm(): void
    {
        $made = $this->makeKey(['db_query']);

        $response = $this->rpc($made['token'], 'tools/call', [
            'name' => 'db_query',
            'arguments' => ['sql' => 'SELECT 1 AS one'],
        ]);

        $response->assertOk();
        $payload = json_decode($response->json('result.content.0.text'), true);
        $this->assertSame('waiting_confirm', $payload['state'] ?? '');
        $this->assertFalse((bool) ($payload['executed'] ?? true));
        $this->assertArrayHasKey('instruction', $payload);
    }

    public function test_high_risk_confirm_with_same_arguments_executes(): void
    {
        $made = $this->makeKey(['db_query']);
        $args = ['sql' => 'SELECT 1 AS one'];

        $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => $args]);

        $response = $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => array_merge($args, ['confirm' => true])]);
        $response->assertOk();

        $payload = json_decode($response->json('result.content.0.text'), true);
        $this->assertTrue($payload['success'] ?? false, $text ?? '');
    }

    public function test_high_risk_confirm_without_record_is_rejected(): void
    {
        $made = $this->makeKey(['db_query']);

        $response = $this->rpc($made['token'], 'tools/call', [
            'name' => 'db_query',
            'arguments' => ['sql' => 'SELECT 1', 'confirm' => true],
        ]);

        $response->assertOk();
        $this->assertTrue($response->json('result.isError'));
        $this->assertStringContainsString('确认记录不存在', $response->json('result.content.0.text'));
    }

    public function test_high_risk_confirm_with_changed_arguments_is_rejected(): void
    {
        $made = $this->makeKey(['db_query']);

        $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => ['sql' => 'SELECT 1']]);

        // 参数变化（先确认 A 却执行 B）→ 视为新参数未确认
        $response = $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => ['sql' => 'SELECT 2', 'confirm' => true]]);
        $this->assertTrue($response->json('result.isError'));
    }

    public function test_confirm_record_is_single_use(): void
    {
        $made = $this->makeKey(['db_query']);
        $args = ['sql' => 'SELECT 1'];

        $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => $args]);
        $first = $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => array_merge($args, ['confirm' => true])]);
        $this->assertFalse($first->json('result.isError'));

        // 第二次同参数 confirm=true：记录已被消费 → 拒绝
        $second = $this->rpc($made['token'], 'tools/call', ['name' => 'db_query', 'arguments' => array_merge($args, ['confirm' => true])]);
        $this->assertTrue($second->json('result.isError'));
    }

    public function test_confirm_records_are_isolated_per_key(): void
    {
        $a = $this->makeKey(['db_query']);
        $b = $this->makeKey(['db_query']);
        $args = ['sql' => 'SELECT 1'];

        $this->rpc($a['token'], 'tools/call', ['name' => 'db_query', 'arguments' => $args]);

        // 凭据 A 的确认记录不能用于凭据 B
        $response = $this->rpc($b['token'], 'tools/call', ['name' => 'db_query', 'arguments' => array_merge($args, ['confirm' => true])]);
        $this->assertTrue($response->json('result.isError'));
    }

    // ===== 管理端点 =====

    public function test_admin_config_requires_authentication(): void
    {
        $this->getJson('/api/admin/cmspro/aidev/mcp-service/config')->assertStatus(401);
    }

    public function test_admin_save_config_and_regenerate_prefix(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/cmspro/aidev/mcp-service/config', [
            'enabled' => true,
            'ip_allowlist' => ['10.0.0.0/8', '192.168.1.1-192.168.1.50'],
            'rate_limit_max' => 100,
            'rate_limit_window' => 30,
            'confirm_ttl' => 300,
            'result_max_bytes' => 65536,
        ])->assertOk()->assertJsonPath('code', 0);

        $this->assertDatabaseHas('app_cmspro_aidev_mcp_service_settings', ['id' => 1, 'enabled' => 1]);

        $oldPrefix = McpServiceSetting::find(1)->path_prefix;
        $this->postJson('/api/admin/cmspro/aidev/mcp-service/config/regenerate-prefix')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertNotSame($oldPrefix, McpServiceSetting::find(1)->path_prefix);
    }

    public function test_admin_key_crud_and_low_risk_only(): void
    {
        $this->actingAsAdmin();

        // 创建（返回一次明文令牌）
        $created = $this->postJson('/api/admin/cmspro/aidev/mcp-service/keys', [
            'name' => 'wb',
            'expires_in_days' => 30,
            'tool_ids' => ['file_read', 'db_query', 'ask_user'], // ask_user 不在暴露清单应被过滤
        ])->assertOk()->assertJsonPath('code', 0);

        $token = $created->json('data.token');
        $this->assertStringStartsWith('aidev_', $token);
        $keyId = $created->json('data.id');

        // 授权过滤：ask_user 被剔除
        $key = McpKey::find($keyId);
        $this->assertContains('file_read', $key->tool_ids);
        $this->assertNotContains('ask_user', $key->tool_ids);

        // 用明文令牌可完成握手
        $this->rpc($token, 'initialize')->assertOk();

        // 更新（仅低风险）
        $this->postJson('/api/admin/cmspro/aidev/mcp-service/keys/'.$keyId.'/low-risk-only')
            ->assertOk()->assertJsonPath('code', 0);
        $this->assertNotContains('db_query', McpKey::find($keyId)->tool_ids);

        // 切换启停 → 令牌立即失效
        $this->postJson('/api/admin/cmspro/aidev/mcp-service/keys/'.$keyId.'/toggle')->assertOk();
        $this->rpc($token, 'initialize')->assertStatus(401);

        // 删除
        $this->deleteJson('/api/admin/cmspro/aidev/mcp-service/keys/'.$keyId)->assertOk();
        $this->assertDatabaseMissing('app_cmspro_aidev_mcp_keys', ['id' => $keyId]);
    }

    public function test_admin_audits_listed(): void
    {
        $this->actingAsAdmin();
        $made = $this->makeKey(['todo_write']);

        $this->rpc($made['token'], 'tools/call', ['name' => 'todo_write', 'arguments' => ['todos' => [['content' => 'a', 'status' => 'pending']]]]);

        $response = $this->getJson('/api/admin/cmspro/aidev/mcp-service/audits');
        $response->assertOk()->assertJsonPath('code', 0);
        $this->assertGreaterThanOrEqual(1, $response->json('data.total'));
    }

    /**
     * 以首个管理员身份登录（种子见框架 AdminUserSeeder）。
     */
    private function actingAsAdmin()
    {
        $this->seed(\Database\Seeders\AdminRoleSeeder::class);
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $this->seed(\Database\Seeders\AdminUserSeeder::class);
        $admin = \App\Models\AdminUser::first();

        return $this->actingAs($admin, 'admin');
    }
}
