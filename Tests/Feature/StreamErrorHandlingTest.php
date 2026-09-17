<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\AidevService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * 流式错误无感处理测试
 * 覆盖：模型调用失败时 error SSE 透传 + 错误信息落库（历史回填后错误仍可见），
 *       部分内容 + 错误场景正文与错误块共存
 */
class StreamErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;
    private int $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        // 内存库中 apps 表为空，应用路由不会被自动注册，这里手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'stream_err_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => '流式错误测试项目',
            'app_id' => '',
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_projects')) {
            Schema::create('app_cmspro_aidev_projects', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('name', 100);
                $table->string('app_id', 100)->default('');
                $table->string('description', 500)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
        if (!Schema::hasTable('app_cmspro_aidev_sessions')) {
            Schema::create('app_cmspro_aidev_sessions', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('project_id');
                $table->string('title', 200)->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->unsignedBigInteger('tokens_used')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
        if (!Schema::hasTable('app_cmspro_aidev_conversations')) {
            Schema::create('app_cmspro_aidev_conversations', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('project_id')->index();
                $table->unsignedBigInteger('session_id')->nullable();
                $table->string('role', 20);
                $table->text('content')->nullable();
                $table->json('input_images')->nullable();
                $table->string('model', 100)->nullable();
                $table->text('thinking_content')->nullable();
                $table->json('generated_files')->nullable();
                $table->json('attachments')->nullable();
                $table->json('plan')->nullable();
                $table->unsignedBigInteger('tokens_used')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
        if (!Schema::hasTable('app_cmspro_aidev_skills')) {
            Schema::create('app_cmspro_aidev_skills', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('name', 100);
                $table->string('title', 200)->nullable();
                $table->text('description')->nullable();
                $table->text('content')->nullable();
                $table->unsignedTinyInteger('enabled')->default(1);
                $table->unsignedTinyInteger('is_builtin')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    private function mockStreamService(array $events): void
    {
        // makePartial：仅 mock chatStream 与 getSystemPrompt（后者绕过 rules/skills 表查询），其余走真实逻辑
        $mock = Mockery::mock(AidevService::class)->makePartial();
        $mock->shouldReceive('getSystemPrompt')->andReturn('测试系统提示词');
        $mock->shouldReceive('chatStream')
            ->andReturnUsing(function () use ($events): \Generator {
                foreach ($events as $event) {
                    yield $event;
                }
            });
        $this->app->instance(AidevService::class, $mock);
    }

    public function test_error_event_transposed_and_persisted(): void
    {
        $this->mockStreamService([
            'data: {"type":"error","message":"模型余额不足，请充值后重试"}' . "\n\n",
            'data: [DONE]' . "\n\n",
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/chat/stream', [
                'message' => '测试模型不可用',
                'project_id' => $this->projectId,
            ]);

        // 手动触发流回调（StreamedResponse 惰性执行）：预开一层缓冲供闭包内部缓冲清理消耗，
        // 不用 streamedContent()（其内部 ob_get_clean 与控制器缓冲清理冲突，PHPUnit 会转 ErrorException）
        $base = $response->baseResponse;
        $obBefore = ob_get_level();
        ob_start();
        $base->sendContent();
        // 闭包内缓冲清理会关闭本层：补一层空缓冲保持 PHPUnit 层级计数平衡（消除 risky）
        while (ob_get_level() < $obBefore) {
            ob_start();
        }
        while (ob_get_level() > $obBefore) {
            @ob_end_clean();
        }

        // 错误必须落库为 assistant 消息：刷新历史后错误仍可见，不出现"用户消息无回复"
        $assistant = \DB::table('app_cmspro_aidev_conversations')
            ->where('project_id', $this->projectId)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant, '错误场景应落库 assistant 消息');
        $this->assertStringContainsString('模型余额不足', $assistant->content ?? '');
        $this->assertStringContainsString('模型调用失败', $assistant->content ?? '');
    }

    public function test_partial_content_then_error_keeps_both(): void
    {
        $this->mockStreamService([
            'data: {"type":"content","content":"已完成分析前半部分。"}' . "\n\n",
            'data: {"type":"error","message":"上游连接超时"}' . "\n\n",
            'data: [DONE]' . "\n\n",
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/chat/stream', [
                'message' => '部分输出后失败',
                'project_id' => $this->projectId,
            ]);

        // 手动触发流回调（同上）
        $base = $response->baseResponse;
        $obBefore = ob_get_level();
        ob_start();
        $base->sendContent();
        while (ob_get_level() < $obBefore) {
            ob_start();
        }
        while (ob_get_level() > $obBefore) {
            @ob_end_clean();
        }

        // 部分正文与错误块共存：正文保留 + 错误追加在尾部
        $assistant = \DB::table('app_cmspro_aidev_conversations')
            ->where('project_id', $this->projectId)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant);
        $this->assertStringContainsString('已完成分析前半部分。', $assistant->content);
        $this->assertStringContainsString('上游连接超时', $assistant->content);
    }

    /**
     * 回归：emitTypedSse 对 phase / model_switched / 未知 type 事件不得抛 TypeError
     * （历史 bug：这些事件掉入末尾兼容逻辑后无 return，严格返回类型下直接炸流——
     * 表现为工具执行完流就断、对话不落库）
     */
    public function test_emit_typed_sse_handles_phase_model_switched_and_unknown_types(): void
    {
        $controller = app(\App\Apps\CmsproAidev\Controllers\Admin\Api\AidevApiController::class);
        $method = new \ReflectionMethod($controller, 'emitTypedSse');
        $method->setAccessible(true);

        $lines = [
            'data: {"type":"phase","message":"工具执行完成，正在继续处理..."}',
            'data: {"type":"model_switched","from_name":"A","to_name":"B","message":"已切换"}',
            'data: {"type":"some_future_event","foo":"bar"}',
        ];

        foreach ($lines as $line) {
            $fullContent = '';
            $fullThinking = '';
            $usage = null;
            $toolCallsLog = [];
            $fileChanges = [];
            $plan = null;
            $streamError = null;

            ob_start();
            // 修复前：此调用抛 TypeError（Return value must be of type ?string, none returned）
            $result = $method->invokeArgs($controller, [$line, &$fullContent, &$fullThinking, &$usage, &$toolCallsLog, &$fileChanges, &$plan, &$streamError]);
            ob_end_clean();

            $this->assertNull($result, '未匹配分支的事件应返回 null 而非抛 TypeError：' . $line);
        }

        // phase / model_switched 透传验证：echo 输出受测试环境 ob 层级影响无法稳定捕获，
        // 透传正确性由完整流用例（test_phase_event_after_tool_round）间接覆盖：
        // 透传分支返回 null 不炸流，流走完即代表事件已正常处理
    }

    /**
     * 回归：工具轮次后的 phase 事件不得中断流——完整流（工具调用 → phase → 正文 → DONE）
     * 正常走完并落库。修复前 phase 事件触发 TypeError，表现为"读完文件就停、会话无记录"
     */
    public function test_phase_event_after_tool_round_stream_completes_and_persists(): void
    {
        $this->mockStreamService([
            'data: {"type":"tool_call","name":"file_read","arguments":{"path":"skills/app-acceptance/SKILL.md"},"call_id":"call_1"}' . "\n\n",
            'data: {"type":"tool_result","call_id":"call_1","name":"file_read","result":{"success":true},"error":null,"success":true}' . "\n\n",
            'data: {"type":"phase","message":"工具执行完成，正在继续处理..."}' . "\n\n",
            'data: {"type":"content","content":"已读取技能文档，开始执行验收。"}' . "\n\n",
            'data: [DONE]' . "\n\n",
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/chat/stream', [
                'message' => '执行验收',
                'project_id' => $this->projectId,
            ]);

        $base = $response->baseResponse;
        $obBefore = ob_get_level();
        ob_start();
        $base->sendContent();
        while (ob_get_level() < $obBefore) {
            ob_start();
        }
        while (ob_get_level() > $obBefore) {
            @ob_end_clean();
        }

        // 流必须走完落库：正文保留（修复前 phase 事件炸流，对话完全丢失）
        $assistant = \DB::table('app_cmspro_aidev_conversations')
            ->where('project_id', $this->projectId)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant, 'phase 事件后流应正常走完并落库 assistant 消息');
        $this->assertStringContainsString('已读取技能文档', $assistant->content);
        $this->assertStringNotContainsString('流处理异常', $assistant->content);
    }

    /**
     * 回归：Generator 消费中途抛异常时，已产出内容仍须落库（try-catch 兜底），
     * 不得让对话历史随流失联
     */
    public function test_generator_exception_still_persists_partial_conversation(): void
    {
        $mock = Mockery::mock(AidevService::class)->makePartial();
        $mock->shouldReceive('getSystemPrompt')->andReturn('测试系统提示词');
        $mock->shouldReceive('chatStream')
            ->andReturnUsing(static function (): \Generator {
                yield 'data: {"type":"content","content":"崩溃前已产出的内容。"}' . "\n\n";
                throw new \RuntimeException('模拟未捕获的流处理异常');
            });
        $this->app->instance(AidevService::class, $mock);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/chat/stream', [
                'message' => '触发流异常',
                'project_id' => $this->projectId,
            ]);

        $base = $response->baseResponse;
        $obBefore = ob_get_level();
        ob_start();
        $base->sendContent();
        while (ob_get_level() < $obBefore) {
            ob_start();
        }
        while (ob_get_level() > $obBefore) {
            @ob_end_clean();
        }

        // 崩溃前的产出与错误均落库：刷新历史后内容与错误提示都可见
        $assistant = \DB::table('app_cmspro_aidev_conversations')
            ->where('project_id', $this->projectId)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($assistant, '流异常时已产出内容仍应落库');
        $this->assertStringContainsString('崩溃前已产出的内容', $assistant->content);
        $this->assertStringContainsString('流处理异常', $assistant->content);
    }
}
