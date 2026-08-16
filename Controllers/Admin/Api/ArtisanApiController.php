<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Artisan 命令执行 API 控制器
 * 通过白名单机制安全执行 Artisan 命令
 */
class ArtisanApiController extends Controller
{
    /**
     * 命令白名单（允许 AI 通过 API 执行的 Artisan 命令）
     * 危险命令（down/up/db:wipe/migrate:fresh）不在白名单内
     */
    private const ARTISAN_WHITELIST = [
        // 迁移相关
        'migrate' => true,
        'migrate:rollback' => true,
        'migrate:status' => true,
        'migrate:install' => true,
        // 缓存清理
        'optimize:clear' => true,
        'cache:clear' => true,
        'config:clear' => true,
        'route:clear' => true,
        'view:clear' => true,
        'event:clear' => true,
        // 查看类命令
        'route:list' => true,
        'about' => true,
        'env' => true,
        'config:show' => true,
        'db:show' => true,
        'db:table' => true,
        'schedule:list' => true,
        'event:list' => true,
        'channel:list' => true,
        // 包发现
        'package:discover' => true,
        // 存储链接
        'storage:link' => true,
        // 清理编译
        'clear-compiled' => true,
        // 清理密码重置
        'auth:clear-resets' => true,
        // 清理过期缓存标签
        'cache:prune-stale-tags' => true,
    ];

    /**
     * 获取可用命令白名单
     */
    public function commands(): array
    {
        $commands = [];
        foreach (array_keys(self::ARTISAN_WHITELIST) as $name) {
            $commands[] = [
                'name' => $name,
                'command' => 'php artisan ' . $name,
            ];
        }
        return ApiResponse::success(['commands' => $commands]);
    }

    /**
     * 执行 Artisan 命令（白名单机制，防止执行危险命令）
     */
    public function run(Request $request): array
    {
        $request->validate([
            'command' => 'required|string|max:200',
        ]);

        $commandInput = trim($request->input('command'));

        // 去除 "php artisan " 前缀
        $commandInput = preg_replace('/^php\s+artisan\s+/i', '', $commandInput);

        // 解析命令名和参数
        $parts = preg_split('/\s+/', $commandInput);
        $commandName = $parts[0] ?? '';
        $arguments = array_slice($parts, 1);

        // 安全校验：命令必须在白名单内
        if (!isset(self::ARTISAN_WHITELIST[$commandName])) {
            return ApiResponse::error(403, '命令不在白名单内，禁止执行：' . $commandName);
        }

        // 解析参数为 Laravel Artisan 格式
        $parameters = [];
        $options = [];
        foreach ($arguments as $arg) {
            if (str_starts_with($arg, '--')) {
                // 选项（必须保留 -- 前缀，Artisan::call 要求选项键以 -- 开头）
                if (str_contains($arg, '=')) {
                    [$key, $value] = explode('=', $arg, 2);
                    $options[$key] = $value;  // $key 已包含 -- 前缀
                } else {
                    $options[$arg] = true;  // $arg 已包含 -- 前缀
                }
            } else {
                // 位置参数
                $parameters[] = $arg;
            }
        }

        // 合并参数和选项
        $finalParams = array_merge($parameters, $options);

        try {
            $exitCode = \Illuminate\Support\Facades\Artisan::call($commandName, $finalParams);
            $output = \Illuminate\Support\Facades\Artisan::output();

            return ApiResponse::success([
                'command' => $commandName,
                'exit_code' => $exitCode,
                'output' => $output,
                'success' => $exitCode === 0,
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '命令执行失败：' . $e->getMessage());
        }
    }
}
