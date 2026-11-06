<?php

namespace App\Apps\CmsproAidev\Console\Commands;

use App\Apps\CmsproAidev\Services\MemoryExtractionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 后台提炼会话记忆
 *
 * 使用场景：对话流结束后，提炼式记忆的模型调用（chatLite）若在 SSE 请求内同步执行，
 * 每轮对话需在流内多等一次 LLM 调用，拖长请求并占用 FPM worker。
 * Web 环境由 AidevApiController 经 BackgroundJobLauncher 派生本命令的独立后台进程执行，
 * 提炼脱离请求生命周期继续；CLI（测试/artisan）环境由控制器同步直接调用服务，不经本命令。
 *
 * 启动参数（用户消息/AI 回复/模型 ID）由控制器经 Cache 传递，命令取用后立即删除，
 * 避免对话内容进入命令行参数（ps 可见）或进程日志。
 */
class ExtractMemoryCommand extends Command
{
    protected $signature = 'aidev:extract-memory {sessionId : 会话 ID}';

    protected $description = '后台提炼会话记忆（对话流结束后由 Web 请求派生的独立进程调用）';

    /** 启动参数在 Cache 中的键名（与 AidevApiController 约定一致） */
    public const PARAMS_CACHE_KEY = 'aidev:memory:params:%d';

    public function handle(): int
    {
        $sessionId = (int) $this->argument('sessionId');

        $params = Cache::pull(sprintf(self::PARAMS_CACHE_KEY, $sessionId));
        if (!is_array($params)) {
            Log::warning('后台记忆提炼启动参数缺失或已过期', ['session_id' => $sessionId]);

            return self::FAILURE;
        }

        app(MemoryExtractionService::class)->extractAndStore(
            $sessionId,
            (string) ($params['user_message'] ?? ''),
            (string) ($params['ai_reply'] ?? ''),
            isset($params['model_id']) ? (int) $params['model_id'] : null
        );

        return self::SUCCESS;
    }
}
