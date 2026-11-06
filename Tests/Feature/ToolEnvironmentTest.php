<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 工具环境适配测试
 * 覆盖：run_command 独立 CLI 进程执行（修复 Web 环境 argv/STDIN 缺失导致
 *       test/db:table 失败）；db_query 仅 SELECT 自动补 LIMIT（修复 SHOW TABLES
 *       被追加 LIMIT 的 MySQL 语法错误）；sqlite_master 方言提示；
 *       AI 助手自身应用（app/Apps/CmsproAidev/）写/删自我保护
 */
class ToolEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    private ToolService $toolService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->toolService = new ToolService();

        // executeTool 内部会查 projects 表解析项目根路径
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
    }

    /**
     * about 命令应在独立 CLI 进程中成功（旧实现 Artisan::call 下部分命令报 argv/STDIN 缺失）
     */
    public function test_run_command_executes_about_in_cli_process(): void
    {
        $result = $this->toolService->executeTool('run_command', ['command' => 'about'], 0);

        $this->assertTrue($result['success'], 'about 应执行成功：' . ($result['error'] ?? ''));
        $this->assertStringNotContainsStringIgnoringCase('argv', (string) ($result['error'] ?? ''));
        $this->assertStringNotContainsStringIgnoringCase('STDIN', (string) ($result['error'] ?? ''));
    }

    /**
     * db:table 旧实现报 Undefined constant "STDIN"；独立进程下即使表不存在（WARN），
     * 也应正常返回而非 STDIN 异常或挂起
     */
    public function test_run_command_db_table_has_no_stdin_error(): void
    {
        $result = $this->toolService->executeTool('run_command', ['command' => 'db:table admin_users'], 0);

        $combined = ($result['error'] ?? '') . ($result['output'] ?? '');
        $this->assertStringNotContainsStringIgnoringCase('STDIN', $combined);
        $this->assertStringNotContainsStringIgnoringCase('Undefined', $combined);
    }

    /**
     * 非白名单命令应被拒绝
     */
    public function test_run_command_rejects_non_whitelisted(): void
    {
        $result = $this->toolService->executeTool('run_command', ['command' => 'tinker'], 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('白名单', $result['error']);
    }

    /**
     * 白名单扩充：新增只读命令 env 可执行（Laravel 内置命令补充）
     */
    public function test_run_command_executes_newly_whitelisted_env(): void
    {
        $result = $this->toolService->executeTool('run_command', ['command' => 'env'], 0);

        $this->assertTrue($result['success'], 'env 应执行成功：' . ($result['error'] ?? ''));
        $this->assertNotEmpty($result['output'] ?? '');
    }

    /**
     * 危险命令（删库/重置级）必须在白名单外被拒绝
     */
    public function test_run_command_rejects_destructive_commands(): void
    {
        foreach (['db:wipe', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'key:generate', 'down'] as $cmd) {
            $result = $this->toolService->executeTool('run_command', ['command' => $cmd], 0);

            $this->assertFalse((bool) $result['success'], "{$cmd} 应被拒绝");
            $this->assertStringContainsString('白名单', (string) $result['error']);
        }
    }

    /**
     * 命令分组结构：getAllowedCommands 与分组并集一致，工具描述包含全部命令
     */
    public function test_command_groups_consistency(): void
    {
        $grouped = array_merge(...array_column(ToolService::getCommandGroups(), 'commands'));
        $this->assertSame($grouped, ToolService::getAllowedCommands());
        $this->assertContains('db:seed', $grouped);
        $this->assertContains('view:cache', $grouped);
        $this->assertContains('model:show', $grouped);
        // 原白名单命令不丢失
        foreach (['migrate', 'test', 'route:list', 'db:show', 'make:test'] as $cmd) {
            $this->assertContains($cmd, $grouped);
        }

        // 工具描述自动包含完整命令清单（AI 可见）
        $definitions = $this->toolService->getToolDefinitions(true);
        $runCommand = null;
        foreach ($definitions as $def) {
            if (($def['function']['name'] ?? '') === 'run_command') {
                $runCommand = $def['function'];
                break;
            }
        }
        $this->assertNotNull($runCommand);
        $this->assertStringContainsString('db:seed', $runCommand['description']);
        $this->assertStringContainsString('view:cache', $runCommand['description']);
    }

    /**
     * SELECT 无 LIMIT 时自动追加 LIMIT 100
     */
    public function test_db_query_select_auto_appends_limit(): void
    {
        $result = $this->toolService->executeTool('db_query', ['sql' => 'SELECT 1'], 0);

        $this->assertTrue($result['success'], ($result['error'] ?? ''));
        $this->assertSame('SELECT 1 LIMIT 100', $result['sql']);
    }

    /**
     * SHOW 语句不应被追加 LIMIT（测试库为 SQLite 无法执行 SHOW，
     * 但 SQLite 报错位置应停留在语句首关键字而非拼接的 LIMIT）
     */
    public function test_db_query_show_not_appended_limit(): void
    {
        $result = $this->toolService->executeTool('db_query', ['sql' => 'SHOW TABLES'], 0);

        // SQLite 环境必然失败（方言不支持），断言错误源于 SHOW 关键字而非尾部 LIMIT
        $this->assertFalse($result['success']);
        $this->assertStringContainsStringIgnoringCase('show', $result['error']);
        $this->assertStringNotContainsStringIgnoringCase('near "LIMIT"', $result['error']);
    }

    /**
     * sqlite_master 方言提示仅在 MySQL 等非 SQLite 驱动下触发（测试库为 SQLite 时
     * sqlite_master 是合法表，该提示逻辑在 MySQL 环境验证，见应用文档 1.4.8）
     */
    public function test_db_query_sqlite_dialect_hint_skipped_on_sqlite(): void
    {
        if (config('database.default') === 'sqlite' || \DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('测试库为 SQLite，sqlite_master 为合法表，方言提示逻辑需在 MySQL 环境验证');
        }

        $result = $this->toolService->executeTool(
            'db_query',
            ['sql' => "SELECT name, sql FROM sqlite_master WHERE type='table'"],
            0
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('MySQL', $result['error']);
        $this->assertStringContainsString('SHOW TABLES', $result['error']);
    }

    /**
     * 自我保护：禁止写 AI 助手自身应用（app/Apps/CmsproAidev/）下的任何文件
     */
    public function test_file_write_rejects_self_app_path(): void
    {
        $result = $this->toolService->executeTool(
            'file_write',
            ['path' => 'app/Apps/CmsproAidev/Services/ToolService.php', 'content' => '<?php // hack'],
            0
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('禁止修改', $result['error']);
        // 确保真实文件未被破坏
        $this->assertStringContainsString(
            'class ToolService',
            file_get_contents(base_path('app/Apps/CmsproAidev/Services/ToolService.php'))
        );
    }

    /**
     * 自我保护：禁止删 AI 助手自身应用（app/Apps/CmsproAidev/）下的任何文件
     */
    public function test_file_delete_rejects_self_app_path(): void
    {
        $result = $this->toolService->executeTool(
            'file_delete',
            ['path' => 'app/Apps/CmsproAidev/Services/ToolService.php'],
            0
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('禁止删除', $result['error']);
        $this->assertFileExists(base_path('app/Apps/CmsproAidev/Services/ToolService.php'));
    }

    /**
     * 相似前缀应用不受误伤：CmsproAidevXxx 等目录名仅前缀相似时应正常放行写校验（路径边界含分隔符）
     */
    public function test_file_write_allows_similar_prefixed_app(): void
    {
        $result = $this->toolService->executeTool(
            'file_write',
            ['path' => 'app/Apps/CmsproAidevTest/tmp_protect_probe.php', 'content' => '<?php // probe'],
            0
        );

        $this->assertTrue(
            $result['success'],
            '相似前缀应用不应被自我保护误伤：' . ($result['error'] ?? '')
        );
        // 清理探针文件
        @unlink(base_path('app/Apps/CmsproAidevTest/tmp_protect_probe.php'));
        @rmdir(base_path('app/Apps/CmsproAidevTest'));
    }

    // ---- 取消标志测试 ----

    /**
     * markCancel → 对应的 isCancelled 应返回 true
     */
    public function test_mark_cancel_sets_flag(): void
    {
        $callId = 'call_test_' . uniqid();
        ToolService::markCancel($callId);

        $ref = new \ReflectionMethod(\App\Apps\CmsproAidev\Services\Tools\CommandTools::class, 'isCancelled');
        $ref->setAccessible(true);
        $this->assertTrue($ref->invoke(null, $callId));
    }

    /**
     * 未标记的 callId 应返回 false
     */
    public function test_unmarked_call_id_not_cancelled(): void
    {
        $ref = new \ReflectionMethod(\App\Apps\CmsproAidev\Services\Tools\CommandTools::class, 'isCancelled');
        $ref->setAccessible(true);
        $this->assertFalse($ref->invoke(null, 'call_nonexistent'));
    }

    /**
     * 标记后执行 run_command，检测到取消标志应返回用户已取消
     */
    public function test_run_command_cancels_via_flag(): void
    {
        $callId = 'call_cancel_test_' . uniqid();
        ToolService::markCancel($callId);

        // 执行前已标记取消，轮询循环顶部检测到后立即终止并返回
        $result = $this->toolService->executeTool('run_command', ['command' => 'about'], 0, $callId);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('用户已取消', $result['error']);

        // 取消标志应已被清除（检测到取消时调用 clearCancel）
        $ref = new \ReflectionMethod(\App\Apps\CmsproAidev\Services\Tools\CommandTools::class, 'isCancelled');
        $ref->setAccessible(true);
        $this->assertFalse($ref->invoke(null, $callId));
    }

    /**
     * 传入不匹配的 callId 时，取消标志应被忽略，命令正常执行
     */
    public function test_run_command_with_unmatched_call_id_ignores_cancel(): void
    {
        $dummyId = 'call_dummy_' . uniqid();
        ToolService::markCancel($dummyId);

        $result = $this->toolService->executeTool('run_command', ['command' => 'about'], 0, 'some_other_id');

        $this->assertTrue($result['success'], '不匹配的 call_id 不应阻止命令：' . ($result['error'] ?? ''));
    }

    /**
     * 标记后执行 php_sandbox，检测到取消标志应返回用户已取消
     */
    public function test_sandbox_cancels_via_flag(): void
    {
        $callId = 'call_sandbox_cancel_' . uniqid();
        ToolService::markCancel($callId);

        $result = $this->toolService->executeTool('php_sandbox', ['code' => 'echo "start"; sleep(10); echo "end";'], 0, $callId);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('用户已取消', $result['error']);

        $ref = new \ReflectionMethod(\App\Apps\CmsproAidev\Services\Tools\CommandTools::class, 'isCancelled');
        $ref->setAccessible(true);
        $this->assertFalse($ref->invoke(null, $callId));
    }
}
