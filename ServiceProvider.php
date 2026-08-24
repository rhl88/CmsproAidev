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
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproAidev/Views'),
            'cmspro.aidev'
        );
    }
}
