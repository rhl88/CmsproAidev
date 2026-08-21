<?php

namespace App\Apps\CmsproAidev\Services;

/**
 * Git 工作树隔离服务（v2.11.0）
 * 基于项目应用目录的独立 Git 仓库提供分支管理：状态查询、切换、新建
 */
class GitService
{
    /** 分支名最大长度（git ref 规范约束） */
    private const MAX_BRANCH_LENGTH = 100;

    public function __construct(protected ProjectService $projectService) {}

    /**
     * 查询项目 Git 状态：当前分支、分支列表、未提交文件
     *
     * @return array{is_repo: bool, message?: string, current_branch?: string, detached?: bool, branches?: array<int, string>, dirty_count?: int, dirty_files?: array<int, string>}
     */
    public function status(int $projectId): array
    {
        [$root, $error] = $this->resolveRepoRoot($projectId);
        if ($error !== null) {
            return ['is_repo' => false, 'message' => $error];
        }

        [$ok, $current, $err] = $this->exec(['rev-parse', '--abbrev-ref', 'HEAD'], $root);
        if (!$ok) {
            return ['is_repo' => false, 'message' => 'Git 命令执行失败：' . $err];
        }

        $branches = [];
        // 不用 --format=%(refname:short)：Windows 下 escapeshellarg 会破坏 % 字符，
        // 改解析 `git branch` 原生输出（`* master` 星号标记当前分支）
        [$ok, $branchOut] = $this->exec(['branch'], $root);
        if ($ok) {
            foreach (preg_split('/\r?\n/', $branchOut) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '* (HEAD')) {
                    continue;
                }
                $branches[] = ltrim($line, '* ');
            }
        }

        $dirtyFiles = [];
        [$ok, $statusOut] = $this->exec(['status', '--porcelain'], $root);
        if ($ok) {
            foreach (preg_split('/\r?\n/', $statusOut) as $line) {
                if ($line === '') {
                    continue;
                }
                // 格式：XY 路径（X=暂存区状态，Y=工作区状态）
                $dirtyFiles[] = ltrim(mb_substr($line, 3));
            }
        }

        return [
            'is_repo' => true,
            'current_branch' => $current,
            'detached' => $current === 'HEAD',
            'branches' => $branches,
            'dirty_count' => count($dirtyFiles),
            'dirty_files' => array_slice($dirtyFiles, 0, 20),
        ];
    }

    /**
     * 切换分支（工作区有未提交改动时 git 自动拒绝切换，保障变更不丢失）
     *
     * @return array{success: bool, message: string, current_branch?: string}
     */
    public function checkout(int $projectId, string $branch): array
    {
        [$root, $error] = $this->resolveRepoRoot($projectId);
        if ($error !== null) {
            return ['success' => false, 'message' => $error];
        }
        if (!$this->isValidBranchName($branch)) {
            return ['success' => false, 'message' => '分支名不合法'];
        }

        [$ok, $out, $err] = $this->exec(['checkout', $branch], $root);
        if (!$ok) {
            return ['success' => false, 'message' => '切换失败：' . ($err !== '' ? $err : $out)];
        }
        return ['success' => true, 'message' => '已切换到 ' . $branch, 'current_branch' => $branch];
    }

    /**
     * 从基线分支（默认当前分支）新建并切换分支
     *
     * @return array{success: bool, message: string, current_branch?: string}
     */
    public function createBranch(int $projectId, string $branch, string $baseBranch = ''): array
    {
        [$root, $error] = $this->resolveRepoRoot($projectId);
        if ($error !== null) {
            return ['success' => false, 'message' => $error];
        }
        if (!$this->isValidBranchName($branch)) {
            return ['success' => false, 'message' => '分支名不合法（仅允许字母/数字/._-/，且不能以 . 开头）'];
        }

        $args = ['checkout', '-b', $branch];
        if ($baseBranch !== '' && $this->isValidBranchName($baseBranch)) {
            $args[] = $baseBranch;
        }
        [$ok, $out, $err] = $this->exec($args, $root);
        if (!$ok) {
            return ['success' => false, 'message' => '创建失败：' . ($err !== '' ? $err : $out)];
        }
        return ['success' => true, 'message' => '已创建并切换到 ' . $branch, 'current_branch' => $branch];
    }

    /**
     * 解析仓库根目录
     *
     * @return array{0: ?string, 1: ?string} [目录路径, 错误消息]，二者互斥
     */
    private function resolveRepoRoot(int $projectId): array
    {
        $root = $this->projectService->getAppRootPath($projectId);
        if ($root === null) {
            return [null, '项目应用目录不存在'];
        }
        if (!is_dir($root . DIRECTORY_SEPARATOR . '.git')) {
            return [null, '应用目录不是 Git 仓库'];
        }
        return [$root, null];
    }

    /**
     * 分支名合法性校验（白名单字符集防注入 + git check-ref-format 核心规则）
     */
    private function isValidBranchName(string $branch): bool
    {
        if ($branch === '' || strlen($branch) > self::MAX_BRANCH_LENGTH) {
            return false;
        }
        if (!preg_match('/^[A-Za-z0-9._\-\/]+$/', $branch)) {
            return false;
        }
        if (str_starts_with($branch, '.') || str_starts_with($branch, '/')
            || str_ends_with($branch, '/') || str_ends_with($branch, '.')
            || str_ends_with($branch, '.lock')) {
            return false;
        }
        return !str_contains($branch, '..') && !str_contains($branch, '//');
    }

    /**
     * 在仓库目录内执行 git 命令（参数逐个转义，杜绝 shell 注入）
     *
     * @param array<int, string> $args
     * @return array{0: bool, 1: string, 2: string} [是否成功, stdout, stderr]
     */
    private function exec(array $args, string $root): array
    {
        $cmdLine = 'git';
        foreach ($args as $arg) {
            $cmdLine .= ' ' . escapeshellarg($arg);
        }

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($cmdLine, $descriptors, $pipes, $root);
        if (!is_resource($process)) {
            return [false, '', 'Git 进程启动失败'];
        }
        fclose($pipes[0]);
        $stdout = trim((string) stream_get_contents($pipes[1]));
        $stderr = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [$exitCode === 0, $stdout, $stderr];
    }
}