<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\DevSetting;
use App\Apps\CmsproAidev\Models\Rule;
use App\Apps\CmsproAidev\Models\Skill;
use App\Apps\CmsproAidev\Services\RulePackageSyncService;
use App\Models\AdminUser;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * 规则技能包在线同步服务测试。
 *
 * 覆盖：检查更新（版本对比/错误归一化）、全量同步（清空内置项后重建）、
 * 同步前备份、开发信息回填、应用升级种子守卫（已纳入规则包管理时跳过文件种子）。
 *
 * 用 Http::fake 拦截版本服务请求，避免测试依赖外网。
 */
class RulePackageSyncTest extends TestCase
{
    use RefreshDatabase;

    /** 本测试类生成的临时 ZIP 路径 */
    private array $tempZipFiles = [];

    /** 登录管理员（应用 API 路由带 auth:admin 中间件） */
    private AdminUser $admin;

    /**
     * setUp 时已存在的子目录快照（相对路径 => 子目录名列表）。
     *
     * storage_path() 指向项目真实 storage，测试与生产共用；tearDown 据此只删
     * 本次测试新增的目录，避免误删生产备份。
     *
     * @var array<string, array<int, string>>
     */
    private array $preExistingDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        (new Install())->createTables();

        // 注册应用服务提供者（测试环境应用未启用，路由不会自动加载）
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);

        // 植入管理员账号供端点测试登录
        $this->seed(AdminRoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->admin = AdminUser::first();

        // 记录真实 storage 中已存在的备份/临时子目录，供 tearDown 排除
        foreach (['app_cmspro_aidev/temp', 'app_cmspro_aidev/rules_backup'] as $relative) {
            $dir = storage_path($relative);
            $this->preExistingDirs[$relative] = is_dir($dir)
                ? array_map('basename', glob($dir.'/*', GLOB_ONLYDIR) ?: [])
                : [];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempZipFiles as $tempZip) {
            @unlink($tempZip);
        }
        $this->tempZipFiles = [];

        // 仅清理本测试自己创建的目录，绝不触碰真实 storage 中已存在的备份。
        //
        // 重要：storage_path() 指向项目真实 storage，测试与生产共用同一路径。
        // 早期实现无条件删除 app_cmspro_aidev/{temp,rules_backup}，导致跑全量
        // 回归时把生产环境的规则/技能备份一并清空（真实事故）。现改为「只删本
        // 次测试新建的目录」：记录 setUp 前的既有目录，tearDown 时只删新增项。
        foreach (['app_cmspro_aidev/temp', 'app_cmspro_aidev/rules_backup'] as $relative) {
            $dir = storage_path($relative);
            if (! is_dir($dir)) {
                continue;
            }
            foreach (glob($dir.'/*', GLOB_ONLYDIR) ?: [] as $sub) {
                if (! in_array(basename($sub), $this->preExistingDirs[$relative] ?? [], true)) {
                    File::deleteDirectory($sub);
                }
            }
            // 空目录才移除，避免误删仍含真实备份的目录
            if (($this->preExistingDirs[$relative] ?? []) === [] && count(glob($dir.'/*') ?: []) === 0) {
                @rmdir($dir);
            }
        }

        parent::tearDown();
    }

    /**
     * 构造规则技能包发布包 ZIP（规范化结构：rules/ + skills/<目录>/SKILL.md）。
     *
     * @param  array<string,string>  $rules
     * @param  array<string,array<string,string>>  $skills
     */
    private function buildPackageZip(array $rules, array $skills): string
    {
        $zipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aidev_rules_'.uniqid('', true).'.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($rules as $name => $content) {
            $zip->addFromString('rules/'.$name.'.md', $content);
        }
        foreach ($skills as $skillName => $files) {
            foreach ($files as $relative => $content) {
                $zip->addFromString('skills/'.$skillName.'/'.$relative, $content);
            }
        }
        $zip->close();

        $this->tempZipFiles[] = $zipPath;

        return $zipPath;
    }

    /**
     * 默认的合法规则包内容（含开发信息占位符，检验回填）。
     *
     * @return array{0:array<string,string>,1:array<string,array<string,string>>}
     */
    private function defaultPackage(): array
    {
        return [
            [
                '01-CMSPRO开发规范' => "# PHP 开发编码规范\n\n### 当前开发信息\n- 开发环境访问地址：<填写你的开发环境地址>\n- 开发环境后台账号：<由环境管理员提供>\n- 开发环境前端账号：<由环境管理员提供>\n",
                '02-CMSPRO协作总则' => "# 协作总则\n",
            ],
            [
                'app-acceptance' => [
                    'SKILL.md' => "---\nname: \"app-acceptance\"\ndescription: \"应用验收技能\"\n---\n\n# 验收技能\n",
                    'references/checklist.md' => "# 检查清单\n",
                ],
                'laravel-testing' => [
                    'SKILL.md' => "---\nname: \"laravel-testing\"\ndescription: \"Laravel 测试技能\"\n---\n\n# 测试技能\n",
                ],
            ],
        ];
    }

    /**
     * 伪造版本服务响应：latest 接口 + 下载接口。
     */
    private function fakeRemote(string $version, ?array $package = null): void
    {
        [$rules, $skills] = $package ?? $this->defaultPackage();
        $zipPath = $this->buildPackageZip($rules, $skills);
        $binary = (string) file_get_contents($zipPath);

        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response([
                'code' => 0,
                'message' => 'ok',
                'data' => [
                    'version' => $version,
                    'rule_count' => count($rules),
                    'skill_count' => count($skills),
                    'manifest' => ['rules' => array_keys($rules), 'skills' => array_keys($skills)],
                    'changelog' => '测试更新说明',
                    'download_url' => '/api/versionsvr/assistant-rules/download/'.$version,
                ],
            ], 200),
            '*/api/versionsvr/assistant-rules/download/*' => Http::response($binary, 200, [
                'Content-Type' => 'application/zip',
            ]),
        ]);
    }

    // ============ 检查更新 ============

    public function test_check_reports_update_when_remote_newer(): void
    {
        DevSetting::updateOrCreate(['id' => 1], ['rules_package_version' => '1.0.0']);
        $this->fakeRemote('1.1.0');

        $result = app(RulePackageSyncService::class)->checkUpdate();

        $this->assertTrue($result['configured']);
        $this->assertTrue($result['has_update']);
        $this->assertSame('1.1.0', $result['remote_version']);
        $this->assertSame('1.0.0', $result['local_version']);
        $this->assertSame(2, $result['rule_count']);
        $this->assertSame(2, $result['skill_count']);
        $this->assertSame('测试更新说明', $result['changelog']);
    }

    public function test_check_reports_no_update_when_same_version(): void
    {
        DevSetting::updateOrCreate(['id' => 1], ['rules_package_version' => '1.1.0']);
        $this->fakeRemote('1.1.0');

        $result = app(RulePackageSyncService::class)->checkUpdate();

        $this->assertTrue($result['configured']);
        $this->assertFalse($result['has_update']);
    }

    public function test_check_normalizes_remote_error(): void
    {
        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response([
                'code' => 50006,
                'message' => '暂无已发布的规则技能包',
            ], 200),
        ]);

        $result = app(RulePackageSyncService::class)->checkUpdate();

        $this->assertTrue($result['configured']);
        $this->assertFalse($result['has_update']);
        $this->assertStringContainsString('暂无已发布', $result['error']);
    }

    // ============ 全量同步 ============

    public function test_sync_purges_builtins_and_imports_package(): void
    {
        // 预置旧内置规则/技能（模拟应用包种子结果）
        Rule::create(['name' => '旧规则', 'source' => 'OLD.md', 'content' => '# 旧规则', 'priority' => 10, 'enabled' => 1, 'is_builtin' => 1]);
        Skill::create(['name' => 'brainstorming', 'trigger_condition' => '旧', 'description' => '旧', 'content' => '# 旧技能', 'priority' => 10, 'enabled' => 1, 'is_builtin' => 1]);
        Skill::create(['name' => 'using-superpowers', 'trigger_condition' => '旧', 'description' => '旧', 'content' => '# 旧技能', 'priority' => 9, 'enabled' => 1, 'is_builtin' => 1]);
        // 用户自定义项（不应被清空）
        Rule::create(['name' => '我的自定义规则', 'source' => '自定义', 'content' => '# 自定义', 'priority' => 5, 'enabled' => 1, 'is_builtin' => 0]);
        Skill::create(['name' => '我的自定义技能', 'trigger_condition' => '自定义', 'description' => '自定义', 'content' => '# 自定义', 'priority' => 5, 'enabled' => 1, 'is_builtin' => 0]);

        $this->fakeRemote('2.0.0');
        $result = app(RulePackageSyncService::class)->sync();

        // 内置项已按规则包重建，用户自定义项保留
        $this->assertSame(2, $result['rules']);
        $this->assertSame(2, $result['skills']);
        $this->assertSame(1, $result['deleted_rules']);
        $this->assertSame(2, $result['deleted_skills']);

        $this->assertDatabaseMissing('app_cmspro_aidev_rules', ['source' => 'OLD.md']);
        $this->assertDatabaseMissing('app_cmspro_aidev_skills', ['name' => 'brainstorming']);
        $this->assertDatabaseMissing('app_cmspro_aidev_skills', ['name' => 'using-superpowers']);

        $this->assertDatabaseHas('app_cmspro_aidev_rules', ['source' => '01-CMSPRO开发规范.md', 'is_builtin' => 1]);
        $this->assertDatabaseHas('app_cmspro_aidev_skills', ['name' => 'app-acceptance', 'is_builtin' => 1]);
        $this->assertDatabaseHas('app_cmspro_aidev_skills', ['name' => 'laravel-testing', 'is_builtin' => 1]);

        // 用户自定义项不受影响
        $this->assertDatabaseHas('app_cmspro_aidev_rules', ['source' => '自定义']);
        $this->assertDatabaseHas('app_cmspro_aidev_skills', ['name' => '我的自定义技能']);
    }

    public function test_sync_records_version_and_backs_up(): void
    {
        Rule::create(['name' => '旧规则', 'source' => 'OLD.md', 'content' => '# 旧规则', 'priority' => 10, 'enabled' => 1, 'is_builtin' => 1]);

        $this->fakeRemote('3.0.0');
        $result = app(RulePackageSyncService::class)->sync();

        // 版本号落库，供后续检查更新对比
        $this->assertSame('3.0.0', DevSetting::fetch()->rules_package_version);
        $this->assertNotNull(DevSetting::fetch()->rules_package_synced_at);

        // 备份目录含被清空的内置项内容
        $this->assertDirectoryExists($result['backup_path']);
        $this->assertFileExists($result['backup_path'].'/rules.json');
        $backup = json_decode((string) file_get_contents($result['backup_path'].'/rules.json'), true);
        $this->assertSame('旧规则', $backup[0]['name']);
    }

    public function test_sync_derives_names_from_directory_convention(): void
    {
        $this->fakeRemote('4.0.0');
        app(RulePackageSyncService::class)->sync();

        // 规则：标识取文件名、展示名取正文 H1
        $rule = Rule::where('source', '01-CMSPRO开发规范.md')->first();
        $this->assertNotNull($rule);
        $this->assertSame('PHP 开发编码规范', $rule->name);

        // 技能：标识取目录名、触发条件取 frontmatter description
        $skill = Skill::where('name', 'app-acceptance')->first();
        $this->assertNotNull($skill);
        $this->assertSame('应用验收技能', $skill->trigger_condition);

        // 技能附属文件落盘到应用 Skills/<技能名>/ 下
        $attachment = base_path('app/Apps/CmsproAidev/Skills/app-acceptance/references/checklist.md');
        $this->assertFileExists($attachment);
        @unlink($attachment);
        @rmdir(dirname($attachment));
    }

    public function test_sync_fills_dev_info_placeholder(): void
    {
        DevSetting::updateOrCreate(['id' => 1], [
            'site_url' => 'http://www.cmspro.com',
            'admin_account' => 'admin / admin123',
            'frontend_account' => 'test / 123456',
        ]);

        $this->fakeRemote('5.0.0');
        app(RulePackageSyncService::class)->sync();

        $rule = Rule::where('source', '01-CMSPRO开发规范.md')->first();
        $this->assertNotNull($rule);
        // 包内占位符应被本站点真实环境信息替换
        $this->assertStringContainsString('http://www.cmspro.com', $rule->content);
        $this->assertStringContainsString('admin / admin123', $rule->content);
        $this->assertStringNotContainsString('<填写你的开发环境地址>', $rule->content);
    }

    public function test_sync_rejects_non_zip_download(): void
    {
        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response([
                'code' => 0,
                'data' => ['version' => '6.0.0', 'download_url' => '/api/versionsvr/assistant-rules/download/6.0.0'],
            ], 200),
            '*/api/versionsvr/assistant-rules/download/*' => Http::response('<html>404 Not Found</html>', 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('不是有效的 ZIP');

        app(RulePackageSyncService::class)->sync();
    }

    // ============ 应用升级种子守卫 ============

    public function test_install_skips_seed_when_package_managed(): void
    {
        // 模拟已完成规则包同步（版本号非空）
        DevSetting::updateOrCreate(['id' => 1], ['rules_package_version' => '9.0.0']);
        // 清掉全部内置项，模拟同步后的状态
        Rule::where('is_builtin', 1)->delete();
        Skill::where('is_builtin', 1)->delete();

        // 应用升级（幂等复用 install）
        (new Install())->install();

        // 文件种子应被跳过：内置项不应被从应用包重新种回
        $this->assertSame(0, Rule::where('is_builtin', 1)->count());
        $this->assertSame(0, Skill::where('is_builtin', 1)->count());
    }

    public function test_install_seeds_builtins_when_not_package_managed(): void
    {
        // 未纳入规则包管理（版本号为空）：应正常执行文件种子
        (new Install())->install();

        $this->assertGreaterThan(0, Rule::where('is_builtin', 1)->count());
        $this->assertGreaterThan(0, Skill::where('is_builtin', 1)->count());
    }

    // ============ 端点 ============

    public function test_check_endpoint_returns_status(): void
    {
        $this->fakeRemote('7.0.0');

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/rules-package/check');

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $response->assertJsonPath('data.remote_version', '7.0.0');
    }

    public function test_status_endpoint_returns_local_version(): void
    {
        DevSetting::updateOrCreate(['id' => 1], ['rules_package_version' => '8.0.0']);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/admin/cmspro/aidev/rules-package/status');

        $response->assertOk();
        $response->assertJsonPath('data.local_version', '8.0.0');
    }

    public function test_sync_endpoint_reports_failure_gracefully(): void
    {
        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response('<html>503</html>', 503),
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/rules-package/sync');

        $response->assertOk();
        $response->assertJsonPath('code', 50030);
    }

    // ============ 大文件与事务（v2.11.11 修复回归） ============

    public function test_sync_imports_large_rule_content(): void
    {
        // 规则包含数百 KB 的规范文档（如 CmsPro-v5-应用开发文档.md 约 301KB），
        // 原 TEXT 列（MySQL 上限 64KB）会触发 1406 Data too long 并中断同步
        $bigContent = "# 大型规范文档\n\n".str_repeat('规范内容行。', 30000); // 约 180KB
        $this->fakeRemote('10.0.0', [
            ['大文档' => $bigContent, '小文档' => "# 小文档\n"],
            [],
        ]);

        $result = app(RulePackageSyncService::class)->sync();

        $this->assertSame(2, $result['rules']);

        $rule = Rule::where('source', '大文档.md')->first();
        $this->assertNotNull($rule);
        $this->assertSame(strlen($bigContent), strlen($rule->content));
    }

    public function test_sync_rolls_back_when_import_fails(): void
    {
        // 预置旧内置项
        Rule::create(['name' => '旧规则A', 'source' => 'OLD-A.md', 'content' => '# A', 'priority' => 10, 'enabled' => 1, 'is_builtin' => 1]);
        Skill::create(['name' => 'old-skill', 'trigger_condition' => 'x', 'description' => 'x', 'content' => '# S', 'priority' => 10, 'enabled' => 1, 'is_builtin' => 1]);

        // 伪造包：规则正常、技能内容触发落库异常（触发 SQLite 侧的失败路径）
        [$rules, $skills] = $this->defaultPackage();
        $zipPath = $this->buildPackageZip($rules, $skills);
        $binary = (string) file_get_contents($zipPath);
        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response([
                'code' => 0,
                'data' => ['version' => '11.0.0', 'download_url' => '/api/versionsvr/assistant-rules/download/11.0.0'],
            ], 200),
            '*/api/versionsvr/assistant-rules/download/*' => Http::response($binary, 200),
        ]);

        // 让技能表在写入阶段抛错：直接删除 skills 表，模拟落库失败
        \Illuminate\Support\Facades\Schema::drop('app_cmspro_aidev_skills');

        try {
            app(RulePackageSyncService::class)->sync();
            $this->fail('预期同步失败但未抛出异常');
        } catch (\Throwable $e) {
            // 预期：事务回滚
        }

        // 关键断言：旧内置规则未被清除（回滚生效），不存在半成品状态
        $this->assertDatabaseHas('app_cmspro_aidev_rules', ['source' => 'OLD-A.md']);
        $this->assertSame(1, Rule::where('is_builtin', 1)->count());
    }

    public function test_sync_records_version_only_after_success(): void
    {
        [$rules, $skills] = $this->defaultPackage();
        $zipPath = $this->buildPackageZip($rules, $skills);
        $binary = (string) file_get_contents($zipPath);
        Http::fake([
            '*/api/versionsvr/assistant-rules/latest' => Http::response([
                'code' => 0,
                'data' => ['version' => '12.0.0', 'download_url' => '/api/versionsvr/assistant-rules/download/12.0.0'],
            ], 200),
            '*/api/versionsvr/assistant-rules/download/*' => Http::response($binary, 200),
        ]);

        // 破坏技能表使同步失败
        \Illuminate\Support\Facades\Schema::drop('app_cmspro_aidev_skills');

        try {
            app(RulePackageSyncService::class)->sync();
        } catch (\Throwable $e) {
            // 忽略
        }

        // 失败时不应记录已同步版本（否则会被升级种子守卫误判为「已纳入规则包管理」）
        $this->assertSame('', (string) DevSetting::fetch()->rules_package_version);
    }

    public function test_teardown_does_not_delete_preexisting_backup(): void
    {
        // 回归防护：storage_path 指向项目真实 storage，测试与生产共用。
        // 早期 tearDown 无条件删除 rules_backup 目录，跑全量回归时把生产备份清空。
        $sentinel = storage_path('app_cmspro_aidev/rules_backup/19990101_000000');
        File::makeDirectory($sentinel, 0755, true);
        File::put($sentinel.'/rules.json', '{"sentinel":true}');

        // 触发一次同步（会新建本次的备份目录）
        $this->fakeRemote('13.0.0');
        app(RulePackageSyncService::class)->sync();

        // 手动执行与 tearDown 相同的清理动作后，哨兵目录必须仍在
        $this->invokeTeardown();

        $this->assertDirectoryExists($sentinel, 'tearDown 不应删除既有备份目录');
        $this->assertFileExists($sentinel.'/rules.json');

        File::deleteDirectory($sentinel);
    }

    /**
     * 触发本测试类的 tearDown（验证清理边界）。
     */
    private function invokeTeardown(): void
    {
        // 重新快照既有目录（模拟 setUp 已完成的状态），再执行清理
        $this->preExistingDirs = [];
        foreach (['app_cmspro_aidev/temp', 'app_cmspro_aidev/rules_backup'] as $relative) {
            $dir = storage_path($relative);
            $this->preExistingDirs[$relative] = is_dir($dir)
                ? array_map('basename', glob($dir.'/*', GLOB_ONLYDIR) ?: [])
                : [];
        }
        $this->tearDown();
    }

    // ============ 从应用包源文件恢复 ============

    public function test_restore_from_app_package_imports_rules_and_skills(): void
    {
        Rule::where('is_builtin', 1)->delete();
        Skill::where('is_builtin', 1)->delete();

        $stats = app(RulePackageSyncService::class)->restoreFromAppPackage();

        // 应用包内 Rules/ 有 3 个 md，Skills/ 有 30 个技能目录
        $this->assertSame(3, $stats['rules']);
        $this->assertSame(30, $stats['skills']);

        $this->assertDatabaseHas('app_cmspro_aidev_rules', ['source' => 'CMSPRO.md', 'is_builtin' => 1]);
        $this->assertDatabaseHas('app_cmspro_aidev_skills', ['name' => 'brainstorming', 'is_builtin' => 1]);
        $this->assertDatabaseHas('app_cmspro_aidev_skills', ['name' => 'test-driven-development', 'is_builtin' => 1]);
    }

    public function test_restore_does_not_overwrite_existing(): void
    {
        Rule::create(['name' => '我改过的名字', 'source' => 'CLAUDE.md', 'content' => '# 自定义内容', 'priority' => 99, 'enabled' => 1, 'is_builtin' => 1]);

        $stats = app(RulePackageSyncService::class)->restoreFromAppPackage(false);

        // CLAUDE.md 已存在，不应被覆盖（源文件共 3 个 md，此处仅新增 2 个）
        $this->assertSame(2, $stats['rules']);
        $this->assertSame(0, $stats['skills']);
        $this->assertSame('# 自定义内容', Rule::where('source', 'CLAUDE.md')->value('content'));
    }

    public function test_restore_endpoint(): void
    {
        Skill::where('is_builtin', 1)->delete();

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/rules-package/restore');

        $response->assertOk();
        $response->assertJsonPath('code', 0);
        $response->assertJsonPath('data.skills', 30);
    }
}