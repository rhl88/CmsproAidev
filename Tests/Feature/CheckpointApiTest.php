<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\CheckpointService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 会话级检查点测试（v2.11.0）
 * 覆盖：检查点快照幂等创建、还原语义（保留锚点前对话/删除其后消息与关联记录/文件回滚/
 *       失效检查点清理）、非 AI 消息锚点拒绝、还原 API
 */
class CheckpointApiTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private int $projectId;

    private int $sessionId;

    /** 测试文件相对路径（相对 base_path，测试后清理） */
    private string $testFileRel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'ckpt_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => '检查点测试项目',
            'app_id' => '',
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->sessionId = (int) \DB::table('app_cmspro_aidev_sessions')->insertGetId([
            'project_id' => $this->projectId,
            'title' => '检查点测试会话',
            'model_id' => null,
            'agent_id' => null,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->testFileRel = 'storage/aidev_backups/ckpt_test_' . uniqid() . '/demo.php';
    }

    protected function tearDown(): void
    {
        // 清理测试文件目录
        $dir = dirname(base_path($this->testFileRel));
        if (is_dir($dir)) {
            @rmdir($dir);
        }
        parent::tearDown();
    }

    public function test_create_checkpoint_is_idempotent(): void
    {
        $msgId = $this->insertConversation('assistant', '回复内容');

        $service = app(CheckpointService::class);
        $cp1 = $service->createCheckpoint($this->sessionId, $msgId, [['path' => 'a.php', 'action' => 'create']]);
        $cp2 = $service->createCheckpoint($this->sessionId, $msgId);

        // 同一消息只保留一条检查点
        $this->assertSame($cp1->id, $cp2->id);
        $this->assertSame(1, \DB::table('app_cmspro_aidev_checkpoints')
            ->where('conversation_id', $msgId)->count());
        // 快照记录文件清单
        $this->assertSame([['path' => 'a.php', 'action' => 'create']], $cp1->files_json);
    }

    public function test_restore_keeps_anchor_and_removes_later_messages(): void
    {
        $userMsg = $this->insertConversation('user', '问题1');
        $anchorMsg = $this->insertConversation('assistant', '回答1');
        $laterUser = $this->insertConversation('user', '问题2');
        $laterAssistant = $this->insertConversation('assistant', '回答2');

        // 锚点后消息带工具日志与文件变更记录
        \DB::table('app_cmspro_aidev_tool_logs')->insert([
            'session_id' => $this->sessionId,
            'conversation_id' => $laterAssistant,
            'name' => 'file_read',
            'success' => 1,
            'status' => 'done',
            'create_time' => now(),
            'update_time' => now(),
        ]);
        \DB::table('app_cmspro_aidev_file_changes')->insert([
            'project_id' => $this->projectId,
            'conversation_id' => $laterAssistant,
            'file_path' => 'app/Demo/x.php',
            'action' => 'create',
            'status' => 'pending',
            'create_time' => now(),
            'update_time' => now(),
        ]);

        // 锚点检查点 + 锚点后检查点（还原后应被清理）
        app(CheckpointService::class)->createCheckpoint($this->sessionId, $anchorMsg);
        app(CheckpointService::class)->createCheckpoint($this->sessionId, $laterAssistant);

        $result = app(CheckpointService::class)->restoreByConversation($anchorMsg);

        $this->assertTrue($result['success']);
        // 锚点及之前的消息保留
        $this->assertDatabaseHas('app_cmspro_aidev_conversations', ['id' => $userMsg]);
        $this->assertDatabaseHas('app_cmspro_aidev_conversations', ['id' => $anchorMsg]);
        // 锚点后消息删除
        $this->assertDatabaseMissing('app_cmspro_aidev_conversations', ['id' => $laterUser]);
        $this->assertDatabaseMissing('app_cmspro_aidev_conversations', ['id' => $laterAssistant]);
        // 关联记录一并清理
        $this->assertSame(0, \DB::table('app_cmspro_aidev_tool_logs')
            ->where('conversation_id', $laterAssistant)->count());
        $this->assertSame(0, \DB::table('app_cmspro_aidev_file_changes')
            ->where('conversation_id', $laterAssistant)->count());
        // 锚点后检查点清理，锚点检查点保留
        $this->assertSame(1, \DB::table('app_cmspro_aidev_checkpoints')
            ->where('conversation_id', $anchorMsg)->count());
        $this->assertSame(0, \DB::table('app_cmspro_aidev_checkpoints')
            ->where('conversation_id', $laterAssistant)->count());
    }

    public function test_restore_rolls_back_files(): void
    {
        // 锚点消息
        $anchorMsg = $this->insertConversation('assistant', '回答1');
        $laterMsg = $this->insertConversation('assistant', '回答2（含文件修改）');

        $fullPath = base_path($this->testFileRel);
        @mkdir(dirname($fullPath), 0755, true);
        // 检查点时刻：旧内容
        file_put_contents($fullPath, '<?php // old content');

        // 快照 = 锚点时刻内容（file_write 工具写入前备份）
        $snapshotPath = $fullPath . '.snapshot';
        copy($fullPath, $snapshotPath);

        // 锚点后：AI 修改了该文件
        file_put_contents($fullPath, '<?php // new content modified by ai');
        \DB::table('app_cmspro_aidev_file_changes')->insert([
            'project_id' => $this->projectId,
            'conversation_id' => $laterMsg,
            'file_path' => $this->testFileRel,
            'action' => 'update',
            'backup_path' => $snapshotPath,
            'status' => 'pending',
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $result = app(CheckpointService::class)->restoreByConversation($anchorMsg);

        $this->assertTrue($result['success']);
        // 文件回滚到锚点时刻内容
        $this->assertSame('<?php // old content', file_get_contents($fullPath));
        // 回滚清单包含该文件
        $this->assertSame($this->testFileRel, $result['restored_files'][0]['path']);
        $this->assertSame('restored', $result['restored_files'][0]['status']);

        @unlink($snapshotPath);
        @unlink($fullPath);
    }

    public function test_restore_removes_files_created_after_anchor(): void
    {
        $anchorMsg = $this->insertConversation('assistant', '回答1');
        $laterMsg = $this->insertConversation('assistant', '回答2（新建文件）');

        $fullPath = base_path($this->testFileRel);
        @mkdir(dirname($fullPath), 0755, true);
        file_put_contents($fullPath, '<?php // new file');

        \DB::table('app_cmspro_aidev_file_changes')->insert([
            'project_id' => $this->projectId,
            'conversation_id' => $laterMsg,
            'file_path' => $this->testFileRel,
            'action' => 'create',
            'status' => 'pending',
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $result = app(CheckpointService::class)->restoreByConversation($anchorMsg);

        $this->assertTrue($result['success']);
        // 锚点后新建的文件被删除
        $this->assertFileDoesNotExist($fullPath);
        $this->assertSame('removed', $result['restored_files'][0]['status']);
    }

    public function test_restore_rejects_non_assistant_anchor(): void
    {
        $userMsg = $this->insertConversation('user', '问题');

        $result = app(CheckpointService::class)->restoreByConversation($userMsg);

        $this->assertFalse($result['success']);
        $this->assertDatabaseHas('app_cmspro_aidev_conversations', ['id' => $userMsg]);
    }

    public function test_restore_api_endpoint(): void
    {
        $anchorMsg = $this->insertConversation('assistant', '回答1');
        $this->insertConversation('assistant', '回答2');
        app(CheckpointService::class)->createCheckpoint($this->sessionId, $anchorMsg);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/checkpoints/restore', [
                'conversation_id' => $anchorMsg,
            ]);

        $response->assertOk()->assertJsonPath('code', 0);
        $this->assertDatabaseHas('app_cmspro_aidev_conversations', ['id' => $anchorMsg]);
        $this->assertSame(1, \DB::table('app_cmspro_aidev_conversations')->count());
    }

    public function test_checkpoint_list_endpoint(): void
    {
        $msg1 = $this->insertConversation('assistant', '回答1');
        $msg2 = $this->insertConversation('assistant', '回答2');
        app(CheckpointService::class)->createCheckpoint($this->sessionId, $msg1);
        app(CheckpointService::class)->createCheckpoint($this->sessionId, $msg2);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/sessions/' . $this->sessionId . '/checkpoints');

        $response->assertOk()->assertJsonPath('code', 0);
        $list = $response->json('data');
        $this->assertCount(2, $list);
        // 时间倒序：最新检查点在前
        $this->assertSame($msg2, $list[0]['conversation_id']);
        $this->assertSame($msg1, $list[1]['conversation_id']);
    }

    // =========== 辅助方法 ===========

    private function insertConversation(string $role, string $content): int
    {
        return (int) \DB::table('app_cmspro_aidev_conversations')->insertGetId([
            'project_id' => $this->projectId,
            'session_id' => $this->sessionId,
            'role' => $role,
            'content' => $content,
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
        if (!Schema::hasTable('app_cmspro_aidev_checkpoints')) {
            Schema::create('app_cmspro_aidev_checkpoints', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('session_id');
                $table->unsignedBigInteger('conversation_id');
                $table->unsignedInteger('message_count')->default(0);
                $table->json('files_json')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->index('session_id');
                $table->index('conversation_id');
            });
        }
    }
}