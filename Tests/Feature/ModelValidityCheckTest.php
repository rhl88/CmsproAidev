<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Services\ModelService;
use App\Apps\CmsproAidev\ServiceProvider;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 内置模型上游有效性在线比对测试
 *
 * 覆盖场景：上游下线标记失效、上游恢复、上游不可达/空清单时降级不误标、
 * 刷新模型接口返回有效性统计、模型列表输出 is_valid。
 */
class ModelValidityCheckTest extends TestCase
{
    use RefreshDatabase;

    /** 测试用上游地址（不属于真实渠道，避免与内置清单混淆） */
    protected string $apiBase = 'https://fake-upstream.test/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(ServiceProvider::class);
        $this->createTables();
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            Schema::create('app_cmspro_aidev_models', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('provider')->default('openai');
                $table->string('api_base')->nullable();
                $table->text('api_key')->nullable();
                $table->string('model');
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

        if (!Schema::hasTable('app_cmspro_aidev_model_usages')) {
            Schema::create('app_cmspro_aidev_model_usages', function ($table) {
                $table->id();
                $table->string('channel', 20);
                $table->string('period_type', 10);
                $table->string('period_key', 20);
                $table->unsignedInteger('request_count')->default(0);
                $table->unsignedBigInteger('token_count')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 写入一条内置模型记录
     */
    protected function seedBuiltin(string $modelId, int $isValid = 1): ModelConfig
    {
        return ModelConfig::create([
            'name' => $modelId,
            'provider' => 'custom',
            'model' => $modelId,
            'api_base' => $this->apiBase,
            'is_builtin' => 1,
            'channel' => 'kilo',
            'status' => 1,
            'is_valid' => $isValid,
        ]);
    }

    /**
     * 伪造上游 /models 响应
     */
    protected function fakeUpstream(array $ids): void
    {
        Http::fake([
            $this->apiBase . '/models' => Http::response(['data' => array_map(fn ($id) => ['id' => $id], $ids)]),
        ]);
    }

    /**
     * 创建后台管理员（接口鉴权用）
     */
    protected function makeAdmin(): AdminUser
    {
        return AdminUser::create([
            'username' => 'validity_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);
    }

    public function test_marks_builtin_model_invalid_when_upstream_dropped_it(): void
    {
        $online = $this->seedBuiltin('online-model');
        $dropped = $this->seedBuiltin('dropped-model');

        $this->fakeUpstream(['online-model']);
        $result = (new ModelService())->checkBuiltinValidity();

        $this->assertTrue($result['checked']);
        $this->assertSame(1, $result['invalid']);
        $this->assertSame(0, $result['restored']);
        $this->assertSame(0, (int) ModelConfig::find($dropped->id)->is_valid);
        $this->assertSame(1, (int) ModelConfig::find($online->id)->is_valid);
        $this->assertNotNull(ModelConfig::find($dropped->id)->last_check_time);
    }

    public function test_restores_builtin_model_when_upstream_relists_it(): void
    {
        $model = $this->seedBuiltin('back-online-model', 0);

        $this->fakeUpstream(['back-online-model']);
        $result = (new ModelService())->checkBuiltinValidity();

        $this->assertTrue($result['checked']);
        $this->assertSame(1, $result['restored']);
        $this->assertSame(0, $result['invalid']);
        $this->assertSame(1, (int) ModelConfig::find($model->id)->is_valid);
    }

    public function test_upstream_error_response_keeps_original_validity(): void
    {
        $model = $this->seedBuiltin('any-model');

        Http::fake([$this->apiBase . '/models' => Http::response('server error', 500)]);
        $result = (new ModelService())->checkBuiltinValidity();

        $this->assertFalse($result['checked']);
        $this->assertSame(0, $result['invalid']);
        $this->assertContains($this->apiBase, $result['failed']);
        $this->assertSame(1, (int) ModelConfig::find($model->id)->is_valid);
        $this->assertNull(ModelConfig::find($model->id)->last_check_time);
    }

    public function test_network_exception_keeps_original_validity(): void
    {
        $model = $this->seedBuiltin('any-model');

        Http::fake(function () {
            throw new ConnectionException('上游连接超时');
        });
        $result = (new ModelService())->checkBuiltinValidity();

        $this->assertFalse($result['checked']);
        $this->assertSame(1, (int) ModelConfig::find($model->id)->is_valid);
    }

    public function test_empty_upstream_list_is_treated_as_unavailable(): void
    {
        $model = $this->seedBuiltin('any-model');

        $this->fakeUpstream([]);
        $result = (new ModelService())->checkBuiltinValidity();

        $this->assertFalse($result['checked']);
        $this->assertSame(0, $result['invalid']);
        $this->assertSame(1, (int) ModelConfig::find($model->id)->is_valid);
    }

    public function test_sync_builtin_api_reports_validity_stats(): void
    {
        $service = new ModelService();
        $ids = array_column($service->builtinModels(), 'model');
        $dropped = $ids[0];
        array_shift($ids);

        $payload = ['data' => array_map(fn ($id) => ['id' => $id], $ids)];
        Http::fake([
            'https://api.kilo.ai/api/gateway/models' => Http::response($payload),
            'https://opencode.ai/zen/v1/models' => Http::response($payload),
        ]);

        $res = $this->actingAs($this->makeAdmin(), 'admin')
            ->postJson('/api/admin/cmspro/aidev/models/sync-builtin');

        $res->assertStatus(200)->assertJsonPath('code', 0);
        $this->assertSame(1, $res->json('data.invalid'));
        $this->assertTrue($res->json('data.checked'));
        $this->assertSame(0, (int) ModelConfig::where('model', $dropped)->value('is_valid'));
    }

    public function test_model_list_exposes_is_valid(): void
    {
        $this->seedBuiltin('offline-model', 0);

        $list = (new ModelService())->listAll();

        $this->assertCount(1, $list);
        $this->assertSame(0, $list[0]['is_valid']);
    }
}
