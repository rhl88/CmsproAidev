<?php

namespace App\Apps\CmsproAidev\Services;

/**
 * Git 工作树隔离服务（v2.11.0）
 * 基于项目应用目录的独立 Git 仓库提供分支管理：状态查询、切换、新建
 * v2.12.0 新增受控提交（git_commit 工具）：逐文件暂存 + 规范提交信息校验，不提供 push
 */
class GitService
{
    /** 分支名最大长度（git ref 规范约束） */
    private const MAX_BRANCH_LENGTH = 100;

    /** 单次提交最大文件数（防误操作批量带入无关文件） */
    private const MAX_COMMIT_FILES = 50;

    /** 提交信息最大长度（subject 过长说明信息不聚焦） */
    private const MAX_COMMIT_MESSAGE_LENGTH = 200;

    /**
     * 提交类型白名单（CMSPRO 规范：type(scope): subject）
     */
    private const COMMIT_TYPES = ['feat', 'fix', 'docs', 'style', 'refactor', 'perf', 'test', 'chore', 'revert'];

    /**
     * 提交信息格式：type(scope): subject
     * scope 允许小写字母/数字/点/连字符/下划线/逗号（多 scope 逗号分隔，如 docs(rules,skills)）
     */
    private const COMMIT_MESSAGE_PATTERN = '/^(feat|fix|docs|style|refactor|perf|test|chore|revert)\([a-z0-9._\-,]+\): \S.+/u';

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
     * 受控提交（git_commit 工具入口）：解析项目仓库根后执行提交
     *
     * @param array<int, string> $paths 本次改动涉及的具体文件路径（相对应用目录，禁止一次性全量提交）
     * @param string $message 提交信息（type(scope): subject 中文格式）
     * @return array{success: bool, message: string, commit?: string, branch?: string, files?: int}
     */
    public function commit(int $projectId, array $paths, string $message): array
    {
        [$root, $error] = $this->resolveRepoRoot($projectId);
        if ($error !== null) {
            return ['success' => false, 'message' => $error];
        }
        return $this->commitInRepo($root, $paths, $message);
    }

    /**
     * 在指定仓库根执行受控提交
     *
     * 安全约束：
     * 1. 仅暂存显式列出的文件（逐个 git add -- <path>，杜绝 git add -A / .）；
     * 2. 路径必须为仓库内相对路径：拒绝路径穿越（..）、绝对路径、盘符，防止提交仓库外文件；
     * 3. 提交信息强制 type(scope): subject 格式（类型白名单 + 正则校验），不符合 CMSPRO 规范一律拒绝；
     * 4. 仅 commit 不 push（push 须经用户确认，不纳入工具能力）。
     *
     * @param array<int, string> $paths
     * @return array{success: bool, message: string, commit?: string, branch?: string, files?: int}
     */
    public function commitInRepo(string $root, array $paths, string $message): array
    {
        // 0. 仓库前置校验（直接指定根目录调用时兜底）
        if (!is_dir($root . DIRECTORY_SEPARATOR . '.git')) {
            return ['success' => false, 'message' => '应用目录不是 Git 仓库'];
        }

        // 1. 文件清单校验
        $paths = array_values(array_unique(array_filter(array_map('trim', $paths), fn ($p) => $p !== '')));
        if ($paths === []) {
            return ['success' => false, 'message' => '文件路径清单不能为空：须列出本次改动涉及的具体文件，禁止全量提交'];
        }
        if (count($paths) > self::MAX_COMMIT_FILES) {
            return ['success' => false, 'message' => '单次提交文件数超过上限（' . self::MAX_COMMIT_FILES . '），请按需求拆分为多次原子提交'];
        }
        foreach ($paths as $path) {
            if (!$this->isValidRepoPath($root, $path)) {
                return ['success' => false, 'message' => '文件路径不合法：' . $path . '（须为仓库内已存在的相对路径，禁止 .. 穿越、绝对路径与盘符）'];
            }
        }

        // 2. 提交信息格式校验（CMSPRO 规范：type(scope): subject）
        $message = trim($message);
        if ($message === '' || mb_strlen($message) > self::MAX_COMMIT_MESSAGE_LENGTH) {
            return ['success' => false, 'message' => '提交信息不能为空且长度不超过 ' . self::MAX_COMMIT_MESSAGE_LENGTH . ' 字符'];
        }
        if (!preg_match(self::COMMIT_MESSAGE_PATTERN, $message)) {
            return ['success' => false, 'message' => '提交信息不符合规范：须为 type(scope): subject 中文格式，type 取值 ' . implode('/', self::COMMIT_TYPES) . '（如 feat(demo): 新增项目标签筛选功能）'];
        }

        // 3. 逐文件暂存（-- 分隔符防路径被解析为 git 选项）
        foreach ($paths as $path) {
            [$ok, , $err] = $this->exec(['add', '--', $path], $root);
            if (!$ok) {
                return ['success' => false, 'message' => '暂存失败（' . $path . '）：' . $err];
            }
        }

        // 4. 提交
        [$ok, $out, $err] = $this->exec(['commit', '-m', $message], $root);
        if (!$ok) {
            return ['success' => false, 'message' => '提交失败：' . ($err !== '' ? $err : $out)];
        }

        // 5. 读取提交哈希与当前分支
        [, $hash] = $this->exec(['rev-parse', '--short', 'HEAD'], $root);
        [, $branch] = $this->exec(['rev-parse', '--abbrev-ref', 'HEAD'], $root);

        return [
            'success' => true,
            'message' => '已提交 ' . count($paths) . ' 个文件到分支 ' . $branch,
            'commit' => $hash,
            'branch' => $branch,
            'files' => count($paths),
        ];
    }

    /**
     * 提交路径合法性校验：仓库内已存在的文件相对路径
     * 拒绝 .. 穿越、绝对路径、盘符（Windows），文件必须已存在（由 file_write/edit_file 等工具产出）
     */
    private function isValidRepoPath(string $root, string $path): bool
    {
        if ($path === '' || strlen($path) > 500) {
            return false;
        }
        // 归一化分隔符后统一校验（兼容 AI 传入 Windows 反斜杠风格）
        $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);
        if (str_contains($normalized, '..') || preg_match('/^[A-Za-z]:/', $path) || str_starts_with($path, '/')) {
            return false;
        }
        $fullPath = $root . DIRECTORY_SEPARATOR . $normalized;
        return is_file($fullPath);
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