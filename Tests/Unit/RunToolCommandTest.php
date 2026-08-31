<?php

namespace App\Apps\CmsproAidev\Tests\Unit;

use App\Apps\CmsproAidev\Console\Commands\RunToolCommand;
use App\Apps\CmsproAidev\Models\ToolLog;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * RunToolCommand（aidev:run-tool）单元测试
 *
 * php-cgi 环境下审批接口派生本命令独立进程执行已审批工具。
 * 覆盖：正常执行回写 done、非 executing 状态跳过、启动参数缺失回写失败终态、
 * ServiceProvider 命令注册。
 *
 * 注：应用未在数据库启用时 ServiceProvider 不会自动加载，
 * 测试中手动 register 以便 Artisan 解析 aidev:run-tool 命令。
 */
class RunToolCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 手工建表（SQLite 测试库，结构与应用 Install.php 同构）
        if (!Schema::hasTable('app_cmspro_aidev_tool_logs')) {
            Schema::create('app_cmspro_aidev_tool_logs', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('session_id')->nullable();
                $table->unsignedBigInteger('conversation_id')->nullable();
                $table->string('call_id', 64)->nullable();
                $table->string('name', 100);
                $table->json('arguments')->nullable();
                $table->json('result')->nullable();
                $table->boolean('success')->default(false);
                $table->string('error', 1000)->nullable();
                $table->string('status', 20)->default('done');
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 注册应用服务提供者（含 aidev:run-tool 命令注册）
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_tool_logs')) {
            Schema::dropIfExists('app_cmspro_aidev_tool_logs');
        }
        parent::tearDown();
    }

    protected function createExecutingLog(array $overrides = []): ToolLog
    {
        return ToolLog::create(array_merge([
            'session_id' => 1,
            'conversation_id' => 1,
            'call_id' => 'call_' . uniqid(),
            'name' => 'run_command',
            'arguments' => ['command' => 'echo hi'],
            'status' => ToolLog::STATUS_EXECUTING,
        ], []));
    }

    public function test_命令已注册到服务提供者(): void
    {
        $commands = \Illuminate\Support\Facades\Artisan::all();
        $this->assertArrayHasKey('aidev:run-tool', $commands, 'aidev:run-tool 命令应已注册');
    }

    #[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
    public function test_执行工具成功并回写done(): void
    {
        $log = $this->createExecutingLog();

        Cache::put(sprintf(RunToolCommand::PARAMS_CACHE_KEY, $log->id), [
            'session_id' => 1,
            'project_id' => 0,
        ], 60);

        $mock = $this->createMock(ToolService::class);
        $mock->method('executeTool')->willReturn([
            'success' => true,
            'output' => 'ok',
            'exit_code' => 0,
        ]);
        $this->app->instance(ToolService::class, $mock);

        $this->artisan('aidev:run-tool', ['logId' => $log->id])
            ->assertExitCode(0);

        $log->refresh();
        $this->assertEquals(ToolLog::STATUS_DONE, $log->status);
        $this->assertTrue((bool) $log->success);
        $this->assertNotNull($log->result);
        $this->assertNull($log->error);
    }

    public function test_非executing状态直接跳过(): void
    {
        $log = ToolLog::create([
            'session_id' => 1,
            'conversation_id' => null,
            'name' => 'run_command',
            'arguments' => ['command' => 'echo hi'],
            'status' => ToolLog::STATUS_DONE,
        ]);

        $exit = $this->artisan('aidev:run-tool', ['logId' => $log->id]);
        $exit->assertExitCode(0);

        $log->refresh();
        $this->assertEquals(ToolLog::STATUS_DONE, $log->status, '非 executing 状态应跳过不重复执行');
        $this->assertFalse((bool) $log->success);
    }

    public function test_启动参数缺失回写失败终态(): void
    {
        $log = ToolLog::create([
            'session_id' => 1,
            'conversation_id' => null,
            'name' => 'run_command',
            'arguments' => [],
            'status' => ToolLog::STATUS_EXECUTING,
        ]);

        // 不预置 Cache 启动参数 → 回写失败终态
        $this->artisan('aidev:run-tool', ['logId' => $log->id])
            ->assertExitCode(1);

        $log->refresh();
        $this->assertEquals(ToolLog::STATUS_DONE, $log->status);
        $this->assertFalse((bool) $log->success);
        $this->assertStringContainsString('参数缺失或已过期', (string) $log->error);
    }
}
