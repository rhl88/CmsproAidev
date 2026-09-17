<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Controllers\Admin\Api\DevSettingApiController;
use App\Apps\CmsproAidev\Models\DevSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 开发信息配置 API 测试：首次使用引导 + 保存后重写 CMSPRO.md 规则「当前开发信息」段
 */
class DevSettingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTables();
        $this->seedCmsproRule();
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_dev_settings')) {
            Schema::create('app_cmspro_aidev_dev_settings', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('site_url', 500)->default('');
                $table->string('admin_account', 255)->default('');
                $table->string('frontend_account', 255)->default('');
                $table->unsignedTinyInteger('skipped')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
        if (!Schema::hasTable('app_cmspro_aidev_rules')) {
            Schema::create('app_cmspro_aidev_rules', function ($table) {
                $table->unsignedBigInteger('id', true);
                $table->string('name', 100);
                $table->string('source', 100)->nullable();
                $table->text('content');
                $table->unsignedInteger('priority')->default(0);
                $table->unsignedTinyInteger('enabled')->default(1);
                $table->unsignedTinyInteger('is_builtin')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 种子 CMSPRO.md 规则记录（模拟 Install::seedRulesAndSkills 的入库形态）
     */
    protected function seedCmsproRule(): void
    {
        $content = "# PHP 开发编码规范\n\n### 当前开发信息\n"
            . "- 开发环境访问地址：http://www.cmspro.com\n"
            . "- 开发环境后台账号：admin / admin123\n"
            . "- 开发环境前端账号：test / 123456\n\n> **开发环境已配置完成**\n";
        DB::table('app_cmspro_aidev_rules')->insert([
            'name' => 'CMSPRO.md - PHP开发编码规范',
            'source' => 'CMSPRO.md',
            'content' => $content,
            'priority' => 10,
            'enabled' => 1,
            'is_builtin' => 1,
            'create_time' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function ruleContent(): string
    {
        return (string) DB::table('app_cmspro_aidev_rules')->where('source', 'CMSPRO.md')->value('content');
    }

    protected function saveSettings(array $payload): array
    {
        $request = Request::create('/api/admin/cmspro/aidev/dev-settings', 'POST', $payload);

        return (new DevSettingApiController())->saveSettings($request);
    }

    /**
     * 未配置时：GET 返回 configured=false（对话页首次使用弹窗的判定依据）
     */
    public function test_unconfigured_returns_not_configured(): void
    {
        $result = (new DevSettingApiController())->settings();

        $this->assertSame(0, $result['code']);
        $this->assertFalse($result['data']['configured']);
        $this->assertFalse($result['data']['skipped']);
        $this->assertSame('', $result['data']['site_url']);
    }

    /**
     * 保存后：rules 表 CMSPRO.md 的「当前开发信息」段被重写为实际值
     */
    public function test_save_rewrites_rule_dev_section(): void
    {
        $result = $this->saveSettings([
            'site_url' => 'http://shop.example.com',
            'admin_account' => 'root / root@123',
            'frontend_account' => 'buyer / buyer@123',
        ]);

        $this->assertSame(0, $result['code']);
        $this->assertTrue($result['data']['configured']);
        $this->assertTrue($result['data']['rule_updated']);

        $content = $this->ruleContent();
        $this->assertStringContainsString('- 开发环境访问地址：http://shop.example.com', $content);
        $this->assertStringContainsString('- 开发环境后台账号：root / root@123', $content);
        $this->assertStringContainsString('- 开发环境前端账号：buyer / buyer@123', $content);
        // 打包默认值不再出现
        $this->assertStringNotContainsString('admin / admin123', $content);
        // 段落外内容保持不变（以应用包文件为真源同步全文）
        $this->assertStringContainsString('> **开发环境已配置完成，禁止重复启动服务**', $content);
    }

    /**
     * 幂等：多次保存不叠加段落，始终以文件模板为真源单段替换
     */
    public function test_save_is_idempotent(): void
    {
        $this->saveSettings([
            'site_url' => 'http://shop.example.com',
            'admin_account' => 'root / root@123',
            'frontend_account' => 'buyer / buyer@123',
        ]);
        $this->saveSettings([
            'site_url' => 'http://v2.example.com',
            'admin_account' => 'admin2 / abc123',
            'frontend_account' => 'user2 / xyz789',
        ]);

        $content = $this->ruleContent();
        $this->assertSame(1, substr_count($content, '### 当前开发信息'), '多次保存只保留一个开发信息段');
        $this->assertStringContainsString('- 开发环境访问地址：http://v2.example.com', $content);
        $this->assertStringNotContainsString('http://shop.example.com', $content);
    }

    /**
     * 账号留空时：规则段显示「未配置」占位，段落结构保持完整
     */
    public function test_empty_accounts_show_placeholder(): void
    {
        $this->saveSettings([
            'site_url' => 'http://shop.example.com',
            'admin_account' => '',
            'frontend_account' => null,
        ]);

        $content = $this->ruleContent();
        $this->assertStringContainsString('- 开发环境后台账号：未配置', $content);
        $this->assertStringContainsString('- 开发环境前端账号：未配置', $content);
    }

    /**
     * 跳过引导：skip 后 GET 返回 skipped=true（对话页不再自动弹窗）
     */
    public function test_skip_marks_flag(): void
    {
        (new DevSettingApiController())->skip();

        $result = (new DevSettingApiController())->settings();
        $this->assertTrue($result['data']['skipped']);
    }

    /**
     * 保存配置后：skipped 标志自动清除（后续修改信息仍走管理页，弹窗不再干扰）
     */
    public function test_save_clears_skipped(): void
    {
        (new DevSettingApiController())->skip();
        $this->saveSettings(['site_url' => 'http://shop.example.com']);

        $result = (new DevSettingApiController())->settings();
        $this->assertTrue($result['data']['configured']);
        $this->assertFalse($result['data']['skipped']);
    }

    /**
     * 配置行落库校验：单行表 id=1，重复保存不产生新行
     */
    public function test_save_keeps_single_row(): void
    {
        $this->saveSettings(['site_url' => 'http://shop.example.com']);
        $this->saveSettings(['site_url' => 'http://v2.example.com']);

        $this->assertSame(1, DB::table('app_cmspro_aidev_dev_settings')->count());
        $setting = DevSetting::fetch();
        $this->assertSame('http://v2.example.com', $setting->site_url);
        $this->assertTrue($setting->isConfigured());
    }
}
