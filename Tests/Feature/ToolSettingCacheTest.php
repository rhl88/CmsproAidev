<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 工具设置查询缓存测试（v2.11.9）
 * 覆盖：禁用工具列表在实例生命周期内只查询一次（getToolDefinitions / executeTool 共享缓存）、
 *       needsApproval 按工具名缓存设置记录、跨实例缓存不串扰
 */
class ToolSettingCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    /** 统计当前查询日志中对 tool_settings 表的 SELECT 次数 */
    private function toolSettingQueryCount(): int
    {
        return collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains($q['query'], 'app_cmspro_aidev_tool_settings'))
            ->count();
    }

    public function test_execute_tool_queries_disabled_list_once_per_instance(): void
    {
        ToolSetting::create(['tool_name' => 'file_read', 'enabled' => 0, 'approval_mode' => 'auto']);

        $service = app(ToolService::class);
        DB::enableQueryLog();

        $first = $service->executeTool('file_read', ['path' => 'composer.json'], 0);
        $second = $service->executeTool('file_read', ['path' => 'composer.json'], 0);

        $this->assertFalse($first['success']);
        $this->assertFalse($second['success']);
        $this->assertSame(1, $this->toolSettingQueryCount(), '同一实例内禁用列表应只查询一次');
    }

    public function test_get_tool_definitions_shares_disabled_cache_with_execute_tool(): void
    {
        ToolSetting::create(['tool_name' => 'file_read', 'enabled' => 0, 'approval_mode' => 'auto']);

        $service = app(ToolService::class);
        DB::enableQueryLog();

        $definitions = $service->getToolDefinitions();
        $names = array_column(array_column($definitions, 'function'), 'name');
        $this->assertNotContains('file_read', $names);

        $result = $service->executeTool('file_read', ['path' => 'composer.json'], 0);
        $this->assertFalse($result['success']);
        $this->assertSame(1, $this->toolSettingQueryCount(), '工具定义过滤与工具执行应共享禁用列表缓存');
    }

    public function test_needs_approval_queries_setting_once_per_tool(): void
    {
        ToolSetting::create(['tool_name' => 'run_command', 'enabled' => 1, 'approval_mode' => 'confirm']);

        $service = app(ToolService::class);
        DB::enableQueryLog();

        $this->assertTrue($service->needsApproval('run_command'));
        $this->assertTrue($service->needsApproval('run_command'));
        $this->assertSame(1, $this->toolSettingQueryCount(), '同一工具的审批设置应只查询一次');
    }

    public function test_cache_does_not_leak_across_instances(): void
    {
        ToolSetting::create(['tool_name' => 'file_read', 'enabled' => 0, 'approval_mode' => 'auto']);

        $first = app(ToolService::class);
        $this->assertFalse($first->executeTool('file_read', ['path' => 'composer.json'], 0)['success']);

        // 新实例（新对话请求）应重新读取设置：重新启用后可正常执行
        ToolSetting::where('tool_name', 'file_read')->update(['enabled' => 1]);
        $second = app(ToolService::class);
        $result = $second->executeTool('file_read', ['path' => 'composer.json'], 0);
        $this->assertTrue($result['success'], '新实例应读到最新设置，不受旧实例缓存影响');
    }
}
