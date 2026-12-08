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

// CMSPRO 官方账号连接（TokenPlan OAuth 客户端）
Route::get('/tokenplan/connect', [TokenplanController::class, 'connect']);
Route::get('/tokenplan/callback', [TokenplanController::class, 'callback']);
Route::get('/tokenplan/status', [TokenplanController::class, 'status']);
Route::post('/tokenplan/save', [TokenplanController::class, 'save']);
Route::post('/tokenplan/disconnect', [TokenplanController::class, 'disconnect']);
