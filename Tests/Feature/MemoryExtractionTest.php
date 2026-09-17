<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\Memory;
use App\Apps\CmsproAidev\Models\Session;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\MemoryExtractionService;
use App\Apps\CmsproAidev\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * 提炼式记忆服务测试（v2.11.1）
 * 覆盖：模型输出解析（标准/包裹/非法/过滤截断上限）、提炼入库、
 *       模型侧+程序侧去重、调用失败静默降级、会话上限淘汰最旧
 */
class MemoryExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeService(callable $chatLiteBehavior): MemoryExtractionService
    {
        $aidev = Mockery::mock(AidevService::class);
        $chatLiteBehavior($aidev);
        return new MemoryExtractionService($aidev, new RagService());
    }

    public function test_parse_items_plain_json(): void
    {
        $service = $this->makeService(static fn () => null);
        $items = $service->parseItems('["用户偏好中文注释", "项目使用 SQLite 测试"]');
        $this->assertSame(['用户偏好中文注释', '项目使用 SQLite 测试'], $items);
    }

    public function test_parse_items_markdown_wrapped(): void
    {
        $service = $this->makeService(static fn () => null);
        $items = $service->parseItems("```json\n[\"架构决策：前后端分离\"]\n```");
        $this->assertSame(['架构决策：前后端分离'], $items);
    }

    public function test_parse_items_invalid_output(): void
    {
        $service = $this->makeService(static fn () => null);
        $this->assertSame([], $service->parseItems('抱歉，我无法处理该请求'));
        $this->assertSame([], $service->parseItems(''));
        $this->assertSame([], $service->parseItems('[未闭合'));
    }

    public function test_parse_items_filters_truncates_and_limits(): void
    {
        $service = $this->makeService(static fn () => null);
        $long = str_repeat('长', 300);
        $items = $service->parseItems(json_encode([
            123,
            '  ',
            $long,
            '正常条目A',
            '正常条目B',
            '正常条目C',
            '正常条目D',
        ]));
        // 非字符串与空白被过滤；超长截断到 200；最多 3 条
        $this->assertCount(3, $items);
        $this->assertSame(200, mb_strlen($items[0]));
        $this->assertSame('正常条目A', $items[1]);
        $this->assertSame('正常条目B', $items[2]);
    }

    public function test_extract_and_store_success(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '提炼会话']);
        $service = $this->makeService(static function ($aidev) {
            $aidev->shouldReceive('chatLite')
                ->once()
                ->andReturn(['success' => true, 'content' => '["用户偏好 Laravel 中文注释"]', 'message' => null]);
        });

        $service->extractAndStore($session->id, '帮我写个控制器，注释用中文', '好的，已生成…');

        $memory = Memory::where('session_id', $session->id)->first();
        $this->assertNotNull($memory);
        $this->assertSame('fact', $memory->content_type);
        $this->assertSame('用户偏好 Laravel 中文注释', $memory->content);
    }

    public function test_extract_and_store_dedups_existing(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '去重会话']);
        (new RagService())->addMemory($session->id, '用户偏好 Laravel 中文注释', 'fact');

        $service = $this->makeService(static function ($aidev) {
            $aidev->shouldReceive('chatLite')
                ->once()
                ->andReturn(['success' => true, 'content' => '["用户偏好 Laravel 中文注释", "新增决策：使用 SQLite"]', 'message' => null]);
        });

        $service->extractAndStore($session->id, '继续上次话题', '好的…');

        $contents = Memory::where('session_id', $session->id)->pluck('content')->all();
        $this->assertSame(['用户偏好 Laravel 中文注释', '新增决策：使用 SQLite'], $contents);
    }

    public function test_extract_and_store_silent_failure(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '降级会话']);
        $service = $this->makeService(static function ($aidev) {
            $aidev->shouldReceive('chatLite')
                ->once()
                ->andReturn(['success' => false, 'content' => '', 'message' => 'AI模型未配置']);
        });

        // 调用失败静默跳过，不抛异常、不落库
        $service->extractAndStore($session->id, '用户消息', 'AI回复');
        $this->assertSame(0, Memory::where('session_id', $session->id)->count());
    }

    public function test_extract_and_store_skips_empty_inputs(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '空输入会话']);
        $service = $this->makeService(static function ($aidev) {
            $aidev->shouldReceive('chatLite')->never();
        });

        $service->extractAndStore($session->id, '', '   ');
        $this->assertSame(0, Memory::where('session_id', $session->id)->count());
    }

    public function test_evict_over_session_limit(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '淘汰会话']);
        $rag = new RagService();
        // 预置 199 条旧记忆（含可识别的最旧两条）
        $rag->addMemory($session->id, '最旧记忆001', 'fact');
        $rag->addMemory($session->id, '最旧记忆002', 'fact');
        for ($i = 3; $i <= 199; $i++) {
            $rag->addMemory($session->id, '预置记忆' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'fact');
        }

        $service = $this->makeService(static function ($aidev) {
            $aidev->shouldReceive('chatLite')
                ->once()
                ->andReturn(['success' => true, 'content' => '["新提炼A", "新提炼B", "新提炼C"]', 'message' => null]);
        });

        $service->extractAndStore($session->id, '触发提炼', '回复');

        // 199 + 3 = 202 → 淘汰最旧 2 条，保留 200 条
        $this->assertSame(200, Memory::where('session_id', $session->id)->count());
        $contents = Memory::where('session_id', $session->id)->pluck('content')->all();
        $this->assertNotContains('最旧记忆001', $contents);
        $this->assertNotContains('最旧记忆002', $contents);
        $this->assertContains('新提炼A', $contents);
        $this->assertContains('新提炼C', $contents);
    }
}