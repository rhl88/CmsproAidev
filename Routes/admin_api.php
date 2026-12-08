<?php

use App\Apps\CmsproAidev\Controllers\Admin\Api\AidevApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\AidevManageController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\CheckpointApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\ArtisanApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\DevSettingApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\FileApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\McpServiceApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\McpServerApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\ModelApiController;
use App\Apps\CmsproAidev\Controllers\Admin\Api\RulePackageApiController;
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

// 会话级检查点 API（v2.11.0 轮次快照/整体还原）
Route::get('/sessions/{sessionId}/checkpoints', [CheckpointApiController::class, 'index']);
Route::post('/checkpoints/restore', [CheckpointApiController::class, 'restore']);

// 设置管理 API
Route::get('/settings', [SettingApiController::class, 'settings']);
Route::post('/settings', [SettingApiController::class, 'saveSettings']);

// 搜索设置 API（联网搜索独立配置）
Route::get('/search-settings', [SearchSettingApiController::class, 'settings']);
Route::post('/search-settings', [SearchSettingApiController::class, 'saveSettings']);
Route::post('/search-settings/test', [SearchSettingApiController::class, 'test']);

// 开发信息 API（v2.11.3 首次使用引导：保存后重写规则「当前开发信息」段）
Route::get('/dev-settings', [DevSettingApiController::class, 'settings']);
Route::post('/dev-settings', [DevSettingApiController::class, 'saveSettings']);
Route::post('/dev-settings/skip', [DevSettingApiController::class, 'skip']);

// 文件操作 API
Route::get('/file-tree', [FileApiController::class, 'fileTree']);
Route::get('/file-read', [FileApiController::class, 'fileRead']);
Route::get('/file-content', [FileApiController::class, 'fileContent']);
Route::post('/file-save', [FileApiController::class, 'fileSave']);

// 代码符号索引 API（v2.11.0：全量重建，日常写入由工具钩子自动增量同步）
Route::post('/code-index/rebuild', [FileApiController::class, 'rebuildCodeIndex']);

// 真实预览 + 控制台日志 API（v2.11.0）
Route::get('/preview-info', [AidevApiController::class, 'previewInfo']);
Route::get('/app-logs', [AidevApiController::class, 'appLogs']);

// Git 工作树隔离 API（v2.11.0 分支管理：状态查询/切换/新建）
Route::get('/git/status', [AidevApiController::class, 'gitStatus']);
Route::post('/git/checkout', [AidevApiController::class, 'gitCheckout']);
Route::post('/git/branch', [AidevApiController::class, 'gitBranch']);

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

// 智能体管理 API（场景预设：独立系统提示词增量 + 可见工具集）
Route::get('/agents', [AidevManageController::class, 'agentList']);
Route::get('/agents/{id}', [AidevManageController::class, 'agentShow']);
Route::post('/agents', [AidevManageController::class, 'agentSave']);
Route::put('/agents/{id}', [AidevManageController::class, 'agentUpdate']);
Route::delete('/agents/{id}', [AidevManageController::class, 'agentDelete']);
Route::post('/agents/{id}/toggle', [AidevManageController::class, 'agentToggle']);

// 提示词模板管理 API（高频任务指令，输入框 / 命令快速插入）
Route::get('/prompts', [AidevManageController::class, 'promptList']);
Route::get('/prompts/{id}', [AidevManageController::class, 'promptShow']);
Route::post('/prompts', [AidevManageController::class, 'promptSave']);
Route::put('/prompts/{id}', [AidevManageController::class, 'promptUpdate']);
Route::delete('/prompts/{id}', [AidevManageController::class, 'promptDelete']);
Route::post('/prompts/{id}/toggle', [AidevManageController::class, 'promptToggle']);

// 记忆库透明化管理 API（v2.11.0：查看/手动添加/删除 AI 会话记忆）
Route::get('/memories', [AidevManageController::class, 'memoryList']);
Route::post('/memories', [AidevManageController::class, 'memorySave']);
Route::delete('/memories/{id}', [AidevManageController::class, 'memoryDelete']);
Route::post('/memories/batch-delete', [AidevManageController::class, 'memoryBatchDelete']);
Route::post('/memories/clear', [AidevManageController::class, 'memoryClear']);

// 技能管理 API
Route::get('/skills', [AidevManageController::class, 'skillList']);
Route::get('/skills/{id}', [AidevManageController::class, 'skillShow']);
Route::post('/skills', [AidevManageController::class, 'skillSave']);
Route::put('/skills/{id}', [AidevManageController::class, 'skillUpdate']);
Route::delete('/skills/{id}', [AidevManageController::class, 'skillDelete']);
Route::post('/skills/{id}/toggle', [AidevManageController::class, 'skillToggle']);

// 规则技能包在线同步 API（v2.11.9：从版本服务拉取最新规则技能，规则更新不再需要重发应用）
Route::get('/rules-package/check', [RulePackageApiController::class, 'check']);
Route::get('/rules-package/status', [RulePackageApiController::class, 'status']);
Route::post('/rules-package/sync', [RulePackageApiController::class, 'sync']);

// MCP 服务器管理 API（v2.11.10：外部 MCP 工具经 mcp__{server}__{tool} 并入工具体系）
Route::get('/mcp-servers', [McpServerApiController::class, 'index']);
Route::post('/mcp-servers', [McpServerApiController::class, 'store']);
Route::put('/mcp-servers/{id}', [McpServerApiController::class, 'update']);
Route::delete('/mcp-servers/{id}', [McpServerApiController::class, 'destroy']);
Route::post('/mcp-servers/{id}/toggle', [McpServerApiController::class, 'toggle']);
Route::post('/mcp-servers/{id}/test', [McpServerApiController::class, 'test']);
Route::post('/mcp-servers/{id}/sync', [McpServerApiController::class, 'sync']);
// 本地服务 MCP 无缝接入（v2.11.11：检测 + 一键接入）
Route::get('/mcp-servers/local-service/detect', [McpServerApiController::class, 'detectLocalService']);
Route::post('/mcp-servers/local-service/integrate', [McpServerApiController::class, 'integrateLocalService']);

// MCP 服务端管理 API（v2.12.0：本应用工具体系反向暴露为 MCP 供 WorkBuddy 连接器等调用）
Route::get('/mcp-service/config', [McpServiceApiController::class, 'config']);
Route::post('/mcp-service/config', [McpServiceApiController::class, 'saveConfig']);
Route::post('/mcp-service/config/regenerate-prefix', [McpServiceApiController::class, 'regeneratePrefix']);
Route::get('/mcp-service/keys', [McpServiceApiController::class, 'keys']);
Route::post('/mcp-service/keys', [McpServiceApiController::class, 'storeKey']);
Route::put('/mcp-service/keys/{id}', [McpServiceApiController::class, 'updateKey']);
Route::delete('/mcp-service/keys/{id}', [McpServiceApiController::class, 'destroyKey']);
Route::post('/mcp-service/keys/{id}/toggle', [McpServiceApiController::class, 'toggleKey']);
Route::post('/mcp-service/keys/{id}/low-risk-only', [McpServiceApiController::class, 'lowRiskOnly']);
Route::get('/mcp-service/audits', [McpServiceApiController::class, 'audits']);

// 工具设置 API
Route::get('/tool-settings', [AidevManageController::class, 'toolSettings']);
Route::post('/tool-settings/toggle', [AidevManageController::class, 'toggleToolSetting']);
Route::post('/tool-settings/approval', [AidevManageController::class, 'setToolApprovalMode']);

// 工具调用审批 API（confirm 模式工具挂起后，用户批准执行/拒绝）
Route::post('/tools/{id}/approve', [AidevApiController::class, 'approveTool']);
// 工具日志状态轮询（批准后工具在后台执行，前端轮询该接口拿最终结果）
Route::get('/tools/{id}/status', [AidevApiController::class, 'toolLogStatus']);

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
Route::get('/models/base-catalog', [ModelApiController::class, 'baseCatalog']);
Route::post('/models/sync-base', [ModelApiController::class, 'syncBase']);

// 图片上传 + 优化 prompt + Diff 预览 + 文件搜索
Route::post('/upload-image', [UploadApiController::class, 'uploadImage']);
Route::post('/optimize-prompt', [UploadApiController::class, 'optimizePrompt']);
Route::post('/diff-preview', [UploadApiController::class, 'diffPreview']);
Route::get('/file-search', [UploadApiController::class, 'fileSearch']);
