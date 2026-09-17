<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\CodeIndexService;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 代码符号索引测试（v2.11.0 轻量代码索引）
 * 覆盖：全量重建、单文件增量索引、删除清理、符号检索、重建 API
 * 使用真实存在的 CmsproDemo 应用目录作为扫描目标（索引写入 SQLite 内存库，无生产副作用）
 */
class CodeIndexApiTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private int $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
        $this->createTables();

        $this->admin = AdminUser::create([
            'username' => 'cidx_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);

        $this->projectId = (int) \DB::table('app_cmspro_aidev_projects')->insertGetId([
            'name' => '索引测试项目',
            'app_id' => 'cmspro.demo',
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);
    }

    public function test_rebuild_project_indexes_symbols(): void
    {
        $result = app(CodeIndexService::class)->rebuildProject($this->projectId);

        $this->assertTrue($result['success']);
        $this->assertGreaterThan(0, $result['files'], '应扫描到 PHP 文件');
        $this->assertGreaterThan(0, $result['symbols'], '应提取到代码符号');

        // ServiceProvider 类符号应入索引
        $hasProvider = \DB::table('app_cmspro_aidev_code_index')
            ->where('project_id', $this->projectId)
            ->where('symbol_type', 'class')
            ->where('symbol_name', 'ServiceProvider')
            ->exists();
        $this->assertTrue($hasProvider, 'ServiceProvider 类符号应存在');
    }

    public function test_rebuild_is_clean_full_rebuild(): void
    {
        // 预置脏数据（非本项目的符号），全量重建后应被清除
        \DB::table('app_cmspro_aidev_code_index')->insert([
            'project_id' => 999,
            'file_path' => 'Stale.php',
            'symbol_type' => 'class',
            'symbol_name' => 'StaleSymbol',
            'signature' => 'class StaleSymbol',
            'line_no' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $result = app(CodeIndexService::class)->rebuildProject($this->projectId);
        $this->assertTrue($result['success']);

        // 其他项目符号不受影响（仅清理本项目）
        $this->assertSame(1, \DB::table('app_cmspro_aidev_code_index')
            ->where('project_id', 999)->count());
        // 本项目符号全部为本次重建产出
        $this->assertSame($result['symbols'], \DB::table('app_cmspro_aidev_code_index')
            ->where('project_id', $this->projectId)->count());
    }

    public function test_search_symbols_returns_matching_definitions(): void
    {
        app(CodeIndexService::class)->rebuildProject($this->projectId);

        $results = app(CodeIndexService::class)->searchSymbols($this->projectId, 'ServiceProvider');

        $this->assertNotEmpty($results);
        foreach ($results as $row) {
            $this->assertArrayHasKey('symbol_name', $row);
            $this->assertArrayHasKey('file_path', $row);
            $this->assertArrayHasKey('line_no', $row);
            $this->assertGreaterThan(0, $row['line_no']);
            $this->assertStringContainsString('ServiceProvider', $row['symbol_name']);
        }
    }

    public function test_index_file_and_remove_file(): void
    {
        // indexFile 针对项目应用根的相对路径
        $count = app(CodeIndexService::class)->indexFile($this->projectId, 'ServiceProvider.php');
        $this->assertGreaterThan(0, $count);

        $rows = \DB::table('app_cmspro_aidev_code_index')
            ->where('project_id', $this->projectId)
            ->where('file_path', 'ServiceProvider.php')
            ->get();
        $this->assertCount($count, $rows);

        // 删除后符号清理
        app(CodeIndexService::class)->removeFile($this->projectId, 'ServiceProvider.php');
        $this->assertSame(0, \DB::table('app_cmspro_aidev_code_index')
            ->where('project_id', $this->projectId)
            ->where('file_path', 'ServiceProvider.php')
            ->count());
    }

    public function test_index_file_skips_non_php(): void
    {
        $this->assertSame(0, app(CodeIndexService::class)->indexFile($this->projectId, 'manifest.json'));
    }

    public function test_rebuild_api_endpoint(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/code-index/rebuild', [
                'project_id' => $this->projectId,
            ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonStructure(['data' => ['success', 'message', 'files', 'symbols']]);
    }

    public function test_rebuild_api_rejects_missing_project(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/api/admin/cmspro/aidev/code-index/rebuild', ['project_id' => 999999])
            ->assertStatus(422);
    }

    protected function createTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_projects')) {
            Schema::create('app_cmspro_aidev_projects', function ($table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->string('app_id', 100)->default('');
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aidev_code_index')) {
            Schema::create('app_cmspro_aidev_code_index', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('project_id');
                $table->string('file_path', 500);
                $table->string('symbol_type', 20);
                $table->string('symbol_name', 200);
                $table->string('signature', 1000)->nullable();
                $table->unsignedInteger('line_no')->default(0);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }
}