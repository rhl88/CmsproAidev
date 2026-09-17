<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Services\FileChangeService;
use App\Apps\CmsproAidev\Services\ProjectService;
use App\Apps\CmsproAidev\Services\ToolLogService;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SOLO 模式对齐贯通测试
 * 覆盖：todo_write 工具校验、tool_logs 落库与批量查询 API、
 *       file-changes diff API、conversations.plan 持久化
 */
class SoloAlignmentApiTest extends TestCase
{
    use RefreshDatabase;

    private ToolService $toolService;
    private ToolLogService $toolLogService;
    private FileChangeService $fileChangeService;
    private AdminUser $admin;
    private string $tmpDir = 'app/Apps/SoloAlignTmp';

    protected function setUp(): void
    {
        parent::setUp();
        // 内存库中 apps 表为空，应用路由不会被自动注册，这里手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->toolService = new ToolService();
        $this->toolLogService = new ToolLogService();
        $this->fileChangeService = new FileChangeService();
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'solo_test_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $fullDir = base_path($this->tmpDir);
        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        $fullDir = base_path($this->tmpDir);
        if (is_dir($fullDir)) {
            foreach (glob($fullDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($fullDir);
        }
        parent::tearDown();
    }

    protected function createTables(): void
    {
        // 会话/项目表（resolveProjectPath、addConversation 查询依赖）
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

        // 对话表（含 plan 字段）
        if (!Schema::hasTable('app_cmspro_aidev_conversations')) {
            Schema::create('app_cmspro_aidev_conversations', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('session_id')->nullable();
                $table->string('role', 20);
                $table->text('content');
                $table->string('model', 100)->nullable();
                $table->text('thinking_content')->nullable();
                $table->json('generated_files')->nullable();
                $table->json('input_images')->nullable();
                $table->json('plan')->nullable();
                $table->unsignedInteger('tokens_used')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->index('project_id');
                $table->index('session_id');
            });
        }

        // 复用应用安装器建表（幂等：上方已建的简化表自动跳过，补齐 file_changes/tool_logs）
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    /** 插入一条对话消息并返回 ID */
    private function seedConversation(string $role = 'assistant'): int
    {
        return \DB::table('app_cmspro_aidev_conversations')->insertGetId([
            'project_id' => 1,
            'role' => $role,
            'content' => 'msg-' . uniqid(),
            'create_time' => now(),
        ]);
    }

    // ---------- todo_write 工具 ----------

    public function test_todo_write_normalizes_todos(): void
    {
        $longContent = str_repeat('长', 250);
        $result = $this->toolService->executeTool('todo_write', [
            'todos' => [
                ['content' => '  分析需求  ', 'status' => 'completed'],
                ['content' => $longContent],
            ],
        ], 0);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['count']);
        $this->assertSame('分析需求', $result['todos'][0]['content']);
        $this->assertSame('completed', $result['todos'][0]['status']);
        // 缺省 status 为 pending；超长 content 截断为 200 字
        $this->assertSame('pending', $result['todos'][1]['status']);
        $this->assertSame(200, mb_strlen($result['todos'][1]['content']));
    }

    public function test_todo_write_rejects_invalid_input(): void
    {
        $empty = $this->toolService->executeTool('todo_write', ['todos' => []], 0);
        $this->assertFalse($empty['success']);

        $badStatus = $this->toolService->executeTool('todo_write', [
            'todos' => [['content' => 'x', 'status' => 'done']],
        ], 0);
        $this->assertFalse($badStatus['success']);

        $tooMany = $this->toolService->executeTool('todo_write', [
            'todos' => array_fill(0, 51, ['content' => 'x', 'status' => 'pending']),
        ], 0);
        $this->assertFalse($tooMany['success']);
    }

    // ---------- tool_logs 落库与查询 ----------

    public function test_tool_logs_saved_paired_and_queried_grouped(): void
    {
        $conversationId = $this->seedConversation();
        $logs = [
            ['type' => 'tool_call', 'call_id' => 'c1', 'name' => 'file_write', 'arguments' => ['path' => 'a.php']],
            ['type' => 'tool_result', 'call_id' => 'c1', 'name' => 'file_write', 'result' => ['success' => true, 'path' => 'a.php'], 'success' => true],
            ['type' => 'tool_call', 'call_id' => 'c2', 'name' => 'run_command', 'arguments' => ['command' => 'ls']],
            ['type' => 'tool_result', 'call_id' => 'c2', 'name' => 'run_command', 'result' => null, 'error' => '命令不允许', 'success' => false],
        ];

        $records = $this->toolLogService->saveLogs(null, $conversationId, $logs);
        $this->assertCount(2, $records);

        $grouped = $this->toolLogService->getByConversationIds([$conversationId]);
        $this->assertCount(2, $grouped[$conversationId]);
        $this->assertSame('file_write', $grouped[$conversationId][0]['name']);
        $this->assertTrue($grouped[$conversationId][0]['success']);
        $this->assertFalse($grouped[$conversationId][1]['success']);
        $this->assertSame('命令不允许', $grouped[$conversationId][1]['error']);
    }

    public function test_tool_logs_api_returns_grouped_by_conversation(): void
    {
        $id1 = $this->seedConversation();
        $id2 = $this->seedConversation();
        $this->toolLogService->saveLogs(null, $id1, [
            ['type' => 'tool_call', 'call_id' => 'x1', 'name' => 'file_read', 'arguments' => ['path' => 'x.php']],
            ['type' => 'tool_result', 'call_id' => 'x1', 'name' => 'file_read', 'result' => ['success' => true], 'success' => true],
        ]);
        $this->toolLogService->saveLogs(null, $id2, [
            ['type' => 'tool_call', 'call_id' => 'y1', 'name' => 'db_query', 'arguments' => ['sql' => 'select 1']],
            ['type' => 'tool_result', 'call_id' => 'y1', 'name' => 'db_query', 'result' => ['success' => true], 'success' => true],
        ]);

        $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tool-logs?conversation_ids=' . $id1 . ',' . $id2)
            ->assertOk()
            ->assertJson(['code' => 0])
            ->assertJsonPath('data.' . $id1 . '.0.name', 'file_read')
            ->assertJsonPath('data.' . $id2 . '.0.name', 'db_query');
    }

    public function test_tool_logs_api_requires_parameters(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tool-logs')
            ->assertOk()
            ->assertJson(['code' => 400]);
    }

    public function test_tool_logs_api_rejects_unauthenticated(): void
    {
        $this->getJson('/api/admin/cmspro/aidev/tool-logs?conversation_id=1')
            ->assertStatus(401);
    }

    // ---------- file-changes diff API ----------

    public function test_file_change_diff_api_returns_line_rows(): void
    {
        $path = $this->tmpDir . '/DiffTarget.php';
        $backup = storage_path('aidev_backups/solo_diff_' . uniqid() . '.bak');
        if (!is_dir(dirname($backup))) {
            mkdir(dirname($backup), 0755, true);
        }
        file_put_contents($backup, "<?php\necho 'old';\n");
        file_put_contents(base_path($path), "<?php\necho 'new';\necho 'more';\n");

        $conversationId = $this->seedConversation();
        [$record] = $this->fileChangeService->recordChanges(1, $conversationId, [
            ['action' => 'update', 'path' => $path, 'backup' => $backup, 'lines_added' => 2, 'lines_deleted' => 1],
        ]);

        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/file-changes/' . $record['id'] . '/diff')
            ->assertOk()
            ->assertJson(['code' => 0]);

        $diff = $res->json('data.diff');
        $types = array_column($diff['rows'], 'type');
        $this->assertContains('ctx', $types);
        $this->assertContains('add', $types);
        $this->assertContains('del', $types);
        $this->assertSame(2, $diff['lines_added']);
        $this->assertSame(1, $diff['lines_deleted']);

        @unlink($backup);
    }

    public function test_file_change_diff_api_missing_record(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/file-changes/99999/diff')
            ->assertOk()
            ->assertJson(['code' => 400]);
    }

    // ---------- conversations.plan 持久化 ----------

    public function test_conversation_plan_persisted_and_cast(): void
    {
        $projectService = app(ProjectService::class);
        $project = $projectService->create([
            'name' => 'SOLO 计划测试',
            'app_id' => '',
            'description' => 'test',
        ]);

        $plan = [
            ['content' => '分析需求', 'status' => 'completed'],
            ['content' => '实现功能', 'status' => 'in_progress'],
        ];
        $conversation = $projectService->addConversation($project->id, 'assistant', 'ok', ['plan' => $plan]);

        $this->assertDatabaseHas('app_cmspro_aidev_conversations', ['id' => $conversation->id]);

        $fresh = Conversation::find($conversation->id);
        $this->assertIsArray($fresh->plan);
        $this->assertSame('分析需求', $fresh->plan[0]['content']);
        $this->assertSame('in_progress', $fresh->plan[1]['status']);
    }
}
