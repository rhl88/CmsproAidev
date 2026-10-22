<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\ToolLog;
use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Services\ToolLogService;
use App\Apps\CmsproAidev\Services\ToolService;
use App\Models\AdminUser;
use Database\Seeders\AdminMenuSeeder;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 工具审批体系测试（TRAE 式分级审批）
 * 覆盖：approval_mode 数据层、needsApproval 判定、pending_approval 挂起落库、
 *       审批 API（批准执行/拒绝/幂等）、审批模式设置 API、视图与路由静态断言
 */
class ToolApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminMenuSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();

        // 全量安装应用（建表含 approval_mode / call_id 新列 + 审批安全种子）
        (new Install())->install();

        // 应用 ServiceProvider 依赖 apps 表记录动态注册（内存库无记录），手动注册以加载应用路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
    }

    // =========== 数据层 ===========

    public function test_tool_settings_table_has_approval_mode_column(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('app_cmspro_aidev_tool_settings', 'approval_mode'),
            'tool_settings 表缺少 approval_mode 字段'
        );
    }

    public function test_tool_logs_table_has_call_id_column(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('app_cmspro_aidev_tool_logs', 'call_id'),
            'tool_logs 表缺少 call_id 字段（审批 API 按 call_id 关联前端卡片）'
        );
    }

    public function test_default_approval_mode_is_auto(): void
    {
        ToolSetting::create(['tool_name' => 'file_read', 'enabled' => 1]);

        $this->assertSame('auto', ToolSetting::where('tool_name', 'file_read')->value('approval_mode'));
    }

    // =========== needsApproval 判定 ===========

    public function test_needs_approval_returns_false_for_auto_tools(): void
    {
        ToolSetting::create(['tool_name' => 'file_read', 'enabled' => 1, 'approval_mode' => 'auto']);

        $this->assertFalse(app(ToolService::class)->needsApproval('file_read'));
    }

    public function test_needs_approval_returns_true_for_confirm_tools(): void
    {
        ToolSetting::updateOrCreate(
            ['tool_name' => 'run_command'],
            ['enabled' => 1, 'approval_mode' => 'confirm']
        );

        $this->assertTrue(app(ToolService::class)->needsApproval('run_command'));
    }

    // =========== 会话级命令批准控制 ===========

    public function test_session_auto_mode_skips_all_approval(): void
    {
        ToolSetting::updateOrCreate(
            ['tool_name' => 'run_command'],
            ['enabled' => 1, 'approval_mode' => 'confirm']
        );

        $service = app(ToolService::class);
        $service->setSessionApprovalMode(ToolService::SESSION_APPROVAL_AUTO);

        $this->assertFalse($service->needsApproval('run_command'));
        $this->assertSame(ToolService::SESSION_APPROVAL_AUTO, $service->getSessionApprovalMode());
    }

    public function test_session_manual_mode_keeps_tool_settings(): void
    {
        ToolSetting::updateOrCreate(
            ['tool_name' => 'run_command'],
            ['enabled' => 1, 'approval_mode' => 'confirm']
        );

        $service = app(ToolService::class);
        $service->setSessionApprovalMode(ToolService::SESSION_APPROVAL_MANUAL);

        $this->assertTrue($service->needsApproval('run_command'));
        $this->assertSame(ToolService::SESSION_APPROVAL_MANUAL, $service->getSessionApprovalMode());
    }

    public function test_session_approval_mode_defaults_to_manual_and_rejects_unknown(): void
    {
        $service = app(ToolService::class);

        $this->assertSame(ToolService::SESSION_APPROVAL_MANUAL, $service->getSessionApprovalMode());

        // 未知值回退手动批准（安全默认）
        $service->setSessionApprovalMode('yolo');
        $this->assertSame(ToolService::SESSION_APPROVAL_MANUAL, $service->getSessionApprovalMode());
    }

    public function test_needs_approval_returns_false_without_setting_record(): void
    {
        // 无记录默认 auto（run_command 除外：安装种子默认 confirm）
        $this->assertFalse(app(ToolService::class)->needsApproval('file_read'));
    }

    public function test_run_command_defaults_to_confirm_after_install(): void
    {
        // 安全默认：安装种子给 run_command 配置 confirm（命令执行是最危险操作）
        $this->assertTrue(app(ToolService::class)->needsApproval('run_command'));
    }

    // =========== 挂起落库 ===========

    public function test_save_logs_persists_pending_approval_status(): void
    {
        $logs = [
            ['type' => 'tool_call', 'name' => 'run_command', 'arguments' => ['command' => 'dir'], 'call_id' => 'call_1'],
            ['type' => 'tool_approval', 'name' => 'run_command', 'arguments' => ['command' => 'dir'], 'call_id' => 'call_1'],
        ];

        $records = app(ToolLogService::class)->saveLogs(1, 100, $logs);

        $this->assertCount(1, $records);
        $log = ToolLog::where('call_id', 'call_1')->first();
        $this->assertNotNull($log);
        $this->assertSame('pending_approval', $log->status);
        $this->assertSame('run_command', $log->name);
        $this->assertFalse((bool) $log->success);
    }

    public function test_save_logs_marks_pending_via_result_flag(): void
    {
        // 流式链路实际形态：tool_call + tool_result(pending_approval 标记)
        $logs = [
            ['type' => 'tool_call', 'name' => 'file_write', 'arguments' => ['path' => 'a.php'], 'call_id' => 'call_2'],
            ['type' => 'tool_result', 'call_id' => 'call_2', 'name' => 'file_write', 'result' => ['message' => '等待审批'], 'success' => true, 'pending_approval' => true],
        ];

        app(ToolLogService::class)->saveLogs(1, 100, $logs);

        $this->assertSame('pending_approval', ToolLog::where('call_id', 'call_2')->value('status'));
    }

    public function test_save_logs_ignores_approval_after_result(): void
    {
        // tool_result 已存在时（不应出现，防御性），result 优先，状态 done
        $logs = [
            ['type' => 'tool_call', 'name' => 'file_read', 'arguments' => ['path' => 'a.php'], 'call_id' => 'call_1'],
            ['type' => 'tool_result', 'call_id' => 'call_1', 'name' => 'file_read', 'result' => ['content' => 'x'], 'success' => true],
            ['type' => 'tool_approval', 'name' => 'file_read', 'arguments' => ['path' => 'a.php'], 'call_id' => 'call_1'],
        ];

        app(ToolLogService::class)->saveLogs(1, 100, $logs);

        $this->assertSame('done', ToolLog::where('call_id', 'call_1')->value('status'));
    }

    // =========== 审批 API ===========

    public function test_approve_api_executes_tool_and_updates_log(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'composer.json'],
            'status' => 'pending_approval',
            'call_id' => 'call_ap_1',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'approve',
            ]);

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);
        $this->assertSame('done', $log->fresh()->status);
        $this->assertTrue((bool) $log->fresh()->success);
    }

    public function test_approve_api_reject_marks_log_rejected(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'run_command',
            'arguments' => ['command' => 'rm -rf /'],
            'status' => 'pending_approval',
            'call_id' => 'call_ap_2',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'reject',
                'reason' => '危险命令',
            ]);

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);
        $this->assertSame('rejected', $log->fresh()->status);
        $this->assertSame('危险命令', $log->fresh()->error);
    }

    public function test_approve_api_rejects_non_pending_log(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'composer.json'],
            'status' => 'done',
            'call_id' => 'call_ap_3',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'approve',
            ]);

        $response->assertStatus(200);
        $this->assertSame(0, $response->json('code'));
        $this->assertSame('done', $log->fresh()->status);
    }

    public function test_approve_api_rejects_invalid_decision(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'composer.json'],
            'status' => 'pending_approval',
            'call_id' => 'call_ap_4',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'unknown',
            ]);

        $response->assertStatus(422);
    }

    // =========== 设置 API ===========

    public function test_tool_settings_api_returns_approval_mode(): void
    {
        // 安装种子已插入 run_command（confirm），用 updateOrCreate 保证幂等
        ToolSetting::updateOrCreate(
            ['tool_name' => 'run_command'],
            ['enabled' => 1, 'approval_mode' => 'confirm']
        );

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tool-settings');

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);
        $tools = collect($response->json('data'));
        $runCommand = $tools->firstWhere('name', 'run_command');
        $this->assertNotNull($runCommand);
        $this->assertSame('confirm', $runCommand['approval_mode']);
    }

    public function test_set_tool_approval_api_updates_mode(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tool-settings/approval', [
                'tool_name' => 'db_query',
                'approval_mode' => 'confirm',
            ]);

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);
        $this->assertSame('confirm', ToolSetting::where('tool_name', 'db_query')->value('approval_mode'));
    }

    // =========== 静态断言：视图与路由 ===========

    public function test_index_view_contains_approval_card_rendering(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);
        // SSE tool_approval 事件处理与审批卡片渲染
        $this->assertStringContainsString('tool_approval', $view);
        $this->assertStringContainsString('approveTool', $view);
    }

    public function test_approval_route_is_registered(): void
    {
        $routeFile = file_get_contents(base_path('app/Apps/CmsproAidev/Routes/admin_api.php'));
        $this->assertNotFalse($routeFile);
        $this->assertStringContainsString('tools/{id}/approve', $routeFile);
        // 审批轮询路由（批准后工具后台执行，前端轮询最终状态）
        $this->assertStringContainsString('tools/{id}/status', $routeFile);
    }

    // =========== 审批异步化（后台执行 + 轮询） ===========

    /**
     * 回归：批准后 CLI 同步路径返回终态 done（FPM 环境为 executing 受理态 + 后台执行）
     */
    public function test_approve_api_returns_final_state_in_cli(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'composer.json'],
            'status' => 'pending_approval',
            'call_id' => 'call_async_1',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'approve',
            ]);

        $response->assertStatus(200);
        $this->assertSame('done', $response->json('data.status'));
        $this->assertSame('done', $log->fresh()->status);
    }

    /**
     * 轮询接口：各状态返回正确字段
     */
    public function test_tool_log_status_api_returns_log_state(): void
    {
        // executing 状态（FPM 环境受理后的中间态）
        $executing = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'run_command',
            'arguments' => ['command' => 'test'],
            'status' => 'executing',
            'call_id' => 'call_status_1',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tools/' . $executing->id . '/status');

        $response->assertStatus(200)
            ->assertJson(['code' => 0, 'data' => ['log_id' => $executing->id, 'status' => 'executing']]);

        // done 终态带结果字段
        $done = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'a.php'],
            'status' => 'done',
            'success' => true,
            'result' => ['content' => 'hello'],
            'call_id' => 'call_status_2',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tools/' . $done->id . '/status');

        $response->assertStatus(200);
        $this->assertSame('done', $response->json('data.status'));
        $this->assertTrue((bool) $response->json('data.success'));
        $this->assertSame('hello', $response->json('data.result.content'));

        // 不存在的日志
        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tools/99999/status');
        $response->assertStatus(200);
        $this->assertNotSame(0, $response->json('code'));
    }

    /**
     * 回归：工具执行抛异常时兜底回写 done+error，日志不得永久卡在 executing 状态
     */
    public function test_approve_api_tool_exception_writes_done_error(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'run_command',
            'arguments' => ['command' => 'test'],
            'status' => 'pending_approval',
            'call_id' => 'call_exc_1',
        ]);

        $mock = \Mockery::mock(ToolService::class)->makePartial();
        $mock->shouldReceive('executeTool')
            ->once()
            ->andThrow(new \RuntimeException('模拟进程崩溃'));
        $this->app->instance(ToolService::class, $mock);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'approve',
            ]);

        $response->assertStatus(200);
        $this->assertSame('done', $log->fresh()->status, '异常兜底后日志应为 done 而非永久卡在 executing');
        $this->assertFalse((bool) $log->fresh()->success);
        $this->assertStringContainsString('模拟进程崩溃', (string) $log->fresh()->error);
    }

    /**
     * 幂等响应携带完整结果字段（前端据此渲染别处已完成审批的执行结果）
     */
    public function test_approve_api_idempotent_response_contains_result_fields(): void
    {
        $log = ToolLog::create([
            'session_id' => null,
            'conversation_id' => 100,
            'name' => 'file_read',
            'arguments' => ['path' => 'composer.json'],
            'status' => 'done',
            'success' => true,
            'result' => ['content' => 'abc'],
            'call_id' => 'call_idem_1',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tools/' . $log->id . '/approve', [
                'decision' => 'approve',
            ]);

        $response->assertStatus(200);
        $this->assertSame(0, $response->json('code'));
        $this->assertTrue((bool) $response->json('data.skipped'));
        $this->assertSame('done', $response->json('data.status'));
        $this->assertSame('abc', $response->json('data.result.content'));
    }

    /**
     * 静态断言：前端审批受理后进入轮询（executing 状态处理 + 轮询函数）
     */
    public function test_index_view_contains_approval_polling(): void
    {
        $view = $this->getIndexView();
        $this->assertNotFalse($view);
        $this->assertStringContainsString('pollApprovalResult', $view, '前端应包含审批结果轮询函数');
        $this->assertStringContainsString("data.status === 'executing'", $view, '受理响应 executing 状态应触发轮询');
        // executing 历史卡片只读渲染（批准后刷新页面场景）
        $this->assertStringContainsString("'executing'", $view);
    }

    /**
     * 读取拆分后的 index.blade.php 并就地展开应用内 partial（@include cmspro.aidev::Admin._xxx），
     * 返回与拆分前等价的完整视图源码，供 JS 片段断言使用。
     */
    private function getIndexView(): string
    {
        $base = base_path('app/Apps/CmsproAidev/Views/Admin/');
        $view = file_get_contents($base . 'index.blade.php');
        $this->assertNotFalse($view);

        return preg_replace_callback(
            "/@include\('cmspro\.aidev::Admin\._partials\.([^']+)'\)/",
            function (array $m) use ($base): string {
                $partial = file_get_contents($base . '_partials/' . $m[1] . '.blade.php');
                return $partial === false ? '' : $partial;
            },
            $view
        );
    }
}
