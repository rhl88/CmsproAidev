<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\CodeSymbol;
use Illuminate\Support\Facades\Log;

/**
 * 代码符号索引服务（v2.11.0 轻量代码索引）
 *
 * 职责：
 * 1. 扫描项目 PHP 文件，提取类/接口/Trait/枚举/方法/常量符号定义（名称、签名、行号）；
 * 2. 写入 code_index 表，供 code_search symbol 模式快速定位，避免逐文件全文扫描；
 * 3. 工具写入（file_write/edit_file）后增量更新单文件索引，删除文件时同步清理。
 */
class CodeIndexService
{
    /** 扫描时排除的目录 */
    private const EXCLUDE_DIRS = ['.git', 'vendor', 'node_modules', 'storage'];

    /** 单文件最大索引行数（防超大文件拖垮解析） */
    private const MAX_FILE_LINES = 8000;

    public function __construct(protected ProjectService $projectService) {}

    /**
     * 全量重建项目符号索引
     *
     * @return array ['success' => bool, 'message' => string, 'files' => int, 'symbols' => int]
     */
    public function rebuildProject(int $projectId): array
    {
        $rootPath = $this->projectService->getAppRootPath($projectId);
        if ($rootPath === null) {
            return ['success' => false, 'message' => '项目应用目录不存在', 'files' => 0, 'symbols' => 0];
        }

        try {
            CodeSymbol::where('project_id', $projectId)->delete();

            $fileCount = 0;
            $symbolCount = 0;
            $this->scanDirectory($rootPath, '', $projectId, $fileCount, $symbolCount);

            return [
                'success' => true,
                'message' => sprintf('索引重建完成：%d 个文件，%d 个符号', $fileCount, $symbolCount),
                'files' => $fileCount,
                'symbols' => $symbolCount,
            ];
        } catch (\Throwable $e) {
            Log::error('代码索引重建失败', ['project_id' => $projectId, 'error' => $e->getMessage()]);
            return ['success' => false, 'message' => '索引重建失败：' . $e->getMessage(), 'files' => 0, 'symbols' => 0];
        }
    }

    /**
     * 索引单个文件（写入钩子：file_write/edit_file 成功后调用）
     *
     * @param string $relativePath 相对项目应用根的路径（正斜杠）
     * @return int 本次写入的符号数
     */
    public function indexFile(int $projectId, string $relativePath): int
    {
        if (!str_ends_with(strtolower($relativePath), '.php')) {
            return 0;
        }
        $rootPath = $this->projectService->getAppRootPath($projectId);
        if ($rootPath === null) {
            return 0;
        }
        $fullPath = $rootPath . '/' . $relativePath;
        if (!is_file($fullPath)) {
            return 0;
        }

        CodeSymbol::where('project_id', $projectId)
            ->where('file_path', $relativePath)
            ->delete();

        return $this->indexPhpFile($fullPath, $relativePath, $projectId);
    }

    /**
     * 删除文件的符号记录（file_delete 钩子）
     */
    public function removeFile(int $projectId, string $relativePath): void
    {
        CodeSymbol::where('project_id', $projectId)
            ->where('file_path', $relativePath)
            ->delete();
    }

    /**
     * 按符号名称/签名模糊检索（symbol 模式入口）
     *
     * @return array 每项包含 symbol_type/symbol_name/signature/file_path/line_no
     */
    public function searchSymbols(?int $projectId, string $query, int $limit = 30): array
    {
        if ($query === '') {
            return [];
        }

        $search = CodeSymbol::query()
            ->where('symbol_name', 'like', "%{$query}%")
            ->orderBy('symbol_name')
            ->limit($limit);

        if ($projectId !== null && $projectId > 0) {
            $search->where('project_id', $projectId);
        }

        return $search->get(['symbol_type', 'symbol_name', 'signature', 'file_path', 'line_no'])
            ->map(fn (CodeSymbol $row) => [
                'symbol_type' => $row->symbol_type,
                'symbol_name' => $row->symbol_name,
                'signature' => $row->signature,
                'file_path' => $row->file_path,
                'line_no' => $row->line_no,
            ])
            ->all();
    }

    /**
     * 递归扫描目录并索引全部 PHP 文件
     */
    private function scanDirectory(string $dir, string $relativePath, int $projectId, int &$fileCount, int &$symbolCount): void
    {
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || in_array($item, self::EXCLUDE_DIRS, true)) {
                continue;
            }
            $fullPath = $dir . '/' . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;
            if (is_dir($fullPath)) {
                $this->scanDirectory($fullPath, $relPath, $projectId, $fileCount, $symbolCount);
            } elseif (str_ends_with(strtolower($item), '.php')) {
                $fileCount++;
                $symbolCount += $this->indexPhpFile($fullPath, $relPath, $projectId);
            }
        }
    }

    /**
     * 解析单个 PHP 文件并写入符号记录（正则提取，轻量无依赖）
     *
     * @return int 提取到的符号数
     */
    private function indexPhpFile(string $fullPath, string $relativePath, int $projectId): int
    {
        $content = (string) file_get_contents($fullPath);
        if ($content === '') {
            return 0;
        }

        $lines = explode("\n", $content);
        if (count($lines) > self::MAX_FILE_LINES) {
            $lines = array_slice($lines, 0, self::MAX_FILE_LINES);
        }

        $symbols = [];
        $lineNo = 0;
        foreach ($lines as $line) {
            $lineNo++;
            $line = trim($line);

            // 类/接口/Trait/枚举定义
            if (preg_match('/^(?:abstract\s+|final\s+)?(class|interface|trait|enum)\s+(\w+)/i', $line, $m)) {
                $symbols[] = ['type' => strtolower($m[1]), 'name' => $m[2], 'signature' => mb_substr($line, 0, 900), 'line' => $lineNo];
                continue;
            }

            // 方法定义（含可见性/静态）
            if (preg_match('/^(?:public|protected|private)\s+(?:static\s+)?function\s+(\w+)/i', $line, $m)) {
                $symbols[] = ['type' => 'method', 'name' => $m[1], 'signature' => mb_substr($line, 0, 900), 'line' => $lineNo];
                continue;
            }

            // 类常量定义
            if (preg_match('/^(?:public|protected|private)\s+const\s+(\w+)/i', $line, $m)) {
                $symbols[] = ['type' => 'const', 'name' => $m[1], 'signature' => mb_substr($line, 0, 900), 'line' => $lineNo];
            }
        }

        if (!empty($symbols)) {
            $now = now();
            $batch = array_map(static function (array $sym) use ($projectId, $relativePath, $now) {
                return [
                    'project_id' => $projectId,
                    'file_path' => $relativePath,
                    'symbol_type' => $sym['type'],
                    'symbol_name' => $sym['name'],
                    'signature' => $sym['signature'],
                    'line_no' => $sym['line'],
                    'create_time' => $now,
                    'update_time' => $now,
                ];
            }, $symbols);
            CodeSymbol::insert($batch);
        }

        return count($symbols);
    }
}