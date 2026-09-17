<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 工具体系升级测试（P0-P2 全量）
 * 覆盖：edit_file 局部编辑、file_read 行号/分页、todo_write 定义激活（修复死代码）、
 *       get_diagnostics 语法检查、code_search 正则、file_search glob、
 *       generate_image（附件目录规范 public/uploads/{应用id}/{年}/{月}/{日}）/ fetch_page 参数校验
 */
class ToolUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_APP_DIR = 'CmsproToolUpgradeTest';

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

    // =========== 工具定义注册 ===========

    public function test_all_new_tools_are_registered(): void
    {
        $names = array_column(
            array_column(app(ToolService::class)->getToolDefinitions(true), 'function'),
            'name'
        );

        foreach (['edit_file', 'todo_write', 'get_diagnostics', 'generate_image', 'fetch_page'] as $tool) {
            $this->assertContains($tool, $names, "工具 {$tool} 未注册到定义列表");
        }
    }

    // =========== edit_file ===========

    public function test_edit_file_replaces_unique_match(): void
    {
        $path = $this->writeTestFile('edit_unique.txt', "line1\nline2\nline3\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'line2',
            'new_string' => 'LINE-TWO',
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame(1, $result['occurrences']);
        $this->assertSame(
            "line1\nLINE-TWO\nline3\n",
            file_get_contents(base_path($path))
        );
        $this->assertNotNull($result['backup'], '编辑前应生成备份');
        $this->assertGreaterThan(0, $result['lines_added']);
    }

    public function test_edit_file_fails_when_old_string_not_found(): void
    {
        $path = $this->writeTestFile('edit_missing.txt', "line1\nline2\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'not-exists',
            'new_string' => 'x',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('未找到', (string) $result['error']);
    }

    public function test_edit_file_fails_on_multiple_matches_without_replace_all(): void
    {
        $path = $this->writeTestFile('edit_multi.txt', "foo\nfoo\nfoo\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'foo',
            'new_string' => 'bar',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('3', (string) $result['error'], '错误信息应包含匹配次数');
        // 内容未被修改
        $this->assertSame("foo\nfoo\nfoo\n", file_get_contents(base_path($path)));
    }

    public function test_edit_file_replace_all(): void
    {
        $path = $this->writeTestFile('edit_all.txt', "foo\nfoo\nfoo\n");

        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => $path,
            'old_string' => 'foo',
            'new_string' => 'bar',
            'replace_all' => true,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame(3, $result['occurrences']);
        $this->assertSame("bar\nbar\nbar\n", file_get_contents(base_path($path)));
    }

    public function test_edit_file_rejects_paths_outside_apps_dir(): void
    {
        // 使用项目根内真实存在的文件（tests/ 下本测试文件），验证 app/Apps/ 写边界
        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => 'tests/Feature/ToolUpgradeTest.php',
            'old_string' => 'a',
            'new_string' => 'b',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('app/Apps', (string) $result['error']);
    }

    public function test_edit_file_rejects_self_app_path(): void
    {
        $result = app(ToolService::class)->executeTool('edit_file', [
            'path' => 'CmsproAidev/manifest.json',
            'old_string' => 'a',
            'new_string' => 'b',
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('禁止', (string) $result['error']);
    }

    // =========== file_read 行号与分页 ===========

    public function test_file_read_returns_line_numbers(): void
    {
        $path = $this->writeTestFile('read_lines.txt', "aaa\nbbb\nccc\n");

        $result = app(ToolService::class)->executeTool('file_read', ['path' => $path], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame(3, $result['total_lines']);
        $this->assertStringContainsString('1' . "\u{2192}" . 'aaa', (string) $result['content']);
        $this->assertStringContainsString('3' . "\u{2192}" . 'ccc', (string) $result['content']);
    }

    public function test_file_read_with_offset_and_limit(): void
    {
        $content = implode("\n", array_map(fn ($i) => "line{$i}", range(1, 100))) . "\n";
        $path = $this->writeTestFile('read_slice.txt', $content);

        $result = app(ToolService::class)->executeTool('file_read', [
            'path' => $path,
            'offset' => 10,
            'limit' => 3,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame(100, $result['total_lines']);
        $this->assertSame(10, $result['start_line']);
        $this->assertSame(12, $result['end_line']);
        $this->assertTrue((bool) $result['has_more']);
        $this->assertStringContainsString('10' . "\u{2192}" . 'line10', (string) $result['content']);
        $this->assertStringContainsString('12' . "\u{2192}" . 'line12', (string) $result['content']);
        $this->assertStringNotContainsString('line13', (string) $result['content']);
    }

    // =========== get_diagnostics ===========

    public function test_diagnostics_reports_clean_file(): void
    {
        $path = $this->writeTestFile('clean.php', "<?php\nfunction ok() { return 1; }\n");

        $result = app(ToolService::class)->executeTool('get_diagnostics', ['path' => $path], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertTrue((bool) $result['ok']);
    }

    public function test_diagnostics_reports_syntax_error_with_line(): void
    {
        $path = $this->writeTestFile('broken.php', "<?php\nfunction bad( {\n");

        $result = app(ToolService::class)->executeTool('get_diagnostics', ['path' => $path], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertFalse((bool) $result['ok']);
        $this->assertNotEmpty($result['error_message']);
        $this->assertNotNull($result['error_line']);
    }

    public function test_diagnostics_rejects_non_php_file(): void
    {
        $path = $this->writeTestFile('not_php.txt', "hello\n");

        $result = app(ToolService::class)->executeTool('get_diagnostics', ['path' => $path], 0);

        $this->assertFalse((bool) $result['success']);
    }

    // =========== code_search 正则 ===========

    public function test_code_search_regex_mode(): void
    {
        $this->writeTestFile('regex_target.php', "<?php\nfunction fooBar() {}\nfunction bazQux() {}\n");

        $result = app(ToolService::class)->executeTool('code_search', [
            'query' => '/function\s+\w*Bar/',
            'regex' => true,
            'file_pattern' => 'regex_target.php',
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertGreaterThanOrEqual(1, $result['count']);
        $this->assertSame('function fooBar() {}', $result['results'][0]['line_content'] ?? trim($result['results'][0]['content'] ?? ''));
    }

    public function test_code_search_rejects_invalid_regex(): void
    {
        $result = app(ToolService::class)->executeTool('code_search', [
            'query' => '/function\s+[',
            'regex' => true,
        ], 0);

        $this->assertFalse((bool) $result['success']);
        $this->assertStringContainsString('正则', (string) $result['error']);
    }

    // =========== file_search glob ===========

    public function test_file_search_glob_mode(): void
    {
        $this->writeTestFile('data_alpha.json', '{}');
        $this->writeTestFile('notes_beta.txt', 'x');

        $result = app(ToolService::class)->executeTool('file_search', [
            'keyword' => 'data_*.json',
            'use_glob' => true,
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $paths = array_column($result['results'], 'path');
        $this->assertNotEmpty($paths);
        foreach ($paths as $p) {
            $this->assertStringContainsString('data_', $p);
            $this->assertStringNotContainsString('notes_', $p);
        }
    }

    // =========== generate_image（附件目录规范） ===========

    public function test_generate_image_requires_prompt(): void
    {
        $result = app(ToolService::class)->executeTool('generate_image', [], 0);

        $this->assertFalse((bool) $result['success']);
    }

    public function test_generate_image_validates_size(): void
    {
        $result = app(ToolService::class)->executeTool('generate_image', [
            'prompt' => 'a cat',
            'image_size' => 'huge',
        ], 0);

        $this->assertFalse((bool) $result['success']);
    }

    /** 附件路径符合规范：public/uploads/{应用id}/{年}/{月}/{日}/{40位随机名}.png，应用 id 取项目 manifest */
    public function test_generate_image_builds_attachment_path_per_spec(): void
    {
        $this->writeTestFile('manifest.json', '{"id": "cmspro.toolupgradetest", "name": "ToolUpgrade"}');

        $method = new \ReflectionMethod(ToolService::class, 'buildAttachmentPath');
        $method->setAccessible(true);
        [$relative, $url] = $method->invoke(app(ToolService::class), base_path('app/Apps/' . self::TEST_APP_DIR));

        $this->assertMatchesRegularExpression(
            '#^public/uploads/cmspro\.toolupgradetest/\d{4}/\d{2}/\d{2}/[A-Za-z0-9]{40}\.png$#',
            $relative
        );
        $this->assertSame('/' . $relative, $url);
        // 实际目录须位于项目根内
        $this->assertFileDoesNotExist(base_path($relative)); // 仅构造路径，不落盘
    }

    /** 无项目（rootPath 为项目根，无 manifest.json）时应用 id 兜底 cmspro.aidev */
    public function test_generate_image_falls_back_to_aidev_app_id(): void
    {
        $method = new \ReflectionMethod(ToolService::class, 'buildAttachmentPath');
        $method->setAccessible(true);
        [$relative] = $method->invoke(app(ToolService::class), base_path());

        $this->assertStringStartsWith('public/uploads/cmspro.aidev/', $relative);
    }

    // =========== fetch_page ===========

    public function test_fetch_page_validates_url(): void
    {
        $result = app(ToolService::class)->executeTool('fetch_page', [
            'url' => 'ftp://example.com',
        ], 0);

        $this->assertFalse((bool) $result['success']);
    }

    public function test_fetch_page_requires_url(): void
    {
        $result = app(ToolService::class)->executeTool('fetch_page', [], 0);

        $this->assertFalse((bool) $result['success']);
    }

    // =========== todo_write 定义激活 ===========

    public function test_todo_write_definition_has_todos_parameter(): void
    {
        $definitions = app(ToolService::class)->getToolDefinitions(true);
        $todoDef = null;
        foreach ($definitions as $def) {
            if ($def['function']['name'] === 'todo_write') {
                $todoDef = $def;
                break;
            }
        }
        $this->assertNotNull($todoDef, 'todo_write 定义缺失（执行逻辑已存在，缺定义导致 AI 无法调用）');
        $this->assertContains('todos', $todoDef['function']['parameters']['required'] ?? []);
    }

    public function test_todo_write_execution_normalizes_status(): void
    {
        $result = app(ToolService::class)->executeTool('todo_write', [
            'todos' => [
                ['content' => '步骤一', 'status' => 'completed'],
                ['content' => '步骤二'],
            ],
        ], 0);

        $this->assertTrue((bool) $result['success'], $result['error'] ?? '');
        $this->assertSame('pending', $result['todos'][1]['status']);
    }
}
