<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\MemoryService;
use Tests\TestCase;

class MemoryServiceTest extends TestCase
{
    public function test_estimate_tokens_for_chinese(): void
    {
        $service = new MemoryService();
        // '你好' + 100 个'啊' = 102 个汉字；102 * 1.75 = 178.5，round 后为 179
        $this->assertEquals(179, $service->estimateTokens('你好' . str_repeat('啊', 100)));
    }

    public function test_estimate_tokens_for_english(): void
    {
        $service = new MemoryService();
        // 'hello world foo bar baz'：5 个单词 × 1.3 = 6.5，空格 4 个 × 0.25 = 1.0，共 7.5，round 后为 8
        $this->assertSame(8, $service->estimateTokens('hello world foo bar baz'));
    }

    public function test_estimate_tokens_for_mixed(): void
    {
        $service = new MemoryService();
        $tokens = $service->estimateTokens('你好 world 世界');
        $this->assertGreaterThan(0, $tokens);
    }
}
