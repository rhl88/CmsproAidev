<?php

use App\Apps\CmsproAidev\Controllers\Admin\AidevController;
use App\Apps\CmsproAidev\Controllers\Admin\TokenplanController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AidevController::class, 'index']);
Route::get('/manage', [AidevController::class, 'manage']);
Route::get('/models', [AidevController::class, 'models']);
Route::get('/search', [AidevController::class, 'search']);
Route::get('/mcp', [AidevController::class, 'mcp']);
Route::get('/mcp-service', [AidevController::class, 'mcpService']);

// 模型服务概览（客户端视角：额度/用量/套餐，购买跳官网）
Route::get('/tokenplan', [TokenplanController::class, 'page']);

// CMSPRO 官方账号连接（TokenPlan OAuth 客户端）
Route::get('/tokenplan/connect', [TokenplanController::class, 'connect']);
Route::get('/tokenplan/connect-url', [TokenplanController::class, 'connectUrl']);

// 登录结果页（独立弹窗内打开：成功自动关窗并通知父页面刷新）
Route::get('/tokenplan/done', [TokenplanController::class, 'done']);
Route::get('/tokenplan/callback', [TokenplanController::class, 'callback']);
Route::get('/tokenplan/status', [TokenplanController::class, 'status']);
// 价目页地址（带官网登录票据，弹层打开即可直接购买）
Route::post('/tokenplan/pricing-url', [TokenplanController::class, 'pricingUrl']);
Route::post('/tokenplan/sync', [TokenplanController::class, 'sync']);
Route::post('/tokenplan/save', [TokenplanController::class, 'save']);
Route::post('/tokenplan/disconnect', [TokenplanController::class, 'disconnect']);
