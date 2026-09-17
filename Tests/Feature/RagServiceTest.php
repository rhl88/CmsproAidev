<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\Memory;
use App\Apps\CmsproAidev\Models\Session;
use App\Apps\CmsproAidev\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RagServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 复用应用安装器建表（幂等，sqlite :memory: 测试环境无表）
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    public function test_add_and_search_memory(): void
    {
        $session = Session::create([
            'project_id' => 1,
            'title' => '测试会话',
        ]);
        $service = new RagService();
        $service->addMemory($session->id, '用户要求生成博客应用骨架', 'qa');

        $results = $service->search($session->id, '博客应用', 5);
        $this->assertIsArray($results);
    }

    public function test_keyword_search_fallback(): void
    {
        $session = Session::create([
            'project_id' => 1,
            'title' => '测试会话2',
        ]);
        $service = new RagService();
        $service->addMemory($session->id, '电商应用需要订单管理', 'qa');

        $results = $service->keywordSearch($session->id, '订单管理', 5);
        $this->assertNotEmpty($results);
    }

    public function test_cosine_similarity(): void
    {
        $service = new RagService();
        $a = [1.0, 0.0];
        $b = [1.0, 0.0];
        $c = [0.0, 1.0];
        $this->assertEqualsWithDelta(1.0, $service->cosineSimilarity($a, $b), 0.001);
        $this->assertEqualsWithDelta(0.0, $service->cosineSimilarity($a, $c), 0.001);
    }
}
