<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 应用安装器种子测试：模拟新环境全新安装
 *
 * v2.20.0 起不再种入任何免费渠道模型，模型统一由 AI 基座提供。
 */
class InstallSeedTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_TABLES = [
        'app_cmspro_aidev_projects',
        'app_cmspro_aidev_sessions',
        'app_cmspro_aidev_conversations',
        'app_cmspro_aidev_models',
        'app_cmspro_aidev_rules',
        'app_cmspro_aidev_skills',
        'app_cmspro_aidev_file_changes',
        'app_cmspro_aidev_tool_logs',
        'app_cmspro_aidev_memories',
        'app_cmspro_aidev_subtasks',
        'app_cmspro_aidev_tool_settings',
    ];

    public function test_fresh_install_creates_all_tables_and_does_not_seed_models(): void
    {
        (new Install())->install();

        // 1. 全部表已创建
        foreach (self::ALL_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "缺少表：{$table}");
        }

        // 2. 不再创建免费渠道用量表
        $this->assertFalse(Schema::hasTable('app_cmspro_aidev_model_usages'), '渠道用量表应已移除');

        // 3. 不再种入任何模型（模型由 AI 基座同步）
        $this->assertSame(0, DB::table('app_cmspro_aidev_models')->count(), '新装不应预置模型');

        // 4. models 表具备来源字段，且不再有免费渠道字段
        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_models', 'source'));
        $this->assertTrue(Schema::hasColumn('app_cmspro_aidev_models', 'base_model_id'));
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'is_builtin'));
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'channel'));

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
        $installer->upgrade('2.19.0', '2.20.0');

        // 重复安装/升级不产生重复数据，也不会凭空产生模型
        $this->assertSame(0, DB::table('app_cmspro_aidev_models')->count());
        $this->assertSame(3, DB::table('app_cmspro_aidev_rules')->count());
        $this->assertSame(30, DB::table('app_cmspro_aidev_skills')->count());
    }

    public function test_install_purges_legacy_free_models_and_usage_table(): void
    {
        // 模拟旧环境：先装出全表，再写回历史免费模型与用量表
        (new Install())->install();

        Schema::create('app_cmspro_aidev_model_usages', function ($table) {
            $table->unsignedBigInteger('id', true);
            $table->string('channel', 20);
            $table->string('period_type', 10);
            $table->string('period_key', 20);
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedBigInteger('token_count')->default(0);
            $table->timestamp('create_time')->nullable();
            $table->timestamp('update_time')->nullable();
        });

        DB::table('app_cmspro_aidev_models')->insert([
            'name' => 'Kilo Auto Free',
            'source' => 'local',
            'base_model_id' => 0,
            'provider' => 'custom',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'model' => 'kilo-auto/free',
            'status' => 1,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        DB::table('app_cmspro_aidev_models')->insert([
            'name' => '自建模型',
            'source' => 'local',
            'base_model_id' => 0,
            'provider' => 'custom',
            'api_base' => 'https://api.example.com/v1',
            'model' => 'my-model',
            'status' => 1,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        (new Install())->install();

        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['model' => 'kilo-auto/free']);
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['model' => 'my-model']);
        $this->assertFalse(Schema::hasTable('app_cmspro_aidev_model_usages'));
    }

    public function test_upgrade_drops_legacy_channel_columns_and_keeps_local_models(): void
    {
        // 模拟 2.15.x 旧环境：表里仍有 is_builtin / channel / is_valid / last_check_time 四列
        (new Install())->install();

        Schema::table('app_cmspro_aidev_models', function ($table) {
            $table->unsignedTinyInteger('is_builtin')->default(0);
            $table->string('channel', 20)->nullable();
            $table->unsignedTinyInteger('is_valid')->default(1);
            $table->timestamp('last_check_time')->nullable();
        });

        // 历史免费记录（provider=custom，渠道地址 + is_builtin=1）
        DB::table('app_cmspro_aidev_models')->insert([
            'name' => 'DeepSeek V4 Flash Free',
            'provider' => 'custom',
            'api_base' => 'https://opencode.ai/zen/v1',
            'model' => 'deepseek-v4-flash-free',
            'is_builtin' => 1,
            'channel' => 'zen',
            'is_valid' => 1,
            'status' => 1,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        // 用户自建模型（provider=custom 但地址不是免费渠道，必须保留）
        DB::table('app_cmspro_aidev_models')->insert([
            'name' => '我的自建模型',
            'provider' => 'custom',
            'api_base' => 'https://api.example.com/v1',
            'model' => 'custom-chat',
            'is_builtin' => 0,
            'is_valid' => 1,
            'status' => 1,
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        (new Install())->upgrade('2.15.3', '2.20.0');

        $this->assertDatabaseMissing('app_cmspro_aidev_models', ['model' => 'deepseek-v4-flash-free']);
        $this->assertDatabaseHas('app_cmspro_aidev_models', ['model' => 'custom-chat', 'source' => 'local']);
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'is_builtin'), 'is_builtin 列应被删除');
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'channel'), 'channel 列应被删除');
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'is_valid'), 'is_valid 列应被删除');
        $this->assertFalse(Schema::hasColumn('app_cmspro_aidev_models', 'last_check_time'), 'last_check_time 列应被删除');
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
