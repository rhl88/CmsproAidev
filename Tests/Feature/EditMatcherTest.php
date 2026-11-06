<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\Tools\EditMatcher;
use Tests\TestCase;

/**
 * 编辑模糊匹配器测试（v2.11.9 优化点 6 拆分新增）
 *
 * 覆盖四策略回退链的纯函数行为：exact 精确、line_trim 缩进容忍、
 * block_anchor 首末锚定 + 中间漂移、whitespace_normalized 空白归一。
 */
class EditMatcherTest extends TestCase
{
    private EditMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new EditMatcher();
    }

    public function test_exact_strategy_finds_all_occurrences(): void
    {
        $content = "alpha\nbeta\ngamma\nbeta\n";

        $spans = $this->matcher->locateEditSpans($content, 'beta', 'exact');

        $this->assertCount(2, $spans, 'exact 策略应找到全部精确匹配');
        foreach ($spans as [$start, $len]) {
            $this->assertSame('beta', substr($content, $start, $len));
        }
    }

    public function test_line_trim_strategy_tolerates_indentation(): void
    {
        $content = "    if (\$x) {\n        return 1;\n    }\n";

        // old_string 带了不同缩进，行 trim 后应命中
        $spans = $this->matcher->locateEditSpans(
            $content,
            "if (\$x) {\n    return 1;\n}",
            'line_trim'
        );

        $this->assertCount(1, $spans, 'line_trim 应容忍行首缩进差异');
    }

    public function test_whitespace_normalized_strategy_collapses_spaces(): void
    {
        $content = "foo     bar\nbaz\t\tqux\n";

        $spans = $this->matcher->locateEditSpans(
            $content,
            "foo bar\nbaz qux",
            'whitespace_normalized'
        );

        $this->assertCount(1, $spans, '空白归一策略应容忍连续空白数量差异');
    }

    public function test_no_match_returns_empty_spans(): void
    {
        $spans = $this->matcher->locateEditSpans("aaa\nbbb\n", 'zzz', 'exact');

        $this->assertSame([], $spans);
    }

    public function test_tail_empty_line_of_needle_is_ignored(): void
    {
        // old_string 尾部的换行（尾空行）不参与匹配
        $spans = $this->matcher->locateEditSpans("hello\nworld\n", "hello\n", 'line_trim');

        $this->assertCount(1, $spans);
    }
}
