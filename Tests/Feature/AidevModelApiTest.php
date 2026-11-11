<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Controllers\Admin\Api\ModelApiController;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\ModelUsage;
use App\Apps\CmsproAidev\Services\ModelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AidevModelApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTables();
    }

    protected function createTables(): void
    {
        // models 表
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            Schema::create('app_cmspro_aidev_models', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('name', 100);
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
                $table->unsignedTinyInteger('is_builtin')->default(0);
                $table->string('channel', 20)->nullable();
                $table->unsignedTinyInteger('is_valid')->default(1);
                $table->timestamp('last_check_time')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 渠道用量表
        if (!Schema::hasTable('app_cmspro_aidev_model_usages')) {
            Schema::create('app_cmspro_aidev_model_usages', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('channel', 20);
                $table->string('period_type', 10);
                $table->string('period_key', 20);
                $table->unsignedInteger('request_count')->default(0);
                $table->unsignedBigInteger('token_count')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->unique(['channel', 'period_type', 'period_key']);
            });
        }
    }

    protected function createModel(array $overrides = []): ModelConfig
    {
        return ModelConfig::create(array_merge([
            'name' => '测试模型',
            'provider' => 'custom',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'model' => 'test/free',
            'max_tokens' => 4000,
            'temperature' => 0.7,
            'supports_vision' => 0,
            'supports_tools' => 1,
            'is_default' => 0,
            'status' => 1,
            'is_builtin' => 0,
            'channel' => null,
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

        $service = new \ReflectionClass(\App\Apps\CmsproAidev\Services\AidevService::class);
        $method = $service->getMethod('loadAutoModelCandidates');
        $candidates = $method->invoke(new \App\Apps\CmsproAidev\Services\AidevService());

        $this->assertCount(3, $candidates, '禁用模型不进入候选');
        $this->assertSame('默认模型', $candidates[0]['name'], '默认模型必须是第一候选');
        $this->assertSame('较早启用', $candidates[1]['name']);
        $this->assertSame('较晚启用', $candidates[2]['name']);
        $this->assertArrayHasKey('id', $candidates[0], '候选配置须含 id（换模事件展示用）');
        $this->assertSame((int) $default->id, $candidates[0]['id']);
        $this->assertSame((int) $first->id, $candidates[1]['id']);
        $this->assertSame((int) $later->id, $candidates[2]['id']);
    }

    public function test_model_list_all_contains_usage_and_builtin_flag(): void
    {
        $this->createModel(['is_builtin' => 1, 'channel' => 'kilo', 'name' => 'Kilo 内置']);
        ModelUsage::recordUsage('kilo', 150);

        $service = new ModelService();
        $data = $service->listAll();

        $this->assertNotEmpty($data);
        $builtin = collect($data)->firstWhere('is_builtin', 1);
        $this->assertNotNull($builtin);
        $this->assertSame('kilo', $builtin['channel']);
        $this->assertSame(200, $builtin['usage']['hour_limit']);
        $this->assertSame(1, $builtin['usage']['hour_requests']);
        $this->assertSame(150, $builtin['usage']['day_tokens']);
        $this->assertFalse($builtin['has_api_key']);
    }

    public function test_builtin_model_cannot_be_updated(): void
    {
        $model = $this->createModel(['is_builtin' => 1, 'channel' => 'kilo']);

        $controller = new ModelApiController(new ModelService());
        $request = Request::create('/models/' . $model->id, 'PUT', [
            'name' => '改名',
            'status' => 0,
        ]);
        $response = $controller->update($request, $model->id);

        $this->assertSame(400, $response['code']);
        $this->assertSame('系统内置模型不可编辑', $response['message']);
        $this->assertSame('测试模型', $model->fresh()->name);
    }

    public function test_builtin_model_cannot_be_deleted(): void
    {
        $model = $this->createModel(['is_builtin' => 1, 'channel' => 'zen']);

        $controller = new ModelApiController(new ModelService());
        $response = $controller->destroy($model->id);

        $this->assertSame(400, $response['code']);
        $this->assertSame('系统内置模型不可删除', $response['message']);
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['id' => $model->id]);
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

        // 更新时修改各新字段，验证链路完整保存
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

        // 列表接口应回显这些字段（前端表格/编辑回填依赖）
        $all = (new ModelService())->listAll();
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

    public function test_builtin_model_can_be_set_as_default(): void
    {
        $model = $this->createModel(['is_builtin' => 1, 'channel' => 'kilo']);

        $controller = new ModelApiController(new ModelService());
        $response = $controller->setDefault($model->id);

        $this->assertSame(0, $response['code']);
        $this->assertSame(1, (int) $model->fresh()->is_default);
    }

    // ---- 内置模型差异化同步测试 ----

    public function test_sync_builtin_adds_missing_models(): void
    {
        $service = new ModelService();
        $stats = $service->syncBuiltinModels();

        // 首次同步：全部为新增
        $this->assertGreaterThan(0, $stats['added']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['removed']);

        // 数据库应包含清单中的模型
        $builtinCount = ModelConfig::where('is_builtin', 1)->count();
        $this->assertSame(count($service->builtinModels()), $builtinCount);
    }

    public function test_sync_builtin_is_idempotent(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 再次同步：无变化
        $stats = $service->syncBuiltinModels();
        $this->assertSame(0, $stats['added']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['removed']);
    }

    public function test_sync_builtin_updates_changed_fields(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 修改一个内置模型的名称，同步后应恢复
        $first = ModelConfig::where('is_builtin', 1)->first();
        $first->name = '被篡改的名称';
        $first->save();

        $stats = $service->syncBuiltinModels();
        $this->assertSame(1, $stats['updated']);

        $fresh = $first->fresh();
        $this->assertNotSame('被篡改的名称', $fresh->name);
    }

    public function test_sync_builtin_removes_obsolete_models(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 插入一个清单中不存在的内置模型（模拟已下线）
        $this->createModel([
            'is_builtin' => 1,
            'channel' => 'kilo',
            'model' => 'obsolete/free',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'name' => '已下线模型',
        ]);

        $stats = $service->syncBuiltinModels();
        $this->assertSame(1, $stats['removed']);
        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['model' => 'obsolete/free']);
    }

    public function test_sync_builtin_keeps_default_obsolete_model(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 已下线但被设为默认的内置模型不应被删除
        $this->createModel([
            'is_builtin' => 1,
            'channel' => 'kilo',
            'model' => 'obsolete-default/free',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'name' => '已下线默认模型',
            'is_default' => 1,
        ]);

        $stats = $service->syncBuiltinModels();
        $this->assertSame(0, $stats['removed']);
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['model' => 'obsolete-default/free']);
    }

    public function test_sync_builtin_api_endpoint(): void
    {
        $controller = new ModelApiController(new ModelService());
        $response = $controller->syncBuiltin();

        $this->assertSame(0, $response['code']);
        $this->assertArrayHasKey('added', $response['data']);
        $this->assertArrayHasKey('updated', $response['data']);
        $this->assertArrayHasKey('removed', $response['data']);
    }

    // ---- 内置模型自愈测试（新环境安装少导入场景） ----

    public function test_ensure_builtin_models_repairs_missing(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 模拟新环境安装时少导入最后一个内置模型（deepseek-v4-flash-free）
        ModelConfig::where('is_builtin', 1)
            ->where('model', 'deepseek-v4-flash-free')
            ->delete();
        $this->assertSame(
            count($service->builtinModels()) - 1,
            ModelConfig::where('is_builtin', 1)->count()
        );

        // 自愈：检测到缺失并补齐
        $stats = $service->ensureBuiltinModels();
        $this->assertNotNull($stats);
        $this->assertSame(1, $stats['added']);
        $this->assertSame(
            count($service->builtinModels()),
            ModelConfig::where('is_builtin', 1)->count()
        );
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['model' => 'deepseek-v4-flash-free']);
    }

    public function test_ensure_builtin_models_noop_when_complete(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 清单完整时不应触发同步
        $this->assertNull($service->ensureBuiltinModels());
    }

    public function test_ensure_builtin_models_returns_null_when_table_missing(): void
    {
        Schema::drop('app_cmspro_aidev_models');

        // 表未就绪时静默跳过，不抛异常
        $this->assertNull((new ModelService())->ensureBuiltinModels());
    }

    public function test_list_all_endpoint_auto_heals_missing_builtin(): void
    {
        $service = new ModelService();
        $service->syncBuiltinModels();

        // 模拟新环境安装后缺 1 个内置模型
        ModelConfig::where('is_builtin', 1)
            ->where('model', 'deepseek-v4-flash-free')
            ->delete();

        // 管理页列表接口加载时自动补齐
        $controller = new ModelApiController(new ModelService());
        $response = $controller->listAll();

        $this->assertSame(0, $response['code']);
        $this->assertSame(
            count($service->builtinModels()),
            ModelConfig::where('is_builtin', 1)->count()
        );
    }
}
