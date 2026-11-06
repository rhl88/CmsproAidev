<?php

namespace App\Apps\CmsproAidev;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path('app/Apps/CmsproAidev/Config/aidev.php'),
            'apps.cmspro.aidev'
        );

        $this->commands([
            \App\Apps\CmsproAidev\Console\Commands\RunToolCommand::class,
            \App\Apps\CmsproAidev\Console\Commands\ExtractMemoryCommand::class,
        ]);
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
    }

    protected function registerRoutes(): void
    {
        // 后台页面路由
        Route::prefix('admin/cmspro/aidev')
            ->namespace('App\Apps\CmsproAidev\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproAidev/Routes/admin.php'));

        // 后台API路由
        Route::prefix('api/admin/cmspro/aidev')
            ->namespace('App\Apps\CmsproAidev\Controllers\Admin\Api')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproAidev/Routes/admin_api.php'));

        // MCP 服务端公开路由（Streamable HTTP）：
        // 前缀中的 {prefix} 为随机路由段（/mcp-{12位}，防扫描），鉴权为独立
        // Bearer 凭据（McpKey），不走 auth:admin；服务停用时端点内返回 404。
        // 不挂 web/api 中间件组：无会话无 CSRF（JSON-RPC POST），限流由门控自理
        Route::prefix('api/aidev/{prefix}')
            ->namespace('App\Apps\CmsproAidev\Controllers\Mcp')
            ->group(base_path('app/Apps/CmsproAidev/Routes/mcp_api.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproAidev/Views'),
            'cmspro.aidev'
        );
    }
}
