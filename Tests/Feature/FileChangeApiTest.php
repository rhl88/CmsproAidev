<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\FileChange;
use App\Apps\CmsproAidev\Services\FileChangeService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SOLO 模式文件变更 API 贯通测试：路由 → 控制器 → 服务 → 响应
 * 覆盖批量/单条查询、撤销 → 重做 → 保存、批量保存
 */
class FileChangeApiTest extends TestCase
{
    use RefreshDatabase;

    private FileChangeService $service;
    private AdminUser $admin;
    private string $tmpDir = 'app/Apps/UndoApiTestTmp';

    protected function setUp(): void
    {
        parent::setUp();
        // 内存库中 apps 表为空，应用路由不会被自动注册，这里手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->service = new FileChangeService();
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'aidev_test_' . uniqid(),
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
        // 复用应用安装器建表（幂等，含 file_changes 行数统计列与 tool_logs）
        (new \App\Apps\CmsproAidev\Install)->createTables();

        if (!Schema::hasTable('app_cmspro_aidev_conversations')) {
            Schema::create('app_cmspro_aidev_conversations', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->unsignedBigInteger('project_id');
                $table->string('role', 20);
                $table->text('content');
                $table->json('generated_files')->nullable();
                $table->unsignedInteger('tokens_used')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->index('project_id');
            });
        }
    }

    /** 构造一条消息及其文件变更记录 */
    private function seedChange(int $conversationId, string $file, string $action, ?string $backupContent = null): array
    {
        \DB::table('app_cmspro_aidev_conversations')->insert([
            'id' => $conversationId,
            'project_id' => 1,
            'role' => 'assistant',
            'content' => '测试消息 ' . $conversationId,
            'create_time' => now(),
        ]);

        $backup = null;
        if ($backupContent !== null) {
            $backup = storage_path('aidev_backups/apitest_' . uniqid() . '.bak');
            if (!is_dir(dirname($backup))) {
                mkdir(dirname($backup), 0755, true);
            }
            file_put_contents($backup, $backupContent);
        }

        [$record] = $this->service->recordChanges(1, $conversationId, [
            ['action' => $action, 'path' => $file, 'backup' => $backup],
        ]);

        return $record;
    }

    public function test_batch_list_returns_grouped_changes(): void
    {
        $this->seedChange(101, $this->tmpDir . '/A.php', 'create');
        $this->seedChange(102, $this->tmpDir . '/B.php', 'update');

        $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/file-changes?conversation_ids=101,102')
            ->assertOk()
            ->assertJson(['code' => 0])
            ->assertJsonPath('data.101.0.path', $this->tmpDir . '/A.php')
            ->assertJsonPath('data.102.0.action', 'update');
    }

    public function test_single_list_returns_flat_array(): void
    {
        $this->seedChange(103, $this->tmpDir . '/C.php', 'create');

        $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/file-changes?conversation_id=103')
            ->assertOk()
            ->assertJson(['code' => 0])
            ->assertJsonPath('data.0.path', $this->tmpDir . '/C.php');
    }

    public function test_undo_redo_accept_flow_via_api(): void
    {
        file_put_contents(base_path($this->tmpDir . '/Flow.php'), 'created by ai');
        [$record] = $this->service->recordChanges(1, 110, [
            ['action' => 'create', 'path' => $this->tmpDir . '/Flow.php', 'backup' => null],
        ]);
        \DB::table('app_cmspro_aidev_conversations')->insert([
            'id' => 110, 'project_id' => 1, 'role' => 'assistant',
            'content' => 'flow', 'create_time' => now(),
        ]);

        $base = '/api/admin/cmspro/aidev/file-changes/' . $record['id'];

        // 撤销：文件被删除，状态 undone
        $this->actingAs($this->admin, 'admin')->postJson($base . '/undo')
            ->assertOk()->assertJson(['code' => 0]);
        $this->assertFileDoesNotExist(base_path($this->tmpDir . '/Flow.php'));
        $this->assertDatabaseHas('app_cmspro_aidev_file_changes', ['id' => $record['id'], 'status' => 'undone']);

        // 重做：文件恢复，状态 redone
        $this->actingAs($this->admin, 'admin')->postJson($base . '/redo')
            ->assertOk()->assertJson(['code' => 0]);
        $this->assertFileExists(base_path($this->tmpDir . '/Flow.php'));
        $this->assertDatabaseHas('app_cmspro_aidev_file_changes', ['id' => $record['id'], 'status' => 'redone']);

        // 保存：状态 accepted，文件不动
        $this->actingAs($this->admin, 'admin')->postJson($base . '/accept')
            ->assertOk()->assertJson(['code' => 0]);
        $this->assertDatabaseHas('app_cmspro_aidev_file_changes', ['id' => $record['id'], 'status' => 'accepted']);
        $this->assertFileExists(base_path($this->tmpDir . '/Flow.php'));
    }

    public function test_accept_all_marks_pending_and_redone(): void
    {
        \DB::table('app_cmspro_aidev_conversations')->insert([
            'id' => 120, 'project_id' => 1, 'role' => 'assistant',
            'content' => 'bulk', 'create_time' => now(),
        ]);
        file_put_contents(base_path($this->tmpDir . '/Bulk1.php'), 'x');
        file_put_contents(base_path($this->tmpDir . '/Bulk2.php'), 'y');
        $records = $this->service->recordChanges(1, 120, [
            ['action' => 'create', 'path' => $this->tmpDir . '/Bulk1.php', 'backup' => null],
            ['action' => 'create', 'path' => $this->tmpDir . '/Bulk2.php', 'backup' => null],
        ]);

        // 先撤销第一条使其变 undone，验证 accept-all 只处理 pending/redone
        $this->service->undo($records[0]['id']);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/file-changes/accept-all', ['conversation_id' => 120])
            ->assertOk()
            ->assertJson(['code' => 0]);

        $this->assertDatabaseHas('app_cmspro_aidev_file_changes', ['id' => $records[0]['id'], 'status' => 'undone']);
        $this->assertDatabaseHas('app_cmspro_aidev_file_changes', ['id' => $records[1]['id'], 'status' => 'accepted']);
    }

    public function test_unauthenticated_request_rejected(): void
    {
        $this->getJson('/api/admin/cmspro/aidev/file-changes?conversation_id=1')
            ->assertStatus(401);
    }
}
