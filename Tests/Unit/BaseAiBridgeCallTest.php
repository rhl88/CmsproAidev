<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Usage;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Support\BaseAiBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * AI 基座调用链测试
 *
 * 覆盖：非流式工具循环转发、流式 Fiber 实时转发、异常归一化。
 */
class BaseAiBridgeCallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_aidev_models')) {
            \Illuminate\Support\Facades\Schema::create('app_cmspro_aidev_models', function ($table) {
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

    protected function baseConfig(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'name' => '基座模型',
            'source' => ModelConfig::SOURCE_AIBASE,
            'base_model_id' => 99,
            'api_key' => null,
            'api_base' => null,
            'model' => 'deepseek-v4',
            'max_tokens' => 8192,
            'temperature' => 0.7,
            'top_p' => 1.0,
            'context_length' => 131072,
            'tool_rounds_limit' => 3,
            'rpm_limit' => 0,
            'timeout_seconds' => 120,
            'max_retries' => 2,
            'provider' => 'aibase',
            'supports_vision' => false,
            'supports_tools' => true,
        ], $overrides);
    }

    protected function bindBridge($bridge): void
    {
        $this->app->instance(BaseAiBridge::class, $bridge);
    }

    protected function invokeProtected(object $service, string $method, array $args)
    {
        $ref = new \ReflectionMethod($service, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($service, $args);
    }

    public function test_base_stream_round_forwards_deltas_in_real_time(): void
    {
        $bridge = Mockery::mock(BaseAiBridge::class);
        $bridge->shouldReceive('stream')->once()->andReturnUsing(function ($modelId, $messages, $onDelta, $options) {
            $onDelta('思考中', ['reasoning' => true]);
            $onDelta('你好', ['reasoning' => false]);

            return new AiResult(
                text: '你好',
                usage: Usage::fromArray(['total_tokens' => 120]),
                finishReason: 'tool_calls',
                meta: ['tool_calls' => [['id' => 'call_1', 'function' => ['name' => 'file_read', 'arguments' => '{}']]]]
            );
        });
        $this->bindBridge($bridge);

        $service = new AidevService();
        $generator = $this->invokeProtected($service, 'processBaseStreamRound', [
            $this->baseConfig(),
            [
                'messages' => [['role' => 'user', 'content' => '读取文件']],
                'max_tokens' => 8192,
                'temperature' => 0.7,
                'tools' => [['type' => 'function', 'function' => ['name' => 'file_read']]],
            ],
        ]);

        $events = iterator_to_array($generator, false);
        $result = $generator->getReturn();

        $this->assertCount(3, $events, '应按增量逐条下发 thinking / content / usage 事件');
        $first = json_decode(substr(trim($events[0]), 6), true);
        $second = json_decode(substr(trim($events[1]), 6), true);
        $third = json_decode(substr(trim($events[2]), 6), true);

        $this->assertSame('thinking', $first['type']);
        $this->assertSame('思考中', $first['content']);
        $this->assertSame('content', $second['type']);
        $this->assertSame('你好', $second['content']);
        $this->assertSame('usage', $third['type']);
        $this->assertSame(120, $third['tokens']);

        $this->assertSame('tool_calls', $result['finish_reason']);
        $this->assertSame('你好', $result['full_content']);
        $this->assertSame('思考中', $result['full_thinking']);
        $this->assertCount(1, $result['accumulated_tool_calls']);
        $this->assertSame('call_1', $result['accumulated_tool_calls'][0]['id']);
        $this->assertNull($result['error_event']);
    }

    public function test_base_stream_round_reports_friendly_error(): void
    {
        $bridge = Mockery::mock(BaseAiBridge::class);
        $bridge->shouldReceive('stream')->once()->andThrow(
            new AiException('上游限流', AiException::TYPE_RATE_LIMIT, 429)
        );
        $this->bindBridge($bridge);

        $service = new AidevService();
        $generator = $this->invokeProtected($service, 'processBaseStreamRound', [
            $this->baseConfig(),
            ['messages' => [['role' => 'user', 'content' => 'hi']], 'max_tokens' => 100],
        ]);

        $events = iterator_to_array($generator, false);
        $result = $generator->getReturn();

        // 异常在回调开始前抛出，不会产生增量事件
        $this->assertCount(0, $events);
        $this->assertNotNull($result['error_event']);
        $this->assertInstanceOf(AiException::class, $result['exception']);

        $payload = json_decode(substr(trim($result['error_event']), 6), true);
        $this->assertSame('error', $payload['type']);
        $this->assertStringContainsString('限流', $payload['message']);
    }

    public function test_chat_via_base_uses_base_tool_loop(): void
    {
        $bridge = Mockery::mock(BaseAiBridge::class);
        $bridge->shouldReceive('tools')->once()->andReturnUsing(function ($modelId, $messages, $tools, $executor, $options) {
            // 模拟基座调用本应用工具执行器
            $output = $executor('file_read', ['path' => 'app/Apps/demo.php']);
            $this->assertIsString($output);

            return new AiResult(
                text: '已读取文件',
                usage: Usage::fromArray(['total_tokens' => 30]),
                finishReason: 'stop',
                meta: ['reasoning' => '先读文件']
            );
        });
        $this->bindBridge($bridge);

        $service = new AidevService();
        $result = $this->invokeProtected($service, 'chatViaBase', [
            $this->baseConfig(),
            [['role' => 'user', 'content' => '读文件']],
            0,
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('已读取文件', $result['content']);
        $this->assertSame('先读文件', $result['thinking']);
        $this->assertSame(30, $result['usage']['total_tokens']);
    }

    public function test_chat_lite_via_base_returns_content(): void
    {
        $bridge = Mockery::mock(BaseAiBridge::class);
        $bridge->shouldReceive('chat')->once()->andReturn(new AiResult(text: '要点一'));
        $this->bindBridge($bridge);

        // 直接走基座分支需要 loadModelConfig 命中默认模型
        ModelConfig::create([
            'name' => '基座模型',
            'source' => ModelConfig::SOURCE_AIBASE,
            'base_model_id' => 99,
            'provider' => 'aibase',
            'model' => 'deepseek-v4',
            'max_tokens' => 8192,
            'temperature' => 0.7,
            'is_default' => 1,
            'status' => 1,
        ]);

        $result = (new AidevService())->chatLite([['role' => 'user', 'content' => '总结']]);

        $this->assertTrue($result['success']);
        $this->assertSame('要点一', $result['content']);
    }
}
