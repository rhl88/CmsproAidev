<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Services\GitService;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\Schema;

/**
 * git_commit 工具测试（AI 对话受控提交）
 * 覆盖：路径安全校验（穿越/绝对路径/空清单/上限）、提交信息格式校验（type(scope): subject）、
 *       真实 Git 仓库提交（修改/新增文件/无变更）、非仓库拒绝、ToolService 分发与错误转换、
 *       工具审批安全种子（git_commit 默认 confirm）
 */
class GitCommitToolTest extends TestCase
{
    use RefreshDatabase;

    /** 临时仓库根目录 */
    protected string $repoRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // 全量安装应用（建表 + 审批安全种子）
        (new Install())->install();

        // 每个用例独立临时 Git 仓库
        $this->repoRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aidev_git_commit_test_' . uniqid();
        mkdir($this->repoRoot, 0777, true);
        $this->execGit(['init']);
        $this->execGit(['config', 'user.email', 'test@example.com']);
        $this->execGit(['config', 'user.name', 'Test User']);
        file_put_contents($this->repoRoot . '/README.md', "# demo\n");
        $this->execGit(['add', 'README.md']);
        $this->execGit(['commit', '-m', 'chore(demo): 初始化仓库']);
    }

    protected function tearDown(): void
    {
        // 清理临时仓库（Windows 下 .git 只读文件需强制递归删除）
        if (is_dir($this->repoRoot)) {
            $this->rrmdir($this->repoRoot);
        }
        parent::tearDown();
    }

    /**
     * 在临时仓库内执行 git 命令
     * @param array<int, string> $args
     */
    private function execGit(array $args): string
    {
        $cmdLine = 'git';
        foreach ($args as $arg) {
            $cmdLine .= ' ' . escapeshellarg($arg);
        }
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($cmdLine, $descriptors, $pipes, $this->repoRoot);
        $this->assertIsResource($process, 'git 进程启动失败：' . implode(' ', $args));
        $stdout = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        return $stdout;
    }

    /** 递归删除临时目录 */
    private function rrmdir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    // =========== 路径安全校验 ===========

    public function test_commit_rejects_empty_paths(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));

        $result = $this->repoCall($service, [], 'feat(demo): 空清单');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('文件路径', $result['message']);
    }

    public function test_commit_rejects_path_traversal(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));

        $result = $this->repoCall($service, ['../outside.txt'], 'feat(demo): 穿越');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('不合法', $result['message']);
    }

    public function test_commit_rejects_absolute_path(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));

        $result = $this->repoCall($service, ['C:/Windows/temp.txt'], 'feat(demo): 绝对路径');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('不合法', $result['message']);
    }

    public function test_commit_rejects_paths_over_limit(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        $paths = array_map(fn ($i) => "file{$i}.txt", range(1, 51));

        $result = $this->repoCall($service, $paths, 'feat(demo): 超上限');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('50', $result['message']);
    }

    public function test_commit_rejects_nonexistent_path(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));

        $result = $this->repoCall($service, ['not_exist.txt'], 'feat(demo): 不存在');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('不合法', $result['message']);
    }

    // =========== 提交信息格式校验（type(scope): subject） ===========

    public function test_commit_rejects_message_without_type_scope(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        file_put_contents($this->repoRoot . '/README.md', "# demo2\n");

        $result = $this->repoCall($service, ['README.md'], '更新说明文档');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('type(scope): subject', $result['message']);
    }

    public function test_commit_rejects_invalid_type(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        file_put_contents($this->repoRoot . '/README.md', "# demo3\n");

        $result = $this->repoCall($service, ['README.md'], 'hack(demo): 非法类型');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('type(scope): subject', $result['message']);
    }

    public function test_commit_rejects_oversized_message(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        file_put_contents($this->repoRoot . '/README.md', "# demo4\n");

        $result = $this->repoCall($service, ['README.md'], 'feat(demo): ' . str_repeat('长', 200));

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('长度', $result['message']);
    }

    // =========== 真实仓库提交 ===========

    public function test_commit_success_with_modified_file(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        file_put_contents($this->repoRoot . '/README.md', "# modified\n");

        $result = $this->repoCall($service, ['README.md'], 'feat(demo): 更新说明文档');

        $this->assertTrue($result['success'], '提交应成功：' . ($result['message'] ?? ''));
        $this->assertNotEmpty($result['commit']);
        // git log --format 含 % 在 Windows cmd 下会被吞，改用默认全输出包含断言
        $logOutput = $this->execGit(['log', '-1']);
        $this->assertStringContainsString('feat(demo): 更新说明文档', $logOutput);
        $this->assertSame(['README.md'], explode("\n", $this->execGit(['show', '--name-only', '--format=', 'HEAD'])));
        // 提交后工作区应干净
        $this->assertSame('', $this->execGit(['status', '--porcelain']));
    }

    public function test_commit_success_with_new_file(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        mkdir($this->repoRoot . '/src', 0777, true);
        file_put_contents($this->repoRoot . '/src/NewFile.php', "<?php\n");

        $result = $this->repoCall($service, ['src/NewFile.php'], 'feat(demo): 新增示例类');

        $this->assertTrue($result['success'], '新增文件提交应成功：' . ($result['message'] ?? ''));
        $this->assertStringContainsString('src/NewFile.php', $this->execGit(['show', '--name-only', '--format=', 'HEAD']));
    }

    public function test_commit_success_with_multiple_files(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        file_put_contents($this->repoRoot . '/README.md', "# multi\n");
        mkdir($this->repoRoot . '/src', 0777, true);
        file_put_contents($this->repoRoot . '/src/B.php', "<?php // b\n");

        $result = $this->repoCall($service, ['README.md', 'src/B.php'], 'feat(demo): 批量提交两文件');

        $this->assertTrue($result['success'], '多文件提交应成功：' . ($result['message'] ?? ''));
        $this->assertSame(2, $result['files']);
    }

    public function test_commit_fails_when_nothing_changed(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));

        $result = $this->repoCall($service, ['README.md'], 'feat(demo): 无变更提交');

        $this->assertFalse($result['success']);
    }

    public function test_commit_rejects_non_repo_root(): void
    {
        $service = new GitService(app(\App\Apps\CmsproAidev\Services\ProjectService::class));
        $plainDir = sys_get_temp_dir() . '/aidev_plain_dir_' . uniqid();
        mkdir($plainDir, 0777, true);
        file_put_contents($plainDir . '/a.txt', 'x');

        try {
            $result = $this->invokeCommitInRepo($service, $plainDir, ['a.txt'], 'feat(demo): 非仓库');
            $this->assertFalse($result['success']);
            $this->assertStringContainsString('Git', $result['message']);
        } finally {
            @unlink($plainDir . '/a.txt');
            @rmdir($plainDir);
        }
    }

    // =========== ToolService 分发 ===========

    public function test_toolservice_dispatches_git_commit_and_converts_error(): void
    {
        $stub = $this->createStub(GitService::class);
        $stub->method('commit')->willReturn(['success' => false, 'message' => '应用目录不是 Git 仓库']);

        $toolService = new ToolService(git: $stub);
        $result = $toolService->executeTool('git_commit', ['paths' => ['a.txt'], 'message' => 'feat(demo): x'], 1);

        $this->assertFalse($result['success']);
        // message 风格转换为工具规范的 error 字段
        $this->assertArrayNotHasKey('message', $result);
        $this->assertSame('应用目录不是 Git 仓库', $result['error']);
    }

    public function test_toolservice_git_commit_success_passthrough(): void
    {
        $stub = $this->createStub(GitService::class);
        $stub->method('commit')->willReturn([
            'success' => true,
            'message' => '已提交 1 个文件',
            'commit' => 'abc1234',
            'branch' => 'master',
            'files' => 1,
        ]);

        $toolService = new ToolService(git: $stub);
        $result = $toolService->executeTool('git_commit', ['paths' => ['a.txt'], 'message' => 'feat(demo): x'], 1);

        $this->assertTrue($result['success']);
        $this->assertSame('abc1234', $result['commit']);
    }

    // =========== 审批安全种子 ===========

    public function test_git_commit_seeded_with_confirm_approval(): void
    {
        $this->assertTrue(
            Schema::hasTable('app_cmspro_aidev_tool_settings'),
            '工具设置表应已建立'
        );

        $row = \Illuminate\Support\Facades\DB::table('app_cmspro_aidev_tool_settings')
            ->where('tool_name', 'git_commit')
            ->first();

        $this->assertNotNull($row, 'git_commit 应有审批安全种子记录');
        $this->assertSame(1, (int) $row->enabled);
        $this->assertSame('confirm', $row->approval_mode, 'git_commit 默认应需人工审批');
    }

    // =========== 辅助 ===========

    /**
     * 通过反射调用 commitInRepo（绕过 projectId → 目录解析，直接指定仓库根）
     */
    private function repoCall(GitService $service, array $paths, string $message): array
    {
        return $this->invokeCommitInRepo($service, $this->repoRoot, $paths, $message);
    }

    private function invokeCommitInRepo(GitService $service, string $root, array $paths, string $message): array
    {
        $method = new \ReflectionMethod(GitService::class, 'commitInRepo');
        return $method->invoke($service, $root, $paths, $message);
    }
}
