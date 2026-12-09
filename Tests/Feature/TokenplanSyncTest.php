<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 官方模型清单同步
 *
 * 客户端站点 100% 不安装 TokenPlan，本地没有策略表：倍率与免费额度只能
 * 从官网 /v1/models 的 x_ 字段带回本地，否则模型页会显示错误的 ×1。
 */
class TokenplanSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new Install())->install();

        // 已授权连接（令牌非空、未过期）
        $account = new TokenplanAccount();
        $account->base_url = 'http://official.test';
        $account->client_id = 'aidev_test_site';
        $account->setClientSecret('secret');
        $account->setAccessToken('token-abc');
        $account->token_type = 'Bearer';
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->expires_at = null;
        $account->save();
    }

    public function test_同步清单把倍率与免费额度落到本地模型(): void
    {
        $remote = new TokenplanRemote();

        Http::fake([
            'official.test/*' => Http::response([
                'object' => 'list',
                'data' => [
                    [
                        'id' => 'official-paid',
                        'object' => 'model',
                        'x_multiplier' => 1.5,
                        'x_is_free' => false,
                    ],
                    [
                        'id' => 'official-free',
                        'object' => 'model',
                        'x_multiplier' => 1.0,
                        'x_is_free' => true,
                        'x_free' => ['sessions' => 3, 'tokens' => 12000, 'session_limit' => 10, 'token_limit' => 50000],
                    ],
                ],
            ], 200),
        ]);

        Cache::flush();

        $stats = $remote->syncLocalModels();

        $this->assertSame(2, $stats['added']);

        $paid = ModelConfig::where('model', 'official-paid')->first();
        $free = ModelConfig::where('model', 'official-free')->first();

        $this->assertNotNull($paid);
        $this->assertNotNull($free);
        $this->assertSame(ModelConfig::SOURCE_TOKENPLAN, $paid->source);
        $this->assertEqualsWithDelta(1.5, $paid->multiplier, 0.001, '付费模型应落官方倍率');
        $this->assertSame(0, $paid->is_free);
        $this->assertNull($paid->free_quota);

        $this->assertEqualsWithDelta(1.0, $free->multiplier, 0.001);
        $this->assertSame(1, $free->is_free);
        $this->assertIsArray(json_decode((string) $free->free_quota, true), '免费额度应以 JSON 落库');
    }

    public function test_安装即内置官方站地址且为空时回退(): void
    {
        // 安装种子写入的官网地址必须是官方站，不能是本地开发域或占位域名
        $seeded = (string) DB::table('app_cmspro_aidev_tokenplan_accounts')->value('base_url');
        $this->assertSame(TokenplanRemote::defaultBaseUrl(), $seeded);
        $this->assertSame('https://v5.cmspro.cn', TokenplanRemote::defaultBaseUrl());

        // 人为清空后仍回退到官方站，网关自动推导为 https 通道
        TokenplanAccount::query()->update(['base_url' => '', 'gateway_base_url' => '']);

        $remote = new TokenplanRemote();
        $this->assertSame('https://v5.cmspro.cn', $remote->baseUrl());
        $this->assertSame('https://v5.cmspro.cn/open/llm/tokenplan/v1', $remote->modelsBase());
        $this->assertTrue($remote->configured(), '回退后应视为已配置，安装即开箱可用');
    }

    public function test_再次同步刷新倍率且不新建重复行(): void
    {
        $remote = new TokenplanRemote();

        // 两次请求按顺序返回不同倍率：同一 URL 用 fakeSequence 才能覆盖
        Http::fakeSequence('official.test/*')
            ->push(['object' => 'list', 'data' => [['id' => 'official-paid', 'x_multiplier' => 2.0, 'x_is_free' => false]]], 200)
            ->push(['object' => 'list', 'data' => [['id' => 'official-paid', 'x_multiplier' => 3.5, 'x_is_free' => false]]], 200);

        Cache::flush();
        $remote->syncLocalModels();

        $model = ModelConfig::where('model', 'official-paid')->first();
        $this->assertEqualsWithDelta(2.0, $model->multiplier, 0.001);

        Cache::flush();
        $remote->syncLocalModels();

        $this->assertSame(1, DB::table('app_cmspro_aidev_models')->where('model', 'official-paid')->count());
        $this->assertEqualsWithDelta(3.5, ModelConfig::where('model', 'official-paid')->first()->multiplier, 0.001);
    }

    public function test_官网PHP包裹结构的清单同样可解析(): void
    {
        // 官网 PHP 端点（/api/tokenplan/models）用 ApiResponse 包裹：{code:0, data:{object:list, data:[...]}}
        Http::fake([
            'official.test/*' => Http::response([
                'code' => 0,
                'message' => 'ok',
                'data' => [
                    'object' => 'list',
                    'data' => [
                        ['id' => 'grid-paid', 'x_multiplier' => 2.5, 'x_is_free' => false],
                        ['id' => 'grid-free', 'x_multiplier' => 1.0, 'x_is_free' => true],
                    ],
                ],
            ], 200),
        ]);

        Cache::flush();

        $remote = new TokenplanRemote();
        $data = $remote->models(true);

        $this->assertCount(2, $data, '包裹结构应解析出两条模型');

        $stats = $remote->syncLocalModels();

        $this->assertSame(2, $stats['added']);
        $this->assertSame(0, ModelConfig::where('model', 'grid-paid')->first()->is_free);
        $this->assertSame(1, ModelConfig::where('model', 'grid-free')->first()->is_free);
    }
}
