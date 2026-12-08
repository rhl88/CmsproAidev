<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Controllers\Admin\Api\ModelApiController;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\ModelService;
use App\Apps\CmsproAidev\Support\BaseAiBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * 模型管理接口测试（v2.20.0：免费渠道移除，模型改由 AI 基座提供）
 */
class AidevModelApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 自动同步带 60 秒节流，用例间必须清掉，否则断言会被上一次同步跳过
        \Illuminate\Support\Facades\Cache::forget('cmspro.aidev.base_models_synced');
        $this->createTables();
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            Schema::create('app_cmspro_aidev_models', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('name', 100);
                $table->string('source', 20)->default('local');
                $table->unsignedInteger('base_model_id')->default(0);
                $table->string('provider', 20)->default('openai');
                $table->text('api_key')->nullable();
                $table->string('api_base', 500)->nullable();
                $table->string('model', 100);
                $table->unsignedInteger('max_tokens')->default(4000);
                $table->decimal('temperature', 3, 2)->default(0.70);
                $table->decimal('top_p', 3, 2)->default(1.00);
                $table->unsignedInteger('context_length')->default(128000);
                $table->unsignedSmallInteger('tool_rounds_limit')->default(10);
                $table->unsignedSmallInteger('rpm_limit')->default(0);
                $table->unsignedSmallInteger('timeout_seconds')->default(120);
                $table->unsignedTinyInteger('max_retries')->default(2);
                $table->unsignedTinyInteger('supports_vision')->default(0);
                $table->unsignedTinyInteger('supports_tools')->default(1);
                $table->unsignedTinyInteger('is_default')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    protected function createModel(array $overrides = []): ModelConfig
    {
        return ModelConfig::create(array_merge([
            'name' => '测试模型',
            'source' => ModelConfig::SOURCE_LOCAL,
            'base_model_id' => 0,
            'provider' => 'custom',
            'api_base' => 'https://api.example.com/v1',
            'model' => 'test-model',
            'max_tokens' => 4000,
            'temperature' => 0.7,
            'supports_vision' => 0,
            'supports_tools' => 1,
            'is_default' => 0,
            'status' => 1,
        ], $overrides));
    }

    protected function createBaseModel(array $overrides = []): ModelConfig
    {
        return $this->createModel(array_merge([
            'name' => '基座模型',
            'source' => ModelConfig::SOURCE_AIBASE,
            'base_model_id' => 1,
            'provider' => 'aibase',
            'api_base' => null,
            'model' => 'deepseek-v4',
        ], $overrides));
    }

    /**
     * Auto Mode 候选排序：默认模型优先，其余启用模型按 ID 升序，禁用模型排除
     */
    public function test_auto_mode_candidates_order_default_first_and_enabled_only(): void
    {
        $first = $this->createModel(['name' => '较早启用']);
        $default = $this->createModel(['name' => '默认模型', 'is_default' => 1]);
        $later = $this->createModel(['name' => '较晚启用']);
        $this->createModel(['name' => '禁用模型', 'status' => 0]);

        $service = new \ReflectionClass(AidevService::class);
        $method = $service->getMethod('loadAutoModelCandidates');
        $candidates = $method->invoke(new AidevService());

        $this->assertCount(3, $candidates, '禁用模型不进入候选');
        $this->assertSame('默认模型', $candidates[0]['name'], '默认模型必须是第一候选');
        $this->assertSame('较早启用', $candidates[1]['name']);
        $this->assertSame('较晚启用', $candidates[2]['name']);
        $this->assertArrayHasKey('id', $candidates[0], '候选配置须含 id（换模事件展示用）');
        $this->assertSame((int) $default->id, $candidates[0]['id']);
        $this->assertSame((int) $first->id, $candidates[1]['id']);
        $this->assertSame((int) $later->id, $candidates[2]['id']);
    }

    public function test_model_list_all_exposes_source_fields(): void
    {
        $this->createModel(['name' => '自建模型']);
        $this->createBaseModel(['name' => '基座模型', 'base_model_id' => 7]);

        $data = (new ModelService($this->mockBridge(false, [], '未安装')))->listAll();

        $local = collect($data)->firstWhere('name', '自建模型');
        $this->assertSame(ModelConfig::SOURCE_LOCAL, $local['source']);
        $this->assertSame(0, $local['base_model_id']);

        $base = collect($data)->firstWhere('name', '基座模型');
        $this->assertSame(ModelConfig::SOURCE_AIBASE, $base['source']);
        $this->assertSame(7, $base['base_model_id']);
        $this->assertSame('aibase', $base['provider']);
        $this->assertFalse($base['has_api_key'], '基座模型不应暴露 API Key 状态');
        $this->assertNull($base['api_base']);
        $this->assertArrayNotHasKey('is_builtin', $base);
        $this->assertArrayNotHasKey('channel', $base);
    }

    public function test_base_model_cannot_be_edited_but_can_be_disabled(): void
    {
        $model = $this->createBaseModel();

        $controller = new ModelApiController(new ModelService());
        $request = Request::create('/models/' . $model->id, 'PUT', ['name' => '改名']);
        $response = $controller->update($request, $model->id);

        $this->assertSame(400, $response['code']);
        $this->assertStringContainsString('AI基座模型', $response['message']);
        $this->assertSame('基座模型', $model->fresh()->name);

        // 仅传 status 时允许切换启用状态
        $statusRequest = Request::create('/models/' . $model->id, 'PUT', ['status' => 0]);
        $statusResponse = $controller->update($statusRequest, $model->id);
        $this->assertSame(0, $statusResponse['code']);
        $this->assertSame(0, (int) $model->fresh()->status);
    }

    public function test_base_model_can_be_removed_from_aidev(): void
    {
        $model = $this->createBaseModel();

        $controller = new ModelApiController(new ModelService());
        $response = $controller->destroy($model->id);

        $this->assertSame(0, $response['code']);
        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['id' => $model->id]);
    }

    public function test_rpm_limit_and_new_fields_saved_and_echoed(): void
    {
        $model = $this->createModel([
            'top_p' => 0.9,
            'context_length' => 65536,
            'tool_rounds_limit' => 20,
            'rpm_limit' => 30,
            'timeout_seconds' => 60,
            'max_retries' => 5,
        ]);

        $controller = new ModelApiController(new ModelService());
        $request = Request::create('/models/' . $model->id, 'PUT', [
            'top_p' => 0.8,
            'context_length' => 32000,
            'tool_rounds_limit' => 15,
            'rpm_limit' => 45,
            'timeout_seconds' => 90,
            'max_retries' => 3,
        ]);
        $response = $controller->update($request, $model->id);
        $this->assertSame(0, $response['code']);

        $fresh = $model->fresh();
        $this->assertSame(45, (int) $fresh->rpm_limit);
        $this->assertSame(15, (int) $fresh->tool_rounds_limit);
        $this->assertSame(32000, (int) $fresh->context_length);
        $this->assertSame(90, (int) $fresh->timeout_seconds);
        $this->assertSame(3, (int) $fresh->max_retries);
        $this->assertEqualsWithDelta(0.8, (float) $fresh->top_p, 0.001);

        $all = (new ModelService($this->mockBridge(false, [], '未安装')))->listAll();
        $item = collect($all)->firstWhere('id', $model->id);
        $this->assertSame(45, (int) $item['rpm_limit']);
        $this->assertSame(15, (int) $item['tool_rounds_limit']);
        $this->assertSame(32000, (int) $item['context_length']);
        $this->assertSame(90, (int) $item['timeout_seconds']);
        $this->assertSame(3, (int) $item['max_retries']);
        $this->assertEqualsWithDelta(0.8, (float) $item['top_p'], 0.001);
    }

    public function test_normal_model_can_be_updated_and_deleted(): void
    {
        $model = $this->createModel();

        $controller = new ModelApiController(new ModelService());

        $request = Request::create('/models/' . $model->id, 'PUT', ['name' => '普通模型改名']);
        $response = $controller->update($request, $model->id);

        $this->assertSame(0, $response['code']);
        $this->assertSame('普通模型改名', $model->fresh()->name);

        $response = $controller->destroy($model->id);
        $this->assertSame(0, $response['code']);
        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['id' => $model->id]);
    }

    public function test_model_can_be_set_as_default(): void
    {
        $model = $this->createBaseModel();

        $controller = new ModelApiController(new ModelService());
        $response = $controller->setDefault($model->id);

        $this->assertSame(0, $response['code']);
        $this->assertSame(1, (int) $model->fresh()->is_default);
    }

    // ---- AI 基座同步测试 ----

    protected function mockBridge(bool $available, array $catalog, string $reason = ''): BaseAiBridge
    {
        $bridge = Mockery::mock(BaseAiBridge::class);
        $bridge->shouldReceive('status')->andReturn([
            'installed' => $available,
            'available' => $available,
            'reason' => $available ? '' : $reason,
        ]);
        $bridge->shouldReceive('catalog')->andReturn($catalog);

        return $bridge;
    }

    protected function catalogItem(int $id, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'model' => 'model-' . $id,
            'name' => '基座模型 ' . $id,
            'provider' => 'DeepSeek',
            'context_length' => 131072,
            'max_output' => 8192,
            'supports_tools' => 1,
            'supports_vision' => 0,
        ], $overrides);
    }

    public function test_sync_base_adds_missing_models(): void
    {
        $service = new ModelService($this->mockBridge(true, [
            $this->catalogItem(11),
            $this->catalogItem(12, ['supports_tools' => 0, 'supports_vision' => 1]),
        ]));

        $stats = $service->syncBaseModels();

        $this->assertSame(2, $stats['added']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['removed']);
        $this->assertSame(2, ModelConfig::where('source', ModelConfig::SOURCE_AIBASE)->count());

        // 首个同步模型自动设为默认，避免同步后无可用的默认模型
        $this->assertSame(1, (int) ModelConfig::where('base_model_id', 11)->first()->is_default);

        $vision = ModelConfig::where('base_model_id', 12)->first();
        $this->assertSame(1, (int) $vision->supports_vision);
        $this->assertSame(0, (int) $vision->supports_tools);
    }

    public function test_sync_base_is_idempotent_and_updates_changed_fields(): void
    {
        $catalog = [$this->catalogItem(21)];
        $service = new ModelService($this->mockBridge(true, $catalog));
        $service->syncBaseModels();

        $second = (new ModelService($this->mockBridge(true, $catalog)))->syncBaseModels();
        $this->assertSame(['added' => 0, 'updated' => 0, 'removed' => 0], $second);

        // 基座侧改名/能力变化后，再次同步应更新
        $changed = (new ModelService($this->mockBridge(true, [
            $this->catalogItem(21, ['name' => '改名后的基座模型', 'supports_tools' => 0]),
        ])))->syncBaseModels();

        $this->assertSame(1, $changed['updated']);
        $model = ModelConfig::where('base_model_id', 21)->first();
        $this->assertSame('改名后的基座模型', $model->name);
        $this->assertSame(0, (int) $model->supports_tools);
    }

    public function test_sync_base_removes_offline_models(): void
    {
        $service = new ModelService($this->mockBridge(true, [
            $this->catalogItem(31),
            $this->catalogItem(32),
        ]));
        $service->syncBaseModels();

        $stats = (new ModelService($this->mockBridge(true, [$this->catalogItem(31)])))->syncBaseModels();

        $this->assertSame(1, $stats['removed']);
        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['base_model_id' => 32]);
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['base_model_id' => 31]);
    }

    public function test_sync_base_throws_when_base_unavailable(): void
    {
        $service = new ModelService($this->mockBridge(false, [], '未安装或未启用「AI基座」应用'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('未安装或未启用');

        $service->syncBaseModels();
    }

    public function test_sync_base_does_not_touch_local_models(): void
    {
        $local = $this->createModel(['name' => '自建模型']);

        $service = new ModelService($this->mockBridge(true, [$this->catalogItem(41)]));
        $service->syncBaseModels();

        $this->assertDatabaseHas('app_cmspro_aidev_models', ['id' => $local->id]);
        $this->assertSame(0, (int) $local->fresh()->is_default, '同步不应改动自建模型');
        $this->assertSame(1, (int) ModelConfig::where('base_model_id', 41)->first()->is_default);
    }

    public function test_list_reads_auto_sync_base_models_without_manual_sync(): void
    {
        // 管理员无需手动同步：读取列表时自动把基座语言模型同步进来
        $bridge = $this->mockBridge(true, [$this->catalogItem(51), $this->catalogItem(52)]);
        $service = new ModelService($bridge);

        $all = $service->listAll();
        $baseItems = collect($all)->where('source', ModelConfig::SOURCE_AIBASE);

        $this->assertCount(2, $baseItems, '打开列表即应带出基座模型');
        $this->assertSame(2, ModelConfig::where('source', ModelConfig::SOURCE_AIBASE)->count());
        $this->assertArrayHasKey('id', $baseItems->first(), '基座模型必须有本地 id 供对话选择');
    }

    public function test_list_skips_auto_sync_when_base_unavailable(): void
    {
        $bridge = $this->mockBridge(false, [], '未安装“AI基座”应用');
        $service = new ModelService($bridge);

        $local = $this->createModel(['name' => '自建模型']);

        $all = $service->listAll();

        $this->assertCount(1, $all, '基座不可用时列表只返回自建模型');
        $this->assertSame('自建模型', $all[0]['name']);
        $this->assertSame(0, ModelConfig::where('source', ModelConfig::SOURCE_AIBASE)->count());
    }

    public function test_base_catalog_reports_reason_when_unavailable(): void
    {
        $service = new ModelService($this->mockBridge(false, [], '未配置供应商或模型'));

        $data = $service->baseCatalog();

        $this->assertFalse($data['available']);
        $this->assertSame('未配置供应商或模型', $data['reason']);
        $this->assertSame([], $data['models']);
    }

    public function test_base_catalog_lists_models_when_available(): void
    {
        $service = new ModelService($this->mockBridge(true, [$this->catalogItem(61)]));

        $data = $service->baseCatalog();

        $this->assertTrue($data['available']);
        $this->assertSame('', $data['reason']);
        $this->assertCount(1, $data['models']);
        $this->assertSame(61, $data['models'][0]['id']);
    }
}
