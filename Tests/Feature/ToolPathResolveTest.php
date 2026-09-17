<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 工具路径解析回归测试
 * 覆盖：选中项目（应用目录存在）时 list_directory("app/Apps") 应回退项目根解析成功；
 *       同时回归 file_write 新建文件与冷启动新建应用目录树的放行语义
 */
class ToolPathResolveTest extends TestCase
{
    use RefreshDatabase;

    private ToolService $toolService;
    private int $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->toolService = new ToolService();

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

        // 选中真实存在的应用目录（CmsproAidev 自身）作为项目
        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => '路径解析测试项目',
            'app_id' => 'cmspro.aidev',
            'status' => 1,
            'create_time' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        // 清理冷启动用例可能创建的临时目录
        $tmp = base_path('app/Apps/PathResolveTmp');
        if (is_dir($tmp)) {
            foreach (glob($tmp . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
        parent::tearDown();
    }

    public function test_list_directory_app_apps_without_trailing_slash_resolves_project_root(): void
    {
        $result = $this->toolService->executeTool('list_directory', ['path' => 'app/Apps'], $this->projectId);

        $this->assertTrue($result['success'], 'app/Apps（不带尾斜杠）应回退项目根解析：' . ($result['error'] ?? ''));
        $this->assertNotEmpty($result['results']);
        // 应列出项目根 app/Apps 下的应用目录（含 CmsproAidev 自身）
        $names = array_column($result['results'], 'name');
        $this->assertContains('CmsproAidev', $names);
    }

    public function test_list_directory_app_apps_with_trailing_slash_resolves_project_root(): void
    {
        $result = $this->toolService->executeTool('list_directory', ['path' => 'app/Apps/'], $this->projectId);

        $this->assertTrue($result['success'], 'app/Apps/（带尾斜杠）应按项目根解析：' . ($result['error'] ?? ''));
        $names = array_column($result['results'], 'name');
        $this->assertContains('CmsproAidev', $names);
    }

    public function test_list_directory_existing_relative_path_prefers_project_dir(): void
    {
        // 项目目录内真实存在的相对路径仍优先按项目目录解析（doc/ 在 CmsproAidev 下存在）
        $result = $this->toolService->executeTool('list_directory', ['path' => 'doc'], $this->projectId);

        $this->assertTrue($result['success'], '项目目录内存在路径应优先按项目目录解析：' . ($result['error'] ?? ''));
        $paths = array_column($result['results'], 'path');
        $this->assertNotEmpty(array_filter($paths, fn ($p) => str_starts_with($p, 'doc/')));
    }

    public function test_file_read_skills_relative_path_maps_to_builtin_skills_dir(): void
    {
        // superpowers 指引按 skills/<name>/SKILL.md 读取技能：应用自带技能副本在
        // app/Apps/CmsproAidev/Skills/ 下，小写 skills/ 相对路径应兜底映射成功
        $result = $this->toolService->executeTool('file_read', [
            'path' => 'skills/app-acceptance/SKILL.md',
        ], $this->projectId);

        $this->assertTrue($result['success'], 'skills/ 相对路径应映射应用自带技能目录：' . ($result['error'] ?? ''));
        $this->assertStringContainsString('app-acceptance', (string) ($result['content'] ?? ''));
    }

    public function test_file_read_skills_capitalized_path_also_mapped(): void
    {
        // 大写 Skills/ 前缀同样映射（Linux 大小写敏感，映射目标为实际目录名 Skills）
        $result = $this->toolService->executeTool('file_read', [
            'path' => 'Skills/app-maintenance/SKILL.md',
        ], $this->projectId);

        $this->assertTrue($result['success'], 'Skills/ 相对路径应映射应用自带技能目录：' . ($result['error'] ?? ''));
    }

    public function test_file_write_skills_mapped_path_rejected_by_write_guard(): void
    {
        // 只读映射不得成为写操作后门：skills/ 映射到应用自身目录，写入必须被自我保护拦截
        $result = $this->toolService->executeTool('file_write', [
            'path' => 'skills/app-acceptance/evil.php',
            'content' => "<?php\n// evil\n",
        ], $this->projectId);

        $this->assertFalse($result['success'], '经由 skills/ 映射写入自身应用目录应被拦截');
        $this->assertStringContainsString('禁止修改', $result['error']);
    }

    public function test_file_write_cold_start_new_app_tree_still_allowed(): void
    {
        // 回归冷启动：无匹配项目时，file_write 可创建全新应用目录树
        $result = $this->toolService->executeTool('file_write', [
            'path' => 'app/Apps/PathResolveTmp/hello.php',
            'content' => "<?php\n// cold start\n",
        ], 999999);

        $this->assertTrue($result['success'], '冷启动新建应用目录树应放行：' . ($result['error'] ?? ''));
        $this->assertFileExists(base_path('app/Apps/PathResolveTmp/hello.php'));
    }

    public function test_file_write_inside_protected_self_app_rejected(): void
    {
        // 语义更新（1.4.8 自我保护）：项目指向 AI 助手自身（CmsproAidev）时，
        // 项目目录内写文件必须被拦截，防止 AI 修改自身应用
        $result = $this->toolService->executeTool('file_write', [
            'path' => 'app/Apps/CmsproAidev/path_resolve_tmp_test.php',
            'content' => "<?php\n// tmp\n",
        ], $this->projectId);

        $this->assertFalse($result['success'], '自身应用目录写入应被拦截');
        $this->assertStringContainsString('禁止修改', $result['error']);
        $this->assertFileDoesNotExist(base_path('app/Apps/CmsproAidev/path_resolve_tmp_test.php'));
    }

    public function test_file_write_inside_unprotected_app_dir_still_allowed(): void
    {
        // 回归写场景：非保护的普通应用目录内新建文件（父目录存在）仍放行
        $target = 'app/Apps/PathResolveTmp/inner_tmp_test.php';
        try {
            $result = $this->toolService->executeTool('file_write', [
                'path' => $target,
                'content' => "<?php\n// tmp\n",
            ], 999999);

            $this->assertTrue($result['success'], '普通应用目录内新建文件应放行：' . ($result['error'] ?? ''));
            $this->assertFileExists(base_path($target));
        } finally {
            @unlink(base_path($target));
        }
    }
}
