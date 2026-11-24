<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ToolService;
use App\Apps\CmsproAidev\Services\Tools\ToolDefinitionProvider;
use Tests\TestCase;

/**
 * 工具定义提供者测试（v2.11.9 优化点 6 拆分新增）
 *
 * 保障定义数据自 ToolService 迁至 ToolDefinitionProvider 后的结构不变性：
 * 19 个工具、OpenAI function calling 结构、白名单命令派生、门面一致性。
 */
class ToolDefinitionProviderTest extends TestCase
{
    public function test_all_returns_19_tool_definitions(): void
    {
        $definitions = app(ToolDefinitionProvider::class)->all();

        $this->assertCount(19, $definitions);
    }

    public function test_all_definitions_follow_openai_function_schema(): void
    {
        $definitions = app(ToolDefinitionProvider::class)->all();

        foreach ($definitions as $def) {
            $this->assertSame('function', $def['type']);
            $this->assertNotSame('', $def['function']['name'] ?? '');
            $this->assertSame('object', $def['function']['parameters']['type'] ?? '');
            $this->assertIsArray($def['function']['parameters']['properties'] ?? null);
        }
    }

    public function test_run_command_description_derives_from_command_whitelist(): void
    {
        $definitions = app(ToolDefinitionProvider::class)->all();
        $runCommand = null;
        foreach ($definitions as $def) {
            if (($def['function']['name'] ?? '') === 'run_command') {
                $runCommand = $def;
                break;
            }
        }

        $this->assertNotNull($runCommand, '须存在 run_command 工具定义');
        $description = $runCommand['function']['description'];
        $this->assertStringContainsString('migrate', $description, '描述须包含白名单命令清单');
        $this->assertStringContainsString('route:list', $description);
        $this->assertStringNotContainsString('migrate:fresh', $description, '删库级命令不得进入白名单描述');
    }

    public function test_provider_output_matches_facade_include_disabled(): void
    {
        // 门面 getToolDefinitions(true)（跳过禁用过滤）应与 provider 全量输出一致
        $facade = app(ToolService::class)->getToolDefinitions(true);
        $provider = app(ToolDefinitionProvider::class)->all();

        $this->assertSame($provider, $facade);
    }

    public function test_tool_names_are_unique(): void
    {
        $names = array_column(
            array_column(app(ToolDefinitionProvider::class)->all(), 'function'),
            'name'
        );

        $this->assertCount(19, array_unique($names), '工具名不得重复');
    }
}
