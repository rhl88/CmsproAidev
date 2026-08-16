<?php

namespace App\Apps\CmsproAidev\Services;

/**
 * 行级 Diff 服务
 *
 * 职责：
 * 1. diff()：生成逐行对比结果（LCS 算法，SplFixedArray 降低内存占用），供前端渲染 diff 视图；
 * 2. countChanges()：仅计算增删行数（两行滚动数组，O(min(n,m)) 内存），供变更记录统计。
 *
 * 保护策略：任一侧超过 MAX_DIFF_LINES 行时降级为近似统计（差值法）并标记 approximate/truncated，
 * 避免大文件 O(n*m) 计算导致内存/时间爆炸。
 */
class DiffService
{
    /** 逐行 diff 与精确统计的最大行数（任一侧超限即降级） */
    public const MAX_DIFF_LINES = 2000;

    /**
     * 行级 LCS 对比，生成逐行 diff 结果
     *
     * @return array{
     *     rows: array<int, array{type: string, old_no: int|null, new_no: int|null, text: string}>,
     *     lines_added: int, lines_deleted: int, truncated: bool
     * }
     */
    public function diff(string $oldText, string $newText): array
    {
        $oldLines = $this->splitLines($oldText);
        $newLines = $this->splitLines($newText);
        $n = count($oldLines);
        $m = count($newLines);

        // 超限降级：仅返回统计，不生成逐行结果
        if ($n > self::MAX_DIFF_LINES || $m > self::MAX_DIFF_LINES) {
            $count = $this->countChanges($oldText, $newText);
            return [
                'rows' => [],
                'lines_added' => $count['lines_added'],
                'lines_deleted' => $count['lines_deleted'],
                'truncated' => true,
            ];
        }

        // LCS 长度表：dp[i][j] 表示 oldLines[i..] 与 newLines[j..] 的 LCS 长度
        $dp = [];
        for ($i = 0; $i <= $n; $i++) {
            $dp[$i] = new \SplFixedArray($m + 1);
        }
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $oldLines[$i] === $newLines[$j]
                    ? $dp[$i + 1][$j + 1] + 1
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }

        // 回溯生成行序列
        $rows = [];
        $linesAdded = 0;
        $linesDeleted = 0;
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($oldLines[$i] === $newLines[$j]) {
                $rows[] = ['type' => 'ctx', 'old_no' => $i + 1, 'new_no' => $j + 1, 'text' => $newLines[$j]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $rows[] = ['type' => 'del', 'old_no' => $i + 1, 'new_no' => null, 'text' => $oldLines[$i]];
                $linesDeleted++;
                $i++;
            } else {
                $rows[] = ['type' => 'add', 'old_no' => null, 'new_no' => $j + 1, 'text' => $newLines[$j]];
                $linesAdded++;
                $j++;
            }
        }
        while ($i < $n) {
            $rows[] = ['type' => 'del', 'old_no' => $i + 1, 'new_no' => null, 'text' => $oldLines[$i]];
            $linesDeleted++;
            $i++;
        }
        while ($j < $m) {
            $rows[] = ['type' => 'add', 'old_no' => null, 'new_no' => $j + 1, 'text' => $newLines[$j]];
            $linesAdded++;
            $j++;
        }

        return [
            'rows' => $rows,
            'lines_added' => $linesAdded,
            'lines_deleted' => $linesDeleted,
            'truncated' => false,
        ];
    }

    /**
     * 仅计算增删行数（LCS 长度 = 两侧行数与增删行数的公共部分）
     * 超过 MAX_DIFF_LINES*MAX_DIFF_LINES 规模时降级为差值近似
     *
     * @return array{lines_added: int, lines_deleted: int, approximate: bool}
     */
    public function countChanges(string $oldText, string $newText): array
    {
        $n = substr_count($oldText, "\n") + ($oldText === '' ? 0 : 1);
        $m = substr_count($newText, "\n") + ($newText === '' ? 0 : 1);

        // 规模超限：近似统计（差值法）
        if ($n * $m > self::MAX_DIFF_LINES * self::MAX_DIFF_LINES) {
            return [
                'lines_added' => max(0, $m - $n),
                'lines_deleted' => max(0, $n - $m),
                'approximate' => true,
            ];
        }

        // 精确 LCS 长度：两行滚动数组
        $oldLines = $this->splitLines($oldText);
        $newLines = $this->splitLines($newText);
        $n = count($oldLines);
        $m = count($newLines);

        $prev = array_fill(0, $m + 1, 0);
        $curr = array_fill(0, $m + 1, 0);
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $curr[$j] = $oldLines[$i] === $newLines[$j]
                    ? $prev[$j + 1] + 1
                    : max($prev[$j], $curr[$j + 1]);
            }
            $tmp = $prev;
            $prev = $curr;
            $curr = $tmp;
        }
        $lcs = $prev[0];

        return [
            'lines_added' => $m - $lcs,
            'lines_deleted' => $n - $lcs,
            'approximate' => false,
        ];
    }

    /**
     * 按换行切分文本为行数组（保留行内容，去掉行尾换行符；空文本返回空数组）
     *
     * @return string[]
     */
    private function splitLines(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $lines = preg_split('/\r\n|\r|\n/', $text);
        return $lines === false ? [] : $lines;
    }
}
