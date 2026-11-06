<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAidev\Services\DiffService;
use PHPUnit\Framework\TestCase;

/**
 * SOLO 模式行级 Diff 服务单元测试
 * 覆盖：混合增删改、纯新增/纯删除、空文本、精确行数统计、超限降级
 */
class DiffServiceTest extends TestCase
{
    private DiffService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DiffService();
    }

    public function test_diff_marks_added_deleted_and_context_rows(): void
    {
        $oldText = "line1\nline2\nline3";
        $newText = "line1\nline2-modified\nline3\nline4";

        $result = $this->service->diff($oldText, $newText);

        $types = array_column($result['rows'], 'type');
        $this->assertContains('ctx', $types);
        $this->assertContains('del', $types);
        $this->assertContains('add', $types);
        $this->assertFalse($result['truncated']);

        // line1 为公共上下文；line2 修改（1 删 1 增）；line4 新增
        $this->assertSame(2, $result['lines_added']);
        $this->assertSame(1, $result['lines_deleted']);

        // 上下文行携带双侧行号
        $ctxRows = array_values(array_filter($result['rows'], fn ($r) => $r['type'] === 'ctx'));
        $this->assertSame('line1', $ctxRows[0]['text']);
        $this->assertSame(1, $ctxRows[0]['old_no']);
        $this->assertSame(1, $ctxRows[0]['new_no']);
    }

    public function test_diff_from_empty_text_counts_all_as_added(): void
    {
        $result = $this->service->diff('', "a\nb\nc");

        $this->assertSame(3, $result['lines_added']);
        $this->assertSame(0, $result['lines_deleted']);
        $this->assertCount(3, $result['rows']);
        foreach ($result['rows'] as $row) {
            $this->assertSame('add', $row['type']);
        }
    }

    public function test_diff_to_empty_text_counts_all_as_deleted(): void
    {
        $result = $this->service->diff("a\nb", '');

        $this->assertSame(0, $result['lines_added']);
        $this->assertSame(2, $result['lines_deleted']);
    }

    public function test_diff_identical_texts_has_no_changes(): void
    {
        $text = "same\ncontent";
        $result = $this->service->diff($text, $text);

        $this->assertSame(0, $result['lines_added']);
        $this->assertSame(0, $result['lines_deleted']);
    }

    public function test_count_changes_uses_exact_lcs(): void
    {
        $result = $this->service->countChanges("a\nb\nc", "a\nc\nd");

        // 公共子序列 a、c，其余增删
        $this->assertSame(1, $result['lines_added']);
        $this->assertSame(1, $result['lines_deleted']);
        $this->assertFalse($result['approximate']);
    }

    public function test_count_changes_empty_inputs(): void
    {
        $result = $this->service->countChanges('', '');

        $this->assertSame(0, $result['lines_added']);
        $this->assertSame(0, $result['lines_deleted']);
    }

    public function test_diff_degrades_to_stats_when_exceeding_line_limit(): void
    {
        // 新文本超出 MAX_DIFF_LINES 行，触发降级：不生成逐行结果，仅返回统计
        $newText = implode("\n", array_fill(0, DiffService::MAX_DIFF_LINES + 1, 'x'));
        $result = $this->service->diff('old', $newText);

        $this->assertTrue($result['truncated']);
        $this->assertSame([], $result['rows']);
        $this->assertSame(DiffService::MAX_DIFF_LINES + 1, $result['lines_added']);
        $this->assertSame(1, $result['lines_deleted']);
    }
}
