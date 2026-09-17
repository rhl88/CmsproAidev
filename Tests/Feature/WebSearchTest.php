<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\SearchSetting;
use App\Apps\CmsproAidev\Services\WebSearchService;
use App\Models\AdminUser;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 联网搜索测试（统一自实现 Function-Call，独立配置）
 * 覆盖：search_web 工具定义、独立配置（search_settings 单行表）读取与就绪判定、
 *       Tavily/SearXNG 请求构建与解析、上游错误处理、搜索设置 API（读写/校验/测试）、
 *       2.10.0 历史搜索模型数据迁移
 */
class WebSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 内存库中 apps 表为空，应用路由不会被自动注册，这里手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        (new Install())->install();
        $this->seed(AdminUserSeeder::class);
    }

    /** 写入独立搜索配置（api_key 加密存储，与保存接口一致） */
    private function setSearchConfig(string $provider, string $apiKey = '', string $apiBase = ''): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting(['provider' => '', 'api_key' => null, 'api_base' => '']);
        $setting->id = 1;
        $setting->provider = $provider;
        $setting->api_base = $apiBase;
        $setting->api_key = $apiKey !== '' ? Crypt::encryptString($apiKey) : null;
        $setting->save();
    }

    /** 写入多Key模式配置（multi_keys 整体 JSON 加密存储，与保存接口一致） */
    private function setMultiKeyConfig(array $keys, string $apiBase = ''): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        $setting->id = 1;
        $setting->provider = 'tavily';
        $setting->api_base = $apiBase;
        $setting->is_multi_key = 1;
        $setting->multi_keys = Crypt::encryptString(json_encode($keys, JSON_UNESCAPED_UNICODE));
        $setting->save();
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    // =========== 工具定义 ===========

    public function test_search_web_tool_definition_structure(): void
    {
        $def = app(WebSearchService::class)->getToolDefinition();

        $this->assertSame('function', $def['type']);
        $this->assertSame('search_web', $def['function']['name']);
        $this->assertContains('query', $def['function']['parameters']['required']);
        $this->assertArrayHasKey('query', $def['function']['parameters']['properties']);
        $this->assertArrayHasKey('max_results', $def['function']['parameters']['properties']);
    }

    // =========== 独立配置读取 ===========

    public function test_get_search_config_reads_config_items_with_decryption(): void
    {
        $this->setSearchConfig('tavily', 'tvly-test-key', 'https://api.tavily.com');

        $config = app(WebSearchService::class)->getSearchConfig();

        $this->assertSame('tavily', $config['provider']);
        $this->assertSame('tvly-test-key', $config['api_key'], 'API Key 应解密返回');
        $this->assertSame('https://api.tavily.com', $config['api_base']);
    }

    public function test_is_configured_varies_by_provider_requirements(): void
    {
        $service = app(WebSearchService::class);

        // 未配置
        $this->assertFalse($service->isSearchConfigured());

        // Tavily：有 key 才算就绪
        $this->setSearchConfig('tavily', 'k');
        $this->assertTrue($service->isSearchConfigured());
        $this->setSearchConfig('tavily', '');
        $this->assertFalse($service->isSearchConfigured());

        // SearXNG：有实例地址才算就绪
        $this->setSearchConfig('searxng', '', 'http://127.0.0.1:8080');
        $this->assertTrue($service->isSearchConfigured());
        $this->setSearchConfig('searxng', '', '');
        $this->assertFalse($service->isSearchConfigured());

        // 非法 provider
        $this->setSearchConfig('google');
        $this->assertFalse($service->isSearchConfigured());
    }

    public function test_search_web_rejects_empty_query(): void
    {
        $this->setSearchConfig('tavily', 'k');

        $result = app(WebSearchService::class)->searchWeb('   ');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('关键词', $result['error']);
    }

    public function test_search_web_returns_error_without_config(): void
    {
        $result = app(WebSearchService::class)->searchWeb('最新新闻');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('搜索设置', $result['error']);
    }

    // =========== Tavily ===========

    public function test_tavily_search_builds_request_and_parses_results(): void
    {
        $this->setSearchConfig('tavily', 'tvly-test-key');

        Http::fake([
            'api.tavily.com/search' => Http::response([
                'results' => [
                    ['title' => '结果一', 'url' => 'https://a.com/1', 'content' => '内容一', 'score' => 0.9],
                    ['title' => '结果二', 'url' => 'https://a.com/2', 'content' => '内容二', 'score' => 0.8],
                ],
            ], 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('测试查询', 5);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame('tavily', $result['provider']);
        $this->assertCount(2, $result['results']);
        $this->assertSame('结果一', $result['results'][0]['title']);
        $this->assertSame('https://a.com/1', $result['results'][0]['url']);
        $this->assertSame('内容一', $result['results'][0]['content']);

        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization', 'Bearer tvly-test-key')
                && $request['query'] === '测试查询'
                && $request['max_results'] === 5;
        });
    }

    public function test_tavily_requires_api_key(): void
    {
        $this->setSearchConfig('tavily', '');

        $result = app(WebSearchService::class)->searchWeb('q');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('API Key', $result['error']);
    }

    public function test_tavily_handles_auth_failure(): void
    {
        $this->setSearchConfig('tavily', 'k');

        Http::fake([
            'api.tavily.com/search' => Http::response(['detail' => 'invalid key'], 401),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('认证失败', $result['error']);
    }

    // =========== SearXNG ===========

    public function test_searxng_search_builds_request_and_parses_results(): void
    {
        $this->setSearchConfig('searxng', '', 'http://127.0.0.1:8080');

        Http::fake([
            '127.0.0.1:8080/search*' => Http::response([
                'results' => [
                    ['title' => 'S1', 'url' => 'https://s.com/1', 'content' => 'C1'],
                    ['title' => 'S2', 'url' => 'https://s.com/2', 'content' => 'C2'],
                    ['title' => 'S3', 'url' => 'https://s.com/3', 'content' => 'C3'],
                ],
            ], 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('查询', 2);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame('searxng', $result['provider']);
        $this->assertCount(2, $result['results']);
        $this->assertSame('S1', $result['results'][0]['title']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'format=json')
                && str_contains($request->url(), urlencode('查询'));
        });
    }

    public function test_searxng_requires_api_base(): void
    {
        $this->setSearchConfig('searxng', '', '');

        $result = app(WebSearchService::class)->searchWeb('q');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('实例地址', $result['error']);
    }

    public function test_searxng_handles_forbidden(): void
    {
        $this->setSearchConfig('searxng', '', 'http://127.0.0.1:8080');

        Http::fake([
            '127.0.0.1:8080/search*' => Http::response(['message' => 'forbidden'], 403),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('403', $result['error']);
    }

    // =========== 多Key模式 ===========

    public function test_multi_key_config_reads_with_decryption(): void
    {
        $this->setMultiKeyConfig([
            ['key' => 'tvly-a', 'remark' => '主号', 'max_uses' => 1000, 'used_count' => 0],
            ['key' => 'tvly-b', 'remark' => '备用', 'max_uses' => 500, 'used_count' => 500],
        ]);

        $config = app(WebSearchService::class)->getSearchConfig();

        $this->assertTrue((bool) $config['is_multi_key']);
        $this->assertCount(2, $config['multi_keys']);
        $this->assertSame('tvly-a', $config['multi_keys'][0]['key']);
        $this->assertSame(500, $config['multi_keys'][1]['used_count'], '使用次数应随配置解密返回');
    }

    public function test_multi_key_tavily_search_uses_first_available_key_and_records_usage(): void
    {
        // 第一个 key 已用完（used>=max），第二个可用 → 应选第二个
        $this->setMultiKeyConfig([
            ['key' => 'tvly-exhausted', 'remark' => '', 'max_uses' => 10, 'used_count' => 10],
            ['key' => 'tvly-active', 'remark' => '', 'max_uses' => 100, 'used_count' => 3],
        ]);

        Http::fake([
            'api.tavily.com/search' => Http::response(['results' => [
                ['title' => 't', 'url' => 'https://example.com', 'content' => 'c'],
            ]], 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('query');

        $this->assertTrue($result['success']);
        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization', 'Bearer tvly-active');
        });

        // 成功一次后 used_count +1 持久化
        $keys = app(WebSearchService::class)->getSearchConfig()['multi_keys'];
        $this->assertSame(4, $keys[1]['used_count'], '成功的搜索应记录使用次数');
        $this->assertSame(10, $keys[0]['used_count'], '未使用的 key 次数不变');
    }

    public function test_multi_key_all_exhausted_returns_error(): void
    {
        $this->setMultiKeyConfig([
            ['key' => 'tvly-a', 'remark' => '', 'max_uses' => 5, 'used_count' => 5],
            ['key' => 'tvly-b', 'remark' => '', 'max_uses' => 5, 'used_count' => 6],
        ]);

        $result = app(WebSearchService::class)->searchWeb('query');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('全部密钥', $result['error']);
    }

    public function test_multi_key_invalid_key_falls_to_next_key(): void
    {
        // 第一个 key 未用完但认证失败（401）→ 记账不增加，切换下一个 key 重试
        $this->setMultiKeyConfig([
            ['key' => 'tvly-bad', 'remark' => '', 'max_uses' => 100, 'used_count' => 1],
            ['key' => 'tvly-good', 'remark' => '', 'max_uses' => 100, 'used_count' => 0],
        ]);

        Http::fake([
            'api.tavily.com/search' => Http::sequence()
                ->push(['detail' => 'invalid key'], 401)
                ->push(['results' => [['title' => 't', 'url' => 'https://example.com', 'content' => 'c']]], 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('query');

        $this->assertTrue($result['success']);
        $keys = app(WebSearchService::class)->getSearchConfig()['multi_keys'];
        $this->assertSame(1, $keys[0]['used_count'], '失败的 key 不记录使用次数');
        $this->assertSame(1, $keys[1]['used_count'], '成功的 key 记录使用次数');
    }

    public function test_multi_key_configured_flag_with_available_keys(): void
    {
        $service = app(WebSearchService::class);

        // 全部用完 → 未就绪
        $this->setMultiKeyConfig([['key' => 'k', 'remark' => '', 'max_uses' => 1, 'used_count' => 1]]);
        $this->assertFalse($service->isSearchConfigured());

        // 有可用 key → 就绪
        $this->setMultiKeyConfig([['key' => 'k', 'remark' => '', 'max_uses' => 1, 'used_count' => 0]]);
        $this->assertTrue($service->isSearchConfigured());
    }

    public function test_settings_api_multi_key_roundtrip_preserves_usage(): void
    {
        $admin = AdminUser::first();
        $this->setMultiKeyConfig([
            ['key' => 'tvly-old', 'remark' => '旧', 'max_uses' => 100, 'used_count' => 42],
            ['key' => 'tvly-gone', 'remark' => '', 'max_uses' => 100, 'used_count' => 0],
        ]);

        // 前端保存：删了 tvly-gone，保留 tvly-old（新 remark），新增 tvly-new
        $save = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'tavily',
                'api_key' => '',
                'api_base' => '',
                'is_multi_key' => 1,
                'multi_keys' => [
                    ['key' => 'tvly-old', 'remark' => '改名', 'max_uses' => 200],
                    ['key' => 'tvly-new', 'remark' => '', 'max_uses' => 100],
                ],
            ]);
        $save->assertStatus(200)->assertJson(['code' => 0]);

        $read = $this->actingAs($admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/search-settings');
        $keys = $read->json('data.multi_keys');
        $this->assertTrue((bool) $read->json('data.is_multi_key'));
        $this->assertSame('tvly-old', $keys[0]['key']);
        $this->assertSame(42, $keys[0]['used_count'], '按 key 匹配应保留原使用次数');
        $this->assertSame(200, $keys[0]['max_uses'], '上限允许编辑调整');
        $this->assertSame(0, $keys[1]['used_count'], '新增 key 从 0 开始计数');
        $this->assertCount(2, $keys, '删除的 key 不应保留');
    }

    public function test_settings_api_multi_key_requires_valid_keys(): void
    {
        $admin = AdminUser::first();

        // 多Key开启但列表为空 → 校验失败
        $save = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'tavily',
                'api_key' => '',
                'api_base' => '',
                'is_multi_key' => 1,
                'multi_keys' => [],
            ]);
        $save->assertStatus(200);
        $this->assertSame(40001, $save->json('code'));
        $this->assertStringContainsString('至少', $save->json('message'));
    }

    public function test_install_upgrades_search_settings_multi_key_columns(): void
    {
        // 模拟旧版本已存在的表（无多Key列），升级后应补齐
        Schema::dropIfExists('app_cmspro_aidev_search_settings');
        Schema::create('app_cmspro_aidev_search_settings', function ($table) {
            $table->bigIncrements('id');
            $table->string('provider', 20)->default('');
            $table->text('api_key')->nullable();
            $table->string('api_base', 500)->default('');
            $table->timestamp('create_time')->nullable();
            $table->timestamp('update_time')->nullable();
        });

        (new Install())->install();

        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_search_settings', 'is_multi_key'));
        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_search_settings', 'multi_keys'));
    }

    public function test_search_view_renders_multi_key_ui(): void
    {
        $view = file_get_contents($this->basePath() . '/app/Apps/CmsproAidev/Views/Admin/search.blade.php');
        $this->assertNotFalse($view);

        // 开关 + 密钥列表交互（与 Aiproxy 渠道表单同构）
        $this->assertStringContainsString('multiKeySwitch', $view, '须有 多Key模式 开关');
        $this->assertStringContainsString('multiKeyRows', $view, '须有密钥行容器');
        $this->assertStringContainsString('collectMultiKeys', $view, '须收集密钥列表');
        $this->assertStringContainsString('btnAddKeyRow', $view, '须有增加密钥按钮');
        $this->assertStringContainsString('max_uses', $view, '每行须支持配置使用次数上限');
        $this->assertStringContainsString('used_count', $view, '回显须展示已使用次数');
    }

    // =========== 搜索设置 API ===========

    public function test_settings_api_roundtrip_encrypts_key(): void
    {
        $admin = AdminUser::first();

        $save = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'tavily',
                'api_key' => 'tvly-abc',
                'api_base' => '',
            ]);
        $save->assertStatus(200)->assertJson(['code' => 0]);

        $stored = SearchSetting::find(1)->api_key;
        $this->assertNotSame('tvly-abc', $stored, 'API Key 必须加密存储');
        $this->assertSame('tvly-abc', Crypt::decryptString($stored));

        $read = $this->actingAs($admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/search-settings');
        $read->assertStatus(200)->assertJson(['code' => 0]);
        $this->assertSame('tvly-abc', $read->json('data.api_key'), '读取接口应返回解密后的 Key');
        $this->assertTrue((bool) $read->json('data.configured'));
    }

    public function test_settings_save_empty_key_keeps_saved_value(): void
    {
        $admin = AdminUser::first();
        $this->setSearchConfig('tavily', 'tvly-old');

        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'tavily',
                'api_key' => '',
                'api_base' => '',
            ])
            ->assertStatus(200)->assertJson(['code' => 0]);

        $config = app(WebSearchService::class)->getSearchConfig();
        $this->assertSame('tvly-old', $config['api_key'], '留空提交不应清空已保存的 Key');
    }

    public function test_settings_save_validates_provider_requirements(): void
    {
        $admin = AdminUser::first();

        // SearXNG 缺实例地址 → 拒绝
        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'searxng',
                'api_base' => '',
            ])
            ->assertStatus(200)->assertJson(['code' => 40001]);

        // Tavily 无历史 Key 且未填写 → 拒绝
        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'tavily',
                'api_key' => '',
            ])
            ->assertStatus(200)->assertJson(['code' => 40001]);

        // 非法 provider → 参数验证失败（422）
        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'google',
            ])
            ->assertStatus(422);
    }

    public function test_settings_save_disable_provider(): void
    {
        $admin = AdminUser::first();
        $this->setSearchConfig('tavily', 'k');

        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => '',
            ])
            ->assertStatus(200)->assertJson(['code' => 0]);

        $this->assertFalse(app(WebSearchService::class)->isSearchConfigured(), '置空 provider 即关闭联网搜索');
    }

    public function test_search_test_api_returns_results(): void
    {
        $admin = AdminUser::first();
        $this->setSearchConfig('tavily', 'tvly-test-key');

        Http::fake([
            'api.tavily.com/search' => Http::response([
                'results' => [['title' => 'T1', 'url' => 'https://a.com/1', 'content' => 'C1']],
            ], 200),
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings/test', ['query' => '测试']);

        $response->assertStatus(200)->assertJson(['code' => 0]);
        $this->assertSame(1, $response->json('data.count'));
        $this->assertSame('T1', $response->json('data.results.0.title'));

        // 请求固定取前 3 条结果验证连通性
        Http::assertSent(fn ($request) => $request['max_results'] === 3);
    }

    // =========== 历史搜索模型数据迁移 ===========

    public function test_legacy_search_models_migrate_to_search_settings(): void
    {
        // 模拟 2.10.0 的历史数据：models 表中的搜索模型（is_default 优先迁移）
        ModelConfig::create([
            'name' => '废弃搜索B', 'provider' => 'searxng', 'api_key' => null,
            'api_base' => 'http://old:8080', 'model' => 'searxng', 'status' => 1,
        ]);
        ModelConfig::create([
            'name' => '默认搜索A', 'provider' => 'tavily',
            'api_key' => Crypt::encryptString('tvly-legacy'), 'api_base' => '',
            'model' => 'tavily-search', 'status' => 1, 'is_default' => 1,
        ]);

        (new Install())->install();

        // 配置迁移到 search_settings 单行表（is_default 优先）
        $config = app(WebSearchService::class)->getSearchConfig();
        $this->assertSame('tavily', $config['provider']);
        $this->assertSame('tvly-legacy', $config['api_key'], '加密 Key 应无缝搬运并可解密');
        $this->assertTrue(app(WebSearchService::class)->isSearchConfigured());

        // 搜索模型记录全部清除
        $this->assertSame(0, ModelConfig::whereIn('provider', ['tavily', 'searxng'])->count());
    }

    public function test_migration_is_idempotent(): void
    {
        $this->setSearchConfig('tavily', 'tvly-configured');

        // 无历史搜索模型时重复 install 不影响现有配置
        (new Install())->install();

        $config = app(WebSearchService::class)->getSearchConfig();
        $this->assertSame('tavily', $config['provider']);
        $this->assertSame('tvly-configured', $config['api_key']);
    }

    // =========== 模型域回退 ===========

    public function test_model_service_no_longer_filters_providers(): void
    {
        // 模型列表不再区分搜索/对话（搜索配置已独立），普通模型照常返回
        ModelConfig::create([
            'name' => '对话模型', 'provider' => 'openai', 'model' => 'gpt-4o', 'status' => 1,
        ]);

        $this->setSearchConfig('tavily', 'k');

        $list = app(\App\Apps\CmsproAidev\Services\ModelService::class)->list();
        $this->assertContains('gpt-4o', array_column($list, 'model'), '配置搜索后普通对话模型仍正常返回');
    }
}
