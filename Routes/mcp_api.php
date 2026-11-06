<?php

use App\Apps\CmsproAidev\Controllers\Mcp\McpEndpointController;
use Illuminate\Support\Facades\Route;

// MCP 服务端点（Streamable HTTP，JSON-RPC 2.0）。
// 完整路径：/api/aidev/{prefix}/mcp，prefix 为后台配置的随机路由前缀；
// 鉴权/白名单/限流/审计在 McpEndpointController 内完成，不走应用级 admin 鉴权。
Route::post('/mcp', [McpEndpointController::class, 'handle'])->name('cmspro.aidev.mcp.endpoint');
