<?php

namespace App\Apps\CmsproAidev\Services\Tools;

use App\Apps\CmsproAidev\Services\CodeIndexService;

/**
 * 代码搜索工具（自 ToolService 拆出，优化点 6 纯重构）
 *
 * code_search：符号模式查代码索引（索引无结果回退文本搜索）、
 * 正则模式（须带分隔符）、纯文本 strpos，递归搜索含项目根回退。
 */
class CodeSearchTool
{
    /**
     * 在文件内容中搜索指定文本；symbol=true 时优先走代码符号索引快速定位
     */
    public function executeCodeSearch(string $rootPath, array $arguments, ?int $projectId = null): array
    {
        $query = $arguments['query'] ?? '';
        $filePattern = $arguments['file_pattern'] ?? '';
        $useRegex = !empty($arguments['regex']);
        $useSymbol = !empty($arguments['symbol']);

        if (empty($query)) {
            return ['success' => false, 'error' => '搜索内容不能为空'];
        }

        // 符号模式：查代码索引（类/接口/Trait/方法/常量），索引无结果回退文本搜索
        if ($useSymbol) {
            $symbols = app(CodeIndexService::class)->searchSymbols($projectId, $query, 30);
            if (!empty($symbols)) {
                return ['success' => true, 'mode' => 'symbol', 'results' => $symbols, 'count' => count($symbols)];
            }
        }

        // 正则模式：预校验 pattern 有效性（须含分隔符，如 /pattern/）
        if ($useRegex && @preg_match($query, '') === false) {
            return ['success' => false, 'error' => '无效的正则表达式（须带分隔符，如 /function\s+\w+/）'];
        }

        $results = [];
        $limit = 30;
        $excludeDirs = ['.git', 'vendor', 'node_modules', 'storage'];

        $this->searchCodeRecursive($rootPath, $query, $useRegex, $filePattern, $excludeDirs, $results, '', $limit);

        // 当前搜索根（项目目录）无结果时，自动扩大到项目根
        if (count($results) === 0) {
            $baseReal = realpath(base_path());
            if ($baseReal !== false && realpath($rootPath) !== $baseReal) {
                $this->searchCodeRecursive($baseReal, $query, $useRegex, $filePattern, $excludeDirs, $results, '', $limit);
            }
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }
    /**
     * 递归搜索代码内容（纯文本 strpos 或正则 preg_match）
     */
    private function searchCodeRecursive(
        string $dir,
        string $query,
        bool $useRegex,
        string $filePattern,
        array $excludeDirs,
        array &$results,
        string $relativePath,
        int $limit
    ): void {
        if (count($results) >= $limit) {
            return;
        }

        $items = scandir($dir);
        foreach ($items as $item) {
            if (count($results) >= $limit) {
                return;
            }
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            if (is_dir($fullPath)) {
                if (in_array($item, $excludeDirs)) {
                    continue;
                }
                $this->searchCodeRecursive($fullPath, $query, $useRegex, $filePattern, $excludeDirs, $results, $relPath, $limit);
                continue;
            }

            // 文件名过滤
            if (!empty($filePattern) && !fnmatch($filePattern, $item)) {
                continue;
            }

            // 跳过1MB以上文件
            if (filesize($fullPath) > 1048576) {
                continue;
            }

            // 搜索文件内容
            $content = file_get_contents($fullPath);
            $lines = explode("\n", $content);
            foreach ($lines as $lineNum => $line) {
                if (count($results) >= $limit) {
                    return;
                }
                $matched = $useRegex
                    ? @preg_match($query, $line) === 1
                    : strpos($line, $query) !== false;
                if ($matched) {
                    $results[] = [
                        'path' => $relPath,
                        'line_number' => $lineNum + 1,
                        'line_content' => trim($line),
                    ];
                }
            }
        }
    }}
