<?php

namespace App\Apps\CmsproAidev\Services\Tools;

use Illuminate\Support\Facades\Cache;

/**
 * 命令执行类工具（自 ToolService 拆出，优化点 6 纯重构）
 *
 * 覆盖：run_command（Artisan 白名单 + 独立 CLI 进程）、php_sandbox
 * （独立进程沙盒 + 危险函数黑名单）、跨进程取消标志（Redis 缓存）。
 * 白名单单一数据源 COMMAND_GROUPS 亦在此（ToolService 门面委托）。
 */
class CommandTools
{
    /**
     * 允许执行的 Artisan 命令白名单（按功能分组，单一数据源：校验/工具描述/设置页展示共用）
     *
     * 排除项及理由：
     * - db:wipe / migrate:fresh / migrate:refresh / migrate:reset：删库级破坏性操作
     * - serve / tinker / pail / db / dev：交互式或长驻进程，Web(FPM) 环境不适用
     * - key:generate / down / up：环境级高危操作
     * - make:model / make:controller 等：违反应用模块化架构（应用代码须手写在 app/Apps/ 下）
     */
    public const COMMAND_GROUPS = [
        '迁移管理' => [
            'migrate', 'migrate:status', 'migrate:rollback',
            'db:seed',
        ],
        '缓存与清理' => [
            'cache:clear', 'cache:forget', 'config:clear', 'view:clear', 'view:cache',
            'route:clear', 'optimize', 'optimize:clear', 'clear-compiled', 'package:discover',
        ],
        '路由与存储' => [
            'route:list', 'storage:link',
        ],
        '测试' => [
            'test', 'make:test', 'make:migration',
        ],
        '数据库与模型（只读）' => [
            'db:show', 'db:table', 'db:monitor', 'model:show',
        ],
        '环境与调试（只读）' => [
            'about', 'env', 'config:show', 'event:list', 'schedule:list', 'channel:list',
        ],
        '队列运维' => [
            'queue:failed', 'queue:monitor', 'queue:restart', 'queue:retry',
            'queue:prune-failed', 'queue:prune-batches', 'auth:clear-resets',
        ],
    ];
    /**
     * 全量白名单命令（扁平数组，校验用）
     *
     * @return string[]
     */
    public static function getAllowedCommands(): array
    {
        return array_values(array_merge(...array_values(self::COMMAND_GROUPS)));
    }
    /**
     * 命令分组清单（设置页展示用）
     *
     * @return array<int, array{group: string, commands: string[]}>
     */
    public static function getCommandGroups(): array
    {
        $groups = [];
        foreach (self::COMMAND_GROUPS as $group => $commands) {
            $groups[] = ['group' => $group, 'commands' => array_values($commands)];
        }
        return $groups;
    }
    /**
     * 沙盒 PHP 代码最大执行时长（秒）与输出上限（字节）
     */
    private const SANDBOX_TIMEOUT = 10;
    private const SANDBOX_MAX_OUTPUT = 65536;
    /**
     * Artisan 命令执行超时（秒）：普通命令 / 测试套件
     */
    private const COMMAND_TIMEOUT = 60;
    private const COMMAND_TIMEOUT_TEST = 300;
    /**
     * 命令输出上限（字节）
     */
    private const COMMAND_MAX_OUTPUT = 65536;
    /**
     * 取消标志缓存前缀与 TTL（秒）
     */
    private const CANCEL_CACHE_PREFIX = 'aidev:tool_cancel:';
    private const CANCEL_CACHE_TTL = 300;
    /**
     * keep-alive 心跳间隔（秒）：长任务执行期间定期回调，避免代理/浏览器空闲超时断开
     */
    private const KEEPALIVE_INTERVAL = 15;
    /**
     * 执行 Artisan 命令（白名单机制，独立 CLI 进程）
     *
     * 说明：Artisan::call() 在 Web(FPM) 环境下无 argv/STDIN，导致 test、db:table 等
     * 依赖终端上下文的命令报错。这里通过 proc_open 以 PHP_BINARY 启动独立 artisan
     * 进程执行，与 php_sandbox 一致的进程管理方式（超时保护 + 输出截断）。
     */
    public function executeRunCommand(array $arguments, ?string $callId, ?callable $onProgress): array
    {
        $command = trim($arguments['command'] ?? '');
        if (empty($command)) {
            return ['success' => false, 'error' => '命令不能为空'];
        }

        // 去除 "php artisan " 前缀
        $command = preg_replace('/^php\s+artisan\s+/i', '', $command);

        // 解析命令名
        $parts = preg_split('/\s+/', $command);
        $commandName = $parts[0] ?? '';

        // 白名单校验
        if (!in_array($commandName, self::getAllowedCommands(), true)) {
            return ['success' => false, 'error' => '命令不在白名单内，禁止执行：' . $commandName];
        }

        // 测试命令耗时较长，单独放宽超时
        $timeout = $commandName === 'test' ? self::COMMAND_TIMEOUT_TEST : self::COMMAND_TIMEOUT;

        // 独立 CLI 进程执行（PHP_BINARY 绝对路径 + artisan 入口，保证 argv/STDIN 存在）
        $phpBinary = PHP_BINARY ?: 'php';
        $artisan = base_path('artisan');
        $cmdLine = escapeshellarg($phpBinary) . ' ' . escapeshellarg($artisan) . ' ' . $command;

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($cmdLine, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['success' => false, 'error' => '命令进程启动失败'];
        }

        // 关闭 stdin：避免交互式命令（如 db:table 确认提示）挂起等待输入
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $lastKeepAlive = $start;

        while (true) {
            // 检查取消标志
            if ($callId !== null && $this->isCancelled($callId)) {
                proc_terminate($process);
                $this->clearCancel($callId);
                proc_close($process);
                return ['success' => false, 'error' => '用户已取消命令执行'];
            }

            // keep-alive：长任务执行期间定期回调，维持 SSE 连接不被代理/浏览器空闲超时断开
            if ($onProgress !== null && microtime(true) - $lastKeepAlive >= self::KEEPALIVE_INTERVAL) {
                $lastKeepAlive = microtime(true);
                call_user_func($onProgress);
            }

            $stdout .= fread($pipes[1], 8192);
            $stderr .= fread($pipes[2], 8192);
            $status = proc_get_status($process);
            if (!$status['running']) {
                // 进程退出后管道可能仍有缓冲：切阻塞模式读空至 EOF（写端已关，不会死锁）
                stream_set_blocking($pipes[1], true);
                stream_set_blocking($pipes[2], true);
                while (!feof($pipes[1])) { $stdout .= fread($pipes[1], 8192); }
                while (!feof($pipes[2])) { $stderr .= fread($pipes[2], 8192); }
                $this->clearCancel($callId);
                break;
            }
            if (microtime(true) - $start > $timeout) {
                proc_terminate($process);
                $this->clearCancel($callId);
                proc_close($process);
                return ['success' => false, 'error' => '命令执行超时（' . $timeout . '秒），已强制终止'];
            }
            usleep(50000);
        }

        $exitCode = $status['exitcode'] ?? -1;
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        // 输出截断，防止超长输出撑爆上下文
        if (strlen($stdout) > self::COMMAND_MAX_OUTPUT) {
            $stdout = substr($stdout, 0, self::COMMAND_MAX_OUTPUT) . "\n... (输出已截断)";
        }

        // 退出码非 0 视为失败（PHPUnit 断言失败也会非 0），但保留输出供定位
        if ($exitCode !== 0) {
            $msg = trim($stderr) ?: ('退出码 ' . $exitCode);
            return [
                'success' => false,
                'command' => $commandName,
                'error' => '命令执行失败：' . $msg,
                'output' => $stdout,
                'exit_code' => $exitCode,
            ];
        }

        return [
            'success' => true,
            'command' => $commandName,
            'output' => $stdout,
            'exit_code' => $exitCode,
        ];
    }
    /**
     * 代码沙盒：独立进程执行 PHP 片段，超时强制终止
     */
    public function executePhpSandbox(array $arguments, ?string $callId, ?callable $onProgress): array
    {
        $code = $arguments['code'] ?? '';
        if (trim($code) === '') {
            return ['success' => false, 'error' => '代码不能为空'];
        }
        // 禁止跨进程的危险调用（沙盒仅用于纯逻辑验证）
        $banned = ['exec(', 'shell_exec(', 'system(', 'passthru(', 'proc_open(', 'popen('];
        foreach ($banned as $fn) {
            if (stripos($code, $fn) !== false) {
                return ['success' => false, 'error' => '沙盒禁止调用进程执行函数：' . trim($fn, '(')];
            }
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'aidev_sb_') . '.php';
        file_put_contents($tmpFile, '<?php ' . $code);

        // 使用当前 PHP 解释器绝对路径，避免 Web 环境 PATH 中无 php 命令
        $phpBinary = PHP_BINARY ?: 'php';

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(escapeshellarg($phpBinary) . ' ' . escapeshellarg($tmpFile), $descriptors, $pipes);
        if (!is_resource($process)) {
            unlink($tmpFile);
            return ['success' => false, 'error' => '沙盒进程启动失败'];
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $lastKeepAlive = $start;

        while (true) {
            // 检查取消标志
            if ($callId !== null && $this->isCancelled($callId)) {
                proc_terminate($process);
                $this->clearCancel($callId);
                foreach ($pipes as $pipe) { @fclose($pipe); }
                proc_close($process);
                unlink($tmpFile);
                return ['success' => false, 'error' => '用户已取消代码执行'];
            }

            // keep-alive：长任务执行期间定期回调，维持 SSE 连接不被代理/浏览器空闲超时断开
            if ($onProgress !== null && microtime(true) - $lastKeepAlive >= self::KEEPALIVE_INTERVAL) {
                $lastKeepAlive = microtime(true);
                call_user_func($onProgress);
            }

            $stdout .= fread($pipes[1], 8192);
            $stderr .= fread($pipes[2], 8192);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $this->clearCancel($callId);
                break;
            }
            if (microtime(true) - $start > self::SANDBOX_TIMEOUT) {
                proc_terminate($process);
                $this->clearCancel($callId);
                proc_close($process);
                unlink($tmpFile);
                return ['success' => false, 'error' => '代码执行超时（' . self::SANDBOX_TIMEOUT . '秒），已强制终止'];
            }
            usleep(50000);
        }

        $exitCode = $status['exitcode'] ?? -1;
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);
        unlink($tmpFile);

        return [
            'success' => $exitCode === 0,
            'output' => mb_substr($stdout, 0, self::SANDBOX_MAX_OUTPUT),
            'error_output' => $stderr !== '' ? mb_substr($stderr, 0, self::SANDBOX_MAX_OUTPUT) : null,
            'exit_code' => $exitCode,
        ];
    }
    /**
     * 标记指定 call_id 的工具调用为已取消
     */
    public static function markCancel(string $callId): void
    {
        Cache::put(self::CANCEL_CACHE_PREFIX . $callId, true, self::CANCEL_CACHE_TTL);
    }
    /**
     * 检查指定 call_id 是否已被取消
     */
    private static function isCancelled(?string $callId): bool
    {
        if ($callId === null || $callId === '') {
            return false;
        }
        return (bool) Cache::get(self::CANCEL_CACHE_PREFIX . $callId, false);
    }
    /**
     * 清除指定 call_id 的取消标志
     */
    private static function clearCancel(?string $callId): void
    {
        if ($callId === null || $callId === '') {
            return;
        }
        Cache::forget(self::CANCEL_CACHE_PREFIX . $callId);
    }}
