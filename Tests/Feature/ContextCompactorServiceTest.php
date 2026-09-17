<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ContextCompactorService;
use Tests\TestCase;

class ContextCompactorServiceTest extends TestCase
{
    public function test_split_into_rounds(): void
    {
        $service = new ContextCompactorService();
        $messages = [
            ['role' => 'user', 'content' => 'A'],
            ['role' => 'assistant', 'content' => 'B'],
            ['role' => 'user', 'content' => 'C'],
        ];
        $rounds = $service->splitIntoRounds($messages);
        $this->assertCount(2, $rounds);
        $this->assertCount(2, $rounds[0]);
    }

    public function test_preserve_last_rounds(): void
    {
        $service = new ContextCompactorService();
        $messages = [];
        for ($i = 1; $i <= 5; $i++) {
            $messages[] = ['role' => 'user', 'content' => "Q$i"];
            $messages[] = ['role' => 'assistant', 'content' => "A$i"];
        }
        $kept = $service->preserveLastRounds($messages, 2);
        // 保留最后 2 轮 = 4 条
        $this->assertCount(4, $kept);
        $this->assertSame('Q4', $kept[0]['content']);
    }

    public function test_build_summary_messages(): void
    {
        $service = new ContextCompactorService();
        $messages = [
            ['role' => 'user', 'content' => 'Q1'],
            ['role' => 'assistant', 'content' => 'A1'],
        ];
        $result = $service->buildSummaryMessages($messages);
        $this->assertCount(1, $result);
        $this->assertSame('system', $result[0]['role']);
        $this->assertStringContainsString('摘要', $result[0]['content']);
    }

    public function test_extract_summary(): void
    {
        $service = new ContextCompactorService();
        $text = "<analysis>思考过程</analysis>\n<summary>这是摘要内容</summary>";
        $this->assertSame('这是摘要内容', $service->extractSummary($text));
    }

    public function test_micro_compress_long_tool_result(): void
    {
        $service = new ContextCompactorService();
        $messages = [
            ['role' => 'tool', 'content' => str_repeat('x', 5000)],
        ];
        $compressed = $service->microCompress($messages);
        $this->assertLessThan(3000, mb_strlen($compressed[0]['content']));
    }
}
