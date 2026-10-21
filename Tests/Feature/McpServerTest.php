<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\McpServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * MCP 服务器模型与数据表测试。
 *
 * 覆盖：表结构、命名空间名校验、鉴权头加密存储与解密、tools_cache 读写、
 * 启停开关与启用服务器查询。
 */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->createTables();
    }

    public function test_table_created_with_required_columns(): void
    {
        $this->assertTrue(Schema::hasTable('app_cmspro_aidev_mcp_servers'));

        foreach ([
            'id', 'name', 'transport_type', 'endpoint_url', 'command', 'args_json', 'env_json',
            'headers_json', 'enabled', 'timeout_seconds', 'tools_cache', 'last_error',
            'last_synced_at', 'create_time', 'update_time',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('app_cmspro_aidev_mcp_servers', $column),
                "缺少字段：{$column}"
            );
        }
    }

    public function test_create_server_with_defaults(): void
    {
        $server = McpServer::create([
            'name' => 'octop',
            'transport_type' => 'http',
            'endpoint_url' => 'http://127.0.0.1/mcp/agents',
        ]);

        $this->assertSame(30, (int) $server->timeout_seconds);
        $this->assertSame(1, (int) $server->enabled);
        $this->assertSame('octop', $server->name);
    }

    public function test_is_name_valid_rejects_underscore_and_uppercase(): void
    {
        // 名字限 [a-z0-9-]：不含下划线，保证 mcp__{server}__{tool} 可逆解析
        $this->assertTrue(McpServer::isNameValid('octop'));
        $this->assertTrue(McpServer::isNameValid('my-server-2'));
        $this->assertFalse(McpServer::isNameValid('my_server'));
        $this->assertFalse(McpServer::isNameValid('Octop'));
        $this->assertFalse(McpServer::isNameValid(''));
        $this->assertFalse(McpServer::isNameValid('a b'));
    }

    public function test_headers_are_encrypted_at_rest(): void
    {
        $server = McpServer::create([
            'name' => 'secure',
            'transport_type' => 'http',
            'endpoint_url' => 'https://example.com/mcp',
        ]);
        $server->setEncryptedHeaders(['Authorization' => 'Bearer secret-token-1234']);
        $server->save();

        // 原始列值为密文，不含明文 token
        $raw = (string) McpServer::where('id', $server->id)->value('headers_json');
        $this->assertStringNotContainsString('secret-token-1234', $raw);

        // 解密可还原
        $decrypted = $server->fresh()->getDecryptedHeaders();
        $this->assertSame('Bearer secret-token-1234', $decrypted['Authorization']);
    }

    public function test_get_decrypted_headers_returns_empty_on_invalid_cipher(): void
    {
        $server = McpServer::create([
            'name' => 'broken',
            'transport_type' => 'http',
            'endpoint_url' => 'https://example.com/mcp',
            'headers_json' => 'not-a-valid-ciphertext',
        ]);

        $this->assertSame([], $server->fresh()->getDecryptedHeaders());
    }

    public function test_tools_cache_round_trip(): void
    {
        $server = McpServer::create([
            'name' => 'cached',
            'transport_type' => 'http',
            'endpoint_url' => 'https://example.com/mcp',
        ]);

        $tools = [
            ['name' => 'search', 'description' => '搜索', 'inputSchema' => ['type' => 'object']],
            ['name' => 'summarize', 'description' => '摘要', 'inputSchema' => ['type' => 'object']],
        ];
        $server->setToolsCache($tools);
        $server->save();

        $this->assertCount(2, $server->fresh()->getToolsCache());
        $this->assertSame('search', $server->fresh()->getToolsCache()[0]['name']);
    }

    public function test_get_tools_cache_returns_empty_when_null(): void
    {
        $server = McpServer::create([
            'name' => 'empty',
            'transport_type' => 'http',
            'endpoint_url' => 'https://example.com/mcp',
        ]);

        $this->assertSame([], $server->fresh()->getToolsCache());
    }

    public function test_enabled_scope_filters_disabled_servers(): void
    {
        McpServer::create(['name' => 'on', 'transport_type' => 'http', 'endpoint_url' => 'https://a.com/mcp', 'enabled' => 1]);
        McpServer::create(['name' => 'off', 'transport_type' => 'http', 'endpoint_url' => 'https://b.com/mcp', 'enabled' => 0]);

        $names = McpServer::enabled()->pluck('name')->all();

        $this->assertSame(['on'], $names);
    }

    public function test_tool_name_prefix_parse(): void
    {
        // 可逆解析：mcp__{server}__{tool}，server 名不含下划线
        $this->assertSame(['server' => 'octop', 'tool' => 'search'], McpServer::parseToolName('mcp__octop__search'));
        // 工具名本身可含下划线，取首个 __ 之后全部
        $this->assertSame(['server' => 'octop', 'tool' => 'web_fetch_page'], McpServer::parseToolName('mcp__octop__web_fetch_page'));
        // 非 MCP 工具与格式错误返回 null
        $this->assertNull(McpServer::parseToolName('file_read'));
        $this->assertNull(McpServer::parseToolName('mcp__octop'));
        $this->assertNull(McpServer::parseToolName('mcp__'));
    }

    public function test_build_tool_name(): void
    {
        $this->assertSame('mcp__octop__search', McpServer::buildToolName('octop', 'search'));
    }
}