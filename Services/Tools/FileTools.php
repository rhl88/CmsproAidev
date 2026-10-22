<?php

namespace App\Apps\CmsproAidev\Services\Tools;

use App\Apps\CmsproAidev\Services\DiffService;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Apps\CmsproAidev\Support\ToolPathResolver;

/**
 * 文件类工具执行器（自 ToolService 拆出，优化点 6 纯重构）
 *
 * 覆盖：file_search / file_read / file_write / edit_file / file_delete /
 * list_directory / parse_file / get_diagnostics 及其全部私有辅助。
 * 路径安全统一经 ToolPathResolver，编辑定位经 EditMatcher。
 */
class FileTools
{
    public function __construct(
        private ToolPathResolver $paths,
        private EditMatcher $matcher,
    ) {
    }

    /**
     * 搜索文件名
     */
    public function executeFileSearch(string $rootPath, array $arguments): array
    {
        $keyword = $arguments['keyword'] ?? '';
        if (empty($keyword)) {
            return ['success' => false, 'error' => '搜索关键词不能为空'];
        }

        $results = [];
        $limit = 20;
        $useGlob = !empty($arguments['use_glob']);
        $keywordLower = strtolower($keyword);
        $this->searchFilesRecursive($rootPath, $keywordLower, $results, '', $limit, $useGlob);

        // 当前搜索根（项目目录）无结果时，自动扩大到项目根（覆盖 docs/ 等文档检索）
        if (count($results) === 0) {
            $baseReal = realpath(base_path());
            if ($baseReal !== false && realpath($rootPath) !== $baseReal) {
                $this->searchFilesRecursive($baseReal, $keywordLower, $results, '', $limit, $useGlob);
            }
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }
    /**
     * 递归搜索文件
     */
    private function searchFilesRecursive(string $dir, string $keyword, array &$results, string $relativePath, int $limit, bool $useGlob = false): void
    {
        if (count($results) >= $limit) {
            return;
        }

        $items = @scandir($dir);
        if ($items === false) {
            return;
        }
        $excludeDirs = ['.git', 'vendor', 'node_modules', 'storage'];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            if (is_dir($fullPath)) {
                if (in_array($item, $excludeDirs, true)) {
                    continue;
                }
                $this->searchFilesRecursive($fullPath, $keyword, $results, $relPath, $limit, $useGlob);
            } else {
                $matched = $useGlob
                    ? fnmatch($keyword, $item)
                    : stripos($item, $keyword) !== false;
                if ($matched) {
                    $results[] = [
                        'path' => $relPath,
                        'name' => $item,
                        'is_dir' => false,
                    ];
                    if (count($results) >= $limit) {
                        return;
                    }
                }
            }
        }
    }
    /**
     * 读取文件内容
     */
    public function executeFileRead(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }

        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        if ($this->paths->isSensitiveFile($fullPath)) {
            return ['success' => false, 'error' => '该文件包含敏感信息，禁止读取'];
        }

        $fileSize = filesize($fullPath);
        $offset = isset($arguments['offset']) ? max(1, (int) $arguments['offset']) : null;
        $limit = isset($arguments['limit']) ? max(1, min(2000, (int) $arguments['limit'])) : null;
        $sliced = $offset !== null || $limit !== null;

        if ($sliced) {
            // 分段模式：按行读取（SplFileObject seek），支持大文件，不受 1MB 限制
            $lines = [];
            $totalLines = 0;
            $file = new \SplFileObject($fullPath, 'r');
            $rawLines = [];
            foreach ($file as $line) {
                $rawLines[] = $line;
            }
            // SplFileObject 对以换行结尾的文件会多迭代出一个空条目，剔除之（中间空行是 "\n" 不受影响）
            if (count($rawLines) > 0 && $rawLines[count($rawLines) - 1] === '') {
                array_pop($rawLines);
            }
            foreach ($rawLines as $i => $line) {
                $totalLines = $i + 1;
                $lineNo = $totalLines;
                if ($offset !== null && $lineNo < $offset) {
                    continue;
                }
                if ($limit !== null && count($lines) >= $limit) {
                    continue;
                }
                $lines[$lineNo] = rtrim($line, "\r\n");
            }
            $startLine = $offset ?? 1;
            $endLine = $lines === [] ? max(0, $startLine - 1) : max(array_keys($lines));
            $hasMore = $endLine < $totalLines;
            $numbered = $this->formatNumberedLines($lines);
        } else {
            // 全文模式：保留 1MB 上限
            if ($fileSize > 1048576) {
                return ['success' => false, 'error' => '文件超过1MB，请用 offset/limit 参数分段读取'];
            }
            $raw = file_get_contents($fullPath);
            $allLines = $raw === '' ? [] : explode("\n", rtrim($raw, "\n"));
            $totalLines = count($allLines);
            $lines = [];
            foreach ($allLines as $i => $line) {
                $lines[$i + 1] = $line;
            }
            $startLine = 1;
            $endLine = $totalLines;
            $hasMore = false;
            $numbered = $this->formatNumberedLines($lines);
        }

        return [
            'success' => true,
            'path' => $path,
            'content' => $numbered,
            'size' => $fileSize,
            'total_lines' => $totalLines,
            'start_line' => $startLine,
            'end_line' => $endLine,
            'has_more' => $hasMore,
        ];
    }
    /**
     * 行集合格式化为带行号文本（行号右对齐 + → 分隔，与 TRAE Read 一致）
     *
     * @param array<int, string> $lines 行号 => 行内容
     */
    private function formatNumberedLines(array $lines): string
    {
        if ($lines === []) {
            return '';
        }
        $maxWidth = strlen((string) max(array_keys($lines)));
        $out = [];
        foreach ($lines as $no => $text) {
            $out[] = str_pad((string) $no, $maxWidth, ' ', STR_PAD_LEFT) . "\u{2192}" . $text;
        }
        return implode("\n", $out);
    }
    /**
     * 写入文件（仅限 app/Apps/ 目录）
     */
    public function executeFileWrite(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';

        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if (!array_key_exists('content', $arguments)) {
            return ['success' => false, 'error' => '文件内容不能为空'];
        }
        $content = $arguments['content'];

        // 校验路径必须在 app/Apps/ 目录下
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }

        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null) {
            return ['success' => false, 'error' => '非法文件路径'];
        }

        // 二次校验：写入路径必须在 app/Apps/ 下
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能写入 app/Apps/ 目录下的文件'];
        }

        // 自我保护：禁止修改 AI 助手自身应用（CmsproAidev），防止 AI 破坏自己的工具体系
        if ($this->paths->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止修改 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件，自身功能调整需人工在代码库中完成'];
        }

        // 备份已有文件，并统计变更行数（create：全增行；update：对比旧内容）
        $backup = null;
        $linesAdded = 0;
        $linesDeleted = 0;
        if (file_exists($fullPath)) {
            $oldContent = file_get_contents($fullPath);
            $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
            copy($fullPath, $backupPath);
            $backup = $backupPath;

            $lineStats = app(DiffService::class)->countChanges((string) $oldContent, (string) $content);
            $linesAdded = $lineStats['lines_added'];
            $linesDeleted = $lineStats['lines_deleted'];
        } else {
            $lineStats = app(DiffService::class)->countChanges('', (string) $content);
            $linesAdded = $lineStats['lines_added'];
        }

        // 创建不存在的目录
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($fullPath, $content);

        return [
            'success' => true,
            'path' => $path,
            'size' => strlen($content),
            'backup' => $backup,
            'lines_added' => $linesAdded,
            'lines_deleted' => $linesDeleted,
        ];
    }
    /**
     * 局部编辑文件（str_replace 精确替换，仅限 app/Apps/ 目录）
     *
     * old_string 须唯一匹配（多处匹配报错，需更长上下文或 replace_all）；
     * 编辑前自动备份并统计变更行数（与 file_write 同构，支持 Diff 回滚）
     */
    public function executeEditFile(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        $oldString = (string) ($arguments['old_string'] ?? '');
        $newString = (string) ($arguments['new_string'] ?? '');
        $replaceAll = !empty($arguments['replace_all']);

        if ($path === '') {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if ($oldString === '') {
            return ['success' => false, 'error' => 'old_string 不能为空'];
        }

        // 路径与权限校验：与 file_write 完全一致（app/Apps/ 边界 + 自我保护）
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }
        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能编辑 app/Apps/ 目录下的文件'];
        }
        if ($this->paths->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止修改 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件'];
        }

        // 匹配定位：精确匹配 → 模糊回退链（行trim / 块锚定 / 空白归一）
        $oldContent = file_get_contents($fullPath);
        $located = null;
        foreach (['exact', 'line_trim', 'block_anchor', 'whitespace_normalized'] as $strategy) {
            $spans = $this->matcher->locateEditSpans($oldContent, $oldString, $strategy);
            if ($spans !== []) {
                $located = ['strategy' => $strategy, 'spans' => $spans];
                break;
            }
        }
        if ($located === null) {
            return ['success' => false, 'error' => '未找到 old_string（已依次尝试精确匹配与模糊匹配：行trim/块锚定/空白归一均未命中。请核对文件当前内容，注意行号前缀不应包含在 old_string 中）'];
        }
        $occurrences = count($located['spans']);
        if ($occurrences > 1 && !$replaceAll) {
            return ['success' => false, 'error' => "old_string 在文件中匹配 {$occurrences} 处（策略：{$located['strategy']}），无法唯一定位。请扩大上下文使其唯一，或设置 replace_all=true"];
        }

        // 备份 + 变更行数统计
        $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
        copy($fullPath, $backupPath);

        // 从后往前逐区间替换，保证偏移量不因前序替换失效
        $newContent = $oldContent;
        foreach (array_reverse($located['spans']) as [$spanStart, $spanLen]) {
            $newContent = substr_replace($newContent, $newString, $spanStart, $spanLen);
        }

        $lineStats = app(DiffService::class)->countChanges($oldContent, $newContent);
        file_put_contents($fullPath, $newContent);

        return [
            'success' => true,
            'path' => $path,
            'occurrences' => $occurrences,
            'match_strategy' => $located['strategy'],
            'backup' => $backupPath,
            'lines_added' => $lineStats['lines_added'],
            'lines_deleted' => $lineStats['lines_deleted'],
            'size' => strlen($newContent),
        ];
    }
    /**
     * 列出目录下的文件和子目录（一级）
     */
    public function executeListDirectory(string $rootPath, array $arguments): array
    {
        $relativePath = $arguments['path'] ?? '';
        $targetPath = $relativePath === '' ? $rootPath : $this->paths->resolveSecurePath($rootPath, $relativePath);

        if ($targetPath === null || !is_dir($targetPath)) {
            return ['success' => false, 'error' => '目录不存在或路径非法'];
        }

        $results = [];
        $items = scandir($targetPath);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $targetPath . DIRECTORY_SEPARATOR . $item;
            $itemRelPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            $results[] = [
                'name' => $item,
                'path' => $itemRelPath,
                'is_dir' => is_dir($fullPath),
                'size' => is_file($fullPath) ? filesize($fullPath) : null,
            ];
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }
    /**
     * 删除文件（仅限 app/Apps/ 目录，仅文件，删除前备份）
     */
    public function executeFileDelete(string $rootPath, array $arguments): array
    {
        // 兼容单文件 path 与批量 paths（去重合并）
        $paths = [];
        if (isset($arguments['path']) && is_string($arguments['path']) && $arguments['path'] !== '') {
            $paths[] = $arguments['path'];
        }
        if (array_key_exists('paths', $arguments)) {
            if (!is_array($arguments['paths'])) {
                return ['success' => false, 'error' => 'paths 必须为字符串数组'];
            }
            foreach ($arguments['paths'] as $batchPath) {
                if (is_string($batchPath) && $batchPath !== '') {
                    $paths[] = $batchPath;
                }
            }
        }
        $paths = array_values(array_unique($paths));
        if ($paths === []) {
            return ['success' => false, 'error' => '文件路径不能为空（传 path 删除单个文件，或传 paths 数组批量删除）'];
        }
        if (count($paths) > 50) {
            return ['success' => false, 'error' => '单次最多删除 50 个文件，请分批操作'];
        }

        // 单文件：保持原有响应结构（含具体错误信息）
        if (count($paths) === 1) {
            return $this->deleteSingleFile($rootPath, $paths[0]);
        }

        // 批量：逐个删除并汇总，单个失败不中断其余文件
        $results = [];
        $deletedCount = 0;
        $failedCount = 0;
        $linesDeleted = 0;
        foreach ($paths as $batchPath) {
            $single = $this->deleteSingleFile($rootPath, $batchPath);
            if (!empty($single['success'])) {
                $deletedCount++;
                $linesDeleted += (int) ($single['lines_deleted'] ?? 0);
            } else {
                $failedCount++;
            }
            $results[] = $single;
        }

        $result = [
            'success' => $failedCount === 0,
            'paths' => $paths,
            'deleted_count' => $deletedCount,
            'failed_count' => $failedCount,
            'lines_deleted' => $linesDeleted,
            'results' => $results,
        ];
        if ($failedCount > 0) {
            $result['error'] = "{$failedCount} 个文件删除失败，详见 results";
        }
        return $result;
    }
    /**
     * 删除单个文件：路径校验（app/Apps/ 边界 + 自我保护）→ 备份 → 删除 → 行数统计
     */
    private function deleteSingleFile(string $rootPath, string $path): array
    {
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }

        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        // 二次校验：删除路径必须在 app/Apps/ 下
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能删除 app/Apps/ 目录下的文件'];
        }

        // 自我保护：禁止删除 AI 助手自身应用（CmsproAidev）的任何文件
        if ($this->paths->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止删除 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件，自身功能调整需人工在代码库中完成'];
        }

        // 删除前备份，并统计被删除的行数
        $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
        copy($fullPath, $backupPath);

        $lineStats = app(DiffService::class)->countChanges((string) file_get_contents($fullPath), '');

        if (!unlink($fullPath)) {
            return ['success' => false, 'error' => '文件删除失败'];
        }

        return [
            'success' => true,
            'path' => $path,
            'backup' => $backupPath,
            'lines_added' => 0,
            'lines_deleted' => $lineStats['lines_deleted'],
        ];
    }
    /**
     * PHP 语法检查（php -l 独立进程）
     *
     * 写入/编辑 PHP 文件后的毫秒级快速反馈：解析错误输出中的行号与错误描述
     */
    public function executeGetDiagnostics(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if ($path === '') {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if (!preg_match('/\.php$/i', $path)) {
            return ['success' => false, 'error' => '仅支持检查 .php 文件'];
        }

        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        $phpBinary = PHP_BINARY ?: 'php';
        $output = [];
        $exitCode = 0;
        exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($fullPath) . ' 2>&1', $output, $exitCode);
        $message = trim(implode("\n", $output));

        if ($exitCode === 0) {
            return ['success' => true, 'ok' => true, 'message' => $message];
        }

        // 解析错误行号（PHP 输出格式：... in <file> on line <N>）
        $errorLine = null;
        if (preg_match('/on line (\d+)/', $message, $m)) {
            $errorLine = (int) $m[1];
        }
        // 错误信息去掉绝对路径前缀，只保留相对路径与错误描述
        $message = str_replace($fullPath, $path, $message);

        return [
            'success' => true,
            'ok' => false,
            'error_message' => $message,
            'error_line' => $errorLine,
        ];
    }
    /**
     * 解析结构化文件（JSON 结构 / Markdown 大纲 / CSV 表格）
     */
    public function executeParseFile(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }

        $fullPath = $this->paths->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }
        if ($this->paths->isSensitiveFile($fullPath)) {
            return ['success' => false, 'error' => '该文件包含敏感信息，禁止读取'];
        }

        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        return match ($extension) {
            'php' => $this->parsePhpFile($fullPath, $path),
            'json' => $this->parseJsonFile($fullPath, $path),
            'md' => $this->parseMarkdownFile($fullPath, $path),
            'csv' => $this->parseCsvFile($fullPath, $path),
            default => ['success' => false, 'error' => '不支持的文件类型，仅支持 .php/.json/.md/.csv'],
        };
    }
    /**
     * 解析 PHP 文件：返回命名空间、use 导入、类/接口/枚举/trait 与公开方法签名
     */
    private function parsePhpFile(string $fullPath, string $path): array
    {
        $content = file_get_contents($fullPath);
        if ($content === false) {
            return ['success' => false, 'error' => '文件读取失败'];
        }

        $structure = [
            'namespace' => null,
            'uses' => [],
            'declarations' => [],
        ];

        if (preg_match('/^\s*namespace\s+([\w\\\\]+)\s*;/m', $content, $nsMatch)) {
            $structure['namespace'] = $nsMatch[1];
        }

        preg_match_all('/^\s*use\s+([\w\\\\]+(?:\s+as\s+\w+)?)\s*;/m', $content, $useMatches);
        $structure['uses'] = $useMatches[1] ?? [];

        // 类/接口/枚举/trait 声明（含继承与实现）
        preg_match_all(
            '/^\s*(?:abstract\s+|final\s+|readonly\s+)*(class|interface|enum|trait)\s+(\w+)([^\{]*)/m',
            $content,
            $declMatches,
            PREG_SET_ORDER
        );
        foreach ($declMatches as $decl) {
            $declaration = [
                'type' => $decl[1],
                'name' => $decl[2],
                'extends' => null,
                'implements' => [],
                'methods' => [],
            ];
            $signaturePart = trim(preg_replace('/\s+/', ' ', $decl[3]));
            if (preg_match('/extends\s+([\w\\\\]+)/', $signaturePart, $extMatch)) {
                $declaration['extends'] = $extMatch[1];
            }
            if (preg_match('/implements\s+([\w\\\\,\s]+)/', $signaturePart, $implMatch)) {
                $declaration['implements'] = array_map('trim', explode(',', $implMatch[1]));
            }

            // 方法签名（可见性修饰的 function）
            preg_match_all(
                '/^\s*(?:public|protected|private)(?:\s+static(?:\s+final|\s+abstract)?|\s+final|\s+abstract)*\s+function\s+(\w+)\s*\(([^)]*)\)/m',
                $content,
                $methodMatches,
                PREG_SET_ORDER
            );
            foreach ($methodMatches as $method) {
                $declaration['methods'][] = [
                    'name' => $method[1],
                    'params' => trim(preg_replace('/\s+/', ' ', $method[2])),
                ];
            }
            $structure['declarations'][] = $declaration;
        }

        return [
            'success' => true,
            'path' => $path,
            'type' => 'php',
            'structure' => $structure,
        ];
    }
    /**
     * 解析 JSON 文件：校验合法性并返回结构摘要
     */
    private function parseJsonFile(string $fullPath, string $path): array
    {
        $content = file_get_contents($fullPath);
        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['success' => false, 'error' => 'JSON 解析失败：' . json_last_error_msg()];
        }
        return [
            'success' => true,
            'path' => $path,
            'type' => 'json',
            'structure' => $data,
        ];
    }
    /**
     * 解析 Markdown 文件：返回标题大纲与统计信息
     */
    private function parseMarkdownFile(string $fullPath, string $path): array
    {
        $lines = explode("\n", file_get_contents($fullPath));
        $headings = [];
        foreach ($lines as $lineNum => $line) {
            if (preg_match('/^(#{1,6})\s+(.+?)\s*$/', $line, $m)) {
                $headings[] = [
                    'level' => strlen($m[1]),
                    'text' => $m[2],
                    'line' => $lineNum + 1,
                ];
            }
        }
        return [
            'success' => true,
            'path' => $path,
            'type' => 'markdown',
            'headings' => $headings,
            'total_lines' => count($lines),
        ];
    }
    /**
     * 解析 CSV 文件：返回表格数据（前 100 行）
     */
    private function parseCsvFile(string $fullPath, string $path): array
    {
        $rows = [];
        $handle = fopen($fullPath, 'r');
        if ($handle === false) {
            return ['success' => false, 'error' => '文件打开失败'];
        }
        while (($row = fgetcsv($handle)) !== false && count($rows) < ToolService::DB_MAX_ROWS) {
            $rows[] = $row;
        }
        fclose($handle);
        return [
            'success' => true,
            'path' => $path,
            'type' => 'csv',
            'headers' => $rows[0] ?? [],
            'rows' => array_slice($rows, 1),
            'row_count' => max(0, count($rows) - 1),
        ];
    }}
