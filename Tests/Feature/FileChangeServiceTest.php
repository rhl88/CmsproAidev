<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\FileChange;
use App\Apps\CmsproAidev\Services\FileChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SOLO 模式文件变更管理测试：记录 → 撤销 → 重做 → 保存 全链路
 */
class FileChangeServiceTest extends TestCase
{
    use RefreshDatabase;

    private FileChangeService $service;
    private string $tmpDir = 'app/Apps/UndoTestTmp';

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FileChangeService();

        // 复用应用安装器建表（幂等，表结构含 SOLO 对齐的行数统计列）
        (new \App\Apps\CmsproAidev\Install)->createTables();

        // 准备临时目录
        $fullDir = base_path($this->tmpDir);
        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        // 清理临时目录
        $fullDir = base_path($this->tmpDir);
        if (is_dir($fullDir)) {
            foreach (glob($fullDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($fullDir);
        }
        parent::tearDown();
    }

    /** 创建临时备份文件并返回绝对路径 */
    private function makeBackup(string $content): string
    {
        $path = storage_path('aidev_backups/test_' . uniqid() . '.bak');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $content);
        return $path;
    }

    public function test_record_changes_normalizes_and_dedupes(): void
    {
        $records = $this->service->recordChanges(1, 1, [
            ['action' => 'create', 'path' => $this->tmpDir . '/A.php', 'backup' => null],
            // 绝对路径 + 同文件后写覆盖前写
            ['action' => 'update', 'path' => base_path($this->tmpDir . '/A.php'), 'backup' => $this->makeBackup('old')],
            ['action' => 'delete', 'path' => $this->tmpDir . '/B.php', 'backup' => $this->makeBackup('b')],
            // 非法路径被过滤
            ['action' => 'update', 'path' => '../evil.php', 'backup' => null],
        ]);

        $this->assertCount(2, $records);
        $this->assertEquals('update', $records[0]['action']);
        $this->assertEquals($this->tmpDir . '/A.php', $records[0]['path']);
        $this->assertEquals(FileChange::STATUS_PENDING, $records[0]['status']);
        $this->assertEquals('delete', $records[1]['action']);
    }

    public function test_undo_create_removes_file(): void
    {
        $target = base_path($this->tmpDir . '/New.php');
        file_put_contents($target, 'new content');

        [$record] = $this->service->recordChanges(1, 1, [
            ['action' => 'create', 'path' => $this->tmpDir . '/New.php', 'backup' => null],
        ]);

        $result = $this->service->undo($record['id']);
        $this->assertTrue($result['success']);
        $this->assertFileDoesNotExist($target);
        $this->assertEquals(FileChange::STATUS_UNDONE, FileChange::find($record['id'])->status);
    }

    public function test_undo_update_restores_backup(): void
    {
        $target = base_path($this->tmpDir . '/Mod.php');
        file_put_contents($target, 'modified');
        $backup = $this->makeBackup('original');

        [$record] = $this->service->recordChanges(1, 1, [
            ['action' => 'update', 'path' => $this->tmpDir . '/Mod.php', 'backup' => $backup],
        ]);

        $result = $this->service->undo($record['id']);
        $this->assertTrue($result['success']);
        $this->assertEquals('original', file_get_contents($target));
    }

    public function test_undo_delete_restores_file(): void
    {
        $target = base_path($this->tmpDir . '/Del.php');
        $backup = $this->makeBackup('to restore');
        // 文件已被删除（不存在）

        [$record] = $this->service->recordChanges(1, 1, [
            ['action' => 'delete', 'path' => $this->tmpDir . '/Del.php', 'backup' => $backup],
        ]);

        $result = $this->service->undo($record['id']);
        $this->assertTrue($result['success']);
        $this->assertFileExists($target);
        $this->assertEquals('to restore', file_get_contents($target));
    }

    public function test_redo_restores_state_before_undo(): void
    {
        // create 场景：撤销删除文件 → 重做应恢复文件
        $target = base_path($this->tmpDir . '/RD.php');
        file_put_contents($target, 'redo me');

        [$record] = $this->service->recordChanges(1, 1, [
            ['action' => 'create', 'path' => $this->tmpDir . '/RD.php', 'backup' => null],
        ]);

        $this->service->undo($record['id']);
        $this->assertFileDoesNotExist($target);

        $redo = $this->service->redo($record['id']);
        $this->assertTrue($redo['success']);
        $this->assertFileExists($target);
        $this->assertEquals('redo me', file_get_contents($target));
        $this->assertEquals(FileChange::STATUS_REDONE, FileChange::find($record['id'])->status);
    }

    public function test_accept_and_accept_all(): void
    {
        [$r1, $r2] = $this->service->recordChanges(1, 5, [
            ['action' => 'create', 'path' => $this->tmpDir . '/C1.php', 'backup' => null],
            ['action' => 'create', 'path' => $this->tmpDir . '/C2.php', 'backup' => null],
        ]);

        $this->assertTrue($this->service->accept($r1['id'])['success']);
        $this->assertEquals(FileChange::STATUS_ACCEPTED, FileChange::find($r1['id'])->status);

        $bulk = $this->service->acceptAll(5);
        $this->assertTrue($bulk['success']);
        $this->assertEquals(1, $bulk['count']); // r1 已保存，仅 r2 待处理
        $this->assertEquals(FileChange::STATUS_ACCEPTED, FileChange::find($r2['id'])->status);
    }

    public function test_undo_twice_fails(): void
    {
        $target = base_path($this->tmpDir . '/Twice.php');
        file_put_contents($target, 'x');

        [$record] = $this->service->recordChanges(1, 1, [
            ['action' => 'create', 'path' => $this->tmpDir . '/Twice.php', 'backup' => null],
        ]);

        $this->assertTrue($this->service->undo($record['id'])['success']);
        $second = $this->service->undo($record['id']);
        $this->assertFalse($second['success']);
    }
}
