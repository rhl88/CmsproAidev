<?php

use App\Apps\CmsproAidev\Controllers\Admin\Api\AidevApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\AidevManageController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\ArtisanApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\FileApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\ModelApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\SearchSettingApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\SessionApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\SettingApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\UploadApiController;
use Illuminate\Support\Facades\Route;

// 对话 API
Route::post('/chat', [AidevApiController::class, 'chat']);
Route::post('/chat/stream', [AidevApiController::class, 'chatStream']);
Route::get('/projects', [AidevApiController::class, 'projects']);
Route::get('/installed-apps', [AidevApiController::class, 'installedApps']);
Route::post('/projects', [AidevApiController::class, 'createProject']);
Route::put('/projects/{id}', [AidevApiController::class, 'updateProject']);
Route::delete('/projects/{id}', [AidevApiController::class, 'deleteProject']);
Route::get('/projects/{id}/conversations', [AidevApiController::class, 'conversations']);
Route::delete('/conversations/{id}', [AidevApiController::class, 'deleteConversation']);
Route::post('/conversations/{id}/regenerate', [AidevApiController::class, 'regenerate']);
Route::put('/conversations/{id}/edit', [AidevApiController::class, 'editMessage']);
Route::get('/projects/{id}/export', [AidevApiController::class, 'exportConversations']);
Route::post('/test-connection', [AidevApiController::class, 'testConnection']);
Route::post('/cancel-tool', [AidevApiController::class, 'cancelTool']);
Route::post('/compress-session', [AidevApiController::class, 'compressSession']);

// 设置管理 API
Route::get('/settings', [SettingApiController::class, 'settings']);
Route::post('/settings', [SettingApiController::class, 'saveSettings']);

// 搜索设置 API（联网搜索独立配置）
Route::get('/search-settings', [SearchSettingApiController::class, 'settings']);
Route::post('/search-settings', [SearchSettingApiController::class, 'saveSettings']);
Route::post('/search-settings/test', [SearchSettingApiController::class, 'test']);

// 文件操作 API
Route::get('/file-tree', [FileApiController::class, 'fileTree']);
Route::get('/file-read', [FileApiController::class, 'fileRead']);
Route::post('/file-save', [FileApiController::class, 'fileSave']);

// 文件变更撤销/保存 API（SOLO 模式）
Route::get('/file-changes', [FileApiController::class, 'fileChangeList']);
Route::post('/file-changes/accept-all', [FileApiController::class, 'acceptAllFileChanges']);
Route::post('/file-changes/{id}/undo', [FileApiController::class, 'undoFileChange']);
Route::post('/file-changes/{id}/redo', [FileApiController::class, 'redoFileChange']);
Route::post('/file-changes/{id}/accept', [FileApiController::class, 'acceptFileChange']);
Route::get('/file-changes/{id}/diff', [FileApiController::class, 'getDiff']);

// 工具调用日志查询 API（SOLO 模式：历史回填重建活动流面板）
Route::get('/tool-logs', [AidevApiController::class, 'toolLogs']);

// Artisan 命令执行 API（白名单机制）
Route::get('/artisan/commands', [ArtisanApiController::class, 'commands']);
Route::post('/artisan/run', [ArtisanApiController::class, 'run']);

// 规则管理 API
Route::get('/rules', [AidevManageController::class, 'ruleList']);
Route::get('/rules/{id}', [AidevManageController::class, 'ruleShow']);
Route::post('/rules', [AidevManageController::class, 'ruleSave']);
Route::put('/rules/{id}', [AidevManageController::class, 'ruleUpdate']);
Route::delete('/rules/{id}', [AidevManageController::class, 'ruleDelete']);
Route::post('/rules/{id}/toggle', [AidevManageController::class, 'ruleToggle']);

// 技能管理 API
Route::get('/skills', [AidevManageController::class, 'skillList']);
Route::get('/skills/{id}', [AidevManageController::class, 'skillShow']);
Route::post('/skills', [AidevManageController::class, 'skillSave']);
Route::put('/skills/{id}', [AidevManageController::class, 'skillUpdate']);
Route::delete('/skills/{id}', [AidevManageController::class, 'skillDelete']);
Route::post('/skills/{id}/toggle', [AidevManageController::class, 'skillToggle']);

// 工具设置 API
Route::get('/tool-settings', [AidevManageController::class, 'toolSettings']);
Route::post('/tool-settings/toggle', [AidevManageController::class, 'toggleToolSetting']);
Route::post('/tool-settings/approval', [AidevManageController::class, 'setToolApprovalMode']);

// 工具调用审批 API（confirm 模式工具挂起后，用户批准执行/拒绝）
Route::post('/tools/{id}/approve', [AidevApiController::class, 'approveTool']);

// 会话管理 API
Route::get('/sessions', [SessionApiController::class, 'index']);
Route::post('/sessions', [SessionApiController::class, 'store']);
Route::put('/sessions/{id}', [SessionApiController::class, 'update']);
Route::delete('/sessions/{id}', [SessionApiController::class, 'destroy']);
Route::post('/sessions/{id}/fork', [SessionApiController::class, 'fork']);
Route::get('/sessions/{id}/conversations', [SessionApiController::class, 'conversations']);
Route::post('/sessions/{id}/search', [SessionApiController::class, 'search']);
Route::get('/sessions/{id}/export', [SessionApiController::class, 'export']);

// 模型管理 API
Route::get('/models', [ModelApiController::class, 'index']);
Route::get('/models/all', [ModelApiController::class, 'listAll']);
Route::post('/models/available', [ModelApiController::class, 'available']);
Route::post('/models', [ModelApiController::class, 'store']);
Route::put('/models/{id}', [ModelApiController::class, 'update']);
Route::delete('/models/{id}', [ModelApiController::class, 'destroy']);
Route::post('/models/{id}/default', [ModelApiController::class, 'setDefault']);
Route::post('/models/sync-builtin', [ModelApiController::class, 'syncBuiltin']);

// 图片上传 + 优化 prompt + Diff 预览 + 文件搜索
Route::post('/upload-image', [UploadApiController::class, 'uploadImage']);
Route::post('/optimize-prompt', [UploadApiController::class, 'optimizePrompt']);
Route::post('/diff-preview', [UploadApiController::class, 'diffPreview']);
Route::get('/file-search', [UploadApiController::class, 'fileSearch']);
