<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\Session;
use App\Apps\CmsproAidev\Services\SubAgentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 单层子代理服务测试：子任务创建 → 参数校验 → 消息构建
 */
class SubAgentServiceTest extends TestCase
{
    use RefreshDatabase;

    private SubAgentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SubAgentService();

        // 复用应用安装器建表（幂等）
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    public function test_create_subtask(): void
    {
        $session = Session::create([
            'project_id' => 1,
            'title' => '子代理测试',
        ]);
        $subtask = $this->service->create($session->id, '分析项目结构', '请列出 app/Apps 下的目录结构');
        $this->assertNotNull($subtask->id);
        $this->assertSame('pending', $subtask->status);
    }

    public function test_subtask_validation_rejects_empty(): void
    {
        $result = $this->service->validate('', '');
        $this->assertFalse($result['valid']);
    }

    public function test_build_subagent_messages(): void
    {
        $messages = $this->service->buildMessages('分析项目结构', '请列出目录', [
            ['role' => 'user', 'content' => '帮我看看这个项目'],
        ]);
        $this->assertSame('system', $messages[0]['role']);
        $this->assertStringContainsString('子代理', $messages[0]['content']);
    }
}