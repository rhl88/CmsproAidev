<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Console\Commands\ExtractMemoryCommand;
use App\Apps\CmsproAidev\Models\Session;
use App\Apps\CmsproAidev\Services\MemoryExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 后台记忆提炼命令测试（v2.11.9）
 * 覆盖：Cache 参数正常派发提炼、缺失参数缺省值、参数缺失/过期时失败退出
 *
 * 注：应用未在数据库启用时 ServiceProvider 不会自动加载
 * （AppServiceProvider::registerEnabledApps 依赖 apps 表安装记录），
 * 测试中手动 register 以便 Artisan 解析 aidev:extract-memory 命令，
 * 与 RunToolCommandTest 采用同一模式。
 */
class ExtractMemoryCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Apps\CmsproAidev\Install)->createTables();
        // 注册应用服务提供者（含 aidev:extract-memory 命令注册）
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
    }

    private function putParams(int $sessionId, array $params): void
    {
        Cache::put(sprintf(ExtractMemoryCommand::PARAMS_CACHE_KEY, $sessionId), $params, now()->addMinutes(10));
    }

    public function test_command_extracts_memory_from_cached_params(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '命令会话']);
        $this->putParams($session->id, [
            'user_message' => '用户消息',
            'ai_reply' => 'AI 回复',
            'model_id' => 7,
        ]);

        $this->mock(MemoryExtractionService::class, function ($mock) use ($session) {
            $mock->shouldReceive('extractAndStore')
                ->once()
                ->with($session->id, '用户消息', 'AI 回复', 7);
        });

        $this->artisan('aidev:extract-memory', ['sessionId' => $session->id])
            ->assertSuccessful();
    }

    public function test_command_defaults_missing_params(): void
    {
        $session = Session::create(['project_id' => 1, 'title' => '缺省会话']);
        $this->putParams($session->id, []);

        $this->mock(MemoryExtractionService::class, function ($mock) use ($session) {
            $mock->shouldReceive('extractAndStore')
                ->once()
                ->with($session->id, '', '', null);
        });

        $this->artisan('aidev:extract-memory', ['sessionId' => $session->id])
            ->assertSuccessful();
    }

    public function test_command_fails_when_params_missing_or_expired(): void
    {
        $this->artisan('aidev:extract-memory', ['sessionId' => 99999])
            ->assertFailed();
    }
}
