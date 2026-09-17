<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ask_user 选项交互工具测试
 * 覆盖：正常询问返回、choices 数量边界（<2 / >4）、label 缺失、
 *       question 缺失、工具定义注册、
 *       多步骤向导（steps 合法结构 / 空数组 / 步数超限 / 步骤选项非法 / 多个 text 步骤）
 */
class AskUserToolTest extends TestCase
{
    use RefreshDatabase;

    private ToolService $toolService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->toolService = new ToolService();
    }

    private function validArgs(): array
    {
        return [
            'question' => '使用哪种数据库？',
            'header' => '存储方案',
            'choices' => [
                ['label' => 'MySQL', 'description' => '关系型，适合结构化数据'],
                ['label' => 'SQLite', 'description' => '轻量单文件'],
            ],
            'multi_select' => false,
        ];
    }

    public function test_ask_user_returns_success_with_choice_count(): void
    {
        $result = $this->toolService->executeTool('ask_user', $this->validArgs(), 0);

        $this->assertTrue($result['success'], '正常询问应成功：' . ($result['error'] ?? ''));
        $this->assertStringContainsString('2 个选项', (string) $result['result']['message']);
        $this->assertStringContainsString('单选', (string) $result['result']['message']);
    }

    public function test_ask_user_rejects_empty_question(): void
    {
        $args = $this->validArgs();
        $args['question'] = '';

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('question', (string) $result['error']);
    }

    public function test_ask_user_rejects_less_than_two_choices(): void
    {
        $args = $this->validArgs();
        array_pop($args['choices']);

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('2-4', (string) $result['error']);
    }

    public function test_ask_user_rejects_more_than_four_choices(): void
    {
        $args = $this->validArgs();
        $args['choices'] = [
            ['label' => 'A'], ['label' => 'B'], ['label' => 'C'],
            ['label' => 'D'], ['label' => 'E'],
        ];

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('最多 4', (string) $result['error']);
    }

    public function test_ask_user_rejects_choice_without_label(): void
    {
        $args = $this->validArgs();
        $args['choices'][1] = ['description' => '缺少 label'];

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('label', (string) $result['error']);
    }

    public function test_ask_user_registered_in_tool_definitions(): void
    {
        $names = array_column(
            array_column($this->toolService->getToolDefinitions(), 'function'),
            'name'
        );

        $this->assertContains('ask_user', $names);
    }

    private function validStepsArgs(): array
    {
        return [
            'header' => '建站方案',
            'steps' => [
                [
                    'header' => '存储方案',
                    'question' => '使用哪种数据库？',
                    'choices' => [
                        ['label' => 'MySQL'],
                        ['label' => 'SQLite'],
                    ],
                    'multi_select' => false,
                ],
                [
                    'header' => '功能范围',
                    'question' => '需要哪些功能模块？',
                    'choices' => [
                        ['label' => '文章'],
                        ['label' => '评论'],
                        ['label' => '用户中心'],
                    ],
                    'multi_select' => true,
                ],
                [
                    'header' => '补充说明',
                    'question' => '还有其他要求吗？',
                    'type' => 'text',
                    'optional' => true,
                ],
            ],
        ];
    }

    public function test_ask_user_steps_returns_success_with_step_summary(): void
    {
        $result = $this->toolService->executeTool('ask_user', $this->validStepsArgs(), 0);

        $this->assertTrue($result['success'], '多步向导应成功：' . ($result['error'] ?? ''));
        $this->assertStringContainsString('3 步向导', (string) $result['result']['message']);
        $this->assertStringContainsString('2 个选择步骤', (string) $result['result']['message']);
        $this->assertStringContainsString('1 个文本补充', (string) $result['result']['message']);
    }

    public function test_ask_user_steps_rejects_empty_array(): void
    {
        $args = $this->validStepsArgs();
        $args['steps'] = [];

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('1-4 步', (string) $result['error']);
    }

    public function test_ask_user_steps_rejects_more_than_four_steps(): void
    {
        $args = $this->validStepsArgs();
        $args['steps'] = array_fill(0, 5, ['question' => '问', 'choices' => [['label' => 'A'], ['label' => 'B']]]);

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('最多 4 步', (string) $result['error']);
    }

    public function test_ask_user_steps_rejects_invalid_choice_step(): void
    {
        $args = $this->validStepsArgs();
        $args['steps'][1]['choices'] = [['label' => '仅一项']];

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('第 2 步', (string) $result['error']);
        $this->assertStringContainsString('2-4', (string) $result['error']);
    }

    public function test_ask_user_steps_rejects_multiple_text_steps(): void
    {
        $args = $this->validStepsArgs();
        $args['steps'][0] = ['question' => '补充', 'type' => 'text'];

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('text 步骤最多 1 个', (string) $result['error']);
    }

    public function test_ask_user_steps_rejects_step_without_question(): void
    {
        $args = $this->validStepsArgs();
        $args['steps'][0]['question'] = '';

        $result = $this->toolService->executeTool('ask_user', $args, 0);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('第 1 步', (string) $result['error']);
        $this->assertStringContainsString('question', (string) $result['error']);
    }
}
