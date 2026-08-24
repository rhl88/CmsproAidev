<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAidev\Controllers\Admin\Api\FileApiController;
use PHPUnit\Framework\TestCase;

/**
 * FileApiController 文件树扫描逻辑单元测试
 *
 * 覆盖 scanDirectory 对非法 UTF-8 文件名（Linux 下 GBK 编码或含非法字节的文件名）
 * 的过滤行为：此类文件名放入 JSON 响应时会导致 json_encode 抛
 * "Malformed UTF-8 characters"，必须被安全跳过，正常 UTF-8 文件名不受影响。
 */
class FileApiControllerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/aidev_scan_' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    public function test_扫描结果过滤非法UTF8文件名(): void
    {
        // 正常 UTF-8 中文文件名
        file_put_contents($this->tempDir . '/正常文件.php', '<?php');

        // 含非法 UTF-8 字节的文件名（如 GBK 编码的中文，0xA3 0xAC 为半个字节对）
        $invalidName = '乱码' . chr(0xFF) . '.php';

        // Windows 下可通过原始字节路径创建文件
        $fp = @fopen($this->tempDir . '/' . $invalidName, 'w');
        if ($fp !== false) {
            fwrite($fp, '<?php');
            fclose($fp);
        }

        // 断言辅助函数 mb_check_encoding 判断符合预期
        $this->assertSame(true, mb_check_encoding('正常文件.php', 'UTF-8'));

        $tree = $this->invokeScanDirectory();
        $names = array_map(fn ($item) => $item['name'], $tree);

        $this->assertContains('正常文件.php', $names, '正常 UTF-8 文件名应保留展示');
        $this->assertNotContains($invalidName, $names, '非法 UTF-8 文件名应被过滤，避免 json_encode 崩溃');
    }

    public function test_扫描结果保留正常文件与嵌套目录(): void
    {
        file_put_contents($this->tempDir . '/index.php', '<?php');
        mkdir($this->tempDir . '/src', 0755, true);
        file_put_contents($this->tempDir . '/src/App.php', '<?php');

        $tree = $this->invokeScanDirectory();

        // 目录在前，文件在后
        $this->assertCount(2, $tree, '应返回 src 目录与 index.php 文件两个节点');
        $this->assertSame('directory', $tree[0]['type']);
        $this->assertSame('src', $tree[0]['name']);
        $this->assertSame('file', $tree[1]['type']);
        $this->assertSame('index.php', $tree[1]['name']);
        $this->assertCount(1, $tree[0]['children'], 'src 目录应含一个文件子节点');
    }

    public function test_扫描目录时以入参relativePath作为路径前缀(): void
    {
        mkdir($this->tempDir . '/NiurenBlog/Models', 0755, true);
        file_put_contents($this->tempDir . '/NiurenBlog/Models/Post.php', '<?php');

        // app/Apps 节点复用了「以项目根相对路径为基准」的扫描：传相对前缀 'app/Apps'，
        // 生成的所有节点 path 均带 app/Apps/ 前缀（供前端引用 @app/Apps/...）
        $tree = $this->invokeScanDirectory('app/Apps');

        $this->assertSame('app/Apps/NiurenBlog', $tree[0]['path']);
        $this->assertSame('app/Apps/NiurenBlog/Models', $tree[0]['children'][0]['path']);
        $this->assertSame('app/Apps/NiurenBlog/Models/Post.php', $tree[0]['children'][0]['children'][0]['path']);
    }

    private function invokeScanDirectory(string $prefix = ''): array
    {
        // scanDirectory 仅依赖 $dirPath 入参，不依赖注入的服务，
        // 用反射跳过构造器实例化，保持纯单元测试（不启动 Laravel 容器）。
        $reflection = new \ReflectionClass(FileApiController::class);
        $controller = $reflection->newInstanceWithoutConstructor();

        $method = $reflection->getMethod('scanDirectory');
        return $method->invoke($controller, $this->tempDir, $prefix);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}