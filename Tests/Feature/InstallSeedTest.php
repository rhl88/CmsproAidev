<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 应用安装器种子测试：模拟新环境全新安装
 * 覆盖：12 张表全建（9 原表 + 记忆/子代理/工具设置 3 新表）、sessions 扩展字段、
 *       内置模型 20 条（含 deepseek-v4-flash-free）、
 *       规则/技能种子、幂等重装、卸载清表
 */
class InstallSeedTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_TABLES = [
        'app_cmspro_aidev_projects',
        'app_cmspro_aidev_sessions',
        'app_cmspro_aidev_conversations',
        'app_cmspro_aidev_models',
        'app_cmspro_aidev_model_usages',
        'app_cmspro_aidev_rules',
        'app_cmspro_aidev_skills',
        'app_cmspro_aidev_file_changes',
        'app_cmspro_aidev_tool_logs',
        'app_cmspro_aidev_memories',
        'app_cmspro_aidev_subtasks',
        'app_cmspro_aidev_tool_settings',
    ];

    public function test_fresh_install_creates_all_tables_and_seeds_models(): void
    {
        (new Install())->install();

        // 1. 全部表已创建
        foreach (self::ALL_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "缺少表：{$table}");
        }

        // 2. 内置模型恰好 20 条（新环境历史 bug：少 1 条 deepseek-v4-flash-free）
        $count = DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->count();
        $this->assertSame(20, $count, "内置模型应为 20 条，实际 {$count} 条");

        // 3. 关键模型逐条验证（含曾缺失的 deepseek-v4-flash-free）
        $this->assertDatabaseHas('app_cmspro_aidev_models', [
            'model' => 'deepseek-v4-flash-free',
            'api_base' => 'https://opencode.ai/zen/v1',
            'is_builtin' => 1,
            'status' => 1,
        ]);
        $this->assertDatabaseHas('app_cmspro_aidev_models', [
            'model' => 'kilo-auto/free',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'is_builtin' => 1,
        ]);

        // 4. 内置模型全部启用、非默认
        $this->assertSame(0, DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->where('status', 0)->count());
        $this->assertSame(0, DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->where('is_default', 1)->count());

        // 5. sessions 表已扩展 summary / token_count 字段
        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_sessions', 'summary'), 'sessions 表缺少 summary 列');
        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_sessions', 'token_count'), 'sessions 表缺少 token_count 列');
    }

    public function test_fresh_install_seeds_rules_and_skills(): void
    {
        (new Install())->install();

        // 内置规则 3 条（内容来自应用包 Rules/ 目录）
        $rules = DB::table('app_cmspro_aidev_rules')->where('is_builtin', 1)->get();
        $this->assertSame(3, $rules->count());
        foreach ($rules as $rule) {
            $this->assertNotEmpty(trim($rule->content), "规则 {$rule->source} 内容为空");
        }

        // 内置技能 30 条（内容来自应用包 Skills/ 目录，2026-08 种子库刷新后数量）
        $skills = DB::table('app_cmspro_aidev_skills')->where('is_builtin', 1)->get();
        $this->assertSame(30, $skills->count());
        foreach ($skills as $skill) {
            $this->assertNotEmpty(trim($skill->content), "技能 {$skill->name} 内容为空");
        }
    }

    public function test_install_is_idempotent(): void
    {
        $installer = new Install();
        $installer->install();
        $installer->install();
        $installer->upgrade('2.7.1', '2.7.2');

        // 重复安装/升级不产生重复数据
        $this->assertSame(20, DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->count());
        $this->assertSame(3, DB::table('app_cmspro_aidev_rules')->count());
        $this->assertSame(30, DB::table('app_cmspro_aidev_skills')->count());
    }

    public function test_install_repairs_missing_builtin_model(): void
    {
        // 模拟历史环境缺 1 条内置模型，重跑安装自动补齐
        (new Install())->install();
        DB::table('app_cmspro_aidev_models')
            ->where('model', 'deepseek-v4-flash-free')
            ->delete();

        (new Install())->install();

        $this->assertSame(20, DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->count());
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['model' => 'deepseek-v4-flash-free']);
    }

    public function test_uninstall_drops_all_tables(): void
    {
        $installer = new Install();
        $installer->install();
        $installer->uninstall();

        foreach (self::ALL_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "卸载后表应被删除：{$table}");
        }
    }
}
