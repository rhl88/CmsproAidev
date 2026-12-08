# CmsPro-AI开发助手-扩展指南

> 版本：1.0.0 | 更新日期：2026-08-13
> 应用版本：2.0.1 | 应用 ID：cmspro.aidev

---

## 一、概述

AI开发助手（CmsproAidev）是 CmsPro v5 的内置开发工具应用，通过与 AI 对话或向导式引导，为开发者生成符合 CmsPro 规范的应用代码。本指南面向需要与 AI 开发助手交互的其他应用开发者，说明如何通过 Service 层、模型等扩展接口进行集成。

本应用提供两类扩展入口：
1. **Service 层**：`App\Apps\CmsproAidev\Services\*` 服务类（6 个）。
2. **模型引用**：`App\Apps\CmsproAidev\Models\*` Eloquent 模型（6 个）。

---

## 二、前置检查

在调用 AI 开发助手扩展接口前，请确认：

1. 应用已安装并启用。
2. 数据库中存在 `app_cmspro_aidev_*` 业务表。
3. 涉及 AI 对话时，需已配置 AI 服务商（`AidevService::isConfigured()` 返回 true）。

---

## 三、Service 层调用

### 3.1 服务类清单

| 服务类 | 命名空间 | 职责 |
|--------|----------|------|
| `AidevService` | `App\Apps\CmsproAidev\Services\AidevService` | AI 对话/流式响应/配置/文件写入/测试连接 |
| `ProjectService` | `App\Apps\CmsproAidev\Services\ProjectService` | 项目 CRUD、对话记录、路径映射 |
| `SessionService` | `App\Apps\CmsproAidev\Services\SessionService` | 会话 CRUD、分叉、搜索、Token 统计 |
| `ModelService` | `App\Apps\CmsproAidev\Services\ModelService` | AI 模型配置 CRUD、默认模型 |
| `ToolService` | `App\Apps\CmsproAidev\Services\ToolService` | AI 工具定义与执行 |
| `DiffService` | `App\Apps\CmsproAidev\Services\DiffService` | 文本差异计算 |

### 3.2 公开方法

#### AidevService

| 方法 | 说明 |
|------|------|
| `refreshConfig()` | 刷新配置缓存 |
| `isConfigured()` | 是否已配置 AI 服务商 |
| `getSystemPrompt(string $projectContext = '', array $activeSkillNames = [])` | 获取系统提示词 |
| `chat(array $messages, ?int $modelId = null, ?int $projectId = null)` | 非流式对话 |
| `chatStream(array $messages, ?int $modelId = null, array $images = [], ?int $projectId = null)` | 流式对话（SSE） |
| `testConnection(?int $modelId = null)` | 测试 AI 连接 |
| `parseGeneratedFiles(string $content)` | 解析 AI 生成的文件 |
| `normalizeGeneratedFilePath(string $filePath, ?string $projectRootPath = null)` | 规范化生成文件路径 |
| `writeFiles(array $files, int $projectId)` | 写入生成文件（限制在 `app/Apps/`） |
| `imageToBase64(string $path)` | 图片转 Base64 |

#### ProjectService

| 方法 | 说明 |
|------|------|
| `create(array $data)` | 创建项目 |
| `list()` | 项目列表 |
| `find(int $id)` | 项目详情 |
| `update(int $id, array $data)` | 更新项目 |
| `delete(int $id)` | 删除项目 |
| `addConversation(int $projectId, string $role, string $content, array $options = [])` | 添加对话记录 |
| `getConversations(int $projectId, int $limit = 40)` | 获取对话记录 |
| `appIdToDirectoryName(string $appId)` | app_id 转目录名 |
| `getAppRootPath(int $projectId)` | 获取应用根路径 |
| `getProjectContext()` | 获取项目上下文 |

#### SessionService

| 方法 | 说明 |
|------|------|
| `listByProject(int $projectId)` | 项目会话列表 |
| `create(int $projectId, string $title = '新会话', ?int $modelId = null)` | 创建会话 |
| `find(int $id)` | 会话详情 |
| `update(int $id, array $data)` | 更新会话 |
| `delete(int $id)` | 删除会话 |
| `fork(int $sessionId, int $fromMessageId)` | 分叉会话 |
| `search(int $sessionId, string $keyword)` | 会话内搜索 |
| `getTotalTokens(int $sessionId)` | 会话 Token 统计 |

#### ModelService

| 方法 | 说明 |
|------|------|
| `list()` | 启用模型列表 |
| `listAll()` | 全部模型列表 |
| `find(int $id)` | 模型详情 |
| `create(array $data)` | 创建模型配置 |
| `update(int $id, array $data)` | 更新模型配置（AI 基座来源的记录仅允许改启用状态） |
| `delete(int $id)` | 删除模型配置（基座来源记录仅移除本应用选用关系，不影响基座） |
| `setDefault(int $id)` | 设置默认模型 |
| `getDefault()` | 获取默认模型 |
| `baseCatalog()` | 读取 AI 基座状态与可用语言模型清单（`installed`/`available`/`reason`/`models`） |
| `ensureBaseModels()` | 读取列表前自动同步基座语言模型（静默、60 秒节流，基座不可用时跳过） |
| `syncBaseModels()` | 把基座语言模型差异化同步到本应用（返回 `added`/`updated`/`removed`，`ensureBaseModels()` 内部调用） |
| `fetchAvailableModels(array $params)` | 自建模型场景下按 api_base + key 拉取上游 `/models` 清单 |

> 模型分两种来源（`source`）：`local` 为本应用自建（自带 api_base/api_key，直连上游）；`aibase` 为 AI 基座模型，只保存选用关系与 `base_model_id`，供应商、密钥、路由全部由基座管理，调用统一经 `Support\BaseAiBridge` 转发到基座门面 `Ai::for(BaseAiBridge::CONSUMER)`，用量在基座侧归因。

#### BaseAiBridge（AI 基座桥接）

| 方法 | 说明 |
|------|------|
| `BaseAiBridge::installed()` | 基座是否已安装并启用（`class_exists` + `Ai::installed()` 双重保护） |
| `BaseAiBridge::available()` | 基座语言能力是否可用（`Ai::available('language')`） |
| `BaseAiBridge::reason()` | 不可用原因（可直接展示给管理员） |
| `status()` | 状态快照 `{installed, available, reason}`，实例方法便于测试替换 |
| `catalog()` | 基座语言模型清单（只读，不落库、不改基座配置） |
| `findModel(int $baseModelId)` | 按基座模型 ID 取模型（含 provider 关系） |
| `chat(int $baseModelId, array $messages, array $options = [])` | 非流式对话（内部走 `Ai::for(consumer, scene)->chat()`） |
| `tools(int $baseModelId, array $messages, array $tools, callable $executor, array $options = [])` | 带工具循环的对话（executor 回调本应用 `ToolService::executeTool`） |
| `stream(int $baseModelId, array $messages, callable $onDelta, array $options = [])` | 流式对话（回调式；AidevService 用 PHP Fiber 转成生成器逐块下发） |

#### ToolService / DiffService

| 方法 | 说明 |
|------|------|
| `ToolService::getToolDefinitions()` | 获取 AI 工具定义 |
| `ToolService::executeTool(string $toolName, array $arguments, int $projectId)` | 执行 AI 工具 |
| `DiffService::diff(string $oldText, string $newText)` | 文本差异 |
| `DiffService::structuredDiff(string $oldText, string $newText)` | 结构化差异 |

### 3.3 调用示例

```php
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\ProjectService;

// 通过容器解析服务
$aidevService = app(AidevService::class);
$projectService = app(ProjectService::class);

// 检查是否已配置 AI
if (!$aidevService->isConfigured()) {
    // 提示用户先配置 AI 服务商
}

// 创建项目
$project = $projectService->create([
    'app_id' => 'cmspro.demo',
    'name' => '示例应用',
]);

// 非流式对话
$result = $aidevService->chat(
    [['role' => 'user', 'content' => '生成一个示例应用']],
    null,
    $project->id
);
```

---

## 四、钩子扩展点

本应用**未注册自定义钩子**（`manifest.json` 未声明 `hooks` 字段，无 `Hooks.php` 文件）。应用通过 Service 层对外提供扩展能力。

---

## 五、辅助函数

本应用未提供全局辅助函数（无 `helpers.php`）。相关配置通过 `config()` 读取：

```php
// 系统提示词配置（Config/aidev.php）
config('apps.cmspro.aidev.system_prompt');
```

---

## 六、模型引用

其他应用（同库）可直接引用本应用的 Eloquent 模型：

| 模型 | 命名空间 | 对应表 |
|------|----------|--------|
| `Project` | `App\Apps\CmsproAidev\Models\Project` | `app_cmspro_aidev_projects` |
| `Conversation` | `App\Apps\CmsproAidev\Models\Conversation` | `app_cmspro_aidev_conversations` |
| `ModelConfig` | `App\Apps\CmsproAidev\Models\ModelConfig` | `app_cmspro_aidev_models` |
| `Rule` | `App\Apps\CmsproAidev\Models\Rule` | `app_cmspro_aidev_rules` |
| `Session` | `App\Apps\CmsproAidev\Models\Session` | `app_cmspro_aidev_sessions` |
| `Skill` | `App\Apps\CmsproAidev\Models\Skill` | `app_cmspro_aidev_skills` |
| `Memory` | `App\Apps\CmsproAidev\Models\Memory` | `app_cmspro_aidev_memories` |
| `Subtask` | `App\Apps\CmsproAidev\Models\Subtask` | `app_cmspro_aidev_subtasks` |
| `ToolSetting` | `App\Apps\CmsproAidev\Models\ToolSetting` | `app_cmspro_aidev_tool_settings` |

---

## 七、注意事项

1. **配置检查**：调用 AI 对话前必须先检查 `isConfigured()`，未配置时返回友好提示。
2. **文件写入范围**：`writeFiles()` 限制写入范围在 `app/Apps/` 目录，已有文件自动备份，禁止写入范围外路径。
3. **API 密钥安全**：模型配置中的 API 密钥通过 Laravel Crypt 加密存储，读取时解密，展示时脱敏。
4. **Artisan 白名单**：命令执行仅支持白名单内的 Artisan 命令，其他命令会被拒绝。
5. **流式响应**：`chatStream()` 返回 Generator，用于 SSE 逐字输出，调用方需正确处理流式数据。

---

## 八、版本与更新日志

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 2.0.1 | 2026-08-13 | 当前版本（AI开发助手） |
