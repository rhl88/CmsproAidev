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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 联网搜索测试（统一自实现 Function-Call，独立配置）
 * 覆盖：search_web 工具定义、独立配置（search_settings 单行表）读取与就绪判定、
 *       Tavily/SearXNG 请求构建与解析、上游错误处理、搜索设置 API（读写/校验/测试）、
 *       内置免Key搜索引擎（并行抓取/配额均分/失败跳过/去重/三类解析器/逐源状态）、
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

    /**
     * 写入独立搜索配置（api_key 加密存储，与保存接口一致）
     *
     * 内置免Key引擎默认写空：建表列默认值为全勾，不显式关闭会让用例发起真实外网请求
     */
    private function setSearchConfig(string $provider, string $apiKey = '', string $apiBase = '', array $builtinEngines = []): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting(['provider' => '', 'api_key' => null, 'api_base' => '']);
        $setting->id = 1;
        $setting->provider = $provider;
        $setting->setBuiltinEnginesList($builtinEngines);
        $setting->api_base = $apiBase;
        $setting->api_key = $apiKey !== '' ? Crypt::encryptString($apiKey) : null;
        $setting->save();
    }

    /** 写入多Key模式配置（multi_keys 整体 JSON 加密存储，与保存接口一致） */
    private function setMultiKeyConfig(array $keys, string $apiBase = '', string $provider = 'tavily'): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        $setting->id = 1;
        $setting->provider = $provider;
        $setting->setBuiltinEnginesList([]);
        $setting->api_base = $apiBase;
        $setting->is_multi_key = 1;
        $setting->multi_keys = Crypt::encryptString(json_encode($keys, JSON_UNESCAPED_UNICODE));
        $setting->save();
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

        // 未配置：provider 与内置免Key引擎均为空才算未启用
        $this->setSearchConfig('');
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
        $this->setSearchConfig('');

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
        $view = file_get_contents(base_path('app/Apps/CmsproAidev/Views/Admin/search.blade.php'));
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

        // 测试接口按条数上限请求：多源均分配额下条数过少会让靠后的源被截断
        Http::assertSent(fn ($request) => $request['max_results'] === WebSearchService::MAX_RESULTS_LIMIT);
    }

    // =========== 百度搜索（百度智能云 AI 搜索） ===========

    /** 构造百度 references 响应体 */
    private function baiduPayload(array $references): array
    {
        return ['references' => $references, 'request_id' => 'req-baidu-1'];
    }

    public function test_baidu_returns_results_and_sends_expected_request(): void
    {
        Http::fake([
            'qianfan.baidubce.com/*' => Http::response($this->baiduPayload([
                ['id' => 1, 'title' => 'PHP 8.4 新特性', 'url' => 'https://www.php.net/releases/8.4', 'content' => '新增属性钩子与非对称可见性', 'type' => 'web', 'date' => '2025-04-27 18:02:00'],
                ['id' => 2, 'title' => 'PHP 8.4 发布', 'url' => 'https://example.com/php84', 'snippet' => '仅带 snippet 的条目', 'type' => 'web'],
            ]), 200),
        ]);
        $this->setSearchConfig('baidu', 'bce-v3/ALTAK-test/xxx');

        $result = app(WebSearchService::class)->searchWeb('php 8.4', 5);

        $this->assertTrue($result['success']);
        $this->assertSame('baidu', $result['provider']);
        $this->assertCount(2, $result['results']);
        $this->assertSame('PHP 8.4 新特性', $result['results'][0]['title']);
        $this->assertSame('https://www.php.net/releases/8.4', $result['results'][0]['url']);
        $this->assertSame('新增属性钩子与非对称可见性', $result['results'][0]['content']);
        $this->assertSame('baidu', $result['results'][0]['source']);
        // content 缺失时回退 snippet
        $this->assertSame('仅带 snippet 的条目', $result['results'][1]['content']);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://qianfan.baidubce.com/v2/ai_search/web_search'
                && $request->hasHeader('Authorization', 'Bearer bce-v3/ALTAK-test/xxx')
                && $body['messages'][0]['role'] === 'user'
                && $body['messages'][0]['content'] === 'php 8.4'
                && $body['search_source'] === 'baidu_search_v2'
                && $body['edition'] === 'standard'
                && $body['resource_type_filter'][0]['type'] === 'web'
                && $body['resource_type_filter'][0]['top_k'] === 5;
        });
    }

    public function test_baidu_skips_entries_without_url_and_respects_max_results(): void
    {
        Http::fake([
            'qianfan.baidubce.com/*' => Http::response($this->baiduPayload([
                ['id' => 1, 'title' => '无链接条目', 'url' => '', 'content' => '应被丢弃'],
                ['id' => 2, 'title' => '结果2', 'url' => 'https://example.com/2', 'content' => 'c2'],
                ['id' => 3, 'title' => '结果3', 'url' => 'https://example.com/3', 'content' => 'c3'],
                ['id' => 4, 'title' => '结果4', 'url' => 'https://example.com/4', 'content' => 'c4'],
            ]), 200),
        ]);
        $this->setSearchConfig('baidu', 'bce-v3/ALTAK-test/xxx');

        $result = app(WebSearchService::class)->searchWeb('php', 2);

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['results']);
        $this->assertSame('https://example.com/2', $result['results'][0]['url']);
        $this->assertSame('https://example.com/3', $result['results'][1]['url']);
    }

    public function test_baidu_daily_quota_exhausted_shows_chinese_hint(): void
    {
        Http::fake([
            'qianfan.baidubce.com/*' => Http::response([
                'code' => 'QUOTA_USER_DAILY_FREE',
                'message' => 'Daily free quota per user for Web Search exceeded',
            ], 429),
        ]);
        $this->setSearchConfig('baidu', 'bce-v3/ALTAK-test/xxx');

        $result = app(WebSearchService::class)->searchWeb('php', 3);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('当日免费额度已用尽', $result['error']);
        $this->assertStringContainsString('每月 1500 次按天发放', $result['error']);
        // 逐源状态回传，供后台连通性测试展示
        $this->assertSame('baidu', $result['sources'][0]['source']);
        $this->assertSame(0, $result['sources'][0]['count']);
        $this->assertStringContainsString('当日免费额度已用尽', $result['sources'][0]['error']);
    }

    public function test_baidu_service_error_code_at_http_200_is_treated_as_failure(): void
    {
        Http::fake([
            'qianfan.baidubce.com/*' => Http::response([
                'code' => 'InvalidArgument',
                'message' => 'messages content is too long',
                'request_id' => 'req-baidu-err',
            ], 200),
        ]);
        $this->setSearchConfig('baidu', 'bce-v3/ALTAK-test/xxx');

        $result = app(WebSearchService::class)->searchWeb('php', 3);

        // 百度服务错误码以 HTTP 200 返回，不能只看状态码
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('InvalidArgument', $result['error']);
        $this->assertStringContainsString('messages content is too long', $result['error']);
        $this->assertStringNotContainsString('HTTP 200', $result['error']);
    }

    public function test_baidu_auth_error_at_http_200_switches_to_next_multi_key(): void
    {
        // 百度鉴权失败可能是 HTTP 200 + code 216003，需归一为 401 才能触发密钥切换
        Http::fake([
            'qianfan.baidubce.com/*' => Http::sequence()
                ->push(['code' => 216003, 'message' => 'Authentication error: ( [Code: InvalidHTTPAuthHeader] )'], 200)
                ->push($this->baiduPayload([
                    ['id' => 1, 'title' => '第二个密钥的结果', 'url' => 'https://example.com/ok', 'content' => 'c'],
                ]), 200),
        ]);
        $this->setMultiKeyConfig([
            ['key' => 'bce-v3/ALTAK-bad/xxx', 'remark' => '失效号', 'max_uses' => 0, 'used_count' => 0],
            ['key' => 'bce-v3/ALTAK-good/xxx', 'remark' => '备用号', 'max_uses' => 5, 'used_count' => 0],
        ], '', 'baidu');

        $result = app(WebSearchService::class)->searchWeb('php', 3);

        $this->assertTrue($result['success']);
        $this->assertSame('https://example.com/ok', $result['results'][0]['url']);
        // 鉴权失败的密钥不记账，成功的密钥记账 +1
        $keys = app(WebSearchService::class)->getSearchConfig()['multi_keys'];
        $this->assertSame(0, $keys[0]['used_count']);
        $this->assertSame(1, $keys[1]['used_count']);
    }

    public function test_baidu_requires_api_key(): void
    {
        Http::fake();
        $this->setSearchConfig('baidu', '');

        $result = app(WebSearchService::class)->searchWeb('php', 3);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('百度搜索 未配置 API Key', $result['error']);
        Http::assertNothingSent();
    }

    public function test_saving_baidu_provider_without_key_is_rejected(): void
    {
        $admin = AdminUser::first();

        $response = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => 'baidu', 'api_key' => '', 'api_base' => '', 'builtin_engines' => [],
            ]);

        $response->assertStatus(200);
        $this->assertSame(40001, $response->json('code'));
        $this->assertStringContainsString('必须填写 API Key', $response->json('message'));
    }

    // =========== 内置免Key搜索引擎 ===========

    /** 构造 RSS 2.0 响应体（Bing / Google 新闻），每项为 [标题, 链接, 摘要, pubDate] */
    private function rssBody(array $items): string
    {
        $nodes = '';
        foreach ($items as $item) {
            $nodes .= sprintf(
                '<item><title>%s</title><link>%s</link><description>%s</description><pubDate>%s</pubDate></item>',
                htmlspecialchars((string) $item[0], ENT_XML1),
                (string) $item[1],
                htmlspecialchars((string) ($item[2] ?? ''), ENT_XML1),
                (string) ($item[3] ?? '')
            );
        }
        return '<?xml version="1.0" encoding="utf-8"?><rss version="2.0"><channel>' . $nodes . '</channel></rss>';
    }

    /** 构造维基百科搜索 API 响应体（结果在 query.search） */
    private function wikiBody(array $hits): string
    {
        return (string) json_encode(['query' => ['search' => $hits]], JSON_UNESCAPED_UNICODE);
    }

    /** 构造 Hacker News（Algolia）搜索响应体（结果在 hits） */
    private function hnBody(array $hits): string
    {
        return (string) json_encode(['hits' => $hits], JSON_UNESCAPED_UNICODE);
    }

    public function test_builtin_engines_merge_results_and_tag_source(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'wiki']);

        Http::fake([
            'www.bing.com/*' => Http::response($this->rssBody([['Bing 标题', 'https://b.com/1', 'Bing 摘要']]), 200),
            'zh.wikipedia.org/*' => Http::response($this->wikiBody([['title' => '词条一', 'snippet' => '词条摘要']]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('关键词', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertCount(2, $result['results']);
        $this->assertSame('bing', $result['results'][0]['source'], '结果须标注来源引擎');
        $this->assertSame('wiki', $result['results'][1]['source']);
        $this->assertSame('bing,wiki', $result['provider']);
        // 逐源状态供后台连通性测试展示实际效果
        $this->assertSame([['source' => 'bing', 'count' => 1, 'error' => ''], ['source' => 'wiki', 'count' => 1, 'error' => '']], $result['sources']);
    }

    public function test_builtin_quota_splits_evenly_with_remainder_to_earlier_sources(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'wiki']);

        Http::fake([
            'www.bing.com/*' => Http::response($this->rssBody([
                ['B1', 'https://b.com/1'], ['B2', 'https://b.com/2'], ['B3', 'https://b.com/3'],
                ['B4', 'https://b.com/4'], ['B5', 'https://b.com/5'],
            ]), 200),
            'zh.wikipedia.org/*' => Http::response($this->wikiBody([
                ['title' => 'W1'], ['title' => 'W2'], ['title' => 'W3'], ['title' => 'W4'], ['title' => 'W5'],
            ]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 5);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame(3, $result['sources'][0]['count'], '5 条均分 2 源，余数应给靠前的源');
        $this->assertSame(2, $result['sources'][1]['count']);
        $this->assertCount(5, $result['results'], '总条数不得超过请求的 max_results');
    }

    public function test_builtin_single_source_failure_is_skipped_and_recorded(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'wiki']);

        Http::fake([
            'www.bing.com/*' => Http::response('blocked', 503),
            'zh.wikipedia.org/*' => Http::response($this->wikiBody([['title' => '词条一', 'snippet' => '摘要']]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertTrue($result['success'], '单源失败不应阻断其他源');
        $this->assertCount(1, $result['results']);
        $this->assertSame(0, $result['sources'][0]['count']);
        $this->assertStringContainsString('503', $result['sources'][0]['error'], '失败原因须记录到对应源');
        $this->assertSame('', $result['sources'][1]['error']);
    }

    public function test_failure_message_surfaces_wikimedia_rate_limit_reason(): void
    {
        $this->setSearchConfig('', '', '', ['wiki']);

        // Wikimedia 对数据中心出口 IP 限流时返回的真实错误页结构（正文含 Error: 403, Too Many Reqs）
        $errorPage = '<!DOCTYPE html><html lang="en"><head><title>Wikimedia Error</title></head><body>'
            . '<h1>Error</h1><div>Error: 403, Too Many Reqs (1862a4b)' . "\n"
            . '            at Wed, 11 Nov 2026 03:32:58 GMT</div><div>IP address: 1.2.3.4</div></body></html>';

        Http::fake(['zh.wikipedia.org/*' => Http::response($errorPage, 403)]);

        $result = app(WebSearchService::class)->searchWeb('Laravel', 10);

        $this->assertFalse($result['success']);
        $error = $result['sources'][0]['error'];
        $this->assertStringContainsString('HTTP 403', $error);
        $this->assertStringContainsString('Too Many Reqs', $error, '须透出上游限流真因而非仅状态码');
        $this->assertStringNotContainsString('IP address', $error, '不应把整页内容塞进错误文案');
    }

    public function test_failure_message_prefers_mediawiki_error_info_from_json(): void
    {
        $this->setSearchConfig('', '', '', ['wiki']);

        Http::fake([
            'zh.wikipedia.org/*' => Http::response([
                'error' => ['code' => 'badvalue', 'info' => 'Invalid value for srsearch'],
                'message' => '通用兜底文案',
            ], 400),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Invalid value for srsearch', $result['sources'][0]['error']);
        $this->assertStringNotContainsString('通用兜底文案', $result['sources'][0]['error'], 'error.info 优先级高于 message');
    }

    public function test_failure_message_falls_back_to_html_title(): void
    {
        $this->setSearchConfig('', '', '', ['wiki']);

        Http::fake([
            'zh.wikipedia.org/*' => Http::response('<html><head><title>403 Forbidden</title></head><body>blocked</body></html>', 403),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertFalse($result['success']);
        $this->assertSame('wiki 返回异常（HTTP 403）：403 Forbidden', $result['sources'][0]['error']);
    }

    public function test_failure_message_keeps_status_only_when_reason_unavailable(): void
    {
        $this->setSearchConfig('', '', '', ['hackernews']);

        Http::fake(['hn.algolia.com/*' => Http::response('', 500)]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertFalse($result['success']);
        $this->assertSame('hackernews 返回异常（HTTP 500）', $result['sources'][0]['error'], '提取不到原因时不应追加空后缀');
    }

    public function test_builtin_all_sources_failed_returns_joined_errors(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'wiki']);

        Http::fake([
            'www.bing.com/*' => Http::response('error', 500),
            'zh.wikipedia.org/*' => Http::response($this->wikiBody([]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('bing', $result['error']);
        $this->assertStringContainsString('wiki', $result['error']);
        $this->assertStringContainsString('；', $result['error'], '多源错误应以分号拼接');
        $this->assertCount(2, $result['sources'], '全部失败时仍须回传逐源状态');
    }

    public function test_builtin_dedupe_by_url_across_sources(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'gnews']);

        Http::fake([
            'www.bing.com/*' => Http::response($this->rssBody([['同一条新闻', 'https://dup.com/1', 'A']]), 200),
            'news.google.com/*' => Http::response($this->rssBody([['同一条新闻', 'https://dup.com/1', 'B']]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertCount(1, $result['results'], '跨源相同 URL 应去重');
        $this->assertSame('bing', $result['results'][0]['source'], '去重应保留先出现的源');
    }

    public function test_wiki_result_url_uses_link_prefix_and_cleans_highlight_tags(): void
    {
        $this->setSearchConfig('', '', '', ['wiki']);

        Http::fake([
            'zh.wikipedia.org/*' => Http::response($this->wikiBody([
                ['title' => 'Laravel 框架', 'snippet' => '<span class="searchmatch">Laravel</span> 是一套 &amp; PHP 框架'],
            ]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('Laravel', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $item = $result['results'][0];
        $this->assertSame('https://zh.wikipedia.org/wiki/Laravel_%E6%A1%86%E6%9E%B6', $item['url'], '词条地址应按 link_prefix 拼接并将空格转下划线');
        $this->assertStringNotContainsString('<span', $item['content'], '高亮标签须清洗');
        $this->assertStringContainsString('Laravel 是一套 & PHP 框架', $item['content'], 'HTML 实体须还原');
    }

    public function test_hackernews_falls_back_to_item_url_when_no_external_link(): void
    {
        $this->setSearchConfig('', '', '', ['hackernews']);

        Http::fake([
            'hn.algolia.com/*' => Http::response($this->hnBody([
                ['title' => 'Ask HN: 无外链', 'url' => null, 'objectID' => '12345', 'points' => 10, 'num_comments' => 2, 'author' => 'alice'],
                ['title' => '有外链', 'url' => 'https://x.com/a', 'objectID' => '9', 'story_text' => '正文摘要'],
            ]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame('https://news.ycombinator.com/item?id=12345', $result['results'][0]['url'], '无外链条目须回退讨论页');
        $this->assertStringContainsString('10 分', $result['results'][0]['content']);
        $this->assertStringContainsString('alice', $result['results'][0]['content']);
        $this->assertSame('https://x.com/a', $result['results'][1]['url']);
        $this->assertSame('正文摘要', $result['results'][1]['content']);
    }

    public function test_rss_pubdate_converted_to_project_datetime_format(): void
    {
        $this->setSearchConfig('', '', '', ['bing']);

        Http::fake([
            'www.bing.com/*' => Http::response($this->rssBody([
                ['标题', 'https://b.com/1', '摘要', 'Mon, 02 Nov 2026 08:30:00 GMT'],
            ]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $content = $result['results'][0]['content'];
        $this->assertMatchesRegularExpression('/发布：\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', $content, '日期须为 Y-m-d H:i:s');
        $this->assertStringNotContainsString('GMT', $content, '禁止残留 RFC 822 原始格式');
    }

    public function test_builtin_result_content_is_never_empty(): void
    {
        $this->setSearchConfig('', '', '', ['bing', 'gnews']);

        Http::fake([
            'www.bing.com/*' => Http::response($this->rssBody([['无摘要标题', 'https://b.com/1', '', '']]), 200),
            'news.google.com/*' => Http::response($this->rssBody([['跳转标题', 'https://g.com/1', '', '']]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 10);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame('（无摘要）', $result['results'][0]['content'], '无摘要且无提示时须有占位正文');
        $this->assertStringContainsString('跳转地址', $result['results'][1]['content'], '注册表 note 应作为兜底正文');
    }

    public function test_provider_and_builtin_engines_run_together(): void
    {
        $this->setSearchConfig('tavily', 'tvly-test-key', '', ['bing']);

        Http::fake([
            'api.tavily.com/search' => Http::response(['results' => [
                ['title' => 'P1', 'url' => 'https://p.com/1', 'content' => 'C1'],
                ['title' => 'P2', 'url' => 'https://p.com/2', 'content' => 'C2'],
                ['title' => 'P3', 'url' => 'https://p.com/3', 'content' => 'C3'],
            ]], 200),
            'www.bing.com/*' => Http::response($this->rssBody([['B1', 'https://b.com/1', 'CB1'], ['B2', 'https://b.com/2', 'CB2']]), 200),
        ]);

        $result = app(WebSearchService::class)->searchWeb('q', 4);

        $this->assertTrue($result['success'], $result['error'] ?? '');
        $this->assertSame('tavily,bing', $result['provider']);
        $this->assertCount(4, $result['results']);
        $this->assertSame(2, $result['sources'][0]['count'], 'provider 与内置源各分到一半配额');
        $this->assertSame(2, $result['sources'][1]['count']);
    }

    public function test_builtin_engines_are_filtered_by_whitelist(): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        $setting->id = 1;
        $setting->provider = '';
        $setting->api_base = '';
        $setting->builtin_engines = '["wiki","unknown_engine","bing"]';
        $setting->save();

        $config = app(WebSearchService::class)->getSearchConfig();

        // 白名单过滤 + 按注册表顺序输出，保证与配额分配顺序一致
        $this->assertSame(['bing', 'wiki'], $config['builtin_engines']);
    }

    public function test_install_upgrades_builtin_engines_column_for_existing_row(): void
    {
        // 模拟旧版本已存在的表与配置行（无内置引擎列），升级后补列并启用全部内置源
        Schema::dropIfExists('app_cmspro_aidev_search_settings');
        Schema::create('app_cmspro_aidev_search_settings', function ($table) {
            $table->bigIncrements('id');
            $table->string('provider', 20)->default('');
            $table->text('api_key')->nullable();
            $table->string('api_base', 500)->default('');
            $table->timestamp('create_time')->nullable();
            $table->timestamp('update_time')->nullable();
        });
        DB::table('app_cmspro_aidev_search_settings')->insert(['id' => 1, 'provider' => 'tavily', 'api_base' => '']);

        (new Install())->install();

        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_search_settings', 'builtin_engines'));
        $this->assertSame(
            SearchSetting::DEFAULT_BUILTIN_ENGINES,
            app(WebSearchService::class)->getSearchConfig()['builtin_engines'],
            '已存在的配置行补列后应默认启用四个内置源'
        );
    }

    public function test_settings_api_roundtrip_builtin_engines(): void
    {
        $admin = AdminUser::first();

        $save = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', [
                'provider' => '',
                'builtin_engines' => ['wiki', 'bing'],
            ]);
        $save->assertStatus(200)->assertJson(['code' => 0]);

        $read = $this->actingAs($admin, 'admin')->getJson('/api/admin/cmspro/aidev/search-settings');
        $read->assertStatus(200)->assertJson(['code' => 0]);
        $this->assertSame(['bing', 'wiki'], $read->json('data.builtin_engines'), '读取按白名单顺序返回');
        $this->assertSame('Bing 网页搜索', $read->json('data.builtin_engine_options.bing'), '须返回可勾选清单');
        $this->assertTrue((bool) $read->json('data.configured'), '仅勾选内置源也算搜索已启用');

        // 未注册的引擎标识 → 参数验证失败
        $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings', ['provider' => '', 'builtin_engines' => ['yahoo']])
            ->assertStatus(422);
    }

    public function test_search_test_api_returns_per_source_status(): void
    {
        $admin = AdminUser::first();
        $this->setSearchConfig('tavily', 'tvly-test-key', '', ['bing']);

        Http::fake([
            'api.tavily.com/search' => Http::response(['results' => [
                ['title' => 'T1', 'url' => 'https://a.com/1', 'content' => 'C1'],
            ]], 200),
            'www.bing.com/*' => Http::response('blocked', 503),
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/search-settings/test', ['query' => '测试']);

        $response->assertStatus(200)->assertJson(['code' => 0]);
        $sources = $response->json('data.sources');
        $this->assertCount(2, $sources, '连通性测试须逐源回传实际效果');
        $this->assertSame('', $sources[0]['error']);
        $this->assertStringContainsString('503', $sources[1]['error']);
        // 结果项带来源标识，供前端渲染来源标签（provider 结果排在内置源之前）
        $this->assertSame('tavily', $response->json('data.results.0.source'));
    }

    public function test_search_view_renders_builtin_engine_and_source_summary_ui(): void
    {
        $view = file_get_contents(base_path('app/Apps/CmsproAidev/Views/Admin/search.blade.php'));
        $this->assertNotFalse($view);

        $this->assertStringContainsString('builtinEngineBox', $view, '须有内置引擎勾选容器');
        $this->assertStringContainsString('renderBuiltinEngines', $view, '须按接口清单渲染勾选框');
        $this->assertStringContainsString('collectBuiltinEngines', $view, '须收集勾选项提交');
        $this->assertStringContainsString('testSourceSummary', $view, '须有逐源状态汇总区');
        $this->assertStringContainsString('renderSourceSummary', $view, '须渲染各源成功/失败状态');
        $this->assertStringContainsString('result-source', $view, '结果项须展示来源标签');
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
