<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\AidevService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * 重新生成流式化测试
 * 覆盖：regenerate 接口返回 SSE 流式响应（与 chat/stream 同体验），
 *       原回复及关联数据（工具日志/文件变更）清理、用户消息不重复落库、非 AI 消息拒绝
 */
class RegenerateStreamTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;
    private int $projectId;
    private int $sessionId;
    private int $userMessageId;
    private int $assistantMessageId;

    protected function setUp(): void
    {
        parent::setUp();
        // 内存库中 apps 表为空，应用路由不会被自动注册，这里手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'regen_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => '重新生成测试项目',
            'app_id' => '',
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->sessionId = (int) \DB::table('app_cmspro_aidev_sessions')->insertGetId([
            'project_id' => $this->projectId,
            'title' => '重新生成测试会话',
            'model_id' => null,
            'agent_id' => null,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->userMessageId = (int) \DB::table('app_cmspro_aidev_conversations')->insertGetId([
            'project_id' => $this->projectId,
            'session_id' => $this->sessionId,
            'role' => 'user',
            'content' => '请介绍项目结构',
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->assistantMessageId = (int) \DB::table('app_cmspro_aidev_conversations')->insertGetId([
            'project_id' => $this->projectId,
            'session_id' => $this->sessionId,
            'role' => 'assistant',
            'content' => '旧版回复内容',
            'create_time' => now(),
            'update_time' => now(),
        ]);

        // 原回复的关联数据：regenerate 后应一并清理（避免历史回填幽灵活动流）
        \DB::table('app_cmspro_aidev_tool_logs')->insert([
            'session_id' => $this->sessionId,
            'conversation_id' => $this->assistantMessageId,
            'call_id' => 'call_test_1',
            'name' => 'file_read',
            'arguments' => json_encode(['path' => 'test.php']),
            'result' => null,
            'success' => 1,
            'error' => null,
            'status' => 'done',
            'create_time' => now(),
            'update_time' => now(),
        ]);
        \DB::table('app_cmspro_aidev_file_changes')->insert([
            'project_id' => $this->projectId,
            'conversation_id' => $this->assistantMessageId,
            'file_path' => 'app/Apps/Demo/test.php',
            'action' => 'create',
            'backup_path' => null,
            'undo_backup_path' => null,
            'lines_added' => 10,
            'lines_deleted' => 0,
            'status' => 'pending',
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
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->unsignedBigInteger('agent_id')->nullable();
                $table->text('summary')->nullable();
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
                $table->json('attachments')->nullable();
                $table->string('model', 100)->nullable();
                $table->text('thinking_content')->nullable();
                $table->json('generated_files')->nullable();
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
        if (!Schema::hasTable('app_cmspro_aidev_tool_logs')) {
            Schema::create('app_cmspro_aidev_tool_logs', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('session_id')->nullable();
                $table->unsignedBigInteger('conversation_id')->nullable();
                $table->string('call_id', 100)->nullable();
                $table->string('name', 100);
                $table->json('arguments')->nullable();
                $table->json('result')->nullable();
                $table->boolean('success')->default(true);
                $table->text('error')->nullable();
                $table->string('status', 30)->default('done');
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
        if (!Schema::hasTable('app_cmspro_aidev_file_changes')) {
            Schema::create('app_cmspro_aidev_file_changes', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('conversation_id')->nullable();
                $table->string('file_path', 500);
                $table->string('action', 20);
                $table->string('backup_path', 500)->nullable();
                $table->string('undo_backup_path', 500)->nullable();
                $table->unsignedInteger('lines_added')->default(0);
                $table->unsignedInteger('lines_deleted')->default(0);
                $table->string('status', 20)->default('pending');
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 手动触发流回调（StreamedResponse 惰性执行）：预开一层缓冲供闭包内部缓冲清理消耗
     */
    private function consumeStream($response): void
    {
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
    }

    private function mockStreamService(array $events): void
    {
        // makePartial：仅 mock chatStream 与 getSystemPrompt（后者绕过 rules/skills 表查询），其余走真实逻辑
        $mock = Mockery::mock(AidevService::class)->makePartial();
        $mock->shouldReceive('setActiveAgent')->andReturnUsing(function () {});
        $mock->shouldReceive('getSystemPrompt')->andReturn('测试系统提示词');
        $mock->shouldReceive('chatStream')
            ->andReturnUsing(function () use ($events): \Generator {
                foreach ($events as $event) {
                    yield $event;
                }
            });
        $this->app->instance(AidevService::class, $mock);
    }

    public function test_regenerate_streams_sse_and_replaces_reply(): void
    {
        $this->mockStreamService([
            'data: {"type":"content","content":"这是重新生成的新回复。"}' . "\n\n",
            'data: {"type":"usage","tokens":120}' . "\n\n",
            'data: [DONE]' . "\n\n",
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson("/api/admin/cmspro/aidev/conversations/{$this->assistantMessageId}/regenerate", []);

        // 响应为 SSE 流式（与 chat/stream 同构，前端可逐字渲染）
        $this->assertSame(200, $response->baseResponse->getStatusCode());
        $contentType = $response->baseResponse->headers->get('Content-Type');
        $this->assertStringContainsString('text/event-stream', $contentType);

        $this->consumeStream($response);

        // 原 AI 回复已删除，新回复已落库
        $this->assertDatabaseMissing('app_cmspro_aidev_conversations', [
            'id' => $this->assistantMessageId,
        ]);
        $newReply = \DB::table('app_cmspro_aidev_conversations')
            ->where('session_id', $this->sessionId)
            ->where('role', 'assistant')
            ->first();
        $this->assertNotNull($newReply, '新 AI 回复应落库');
        $this->assertStringContainsString('这是重新生成的新回复。', $newReply->content);

        // 用户消息不重复落库（regenerate 场景仅落库 AI 回复）
        $userCount = \DB::table('app_cmspro_aidev_conversations')
            ->where('session_id', $this->sessionId)
            ->where('role', 'user')
            ->count();
        $this->assertSame(1, $userCount, '用户消息不应重复落库');

        // 原回复关联的工具日志/文件变更一并清理
        $this->assertSame(0, \DB::table('app_cmspro_aidev_tool_logs')
            ->where('conversation_id', $this->assistantMessageId)->count());
        $this->assertSame(0, \DB::table('app_cmspro_aidev_file_changes')
            ->where('conversation_id', $this->assistantMessageId)->count());
    }

    public function test_regenerate_rejects_non_assistant_message(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson("/api/admin/cmspro/aidev/conversations/{$this->userMessageId}/regenerate", []);

        // ApiResponse 统一错误格式：HTTP 200 + body.code=400
        $response->assertOk();
        $this->assertSame(400, $response->json('code'));
        $this->assertDatabaseHas('app_cmspro_aidev_conversations', [
            'id' => $this->userMessageId,
            'role' => 'user',
        ]);
    }

    public function test_regenerate_rejects_missing_message(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/conversations/99999/regenerate', []);

        // ApiResponse 统一错误格式：HTTP 200 + body.code=400
        $response->assertOk();
        $this->assertSame(400, $response->json('code'));
    }
}