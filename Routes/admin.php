<?php

use App\Apps\CmsproAidev\Controllers\Admin\AidevController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AidevController::class, 'index']);
Route::get('/manage', [AidevController::class, 'manage']);
Route::get('/models', [AidevController::class, 'models']);
Route::get('/search', [AidevController::class, 'search']);
Route::get('/mcp', [AidevController::class, 'mcp']);
Route::get('/mcp-service', [AidevController::class, 'mcpService']);
