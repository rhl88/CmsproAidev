<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\ModelUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BuiltinModelUsageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createTables();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        parent::tearDown();
    }

    protected function createTables(): void
    {
        // models 表（仅包含本需求相关字段）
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
                $table->unsignedTinyInteger('supports_vision')->default(0);
                $table->unsignedTinyInteger('supports_tools')->default(1);
                $table->unsignedTinyInteger('is_default')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedTinyInteger('is_builtin')->default(0);
                $table->string('channel', 20)->nullable();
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

    protected function dropTables(): void
    {
        Schema::dropIfExists('app_cmspro_aidev_model_usages');
        Schema::dropIfExists('app_cmspro_aidev_models');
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

    public function test_record_usage_increments_hour_and_day_periods(): void
    {
        ModelUsage::recordUsage('kilo', 100);
        ModelUsage::recordUsage('kilo', 200);

        $usage = ModelUsage::channelUsage('kilo', ['hour_limit' => 200, 'day_limit' => 0]);

        $this->assertSame(2, $usage['hour_requests']);
        $this->assertSame(2, $usage['day_requests']);
        $this->assertSame(300, $usage['day_tokens']);
        $this->assertSame(200, $usage['hour_limit']);
    }

    public function test_channel_usage_respects_limits_configuration(): void
    {
        // kilo：按小时限流
        ModelUsage::recordUsage('kilo');
        $kilo = ModelUsage::channelUsage('kilo', ['hour_limit' => 200, 'day_limit' => 0]);
        $this->assertSame(200, $kilo['hour_limit']);
        $this->assertSame(0, $kilo['day_limit']);

        // zen：按 UTC 天限流
        ModelUsage::recordUsage('zen');
        $zen = ModelUsage::channelUsage('zen', ['hour_limit' => 0, 'day_limit' => 100]);
        $this->assertSame(0, $zen['hour_limit']);
        $this->assertSame(100, $zen['day_limit']);
        $this->assertSame(1, $zen['day_requests']);
    }

    public function test_record_usage_ignores_empty_channel(): void
    {
        ModelUsage::recordUsage('');

        $this->assertSame(0, DB::table('app_cmspro_aidev_model_usages')->count());
    }

    public function test_builtin_model_flagged_and_channel_limits(): void
    {
        $model = $this->createModel(['is_builtin' => 1, 'channel' => 'kilo']);

        $this->assertTrue($model->isBuiltin());

        $limits = $model->channelLimits();
        $this->assertNotNull($limits);
        $this->assertSame(200, $limits['hour_limit']);
        $this->assertSame('Kilo', $limits['name']);
    }

    public function test_non_builtin_model_has_no_channel(): void
    {
        $model = $this->createModel();

        $this->assertFalse($model->isBuiltin());
        $this->assertNull($model->channelLimits());
    }

    public function test_zen_channel_day_limit_configured(): void
    {
        $limits = ModelConfig::CHANNELS['zen'] ?? null;

        $this->assertNotNull($limits);
        $this->assertSame(0, $limits['hour_limit']);
        $this->assertSame(100, $limits['day_limit']);
        $this->assertSame('https://opencode.ai/zen/v1', $limits['api_base']);
    }

    public function test_kilo_channel_hour_limit_configured(): void
    {
        $limits = ModelConfig::CHANNELS['kilo'] ?? null;

        $this->assertNotNull($limits);
        $this->assertSame(200, $limits['hour_limit']);
        $this->assertSame(0, $limits['day_limit']);
        $this->assertSame('https://api.kilo.ai/api/gateway', $limits['api_base']);
    }

    /**
     * 安装种子数据验证：Install.php 内嵌静态种子（快照自开发环境），
     * 与 ModelService::builtinModels()（同步端点清单）双数据源一致性保障
     */
    public function test_install_seeds_builtin_models(): void
    {
        $installPath = base_path('app/Apps/CmsproAidev/Install.php');
        $this->assertFileExists($installPath);

        $content = file_get_contents($installPath);

        // 安装器内嵌种子必须包含全部内置模型（重点：曾在新环境缺失的 deepseek-v4-flash-free）
        $this->assertStringContainsString("'deepseek-v4-flash-free'", $content);
        $this->assertStringContainsString("'kilo-auto/free'", $content);
        $this->assertStringContainsString("'big-pickle'", $content);

        // 同步端点清单与安装种子保持一致（同一份数据两处定义）
        $builtins = app(\App\Apps\CmsproAidev\Services\ModelService::class)->builtinModels();
        $models = array_column($builtins, 'model');
        $this->assertContains('kilo-auto/free', $models);
        $this->assertContains('big-pickle', $models);
        $this->assertContains('deepseek-v4-flash-free', $models);

        // 渠道限流定义在 ModelConfig::CHANNELS 常量中
        $channels = \App\Apps\CmsproAidev\Models\ModelConfig::CHANNELS;
        $this->assertArrayHasKey('kilo', $channels);
        $this->assertArrayHasKey('zen', $channels);
        $this->assertSame('https://api.kilo.ai/api/gateway', $channels['kilo']['api_base']);
        $this->assertSame('https://opencode.ai/zen/v1', $channels['zen']['api_base']);
    }

    public function test_builtin_models_table_has_required_columns(): void
    {
        $installPath = base_path('app/Apps/CmsproAidev/Install.php');
        $content = file_get_contents($installPath);

        $this->assertStringContainsString("'is_builtin'", $content);
        $this->assertStringContainsString("'channel'", $content);
        $this->assertStringContainsString('app_cmspro_aidev_model_usages', $content);
    }
}
