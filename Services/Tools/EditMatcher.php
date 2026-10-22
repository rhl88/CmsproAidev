<?php

namespace App\Apps\CmsproAidev\Services\Tools;

/**
 * 编辑模糊匹配器（自 ToolService 拆出，优化点 6 纯重构）
 *
 * edit_file 的 old_string 定位回退链（参考 baotacode/aicode）：
 * exact → line_trim → block_anchor → whitespace_normalized，
 * 策略说明见 locateEditSpans docblock。纯函数无状态。
 */
class EditMatcher
{
    /**
     * 按指定策略在内容中定位 old_string 的全部匹配区间
     *
     * 策略说明（参考 baotacode/aicode 的搜索替换回退链）：
     * - exact                精确字节匹配
     * - line_trim            逐行 strip 后相等（容忍行首缩进/行尾空白差异，缩进灵活性由此覆盖）
     * - block_anchor         首末行精确锚定 + 中间行 Levenshtein 相似度（容忍中间行轻微漂移）
     * - whitespace_normalized 空白序列归一（容忍连续空格/制表符数量差异）
     *
     * @return array<int, array{0: int, 1: int}> 匹配区间列表 [字节偏移, 长度]
     */
    public function locateEditSpans(string $content, string $oldString, string $strategy): array
    {
        if ($strategy === 'exact') {
            $spans = [];
            $len = strlen($oldString);
            $offset = 0;
            while (($pos = strpos($content, $oldString, $offset)) !== false) {
                $spans[] = [$pos, $len];
                $offset = $pos + $len;
            }
            return $spans;
        }

        [$contentLines, $lineOffsets] = $this->splitContentLines($content);
        $needleLines = explode("\n", $oldString);
        if ($needleLines !== [] && end($needleLines) === '') {
            array_pop($needleLines); // 尾部空行不参与匹配
        }
        if ($needleLines === [] || count($needleLines) > count($contentLines)) {
            return [];
        }

        if ($strategy === 'line_trim') {
            $needleCount = count($needleLines);
            $spans = [];
            for ($i = 0; $i + $needleCount <= count($contentLines); $i++) {
                $matched = true;
                for ($j = 0; $j < $needleCount; $j++) {
                    if (trim($contentLines[$i + $j]) !== trim($needleLines[$j])) {
                        $matched = false;
                        break;
                    }
                }
                if ($matched) {
                    $spans[] = $this->lineSpan($contentLines, $lineOffsets, $i, $i + $needleCount - 1);
                }
            }
            return $spans;
        }

        if ($strategy === 'block_anchor') {
            $span = $this->blockAnchorSpan($contentLines, $lineOffsets, $needleLines);
            return $span === null ? [] : [$span];
        }

        if ($strategy === 'whitespace_normalized') {
            return $this->whitespaceNormalizedSpans($contentLines, $lineOffsets, $needleLines);
        }

        return [];
    }
    /**
     * 内容按换行切分，附带每行起始字节偏移
     *
     * @return array{0: string[], 1: int[]} [行数组, 行起始偏移数组]
     */
    private function splitContentLines(string $content): array
    {
        $lines = explode("\n", $content);
        $offsets = [];
        $curr = 0;
        foreach ($lines as $line) {
            $offsets[] = $curr;
            $curr += strlen($line) + 1;
        }
        return [$lines, $offsets];
    }
    /**
     * 行区间 → 字节区间（首行行首到末行行尾，不含换行符）
     *
     * @return array{0: int, 1: int} [字节偏移, 长度]
     */
    private function lineSpan(array $lines, array $offsets, int $first, int $last): array
    {
        $start = $offsets[$first];
        $end = $offsets[$last] + strlen($lines[$last]);
        return [$start, $end - $start];
    }
    /**
     * 块锚定定位：old_string（≥3行）的首末行 strip 后在内容中精确锚定，
     * 中间行按 Levenshtein 相似度校验（均值 ≥0.3 才认可），避免误替换无关代码块
     *
     * @param string[] $contentLines 内容行数组
     * @param int[] $lineOffsets 行起始偏移数组
     * @param string[] $needleLines old_string 行数组（尾部空行已移除）
     * @return array{0: int, 1: int}|null 命中区间，未命中返回 null
     */
    private function blockAnchorSpan(array $contentLines, array $lineOffsets, array $needleLines): ?array
    {
        $needleCount = count($needleLines);
        if ($needleCount < 3) {
            return null;
        }
        $firstAnchor = trim($needleLines[0]);
        $lastAnchor = trim($needleLines[$needleCount - 1]);
        if ($firstAnchor === '' || $lastAnchor === '' || $firstAnchor === $lastAnchor) {
            return null;
        }

        // 候选区间：首行锚定后，向后找第一处末行锚定（j ≥ i+2 保证中间至少一行）
        $candidates = [];
        $contentCount = count($contentLines);
        for ($i = 0; $i < $contentCount; $i++) {
            if (trim($contentLines[$i]) !== $firstAnchor) {
                continue;
            }
            for ($j = $i + 2; $j < $contentCount; $j++) {
                if (trim($contentLines[$j]) === $lastAnchor) {
                    $candidates[] = [$i, $j];
                    break;
                }
            }
        }
        if ($candidates === []) {
            return null;
        }

        // 多候选时取中间行相似度最高者（相似度阈值 0.3，防止误替换）
        $best = null;
        $bestSimilarity = -1.0;
        foreach ($candidates as [$startLine, $endLine]) {
            $similarity = $this->blockMiddleSimilarity($contentLines, $needleLines, $startLine, $endLine);
            if ($similarity > $bestSimilarity) {
                $bestSimilarity = $similarity;
                $best = [$startLine, $endLine];
            }
        }
        if ($best === null || $bestSimilarity < 0.3) {
            return null;
        }

        return $this->lineSpan($contentLines, $lineOffsets, $best[0], $best[1]);
    }
    /**
     * 块锚定中间行相似度：首末锚行之间的行逐行 strip 后按 Levenshtein 距离计算相似度均值
     */
    private function blockMiddleSimilarity(array $contentLines, array $needleLines, int $startLine, int $endLine): float
    {
        $needleCount = count($needleLines);
        $actualCount = $endLine - $startLine + 1;
        $similarity = 0.0;
        $checked = 0;
        $limit = min($needleCount - 1, $actualCount - 1);
        for ($j = 1; $j < $limit; $j++) {
            $contentLine = trim($contentLines[$startLine + $j]);
            $needleLine = trim($needleLines[$j]);
            $maxLen = max(strlen($contentLine), strlen($needleLine));
            if ($maxLen === 0) {
                continue;
            }
            // PHP levenshtein 仅支持短字符串，超长时截断前 255 字符估算
            if ($maxLen > 255) {
                $contentLine = substr($contentLine, 0, 255);
                $needleLine = substr($needleLine, 0, 255);
                $maxLen = 255;
            }
            $checked++;
            $similarity += 1.0 - (levenshtein($contentLine, $needleLine) / $maxLen);
        }
        return $checked === 0 ? 1.0 : $similarity / $checked;
    }
    /**
     * 空白归一定位：多行 needle 按等行数窗口归一比较；单行 needle 按词序列（\s+ 间隔）行内定位
     *
     * @param string[] $contentLines 内容行数组
     * @param int[] $lineOffsets 行起始偏移数组
     * @param string[] $needleLines old_string 行数组（尾部空行已移除）
     * @return array<int, array{0: int, 1: int}> 匹配区间列表
     */
    private function whitespaceNormalizedSpans(array $contentLines, array $lineOffsets, array $needleLines): array
    {
        $normalize = function (string $text): string {
            return trim((string) preg_replace('/\s+/', ' ', $text));
        };

        // 多行：等行数窗口，归一化后整体相等
        if (count($needleLines) > 1) {
            $normalizedNeedle = $normalize(implode("\n", $needleLines));
            $spans = [];
            $needleCount = count($needleLines);
            for ($i = 0; $i + $needleCount <= count($contentLines); $i++) {
                $block = implode("\n", array_slice($contentLines, $i, $needleCount));
                if ($normalize($block) === $normalizedNeedle) {
                    $spans[] = $this->lineSpan($contentLines, $lineOffsets, $i, $i + $needleCount - 1);
                }
            }
            return $spans;
        }

        // 单行：词序列按 \s+ 间隔在行内正则定位（单词无法做空白归一，跳过）
        $words = preg_split('/\s+/', trim($needleLines[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return [];
        }
        $pattern = '/(' . implode('\s+', array_map(fn (string $w) => preg_quote($w, '/'), $words)) . ')/';
        $spans = [];
        foreach ($contentLines as $idx => $line) {
            if (preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE) === 1) {
                $spans[] = [$lineOffsets[$idx] + $m[1][1], strlen($m[1][0])];
            }
        }
        return $spans;
    }}
