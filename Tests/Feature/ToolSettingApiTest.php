<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Models\AdminUser;
use Database\Seeders\AdminMenuSeeder;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ToolSettingApiTest extends TestCase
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

        // 应用表未纳入框架迁移，测试中手动创建（sqlite 内存库）
        if (!Schema::hasTable('app_cmspro_aidev_tool_settings')) {
            Schema::create('app_cmspro_aidev_tool_settings', function ($table) {
                $table->increments('id');
                $table->string('tool_name', 100)->unique();
                $table->unsignedTinyInteger('enabled')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 应用 ServiceProvider 依赖 apps 表记录动态注册（内存库无记录），手动注册以加载应用路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
    }

    public function test_list_tools(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tool-settings');

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);

        // ToolService 定义了多个工具，列表非空
        $data = $response->json('data');
        $this->assertNotEmpty($data);

        // 每个工具含 name/description/enabled 字段，无记录时 enabled 默认为 1
        $first = $data[0];
        $this->assertArrayHasKey('name', $first);
        $this->assertArrayHasKey('description', $first);
        $this->assertArrayHasKey('enabled', $first);
        $this->assertSame(1, $first['enabled']);

        // 列表应包含 db_query 工具
        $names = array_column($data, 'name');
        $this->assertContains('db_query', $names);

        // run_command 附加白名单命令分组（设置页展开展示）
        $runCommand = null;
        foreach ($data as $tool) {
            if ($tool['name'] === 'run_command') {
                $runCommand = $tool;
                break;
            }
        }
        $this->assertNotNull($runCommand);
        $this->assertIsArray($runCommand['command_groups']);
        $this->assertNotEmpty($runCommand['command_groups']);
        $groupedCommands = array_merge(...array_column($runCommand['command_groups'], 'commands'));
        $this->assertContains('migrate', $groupedCommands);
        $this->assertContains('db:seed', $groupedCommands);

        // 非 run_command 工具不带命令分组
        foreach ($data as $tool) {
            if ($tool['name'] !== 'run_command') {
                $this->assertNull($tool['command_groups']);
            }
        }
    }

    public function test_toggle_tool(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tool-settings/toggle', [
                'tool_name' => 'db_query',
                'enabled' => 0,
            ]);

        $response->assertStatus(200)
            ->assertJson(['code' => 0]);

        $this->assertSame(0, (int) ToolSetting::where('tool_name', 'db_query')->value('enabled'));
    }

    public function test_disabled_tool_still_visible_and_reenableable(): void
    {
        // 禁用 db_query 后，列表仍应包含该工具且 enabled=0（保证可重新启用）
        ToolSetting::create(['tool_name' => 'db_query', 'enabled' => 0]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/tool-settings');

        $names = array_column($response->json('data'), 'name');
        $this->assertContains('db_query', $names);

        $row = collect($response->json('data'))->firstWhere('name', 'db_query');
        $this->assertSame(0, $row['enabled']);

        // 重新启用后列表状态恢复
        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tool-settings/toggle', [
                'tool_name' => 'db_query',
                'enabled' => 1,
            ]);

        $this->assertSame(1, (int) ToolSetting::where('tool_name', 'db_query')->value('enabled'));
    }

    public function test_toggle_tool_validation(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/tool-settings/toggle', [
                'enabled' => 0,
            ]);

        // 缺少 tool_name 应返回验证错误（422），或 200 但 code != 0；404 等路由错误不算通过
        $this->assertTrue(
            $response->status() === 422
            || ($response->status() === 200 && $response->json('code') !== 0),
            '缺少 tool_name 时应返回验证错误，实际状态码：' . $response->status()
        );
    }
}
