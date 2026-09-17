<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Controllers\Admin\Api\AidevApiController;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 目录级规则 AGENTS.md 注入测试（v2.11.0）
 * 覆盖：应用根优先、doc/ 兜底、不存在返回空、超长截断
 * 通过反射调用 readAgentsMarkdown，项目指向真实 CmsproDemo 目录（临时文件测试后清理）
 */
class AgentsMdInjectionTest extends TestCase
{
    use RefreshDatabase;

    private int $projectId;

    /** CmsproDemo 应用根绝对路径 */
    private string $appRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->createTables();

        AdminUser::create([
            'username' => 'agentsmd_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => 'AGENTS.md 测试项目',
            'app_id' => 'cmspro.demo',
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $this->appRoot = base_path('app/Apps/CmsproDemo');
    }

    protected function tearDown(): void
    {
        // 清理测试临时文件
        @unlink($this->appRoot . '/AGENTS.md');
        @unlink($this->appRoot . '/doc/AGENTS.md');
        parent::tearDown();
    }

    public function test_no_agents_md_returns_empty(): void
    {
        $this->assertSame('', $this->invokeRead());
    }

    public function test_reads_agents_md_from_app_root(): void
    {
        file_put_contents($this->appRoot . '/AGENTS.md', '# 项目规则\n禁止使用全局函数。');

        $result = $this->invokeRead();
        $this->assertStringContainsString('禁止使用全局函数', $result);
    }

    public function test_reads_agents_md_from_doc_fallback(): void
    {
        if (!is_dir($this->appRoot . '/doc')) {
            mkdir($this->appRoot . '/doc', 0755, true);
        }
        file_put_contents($this->appRoot . '/doc/AGENTS.md', '# doc 兜底规则\n所有表名加前缀。');

        $result = $this->invokeRead();
        $this->assertStringContainsString('所有表名加前缀', $result);
    }

    public function test_app_root_takes_priority_over_doc(): void
    {
        if (!is_dir($this->appRoot . '/doc')) {
            mkdir($this->appRoot . '/doc', 0755, true);
        }
        file_put_contents($this->appRoot . '/AGENTS.md', '根目录规则内容');
        file_put_contents($this->appRoot . '/doc/AGENTS.md', 'doc 目录规则内容');

        $result = $this->invokeRead();
        $this->assertStringContainsString('根目录规则内容', $result);
        $this->assertStringNotContainsString('doc 目录规则内容', $result);
    }

    public function test_truncates_oversized_agents_md(): void
    {
        $huge = str_repeat('规则内容行。', 2000); // 约 20KB
        file_put_contents($this->appRoot . '/AGENTS.md', $huge);

        $result = $this->invokeRead();
        $this->assertStringContainsString('内容过长，已截断', $result);
        $this->assertLessThanOrEqual(10300, mb_strlen($result));
    }

    private function invokeRead(): string
    {
        $controller = app(AidevApiController::class);
        $method = new \ReflectionMethod($controller, 'readAgentsMarkdown');
        $method->setAccessible(true);

        return (string) $method->invoke($controller, $this->projectId);
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_projects')) {
            Schema::create('app_cmspro_aidev_projects', function ($table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->string('app_id', 100)->default('');
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }
}