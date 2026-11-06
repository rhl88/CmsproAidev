<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 工具对齐增强测试（参考 baotacode/aicode 工具链）
 * 覆盖：edit_file 模糊匹配回退链（行trim/块锚定/空白归一，响应标注 match_strategy）、
 *       file_delete 批量删除（paths 数组，单文件保持原响应结构）、
 *       fetch_page HTML→Markdown 转换（保留标题/链接/图片/代码块结构）
 */
class ToolAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_APP_DIR = 'CmsproToolAlignmentTest';

    protected function setUp(): void
    {
        parent::setUp();
        (new Install())->install();
    }

    protected function tearDown(): void
    {
        $dir = base_path('app/Apps/' . self::TEST_APP_DIR);
        if (is_dir($dir)) {
            $this->removeDir($dir);
        }
        parent::tearDown();
    }

    private function removeDir(string $dir): void
    {
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($full) ? $this->removeDir($full) : @unlink($full);
        }
        @rmdir($dir);
    }

    /** 在测试应用目录写入相对路径文件，返回 app/Apps/ 前缀的项目根相对路径 */
    private function writeTestFile(string $relative, string $content): string
    {
        $full = base_path('app/Apps/' . self::TEST_APP_DIR . '/' . $relative);
        @mkdir(dirname($full), 0755, true);
        file_put_contents($full, $content);
        return 'app/Apps/' . self::TEST_APP_DIR . '/' . $relative;
    }

    // =========== 工具定义 ===========

    public function test_definitions_declare_new_parameters(): void
    {
        $definitions = app(ToolService::class)->getToolDefinitions(true);
        $byName = [];
        foreach ($definitions as $def) {
            $byName[$def['function']['name']] = $def['function']['parameters']['properties'] ?? [];
        }

        $this->assertArrayHasKey('paths', $byName['file_delete'], 'file_delete 应声明 paths 批量参数');
        $this->assertArrayHasKey('format', $byName['fetch_page'], 'fetch_page 应声明 format 参数');
    }

    // =========== edit_file 模糊匹配回退链 ===========

    /** 精确命中时标注 match_strategy=exact，替换行为不变 */
    public function test_edit_file_exact_match_reports_strategy(): void
    {
        $path = $this->writeTestFile('fuzzy_exact.txt', "aaa\nbbb\nccc\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'bbb',
            'new_string' => 'BBB',
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('exact', $result['match_strategy']);
        $this->assertSame("aaa\nBBB\nccc\n", file_get_contents(base_path($path)));
    }

    /** 行尾空白差异：old_string 无尾随空格，文件行有尾随空格 → line_trim 兜底命中 */
    public function test_edit_file_fuzzy_line_trim_covers_trailing_whitespace(): void
    {
        $path = $this->writeTestFile('fuzzy_trim.txt', "function foo() {\n    return 1;   \n}\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => "function foo() {\n    return 1;\n}",
            'new_string' => "function foo() {\n    return 2;\n}",
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('line_trim', $result['match_strategy']);
        $this->assertSame(
            "function foo() {\n    return 2;\n}\n",
            file_get_contents(base_path($path))
        );
    }

    /**
     * 缩进差异：old_string 整块缩进与文件不一致 → line_trim 兜底命中
     * 语义：匹配区间为文件中的完整行（含原缩进），整段替换为 new_string 原文
     */
    public function test_edit_file_fuzzy_line_trim_covers_indentation_mismatch(): void
    {
        $file = "class A {\n    public function run() {\n        if (\$ok) {\n            return true;\n        }\n    }\n}\n";
        $path = $this->writeTestFile('fuzzy_indent.txt', $file);

        // AI 传的缩进比文件少一层（4空格 vs 8空格）
        $old = "public function run() {\n    if (\$ok) {\n        return true;\n    }\n}";
        $new = "public function run() {\n    if (\$ok) {\n        return false;\n    }\n}";

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => $old,
            'new_string' => $new,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('line_trim', $result['match_strategy']);
        // 完整行区间（含原缩进）被 new_string 原文替换
        $this->assertSame(
            "class A {\n" . $new . "\n}\n",
            file_get_contents(base_path($path))
        );
    }

    /** 块锚定：old_string 中间行与文件略有差异（变量名笔误），首末行精确 → block_anchor 兜底 */
    public function test_edit_file_fuzzy_block_anchor_rescues_middle_line_drift(): void
    {
        $file = "\$total = 0;\nforeach (\$rows as \$row) {\n    \$total += \$row->amount;\n}\nreturn \$total;\n";
        $path = $this->writeTestFile('fuzzy_anchor.txt', $file);

        // 中间两行变量名与文件不同（$r vs $row）
        $old = "\$total = 0;\nforeach (\$rows as \$r) {\n    \$total += \$r->amount;\n}";
        $new = "\$total = 0;\nforeach (\$rows as \$row) {\n    \$total += \$row->amount + \$row->fee;\n}";

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => $old,
            'new_string' => $new,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('block_anchor', $result['match_strategy']);
        $this->assertSame(
            "\$total = 0;\nforeach (\$rows as \$row) {\n    \$total += \$row->amount + \$row->fee;\n}\nreturn \$total;\n",
            file_get_contents(base_path($path))
        );
    }

    /** 空白归一：单行内连续空格差异（AI 压缩了空格）→ whitespace_normalized 兜底 */
    public function test_edit_file_fuzzy_whitespace_normalized_covers_inline_spacing(): void
    {
        $path = $this->writeTestFile('fuzzy_ws.txt', "\$config = ['a' => 1, 'b' => 2];\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => "['a' => 1,   'b' => 2]",
            'new_string' => "['a' => 1, 'b' => 3]",
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('whitespace_normalized', $result['match_strategy']);
        $this->assertSame(
            "\$config = ['a' => 1, 'b' => 3];\n",
            file_get_contents(base_path($path))
        );
    }

    /** 模糊策略多处命中且未开 replace_all → 明确报错（含命中数与策略名），文件不被修改 */
    public function test_edit_file_fuzzy_multiple_matches_errors_without_replace_all(): void
    {
        $path = $this->writeTestFile('fuzzy_multi.txt', "foo\nbar\nfoo\nbar\n");

        // 缩进与文件不同（bar 前多了缩进），两处 line_trim 命中
        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => "foo\n    bar",
            'new_string' => 'x',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('2 处', (string) $result['error']);
        $this->assertStringContainsString('line_trim', (string) $result['error']);
        $this->assertSame("foo\nbar\nfoo\nbar\n", file_get_contents(base_path($path)));
    }

    /** 模糊策略多处命中 + replace_all → 全部替换 */
    public function test_edit_file_fuzzy_multiple_matches_with_replace_all(): void
    {
        $path = $this->writeTestFile('fuzzy_all.txt', "foo\nbar\nfoo\nbar\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => "foo\n    bar",
            'new_string' => "foo\n    BAR",
            'replace_all' => true,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame(2, $result['occurrences']);
        $this->assertSame('line_trim', $result['match_strategy']);
        $this->assertSame("foo\n    BAR\nfoo\n    BAR\n", file_get_contents(base_path($path)));
    }

    /** 全部策略未命中 → 报错提示已尝试模糊匹配 */
    public function test_edit_file_fuzzy_all_strategies_fail(): void
    {
        $path = $this->writeTestFile('fuzzy_none.txt', "aaa\nbbb\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'totally-different',
            'new_string' => 'x',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('未找到', (string) $result['error']);
        $this->assertStringContainsString('模糊', (string) $result['error']);
    }

    // =========== file_delete 批量删除 ===========

    public function test_file_delete_batch_removes_multiple_files(): void
    {
        $p1 = $this->writeTestFile('batch/a.txt', "aaa\n");
        $p2 = $this->writeTestFile('batch/b.txt', "bbb\n");
        $p3 = $this->writeTestFile('batch/c.txt', "ccc\n");

        $result = app(ToolService::class)->executeTool('file_delete', [
            'paths' => [$p1, $p2, $p3],
        ], 0);

        $this->assertTrue((bool) $result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertSame(3, $result['deleted_count']);
        $this->assertSame(0, $result['failed_count']);
        $this->assertFileDoesNotExist(base_path($p1));
        $this->assertFileDoesNotExist(base_path($p2));
        $this->assertFileDoesNotExist(base_path($p3));
        // 每个文件删除前均有备份
        foreach ($result['results'] as $single) {
            $this->assertTrue((bool) $single['success']);
            $this->assertFileExists($single['backup']);
        }
    }

    public function test_file_delete_batch_reports_partial_failure(): void
    {
        $p1 = $this->writeTestFile('batch2/a.txt', "aaa\n");
        $missing = 'app/Apps/' . self::TEST_APP_DIR . '/batch2/missing.txt';

        $result = app(ToolService::class)->executeTool('file_delete', [
            'paths' => [$p1, $missing],
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertSame(1, $result['deleted_count']);
        $this->assertSame(1, $result['failed_count']);
        $this->assertFileDoesNotExist(base_path($p1));
        $this->assertStringContainsString('文件不存在', (string) $result['results'][1]['error']);
    }

    public function test_file_delete_batch_rejects_non_array_paths(): void
    {
        $result = app(ToolService::class)->executeTool('file_delete', ['paths' => 'not-array'], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('paths', (string) $result['error']);
    }

    public function test_file_delete_batch_over_limit(): void
    {
        $paths = [];
        for ($i = 0; $i < 51; $i++) {
            $paths[] = 'app/Apps/' . self::TEST_APP_DIR . '/x' . $i . '.txt';
        }

        $result = app(ToolService::class)->executeTool('file_delete', ['paths' => $paths], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('50', (string) $result['error']);
    }

    /** 批量中混入自身应用路径：该文件被拒，其余正常删除 */
    public function test_file_delete_batch_respects_self_protection(): void
    {
        $p1 = $this->writeTestFile('batch3/a.txt', "aaa\n");

        $result = app(ToolService::class)->executeTool('file_delete', [
            'paths' => [$p1, 'app/Apps/CmsproAidev/manifest.json'],
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertSame(1, $result['deleted_count']);
        $this->assertSame(1, $result['failed_count']);
        $this->assertStringContainsString('禁止删除', (string) $result['results'][1]['error']);
        $this->assertFileExists(base_path('app/Apps/CmsproAidev/manifest.json'));
        $this->assertFileDoesNotExist(base_path($p1));
    }

    /** 单文件 path（含 paths 单元素）保持原有响应结构 */
    public function test_file_delete_single_path_keeps_legacy_shape(): void
    {
        $p = $this->writeTestFile('single_del.txt', "aaa\n");

        $result = app(ToolService::class)->executeTool('file_delete', ['path' => $p], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame($p, $result['path']);
        $this->assertFileExists($result['backup']);
        $this->assertFileDoesNotExist(base_path($p));
    }

    // =========== fetch_page HTML→Markdown ===========

    private function convertHtml(string $html): string
    {
        $method = new \ReflectionMethod(\App\Apps\CmsproAidev\Services\Tools\WebTools::class, 'htmlToMarkdown');
        $method->setAccessible(true);
        return $method->invoke(app(\App\Apps\CmsproAidev\Services\Tools\WebTools::class), $html);
    }

    public function test_html_to_markdown_converts_structure(): void
    {
        $html = '<html><head><title>T</title><style>.a{}</style><script>var x=1;</script></head>'
            . '<body><h1>标题</h1><p>段落<b>加粗</b>与<i>斜体</i></p>'
            . '<a href="https://example.com">链接</a>'
            . '<img src="/a.png" alt="图片">'
            . '<pre><code>$x = 1;</code></pre>'
            . '<ul><li>项一</li><li>项二</li></ul>'
            . '</body></html>';

        $md = $this->convertHtml($html);

        $this->assertStringContainsString('# 标题', $md);
        $this->assertStringContainsString('**加粗**', $md);
        $this->assertStringContainsString('*斜体*', $md);
        $this->assertStringContainsString('[链接](https://example.com)', $md);
        $this->assertStringContainsString('![图片](/a.png)', $md);
        $this->assertStringContainsString('```', $md);
        $this->assertStringContainsString('$x = 1;', $md);
        $this->assertStringContainsString('- 项一', $md);
        // script/style 已剥离
        $this->assertStringNotContainsString('var x=1', $md);
        $this->assertStringNotContainsString('.a{}', $md);
    }

    public function test_html_to_markdown_decodes_entities_and_collapses_blank_lines(): void
    {
        $md = $this->convertHtml("<p>A &amp; B</p>\n\n\n\n<p>C</p>");

        $this->assertStringContainsString('A & B', $md);
        $this->assertStringNotContainsString("\n\n\n", $md);
    }

    public function test_fetch_page_rejects_invalid_format(): void
    {
        $result = app(ToolService::class)->executeTool('fetch_page', [
            'url' => 'http://example.com',
            'format' => 'pdf',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('format', (string) $result['error']);
    }
}
