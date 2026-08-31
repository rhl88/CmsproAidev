<?php

namespace App\Apps\CmsproAidev\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 后台 artisan 命令进程启动器（php-cgi 等 FastCGI 无 finish 能力环境共用）
 *
 * 使用场景：运行环境无 fastcgi_finish_request（Windows 宝塔 php-cgi、LiteSpeed lsphp 等），
 * HTTP 请求无法在脚本结束前发送响应，审批后的长命令（test 等）若随请求进程执行会阻塞
 * 整个执行时长直至 Nginx fastcgi_read_timeout（约 60s）触发 504 Gateway Time-out。
 * 由 approveTool() 派生独立后台进程执行 artisan aidev:run-tool，本请求立即返回
 * executing 受理态，工具脱离请求生命周期继续执行，结果照常回写 ToolLog 供前端轮询。
 *
 * 启动参数（含命令入参等）经 Cache（Redis）传递，命令取用后即删：
 * 避免敏感信息进入命令行参数（ps 可见）或进程日志。
 */
class BackgroundJobLauncher
{
    /**
     * 派生后台进程执行 artisan 命令
     *
     * @param string $artisanCommand artisan 命令名（如 aidev:run-tool）
     * @param int    $contextId      上下文记录 ID（工具日志 ID）
     * @param array  $params         传递给命令的启动参数（Cache 中转，命令取用后即删）
     * @param string $cacheKeyFormat 参数 Cache 键模板（sprintf 格式，含一个 %d）
     */
    public static function launch(string $artisanCommand, int $contextId, array $params, string $cacheKeyFormat): void
    {
        Cache::put(sprintf($cacheKeyFormat, $contextId), $params, now()->addMinutes(10));

        // php-cgi 进程的 PHP_BINARY 指向 php-cgi（CGI SAPI，无法执行 CLI 任务），
        // 尝试切换同目录的 php.exe；Linux 下 PHP_BINARY 即 CLI 解释器，无需处理
        $phpBinary = PHP_BINARY;
        if (DIRECTORY_SEPARATOR === '\\' && stripos(basename($phpBinary), 'php-cgi') !== false) {
            $cliBinary = dirname($phpBinary) . DIRECTORY_SEPARATOR . 'php.exe';
            if (is_file($cliBinary)) {
                $phpBinary = $cliBinary;
            }
        }

        $artisan = base_path('artisan');

        if (DIRECTORY_SEPARATOR === '\\') {
            // popen 在 Windows 经 cmd /c 执行：start /B 创建无窗口后台进程，
            // 首个 "" 占位窗口标题，路径含空格时必须整体加引号
            $cmd = sprintf('start /B "" "%s" "%s" %s %d', $phpBinary, $artisan, $artisanCommand, $contextId);
        } else {
            $cmd = sprintf(
                '%s %s %s %d > /dev/null 2>&1 &',
                escapeshellarg($phpBinary),
                escapeshellarg($artisan),
                $artisanCommand,
                $contextId
            );
        }

        $handle = @popen($cmd, 'r');
        if ($handle !== false) {
            @pclose($handle);

            return;
        }

        Log::error('[cmspro.aidev] 后台任务进程启动失败', ['cmd' => $cmd, 'context_id' => $contextId]);
        throw new \RuntimeException('后台任务进程启动失败，请检查 PHP CLI 可执行文件是否可用');
    }
}