# CmsPro AI开发助手应用文档

> 版本：1.15.2 | 更新日期：2026-11-24
> app_id：`cmspro.aidev` | 应用版本：2.15.2

***

## 一、概述

AI开发助手是 CmsPro v5 的内置开发工具应用，通过与 AI 对话或向导式引导，为开发者生成符合 CmsPro 规范的应用代码。支持流式响应（SSE）、Markdown 渲染、代码高亮、文件自动写入与备份。

### 核心特性

- **对话开发**：在项目上下文中与 AI 自由对话，AI 自动解析代码并写入文件
- **联网搜索**：统一自实现 Function-Call，对话开启联网后 AI 自动调用 Tavily / 百度搜索 / SearXNG 或内置免Key搜索引擎（Bing / Google 新闻 / 中文维基百科 / Hacker News）获取最新信息（详见 14.25）
- **向导生成**：填写应用信息和数据表定义，一键生成完整应用骨架
- **流式响应**：SSE 实时逐字输出，搭配 Markdown 渲染和代码高亮
- **文件安全**：写入范围限制在 `app/Apps/` 目录，已有文件自动备份
- **API Key 加密**：密钥通过 Laravel Crypt 加密存储，展示时脱敏
- **系统提示词**：内置完整的 CmsPro v5 开发规范，确保生成代码符合标准

### 两种使用模式

| 模式 | 入口 | 适用场景 |
| ---- | ---- | -------- |
| 对话开发 | 对话开发页面 | 复杂需求、多轮迭代、代码修改 |
| 向导生成 | 向导生成页面 | 快速创建新应用骨架 |

***

## 二、安装与配置

### 安装

通过 CmsPro 应用管理安装，或手动将应用目录放置到 `app/Apps/CmsproAidev/` 后在后台安装。

### 首次配置

系统安装后不再预置任何模型，AI 能力由「AI基座」应用统一提供：安装并启用基座、在基座里配置供应商与语言模型后，本应用读取模型列表时会**自动同步**基座的语言模型，对话页可直接选择，无需手动导入。基座未安装时，模型页「AI 基座模型（0）」右侧显示「未安装“AI基座”应用」，顶部状态条给出具体原因。

如需绕过基座自行接入其他服务，仍可在「模型管理」新建自建模型（填写 API 地址与密钥，直连上游）。

***

## 三、目录结构

```
app/Apps/CmsproAidev/
├── manifest.json                                  # 应用声明
├── ServiceProvider.php                            # 服务提供者
├── Install.php                                    # 安装脚本（含迁移兜底）
├── icon.svg                                       # 应用图标
├── Config/
│   └── aidev.php                                  # 系统提示词配置
├── Controllers/
│   └── Admin/
│       ├── AidevController.php                    # 页面控制器
│       └── Api/
│           ├── AidevApiController.php             # 对话/项目/配置API控制器
│           ├── AidevManageController.php          # 规则/技能管理API
│           ├── ArtisanApiController.php           # Artisan 命令执行API（白名单）
│           ├── FileApiController.php              # 文件树/读写API
│           ├── ModelApiController.php             # 模型管理API
│           ├── SessionApiController.php           # 会话管理API
│           ├── SettingApiController.php           # 设置API（后台兜底，前端页面已移除）
│           └── UploadApiController.php            # 图片上传/优化Prompt/Diff/文件搜索API
├── Models/
│   ├── Project.php                                # 项目模型
│   ├── Conversation.php                           # 对话记录模型
│   ├── ModelConfig.php                            # AI 模型配置模型
│   ├── Rule.php                                   # 行为规则模型
│   ├── Session.php                                # 会话模型
│   └── Skill.php                                  # 技能模型
├── Services/
│   ├── AidevService.php                           # AI服务核心
│   ├── ProjectService.php                         # 项目管理服务
│   ├── ModelService.php                           # 模型服务
│   ├── SessionService.php                         # 会话服务
│   ├── DiffService.php                            # 差异预览服务
│   ├── ToolService.php                            # 工具定义服务
│   └── SubAgentService.php                        # 子代理服务（子任务创建/校验/消息构建/状态流转）
├── Rules/
│   ├── CLAUDE.md                                  # 编码行为准则
│   ├── CMSPRO.md                                  # PHP 开发编码规范
│   └── superpowers-zh.md                          # 技能框架规则
├── Skills/                                        # 内置技能源文件（SKILL.md，共 29 个）
├── Routes/
│   ├── admin.php                                  # 页面路由
│   └── admin_api.php                              # API路由
├── Views/
│   └── Admin/
│       ├── index.blade.php                        # 对话开发页面（骨架：head + @include 拼接）
│       ├── _partials/                             # 拆分片段（按功能归组，便于维护）
│       │   ├── _styles.blade.php                  # 页面主样式片段
│       │   ├── _styles_immersive.blade.php        # 沉浸模式样式片段
│       │   ├── _layout.blade.php                  # 主布局 HTML 片段
│       │   ├── _dialogs.blade.php                 # 弹窗 HTML 片段
│       │   ├── _js_core.blade.php                 # JS 核心：初始化/项目/项目树/渲染/工具方法
│       │   ├── _js_message.blade.php              # JS 消息渲染与流式输出
│       │   ├── _js_panel.blade.php                # JS 面板（欢迎页/文件树/预览）切换
│       │   ├── _js_tool.blade.php                 # JS 工具调用卡片渲染与操作
│       │   ├── _js_tool_result.blade.php          # JS 工具结果渲染（代码/终端/表格/ACE 只读视图）
│       │   ├── _js_change.blade.php               # JS 文件变更记录与检查点回滚
│       │   ├── _js_filetree.blade.php             # JS 文件树加载/切换/操作/双击预览编辑
│       │   ├── _js_chat.blade.php                 # JS 对话发送/SSE 接收/消息追加
│       │   ├── _js_model.blade.php                # JS 模型加载/选择器/自动切换
│       │   ├── _js_session.blade.php              # JS 会话列表/切换/删除
│       │   ├── _js_input.blade.php                # JS 输入框/图片上传/文本域自适应
│       │   ├── _js_dialog.blade.php               # JS 弹窗逻辑（新建项目/预览/编辑器/审批）
│       │   ├── _js_slash.blade.php                # JS 指令模板（/ 命令）面板
│       │   └── _js_events.blade.php               # JS 事件绑定（init 串联各模块）
│       ├── manage.blade.php                       # 规则与技能管理页面
│       ├── models.blade.php                       # 模型管理页面
│       ├── not-configured.blade.php               # 未配置提示页
├── doc/
│   ├── CmsPro-v5-应用开发文档.md                   # CmsPro v5 应用开发规范（AI 参考）
│   ├── 应用视图规范.md                              # 应用视图规范（AI 参考）
│   ├── CMSPRO-UI开发规范.md                        # UI 开发规范（AI 参考）
│   ├── CmsPro-AI开发助手应用文档.md                 # 应用信息文档
│   ├── CmsPro-AI开发助手-使用指南.md                # 应用使用文档
│   └── CmsPro-AI开发助手-扩展指南.md                # 应用拓展文档
└── Assets/
    ├── css/
    │   ├── aidev.css                              # 应用样式
    │   └── highlight-github.min.css               # 代码高亮主题
    └── js/
        ├── marked.min.js                           # Markdown渲染
        └── highlight.min.js                        # 代码高亮
```

***

## 四、数据库表

### 4.1 项目表 `app_cmspro_aidev_projects`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| name | varchar(100) | 项目名称 |
| app_id | varchar(64) | 目标应用ID |
| description | varchar(500) | 项目描述 |
| status | tinyint | 状态：0-进行中 1-已完成 2-已归档 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

索引：`idx_app_id`、`idx_status`

### 4.2 对话记录表 `app_cmspro_aidev_conversations`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| project_id | bigint | 关联项目ID（或 session_id，会话模式） |
| session_id | bigint | 关联会话ID（会话模式，可空） |
| role | varchar(20) | 角色：user/assistant/system |
| content | text | 消息内容（迁移扩展为 MEDIUMTEXT 支持长文本） |
| generated_files | json | 生成的文件列表 |
| input_images | json | 输入图片（base64 列表，可空） |
| model | varchar(100) | 使用的模型标识（可空） |
| thinking_content | text | 思考过程内容（可空） |
| plan | json | 任务计划步骤清单（todo_write 最终状态，供历史回填渲染计划卡片，可空） |
| tokens_used | int | 消耗Token数 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

索引：`idx_project_id`、`idx_role`

### 4.3 会话表 `app_cmspro_aidev_sessions`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| project_id | bigint | 关联项目ID |
| title | varchar(200) | 会话标题，默认「新会话」 |
| parent_id | bigint | Fork 来源会话 ID（可空） |
| model_id | bigint | 默认模型配置 ID（可空） |
| summary | mediumtext | 压缩后的会话摘要（可空） |
| token_count | unsigned int | 会话累计 Token 数，默认 0 |
| status | tinyint | 状态：1-活跃 0-归档 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

索引：`idx_project_id`、`idx_parent_id`

### 4.4 模型配置表 `app_cmspro_aidev_models`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| name | varchar(100) | 显示名称 |
| source | varchar(20) | 模型来源：local-本应用自建 aibase-AI基座（2.20.0 新增） |
| base_model_id | unsigned int | AI 基座模型 ID（source=aibase 时有效，对应基座 `app_cmspro_aibase_models.id`） |
| provider | varchar(20) | 提供商：openai/deepseek/custom（自建模型）；aibase（基座来源，仅作展示） |
| api_key | text | API 密钥（加密存储；基座来源为空，密钥由基座管理） |
| api_base | varchar(500) | API 基础 URL（基座来源为空） |
| model | varchar(100) | 模型标识 |
| max_tokens | unsigned int | 最大 Token 数，默认 4000 |
| temperature | decimal(3,2) | 创造性参数（0.00~9.99），默认 0.70 |
| top_p | decimal(3,2) | 核采样参数（0.00~1.00），默认 1.00；小于 1 时随请求下发 |
| context_length | unsigned int | 上下文窗口 Token 数，默认 128000 |
| tool_rounds_limit | unsigned smallint | 工具调用轮次上限，默认 10；达到后注入收尾提示软终止 |
| rpm_limit | unsigned smallint | 每分钟请求上限，默认 0（不限）；设置后按 60/rpm 秒间隔匀速放行（仅自建模型生效） |
| timeout_seconds | unsigned smallint | 单次 API 请求超时秒数，默认 120（最小 10） |
| max_retries | unsigned tinyint | 429 限流重试次数，默认 2（0-10） |
| supports_vision | tinyint | 是否支持图片：0-否 1-是 |
| supports_tools | tinyint | 是否支持工具调用：0-否 1-是 |
| is_default | tinyint | 是否默认模型：0-否 1-是 |
| status | tinyint | 状态：1-启用 0-禁用 |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

> 模型来源（2.20.0 起）：
> - **AI基座**（`source=aibase`）：供应商、密钥、模型清单全部由「AI基座」应用统一管理，本应用只保存选用关系与启用状态；调用统一经 `Ai::for('cmspro.aidev')` 门面转发，用量在基座侧归因。
> - **本应用自建**（`source=local`）：管理员自行填写 API 地址与密钥，沿用原有直连逻辑。
> 历史内置的 Kilo / Zen 免费渠道已整体移除（升级时清理 `is_builtin=1` 记录并删除渠道用量表），不再写入任何免费模型。升级还会同时删除 `is_builtin`/`channel`/`is_valid`/`last_check_time` 四个遗留列，表结构与本表一致；真正自建模型（`source=local` 且 `api_base` 不指向免费渠道）不受影响。
> 基座来源的记录不可编辑，仅可启用/禁用、设为默认或从本应用移除；清单由 `ModelService::ensureBaseModels()` 在读取列表时自动同步（60 秒节流），按基座当前语言模型做新增/更新/移除，不需要管理员手动操作。

### 4.5 规则表 `app_cmspro_aidev_rules`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| name | varchar(100) | 规则名称 |
| source | varchar(100) | 来源（文件名或自定义，可空） |
| content | text | 规则内容 |
| priority | unsigned int | 优先级（越大越靠前） |
| enabled | tinyint | 是否启用：0-禁用 1-启用 |
| is_builtin | tinyint | 是否内置：0-自定义 1-内置（不可删除） |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

### 4.6 技能表 `app_cmspro_aidev_skills`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| name | varchar(100) | 技能名称 |
| trigger_condition | varchar(200) | 触发条件描述 |
| description | text | 技能描述 |
| content | text | 技能内容（提示词） |
| priority | unsigned int | 优先级 |
| enabled | tinyint | 是否启用：0-禁用 1-启用 |
| is_builtin | tinyint | 是否内置：0-自定义 1-内置（不可删除） |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

### 4.7 会话记忆表 `app_cmspro_aidev_memories`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| session_id | bigint | 关联会话ID |
| content_type | varchar(20) | 内容类型：qa-问答对 summary-摘要，默认 qa |
| content | text | 记忆内容 |
| embedding | json | 向量化表示（数组，可空） |
| create_time | timestamp | 创建时间 |

索引：`idx_session_id`

### 4.8 子代理任务表 `app_cmspro_aidev_subtasks`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| session_id | bigint | 关联会话ID |
| conversation_id | bigint | 关联 AI 消息 ID（可空） |
| title | varchar(200) | 子任务标题 |
| status | varchar(20) | 状态：pending/running/completed/failed，默认 pending |
| instruction | text | 子任务指令（可空） |
| result | mediumtext | 子任务结果（可空） |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

索引：`idx_session_id`

### 4.9 工具启用设置表 `app_cmspro_aidev_tool_settings`

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID |
| tool_name | varchar(100) | 工具名称 |
| enabled | tinyint | 是否启用：0-禁用 1-启用，默认 1 |
| approval_mode | varchar(20) | 审批模式：auto-自动执行 confirm-需人工审批，默认 auto（run_command 安装种子默认 confirm） |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

> 唯一索引：`tool_name`。

### 4.10 搜索设置表 `app_cmspro_aidev_search_settings`（应用 2.10.1 新增）

联网搜索服务的独立配置（与模型管理解耦，单行表，id 固定为 1）。

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| id | bigint | 主键ID，固定为 1 |
| provider | varchar(20) | 搜索服务提供商：空-未启用 tavily-联网搜索 searxng-自建实例 baidu-百度搜索 |
| builtin_engines | text | 已启用的内置免Key搜索引擎（JSON 数组，如 `["bing","wiki"]`），默认 `["bing","gnews","wiki","hackernews"]`；空字符串或 `[]` 表示未启用；与 provider 并行生效 |
| api_key | text | API Key（加密存储，Tavily / 百度搜索用；SearXNG 无需） |
| api_base | varchar(500) | API 地址（SearXNG 实例地址必填，如 http://127.0.0.1:8080；Tavily 留空使用默认 https://api.tavily.com；百度搜索留空使用默认 https://qianfan.baidubce.com/v2/ai_search） |
| create_time | timestamp | 创建时间 |
| update_time | timestamp | 更新时间 |

> 升级迁移：2.10.0 及更早版本中搜索服务以 provider=tavily/searxng 的"模型"形式存储于 models 表，2.10.1 安装/升级时自动迁移（is_default 优先）至本表并清理旧搜索模型记录；已有新配置时不覆盖。
>
> 升级补列：`Install::upgradeSearchSettingsColumns()` 为旧环境幂等补 `builtin_engines` 列（与 `is_multi_key`/`multi_keys` 同批），已存在的配置行补列后默认启用全部四个内置引擎。

***

## 五、路由

### 5.1 页面路由

| 方法 | 路径 | 说明 |
| ---- | ---- | ---- |
| GET | `/admin/cmspro/aidev` | 对话开发页面 |
| GET | `/admin/cmspro/aidev/manage` | 规则与技能管理页面 |
| GET | `/admin/cmspro/aidev/models` | 模型管理页面 |
| GET | `/admin/cmspro/aidev/search` | 搜索设置页面（联网搜索独立配置，2.10.1 新增） |

> 说明：早期版本的「向导生成」页面已移除，当前核心为对话开发 + 模型管理 + 搜索设置 + 规则/技能管理。

### 5.2 API路由

| 方法 | 路径 | 说明 |
| ---- | ---- | ---- |
| POST | `/api/admin/cmspro/aidev/chat` | 同步对话 |
| POST | `/api/admin/cmspro/aidev/chat/stream` | 流式对话（SSE） |
| GET | `/api/admin/cmspro/aidev/projects` | 项目列表 |
| GET | `/api/admin/cmspro/aidev/installed-apps` | 已安装应用列表 |
| POST | `/api/admin/cmspro/aidev/projects` | 创建项目 |
| PUT | `/api/admin/cmspro/aidev/projects/{id}` | 更新项目 |
| DELETE | `/api/admin/cmspro/aidev/projects/{id}` | 删除项目 |
| GET | `/api/admin/cmspro/aidev/projects/{id}/conversations` | 项目对话记录 |
| DELETE | `/api/admin/cmspro/aidev/conversations/{id}` | 删除对话 |
| POST | `/api/admin/cmspro/aidev/conversations/{id}/regenerate` | 重新生成回答 |
| PUT | `/api/admin/cmspro/aidev/conversations/{id}/edit` | 编辑消息 |
| GET | `/api/admin/cmspro/aidev/projects/{id}/export` | 导出项目对话 |
| POST | `/api/admin/cmspro/aidev/test-connection` | 测试API连通性 |
| POST | `/api/admin/cmspro/aidev/cancel-tool` | 取消正在执行的工具调用 |
| GET | `/api/admin/cmspro/aidev/file-tree` | 获取文件树 |
| GET | `/api/admin/cmspro/aidev/file-read` | 读取文件内容 |
| GET | `/api/admin/cmspro/aidev/file-content` | 读取文件二进制内容（文件树双击预览图片/音视频） |
| POST | `/api/admin/cmspro/aidev/file-save` | 写入文件 |
| GET | `/api/admin/cmspro/aidev/artisan/commands` | 获取 Artisan 白名单命令 |
| POST | `/api/admin/cmspro/aidev/artisan/run` | 执行 Artisan 命令（白名单） |
| GET/POST/PUT/DELETE | `/api/admin/cmspro/aidev/rules*` | 规则管理 CRUD + 启用/禁用 |
| GET/POST/PUT/DELETE | `/api/admin/cmspro/aidev/skills*` | 技能管理 CRUD + 启用/禁用 |
| GET/POST/PUT/DELETE | `/api/admin/cmspro/aidev/sessions*` | 会话管理 CRUD + Fork/搜索/导出 |
| GET/POST/PUT/DELETE | `/api/admin/cmspro/aidev/models*` | 模型管理 CRUD + 设置默认模型 |
| GET | `/api/admin/cmspro/aidev/models/base-catalog` | 读取 AI 基座状态与可用语言模型清单（`installed`/`available`/`reason`/`models`），模型页状态条与「未安装」提示使用 |
| GET | `/api/admin/cmspro/aidev/models`、`/models/all` | 读取模型列表时自动同步基座语言模型（60 秒节流，基座不可用时跳过），无需单独同步接口 |
| POST | `/api/admin/cmspro/aidev/upload-image` | 图片上传 |
| POST | `/api/admin/cmspro/aidev/optimize-prompt` | 优化 Prompt |
| POST | `/api/admin/cmspro/aidev/diff-preview` | Diff 预览 |
| GET | `/api/admin/cmspro/aidev/file-search` | 文件搜索 |
| GET | `/api/admin/cmspro/aidev/tool-settings` | 工具设置列表（含 enabled 与 approval_mode） |
| POST | `/api/admin/cmspro/aidev/tool-settings/toggle` | 工具启停切换 |
| POST | `/api/admin/cmspro/aidev/tool-settings/approval` | 设置工具审批模式（auto/confirm） |
| POST | `/api/admin/cmspro/aidev/tools/{id}/approve` | 工具调用审批（approve 批准执行 / reject 拒绝） |
| GET | `/api/admin/cmspro/aidev/search-settings` | 获取搜索设置（provider/api_key/api_base/configured） |
| POST | `/api/admin/cmspro/aidev/search-settings` | 保存搜索设置（api_key 留空保持原值；provider 留空停用） |
| POST | `/api/admin/cmspro/aidev/search-settings/test` | 测试搜索连通性（provider 与内置引擎逐源测试，返回最多 10 条结果 + 各源抓取条数与失败原因） |

***

## 六、核心架构

### 6.1 AidevService — AI 服务核心

负责 AI 调用、配置管理、文件解析与写入。

**配置管理**：
- 懒加载模式：构造函数不加载配置，首次调用 `getConfigData()` 时读取
- `refreshConfig()`：清空配置缓存，保存设置后调用
- API Key 读取时自动解密：`Crypt::decryptString()`，兼容未加密旧数据

**AI 调用**：
- `chat(array $messages)`：同步调用，返回完整响应
- `chatStream(array $messages)`：流式调用，返回 Generator 逐块输出 SSE 数据
  - 请求参数含 `stream: true`、`stream_options: {include_usage: true}`
  - 通过 Guzzle 流式读取 + 缓冲区按行解析
  - 支持 usage 统计（prompt_tokens/completion_tokens/total_tokens）

**文件写入安全**：
- 写入范围限制在 `app/Apps/` 目录
- 路径安全检查：`realpath()` 验证 + 新目录字符串前缀校验
- 已有文件自动备份到 `storage/aidev_backups/{timestamp}/`

**系统提示词**：
- 从 `Config/aidev.php` 加载，包含完整的 CmsPro v5 开发规范
- 涵盖目录命名、ServiceProvider 模板、Install.php 迁移兜底、迁移幂等性、模型规范、路由规范、视图规范、manifest.json 规范、全局框架保护等 13 个章节

### 6.2 ProjectService — 项目管理

- `create(array $data)`：创建项目
- `list()`：项目列表
- `find(int $id)`：项目详情（含对话记录）
- `update(int $id, array $data)`：更新项目
- `delete(int $id)`：删除项目及关联对话（事务保护）
- `addConversation(int $projectId, ...)`：添加对话记录
- `getConversations(int $projectId)`：获取对话记录
- `getProjectContext()`：获取当前项目上下文（已有应用和表）

### 6.3 流式对话流程

```
前端 fetch → POST /api/admin/cmspro/aidev/chat/stream
    ↓
AidevApiController::chatStream()
    → buildMessages()（含历史截断：20轮/30000字符）
    → AidevService::chatStream()（Generator）
    ↓
response()->stream() 返回 SSE
    Content-Type: text/event-stream
    X-Accel-Buffering: no
    ↓
逐块输出 SSE data 行
    解析 delta.content → 累加 fullContent
    实时 marked.parse() 渲染到页面
    ↓
流结束后保存对话记录
    → parseGeneratedFiles() → writeFiles()
```

### 6.4 对话历史截断

`buildMessages()` 方法实现上下文管理：
- 保留最近 20 轮对话（40 条消息）
- 总字符数不超过 30000（约 8K Token 估算）
- 按时间倒序取，再反转回正序

### 6.5 密钥安全

| 环节 | 处理方式 |
| ---- | -------- |
| 存储 | `Crypt::encryptString()` 加密后存入 ConfigItem |
| 读取 | `Crypt::decryptString()` 解密，兼容未加密旧数据 |
| 展示 | 脱敏显示：`sk-1****5678`，不返回明文 |
| 更新 | 空字符串不更新，非空则加密存储 |
| 配置刷新 | 保存后调用 `refreshConfig()` 清空缓存 |

***

## 七、前端功能

### 7.1 对话开发页面（index.blade.php）

- 左侧项目列表（创建/删除/切换）+ 会话列表（导出/重命名/删除）
- 右侧对话区域（消息气泡、Markdown 渲染）+ 项目文件树面板（可折叠）
- 底部输入区域（回车发送、按钮禁用状态）
- AI 消息使用 `marked.parse()` 渲染 Markdown，`hljs` 代码高亮
- 用户消息保持纯文本（防 XSS）
- 流式聊天：`fetch` + `ReadableStream` 实时输出
- 不支持 ReadableStream 时降级为 `$.post` 同步请求
- 删除项目前 `layer.confirm` 二次确认
- 支持会话管理（新建会话、Fork 会话、会话内搜索、会话导出）

**TRAE SOLO 风格界面**（对话主区域交互对齐 TRAE 桌面端）：

- 消息区：全宽文档流布局，限宽 860px 居中；用户消息为浅灰气泡卡片，AI 消息无背景、直接铺陈文档流；流式输出时显示品牌色闪烁光标
- 工具调用面板：轻量步骤行样式（浅灰底圆角容器、圆形图标徽标），完成后默认折叠仅显示摘要，点击头部展开/收起详情；子代理（Task）步骤以绿色图标区分
- 输入区：大圆角卡片（12px 圆角、悬浮阴影），聚焦时边框高亮品牌色；发送按钮品牌色填充，停止时切换为红色
- 模型选择：TRAE 式置于输入卡片左下角（模型名 + 下拉箭头按钮），点击在按钮正上方紧贴弹出下拉浮层选择模型（当前默认模型带"默认"标签），切换会话时自动同步该会话使用的模型；智能模式默认开启
- 联网搜索：输入卡片右下角操作区的地球图标开关，开启后 AI 需要最新信息时自动调用 search_web 搜索（需在「搜索设置」页配置 Tavily / 百度搜索 / SearXNG 或勾选内置免Key搜索引擎），工具面板实时显示搜索关键词与结果条数（详见 14.25）
- 侧边栏：项目/会话列表项圆角悬浮高亮，选中项带品牌色左侧竖条指示；分区小标题（项目/会话）
- 欢迎空状态：TRAE 式居中欢迎页——大号问候语（"嗨，我是 AI 开发助手"）+ 副标题 + 4 张建议卡片（点击填入输入框）+ 操作提示；无会话与无消息两种空态统一渲染（`aidev.renderWelcome()`）
- 未选项目时：居中大图标 + 引导文案空态

### 7.2 模型管理页面（models.blade.php）

- 基座状态条（`#baseTips`）：页面顶部显示 AI 基座状态——可用时提示「可用语言模型 N 个，已自动同步，对话时可直接选择」并给出「设置基座默认模型」「管理基座模型」入口；已安装但不可用时显示具体原因；未安装时提示「未安装“AI基座”应用」
- 分组计数条：表格上方标注「自建模型 N」与「AI 基座模型（N）」，未安装基座时在基座计数右侧显示「未安装“AI基座”应用」提示
- 模型列表：按来源分列展示——「AI基座」模型（provider 显示 aibase，操作列仅「移除」）与「本应用自建」模型（可编辑、删除），自建模型排在基座模型之前，列表含上下文、工具轮次、RPM 参数列
- 新建自建模型：名称、提供商（openai/deepseek/custom）、API 密钥、API 地址、模型标识、最大 Token、温度、采样参数（top_p）、上下文窗口、工具轮次上限、RPM 上限、请求超时（秒）、429 重试次数、是否支持图片、是否支持工具调用（TRAE 式模型参数，详见 14.20）
- 自动同步基座模型（`ensureBaseModels`）：读取列表时按基座当前语言模型清单做差异化同步——新增缺失模型（本应用无默认时首个自动设为默认）、更新名称/上下文/图片与工具能力等字段、移除基座已不存在的模型，并保留管理员对已有模型的启停状态；不提供手动同步按钮
- 「AI 基座设置」按钮：已安装 → 打开基座「默认模型」页（`/admin/cmspro/aibase/defaults`）设置基座默认语言模型；未安装 → 提示先安装并启用「AI基座」应用
- 设置默认模型：对话时优先使用默认模型，模型支持按需切换
- 模型启用/禁用：自建模型与基座模型均可启停；基座模型不可编辑（密钥、地址由基座统一管理）

### 7.3 搜索设置页面（search.blade.php，应用 2.10.1 新增）

联网搜索服务的独立配置页（与模型管理完全解耦，配置存储于 search_settings 单行表）：

- 搜索服务提供商：未启用 / Tavily（联网搜索） / SearXNG（自建实例） / 百度搜索（百度智能云 AI 搜索，免费额度每月 1500 次、按天发放），原生下拉切换（lay-ignore 防 layui 接管）
- 内置免Key搜索引擎（`#builtinEngineBox`）：Bing 网页搜索 / Google 新闻 / 中文维基百科 / Hacker News 复选框，清单由接口 `builtin_engine_options` 下发并按序渲染（`renderBuiltinEngines`），保存时 `collectBuiltinEngines()` 收集勾选项以 JSON 字符串提交；provider 可保持「未启用」——仅勾选内置源同样视为搜索已启用，两者可同时启用（结果按源均分后合并去重）；注册表 `note` 中的境外服务提示随勾选框一并展示
- Tavily：填写 API Key（API 地址留空使用默认 https://api.tavily.com）
- 百度搜索：填写百度智能云 API Key（API 地址留空使用默认 https://qianfan.baidubce.com/v2/ai_search），密钥输入框占位符按 provider 动态切换（`KEY_PLACEHOLDERS`）
- SearXNG：必填实例地址（如 http://127.0.0.1:8080，实例需在 settings.yml 开启 JSON 输出格式），无需 API Key
- 保存校验：选择 Tavily / 百度搜索未填 Key（且无历史保存值）或选择 SearXNG 未填地址时，返回 40001 校验错误禁止半配置入库；provider 切回"未启用"即可停用搜索
- API Key 回填：保存后留空保持原值（编辑时不重复输入）；接口按权限返回明文 Key 供回填
- 连通性测试：填写测试关键词点击「测试搜索」，逐源展示 provider 与各内置引擎的实际效果——顶部汇总标签（`#testSourceSummary`，绿色成功/红色失败，`renderSourceSummary` 按源渲染抓取条数或失败原因，失败原因含上游返回的真因如限流提示），下方结果列表最多 10 条且每条带来源标签（`.result-source`），可直观判断某个源在生产网络下是否可用

### 7.4 未配置提示页（not-configured.blade.php）

AI 服务未配置时显示友好提示，引导用户前往模型管理页面。

***

## 八、配置项

| 配置项 | code | 类型 | 默认值 | 说明 |
| ------ | ---- | ---- | ------ | ---- |
| AI提供商 | `app_cmspro_aidev_ai_provider` | select | openai | OpenAI/DeepSeek/自定义 |
| API密钥 | `app_cmspro_aidev_ai_api_key` | password | - | 加密存储 |
| API地址 | `app_cmspro_aidev_ai_api_base` | text | - | 留空使用默认 |
| 模型名称 | `app_cmspro_aidev_ai_model` | text | gpt-4o | - |
| 最大Token数 | `app_cmspro_aidev_ai_max_tokens` | number | 4000 | 1000-8000 |
| 创造性参数 | `app_cmspro_aidev_ai_temperature` | number | 0.7 | 0-1 |

默认 API 地址：

| 提供商 | 默认地址 |
| ------ | -------- |
| OpenAI | `https://api.openai.com/v1` |
| DeepSeek | `https://api.deepseek.com/v1` |
| 自定义 | 需手动填写 |

***

## 九、权限

| code | name | 说明 |
| ---- | ---- | ---- |
| `cmspro.aidev.manage` | AI开发助手管理 | 管理全部功能 |

***

## 十、系统提示词

系统提示词位于 `Config/aidev.php`，是 AI 生成代码时的核心约束。当前包含 14 个章节：

| 章节 | 内容 |
| ---- | ---- |
| 〇、最高优先级规则 | 全局框架保护、八荣八耻、文件修改默认行为、修改文件规范（防回归）、**核心开发方法论（集成项目规范）**、日期处理、Blade/Layui冲突 |
| 一、目录与命名规范 | app_id 格式、各层映射规则 |
| 二、目录结构 | 推荐目录树 |
| 三、ServiceProvider | 完整模板（视图路由 + API路由分离） |
| 四、Install.php | 完整模板含 runMigrations/rollbackMigrations 兜底 |
| 五、数据库迁移规范 | 模板 + 幂等性规则 + 备注规范 |
| 六、模型规范 | 模板含 $casts 日期格式 + 敏感字段加密 |
| 七、路由规范 | 视图路由和API路由分离示例 + **API控制器方法签名规范** |
| 八、视图规范 | 完整模板（独立HTML+CSRF+资源引用） |
| 九、manifest.json | 完整示例 + 菜单/配置/权限声明 |
| 十、Assets | 发布机制 + 引用路径 |
| 十一、API响应 | ApiResponse 统一格式 + 敏感配置加密 |
| 十二、代码格式 | 生成文件标记格式 |
| 十三、常见陷阱 | **14** 个实际踩过的坑（新增 int 类型提示、ApiResponse 命名空间） |

### 文件修改默认行为

AI 助手调整代码、修复错误时，**默认直接修改文件**，不需要用户额外说明。只有用户明确说"不修改文件"、"只展示代码"、"只给方案"时，才只返回代码而不写入。

### 修改文件规范（防回归）

多轮对话中防止修复被覆盖的四条规则：

1. **优先局部修改**：只改相关行，禁止重写整个文件
2. **修改前先读文件**：必须先 Read 磁盘内容，禁止凭模板覆盖
3. **同类问题全局扫描**：修一个文件后，检查同类文件是否也有相同问题
4. **以磁盘文件为准**：不能凭记忆生成，必须基于实际文件状态修改

### 核心开发方法论（集成项目规范）

系统提示词集成了项目的 `CLAUDE.md`、`superpowers-zh.md` 和 4 个核心技能，形成以下方法论：

| 来源 | 集成内容 |
|------|---------|
| CLAUDE.md | 三思后行、简洁优先、外科手术式修改、目标驱动 |
| superpowers-zh.md | 设计先于编码、验证先于完成 |
| karpathy-guidelines | 不过度工程、不猜测、不改无关代码 |
| systematic-debugging | 四阶段调试：根因调查→模式分析→假设验证→实施修复 |
| verification-before-completion | 必须运行验证命令，禁止用"应该能行了"敷衍 |
| dev-standards | 完整性、健壮性、规范性、安全性底线 |

**五条核心原则**：
1. **编码前三思**：不猜、不臆想、不过度工程
2. **修改时精准**：只改相关行，不动相邻代码
3. **修复先排查**：不做根因调查不许修复，3 次失败质疑架构
4. **完成后验证**：必须运行验证命令看到通过才说修好了
5. **质量底线**：禁止 TODO/占位符/模拟数据/硬编码密钥

如需自定义提示词，编辑 `Config/aidev.php` 中的 `system_prompt` 字段即可。

***

## 十一、文件写入安全机制

1. **路径限制**：只允许写入 `app/Apps/` 目录下的文件
2. **realpath 验证**：已存在的目录通过 `realpath()` 二次验证在允许范围内
3. **新目录前缀校验**：目录不存在时，对路径字符串做前缀匹配校验后再创建
4. **自动备份**：覆盖已有文件前，复制到 `storage/aidev_backups/{Ymd_His}/` 目录
5. **代码解析**：从 AI 响应中提取 `` `path` ``` 代码块格式的文件

备份目录结构示例：
```
storage/aidev_backups/
└── 20260625_153044/
    ├── _app_Apps_CmsproBlog_Manifest.json
    └── _app_Apps_CmsproBlog_ServiceProvider.php
```

***

## 十二、注意事项

1. **AI 提供商兼容性**：`stream_options: {include_usage: true}` 部分提供商不支持，此时 Token 统计显示为 `-`
2. **流式降级**：浏览器不支持 `ReadableStream` 时自动降级为同步请求
3. **对话历史**：项目删除时关联对话记录一并删除（事务保护）
4. **配置缓存**：保存设置后自动调用 `refreshConfig()` 清空服务层缓存
5. **资源发布**：Windows 环境下 Assets 为目录复制（非符号链接），修改 Assets 后需手动复制到 `public/apps/cmspro.aidev/` 或重新安装应用
6. **Nginx 配置**：流式响应需关闭缓冲，应用已设置 `X-Accel-Buffering: no` 头

***
## 十三、规则与技能管理

CmsproAidev 内置规则和技能管理系统，允许用户自定义 AI 助手的行为规范和能力。

### 数据库表

| 表名 | 说明 |
|------|------|
| `app_cmspro_aidev_rules` | 行为规则表 |
| `app_cmspro_aidev_skills` | 技能表 |
| `app_cmspro_aidev_dev_settings` | 开发信息配置表（含 `rules_package_version` / `rules_package_synced_at`，记录已同步的规则技能包版本） |

### 内置数据

安装时自动导入：

**规则**（3 条）：
| 规则 | 来源 |
|------|------|
| CLAUDE.md - 编码行为准则 | `app/Apps/CmsproAidev/Rules/CLAUDE.md` |
| CMSPRO.md - PHP开发编码规范 | `app/Apps/CmsproAidev/Rules/CMSPRO.md` |
| Superpowers-ZH - 技能框架 | `app/Apps/CmsproAidev/Rules/superpowers-zh.md` |

**技能**（29 条，安装时从 `Skills/` 目录读取 SKILL.md 导入）：
| 技能（节选） | 触发条件 |
|------|---------|
| using-superpowers | 在开始任何对话时——确立如何查找和使用技能 |
| systematic-debugging | 遇到 bug、测试失败、异常行为时 |
| verification-before-completion | 宣称工作完成、修复通过时 |
| brainstorming | 在任何创造性工作之前 |
| writing-plans / executing-plans | 编写/执行实现计划时 |
| subagent-driven-development / dispatching-parallel-agents | 子智能体/并行任务场景 |
| test-driven-development | 实现功能或修复 Bug 时 |
| karpathy-guidelines | 编写或编辑代码时 |
| dev-standards | 编写任何代码时 |
| frontend-dev | 开发前端页面时 |
| database-change-management | 涉及数据库结构或数据变更时 |
| chinese-code-review / chinese-commit-conventions / chinese-documentation / chinese-git-workflow | 中文代码审查/提交/文档/工作流场景 |
| requesting-code-review / receiving-code-review | 代码审查流程 |
| using-git-worktrees / finishing-a-development-branch | Git 工作流 |
| code-archive / cmspro-release | 代码存档与系统发布 |
| mcp-builder / workflow-runner / writing-skills | 构建能力与技能编写 |
| app-maintenance | 对已有应用进行日常维护、修复、升级时 |
| app-technical-analysis | 应用技术分析与开发指导 |
| laravel-testing | 编写测试、验证接口/业务逻辑时 |
| app-acceptance | 应用开发完成、发版前、升级后需验收，或用户要求验收/检查应用质量时 |

> 完整技能清单以 `Install.php` 的 `seedRulesAndSkills()` 为准。
> **注意**：完成过规则技能包在线同步的站点，`seedRulesAndSkills()` 会整体跳过（见下节），内置规则/技能以规则包为唯一真源。

### 规则技能包在线同步（v2.11.9）

**背景**：规则技能包（`docs/规则技能包/`）迭代频繁，此前随应用包一起分发——规则一改就得重新发布应用，滞后且成本高。现改为在线拉取，与发版彻底解耦。

**发布端**（版本服务 Versionsvr）：「助手规则」菜单上传规则技能包 ZIP → 校验结构（须含 `rules/` 与 `skills/`）→ 重建规范化发布包 → 发布；公共接口 `/api/versionsvr/assistant-rules/latest` 与 `/download/{version}`。

**消费端**（本应用）：

| 组件 | 职责 |
|------|------|
| `Services/RulePackageSyncService.php` | 检查更新、下载、解包、清空重建、备份、环境信息回填 |
| `Controllers/Admin/Api/RulePackageApiController.php` | `GET rules-package/check`、`GET rules-package/status`、`POST rules-package/sync` |
| `Views/Admin/manage.blade.php` | 「规则管理」页新增「检查更新」「同步规则技能包」按钮与版本状态徽标 |
| `Install::seedRulesAndSkills()` | 以 `dev_settings.rules_package_version` 非空为标记，命中则跳过文件种子 |

**同步行为**：

- **目录约定（固定，不做逐文件对比）**：`rules/<文件名>.md` → 一条规则（标识取文件名，展示名取正文首个 H1）；`skills/<目录名>/SKILL.md` → 一个技能（标识取目录名，触发条件取 frontmatter `description`，附属文件一并落盘到 `Skills/<目录名>/`）
- **清空重建**：清空全部内置项（`is_builtin=1`）后按包内容全量写入，规则包是内置规则/技能的唯一真源；**包内没有的技能会被删除**（如需保留，须先补进规则包）
- **用户自定义项不受影响**（`is_builtin=0` 始终保留）
- **自动备份**：同步前把被清空的内置规则/技能全量备份到 `storage/app_cmspro_aidev/rules_backup/<时间戳>/{rules.json, skills.json}`；可从备份还原（见同步指南「数据恢复」章节）
- **原子性（v2.11.11）**：清空与写入整体处于数据库事务内，任一步失败即整体回滚，不会留下「已清空但未写回」的半成品；版本号仅在全部成功后记录
- **体积预检与列容量（v2.11.11）**：`content` 列为 **MEDIUMTEXT**（MySQL 上限 16MB）。规则包含 `CmsPro-v5-应用开发文档.md`（301KB）等大文档，原 TEXT 列（64KB）会触发 `1406 Data too long`；同步前按列实际类型做体积预检，超限时提示「请先升级应用以扩容该列」
- **Token 影响（须知悉）**：全部启用的规则会逐条全文注入每轮对话的 system prompt。当前 7 条规则合计约 **498KB**（原 3 条约 36KB），固定开销显著上升；如需控制成本，可在规则管理中停用大文档（记录保留）
- **环境信息回填**：包内 `rules/01-CMSPRO开发规范.md` 的「当前开发信息」段为占位符模板，同步后按 `dev_settings` 的本站点真实值回填（首次使用引导保存时亦触发）
- **升级种子守卫**：已同步站点在应用升级时跳过文件种子，避免应用包内旧文件覆盖同步结果
- **服务地址**：复用 `config('apps.market.api_url')`，默认 `https://v5.cmspro.cn`

> 详细维护流程、故障排查与数据恢复见 `doc/CmsPro-AI开发助手-文档与规则同步指南.md`。

### 管理入口

侧边栏底部「规则与技能管理」链接 → `/admin/cmspro/aidev/manage`

- 规则和技能分别两个 Tab 管理
- 内置项目标记「内置」标签，不可删除，可启用/禁用
- 自定义项目可增删改查
- 启用的规则和技能自动注入到每次对话的系统提示词中
- 「规则管理」Tab 提供「检查更新」「同步规则技能包」按钮，从版本服务在线同步最新规则/技能

### AidevService 集成

`getSystemPrompt()` 方法在构建系统提示词时：
1. 加载 `Config/aidev.php` 中的硬编码规则（基础架构规范）
2. 查询 `app_cmspro_aidev_rules` 中启用的规则，追加到提示词（按 priority 降序）
3. 查询 `app_cmspro_aidev_skills` 中启用的技能：默认以「技能索引表」（名称 + 触发条件）轻量注入；当对话上下文中引用了某技能名称（`activeSkillNames` 匹配）时，再注入该技能的完整内容（节省 Token）
4. 追加项目上下文信息
5. 追加工具使用说明（`ToolService::getToolDefinitions()`，含各工具参数与必填说明）

### 工具调用能力（function calling）

AI 助手通过工具调用获得文件操作与命令执行能力：

**路径解析规则**（`ToolService::resolveSecurePath`）：
- **相对路径**：选中项目且目录存在时优先按项目应用目录解析；不存在时自动回退项目根（覆盖 docs/、composer.json 等）
- **app/Apps 强制根解析**：相对路径恰为 `app/Apps` 或以 `app/Apps/` 开头时，始终按项目根解析（可跨应用访问）
- **两轮候选解析**：先遍历全部候选返回真实存在且在项目根内的路径；候选均不存在时才放行第一个父目录合法的候选（供 file_write 新建文件/全新应用目录树）——避免不存在的候选抢占回退机会导致 list_directory 误报「目录不存在或路径非法」
- **绝对路径**：支持 Windows/Unix 绝对路径（realpath 校验在项目根内）
- **docs/ 映射**：项目根无 docs 目录时自动映射到应用内文档副本 `app/Apps/CmsproAidev/doc/`
- **读写分级**：只读工具（file_read/file_search/code_search/list_directory/parse_file）允许访问项目根内任意非敏感文件（.env 等黑名单除外）；写工具（file_write/file_delete）仅限 `app/Apps/`（二次校验兜底）
- **冷启动**：新项目应用目录不存在时，file_write 可创建全新应用目录树（app/Apps/ 开头路径），其余工具按项目根只读访问
- **搜索根回退**：file_search/code_search 在项目目录无结果时自动扩大到项目根（排除 .git/vendor/node_modules/storage）
- `run_command` / `php_sandbox` / `http_request` / `db_query` / `ask_user` 与项目无关，任何时候可用

| 工具 | 说明 |
|------|------|
| file_read | 读取文件内容 |
| file_write | 写入文件（受路径安全限制） |
| file_delete | 删除文件（受路径安全限制，仅限 app/Apps/ 内） |
| file_search | 按文件名搜索 |
| code_search | 搜索代码内容 |
| list_directory | 列出目录 |
| parse_file | 解析结构化文件（PHP 命名空间/类/方法签名、JSON 结构、Markdown 大纲、CSV 表格） |
| php_sandbox | 沙盒执行纯逻辑 PHP 代码片段（禁止进程调用，10 秒超时） |
| run_command | 执行白名单内 Artisan 命令（19 个：迁移、测试、缓存清理、只读调试、代码生成） |
| http_request | HTTP 请求外部 API（禁止内网/本地地址） |
| db_query | 只读 SQL 查询（仅 SELECT/EXPLAIN/SHOW，自动附加 LIMIT） |
| todo_write | 更新任务计划清单（全量覆盖：content/status/priority，status ∈ pending/in_progress/completed，≤20 项），触发 `plan_update` SSE 事件实时渲染计划卡片 |
| ask_user | 向用户提出单步单选/多选问题（choices 2-4 项）或 1-4 步向导（steps，choice 步含 choices，最多 1 个 `type:text` 选填文本补充步），前端渲染交互卡片，完成后自动以「[选择] 标签：…」文本发送续答 |

- 工具调用由 `ToolService` 定义，对话时注入到请求的 `tools` 参数
- 模型支持 `supports_tools` 开关，关闭该开关的模型不注入工具
- 工具调用最多循环 10 轮（`maxToolRounds`），记录调用日志并透传给前端
- `ArtisanApiController` 提供白名单命令执行：migrate、migrate:rollback、migrate:status、test、optimize、cache:clear、config:clear、view:clear、route:clear、route:list、db:show、db:table、make:test、make:migration 等

### MCP 客户端（外部工具接入，v2.11.10）

应用支持接入外部 **MCP（Model Context Protocol）服务器**，把其工具并入自身工具体系，与内置工具同等调用（含审批、日志审计）。协议按 MCP 2025-03-26 规范实现。

**新增文件**：

| 文件 | 职责 |
|------|------|
| `Services/Mcp/McpClientService.php` | 门面：`listTools` / `callTool` / `testConnection`；编排 initialize 握手、会话管理、错误归一化、输出截断 |
| `Services/Mcp/McpHttpTransport.php` | Streamable HTTP 传输：单端点 POST，按 Content-Type 分流 JSON 直解 / SSE 事件解析；强制 connect+read 超时 |
| `Models/McpServer.php` | 模型：命名空间校验与工具名双向解析、鉴权头加解密与掩码、工具清单缓存读写 |
| `Controllers/Admin/Api/McpServerApiController.php` | 管理端点：列表/新建/更新/删除/启停/连接测试/工具发现 |
| `Views/Admin/mcp.blade.php` | 管理界面（菜单「MCP 服务器」） |

**数据表 `app_cmspro_aidev_mcp_servers`**：`name`（唯一，限 `[a-z0-9-]`）、`transport_type`、`endpoint_url`、`headers_json`（**加密**）、`enabled`、`timeout_seconds`、`tools_cache`、`last_error`、`last_synced_at`，另预留 `command`/`args_json`/`env_json` 供 Phase 2 的 stdio 传输。

**工具命名空间**：`mcp__{server}__{tool}`。服务器标识限 `[a-z0-9-]`（**不含下划线**），故 `__` 可精确分隔标识与工具名、支持可逆解析（工具名本身可含下划线）。

**与 agent loop 的集成（改动全部收敛在 ToolService）**：

1. **定义合并**：`getToolDefinitions()` 在 19 个内置定义之后追加启用服务器 `tools_cache` 中的工具（转 OpenAI function schema，描述带 `[MCP:{server}]` 前缀便于辨识），随后统一走禁用过滤——即 MCP 工具同样受工具设置页的启停控制；
2. **分发**：`executeTool()` 在 `match` 之前增加 `mcp__` 前缀分支，解析出服务器名与原工具名后交由 `McpClientService::callTool()`；服务器不存在/未启用/调用失败均返回结构化错误，**单服务器故障不中断对话流**；
3. **审批**：复用既有 `ToolSetting` 体系，**新发现的工具默认 `approval_mode=confirm`**（人工在环），可在工具设置中调整；
4. **结果归一化**：`content[]` 中 `text` 直取、`image` 转 `[image: mime, N bytes]` 摘要、`resource` 取 uri 摘要；**输出超 32KB 截断**防撑爆上下文；MCP 执行错误（`isError: true`）返回 `success=false` 但保留输出供 AI 参考，与 JSON-RPC 协议错误分别处理；
5. **错误记录**：失败同时写入 `last_error` 供运维排障。

**安全设计**：

- 鉴权头经 `Crypt::encryptString` 加密落库，管理界面仅回显尾 4 位掩码；
- 每次调用强制服务器级超时（默认 30s，范围 1-300s）；
- MVP 端点约束：仅允许 `https://`，或本机回环的 `http://`（127.0.0.1 / localhost / ::1）——避免鉴权头明文上网；
- 服务器级 `enabled` 开关 + 工具级 `ToolSetting` 双层控制；
- 传输层校验响应为 ZIP 之外的合法性：JSON 或 SSE 事件解析失败即报错，不静默吞异常。

**使用步骤**：菜单「AI开发助手 → MCP 服务器」→ 新增服务器（填标识、端点、可选鉴权头）→「测试连接」确认握手成功 →「发现工具」拉取工具清单 → 对话中即可调用 `mcp__{标识}__{工具名}`。

**分期**：Phase 1（已交付）Streamable HTTP + 表/模型/管理界面/工具命名空间接入/审批超时；Phase 2（后续）stdio 传输（`proc_open`）、`tools_cache` TTL 自动重发现、`notifications/tools/list_changed` 处理；Phase 3（可选）resources / prompts 能力映射。

**未实现项说明**：stdio 传输未支持（管理端选择 `stdio` 时连接测试会明确提示「将在后续版本支持」）。

***

## 十四、SOLO 模式（实时活动流与文件变更管理）

对标 Trae SOLO 模式的对话开发体验：实时展示思考过程、工具活动时间线、任务完成报告，并支持文件变更的撤销/保存。

### 14.1 实时活动流（前端 index.blade.php）

- **思考过程面板**：流式期间实时追加显示（支持 `reasoning_content` 与 `reasoning` 双字段），非完成后一次性展示
- **工具调用面板**：每个工具调用渲染为「图标 + 动词 + 目标」活动条（如「写入文件 demo.php」），执行中显示 spinner，完成后更新为友好文案（如「已创建 xxx.php」），可点击展开查看参数与结果 JSON
- **完成报告卡片**：任务结束后在消息下方渲染 `.summary-card`，含文件清单（+新建 / ~修改 / -删除 图标与路径）、每行撤销/保存按钮、底部全部撤销/全部保存按钮

### 14.2 SSE 事件类型（chatStream 输出）

| 事件 | 时机 | 说明 |
|------|------|------|
| `thinking` | 上游返回思考增量 | 前端实时渲染思考面板 |
| `error` | 上游错误/模型未配置/工具轮次超限 | 前端在当前流式气泡内原位渲染错误提示条（无感流式，不刷新对话），错误同时落库 |
| `tool_call` | AI 发起工具调用 | 前端追加活动条（执行中状态） |
| `tool_approval` | confirm 模式工具被拦截 | 前端把活动条升级为审批卡片（橙色警示，按钮禁用等 log_id），本轮流式立即结束 |
| `tool_result` | 工具执行完毕 | 前端更新活动条状态与结果；带 `pending_approval` 标记时仅同步审批卡片状态 |
| `tool_logs_saved` | 流结束后日志落库 | 携带 `logs`（id/call_id/name/status 映射），前端按 call_id 回填审批卡片 log_id 并激活批准/拒绝按钮 |
| `plan_update` | AI 调用 todo_write 工具后 | 携带 `todos`（全量清单），前端实时渲染/刷新计划卡片（checkbox 进度） |
| `summary` | 最后一轮结束（非 tool_calls） | 携带 `file_changes`（路径级清单，含 lines_added/lines_deleted 行数统计）与 `stats`（工具统计），前端渲染报告卡片（按钮禁用态） |
| `file_changes` | summary 之后、[DONE] 之前 | 变更落库后回传带 `id`/`status` 的记录，激活撤销/保存按钮 |

`[DONE]` 由控制器延迟到 `file_changes` 事件之后发送，确保前端先拿到可操作的变更记录。

### 14.3 文件变更表 `app_cmspro_aidev_file_changes`

| 字段 | 说明 |
|------|------|
| project_id / conversation_id | 关联项目与 AI 消息 |
| file_path | 相对项目根的正斜杠路径 |
| action | create / update / delete |
| backup_path | 操作前快照（create 为空；update/delete 撤销时恢复）。相对 `storage/` 存储（如 `aidev_backups/...`），读取时经 `AppPathHelper::storage()` 解析，兼容旧服务器绝对路径 |
| undo_backup_path | 撤销时保存的当前状态快照（供重做）。同样相对 `storage/` 存储，读取时经 `AppPathHelper::storage()` 解析 |
| lines_added / lines_deleted | 变更增删行数（DiffService LCS 精确统计，超 2000 行降级近似并标记 approximate） |
| status | pending（待处理）/ accepted（已保存）/ undone（已撤销）/ redone（已重做） |

快照目录：`storage/aidev_backups/undoredo/`（与工具执行备份目录隔离）。

### 14.4 变更收集与落库链路

1. `AidevService::chatStream` 每轮工具执行后调用 `trackToolActivity` 收集：`file_write`（按有无 backup 区分 create/update）、`file_delete` 归为变更；读类/命令类只计统计
2. 控制器在流结束后：兜底解析代码块写入的文件并入收集箱 → 保存 AI 消息 → `FileChangeService::recordChanges` 落库（同路径去重）→ 发送 `file_changes` 事件
3. `FileChangeService` 提供 undo（恢复操作前状态）/ redo（恢复撤销前状态）/ accept（标记保存）/ acceptAll（批量保存，跳过已撤销）

### 14.5 文件变更 API

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/api/admin/cmspro/aidev/file-changes?conversation_id={id}` | 查单条消息变更（数组） |
| GET | `/api/admin/cmspro/aidev/file-changes?conversation_ids=1,2,3` | 批量查询（按消息 ID 分组对象，历史回填用） |
| POST | `/api/admin/cmspro/aidev/file-changes/{id}/undo` | 撤销（create 删文件；update/delete 恢复快照） |
| POST | `/api/admin/cmspro/aidev/file-changes/{id}/redo` | 重做已撤销的变更 |
| POST | `/api/admin/cmspro/aidev/file-changes/{id}/accept` | 保存单条 |
| POST | `/api/admin/cmspro/aidev/file-changes/accept-all` | 批量保存（body: conversation_id） |
| GET | `/api/admin/cmspro/aidev/file-changes/{id}/diff` | 行级 diff（backup_path 快照 vs 磁盘当前内容，LCS 逐行 rows：ctx/add/del，供前端行内展开） |
| GET | `/api/admin/cmspro/aidev/tool-logs?conversation_ids=1,2,3` | 工具调用日志批量查询（按消息 ID 分组，历史回填重建活动流面板） |

### 14.6 历史回填（loadHistory 恢复卡片）

流式结束后前端 `finalizeStream` 会延迟刷新会话历史（获取消息 id 启用完整操作栏），整体替换消息 DOM 会丢失流式期间渲染的报告卡片。回填机制：

- `loadHistory` 渲染完成后收集所有 assistant 消息 id，调用 `restoreSummaryCards` 一次批量查询 `conversation_ids`
- 对有变更的消息在其 DOM（`data-msg-id` 定位，`findMsgEl` 兼容流式 id 与历史属性两种定位）下重新渲染报告卡片
- 页面刷新后进入会话同样走该回填链路，撤销/保存状态（undone/redone/accepted 徽章与按钮）完整还原
- **活动流一致性**：工具过程不再拼接进 content，历史回填通过 `tool-logs` API 批量拉取结构化日志，按消息分组重建工具活动面板，与流式实时渲染完全一致
- **计划卡片回填**：消息的 `plan` 字段（todo_write 最终状态）随历史返回，有 plan 的 assistant 消息渲染计划卡片

### 14.7 任务计划（Todo）与真停止机制

**任务计划**：AI 在执行多步任务时调用 `todo_write` 全量更新步骤清单 → 后端校验（content 必填、status 枚举、≤20 项）→ 发送 `plan_update` SSE 事件 → 前端渲染计划卡片（checkbox 状态实时刷新）→ 流结束时最终清单持久化到 `conversations.plan`。系统提示词引导 AI 在开始多步任务时先建立计划、每完成一步更新状态。

**真停止**：控制器开启 `ignore_user_abort(true)`，SSE 流式期间轮询 `connection_aborted()` 检测客户端断开（用户点击停止/关闭页面）→ 立即中断：停止调用上游 AI API、停止执行后续工具（含文件写入）、已产生的对话与变更记录正常落库。避免旧实现「前端看似停止、后端继续跑完并写文件」的问题。

### 14.8 行级 Diff 与行数统计（DiffService）

- `diff(old, new)`：LCS 行级对比（SplFixedArray 优化内存），输出 rows（ctx/add/del + 新旧行号 + 文本），供 `{id}/diff` API 与前端行内展开
- `countChanges(old, new)`：仅统计增删行数（滚动数组 O(min(n,m)) 内存），file_write/file_delete 落库时计算并存入 `lines_added`/`lines_deleted`，summary 卡片与文件清单展示
- 保护策略：任一侧超过 2000 行降级为差值近似统计并标记 `approximate/truncated`，避免大文件 O(n*m) 爆炸

### 14.9 无感流式错误处理

模型调用失败（未配置/Key 无效/余额不足/上游超时/网络断开）时不再「刷新对话」，全部原位提示：

- **流中错误（SSE `error` 事件）**：前端 `showStreamError` 在当前流式气泡内原位渲染错误提示条（橙色警告图标 +「模型调用失败」+ 具体错误），保留已流出的内容/思考面板/工具活动流；`finalizeStream` 收到 `opts.error` 时跳过 `loadHistory`，避免 DOM 重建冲掉错误条
- **错误落库**：控制器捕获流中错误（`emitTypedSse` 第 8 个引用参数 `$streamError`），落库条件扩展为「有内容/思考/工具调用/或流中错误」；错误以引用块（`> ⚠️ **模型调用失败**：...`）追加到 assistant 消息 content 尾部——刷新页面后历史回填错误仍可见，与实时渲染一致
- **非 200 响应**：`xhr.onload` 解析 JSON 错误体（ApiResponse `{code, message}`）原位显示错误条（401 提示登录过期）；不再降级重发非流式请求（旧 `fallbackChat` 已移除，避免二次失败与气泡闪烁重建）
- **网络层错误**：`xhr.onerror` 原位显示「网络连接失败，请检查网络后重试」

### 14.10 会话-模型联动选择

切换会话时自动选中该会话使用的模型（`selectSession` → `syncModelBySession`）：

- **数据链路**：发送消息时后端将 `model_id` 更新到会话（`sessions.model_id`），会话列表 API 已返回该字段；前端切换会话时据此同步 `#modelSelector` 与 `currentModelId`，并 `form.render('select')` 刷新 Layui 下拉、联动图片上传按钮显隐
- **兜底策略**：会话未记录模型（`model_id` 为空）或模型已被禁用（不在 `models` 启用列表）时保持当前选择不变，不打断用户
- **覆盖入口**：会话列表点击、项目加载后自动选中首个会话、新建/fork 会话后选中均走同一逻辑

### 14.11 活动时间线：思考与工具交错流式显示

思考片段与工具面板不再分区堆叠（旧版：顶部思考面板 + 中部工具容器 + 底部正文），改为**统一活动时间线**按到达顺序交错渲染：

- **时间线结构**：`.tool-calls-container` 作为统一时间线容器，思考节点（`.tl-thinking`）与工具面板（`.tool-call-panel`）按事件到达顺序交错排列，正文 `.msg-content` 在时间线之后
- **TraeWork 式折叠优先（Collapsed by Default）**：思考进行中一行「💡 思考中 Ns」+ spinner + 计时器（`thinkingTimer` 每秒刷新），正文流式写入展开的 body；被工具调用打断、正文开始或流结束时自动折叠为「💡 已思考 N 秒」（`collapseThinking`：停表、移除 spinner、标题固化耗时）——全对话默认只看到主干进度，点击 `>` 箭头回看思考全文（`toggleThinkingNode` 切换 `.open`）
- **工具面板完成自动折叠**：`tool_call` 到达时以 `.expanded`（展开）渲染，参数可见；`tool_result` 到达后更新状态/标题（如「已读取 manifest.json · 214 行」）并自动移除 `.expanded` 折叠为一行摘要，点击展开查看参数与结果
- **历史回填**：落库的 `thinking_content` 为整体文本（无法还原实时交错顺序与耗时），回填渲染为折叠节点「💡 已思考」（无耗时）；`restoreToolPanels` 向已存在的时间线容器追加默认折叠的工具面板，与思考节点共存
- **计划卡片插入点**：`renderPlanCard` 为「时间线容器之前 / 正文之前」两级

### 14.12 编辑器与交互优化

- **文件编辑弹窗 Ace 化**：`editFile` 弹窗由 textarea 改为 Ace 编辑器（复用 CmsproFlow 的 `apps/cmspro.flow/ace/ace.js` 资源，monokai 主题）；`getAceMode` 按扩展名映射语法模式（php/blade→php、js→javascript、css/less/scss、html/vue、json、md、sql、py、sh/bat/ps1、yml/ini，默认 text）；弹窗 `end` 回调销毁编辑器释放 DOM
- **模型选择器精简**：`loadModels` 的 option 只显示模型名称（如 `Tencent Hy3`），不再拼接 `(provider/model)` 后缀
- **轮次超限自动继续**：`showStreamError` 检测「工具调用轮次超限」错误时，错误条右侧渲染操作区（`renderContinueActions`）——「继续」按钮 + 「Ns 后自动继续」倒计时 + 「取消」按钮；倒计时从 6 秒递减，归零自动触发 `sendMessage('继续')` 推进中断的对话，手动点继续立即触发，取消则终止倒计时并移除操作区（错误条保留）；`sendMessage(forceMessage)` 支持程序化传参，不消费输入框草稿

### 14.13 工具环境适配与边界（失败案例修复）

**背景**：对话中 AI 调用工具出现批量失败，根因分两类——工具实现缺陷与 AI 使用误导：

| 失败案例 | 错误 | 根因 | 修复 |
|----------|------|------|------|
| `test --filter=Xxx` | Undefined array key "argv" | `Artisan::call()` 在 Web(FPM) 环境无 CLI argv | run_command 改独立 CLI 进程执行 |
| `db:table` | Undefined constant "STDIN" | 交互式命令需 STDIN，Web 环境不存在 | 同上（stdin 关闭防挂起，非交互形式带表名参数） |
| `SHOW TABLES` | near 'LIMIT 100' 语法错误 | 工具对 SHOW 语句也强制追加 LIMIT | 仅 SELECT 自动补 LIMIT，SHOW/EXPLAIN 不追加 |
| `SELECT ... FROM sqlite_master` | MySQL 语法错误 | AI 不知道数据库是 MySQL | 工具描述+提示词声明 MySQL 方言；错误信息附带修正提示 |
| `migrate --path=...` 待运行迁移 | 退出码 1 | 存在待运行迁移时未带 `--force`，migrate 返回退出码 1（stderr 为空） | 迁移命令必须显式附 `--force`；已写入 run_command 工具描述与提示词 |
| `app/Exceptions/Handler.php` 等 | 文件不存在 | AI 凭记忆猜测 Laravel 传统路径（本项目 Laravel 11+ 无此文件） | 提示词声明项目结构差异；访问前必须 file_search/list_directory 确认 |

**run_command 独立进程实现**（ToolService::executeRunCommand）：
- `proc_open` + `PHP_BINARY` 绝对路径 + `artisan` 入口启动独立 CLI 进程，argv/STDIN 齐备
- stdin 提前关闭：交互式确认自动取消，不会挂起（推荐非交互形式如 `db:table 表名`）
- 超时保护：普通命令 60 秒、`test` 300 秒（COMMAND_TIMEOUT / COMMAND_TIMEOUT_TEST）；超时强制终止
- 输出保护：64KB 截断（COMMAND_MAX_OUTPUT）；退出码非 0 视为失败但保留输出供定位（PHPUnit 断言失败也能看到失败详情）
- 管道 drain：进程退出后切阻塞模式读空管道缓冲至 EOF，避免输出丢失

**db_query 方言与 LIMIT 规则**：
- 仅 `SELECT` 无 LIMIT 时自动追加 `LIMIT 100`；`SHOW`/`EXPLAIN` 语法不支持尾部 LIMIT，不追加
- 错误信息含 sqlite_master 时附带提示「当前数据库为 MySQL：查表清单用 SHOW TABLES，查建表语句用 SHOW CREATE TABLE，禁止 SQLite 方言」
- 工具描述明确标注「MySQL 只读查询」与方言约束

**系统提示词边界声明**（Config/aidev.php 第十三章「环境约束与工具边界」）：
- 运行环境：独立 CLI 进程说明与交互命令使用建议
- 数据库：MySQL 方言约束、常用 SHOW 语句清单
- 项目结构：Laravel 11+ 精简结构（无 Handler.php / RouteServiceProvider.php / Kernel.php，均在 bootstrap/app.php）；**访问不确定路径前必须先确认存在，禁止凭记忆猜测**
- 测试位置：测试统一在项目根 `tests/Feature/`，应用目录下无 Tests 子目录
- 写保护边界：严禁修改/删除 `app/Apps/CmsproAidev/`（见下）
- 超时机制：普通命令 60 秒超时，test 命令 300 秒超时（因测试套件通常耗时较长）
- 取消支持：执行中的工具可通过前端「取消」按钮写入 Redis 标志中断子进程（见 14.17）

### 14.14 AI 助手自身应用写保护（自我保护）

**背景**：AI 对话中无任何机制阻止 AI 修改/删除 CmsproAidev 自身应用的文件——AI 可能破坏自己的工具体系（如改写 ToolService 移除安全校验）导致失控。

**实现**（ToolService）：
- `isSelfAppPath($normalizedFull, $normalizedApps)`：判断规范化后的绝对路径是否落在 `app/Apps/CmsproAidev/` 前缀内（边界含目录分隔符，`CmsproAidevXxx` 等相似前缀应用不误伤）
- `executeFileWrite` / `executeFileDelete` 在 app/Apps/ 边界校验后追加自我保护拦截，返回「禁止修改/删除 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件，自身功能调整需人工在代码库中完成」
- 只读工具（file_read/code_search/list_directory/parse_file）不受影响，AI 仍可读取自身应用作参考

**提示词配合**：「写保护边界（强制）」章节声明严禁写自身应用，用户要求调整助手自身功能时应明确告知需人工完成

**测试**（ToolEnvironmentTest + ToolPathResolveTest）：
- 写/删 `app/Apps/CmsproAidev/Services/ToolService.php` 均被拦截且真实文件未受影响
- 相似前缀应用（CmsproAidevTest）写入正常放行
- 项目指向 CmsproAidev 自身时项目目录内写文件同样被拦截（原「项目目录内写放行」用例语义随保护更新）

***

### 14.17 工具执行取消机制

**背景**：长时间执行的工具（如 `test` 命令常需数十秒）无法中断，用户不得不等待超时（300 秒）或断开连接。

**实现方案**（跨进程 Redis 标志）：
1. ToolService 提供三个静态方法：`markCancel($callId)`、`isCancelled($callId)`、`clearCancel($callId)`
2. 取消标志存入 Redis 缓存（CACHE_STORE=redis），key 格式 `aidev:tool_cancel:{callId}`，TTL 5 分钟
3. `executeRunCommand` 与 `executePhpSandbox` 的轮询循环顶部检测 `isCancelled`，若命中则 `proc_terminate` 终止子进程并返回「用户已取消」
4. `executeTool` 接受可选 `$callId` 参数，设置 `$this->currentCallId` 供循环检测
5. 进程自然结束/超时终止/取消终止三种路径均调用 `clearCancel` 防止残留
6. 前端工具面板新增红色「取消」按钮（仅执行中可见），点击通过 `POST /api/admin/cmspro/aidev/cancel-tool` 写入标志

**前端交互**：
- tool_call 事件渲染面板时头部带 `cancelTool(call_id, btn)` 按钮
- 点击后按钮变「取消中...」禁用态，成功变「已请求取消」，失败恢复可重试
- tool_result 到达时自动移除取消按钮
- `run_command` vs `php_sandbox` 均可取消（文件操作瞬间完成，取消按钮意义有限）

**测试**（ToolEnvironmentTest 新增 5 用例）：
- `markCancel` 后 `isCancelled` 返回 true / 未标记返回 false
- 标记后执行 `run_command about` 立即返回「用户已取消」且标志清除
- 不匹配的 callId 不触发取消（命令正常执行）
- 标记后执行 `php_sandbox` 同样取消成功且标志清除

***

### 14.18 SSE keep-alive 心跳（防止连接空闲超时断开）

**背景**：长时间执行的工具（如 `test` 命令可能耗时数十秒）在工具执行期间无任何 SSE 输出，Nginx `proxy_read_timeout`（默认 60s）、浏览器连接超时机制等会断开空闲连接，导致前端触发 `xhr.onerror` → "网络连接失败"。

**实现方案**（ToolService + AidevService 联动）：
1. `ToolService` 新增 `onProgress` 属性与 `KEEPALIVE_INTERVAL = 15` 常量
2. `executeTool` 接受可选 `$onProgress` 回调，存储到 `$this->onProgress`
3. `executeRunCommand` / `executePhpSandbox` 轮询循环顶部每 15 秒调用一次回调
4. 回调由 `AidevService::chatStream` 传入，直接 `echo` + `ob_flush` + `flush` 输出 `{"type":"keepalive"}` 心跳事件（generator 在工具执行期间阻塞无法 yield，只能直接输出缓冲）
5. 前端 `parseSSELines` 中 `keepalive` 类型无匹配分支被静默忽略，对用户透明

**辅助防护**：
- Controller `response()->stream()` 回调中增加 `set_time_limit(0)`，解除 PHP `max_execution_time` 限制
- 已有超时保护：普通命令 60s / test 命令 300s 强制终止

### 14.19 选项交互（ask_user，单步 + 多步骤向导）

AI 遇需求歧义 / 技术选型 / 破坏性操作确认时，调用 `ask_user` 工具向用户提问，前端渲染专用交互卡片，完成后自动发送进入下一轮流式续答。

**工具参数（两种模式）**：
- 单步：`question`（必填）+ `header` + `choices`（2-4 项，每项 `{label, description?}`）+ `multi_select`
- 多步向导：`steps`（1-4 步）+ 顶层 `header`（卡片总标题）；每步 `{header, question, choices, multi_select}`（choice 步，默认类型）或 `{type:'text', question, optional}`（文本补充步，最多 1 个，建议放最后，默认选填）；提供 steps 时忽略顶层 question/choices

**流式提前结束**：chatStream 工具循环检测到 ask_user 成功后，发送 summary + [DONE] 直接结束本轮流（不把 tool_result 回传上游继续生成），前端发送按钮立即恢复「发送」状态，用户无需等待。

**前端交互（向导状态机）**：
- 状态缓存 `aidev.askUserStates[callId] = { steps, idx, selections }`；`normalizeAskUserSteps` 统一归一化（单步包装为单元素数组，`renderAskUserCard` 初始化状态）
- 单步纯 choice 卡片：简洁布局（无进度条/上一步），按钮「确认选择」
- 多步向导卡片：`ask-user-progress` 步骤指示（第 x/N 步 · 步骤标签）+ 当前步骤内容 +「上一步」/「下一步」按钮；choice 步点选（单选互斥 / 多选切换，图标 fa-circle-o/fa-dot-circle-o 或 fa-square-o/fa-check-square-o），text 步渲染多行文本域（选填可直接提交）；「下一步」需当前步有效（choice 已选 ≥1 / text 必填非空），最后一步按钮变「确认选择」
- `refreshAskUserCard` 幂等刷新步骤区/进度/按钮状态；上一步返回时恢复已选状态
- 确认提交：卡片锁定 + `ask-user-results` 汇总展示各步骤选择 → 汇总文本填入回复区 → **0.3 秒后自动发送**（isLoading 则保留草稿手动发送）
- 汇总文本格式：单步 `[选择] header：A`（多选逐行 `- 选项`）；多步 `[选择] 总标题：\n1. 步骤header：A\n2. 步骤header：\n- X\n- Y\n3. 补充说明：文本`（空 text 步省略）
- 「其他（点击输入框自由输入）」：仅最后一步显示，聚焦输入框不强制选项

**历史回填**：`restoreToolPanels` 检测到 ask_user 日志时按答复状态区分——会话末尾未答复（`loadHistory` 计算的 answeredSet 未命中）渲染可交互卡片，已有用户回复渲染只读平铺卡片（各步骤问题+选项完整展示，`pointer-events: none` 禁交互；tool_logs 仅存询问参数不存用户选择，故只读回填不含选择结果）。

**提示词约束**：系统提示词「用户交互（ask_user）」章节规定三类必问场景与单步/多步用法示例。

**数据零改动**：复用 `tool_call` / `tool_result` / `summary` SSE 事件透传，无新表新列。

### 14.20 TRAE 式 API 稳定性机制与参考内容标签（应用 2.8.0）

对齐 TRAE 的模型参数配置与请求稳定性策略，覆盖模型级参数、工具轮次软收尾、限流防护三层。

**模型级参数（models 表 6 个新字段）**：
- `top_p`（采样参数）：小于 1 时随请求下发，1.0 不下发
- `context_length`（上下文窗口）：模型上下文 Token 容量
- `tool_rounds_limit`（工具轮次上限）：默认 10
- `rpm_limit`（每分钟请求上限）：默认 0 不限
- `timeout_seconds`（请求超时）：默认 120 秒，最小 10
- `max_retries`（429 重试次数）：默认 2

字段经 `upgradeModelsColumns()` 幂等补列（hasColumn 判断，升级与全新安装双路径生效）；表单/表格列/详情/回填/payload 与 `ModelApiController` store/update 校验规则全链路同步（`top_p 0-1`、`context_length 1000-2000000`、`tool_rounds_limit 1-100`、`rpm_limit 0-10000`、`timeout_seconds 10-600`、`max_retries 0-10`）。

**工具轮次软收尾（finalizeWithoutTools）**：
工具循环达到 `tool_rounds_limit` 轮次仍无最终回答时，不再硬性报错终止，而是移除 tools 注入收尾提示——「工具调用轮次已达到上限（N 轮）。请勿再调用任何工具，基于已完成的操作总结：当前进度、已产出的文件变更、尚未完成的部分与后续建议」——让模型输出工作总结。流式与非流式两条链路均已实现（流式以 `stream: true` 的 finalizePayload 走 processStreamRound）。

**RPM 匀速闸门（waitForRpmSlot）**：
`rpm_limit > 0` 时，窗口时长 = `ceil(60 / rpm)` 秒，以 Cache::add 互斥窗口实现同模型（model + api_base 维度）请求串行匀速放行，从源头减少 429。

**429 指数退避重试（isRateLimitError / parseRateLimitDetail / resolveRetryDelay）**：
- 判定：HTTP 429 或错误文案含 rate limit / quota / too many requests
- 限流分类（parseRateLimitDetail，区分额度耗尽与临时限流）：
  - **unretryable（额度耗尽/长窗口限流）**：响应体含 "Daily free limit reached"、"quota exceeded"、"Try again in Xh Ym"（小时级）、"Try again in Xm"（分钟级 >1）——重试无意义，跳过重试直接返回精确提示「该模型约 X 小时后恢复，建议更换模型后重试」，前端错误条同步显示「建议更换模型」灰色提示
  - **retryable（临时限流）**：普通 429 / 秒级等待提示——按退避策略自动重试
- 延迟：优先解析上游 `Retry-After` 响应头，否则指数退避 `2^attempt` 秒 + 随机抖动 0-2 秒（错开并发会话的重试时机，避免同步撞限流；封顶 30s + 2s）
- 范围：非流式 `sendChatRequest` 与流式连接建立阶段 `requestStreamWithRetry` 均重试；流式读取中途失败不重试（部分内容已产出无法安全重放），异常向上传播由无感错误处理渲染错误条

**用户消息参考内容标签（buildReferenceChips）**：
用户消息中的 `@path` 文件引用（与 resolveReferences 同一正则 `@[\w\/\.\-]+`）在消息正文上方渲染为 TRAE 式标签卡片——按扩展名映射图标（php/js/vue→fa-file-code-o、css→fa-css3、html→fa-html5、json→fa-cubes、md/txt→fa-file-text-o、sql→fa-database、图片→fa-file-image-o、默认 fa-file-o），显示文件名、title 提示完整路径、去重保持出现顺序；实时发送与历史回填（均走 renderMessage）统一生效。

**工具完成摘要文案扩充（formatToolDoneLabel）**：
新增 parse_file（已解析 xxx）、php_sandbox（沙盒执行完成）、http_request（请求完成（HTTP xxx））、Task（子任务完成）的友好完成标题，全部工具均有完成态摘要行。

### 14.21 工具审批（TRAE 式分级审批，应用 2.8.2）

对标 TRAE 的工具分级审批：`tool_settings.approval_mode` 控制每个工具的执行策略——`auto`（默认，AI 调用即执行）或 `confirm`（挂起等待人工批准）。**run_command 安装种子默认 confirm**（命令执行是最危险操作）。

**拦截与挂起（AidevService::chatStream）**：
工具循环中 AI 发起工具调用后，`ToolService::needsApproval()` 判定（已启用 + confirm 模式）为真时：
1. 发送 `tool_call`（通用活动条）→ 紧跟 `tool_approval` 事件（前端将活动条升级为橙色审批卡片）
2. 发送带 `pending_approval: true` 标记的 `tool_result`（不执行工具）
3. 向 messages 追加 tool result message（「已挂起，等待用户审批。用户将在下一步消息中告知审批结果」），保持消息序列完整，续跑时上下文不丢
4. 发送 summary + [DONE] **立即结束本轮流**（与 ask_user 打断续跑同构）

**日志落库（ToolLogService）**：
按 call_id 配对 tool_call / tool_result / tool_approval 三类事件；结果带 `pending_approval` 标记、或仅有审批事件无结果时，日志状态落 `pending_approval`（挂起待审批），否则 `done`。控制器落库后推送 `tool_logs_saved` 事件（id/call_id/name/status 映射），前端据此绑定 log_id 激活审批按钮。`tool_logs` 表新增 `call_id` 列（前端卡片 ↔ 日志记录关联键）。

**审批 API（AidevApiController::approveTool，`POST /tools/{id}/approve`）**：
- `decision=approve`：从日志反查会话项目上下文 → 立即执行工具 → 回写结果（status=done）→ 文件写入/删除同步落变更记录（激活撤销/保存按钮）
- `decision=reject`：标记 rejected + 拒绝原因（可选 reason 参数）
- 幂等：非 pending_approval 状态直接返回当前状态（`skipped: true`），不重复执行

**前端审批卡片（index.blade.php）**：
- `renderToolApprovalCard` 渲染橙色警示卡片（工具名 + 参数 + 批准/拒绝按钮）；`tool_logs_saved` 事件回填 log_id 前按钮禁用
- 批准/拒绝后 `lockApprovalCard` 锁定卡片（展示执行结果/拒绝说明），结果摘要填入回复区 0.3 秒后自动发送续跑（拒绝时告知 AI 调整方案）
- 历史回填：`restoreToolPanels` 检测 `pending_approval` 日志渲染可交互审批卡片（log_id 直接可用）、`rejected` 日志渲染只读卡片（含拒绝原因）、`done` 走通用工具面板

**设置页（models.blade.php 可用工具 Tab）**：
每个工具卡片新增「审批模式」原生下拉（lay-ignore 防 layui 接管），切换即调 `POST /tool-settings/approval` 持久化。
工具卡片标题在英文工具名后以灰色小字展示中文短名（前端 toolNameLabels 映射，19 个工具全覆盖）；智能体表单（manage.blade.php）「可见工具集」复选框下方同步以灰色小字展示工具中文短名。

**升级兼容（Install）**：
`upgradeToolSettingsColumns()` 幂等补 `approval_mode` 列（默认 auto）；列本次新补时安全种子把已有 run_command 记录升为 confirm（用户尚未有审批偏好的场景），全新安装种子直接写入 confirm。`tool_logs` 补 `call_id` 列同样幂等。

***

### 14.22 工具体系升级：局部编辑/行号读取/任务计划/语法检查/正则与通配/图片生成/页面抓取（应用 2.8.3）

对标 TRAE 客户端工具面补齐 7 项能力缺口（P0×3 + P1×2 + P2×2），工具总数 13 → 18。

**P0-1 edit_file 局部编辑（str_replace）**：
改大文件局部不再整文件重写。参数 `path / old_string / new_string / replace_all`；old_string 须与文件内容完全一致（不含 file_read 返回的行号前缀）且唯一匹配——未找到报错、多处匹配报错并提示扩大上下文或 `replace_all=true`。权限与 file_write 完全同构：仅 app/Apps/、禁自身应用、编辑前自动备份、DiffService 统计变更行数、纳入 fileChanges（action=update，支持撤销/回滚面板）。系统提示注入「编辑策略」：修改已有文件优先 edit_file。

**P0-2 file_read 行号 + 分段读取**：
返回内容统一为带行号文本（`行号→内容`，右对齐，与 TRAE Read 一致）；新增 `offset`（起始行 1-based）/`limit`（行数，默认 500 上限 2000）参数启用分段模式——SplFileObject 按行读取不受 1MB 限制（修正其末尾换行多迭代一个空条目的计数偏差），返回 total_lines/start_line/end_line/has_more 供 AI 自行翻页。全文模式保留 1MB 上限。

**P0-3 todo_write 定义激活（修复死代码）**：
executeTodoWrite 执行逻辑、plan_update 事件、前端计划卡片、conversations.plan 字段此前均已存在，唯独 getToolDefinitions 缺工具定义——AI 无法感知导致整条链路从未生效。补定义（todos 数组：content ≤200 字 + status pending/in_progress/completed，整表覆盖式）后激活。

**P1-4 get_diagnostics 语法检查（php -l）**：
独立进程执行 `php -l`，毫秒级反馈。仅 .php 文件；解析错误输出中的行号与描述（error_message 已剥绝对路径）；返回 ok/error_message/error_line。只读工具（无项目时可检查框架代码）。

**P1-5 code_search 正则 / file_search 通配符**：
code_search 新增 `regex` 参数——query 为带分隔符正则（如 `/function\s+\w+/`），无效正则预校验报错；file_search 新增 `use_glob` 参数——keyword 按 fnmatch 通配符匹配（如 `data_*.json`）。

**P2-6 generate_image 图片生成（附件目录规范）**：
调用 `https://trae-api-cn.mchost.guru/api/ide/v1/text_to_image?prompt=&image_size=` 生成图片。保存路径**自动生成**且符合《CmsPro-v5-应用开发文档》附件上传路径规范（强制）：`public/uploads/{应用id}/{年}/{月}/{日}/{40位随机串}.png`——应用 id 取目标项目 manifest.json 的 `id` 字段，无项目（或 manifest 缺失）时兜底 `cmspro.aidev`；文件名 `Str::random(40)` 防冲突与路径穿越。工具无需传 path 参数，返回 `path`（项目根相对路径）与 `url`（`/uploads/{应用id}/...`，模板中以 `{{ asset('uploads/...') }}` 引用）；纳入 fileChanges（action=create，可撤销）。image_size 枚举六档（square_hd/square/portrait_4_3/portrait_16_9/landscape_4_3/landscape_16_9）。

**P2-7 fetch_page 模拟浏览器访问**：
服务端抓取指定 URL 页面（Guzzle + 浏览器 UA），剥离 script/style/noscript 块与 HTML 注释降 token 噪音，返回 status_code/content_type/title/content（128KB 截断保护）。与 http_request 的关键差异：**允许 localhost/内网地址**（本地开发环境验收刚需）——写完前端页面后即可抓取检查结构与渲染结果。

**工具归类**：readonlyTools 加入 get_diagnostics；projectFreeTools 加入 generate_image/fetch_page（无需项目上下文即可调用；generate_image 分发时取项目应用目录读 manifest 应用 id，无项目传项目根兜底）。

**前端（index.blade.php）**：toolMeta 新增 5 工具元信息（edit_file/edit 图标、get_diagnostics/stethoscope、generate_image/picture-o、fetch_page/chrome 等）；formatToolDoneLabel 新增完成态文案（已编辑含替换处数、语法检查通过/发现错误含行号、已生成图片、已抓取页面含标题与状态码）。工具设置页从 API 动态拉取全量定义，新工具自动出现（启用开关 + 审批模式下拉）。

**测试（ToolUpgradeTest，23 用例）**：定义注册、edit_file 六态（唯一替换/未找到/多处报错/replace_all/越界/自我保护）、file_read 行号与分段、diagnostics 三态（通过/错误含行号/非 PHP）、正则与通配、generate_image 校验与附件路径规范（manifest 应用 id 解析 + 无项目兜底）、fetch_page URL 校验、todo_write 定义与状态归一。CmsproAidev 全量回归通过。

### 14.23 run_command 白名单扩充与设置页命令清单展示（应用 2.8.4）

**背景**：原白名单仅 19 个命令，AI 排查环境/配置/模型结构、队列调试等场景能力不足；管理员在设置页无法直观看到 AI 可用哪些 Artisan 命令。

**白名单重构（单一数据源）**：`COMMAND_WHITELIST` 扁平常量重构为 `COMMAND_GROUPS` 分组常量（public），新增两个公开静态方法——`getAllowedCommands()`（扁平全量，校验用）与 `getCommandGroups()`（分组结构，展示用）；`executeRunCommand` 校验与 `run_command` 工具描述（自动 `implode` 全量命令清单，AI 直接可见）均从分组派生，杜绝两处维护漂移。

**新增 17 个命令（19 → 36）**：

| 分组 | 新增命令 | 价值 |
|------|---------|------|
| 迁移管理 | `db:seed` | 种子数据填充（中风险，靠 run_command 审批模式兜底） |
| 缓存与清理 | `view:cache` `clear-compiled` `package:discover` `cache:forget` | view:cache 编译全部 Blade 模板可检查模板语法错误 |
| 数据库与模型（只读） | `db:monitor` `model:show` | 模型结构与关系查询 |
| 环境与调试（只读） | `env` `config:show` `channel:list` | 环境/配置/广播频道排查 |
| 队列运维 | `queue:failed` `queue:monitor` `queue:restart` `queue:retry` `queue:prune-failed` `queue:prune-batches` `auth:clear-resets` | 队列监控与失败任务处理 |

**排除项（理由固化在常量注释）**：`db:wipe`/`migrate:fresh`/`migrate:refresh`/`migrate:reset`（删库级破坏）、`serve`/`tinker`/`pail`/`db`/`dev`（交互式或长驻进程，Web(FPM) 环境不适用）、`key:generate`/`down`/`up`（环境级高危）、`make:model`/`make:controller` 等（违反应用模块化架构）。

**设置页展示（models.blade.php 可用工具 Tab）**：tool-settings API 对 `run_command` 工具附加 `command_groups` 分组数据（其余工具为 null）；前端 run_command 卡片底部渲染「白名单命令（N 个）」toggle 链接——点击展开按分组显示命令标签（等宽字体蓝色 tag），再点收起；非 run_command 卡片不受影响。

**测试**：ToolEnvironmentTest 新增 3 用例（env 可执行、6 个危险命令全部被拒、分组与扁平白名单一致性 + 工具描述含新命令）；ToolSettingApiTest list_tools 扩展断言（command_groups 结构 + 非run_command 工具为 null）。CmsproAidev 相关回归 103 通过。

### 14.24 工具对齐增强：edit_file 模糊匹配回退链 / file_delete 批量删除 / fetch_page Markdown 转换（应用 2.9.0）

对标 `baotacode/aicode` 工具链补齐 3 项能力缺口（P0×1 + P1×2），提升 AI 编辑成功率与页面验收可读性。

**P0 edit_file 模糊匹配回退链**：
精确匹配未命中时自动逐级回退，容忍 AI 复制内容时的常见偏差。策略链（依序尝试，首个命中者生效）：

| 策略 | 匹配语义 | 典型场景 |
|------|---------|---------|
| `exact` | 字节级精确匹配 | 正常路径（行为与旧版一致） |
| `line_trim` | 逐行 strip 后相等（整行区间替换） | 行尾空白差异、整块缩进层级不一致（缩进灵活性由此覆盖） |
| `block_anchor` | 首末行精确锚定 + 中间行 Levenshtein 相似度（均值 ≥0.3 才认可，多候选取最优） | old_string 中间行变量名笔误等轻微漂移（≥3 行生效） |
| `whitespace_normalized` | 空白序列归一（多空格/制表符数量差异） | AI 压缩了行内连续空格 |

关键设计：①模糊命中在响应中标注 `match_strategy` 字段，AI 可感知匹配非精确；②任一策略多处命中且未设 `replace_all` 时报错（含命中数与策略名），文件不被修改；③块锚定加相似度阈值 0.3 安全阀（比 baotacode 单候选 0 阈值更保守，防止误替换无关代码块），超长行截断 255 字符后计算 Levenshtein；④替换从后往前逐区间执行，`replace_all` 模糊模式下支持不同长度区间批量替换；⑤全策略未命中的报错信息明确提示已尝试模糊链。行级策略（line_trim/block_anchor）替换语义为完整行区间（含原缩进）替换为 new_string 原文——new_string 为权威内容。

**P1 file_delete 批量删除（paths 数组）**：
新增 `paths` 字符串数组参数（与 `path` 二选一或并存合并去重，上限 50 个文件）。批量模式逐文件执行完整校验链（app/Apps/ 边界 + 自我保护 + 删除前备份），**单个失败不中断其余文件**；响应含 `paths/deleted_count/failed_count/lines_deleted/results`（results 为逐文件结果明细，含各自 backup 与错误信息）。单文件（path 或 paths 单元素）保持原有响应结构不变。前端 formatToolDoneLabel 批量场景显示「已删除 N 个文件（失败 M 个）」。

**P1 fetch_page HTML→Markdown 转换**：
新增 `format` 参数（enum: markdown/raw，默认 markdown）。markdown 模式将 HTML 转换为 Markdown：保留 h1-h6 标题、链接、图片、代码块（pre+code → 围栏）、粗斜体、列表结构；剥离 script/style/noscript、注释与 head 区（title 已单独提取）；解码 HTML 实体、折叠连续空行——大幅降低 token 消耗。raw 模式保持旧行为（仅剥离 script/style/noscript 与注释）。所有标签正则加 `\b` 词边界（防 `<b>` 误匹配 `<body>`、`<i>` 误匹配 `<img>`、`<li>` 误匹配 `<link>`、`<p>` 误匹配 `<pre>`）；非 HTML 响应（JSON 等）不转换原样返回。

**系统提示词与变更追踪同步**：编辑策略提示词补充模糊匹配回退说明；AidevService trackToolActivity 新增批量删除分支——遍历 results 记录每个成功删除文件到 fileChanges（action=delete），批量部分失败（success=false）不再被提前拦截，成功删除的文件仍可撤销/回滚。

**测试（ToolAlignmentTest，18 用例）**：工具定义参数声明；edit_file 八态（精确标注 exact/行尾空白 line_trim/缩进不一致 line_trim/中间行漂移 block_anchor/行内空格 whitespace_normalized/多处命中报错含策略名/replace_all 模糊全替换/全策略未命中报错）；file_delete 七态（批量成功含逐文件备份/部分失败汇总/非数组 paths 拒绝/超 50 拒绝/自我保护混合场景/单文件旧结构兼容）；htmlToMarkdown 结构转换（标题/粗斜体/链接/图片/代码块/列表/脚本样式剥离）与实体解码空行折叠；fetch_page format 参数校验。相关回归 58 通过（含 ToolUpgradeTest/ToolEnvironmentTest）。

***

### 14.25 联网搜索：统一自实现 Function-Call + 独立搜索配置（应用 2.10.1）

对话开启「联网搜索」后，AI 需要最新信息（实时数据、新版本发布、新闻等训练截止日期之后的内容）时自动调用 search_web 搜索。**统一自实现 Function-Call：所有对话模型（DeepSeek/GLM/SenseNova/Groq 等 OpenAI 兼容渠道）共用同一套逻辑，无需按供应商适配。**

**完整链路**：

1. 前端开关（输入卡片右下角地球图标 `#webSearchBtn`）→ SSE 请求携带 `web_search: 0/1` 参数
2. `AidevService::chatStream` 新增 `$webSearch` 参数：开关开启且搜索配置就绪（`isSearchConfigured()`）时，向对话模型追加下发 `search_web` 工具定义（与项目工具并存；未配置时静默降级为普通对话）
3. 模型输出 `tool_call`（name=search_web）→ PHP 后端由 `WebSearchService` 调用 Tavily / 百度搜索 / SearXNG 执行真实搜索
4. 搜索结果组装 tool 消息（role=tool + tool_call_id）回填 messages，再次请求模型
5. 模型基于搜索结果继续生成，SSE 流式返回（对话期间可多轮搜索）

**WebSearchService（核心服务）**：

- `getToolDefinition()`：search_web 工具定义（OpenAI function-calling 格式，参数 query 必填 / max_results 可选默认 5 上限 10）
- `getSearchConfig()`：读取 search_settings 单行表（provider + 已启用内置引擎 + 解密后 API Key + 实例地址 + 多Key列表）
- `saveSearchConfig(provider, apiKey, apiBase, isMultiKey, multiKeys, builtinEngines)`：保存配置（单行 upsert，apiKey 留空保持原值）
- `isSearchConfigured()`：provider 就绪（Tavily / 百度搜索有 Key，SearXNG 有地址）**或**已勾选至少一个内置免Key引擎
- `builtinEngineRegistry()`：内置引擎注册表（读 `Config/aidev.php` 的 `builtin_search_engines`，并以 `SearchSetting::DEFAULT_BUILTIN_ENGINES` 白名单过滤，端点调整无需改代码）
- `searchWeb(query, maxResults)`：统一搜索入口，provider 与内置引擎**并行生效**
  - **Tavily**：`POST {api_base}/search`，Bearer 认证，请求体含 query/max_results/search_depth=basic；401/403 提示检查 API Key
  - **SearXNG**：`GET {api_base}/search?q=...&format=json`（实例需在 settings.yml 开启 JSON 输出格式）；403 提示开启 JSON 输出；无默认地址，实例地址必填
  - **百度搜索**：`POST {api_base}/web_search`，Bearer 认证，请求体为单轮 `messages` + `search_source=baidu_search_v2` + `edition=standard` + `resource_type_filter=[{type:web,top_k:N}]`，响应取 `references[]`（详见 14.34）
  - **内置免Key引擎**：`searchBuiltinEngines()` 以 `Http::pool` 并发抓取已勾选引擎（连接超时 5 秒 / 读取超时 15 秒，含境外源快速失败避免拖慢对话），按注册表 `type` 分派 `parseRssResponse`（channel/item）、`parseWikiResponse`（query/search，词条地址由 `link_prefix` + 下划线化标题 rawurlencode 拼出）、`parseHackerNewsResponse`（hits，`url` 为 null 时回退 `HN_ITEM_URL_PREFIX . objectID` 讨论页）三类解析器
  - **配额与合并**：`splitQuota()` 把总条数按源均分（余数给靠前的源，provider 排最前），各源结果打 `source` 标识后合并、跨源按 URL 去重、再截断到 maxResults
  - **失败处理**：单源失败（HTTP 异常 / 网络异常 / 解析不出结果）静默跳过不阻断其他源；全部源失败时返回结构化错误（`success=false` + 各源原因以 `；` 拼接），不中断对话
  - **失败文案**：`buildFailureMessage()` 组装为「{源} 返回异常（HTTP {码}）：{上游原因}」，上游原因由 `extractUpstreamReason()` 从错误响应体提取（仅取前 64KB）——JSON 体依次尝试 `error.info`（MediaWiki）/ `error.message` / `message` / `detail` / `error`；HTML 体优先匹配 Wikimedia 的「Error: xxx at <日期>」行，其次退回 `<title>` 文本；提取不到则只保留状态码不追加空后缀
  - **逐源状态**：返回值含 `sources`（每项 `{source, count, error}`），供后台连通性测试展示各源实际效果
  - 单次结果条数上限 10（防止 tool 消息过大挤占上下文）；provider 超时 30 秒；结果正文统一经 `cleanText()` 清洗（HTML 实体还原 → 去标签 → 压缩空白），为空时按注册表 `note` 或「（无摘要）」兜底，RSS `pubDate` 统一转 `Y-m-d H:i:s`

**搜索配置（搜索设置页，2.10.1 起独立）**：

- 搜索服务配置独立存储于 `app_cmspro_aidev_search_settings` 单行表（id=1），与模型管理完全解耦——不再以 provider=tavily/searxng 的"模型"形式混入 models 表
- 专属页面 `/admin/cmspro/aidev/search`（菜单「搜索设置」），SearchSettingApiController 提供读写与连通性测试三个接口
- API Key 复用 Crypt 加密体系；保存时写入前校验（Tavily / 百度搜索必填 Key、SearXNG 必填地址），禁止半配置入库；provider 置空即停用
- 升级迁移：`Install::migrateLegacySearchModels()` 将 2.10.0 及更早版本 models 表中的搜索模型记录（is_default 优先）迁移至单行表并清理旧记录；已有新配置时不覆盖（幂等，重复执行无副作用）
- 卸载清理：search_settings 表随应用卸载一并删除

**前端交互**：

- 工具面板实时展示搜索过程：tool_call 事件显示「联网搜索 {query}」，tool_result 显示「已搜索 {query}，获得 N 条结果」（toolMeta 图标 fa-globe）
- 开关状态记忆于当前页面会话（webSearchMode），切换提示 layer.msg
- 搜索设置页连通性测试逐源展示实际效果（汇总标签 + 结果来源标签，详见 7.3）

> **生产部署提示**：gnews / wiki / hackernews 为境外服务，开发机可达不代表生产机可达，上线前需在生产环境用连通性测试逐源验证；不可用的源在勾选框中取消即可，不影响其他源。

**测试（WebSearchTest，43 用例）**：工具定义结构；配置读取与解密；isConfigured 按 provider 与内置引擎判定；空关键词拒绝；未配置报错；Tavily 请求构建与结果解析（Http::fake 断言 Authorization 头与请求体）/缺 Key/认证失败；SearXNG 请求构建（format=json 参数断言）/缺实例地址/403；多Key选取与记账；设置 API 读写往返（Key 加密存储/留空保持原值/provider 必填校验/停用）；测试 API 返回结果与逐源状态；内置引擎多源合并与来源标注/配额均分与余数分配/单源失败静默跳过并记录原因/全部失败分号拼接/跨源 URL 去重/wiki 地址拼接与高亮标签清洗/HN 无外链回退讨论页/RSS pubDate 转 Y-m-d H:i:s/正文非空兜底/provider 与内置源并行/白名单过滤/旧表补列后默认全勾/勾选清单往返与非法标识拦截/搜索设置页内置引擎与汇总区 UI 断言；legacy 搜索模型迁移（is_default 优先/加密 Key 无缝搬运/旧记录清理）与幂等；模型服务不再过滤 provider。CmsproAidev 全量回归 440 通过 / 1 跳过。

### 14.26 SOLO 深度对齐：智能体 / 检查点 / 附加上下文 / 代码索引 / 目录规则 / 预览日志 / 指令模板 / 工作树隔离 / 记忆透明化（应用 2.11.0）

对标 TRAE SOLO 对话特性补齐五项高价值差距与五项中等价值差距，全部能力均含数据层、服务层、API、前端四层闭环。

**① 场景化智能体（agents 表 + 会话绑定）**

- 数据层：`app_cmspro_aidev_agents` 表——name/code（内置种子查重键）/icon/system_prompt_addition（系统提示词增量）/visible_tools（JSON 工具白名单，空=全部可见）；sessions 表新增 `agent_id` 列（null=通用助手，upgradeSessionsColumns 幂等补列）
- 服务层：`AidevService::setActiveAgent()` 挂载当前智能体——getSystemPrompt 追加 system_prompt_addition 增量段、getToolDefinitions 按 visible_tools 过滤可见工具集
- API：`GET/POST/PUT/DELETE /agents` + `POST /agents/{id}/toggle`（AidevManageController）
- 前端：输入框上方智能体切换器（图标+名称，点击弹出可选列表，切换后提示生效）；管理页新增「智能体」Tab 完整 CRUD
- 内置种子：code_review 专入口智能体（Code Review 场景预设提示词 + 只读工具集），安装/升级自动播种（按 code 查重幂等）
- 会话级绑定：chatStream 接受 agent_id 参数并写入 sessions.agent_id，会话内后续 regenerate/editMessage 经 resolveSessionAgentId 自动恢复该智能体（修复：重新生成/编辑重发时智能体丢失回退通用助手）；前端切换智能体选择器时即时调 `PUT /sessions/{id}` 持久化 agent_id，会话列表 API 返回 agent_id，下次加载该会话时自动回填选中（切换即记录，无需等待发送消息）

**② 会话级检查点（checkpoints 表，每轮自动快照 + 整体还原）**

- 数据层：`app_cmspro_aidev_checkpoints` 表——session_id/conversation_id（消息锚点）/files_snapshot（JSON 文件内容快照）/token_count/create_time
- 服务层：`CheckpointService`——createCheckpoint（AI 回复落库后自动快照当轮涉及文件）/listBySession（按会话列出）/restoreByConversation（基于消息锚点整体还原：该消息及之后的对话清理 + files_snapshot 逐文件回滚 + file_changes 状态同步）
- API：`GET /sessions/{sessionId}/checkpoints` + `POST /checkpoints/restore`（CheckpointApiController）
- 前端：对话气泡操作栏「还原到此检查点」按钮，确认后整体还原并刷新消息列表

**③ 显式上下文附加（@文件引用 + 文件树添加按钮）**

- 数据层：conversations 表新增 `attachments` JSON 列（upgradeConversationsColumns 幂等补列）
- 输入交互：输入框键入 `@` 弹出文件引用浮层（文件树模糊匹配，选择插入 @path 标签）；左侧文件树每项新增「+」添加按钮（点击加入附加上下文清单，输入框上方显示可移除标签）
- 后端注入：chatStream 接受 attachments 数组（string[] 路径白名单），buildAttachmentContext 读取文件内容拼入用户消息（附文件路径标头）；@path 内联引用与显式 attachments 双通道合并去重
- 存储：用户消息落库携带 attachments，历史回填渲染文件标签卡片

**④ 代码符号索引（code_index 表，加速 code_search）**

- 数据层：`app_cmspro_aidev_code_index` 表——project_id/file_path/symbol_name/symbol_type（class/function/method/const 等）/line_no
- 服务层：`CodeIndexService`——rebuildProject（全量重建：正则扫描项目应用目录 PHP 文件符号定义）/indexFile（单文件增量，写入钩子调用）/removeFile（删除同步）/searchSymbols（符号名模糊检索）
- 写入钩子：ToolService 的 file_write/edit_file/file_delete 执行后自动调用 indexFile/removeFile 保持索引实时
- API：`POST /code-index/rebuild`（手动全量重建）；code_search 工具新增 symbol 模式（symbol=true 优先走索引检索，无索引时回退正则全文扫描）

**⑤ 目录级规则（AGENTS.md 注入）**

- 项目应用根放置 `AGENTS.md`（或 `doc/AGENTS.md` 兜底）即自动生效：buildMessages 每轮注入系统提示词「项目专属规则（AGENTS.md，必须严格遵守）」段
- 超 10KB 内容截断防提示词膨胀；不存在时零开销跳过
- 与全局规则/Rules 技能叠加生效，AGENTS.md 优先级最高（贴近项目实际）

**⑥ 真实预览 + 控制台日志（iframe 预览面板 + Laravel 日志尾部）**

- 预览：`GET /preview-info` 按项目关联应用的 access_mode 配置构造预览 URL——path 模式（access_path 或 app_id 点转横线生成 `/cmspro-demo`）、domain 模式（access_domain 拼 `http://` 完整域名）、root 模式（站点根 `/`）；未关联应用的项目拒绝预览；前端右侧预览面板 iframe 嵌入，随时刷新查看 AI 改动后的前台效果
- 日志：`GET /app-logs` 读取 Laravel 日志（storage/logs/laravel.log）尾部 N 行（默认 100，上限 500），实时查看运行报错；前端预览面板旁「控制台日志」抽屉，一键刷新定位 AI 改动引发的异常

**⑦ 指令模板（prompts 表 + 输入框 / 命令）**

- 数据层：`app_cmspro_aidev_prompts` 表——name/content/sort/enabled
- API：`GET/POST/PUT/DELETE /prompts` + `POST /prompts/{id}/toggle`；管理页「指令模板」Tab 维护
- 前端：输入框键入 `/` 弹出指令浮层（名称+内容预览，上下键选择回车确认），两种插入模式——按名称匹配（模板名即命令）与直接插入内容；高频任务（如「生成 CRUD」「写单元测试」）一键展开，降低重复输入成本
- 安装种子：常用内置指令模板若干条（按 name 查重幂等）

**⑧ Git 工作树隔离（分支徽标 + 分支管理）**

- 服务层：`GitService`——status（当前分支/脏文件数/分支列表）/checkout（切换分支，脏工作区拒绝切换）/createBranch（基于当前 HEAD 新建并切换）
- 依赖前提：项目应用目录为独立 Git 仓库（app/Apps/{AppName}/.git，符合 CMSPRO 应用独立仓库规范）；非 Git 仓库时徽标隐藏
- API：`GET /git/status` + `POST /git/checkout` + `POST /git/branch`（分支名合法性校验：拒绝 `..`/空格/开头连字符等非法字符）
- 前端：顶栏项目名旁分支徽标（fa-code-fork + 分支名 + 脏文件数角标），点击弹出分支管理浮层——分支列表点击切换、底部新建分支输入框；AI 开发在新分支进行，主干互不干扰
- Windows 兼容：分支列表解析原生 `git branch` 输出（`* master` 格式），规避 escapeshellarg 破坏 `--format=%(refname:short)` 中 `%` 字符的兼容问题

**⑨ 记忆透明化（记忆库管理）**

- API：`GET /memories`（列表，可按 session_id 筛选，附带会话标题回退显示）/ `POST /memories`（手动添加，content_type=manual）/ `DELETE /memories/{id}`；验证 session 存在 + content 必填上限 5000 字
- 前端：管理页新增「记忆库」Tab——类型标签（qa 问答/summary 摘要/manual 手动）着色区分、会话筛选下拉、内容截断展示（悬浮全文）、手动添加弹窗、单条查看与删除；提示条说明记忆来源（AI 对话自动提炼）与用途（后续对话自动检索注入上下文）
- 记忆本体由 RagService 自动写入（详见 14.x 记忆与会话压缩），本节提供的是人工可控的管理入口

**⑩ 重新生成流式化（交互修复）**

- 此前「重新生成」为非流式接口：点击后无任何反馈，等待整个响应完成才一次性渲染全部内容
- 现 regenerate 改造为 SSE 流式响应（streamConversationResponse 公共函数，chatStream/regenerate 共用）：前端原位将旧 AI 气泡替换为流式气泡，显示「思考中...」占位、思考过程实时展开、工具活动流时间线、正文逐字输出——与新增对话交互完全一致
- regenerate/editMessage 同步激活会话绑定的智能体（见①），确保重发请求工具集与提示词增量不丢失

**测试（v2.11.0 新增 8 套件，Aidev 相关合计 284 用例回归全绿）**：AgentApiTest（智能体 CRUD/启停/会话绑定/工具过滤/提示词增量/视图路由）；CheckpointApiTest（快照生成/列表/还原链路/边界）；CodeIndexApiTest（全量重建/增量更新/删除同步/符号检索/无索引回退）；AgentsMdInjectionTest（规则注入/截断/多级查找/不存在跳过）；PreviewLogsApiTest（path/domain/root 三模式/access_path 缺省回退/未关联应用拒绝/日志行数上限/空日志）；GitWorktreeApiTest（状态查询/建分支/切换/非法分支名拦截/非仓库拒绝）；MemoryApiTest（列表筛选/手动添加/删除/参数验证）；RegenerateStreamTest（流式事件透传/原位替换/智能体激活）。

### 14.27 提炼式记忆：从原文全量落库到模型提炼稳定事实（应用 2.11.1）

早期实现每轮将用户消息全文 + AI 回复前 500 字直接写入记忆表（qa 类型），存在原文冗余（对话历史本就在上下文中，记忆再存一份无增量价值）与无上限增长两个问题。2.11.1 起改为提炼式记忆，并已清空历史 qa 原文记忆。

**机制设计（MemoryExtractionService）**

- 提炼时机：每轮对话流式输出完成后（chatStream / editMessage 落库分支），由模型从本轮问答中提炼「值得长期记住的稳定信息」——用户偏好或约束（代码风格、技术选型、命名习惯）、项目关键事实（目录结构、依赖版本、架构决策）、用户确认过的业务决策或结论；对话原文、临时性问题、代码片段一律不入库
- 提炼调用：复用会话当前模型的轻量单轮请求（AidevService 新增 chatLite：无工具、非流式、temperature=0.1、max_tokens 上限 1024、temperature 低温保证输出稳定），输入截断 2000 字控制成本
- 体积控制（三重上限）：每轮最多提炼 3 条；单条截断 200 字；每会话记忆上限 200 条，超出自动淘汰最旧
- 去重（双层）：提炼提示词附带会话已有记忆清单（最近 50 条）由模型侧去重；入库前程序侧精确匹配兜底去重
- 降级策略：模型未配置、调用失败、输出非法 JSON 均静默跳过（提炼是增值动作，任何异常不阻断主对话流程）
- regenerate 场景跳过提炼：重新生成的回答针对同一问题，旧提炼仍有效，避免重复记忆

**数据与展示**

- content_type 新增 `fact`（提炼）类型，与既有 qa/summary/manual 并存；管理页记忆库 Tab 类型标签橙色区分，提示条说明提炼机制与 200 条上限
- 记忆检索注入链路（RagService::search → buildMessages）不变，提炼式记忆同样自动注入后续对话上下文

**测试（MemoryExtractionTest 9 用例）**：模型输出解析（标准 JSON/markdown 包裹/非法输出/非字符串过滤/超长截断/条数上限）、提炼入库 fact 类型、模型侧+程序侧双层去重、调用失败静默降级、空输入跳过、会话上限淘汰最旧（199 预置 + 3 新增 → 保留 200 淘汰最旧 2 条）。

**批量管理（2.11.2 补充）**

- 管理页记忆库工具栏新增「删除记忆」「清空记忆」按钮，列表首列复选框支持全选/取消全选
- 批量删除：勾选多条后点击「删除记忆」一次性移除（ids 上限 500，返回实际删除条数）
- 清空记忆：按当前筛选范围清空——选定会话时仅清空该会话，全部会话时清空全部；均二次确认后执行
- API：`POST /memories/batch-delete`（ids 数组必填）、`POST /memories/clear`（可选 session_id）；MemoryApiTest 补 4 用例（批量删除/ids 验证/按会话清空不影响其他会话/全部清空）

### 14.28 file_read 结果 ACE 代码视图（应用 2.11.3）

对话中「读取文件」工具卡片展开的文件内容原先为 `<pre class="tool-code">` 纯文本展示（行号前缀混在正文里，无语法高亮）。2.11.3 起复用应用内 ACE 资源（`Assets/ace/`，与文件编辑弹窗同源）渲染为只读语法高亮代码视图。

**渲染链路（index.blade.php）**

- `renderFileReadResult` 改为输出「挂载点 + 原文暂存」结构：`.tool-ace`（ACE 挂载点，携带 `data-path`/`data-first-line` 数据属性）+ `.tool-ace-src`（display:none 暂存转义后原文）；元信息条（行范围/大小/截断提示）与 20000 字符截断逻辑保持不变
- 懒初始化：工具面板默认折叠，`toggleToolPanel` 展开时才调用 `initToolAce` 创建 ACE 实例（避免长会话大量 file_read 卡片常驻编辑器实例拖垮页面），收起时 `destroyToolAce` 销毁实例释放内存
- 行号处理：原文为「行号→内容」格式（右对齐），初始化时逐行剥离 `N→` 前缀后交给 ACE 渲染，gutter 行号经 `firstLineNumber` 选项从 `start_line` 起始（分段读取场景行号连续）；截断提示行等无前缀行原样保留
- 语法高亮：复用 `getAceMode` 按文件扩展名映射语法模式（php/blade/js/json/css/html/vue/md/sql/yaml 等 20+ 种），monokai 主题（与文件编辑弹窗一致，深色代码块与终端风格输出协调）
- 高度自适应：按实际行数 × 行高计算（下限 60px、上限 280px 与原 tool-code 展示一致），不足一行屏的内容不撑满固定高度
- 兜底：ACE 环境不可用（`typeof ace === 'undefined'`）时回退原纯文本 `<pre class="tool-code">` 展示

**渲染修复（2.11.3 补丁）**：修复「展开后只显示元信息条、代码区空白」问题，根因有二：

- **ACE 动态加载路径未配置**：`setMode`/`setTheme` 依赖 `ace.config.set('basePath', ...)` 推断 `mode-*.js`/`theme-*.js` 的加载 URL，未配置时语法高亮加载失败。现于 ace.js 引入后立即配置 `basePath` 指向 `apps/cmspro.aidev/ace/`（与 ace.js 同目录）
- **容器初始高度为 0**：`.tool-ace` 无 CSS 高度，`ace.edit` 创建 Renderer 时容器高度为 0，`onResize` 检测到 `!height` 直接返回不渲染。现给 `.tool-ace` 加 `min-height: 60px` 兜底，并将 `editor.resize()` 延迟 50ms 执行（等浏览器重排、clientHeight 更新后再触发渲染，与文件编辑弹窗一致）

**测试（AidevServiceTest 1 用例）**：视图静态断言——ACE 资源引用/挂载点与暂存节点结构、basePath 动态加载路径配置、懒初始化与销毁函数及 toggleToolPanel 接入、行号剥离正则与 firstLineNumber、按路径选择语法模式、只读与回退兜底、延迟 resize 与容器最小高度。

### 14.29 工具审批后台执行（应用 2.11.3）

需审批工具（如 run_command 执行 test 命令，工具层超时 300 秒）批准后原先在 HTTP 请求内同步执行，长命令会被 Nginx `fastcgi_read_timeout`（约 60s）先于工具超时掐断连接产生 504。2.11.3 起批准请求改为「立即受理 + 后台执行 + 前端轮询」：

- **后端（AidevApiController）**：`approveTool` 将日志标记为 `executing`（ToolLog 新增 STATUS_EXECUTING 状态）后，FPM 环境先发送受理响应并 `fastcgi_finish_request()` 结束 HTTP 请求，工具转后台继续执行（`set_time_limit(0)`，连接不再受网关超时约束）；CLI 环境（测试/artisan）无 finish 能力，保持同步执行。执行逻辑抽取为 `executeApprovedTool`（异常兜底回写 done+error，防止日志永久卡在 executing）；新增 `toolLogStatus` 轮询接口（`GET /tools/{id}/status`），幂等分支补充 success/error/result 字段
- **前端（index.blade.php）**：批准后收到 executing 受理响应即锁定卡片显示「已批准，执行中...」旋转图标，`pollApprovalResult` 每 3 秒轮询日志状态，拿到 done/rejected 终态后渲染结果并自动续跑对话；超时保护 330 秒（覆盖 test 命令 300s + 余量）提示刷新查看；会话切换导致卡片脱离文档时静默停止轮询；历史回填恢复 executing 状态卡片并续接轮询（批准后刷新页面场景）

### 14.30 流式链路稳健性修复（应用 2.11.3）

修复三个流式对话中断问题：

- **phase / model_switched 事件透传**：`emitTypedSse` 此前只处理已知事件分支，工具静默期 phase 状态条与 Auto Mode 换模提示（model_switched）两类事件到达时无匹配分支——PHP 8 严格返回类型下缺失 return 抛 TypeError 且流式闭包内无人捕获，直接导致 SSE 流中断、对话不落库。现补透传分支 + `return null` 兜底（未匹配事件静默忽略）
- **Generator 消费异常兜底**：`chatStream` 的流消费循环外层包裹 try-catch——上游协议变更等未知异常不再中断落库，已产出内容照常保存，错误透传前端并计入 streamError
- **skills/ 路径解析**：superpowers 指引按 `skills/<name>/SKILL.md` 读取技能，而应用技能副本实际位于应用 `Skills/` 目录，导致「文件 skills/app-acceptance/SKILL.md 不存在」。resolveSecurePath 现将 `skills/` 开头的相对路径追加应用自带技能目录候选（置于末尾兜底，项目内真实存在同名路径时仍按原路径优先命中）

### 14.31 开发信息配置（应用 2.11.3）

应用安装到新环境后，CMSPRO.md 规则内「当前开发信息」段（站点地址/账号）为打包时的开发机信息，AI 对话无法按实际环境访问站点。2.11.3 起提供配置闭环：

- **数据层**：新增 `app_cmspro_aidev_dev_settings` 单行表（site_url/admin_account/frontend_account/skipped），DevSetting 模型 `fetch()` 返回唯一配置行（不存在时空实例不落库）、`isConfigured()` 以站点地址非空判定
- **API**：`GET /dev-settings`（首次使用检测与表单回显）、`POST /dev-settings`（保存 + 重写规则，site_url 必填 url 格式验证）、`POST /dev-settings/skip`（跳过引导不再自动弹窗，保存配置时自动清除）
- **规则重写**：保存时以应用包内 `Rules/CMSPRO.md` 文件为模板真源（避免对已替换内容叠加替换，文件缺失回落 rules 表 content），正则匹配「当前开发信息」段（兼容 CRLF/LF 行尾）整段重写 rules 表 content，空账号显示「未配置」；幂等可多次保存
- **前端**：对话页初始化时 `checkDevInfo` 检测未配置且未跳过则弹窗引导填写（访问地址/后台账号/前端账号，可直接保存或跳过）；管理页新增「开发信息」Tab（表单回显 + 保存即更新规则 + 配置状态提示）
- **测试**：DevSettingApiTest 7 用例（未配置状态/保存重写规则段/幂等/空账号占位/跳过标记/保存清除跳过/单行约束）

### 14.32 文件树双击预览与编辑（应用 2.11.4）

文件树右侧面板此前仅提供「引用」「编辑」操作按钮，图片/音视频资源无法直接查看。2.11.4 起支持按文件类型双击直达查看：

- **后端（FileApiController）**：新增 `GET /file-content` 接口——校验 project_id + path 后经 `resolveSecurePath` 安全解析，返回原生二进制响应（按扩展名推断 MIME：图片 png/jpg/gif/svg/webp/ico/bmp、视频 mp4/webm/mov/m4v/avi、音频 mp3/wav/flac/aac/m4a/ogg/oga），供 `<img>/<video>/<audio>` 直接引用；预览体积上限 50MB（超限返回 400，避免超大媒体一次性读入内存）；应用目录文件位于 `app/Apps/` 下不可直接 URL 访问，此接口为唯一预览通道
- **前端（index.blade.php）**：
  - 文件树文件项绑定双击事件——`getFileViewType` 按扩展名判定 image/media/text 三类：图片与音视频调用新增 `previewFileAsset` 弹窗预览（图片 object-fit 居中、视频黑底 controls 自动播放、音频紧凑弹窗居中播放条，标题带类型图标，可点击遮罩关闭）；其余文件（json/md/php/txt/js/css 等）双击直接调起既有 Ace 编辑器 `editFile`
  - 文件图标增强——`getFileIcon` 补充 webp/ico/bmp（图片）与视频（fa-file-video-o）、音频（fa-file-audio-o）图标映射（FA 4.7 兼容）
- **测试**：FileContentApiTest 5 用例（文本读取内容一致/图片二进制 + Content-Type/路径穿越拦截/文件不存在/参数校验），CmsproAidev 相关回归 33+ 用例全绿

### 14.33 联网搜索·内置免Key搜索引擎与逐源连通性测试（应用 2.12.1）

此前联网搜索必须配置 Tavily API Key 或自建 SearXNG 实例，无 Key 环境（含新装站点）完全不可用；且「测试搜索」只返回一个笼统的成功/失败，无法判断是哪个源不通。2.12.1 起搜索源分为两类且**可同时启用**：

**① 内置免Key搜索引擎（bing / gnews / wiki / hackernews）**

- **注册表驱动**：四个引擎的端点、响应类型、请求头、词条地址前缀与境外提示全部集中在 `Config/aidev.php` 的 `builtin_search_engines`（Wikipedia 走 `action=query&list=search&srsearch=...&variant=zh-cn&format=json` 搜索 API，Hacker News 走 `hn.algolia.com/api/v1/search`），调整端点无需改代码；`SearchSetting::DEFAULT_BUILTIN_ENGINES` 为唯一白名单，注册表多余项与库内未知标识均被过滤，保证解析器永不缺失
- **并发抓取**：`searchBuiltinEngines()` 以 `Http::pool` 并发请求所有已勾选引擎（连接超时 5 秒 / 读取超时 15 秒——含境外源，快速失败避免拖慢对话响应；统一 UA `CmsproAidev-WebSearch/1.0`，维基百科等要求显式声明调用方标识）
- **三类解析器**：`parseRssResponse`（Bing / Google 新闻的 `channel/item`，`pubDate` 统一转 `Y-m-d H:i:s`）、`parseWikiResponse`（`query/search`，词条地址由 `link_prefix` + 标题空格转下划线后 `rawurlencode` 拼出，解决 API 只返标题不返地址的问题）、`parseHackerNewsResponse`（`hits`，`url` 为 null 的 Ask/Show HN 条目回退 `news.ycombinator.com/item?id={objectID}` 讨论页，热度与正文摘要拼为 content）
- **配额均分**：`splitQuota()` 把总条数在各源间均分，余数分配给靠前的源（provider 排最前优先获得），各源内部再截断，合并后总条数严格不超过 `max_results`
- **失败隔离**：单源 HTTP 失败 / 网络异常 / 解析不出结果均**静默跳过**不阻断其他源；全部源失败才返回 `success=false`，错误信息为各源原因以 `；` 拼接；跨源按 URL 去重（保留先出现的源）
- **正文兜底**：结果正文统一经 `cleanText()` 清洗（HTML 实体还原 → 去标签 → 压缩空白，清除维基百科 `<span class="searchmatch">` 高亮标记），清洗后为空时按注册表 `note`（如 Google 新闻「链接为跳转地址」）或「（无摘要）」兜底，保证 content 永不为空串（否则 tool 消息语义丢失）

**② 数据层与配置**

- `search_settings` 表新增 `builtin_engines`（text，JSON 数组，默认四个全勾）——**不改 provider 单值语义**，两者并行；`Install::upgradeSearchSettingsColumns()` 为旧环境幂等补列，已存在的配置行补列后同样默认全勾
- `SearchSetting::getBuiltinEngines()` 读取时按白名单过滤并按注册表顺序输出（保证与配额分配顺序一致），`setBuiltinEnginesList()` 统一 JSON 编码写入
- `isSearchConfigured()` 判定放宽为「provider 就绪 **或** 已勾选至少一个内置引擎」；`isProviderSelected()`（provider 非空即进分支，保留具体错误文案）与 `isProviderReady()`（严格就绪判定）职责分离，避免 provider 半配置时错误信息被吞
- 保存接口新增 `builtin_engines` 校验（数组、元素限白名单、上限 10），前端以 JSON 字符串提交后由控制器解码合并

**③ 连通性测试逐源展示实际效果**

- `WebSearchService::searchWeb()` 返回值新增 `sources` 键（每项 `{source, count, error}`），记录各源实际抓到几条、为何失败
- `SearchSettingApiController::test()` 结果条数上限由固定 3 条改为 `MAX_RESULTS_LIMIT`（10 条，多源场景下 3 条不足以覆盖每个源），**失败分支同样回传 `sources`**（全部源不通时前端仍能逐源显示原因）
- **错误文案透出上游真因**：此前失败只显示「中文维基百科：返回异常（HTTP 403）」，无法区分上游限流、鉴权失败还是本站配置错误；现在由 `buildFailureMessage()` / `extractUpstreamReason()` 把上游给出的可读原因拼在状态码之后，例如「wiki 返回异常（HTTP 403）：403, Too Many Reqs (1862a4b)」，运维据此可直接判断是上游限流而无需登录服务器抓包
- 前端（search.blade.php）：测试结果顶部新增 `#testSourceSummary` 汇总区，`renderSourceSummary()` 按源渲染标签（`.test-source-tag.ok` 绿色显示「{源} N 条」/ `.fail` 红色显示失败原因，`sourceLabel()` 取注册表显示名）；结果列表每项新增 `.result-source` 来源标签，一眼区分哪条来自哪个源

**④ 生产部署提示**：gnews / wiki / hackernews 为境外服务，开发机可达不代表生产机可达，上线前须在生产环境用连通性测试逐源验证，不可用的源取消勾选即可（不影响其他源）。

> **已实测的已知限制（2026-11-11，出口 IP 47.80.66.231 / 阿里云国际机房）**：bing、gnews、hackernews 均返回 200 可正常使用；**zh.wikipedia.org 返回 403**，错误页原文为 `Error: 403, Too Many Reqs (1862a4b)`。原因是 Wikimedia 对数据中心 IP 段实施严格限流，云厂商共享 IP 上其他租户的爬虫流量会把整个 IP 段拖入限流名单，因此该出口 IP 的所有请求一律 403。**与 User-Agent 无关**（实测换完整 Chrome UA 同样 403），也与本应用代码无关（请求 URL 与参数均正确）。浏览器直接访问正常，是因为浏览器走了本机 PAC 代理（`AutoConfigURL = http://127.0.0.1:10811/pac`）换了出口 IP，而 PHP/Guzzle 不读系统 PAC 代理、直连服务器公网 IP。处理方式：在搜索设置页取消勾选「中文维基百科」，或改用住宅/白名单出口 IP、或为境外源配置代理（当前未实现）。

**⑤ 已知取舍**：本框架 `Illuminate\Http\Client\PendingRequest::pool()` 为阻塞实现（无 async 变体），provider 与内置引擎之间无法真并发，仍为顺序执行；内置引擎之间为 `Http::pool` 真并发。

**测试**：WebSearchTest 新增 19 用例（多源合并与来源标注 / 配额均分与余数分配 / 单源失败静默跳过并记录原因 / 全部失败分号拼接 / 跨源 URL 去重 / wiki 地址拼接与高亮标签清洗 / HN 无外链回退讨论页 / RSS pubDate 转 Y-m-d H:i:s / 正文非空兜底 / provider 与内置源并行 / 白名单过滤 / 旧表补列后默认全勾 / 勾选清单读写往返与非法标识拦截 / 测试 API 逐源状态 / 搜索设置页 UI 断言 / Wikimedia 限流页透出真因 / MediaWiki `error.info` 优先于 `message` / HTML `<title>` 兜底 / 提取不到原因时只保留状态码），套件 47 用例 183 断言全绿；CmsproAidev 全量回归 444 通过 / 1 跳过。测试辅助方法 `setSearchConfig()` 增加第 4 参显式控制内置引擎，默认关闭以防用例发起真实外网请求。
***

### 14.34 联网搜索·接入百度搜索（百度智能云千帆 AI 搜索）（应用 2.13.0）

**背景**：Tavily 为境外服务（免费额度每月 1000 次），SearXNG 需自建实例，内置免Key引擎中 gnews / wiki / hackernews 同样受出口 IP 限制（见 14.33 已知限制）。百度搜索（百度智能云千帆 AI 搜索）为**国内可直连**的官方搜索 API，免费额度每月 1500 次、**按天发放**（约 50 次/天），作为第三个 provider 接入可显著降低生产环境的搜索可用性风险。

**零数据库变更**：百度搜索与 Tavily 同为「API Key 鉴权 + 可选默认地址」形态，完全复用 `search_settings` 表既有列（`provider` / `api_key` / `api_base` / `is_multi_key` / `multi_keys`），`Install.php`、`Config/aidev.php`、`Models/SearchSetting.php` 均无需改动，旧环境升级无需补列。

**① 服务层（WebSearchService）**

- 常量：`SEARCH_PROVIDERS` 增加 `baidu`；新增 `DEFAULT_API_BASE`（`tavily` / `baidu` 各自的默认地址，SearXNG 为自建实例无默认值故不入表），`searchWithTavily()` / `searchWithBaidu()` 统一从此常量取默认地址
- `searchWithBaidu()`：`POST {api_base}/web_search`，`Http::withToken()` Bearer 认证，超时 30 秒（与 provider 统一）
- 请求体（严格按官方文档，接口文档 https://cloud.baidu.com/doc/qianfan-api/s/Wmbq4z7e5 ）：`messages`（单轮 `[{role:user, content:query}]`，百度不支持多轮上下文）、`search_source=baidu_search_v2`、`edition=standard`、`resource_type_filter=[{type:web, top_k:maxResults}]`（只取网页模态，`top_k` 即配额条数）
- `parseBaiduReferences()`：响应取 `references[]`，映射为统一结构 `{title, url, content}`——`url` 为空的条目直接丢弃，`content` 缺失时回退 `snippet`，正文统一过 `cleanText()`，条数截断到 `maxResults`

**② 两个百度特有的响应陷阱（`baiduRequest()` 内归一）**

| 陷阱 | 现象 | 处理 |
| ---- | ---- | ---- |
| 服务错误码走 HTTP 200 | `InternalError` / `InvalidArgument` 等业务错误以 **HTTP 200 + `code`** 返回，只看状态码会误判为成功 | 失败判定统一为 `$status !== 200 \|\| $code !== ''`；文案组装时 HTTP 200 分支不提状态码，避免「返回异常（HTTP 200）」误导运维 |
| 鉴权失败也可能是 HTTP 200 | API Key 无效时可能返回 HTTP 200 + `code: 216003` + `Authentication error` | 归一为 `status = 401`，从而**复用多Key模式的密钥失效自动切换逻辑**（不记账、切下一个密钥重试） |

**③ 按天额度策略：不做本地计数，透出上游真因**

百度免费额度为「每月 1500 次、**按天发放**」，与本地多Key机制的 `max_uses` / `used_count` **累计计数语义不符**（本地计数无法感知每日零点重置，会出现「上游仍有额度而本地已判用尽」的误拦截）。故**不做任何本地额度计数与拦截**，额度/限流/欠费一律透出上游网关返回的 `code`，并由 `BAIDU_ERROR_HINTS` 常量映射为可操作的中文提示：

| 上游 code | 中文提示 |
| ---- | ---- |
| `QUOTA_USER_DAILY_FREE` | 当日免费额度已用尽（每月 1500 次按天发放），可次日再试或在百度智能云开通按量后付费 |
| `RATE_LIMIT_SEARCH_QPS` | 请求过于频繁触发 QPS 限流，请稍后重试 |
| `BILLING_INSUFFICIENT_BALANCE` | 百度智能云账户余额不足，请前往控制台充值 |

`baiduFailureMessage()` 的文案优先级：命中上表 → 直接给中文提示；否则透出上游 `code：message`；`code` 为空（网关返回 HTML 或非标准 JSON）→ 回退 14.33 的 `extractUpstreamReason()` 通用解析。

> **扩容方式**：额度按天发放意味着单个密钥约 50 次/天。需要更大吞吐时在搜索设置页开启**多Key模式**配置多个百度账号密钥即可轮换扩容——多Key的密钥切换逻辑对百度天然生效（认证失败归一为 401 后自动切换）。

**④ 重复逻辑抽取（多Key / 单Key 执行器）**

接入百度后，「多Key选密钥 → 逐密钥请求 → 401/403 切换 → 成功记账」与「单Key缺密钥校验 → 请求 → 认证失败提示」两段逻辑将在 Tavily 与百度之间完全重复，故抽取为两个公共执行器：

- `runWithMultiKey($config, $query, $label, $request)`：候选序列按「`pickMultiKey()` 选出的第一个未用完的密钥排最前、其余非空密钥作为补位」构建；网络异常（回调返回 `null`）与密钥无关直接返回；认证失败不记账并切换下一密钥；成功响应经 `recordMultiKeyUsage()` 记账后返回
- `runWithSingleKey($config, $query, $label, $request)`：密钥缺失、网络异常、401/403 三种情况各给明确文案
- 单次请求逻辑以箭头函数闭包捕获 `$base` / `$query` / `$maxResults` 传入，两个执行器签名固定 4 参（符合「函数参数不超过 4 个」规范）；`searchWithTavily()` 由 62 行压缩到 9 行，且**两种模式原有的文案差异完整保留**（多Key 网络异常为「搜索请求失败：网络异常」，单Key 为「搜索请求失败」），零文案回归

**⑤ 控制器（SearchSettingApiController）**

- `provider` 校验白名单：`in:,tavily,searxng` → `in:,tavily,searxng,baidu`
- Key 必填校验由 `if ($provider === 'tavily')` 改为 `in_array($provider, ['tavily', 'baidu'], true)`，错误文案按 provider 取显示名（「百度搜索 必须填写 API Key」）
- `settings()` / `test()` / `isProviderReady()` **无需改动**：百度与 Tavily 的就绪判定路径（有 Key 即就绪）完全一致

**⑥ 视图（search.blade.php）**

- provider 下拉新增「百度搜索（百度智能云 AI 搜索，免费额度每月 1500 次、按天发放）」
- **CSS 类名语义修正**：`.tavily-only` → `.apikey-only`（该类原本表示「Tavily 专属字段」，支持百度后语义失真），控制 API Key 行与密钥列表行的显隐；全应用已无 `tavily-only` / `isTavily` 残留
- JS 新增两个注册表驱动字段联动：`KEY_PROVIDERS`（以 API Key 鉴权的 provider => 显示名，SearXNG 只需实例地址故不在列）与 `KEY_PLACEHOLDERS`（各 provider 的密钥示例格式，`tvly-xxx` / `bce-v3/ALTAK-xxx/xxx`，避免用户填错），`applyProviderMode()` / `applyMultiKeyMode()` / 提交校验 / `sourceLabel()` 四处统一改为查表判定
- 文案：API Key 与 API 地址的 tips 补充百度控制台申请入口与默认地址；多Key tips 补充「百度搜索免费额度按天发放，可配置多个账号密钥轮换扩容」

**测试**：WebSearchTest 新增 7 用例（请求体与端点断言 / 无 url 条目丢弃与条数截断 / 按天额度用尽中文提示与逐源状态 / HTTP 200 服务错误码判失败且不误报状态码 / HTTP 200 鉴权错误触发多Key切换且不记账 / 缺 Key 不发请求 / 保存接口拒绝无 Key 的百度配置），套件 **54 用例 216 断言**全绿；CmsproAidev 全量回归 **451 通过 / 1 跳过**（零回归）。测试辅助方法 `setMultiKeyConfig()` 增加第 3 参 `$provider`（默认 `tavily`，不影响既有用例）。

***

### 14.35 刷新模型·上游有效性在线比对与失效标记（应用 2.14.0）

> **⚠ 已废弃（应用 2.20.0）**：Kilo / Zen 免费渠道与「刷新模型」整套机制已整体移除，本节仅作历史记录保留。模型改由「AI基座」统一提供，读取列表时自动同步，页面提供「AI 基座设置」入口，详见 4.4 与 7.2。

**背景**：「刷新模型」原为「数据库 vs `ModelService::builtinModels()` 硬编码清单」的差异化同步，全程不联网。因此上游（Kilo / Zen）实际下线或过期删除的模型，只要仍在硬编码清单中就会被反复补回，列表永远不会反映真实可用性——用户点击刷新后看不到任何变化。

**方案**：清单同步之后追加一步「上游有效性在线比对」，把库内内置模型与上游真实 `/models` 清单比对，已下线的标记失效。记录保留不物理删除（内置模型本就禁止删除，且保留后上游恢复时可自动回到有效状态）。

**① 数据库（`app_cmspro_aidev_models` 新增 2 列）**

| 字段 | 类型 | 说明 |
| ---- | ---- | ---- |
| is_valid | unsigned tinyint | 上游是否有效：1-有效 0-已失效，默认 1 |
| last_check_time | timestamp NULL | 最近一次上游有效性校验时间 |

`Install::createModelsTable()`（新装建表）与 `Install::upgradeModelsColumns()`（存量库幂等补列）双路径同步，沿用本应用既有的 Schema Builder 升级约定（无独立 `.sql` 脚本），可重复执行。回滚：`ALTER TABLE app_cmspro_aidev_models DROP COLUMN is_valid, DROP COLUMN last_check_time;`（两列纯增量，删除不影响既有功能）。

**② 模型层（`Models/ModelConfig.php`）**

- `$fillable` / `$casts` 补两字段，`last_check_time` 显式 `datetime:Y-m-d H:i:s`，符合全局日期格式硬性规范
- 新增 `isValidUpstream(): bool`——`is_valid` 为 NULL（从未校验）时视为有效，避免存量数据被误判

**③ 服务层（`Services/ModelService.php`）**

- `checkBuiltinValidity(): array`：库内 `is_builtin=1` 记录按 `api_base` 分组（Kilo / Zen 各一组），逐组拉取上游清单后比对，返回 `checked`（上游是否全部可达）/ `invalid`（本次标记失效数）/ `restored`（本次恢复有效数）/ `failed`（不可达的上游地址）
- `fetchUpstreamModelIds(string $apiBase): ?array`：`Http::timeout(8)->withoutVerifying()->get('{api_base}/models')` 后解析 `data[].id`；内置渠道支持匿名访问故无需密钥。**返回 `null` 表示上游不可用**，三种情形：请求异常（记 warning 日志）、非 2xx、`data` 缺失或**为空数组**（空清单视为上游异常响应，避免一次故障把 20 个内置模型全部误标失效）
- `applyValidity()`：仅在状态真正变化时写 `is_valid`，并用查询构造器批量更新 `last_check_time`——**不触碰 `update_time`**，避免每次刷新让全部内置模型的更新时间漂移
- `formatModel()` 输出 `is_valid`，供列表渲染标签

**降级原则（关键）**：上游不可达时**绝不修改有效性状态**，保持原值并在 `failed` 中回报，前端提示「上游校验失败，本次仅按内置清单同步」。宁可漏标，不可误标。

**④ 控制器（`Controllers/Admin/Api/ModelApiController.php`）**

`syncBuiltin()` 拆为两步：清单同步失败仍返回 500 中文错误；有效性比对单独包裹 try/catch（私有 `checkBuiltinValidity()` 降级方法），比对异常时返回 `checked=false` 而不影响已经成功的清单同步结果，统计字段经 `array_merge` 一并回传。

**⑤ 视图（`Views/Admin/models.blade.php`）**

- 新增 `.model-invalid-tag`（红底红字 `#fff1f0` / `#ff4d4f` / `#ffccc7`，尺寸规格与既有 `.model-default-tag` 一致），仅对 `is_builtin === 1 && is_valid === 0` 的行渲染，位于名称列「默认」标签之后
- 刷新提示追加「失效 N」「恢复 N」，`checked === false` 时追加降级说明并改用警告图标（`icon: 0`）、延长展示时长
- 渠道说明 tips 补充失效标记行为说明

**边界**：本次只做「标记与展示」，不阻断对话继续选用失效模型（实际调用由上游返回错误并提示），如需自动跳过失效模型可后续迭代。

**测试**：新增 `Tests/Feature/ModelValidityCheckTest.php` 7 用例（上游下线标记失效 / 上游恢复 / 5xx 不误标且不写校验时间 / 网络异常不误标 / 空清单视为不可用 / 刷新接口返回有效性统计 / 列表输出 `is_valid`），**7 通过 27 断言**；CmsproAidev 全量回归 **458 通过 / 1 跳过**（零回归）。`AidevModelApiTest` 自建表补两列以与生产结构一致。

***

### 14.36 受控提交·git_commit 工具（应用 2.15.0）

**背景**：AI 对话修改文件后无法落地 git 提交——`run_command` 白名单仅含 Artisan 命令（无 git），`GitService` 只有 status/checkout/createBranch 三个能力（v2.11.0 Git 工作树隔离），提交动作只能留人工；每日自动提交脚本（apps-auto-commit）是防丢失兜底，不符合「完成即提交、按需求原子提交」规范。本次补齐最后一块拼图：AI 可在对话内发起受控提交，人工批准后落地。

**① 服务层（`Services/GitService.php`）**

- 新增 `commit(int $projectId, array $paths, string $message)`：解析项目仓库根后委托 `commitInRepo()`；新增 `commitInRepo(string $root, array $paths, string $message)` 为可测核心（测试经反射直指定仓库根，免造 Project 记录）
- **路径安全**：清单去重去空后逐个校验——归一化分隔符、拒绝 `..` 穿越/绝对路径/盘符、文件必须已存在（`is_file`，文件由 file_write/edit_file 产出）；逐文件 `git add -- <path>`（`--` 分隔符防选项注入），**杜绝 `git add -A` / `git add .`**；上限 50 个防误操作批量带入
- **提交信息强制规范**：`type(scope): subject` 正则校验（类型白名单 feat/fix/docs/style/refactor/perf/test/chore/revert，scope 允许小写字母/数字/._-,/ 多 scope 逗号分隔），非规范格式一律拒绝并回显示例；长度 ≤200
- **仅 commit 不 push**：push 须经用户确认（CMSPRO 红线），不纳入工具能力面
- 成功返回 `commit`（短哈希）/`branch`（当前分支）/`files`（文件数）；错误统一 `message` 中文文案（ToolService 包装层转换为工具规范的 `error` 字段）

**② 工具集成（`Services/ToolService.php` + `Services/Tools/ToolDefinitionProvider.php`）**

- 构造注入 `GitService`（可选参数保持零参兼容，测试可注入替身）；`executeTool()` match 新增 `git_commit` 分支（私有 `executeGitCommit()`：入参校验 → GitService → 错误转换）
- 工具定义（第 19 个内置工具）：`paths`（必填数组）+ `message`（必填），描述内嵌 CMSPRO 提交规范与「需求/修复完成且测试通过后应立即提交保持原子性」指引
- **不在 `projectFreeTools`**：git_commit 依赖项目应用目录仓库上下文，走 `GitService::resolveRepoRoot()`（项目 app_id → app/Apps/{目录}）解析

**③ 审批安全种子（`Install.php`）**

`seedToolApprovalDefaults()` 扩展：`git_commit` 无记录时一律种入 `enabled=1 + approval_mode=confirm`（新增工具用户必然尚无偏好，新装与升级环境均默认人工审批；已在工具设置页可调）。会话级「自动通过」模式（SESSION_APPROVAL_AUTO）仍按既有语义跳过审批。run_command 既有升级套用逻辑不变。

**④ 前端（`Views/Admin/_partials/_js_tool.blade.php` + `models.blade.php`）**

- `toolMeta` 新增 `git_commit`（fa-code-fork 图标，Git 工作树同族视觉）；`formatToolArgsDesc` 新增分支——「Git 提交 N 个文件：{message}」
- 模型管理页 `toolNameLabels` 补中文短名「Git 提交」（工具设置卡片标题展示）

**⑤ 使用方式**：对话内说「提交本次改动」——AI 列出本次改动文件 → 调 `git_commit(paths, message)`（confirm 模式下弹审批卡片）→ 批准后落地 → 工具卡片展示提交哈希与分支；配合 v2.11.0 分支隔离（新建分支 → AI 在新分支开发提交 → 人工合并验收）形成完整工作流闭环。

**边界**：不提供 push / pull / merge；不自动暂存未列出的文件（untracked 新文件须显式列出，确保 AI 对提交内容有明确认知）；提交信息格式校验不强制 subject 为中文（由工具描述引导，正则仅校验结构）。

**测试**：新增 `Tests/Feature/GitCommitToolTest.php` 16 用例（空清单/路径穿越/绝对路径/超上限/不存在文件/无类型前缀/非法类型/超长信息拒绝、修改/新增/多文件真实提交、无变更失败、非仓库拒绝、ToolService 分发错误转换与成功透传、confirm 审批种子），**16 通过 117 断言**；`ToolDefinitionProviderTest` 工具计数 18 → 19；GitCommitToolTest + ToolDefinitionProviderTest + ToolApprovalTest 三套件 **47 通过 276 断言**全绿。

***

### 14.37 MCP 菜单合并·「MCP功能」单页双 Tab（应用 2.15.1）

**背景**：「MCP 服务器」（对接外部 MCP，客户端）与「MCP 服务」（对外开放工具，服务端）是同一 MCP 体系的两面，拆成两个菜单割裂了心智模型——用户配置服务端凭据后要跳去另一个菜单体验对接。本次合并为单一「MCP功能」菜单，用 Tab 区分。

**① manifest（`manifest.json`）**

- 「MCP 服务器」菜单项改名「MCP功能」（path `/admin/cmspro/aidev/mcp`、code `admin_cmspro_aidev_mcp` 保留，order 4）；移除「MCP 服务」菜单项（code `admin_cmspro_aidev_mcp_service`）
- **升级自动清理**：框架 `AppInstallerService::syncMenusByTerminal()` 升级时执行 `pruneMenusByCode()` 清理 manifest 中不存在的菜单项——已装环境升级到 2.15.1 后旧「MCP 服务」菜单自动删除，应用侧无需清理代码

**② 视图（`Views/Admin/mcp.blade.php` 重写，`mcp-service.blade.php` 删除）**

- 单页双 Tab 结构（顶层 `.maintab-btns/.maintab-panel`）：
  - **Tab 1「提供 MCP 服务」**（fa-share-alt）：原 mcp-service 页全部内容（内层保留「接入与体验 / 安全授权」二级 Tab）
  - **Tab 2「对接 MCP 服务」**（fa-plug）：原 mcp 页全部内容（服务器配置 / 工具预览 / 本地服务无缝接入横幅）
- **默认激活 Tab 1（提供）**；支持 `?tab=provide|connect` URL 参数直达（旧「对接」入口 `/mcp` 可带 `?tab=connect`）
- **JS 冲突防护**：两个页面 JS 均为独立 `layui.use` 闭包（标识符不冲突），原样保留三个闭包（顶层 Tab 切换 + 提供侧 + 对接侧）；提供侧内层 Tab 事件选择器收窄为 `#maintab-provide .tab-btn`，顶层 Tab 用独立 `maintab-btn` 类名，杜绝 `.tab-btn` 全局绑定劫持
- **CSS 并集**：两页样式同名同义直接合并（mcp-table/tag/tool-chip 等），差异类（ls-banner、tab-btns、audit-table、tag-high/mid/low、endpoint-line）全部保留；新增顶层 Tab 样式
- `$.ajaxSetup` 双调用：headers 一致（CSRF），对接侧附加 401 登录过期处理——合并后统一生效，无副作用

**③ 控制器与路由（`Controllers/Admin/AidevController.php` + `Routes/admin.php`）**

- `mcpService()` 改为 301 语义重定向到 `/admin/cmspro/aidev/mcp?tab=provide`（旧菜单/收藏链接兼容）；`GET /mcp-service` 路由保留
- 服务端/客户端全部 API 路由（`/mcp-servers/*`、`/mcp-service/*`）**不变**，两个前端闭包的 API 常量无需调整

**测试**：MCP 相关 6 套件（McpServerApiTest / McpServiceServerTest / McpServerTest / McpClientServiceTest / McpToolIntegrationTest / InstallSeedTest）**80 通过 277 断言**全绿（API 端点零改动零回归）；manifest JSON 结构校验通过；视图文件 UTF-8 无 BOM。

***

## 十五、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.16.0 | 2026-12-08 | 移除免费内置模型体系，AI 能力直连「AI基座」（应用 2.20.0）：①**彻底移除 Kilo / Zen 免费渠道**——`ModelConfig` 删除 `CHANNELS`/`channelLimits()`/`isBuiltin()`/`isValidUpstream()` 与 `is_builtin`/`channel`/`is_valid`/`last_check_time` 字段，`ModelService` 删除 `builtinModels()`/`syncBuiltinModels()`/`checkBuiltinValidity()`/`ensureBuiltinModels()`/`fetchUpstreamModelIds()`，删除 `Models/ModelUsage.php` 与渠道用量表 `app_cmspro_aidev_model_usages`，`ModelRetryHandler`/`AidevService` 不再按渠道记账，路由 `POST /models/sync-builtin` 下线；`Install::seedModels()` 不再种 20 条免费模型，升级时 `purgeLegacyFreeModels()`（按 `is_builtin=1` 与两渠道 `api_base` 兜底）清理历史记录并 `dropLegacyUsageTable()` 删表。②**接入 AI 基座**：`app_cmspro_aidev_models` 新增 `source`（local/aibase，默认 local）与 `base_model_id`（默认 0），新增 `Support/BaseAiBridge`（`installed()`/`available()`/`reason()`/`status()`/`catalog()`/`findModel()`/`chat()`/`tools()`/`stream()`，统一以 `consumer='cmspro.aidev'` 归因），基座来源记录只保存选用关系（provider 显示 aibase、无密钥无地址），仅可启停/设默认/移除；`ModelService::syncBaseModels()` 按基座语言模型清单差异化同步（added/updated/removed，首个新增自动设默认并保留管理员启停状态），`syncBaseModels()` 与 `baseCatalog()` 经桥接层 `status()` 读取基座状态。③**调用链改走门面**：`AidevService::chat()` 走 `Ai::for('cmspro.aidev')->tools()` 一次性完成工具循环（executor 回调本应用 `ToolService::executeTool`，保留 tool_calls_log），`chatLite()` 复用 `chat()`，`testConnection()` 对基座模型发一次极短 ping 验证整链，流式 `processBaseStreamRound()` 用 **PHP Fiber** 把基座回调式 `stream(onDelta)` 转为生成器式逐块 `yield`（真正边读边发，非整轮收集），`AiException` 经 `formatErrorMessage()` 归一为友好文案并保留 `exception` 字段供 Auto Mode 换模判定，`isModelUnavailableError()` 扩展识别 rate_limit/timeout/network/upstream 与 429/402/503。④**API 与界面**：新增 `GET /models/base-catalog`（返回 `installed`/`available`/`reason`/`models`）；不提供手动同步接口（`POST /models/sync-base` 已移除），改由 `ModelService::ensureBaseModels()` 在读取 `GET /models`、`GET /models/all` 时自动同步基座语言模型（60 秒节流，基座不可用静默跳过），对话页因此无需同步即可直接选择基座模型；`update` 对 aibase 记录仅允许改 `status`；`models.blade.php` 重写——删除免费汇总行、渠道用量模板、失效标签、渠道说明与「刷新模型」，新增顶部 `#baseTips` 基座状态条、分组计数条（自建模型 N / AI 基座模型（N），未安装基座时在计数右侧显示「未安装“AI基座”应用」）与「AI 基座设置」按钮（已安装打开基座 `/admin/cmspro/aibase/defaults` 设置基座默认模型，未安装提示先安装），表格按来源分列（AI基座 / 由 AI 基座管理），按钮改为「新建自建模型」；对话页模型下拉 `_js_model.blade.php` 改按 `source` 分组（「自建模型」平铺 + 「AI 基座模型」组默认收起，Auto Mode 位于组内首位，`toggleBuiltinGroup` 更名 `toggleBaseGroup`）。⑤**测试**：新增 `BaseAiBridgeCallTest`（Fiber 实时转发/错误归一/基座工具循环/chatLite）4 用例，重写 `AidevModelApiTest` 16 用例与 `InstallSeedTest` 5 用例（新装 0 模型、无 `is_builtin`/`channel` 列、无用量表、历史免费记录清理）。⑥**旧库结构收口**：新增 `Install::dropLegacyModelColumns()`，在历史记录清理后删除 `is_builtin`/`channel`/`is_valid`/`last_check_time` 四个遗留列（幂等，须在 `purgeLegacyFreeModels()` 之后执行以免影响清理判断），升级后表结构与新建环境完全一致；自建模型（`source=local`、`api_base` 非免费渠道）不受清理影响；InstallSeedTest 新增「旧表升级删列并保留自建模型」用例。全量 **462 通过 / 1 跳过** |
| 1.15.2 | 2026-11-24 | 「规则技能」菜单独立（应用 2.15.2）：规则与技能管理页（`/admin/cmspro/aidev/manage`，含规则/技能/智能体/指令模板/记忆库/开发信息六 Tab）原只能从对话页全屏弹窗进入，现新增侧边菜单项「规则技能」（order 4，`admin_cmspro_aidev_manage`），MCP功能顺延 order 5；对话页 `openManagePanel()` 弹窗入口保留（页面无 window.parent 依赖，弹窗与菜单两种入口并存）；manifest 版本 2.15.2 |
| 1.15.1 | 2026-11-24 | MCP 菜单合并·「MCP功能」单页双 Tab（应用 2.15.1，详见 14.37）：「MCP 服务器」（对接外部 MCP，客户端）与「MCP 服务」（对外开放工具，服务端）合并为单一「MCP功能」菜单——manifest 移除旧菜单项（框架升级 pruneMenusByCode 自动清理已装环境的旧菜单）；mcp.blade.php 重写为单页双 Tab（Tab 1 提供 MCP 服务 / Tab 2 对接 MCP 服务，默认提供侧，`?tab=provide|connect` 直达），mcp-service.blade.php 删除；两页 JS 均为独立 layui.use 闭包无标识符冲突、原样保留，内层 Tab 选择器收窄 `#maintab-provide .tab-btn` 防顶层 Tab 被旧全局绑定劫持，CSS 取并集；`mcpService()` 重定向 `/mcp?tab=provide` 兼容旧链接，`GET /mcp-service` 路由保留，两侧 API 路由零改动；MCP 相关 6 套件 80 通过 277 断言全绿 |
| 1.15.0 | 2026-11-24 | 受控提交·git_commit 工具（应用 2.15.0，详见 14.36）：AI 对话修改文件后无法落地 git 提交（run_command 白名单无 git、GitService 仅有 status/checkout/createBranch），本次补齐对话工作流最后一块拼图——`GitService::commit()`/`commitInRepo()` 受控提交：逐文件 `git add -- <path>`（**杜绝 git add -A/.**，路径拒绝 `..` 穿越/绝对路径/盘符且文件必须已存在，上限 50 个）、提交信息强制 `type(scope): subject` 正则校验（类型白名单 9 种 + scope 字符集）、**仅 commit 不 push**（push 属用户确认红线，不纳入工具面）；`ToolService` 注入 GitService 并新增 git_commit 分发（错误统一转工具规范 error 字段），第 19 个内置工具定义 paths+message 必填；`Install::seedToolApprovalDefaults()` 扩展——git_commit 无记录时种入 confirm（新装与升级环境默认人工审批，可在工具设置页调整，会话自动通过模式仍按既有语义跳过）；前端 toolMeta/formatToolArgsDesc/toolNameLabels 三处补 Git 提交展示；新增 GitCommitToolTest 16 用例 117 断言（含临时真实 Git 仓库的修改/新增/多文件提交），三套件 47 通过 276 断言全绿 |
| 1.14.0 | 2026-11-11 | 刷新模型·上游有效性在线比对与失效标记（详见 14.35）：原「刷新模型」只做「数据库 vs `builtinModels()` 硬编码清单」的差异化同步、全程不联网，上游已下线/过期删除的模型只要还在清单中就会被反复补回，导致用户点击刷新后列表毫无变化；现于清单同步后追加在线比对——`ModelService::checkBuiltinValidity()` 把库内 `is_builtin=1` 记录按 `api_base` 分组，逐组 `Http::timeout(8)` 拉取上游 `/models` 解析 `data[].id`，上游缺失的置 `is_valid=0`（**保留记录不物理删除**）、重新出现的恢复 `is_valid=1`，返回 `checked`/`invalid`/`restored`/`failed` 统计；`app_cmspro_aidev_models` 新增 `is_valid`（默认 1）与 `last_check_time` 两列，`Install::createModelsTable()` 与 `upgradeModelsColumns()` 双路径幂等；`ModelConfig` 补 `$fillable`/`$casts`（`datetime:Y-m-d H:i:s`）并新增 `isValidUpstream()`（NULL 视为有效，存量数据不误判）；**降级优先于准确性**——请求异常、非 2xx、`data` 缺失或空数组一律返回 `null` 表示上游不可用并跳过该组比对，绝不因网络故障把 20 个内置模型全部误标失效（空清单单独防御），控制器再包一层 try/catch 使比对异常不影响已成功的清单同步结果；有效性落地用查询构造器批量更新，仅在状态变化时写 `is_valid` 且**不触碰 `update_time`**；视图新增红色 `.model-invalid-tag`「已失效」标签（仅内置模型），刷新提示追加「失效 N」「恢复 N」并在 `checked=false` 时以警告图标提示「上游校验失败，本次仅按内置清单同步」；新增 ModelValidityCheckTest 7 用例 27 断言，CmsproAidev 全量回归 **458 通过 / 1 跳过** |
| 1.13.0 | 2026-11-11 | 联网搜索接入百度搜索（百度智能云千帆 AI 搜索，详见 14.34）：`SEARCH_PROVIDERS` 增加 `baidu` 成为第三个 provider（Tavily / SearXNG / 百度搜索），新增 `DEFAULT_API_BASE` 常量集中管理各 provider 默认地址（百度搜索留空使用 `https://qianfan.baidubce.com/v2/ai_search`）；`searchWithBaidu()` 走 `POST {api_base}/web_search` + Bearer 认证，请求体为单轮 `messages` + `search_source=baidu_search_v2` + `edition=standard` + `resource_type_filter=[{type:web,top_k:N}]`，`parseBaiduReferences()` 解析 `references[]` 为统一结构（url 为空丢弃、content 缺失回退 snippet、过 `cleanText()`、按配额截断）；针对百度两个响应陷阱做归一处理——服务错误码（`InternalError`/`InvalidArgument`）以 HTTP 200 + `code` 返回，失败判定改为 `$status !== 200 \|\| $code !== ''` 且文案不误报状态码；鉴权失败（`code:216003` + `Authentication error`）可能同样是 HTTP 200，归一为 401 以复用多Key密钥失效自动切换；**免费额度每月 1500 次、按天发放**与本地多Key的累计计数语义不符，故不做本地额度计数与拦截，`BAIDU_ERROR_HINTS` 常量把 `QUOTA_USER_DAILY_FREE`（当日额度已用尽）/ `RATE_LIMIT_SEARCH_QPS`（QPS 限流）/ `BILLING_INSUFFICIENT_BALANCE`（余额不足）映射为可操作中文提示，其余透出上游 `code：message`，`code` 为空时回退 `extractUpstreamReason()`；抽取 `runWithMultiKey()` / `runWithSingleKey()` 两个公共执行器消除 Tavily 与百度的重复逻辑（单次请求以箭头函数闭包传入，签名固定 4 参，`searchWithTavily()` 由 62 行压缩到 9 行且原有文案差异完整保留）；控制器 `provider` 白名单加 `baidu`，Key 必填校验由 `=== 'tavily'` 改为 `in_array(['tavily','baidu'])` 且文案按 provider 取显示名，`settings()`/`test()`/`isProviderReady()` 无需改动；视图 provider 下拉新增百度选项，`.tavily-only` 类名语义修正为 `.apikey-only`，新增 `KEY_PROVIDERS` / `KEY_PLACEHOLDERS` 注册表驱动字段显隐与占位符联动，`applyProviderMode()`/`applyMultiKeyMode()`/提交校验/`sourceLabel()` 统一查表判定；**零数据库变更**（完全复用 `search_settings` 既有列，`Install.php` / `Config/aidev.php` / `Models/SearchSetting.php` 均未改动）；WebSearchTest 新增 7 用例（套件 54 用例 216 断言全绿，CmsproAidev 全量 451 通过 / 1 跳过），`setMultiKeyConfig()` 增加第 3 参 `$provider` |
| 1.12.1 | 2026-11-11 | 联网搜索新增内置免Key搜索引擎并支持逐源连通性测试（详见 14.33）：`Config/aidev.php` 新增 `builtin_search_engines` 注册表（bing / gnews / wiki / hackernews 四个免Key端点，Wikipedia 走 `list=search` 搜索 API 并带 `variant=zh-cn`，Hacker News 走 `hn.algolia.com/api/v1/search`），`search_settings` 表新增 `builtin_engines` 列（JSON 数组、默认全勾、`Install::upgradeSearchSettingsColumns()` 幂等补列且对已存在配置行同样写全勾）——**不改 provider 单值语义**，两类搜索源可同时启用；`WebSearchService` 内置引擎以 `Http::pool` 真并发抓取（连接 5 秒 / 读取 15 秒，境外源快速失败），新增 `splitQuota()` 把总条数按源均分（余数给靠前的源）、`parseRssResponse`/`parseWikiResponse`/`parseHackerNewsResponse` 三类解析器、`cleanText()` 正文清洗与 `note`/「（无摘要）」兜底、`formatRssDate()` 统一 `Y-m-d H:i:s`，跨源按 URL 去重，单源失败静默跳过；`isSearchConfigured()` 放宽为 provider 就绪或已勾选内置引擎，并拆分 `isProviderSelected()` / `isProviderReady()` 避免半配置时错误信息被吞；`searchWeb()` 返回值新增 `sources`（逐源 count/error），连通性测试接口结果上限由 3 条改为 10 条且失败分支同样回传 `sources`，前端 `search.blade.php` 新增内置引擎多选区块（`#builtinEngineBox` / `renderBuiltinEngines` / `collectBuiltinEngines`）、逐源状态汇总（`#testSourceSummary` / `renderSourceSummary`）与结果来源标签（`.result-source`）；内置源失败时新增 `buildFailureMessage()` / `extractUpstreamReason()`，把上游返回的可读原因（MediaWiki `error.info`/`error.message` → JSON `message`/`detail`/`error` → 错误页 `Error:` 行 → `<title>`，正文截断 64KB、原因截断 160 字符）拼在状态码之后，避免只显示「返回异常（HTTP 403）」无法区分限流/鉴权/配置错误；WebSearchTest 新增 19 用例（套件 47 用例 183 断言全绿，CmsproAidev 全量 444 通过 / 1 跳过） |
| 1.11.11 | 2026-10-21 | 修复技能触发条件超长截断，并移除冗余的「从应用包恢复」（应用 2.11.12）：①`parseSkillFrontmatter()` 原将技能 description 截断到 **255** 字符写入 `trigger_condition` 列（定义 `string(200)`），描述较长的技能（如 karpathy-guidelines 约 250 字符）写入即报 `1406 Data too long for column 'trigger_condition'`——**该缺陷同样会让正常同步失败**，只是当时包内技能描述均 ≤172 字符未被触发；现截断值对齐列宽（提取常量 `TRIGGER_CONDITION_LIMIT = 200`），并新增超长描述回归测试锁定；同源排查确认 `name`（100 对齐列宽 100）、`source`（取自文件名）、`description`（text 无限制）均无此问题。②移除 v2.11.11 新增的「从应用包恢复」功能（服务方法 / 端点 `rules-package/restore` / 界面按钮 / 3 个测试）——恢复出的内容不在规则包内、下次同步仍会被清空，实用价值有限，且应用包已有 `Install::seedRulesAndSkills()` 承担同类职责，按「简单优先」移除。测试：RulePackageSyncTest 18 用例全绿（含超长描述回归），CmsproAidev 全量回归 386 通过 / 1 跳过。 |
| 1.11.10 | 2026-10-21 | 修复规则包同步失败与内置数据丢失（应用 2.11.11）：①`rules.content`/`skills.content` 由 **TEXT 扩为 MEDIUMTEXT**（建表同步调整 + `Install::upgradeRuleSkillContentColumns()` 幂等升级存量库，仅 MySQL）——规则包内 `CmsPro-v5-应用开发文档.md`（301KB）、`CMSPRO-UI开发规范.md`（70KB）、`应用视图规范.md`（51KB）、`CMSPRO-v5-应用开发常见问题.md`（43KB）均超 TEXT 上限（64KB），写入触发 `SQLSTATE[22001] 1406 Data too long for column 'content'` 并中断同步；②同步的「清空内置项 + 全量写入 + 环境信息回填 + 版本记录」整体置于**数据库事务**内，任一步失败即整体回滚——原实现无事务，写入在第 4 个文件中断后，已清空的 7 条内置规则与 30 个技能未能写回（`rules` 表仅剩 3 条、`skills` 表归零）；③新增同步**前内容体积预检**（按列实际类型计算上限，超限时提示「请先升级应用以扩容该列」），不再落库到一半才报错；④版本号仅在同步全部成功后记录，避免失败态被升级种子守卫误判为已纳入管理。测试：RulePackageSyncTest 新增 3 用例（大文件写入完整性/事务回滚不留半成品/失败不记录版本），CmsproAidev 全量回归 384 通过 / 1 跳过。 |
| 1.11.9 | 2026-10-21 | MCP 客户端·外部工具接入（应用 2.11.10）：自研轻量 MCP 客户端（Streamable HTTP 传输，MCP 2025-03-26 规范），外部 MCP 服务器的工具以 `mcp__{server}__{tool}` 命名空间并入现有工具体系。①协议层——`Services/Mcp/McpHttpTransport`（单端点 POST，`Accept: application/json, text/event-stream`，按 Content-Type 分流 JSON 直解 / SSE 事件解析，强制 connect+read 超时）与 `Services/Mcp/McpClientService`（initialize 握手 → notifications/initialized → tools/list 含 nextCursor 分页 → tools/call，会话经 `Mcp-Session-Id` 头维护，错误归一化与内置工具同构）；②数据层——新增 `app_cmspro_aidev_mcp_servers` 表与 `Models/McpServer`（标识限 `[a-z0-9-]` 保证工具名可逆解析、鉴权头 `Crypt` 加密与尾 4 位掩码、工具清单缓存读写），`Install::createTables`/`dropTables` 同步纳管；③集成——`ToolService::getToolDefinitions()` 追加启用服务器工具定义（转 OpenAI schema，描述带 `[MCP:{server}]` 前缀）并统一走禁用过滤，`executeTool()` 增加 `mcp__` 前缀分发分支（服务器不存在/未启用/调用失败均返回结构化错误，单服务器故障不中断对话流）；④安全——新发现工具默认 `approval_mode=confirm` 人工在环、输出超 32KB 截断、端点仅允许 https 或本机回环 http、强制服务器级超时（默认 30s）、失败写 `last_error`；⑤管理端——`McpServerApiController`（列表/新建/更新/删除/启停/连接测试/工具发现）+ `Views/Admin/mcp.blade.php` + 菜单「MCP 服务器」。测试：新增 4 个测试类共 50 用例（模型 10 + 客户端服务 15 + 工具集成 10 + 管理端点 15）全绿，CmsproAidev 全量回归 381 通过 / 1 跳过。Phase 2（stdio 传输等）另议。 |
| 1.11.8 | 2026-10-21 | 规则技能包在线同步（应用 2.11.9）：规则技能包从「随应用发版分发」改为「在线拉取」，规则/技能更新不再需要重新发布本应用。①消费端新增 `RulePackageSyncService`（检查更新/下载/解包/清空重建/备份/环境信息回填）与 `RulePackageApiController`（`rules-package/check`、`rules-package/status`、`rules-package/sync`），「规则管理」页新增「检查更新」「同步规则技能包」按钮与版本状态徽标；②同步按固定目录约定执行——`rules/<文件名>.md` → 一条规则（展示名取正文 H1）、`skills/<目录名>/SKILL.md` → 一个技能（触发条件取 frontmatter description，附属文件落盘），**清空全部内置项后全量重建**，用户自定义项保留，同步前自动备份至 `storage/app_cmspro_aidev/rules_backup/`；③`dev_settings` 新增 `rules_package_version`/`rules_package_synced_at` 记录已同步版本，应用升级时 `seedRulesAndSkills()` 据此跳过文件种子，避免应用包内旧文件覆盖同步结果；④包内「当前开发信息」段占位符由应用按本站点实际情况回填；⑤发布端版本服务新增「助手规则」菜单与公共 API（版本服务 1.4.0 → 1.5.0）。测试：RulePackageSyncTest 13 用例全绿，CmsproAidev 全量回归 331 通过 / 1 跳过。 |
| 1.11.6 | 2026-10-16 | 规范文档与规则技能同步（应用 2.11.7）：同步规则技能包（`docs/规则技能包/`，v1.2.3）最新版——①Rules/CMSPRO.md 合并规则包新增内容并本地化（新增「应用测试落点与校验（强制）」「文件编码规范」章节，laravel-testing 引用本地化并新增清库禁令等条目）；②doc/ 三份规范文档（CmsPro-v5-应用开发文档、CMSPRO-UI开发规范、应用视图规范）覆盖为规则包版本，新增 `CMSPRO-v5-应用开发常见问题.md`；③Skills/ 同步 app-acceptance（含新增 `known-issues-map.md` 及 6 份维度清单更新）、app-maintenance、app-technical-analysis、database-change-management、laravel-testing；④刷新 rules/skills 表 content（3 规则 + 30 技能全部一致），《文档与规则同步指南》第六章追加本次同步记录。 |
| 1.12.0 | 2026-08-24 | 对话窗口机制·长会话性能优化（应用 2.12.0）：①后端 `GET /sessions/{id}/conversations` 改为游标分页——新增 `before_id`（取 id 严格小于该值的最近 limit 条，供向上翻页）与 `limit`（默认 30、上限 100）参数，返回结构由消息数组变为 `{items(正序), has_more, before_id}`（本批最旧 id）；②前端会话加载只取「最近一页」并置顶「向上滚动加载更早对话」占位条，触顶时按 `before_id` 续载更早历史（保持正序、补偿滚动位置不跳动、无更多自动隐藏占位条）；③持续对话自动回收——新增消息落库后若 `messageList` 内消息节点数超过上限（winMax=60）自动移除顶部最早历史（数据保留在服务端，向上滚动可重拉），避免经 N 轮对话后 DOM 节点无限累积导致浏览器卡顿；④切换/删除/编辑/还原等操作仍走统一的分页加载入口（loadHistory 重构为拉取最近一页 + 增量窗口），项目维度 `projects/{id}/conversations` 保持全量旧行为；⑤历史批懒回填——`loadOlder` 上翻加载的「更早」消息批不再批量立即回填变更报告卡片与工具活动流面板，改由 IntersectionObserver 以该批最早一条 assistant 消息为锚点，待其滚入 `messageList` 视口（提前 150px）才整批复填，杜绝上翻大量历史时的一次性空转请求与 DOM 渲染（首屏最近一页仍即时回填，确保底部最新回复的 summary 即时可见；找不到锚点或不支持 IntersectionObserver 时自动退化为立即回填，语义不变）。测试：ConversationsPaginationTest 新增 7 用例（默认最近一页/has_more、before_id 向上翻页、limit 生效与上限截断、会话隔离、空会话、会话不存在 400），Aidev 相关 52 用例 200 断言回归全绿。 |
| 1.11.5 | 2026-08-22 | 规范文档引用与开发环境域名统一（应用 2.11.5）：①《文档与规则同步指南》第五章步骤 3 升级为「规则内容本地化」——新增 ② 文档引用路径修正（docs/ → doc/，应用内规范文档位于 app/Apps/CmsproAidev/doc/，引用应用内无副本的文档保持 docs/ 不变）与 ③ 开发环境域名统一为「当前开发信息」可读表述；②Rules/CMSPRO.md 的 `docs/CmsPro-v5-应用开发文档.md`、`docs/应用视图规范.md` 改为 `doc/...`，硬编码开发环境域名（http://www.cmspro.com）替换为「当前开发信息」中的开发环境访问地址（访问指引/唯一合法地址/域名+端口反例三处统一）；③Config/aidev.php「doc/ 路径」、app-maintenance/app-acceptance/app-technical-analysis 技能（含 app-acceptance references 六份清单）与 Install.php 应用开发智能体提示词中的 docs/ 引用统一为 doc/，app-acceptance 验收环境表述（规则引导/验收环境约束/报告模板/性能实测）同步本地化。测试：Aidev 相关回归全绿。 |
| 1.11.4 | 2026-08-22 | 文件树双击预览与编辑（应用 2.11.4，详见 14.32）：①后端新增 `GET /file-content` 二进制读取接口——`resolveSecurePath` 安全解析后按扩展名推断 MIME 返回原生响应（图片 png/jpg/gif/svg/webp/ico/bmp、视频 mp4/webm/mov/m4v/avi、音频 mp3/wav/flac/aac/m4a/ogg/oga），预览体积上限 50MB；②前端文件树文件项绑定双击事件——`getFileViewType` 按扩展名判定 image/media/text：图片与音视频调用 `previewFileAsset` 弹窗预览（图片居中 / 视频黑底自动播放 / 音频紧凑弹窗，点击遮罩关闭），json/md/php/txt/js/css 等文本文件双击直接调起既有 Ace 编辑器 `editFile`；③`getFileIcon` 补充 webp/ico/bmp 与视频（fa-file-video-o）、音频（fa-file-audio-o）图标映射。测试：FileContentApiTest 新增 5 用例，CmsproAidev 相关回归 33+ 用例全绿。 |
| 1.11.3 | 2026-08-21 | 对话体验与稳健性四项升级（应用 2.11.3，详见 14.28-14.31）：①file_read 结果 ACE 代码视图——工具卡片展开内容由纯文本 `<pre>` 改为 ACE 只读语法高亮渲染（复用应用内 Assets/ace/ 资源与文件编辑弹窗同源，monokai 主题 + getAceMode 按扩展名映射 20+ 种语法模式；「行号→」前缀剥离后交 ACE 渲染，gutter 行号从 start_line 起始；懒初始化——面板展开时才创建实例、收起销毁；高度按行数自适应 60-280px；ACE 不可用回退纯文本）；②工具审批后台执行——批准请求改为「立即受理 + 后台执行 + 前端轮询」，解决长命令（test 300s）被 Nginx fastcgi_read_timeout（约 60s）掐断产生 504 的问题（ToolLog 新增 executing 状态、approveTool 经 fastcgi_finish_request 转后台执行并异常兜底回写、新增 GET /tools/{id}/status 轮询接口、前端每 3 秒轮询至终态自动续跑、330s 超时保护、历史回填续接轮询）；③流式链路稳健性修复——emitTypedSse 补 phase/model_switched 事件透传与 return null 兜底（此前 PHP 8 严格返回类型抛 TypeError 导致 SSE 流中断对话不落库）、Generator 消费循环异常兜底（已产出内容照常落库）、resolveSecurePath 追加 skills/ 路径的应用 Skills 目录候选（修复技能读取「文件不存在」）；④开发信息配置——新增 dev_settings 单行表与 GET/POST /dev-settings、POST /dev-settings/skip 三接口，保存时以应用包内 Rules/CMSPRO.md 为模板真源正则重写规则「当前开发信息」段（安装到新环境后 AI 按实际站点地址/账号访问，幂等可多次保存），对话页首次使用弹窗引导填写（可跳过），管理页新增「开发信息」Tab。测试：AidevServiceTest 新增 1 防回归用例，DevSettingApiTest 新增 7 用例，Aidev 相关回归全绿。 |
| 1.11.0 | 2026-08-21 | SOLO 深度对齐·九大能力补齐（应用 2.11.0，详见 14.26）：五项高价值差距——①场景化智能体（agents 表+会话绑定+Code Review 内置种子，重新生成/编辑重发智能体不丢失）；②会话级检查点（每轮自动快照文件+对话，消息锚点整体还原）；③显式上下文附加（@文件引用浮层+文件树添加按钮+attachments 注入）；④代码符号索引（code_index 表+写入钩子增量同步+code_search symbol 模式）；⑤目录级规则（AGENTS.md 自动注入系统提示词）。五项中等价值差距——⑥真实预览+控制台日志（access_mode 三模式预览 URL+iframe 面板+Laravel 日志尾部）；⑦指令模板（prompts CRUD+输入框 / 命令浮层）；⑧Git 工作树隔离（分支徽标+切换/新建，Windows escapeshellarg 兼容）；⑨记忆透明化（记忆库管理 Tab：查看/筛选/手动添加/删除）；⑩重新生成流式化（SSE 原位替换，思考中提示+逐字输出+工具活动流，与新增对话交互一致）。测试：新增 8 套件（AgentApi/CheckpointApi/CodeIndexApi/AgentsMdInjection/PreviewLogsApi/GitWorktreeApi/MemoryApi/RegenerateStream），Aidev 相关 284 用例回归全绿。 |
| 1.11.1 | 2026-08-21 | 提炼式记忆（应用 2.11.1，详见 14.27）：记忆存储由原文全量落库改为模型提炼稳定事实——每轮流式完成后经 chatLite 轻量请求（无工具/低温/输入截断 2000 字）提炼用户偏好、项目事实、业务决策入库（content_type=fact），对话原文不再入库；三重体积控制（每轮≤3 条/单条≤200 字/每会话≤200 条超限淘汰最旧）；双层去重（提示词附带已有记忆清单模型侧去重+程序侧精确匹配兜底）；调用失败静默降级不阻断主流程；regenerate 场景跳过提炼防重复；历史 qa 原文记忆已清空。管理页记忆库 Tab 新增「提炼」类型标签。测试：MemoryExtractionTest 9 用例（解析/入库/去重/降级/淘汰），相关回归 53 用例 220 断言全绿。 |
| 1.11.2 | 2026-08-21 | 记忆库批量管理（详见 14.27 批量管理）：记忆列表新增复选框（全选/取消全选），工具栏新增「删除记忆」（勾选批量删除，单次上限 500 条）与「清空记忆」（按当前筛选范围清空：选定会话仅清该会话、全部会话清全部，二次确认）；新增 API `POST /memories/batch-delete` 与 `POST /memories/clear`；MemoryApiTest 补 4 用例，10 用例 40 断言全绿。 |
| 1.10.10 | 2026-08-21 | 修复流式调用「Unable to read from stream」（应用 2.10.10）：长流式生成超过 120 秒被强制中断。根因：Guzzle `timeout` 是整个请求总时长硬限（含流读取），与 OpenAI SDK 的读空闲超时语义不同（宝塔版走 OpenAI SDK 默认 600s 读超时，持续产出 token 不中断，故无此问题）。修复：①流式客户端（AidevService::requestStreamWithRetry）改为 `timeout=0`（总时长不限）+ `connect_timeout=15`（连接建立超时）+ `read_timeout=模型配置 timeout_seconds`（读空闲超时——连续 N 秒未读到数据才断开，持续产出 token 永不触发）；②非流式客户端（sendChatRequest）补充 `connect_timeout=15` 细分连接阶段；③formatErrorMessage 错误识别扩充——"timed out" / "Unable to read from stream" 均映射为「AI请求超时，请稍后重试」友好提示（此前落兜底分支透出原始报错）；④对话等待占位优化（index.blade.php）——流式消息初始占位由纯动画点「...」改为灰色「思考中...」（新增 .loading-hint 样式），首个事件到达前的连接等待期（免费渠道可达 5-20 秒）有明确状态反馈，思考/工具时间线出现与流错误渲染两处占位清理判断同步简化为 .loading-dots 存在性判定；⑤AI 头像图标替换——历史消息（renderMessage 的 icon 三元判断改为存完整 class：fa fa-user / layui-icon layui-icon-service，拼接处同步去掉硬编码 fa 前缀）与流式消息两处 `fa fa-android` 统一替换为 `layui-icon layui-icon-service`（客服头像，语义更贴切），.msg-role 头像圆框样式选择器扩展同时匹配 .layui-icon；⑥思考过程实时显示——processStreamRound 由「整轮流读完返回 sse_events 数组、chatStream 批量 yield」重构为 Generator（SSE 事件边读边 yield），思考/正文 token 产出即下发前端，思考中即可展开查看内容（此前整轮结束后一次性显示）；轮次异常的错误事件经 getReturn()['error_event'] 延后到 Auto Mode 换模判定后下发，换模重试轮次的旧错误不透出（保持原「仅 model_switched 提示」体验），finalize 软收尾同步实时转发；⑦流结束无感收尾（免全量刷新）——此前流结束后前端 loadHistory 全量重建消息列表（骨架屏 + 整屏 DOM 替换 + scrollToBottom），用户看到「对话从上到下重新加载」的闪烁，实质目的仅是获取落库后的消息 id（启用复制/重新生成/Fork 完整操作栏）；现后端落库后在 [DONE] 前推送 `saved` 事件（conversation_id + tokens_used + model），前端原位给流式气泡打 data-msg-id 并替换完整操作栏（Auto Mode 优先显示实际应答模型），finalizeStream 不再调用 loadHistory（仅保留文件树与会话列表刷新），零重建零闪烁；⑧思考节点默认收起——流式思考节点创建时不再带 open 类（与历史回填行为一致），思考中标题行显示 spinner 与计时，点击可随时展开查看实时思考内容，正文开始后自动折叠为「已思考 Ns」；思考期间正文区保持「思考中...」灰字提示（此前时间线出现即清掉占位，收起态思考节点仅剩一行小字、界面近乎无反馈，用户误以为流已结束），首个 content 事件整体替换正文时自动消失；⑨超时/网络失败一键重试——错误条（「AI请求超时，请稍后重试」/「网络连接失败」）右侧新增「重试(Ns)」按钮：倒计时 6 秒归零自动发起，点击立即发起，发起中（isLoading）静默放弃防冲突；重试语义按本轮是否有输出自动区分——已输出内容中断（fullContent/fullThinking 非空）发送「继续」（错误轮部分内容后端已落库，上下文自动带上，从中断处续写），无任何响应则移除空流气泡并重发原始消息（sendMessage 暂存 lastSentMessage）；⑩收尾总结失败温和降级——工具轮次用尽后系统会在同一 SSE 连接内再发起一次「软收尾总结请求」（主体内容已输出完毕，注入收尾提示让模型总结进度），此前该请求失败按普通 error 透传，用户看到「内容都输出完了还弹 AI请求超时红条+重试按钮」的错位体验；现总结请求失败（异常超时或流内 error）统一降级为 `finalize_error` 事件——前端渲染灰色温和提示条（stream-finalize-error 样式，「收尾总结生成失败（原因），主体内容已完整，可发送继续补总结」），不弹红条、不带重试按钮，Controller 中转透传但不计入 streamError 落库（主体内容无需错误块）；processStreamRound 的流内 error 事件同步改为记入 error_event 统一交调用方决定（主循环下发红条不变、软收尾降级提示）；⑪思考内容底部收起按钮——思考节点展开后，内容区右下角新增「∧ 收起」按钮（tl-collapse，右对齐灰字、hover 加深，复用 toggleThinkingNode 切换收起），免去滚回顶部点标题的往返操作；流式节点与历史回填节点两处均带（tl-body 仅展开时可见，按钮随之显隐），思考文本滚动区（max-height 200px）与按钮分层不互相干扰；⑫工具参数友好描述——工具面板展开后「参数：{裸 JSON}」改为一句自然语言（formatToolArgsDesc，按工具定制模板）：list_directory 显示「打开文件夹 app/Apps/NiurenBlog」、file_read 显示「读取文件 xxx（第 100 行起，200 行）」、file_write 显示「写入文件 xxx（N 字符）」、edit_file 显示「编辑文件 xxx（替换一处/全部替换）」、run_command 显示「执行命令：xxx」、http_request 显示「GET 请求 xxx」、search_web 显示「联网搜索「xxx」」、db_query 显示「执行 SQL：xxx（截断 80 字符）」等 19 种工具全覆盖；未知工具或缺失关键字段时回退原 JSON 展示兜底；流式面板与历史回填两处渲染同步接入，灰字样式（tool-args-line）与结果区视觉分层；⑬删除当前会话无缝切换——删除当前正在查看的会话时，自动切换到剩余首个会话的过程由「骨架屏 + AJAX + 全量重建」优化为无感加载（loadHistory/selectSession 新增 silent 参数透传）：silent 模式跳过骨架屏、请求期间保留现有内容、数据到达后一次性替换，消除删除后「从上到下重新加载」的闪烁；手动切换会话仍走骨架屏（加载提示语义不变），无剩余会话时直接渲染欢迎页；⑭删除消息无感移除——删除单条对话消息（deleteConversation）此前删除成功后调用 loadHistory 全量重新加载会话历史（骨架屏 + 整屏重建）；现按后端 deleteConversation 接口返回的 deleted_ids（用户消息 + 连带删除的紧随 AI 回复）直接 fadeOut 淡出移除对应消息 DOM（含其内嵌的工具面板与文件变更卡片），随后原位更新上下文进度环，全部删空时渲染欢迎页，零重新加载。测试：AidevServiceTest 新增 5 用例（流读取错误消息映射 / 流式客户端读超时语义配置断言 / Generator 实时转发防回退 / 流结束免全量刷新 / 超时重试按钮），Aidev 相关 49+ 用例回归全绿。 |
| 1.10.9 | 2026-08-20 | 搜索服务多Key模式（应用 2.10.9）：Tavily 支持多密钥轮换使用。①搜索设置页（search.blade.php）API Key 输入框右侧新增「多Key模式」开关（lay-skin switch，与 Aiproxy 渠道表单同构）——开启后密钥列表替代单 Key 输入：每行含密钥、备注、次数上限（默认 1000，0 表示不限）、已用次数（只读，系统记录）与行级 +/- 操作；②数据层（search_settings 表）新增 `is_multi_key`（0/1）与 `multi_keys`（JSON 整体加密：`[{key,remark,max_uses,used_count}]`）两列，Install.php 建表含新列且 `upgradeSearchSettingsColumns` 为旧环境幂等补列；③调度策略（WebSearchService）：`pickMultiKey` 选取第一个未用完（used_count < max_uses，max_uses=0 不限）的密钥，搜索成功后 `recordMultiKeyUsage` 原子递增记账；密钥认证失败（401/403）不记账、自动切换下一个密钥重试，全部密钥用尽/失效才报错；④保存接口（SearchSettingApiController.saveSettings）按 key 匹配保留原有 used_count（编辑回显后保存不丢使用次数），去空行去重，多Key开启但无有效密钥返回 40001；单Key字段冗余存第一个密钥保证兼容判定路径。测试：WebSearchTest 新增 8 用例（配置解密/首可用密钥选取与记账/全部用尽报错/401 换Key重试/就绪判定/读写保留次数/空列表校验/升级补列/前端 UI 断言），88 用例回归全绿。 |
| 1.10.8 | 2026-08-20 | Auto Mode 智能模型切换（应用 2.10.8）：①模型下拉「系统内置模型」组第一位新增 Auto Mode 选项（data-id=0，fa-magic 图标 +「智能切换」标签），选中后后端自动匹配可用模型——默认模型优先、其余启用模型按 ID 升序（`loadAutoModelCandidates`），会话切换自动回选；②对话受限自动换模：`chatStream` 中 modelId=0 进入 Auto Mode，连接阶段整轮失败（无任何内容产出）且为模型不可用错误（`isModelUnavailableError`：429 限频/额度耗尽、402 需付费、503 过载）时切换下一候选重试本轮，推送 `model_switched` 事件（from_name/to_name/message），前端渲染黄色换模提示条并记录实际应答模型（`autoActiveModelName`），候选耗尽则照常返回错误；404/500 等配置类错误不触发切换；③切换后重算工具定义（新模型可能不支持工具）、每轮候选只试一次防死循环、失败渠道用量照常记账；④model_id=0 全链路透传修复（`|| null` 会把 0 变 null 的 falsy 陷阱，共 4 处），session.model_id 允许写入 0，Auto Mode 会话图片上传自动隐藏（候选模型视觉能力未知，安全降级）；⑤`processStreamRound` 返回值新增 `exception` 字段供切换判定，`loadModelConfig`/`modelConfigToArray` 附带 id/name 供事件展示。测试：AidevServiceTest 新增 3 用例（不可用错误判定/换模链路断言/前端渲染）+ AidevModelApiTest 新增候选排序用例，79 用例回归全绿。 |
| 1.10.7 | 2026-08-20 | 联网搜索自动开启 + 模型选择分组（应用 2.10.7）：①联网搜索智能开关——init 时调用 `loadSearchConfigured()` 查询 `GET /search-settings` 的 `configured` 标志，已配置搜索服务则自动开启联网搜索（webSearchMode=true + 按钮高亮，用户仍可手动关闭）；未配置时点击开启按钮不再静默失败，弹 layer.confirm 引导前往「搜索设置」页（`/admin/cmspro/aidev/search`）配置后使用；②模型下拉分组——loadModels 按 `is_builtin` 拆分「自定义模型」与「系统内置模型」两组：自定义模型平铺展示（无自定义模型时显示空态提示「可在模型管理中添加」），系统内置模型默认收起（组头带数量与箭头动画），点击组头 `toggleBuiltinGroup()` 展开/收起后选择指定内置模型；默认选中逻辑不变（is_default 优先，不分内置/自定义自动选中）；抽出 `renderModelItem(m)` 统一渲染单个模型项。会话切换同步选中态的 `.md-item[data-id]` 平铺查询不受分组影响，行为不变。测试：AidevServiceTest 新增 2 用例（搜索自动开启/未配置引导 + 模型分组断言），75 用例回归全绿。 |
| 1.10.6 | 2026-08-20 | 工具静默期 phase 反馈（应用 2.10.6）：联网搜索等工具执行完成（tool_result 已展示）到下一轮模型输出之间存在静默期——免费渠道首个 token 延迟可达 5-20 秒，界面无任何反馈，用户误以为卡死。①后端（AidevService::chatStream）工具轮结束后、发起下一轮请求前 yield `{"type":"phase","message":"..."}` 状态事件，search_web 定制文案「正在分析搜索结果...」、其他工具「工具执行完成，正在继续处理...」；②前端（index.blade.php）新增 phase 事件分支——在工具活动流末尾渲染 `.stream-phase` 状态条（复用 tl-spin 旋转视觉，与思考节点风格一致），文案动态更新；③thinking / content / tool_call 实质事件到来时 `removePhaseBar()` 自动移除状态条（思考节点或工具面板接管展示），流结束与错误场景兜底移除。测试：AidevServiceTest 新增 phase 反馈断言用例（后端事件 + 前端渲染 + 移除时机），73 用例回归全绿。 |
| 1.10.5 | 2026-08-20 | 会话无感删除（应用 2.10.5）：删除会话成功后原先调用 `loadSessions + loadHistory` 整体重载会话列表与消息区，造成页面闪烁、滚动位置与输入焦点丢失。新增 `removeSessionLocally(sessionId)` 本地移除：①内存 sessions 数组过滤移除；②对应 `.session-card` DOM 项 150ms 淡出后移除（无闪烁）；③列表清空时填充「暂无会话」占位（与 loadSessions 空态一致）；④删除当前会话时切换到剩余首个会话（必要的单次历史加载）或回到欢迎页（renderWelcome），删除非当前会话时消息区零操作。测试：AidevServiceTest 新增无感删除断言用例（本地移除函数 + fadeOut + 切换逻辑 + deleteSession 回调不再触发整体刷新），21 用例全绿。 |
| 1.10.4 | 2026-08-20 | 工具结果结构化 UI 渲染（应用 2.10.4）：①新增 `formatToolResult(name, result)` 渲染入口——按工具类型分发专用渲染器，替代原先的裸 `JSON.stringify` 展示，渲染异常自动回退通用渲染；②五类专用渲染器——`renderFileReadResult`（行范围/大小元信息条 + 带行号代码块，超长内容截断提示）、`renderFileWriteResult`（路径 + 大小 + `+新增/-删除` 行数红绿着色，多处替换标注）、`renderCommandResult`（命令 + 退出码着色 + 终端风格黑底输出块）、`renderListResult`（目录/文件/代码搜索统一列表：文件夹/文件图标 + 名称 + 路径或匹配行子信息 + 人性化大小）、`renderWebResult`（联网搜索结果卡片：标题 + URL + 摘要；HTTP/页面抓取展示 URL + 状态码 + 内容）；③`renderGenericResult` 通用渲染——标量字段键值对展示、非标量值回退 JSON 代码块；④`formatBytes` 字节数人性化（B/KB/MB）；⑤失败结果统一红色错误块。流式实时渲染与历史回填（restoreToolPanels）两处调用点同步接入。测试：AidevServiceTest 新增结构化渲染静态断言用例（渲染函数齐全 + 两处调用点 + 专用样式类），71 用例回归全绿。 |
| 1.10.3 | 2026-08-20 | 修复对话 AI 头像不显示（应用 2.10.3）：两处消息头像（历史消息 renderMessage 与流式消息创建）使用 `fa-robot`——该图标为 FontAwesome 5.4+ 专有，项目内置 FA 4.7 中不存在，导致 AI 消息头像区域空白。按 UI 规范 2.7 节（FA 4.7 版本兼容性）替换为 `fa-android`（FA 4.7 中唯一的机器人形象图标，语义匹配）。测试：AidevServiceTest 新增头像图标兼容性用例（断言视图无 fa-robot、fa-android/fa-user 存在于本地 FA 4.7 CSS，防同类回归），19 用例全绿。 |
| 1.10.2 | 2026-08-20 | 429 限流精细化处理（应用 2.10.2）：①新增 parseRateLimitDetail——解析 429 响应体 error.message，区分「额度耗尽/长窗口限流」（Daily free limit reached / quota exceeded / Try again in Xh Ym 小时级 / Try again in Xm 分钟级>1，判定为 unretryable）与「临时限流」（retryable）；②unretryable 不再盲目重试，直接返回精确提示「该模型约 X 小时后恢复，建议更换模型后重试」，避免用户对着额度耗尽的模型反复重试；③退避策略加随机抖动（指数退避 + 0-2s jitter）——日志实测多个并发会话同步重试同步撞限流，抖动错开重试时机；④前端错误条关键词匹配扩充（额度耗尽/后恢复），此类错误同样显示「建议更换模型」灰色提示。测试：AidevServiceTest 新增 8 用例（限流详情解析四场景/重试判定/Retry-After 优先/jitter 边界/错误消息区分），应用相关回归 5 套件 69 用例全绿。 |
| 1.10.1 | 2026-08-20 | 搜索服务独立配置（应用 2.10.1，详见 14.25）：①数据层——新增 `app_cmspro_aidev_search_settings` 单行表（provider/api_key 加密/api_base），搜索配置与模型管理彻底解耦，不再以 tavily/searxng"模型"形式混入 models 表；②搜索设置页——新增 `/admin/cmspro/aidev/search` 页面与「搜索设置」菜单，SearchSettingApiController 三接口（GET/POST /search-settings 读写 + POST /search-settings/test 连通性测试），保存前校验（Tavily 必填 Key、SearXNG 必填地址）禁止半配置入库，provider 置空即停用，Key 留空保持原值；③WebSearchService——配置源改为 SearchSetting 模型（getSearchConfig/saveSearchConfig/isSearchConfigured），搜索执行链路（Tavily/SearXNG 分发、Function-Call 集成）不变；④模型管理回退——移除搜索 provider 选项与表单联动，ModelService 不再过滤 provider，对话域与搜索域天然隔离；⑤升级迁移——Install::migrateLegacySearchModels() 将旧搜索模型记录（is_default 优先）迁移至单行表并清理旧记录，已有新配置不覆盖（幂等），卸载清单同步加入新表。测试：WebSearchTest 19 用例（配置读写往返加密/必填校验/停用/双引擎请求构建与错误处理/legacy 迁移/迁移幂等/模型服务无过滤）全绿，CmsproAidev 相关回归 4 套件全绿。 |
| 1.10.0 | 2026-08-20 | 联网搜索·统一自实现 Function-Call（应用 2.10.0，详见 14.25）：①WebSearchService——search_web 工具定义（query 必填/max_results 可选默认 5 上限 10）、Tavily（POST /search Bearer 认证）与 SearXNG（GET /search format=json）双引擎分发、结构化错误返回不中断对话；②chatStream 集成——web_search 参数透传，开关开启且搜索模型就绪时向对话模型追加下发 search_web 工具定义（所有 OpenAI 兼容对话模型通用），tool_call 后由后端执行搜索、tool 消息回填 messages 再次请求、SSE 流式返回（可多轮搜索）；③模型管理页——provider 新增 tavily/searxng 搜索类配置，表单联动（隐藏对话专属字段/自动填充默认值/绿色提示），对话模型下拉过滤搜索模型，默认标记搜索域与对话域互不干扰；④前端——输入卡片地球图标开关（webSearchMode），工具面板展示搜索关键词与结果条数（fa-globe 图标）。测试：WebSearchTest 19 用例（工具定义/模型选择/Tavily 与 SearXNG 请求构建与错误处理/provider 验证/列表过滤/默认标记域隔离双向/Function-Call 集成链路静态断言）全绿，CmsproAidev 相关回归 100 通过。 |
| 1.9.0 | 2026-08-20 | 工具对齐增强：edit_file 模糊匹配回退链 / file_delete 批量删除 / fetch_page Markdown 转换（应用 2.9.0，详见 14.24，本行为补录）：对标 baotacode/aicode 工具链补齐 3 项能力缺口——①edit_file 四级模糊匹配回退链（exact/line_trim/block_anchor/whitespace_normalized，响应标注 match_strategy，块锚定相似度阈值 0.3 安全阀，replace_all 从后往前逐区间替换）；②file_delete 批量删除（paths 数组上限 50，逐文件完整校验链，单文件失败不中断，响应含逐文件结果明细，单文件保持旧结构兼容）；③fetch_page HTML→Markdown 转换（format 参数 enum markdown/raw，保留标题/链接/图片/代码块/粗斜体/列表结构，标签正则加 \b 词边界防误匹配，非 HTML 响应不转换）。同步：编辑策略系统提示词、trackToolActivity 批量删除分支（部分失败仍记录成功删除文件可撤销）。测试：ToolAlignmentTest 18 用例全绿，相关回归 58 通过。 |
| 1.8.4 | 2026-08-20 | run_command 白名单扩充与设置页命令清单展示（应用 2.8.4，详见 14.23）：①白名单重构——COMMAND_WHITELIST 扁平常量改为 COMMAND_GROUPS 分组常量（public），getAllowedCommands()/getCommandGroups() 双公开方法，校验/工具描述/设置页展示单一数据源；②新增 17 命令（19→36）——只读信息（env/config:show/model:show/db:monitor/queue:failed/queue:monitor/channel:list）、缓存与构建（view:cache/clear-compiled/package:discover/cache:forget）、队列运维（queue:restart/queue:retry/queue:prune-failed/queue:prune-batches/auth:clear-resets）、数据填充（db:seed，审批模式兜底）；③排除项固化注释——删库级（db:wipe/migrate:fresh等）、交互式进程（serve/tinker等）、环境高危（key:generate/down/up）、违反模块化架构（make:model等）；④设置页展示——tool-settings API 附加 command_groups，run_command 卡片渲染「白名单命令（N 个）」toggle 展开分组标签；⑤工具描述自动 implode 全量命令清单（AI 直接可见）。测试：ToolEnvironmentTest +3 用例、ToolSettingApiTest 扩展断言，相关回归 103 通过。 |
| 1.8.3 | 2026-08-20 | 工具体系升级·TRAE 式 7 工具补齐 P0-P2（应用 2.8.3，详见 14.22）：①P0——edit_file 局部编辑（str_replace 唯一匹配校验/replace_all/备份+Diff 行统计）、file_read 行号分页（统一「行号→内容」右对齐格式 + offset/limit 分段模式不受 1MB 限制）、todo_write 工具定义激活（实现链路本已存在，补齐定义进 getToolDefinitions 分发）；②P1——get_diagnostics PHP 语法检查（php -l + 行号提取）、code_search 正则模式（regex=true 边界符自动包裹）、file_search glob 通配符；③P2——generate_image 文生图（按附件规范自动保存 public/uploads/{应用id}/{年}/{月}/{日}/{40位随机名}.png，应用 id 取项目 manifest、无项目兜底 cmspro.aidev，返回 path+url）、fetch_page 模拟浏览器访问（服务端 HTTP 抓取剥离 script/style，允许内网地址，非真实浏览器）；④系统提示词新增编辑策略（优先 edit_file + 写后 get_diagnostics）、trackToolActivity 扩展 edit_file/generate_image 文件变更追踪；⑤前端 toolMeta 四图标（fa-pencil/fa-stethoscope/fa-picture-o/fa-chrome）+ formatToolDoneLabel 完成文案。测试：ToolUpgradeTest 23 用例全绿 + 全量回归。 |
| 1.8.2 | 2026-08-20 | 工具审批·TRAE 式分级审批（应用 2.8.2，详见 14.21）：①数据层——tool_settings 新增 approval_mode（auto/confirm）列、tool_logs 新增 call_id 列（均幂等补列），run_command 安装种子默认 confirm；②拦截挂起——chatStream 工具循环对 confirm 工具发送 tool_approval 事件 + pending_approval 标记结果并立即结束本轮流（与 ask_user 打断续跑同构），messages 追加挂起 tool result 保续跑上下文；③审批 API——POST /tools/{id}/approve（approve 立即执行并回写结果与文件变更记录 / reject 标记拒绝 / 幂等防重复执行）；④前端——橙色审批卡片（参数展示 + 批准/拒绝按钮，tool_logs_saved 事件回填 log_id 激活），操作后锁定卡片并自动续跑（批准带执行结果、拒绝告知 AI 调整方案）；⑤历史回填——pending_approval 渲染可交互卡片、rejected 渲染只读卡片（含拒绝原因）；⑥设置页——可用工具卡片新增「审批模式」原生下拉。测试：ToolApprovalTest 18 用例（数据层/needsApproval 判定/挂起落库/审批 API/设置 API/视图路由断言）全绿，CmsproAidev 相关回归 100 通过；浏览器实测设置页默认值与切换交互正常。 |
| 1.8.1 | 2026-08-20 | 规范文档与规则技能同步（应用 2.8.1）：①同步三份规范文档副本（CmsPro-v5-应用开发文档/CMSPRO-UI开发规范/应用视图规范）至最新版；②同步规则 CMSPRO.md（+104 行，新增应用独立仓库提交与框架级 Git 提交推送策略）与 superpowers-zh.md（中文思考强制要求）；③同步 app-maintenance/brainstorming SKILL.md 更新；④新增 app-acceptance 技能（六维度应用验收，priority 30，含 6 份维度清单）；⑤新增《CmsPro-AI开发助手-文档与规则同步指南.md》，沉淀同步映射表、筛选原则与操作流程，后续同步只需按指南执行。 |
| 1.8.0 | 2026-08-20 | TRAE 式 API 稳定性机制与参考内容标签（应用 2.8.0，详见 14.20）：①模型级参数扩展——models 表新增 top_p/context_length/tool_rounds_limit/rpm_limit/timeout_seconds/max_retries 六字段（upgradeModelsColumns 幂等补列），模型表单/表格列/详情/回填/payload/Controller 校验全链路同步；②工具轮次软收尾——轮次用尽注入收尾提示让模型总结（替代硬性报错），流式与非流式双链路；③RPM 匀速闸门——Cache 互斥窗口按 60/rpm 秒间隔串行放行；④429 指数退避重试——优先 Retry-After 头、指数退避封顶 60s，非流式与流式连接阶段均重试；⑤用户消息参考内容标签——@path 引用渲染为 TRAE 式文件标签卡片（扩展名图标映射，实时与历史统一）；⑥工具完成摘要文案扩充（parse_file/php_sandbox/http_request/Task）。测试：Aidev 相关 41 通过（含新增 models 视图与 API 参数静态断言用例）。 |
| 1.7.0 | 2026-08-19 | 数据层扩展（参考宝塔面板 AI 全量加强第 1 阶段）：Install.php 新增 3 张表——记忆表 `app_cmspro_aidev_memories`（会话记忆：qa 问答对/summary 摘要 + 向量 embedding）、子代理任务表 `app_cmspro_aidev_subtasks`（子任务状态机 pending/running/completed/failed）、工具启用设置表 `app_cmspro_aidev_tool_settings`（工具开关）；sessions 表扩展 `summary`（压缩后的会话摘要）与 `token_count`（会话累计 Token 数）两列（upgradeSessionsColumns 幂等补列）；新增对应 Model：Memory/Subtask/ToolSetting，Session fillable 扩展 summary/token_count；新增 SubAgentService（子代理服务：子任务创建/校验/消息构建/状态流转，MAX_TOOL_ROUNDS=5 供调用方驱动子代理工具循环）；卸载清单同步加入 3 张新表。测试：InstallSeedTest 5 用例全绿，MySQL 开发库实测 3 新表 + 2 新列创建成功。 |
| 1.6.5 | 2026-08-15 | 新增 ask_user 选项交互·单步 + 多步骤向导（应用 2.7.5，详见 14.19）：AI 遇需求歧义/技术选型/破坏性操作时调用 ask_user——单步模式 question+choices（单选/多选），多步模式 steps 1-4 步向导（choice 步 + 最多 1 个 text 选填文本补充步），前端渲染交互卡片（步骤指示/上一步/下一步/文本域/选填跳过），提交后卡片锁定并展示各步骤汇总，文本自动填入回复区 0.3 秒后自动发送续答；后端在 ask_user 成功后发 summary+[DONE] 提前结束本轮流（不回传上游继续生成），发送按钮立即恢复；历史回填：会话末尾未答复询问保持可交互（answeredSet 判定），已答复渲染只读平铺卡片；readonly 卡片 pointer-events:none 禁交互。系统提示词新增「用户交互」章节。测试：AskUserToolTest 12 用例（单步 5 + steps 7），Aidev 相关回归全绿。 |
| 1.6.4 | 2026-08-15 | 模型管理列表第 20 条不可见修复（应用 2.7.4）。「19 条」排查定案：数据库/种子/API 三层实测均为 20 条正常，根因在 models.blade.php 前端渲染——①CSS `.layui-table-box{height:calc(100vh-120px)}` 与 table.render `height:'full-72'` 两套高度互相矛盾，内部滚动计算与实际容器错位致末行落入可视区外；②`full-72` 补偿不足（头部工具栏实际占位约 85px）。修复：删除冲突 CSS 行并移除固定 height 配置（全项目唯一特例，其余列表页均自适应），表格整体平铺由页面级滚动；名称列 minWidth 180→240 消除 "DeepSeek V4 Flash Free" 省略号截断。浏览器实测：20 行全渲染、无内部滚动、滚底末行完整可见、无 JS 报错；回归 83 通过。同版本含 2.7.3 安装器事务修复记录（见 1.6.3 说明前的变更：Install 增加 MySQL DDL 事务边界 createTablesWithTransactionBoundary——安装器外层事务内执行含 DDL 的 install() 时，MySQL 隐式提交致 commit 报 "There is no active transaction"，现建表前提交外层、建表后重开交还框架，SQLite 保持原行为）。 |
| 1.6.2 | 2026-08-15 | 安装体系自包含重构（应用 2.7.2）：新环境安装内置模型仍少 1 条（自愈机制依赖运行时类清单，OPcache/旧包场景失效），彻底移除 `Sql/`（2 文件）与 `Migrations/`（14 文件）目录，Install.php 重写为自包含——①createTables() 内置 9 张表结构（快照自开发环境最终态，MySQL 与 SQLite 双兼容：索引去显式短名改自动命名避免 SQLite 全局索引名冲突，复合唯一索引用 ≤64 字符显式名）；②seedModels() 内嵌 20 条内置模型静态种子（快照自 2026-08-15 开发环境，按 model+api_base 查重幂等）；③seedRulesAndSkills() 从应用包 Rules/、Skills/ 目录读取内容种子 3 规则 + 29 技能；④upgrade() 复用 install() 全程幂等。测试：新增 InstallSeedTest 5 用例（全新安装 9 表+20 模型、规则技能种子、幂等重装/升级、缺模型自动补回、卸载清表），修复 FileChangeServiceTest/FileChangeApiTest/SoloAlignmentApiTest/BuiltinModelUsageTest 改用 Install->createTables() 建表；MySQL 临时库真实全新安装验证 PASS（9 表、20 模型含 deepseek-v4-flash-free、3 规则、29 技能）；CmsproAidev 相关回归 83 通过。 |
| 1.6.1 | 2026-08-15 | 修复新环境安装内置模型少导入 1 条（deepseek-v4-flash-free 缺失，20→19）：种子迁移仅执行一次且异常被静默捕获，环境因素（旧安装包/OPcache 缓存/迁移中断）导致缺数后无自愈机制。新增 ensureBuiltinModels() 幂等自愈——①Install.php install()/upgrade() 末尾兜底校验补齐；②模型列表接口（GET /models、GET /models/all）加载时检测清单缺失自动补齐（缺失才触发写操作，失败仅记日志不影响列表返回）。测试 4 用例（缺失补回/完整跳过/表缺失静默/列表接口自愈）。应用版本 2.7.1。 |
| 1.6.0 | 2026-08-15 | ①移除 AI 设置页面（settings.blade.php/路由/控制器已删除，设置功能合入模型管理，not-configured 引导指向模型管理）；②内置免费模型差异化同步：builtinModels() 从迁移文件提取为 ModelService 唯一权威定义（迁移文件复用），新增 syncBuiltinModels() 进行新增/更新/删除的差异化对比，暴露 `POST /models/sync-builtin` 端点；③模型管理页新增「刷新模型」按钮，前端调用同步接口后显示新增/更新/删除统计并重载表格。测试 6 用例（首次同步/幂等/字段更新/下线删除/默认保留/API端点）。路由缓存已清除，视图缓存已清理。 |
| 1.5.0 | 2026-08-15 | SSE keep-alive 心跳：ToolService 新增 onProgress 属性与 KEEPALIVE_INTERVAL=15，executeTool 接受可选 onProgress 回调，executeRunCommand/executePhpSandbox 轮询循环每 15 秒回调一次输出 keep-alive 事件，防止长工具执行（如 test）期间因无输出导致代理/浏览器空闲超时断开连接；Controller stream 回调增加 set_time_limit(0) 解除 PHP 执行时间限制；系统提示词补充超时/keep-alive/取消机制说明。 |
| 1.4.9 | 2026-08-15 | 工具执行取消机制：ToolService 新增 markCancel/isCancelled/clearCancel 静态方法（Redis 缓存跨进程标志），executeTool 接受可选 callId，executeRunCommand/executePhpSandbox 轮询循环顶部检测取消标志并 proc_terminate 终止子进程；新增 `POST /api/admin/cmspro/aidev/cancel-tool` 端点 + cancelTool 控制器；前端工具面板执行中显示红色「取消」按钮，点击写入取消标志，完成后移除；测试 5 用例（标记检测/命令取消/不匹配忽略/沙盒取消/标志清除）。回归 89 通过。 |
| 1.4.8 | 2026-08-15 | AI 助手自身应用写保护：①ToolService 新增 isSelfAppPath，file_write/file_delete 硬性拦截 app/Apps/CmsproAidev/ 下的所有写删操作（返回明确指引：自身功能调整需人工完成），防止 AI 破坏自己的工具体系；相似前缀应用（CmsproAidevXxx）不误伤；只读工具不受影响仍可读取自身参考；②file_write/file_delete 工具描述标注受保护目录；③系统提示词新增「写保护边界（强制）」与测试位置说明（测试在项目根 tests/Feature/，应用目录无 Tests 子目录，回应 list_directory("app/Apps/CmsproAidev/Tests") 报错——该目录本不存在）；④ToolPathResolveTest 原「项目目录内写放行」用例语义更新为「受保护应用写入被拦截」+ 新增普通应用目录放行用例；ToolEnvironmentTest 补建表与 3 个保护用例。回归 37/37 通过。 |
| 1.4.7 | 2026-08-15 | 工具环境适配修复（失败案例根因两类：实现缺陷 + AI 误导）：①run_command 由 Artisan::call 改为 proc_open 独立 CLI 进程（PHP_BINARY+artisan），修复 test/db:table 在 Web 环境报 argv/STDIN 缺失——stdin 关闭防交互挂起、普通 60s/test 300s 超时、64KB 输出截断、非 0 退出码保留输出、管道 drain 防输出丢失；②db_query 仅 SELECT 自动补 LIMIT，SHOW/EXPLAIN 不再被错误追加（修复 SHOW TABLES 语法错误）；sqlite_master 错误附带 MySQL 方言修正提示；③系统提示词新增「环境约束与工具边界」：MySQL 方言约束（SHOW TABLES/SHOW CREATE TABLE）、Laravel 11+ 结构差异（无 Handler/RouteServiceProvider/Kernel）、访问不确定路径前必须先确认存在；工具描述同步更新。新增 ToolEnvironmentTest（5 用例）；MySQL 环境实测 SHOW TABLES 299 表成功、方言提示生效、migrate:status 无 argv 错误；回归 33/33 通过。 |
| 1.4.6 | 2026-08-15 | 三项交互优化：①文件编辑弹窗改用 Ace 编辑器（复用 CmsproFlow 的 ace.js 资源，monokai 主题 + getAceMode 按扩展名映射 20 种语法模式，弹窗关闭销毁实例）；②模型选择器只显示模型名称（去掉 provider/model 后缀）；③工具调用轮次超限时错误条右侧渲染「继续 + 6秒倒计时 + 取消」操作区——倒计时归零自动发送「继续」推进对话，手动/取消均可，sendMessage 支持 forceMessage 程序化传参（不清空输入框草稿）。浏览器实测：模型选项纯名称、Ace 弹窗行号/JSON 高亮/模式映射正确、倒计时递减/取消生效，回归 21/21 通过。 |
| 1.4.5 | 2026-08-15 | 折叠时间线 1:1 复刻 TraeWork：①思考节点（.tl-thinking）——进行中一行「💡 思考中 Ns」+ spinner + 秒级计时器，思考文本流式写入展开 body；被工具打断/正文开始/流结束自动折叠为「💡 已思考 N 秒」（collapseThinking 停表移除 spinner），点击 > 回看全文（toggleThinkingNode）；②工具面板——tool_call 时展开显示参数，tool_result 后自动折叠为一行摘要（标题更新为完成态文案如「已读取 xxx.php · N 行」），点击展开参数/结果；③历史回填——思考渲染为折叠「已思考」节点、工具面板默认折叠；④移除上一版 timeline-thinking 平铺样式与 lastTimelineType/segmentThinking 状态机（由折叠节点天然分段取代）。浏览器实测折叠渲染（已思考 8 秒 / 已读取 manifest.json · 214 行 完成 / 正文居后）正确，无 JS 报错，回归 21/21 通过。 |
| 1.4.4 | 2026-08-15 | 活动时间线交错流式：思考片段与工具面板统一进 .tool-calls-container 时间线按到达顺序交错渲染（旧版顶部思考面板+中部工具堆叠已移除），正文置于时间线之后；lastTimelineType/segmentThinking 状态机实现思考按工具打断自动分段、整段累计刷新（修复段落文本覆盖丢失）；历史回填 thinking 作为时间线首条目、restoreToolPanels 向已有容器追加面板；计划卡片插入点简化。浏览器实测两段思考+工具交错排列、分段完整、正文居后，无 JS 报错，回归 21/21 通过。 |
| 1.4.3 | 2026-08-15 | 会话-模型联动：切换会话时自动选中该会话使用的模型（selectSession 新增 syncModelBySession，同步 #modelSelector/currentModelId 并刷新 Layui 渲染与图片上传按钮）；会话未记录模型或模型已禁用时保持当前选择。浏览器实测双向切换、可重复联动、禁用模型兜底均通过，无 JS 报错。 |
| 1.4.2 | 2026-08-15 | 无感流式错误处理：①前端 showStreamError——SSE error 事件/非 200 响应/网络错误均在当前流式气泡内原位渲染错误提示条（幂等），finalizeStream 错误场景跳过 loadHistory 避免 DOM 重建冲掉错误条；②非 200 响应解析 JSON 错误体原位提示（401 登录过期提示），移除 fallbackChat 降级重发（消除二次失败与气泡闪烁）；③后端错误落库——emitTypedSse 新增 $streamError 引用参数捕获流中错误，落库条件扩展（无内容纯错误也落库），错误以引用块追加到 content 尾部，历史回填与实时渲染一致。测试：StreamErrorHandlingTest 2 用例（错误透传+落库、部分内容与错误块共存），相关回归 54/54 通过。 |
| 1.4.1 | 2026-08-15 | 修复路径解析缺陷：选中项目时 list_directory("app/Apps") 误报「目录不存在或路径非法」。根因——`app/Apps`（不带尾斜杠）未命中 `app/Apps/` 前缀规则走项目目录优先分支，首个候选（项目目录/app/Apps）不存在但被「父目录放行」分支（file_write 新建场景设计）提前返回，真实存在的项目根候选被跳过。修复：①`app/Apps` 精确值也强制按项目根解析；②候选遍历改为两轮——先遍历全部候选返回真实存在的路径，均不存在时才放行第一个父目录合法的候选（file_write 新建/冷启动语义保留）。测试：ToolPathResolveTest 5 用例（不带斜杠回退、带斜杠、项目内优先、冷启动放行、项目内新建放行）。 |
| 1.4.0 | 2026-08-15 | SOLO 模式深度对齐 Trae SOLO（应用 2.4.0）：①任务计划机制——todo_write 工具（全量覆盖、校验 ≤20 项）+ plan_update SSE 事件 + conversations.plan 持久化 + 计划卡片实时渲染与历史回填；②结构化工具日志——tool_logs 表替代 Markdown 拼接，tool-logs 批量查询 API，历史回填活动流与实时渲染完全一致；③行级 Diff——DiffService（LCS + SplFixedArray，2000 行降级保护）、file-changes/{id}/diff API、报告卡片行数统计（lines_added/lines_deleted）；④真停止——ignore_user_abort + connection_aborted 轮询，断开即停（不再继续调用上游/执行工具/写文件）。迁移：2026_08_15_000002_solo_alignment（plan 字段 + tool_logs 表 + 行数列）。测试：DiffServiceTest 7 + SoloAlignmentApiTest 9（todo_write 校验、tool_logs 落库与分组查询、diff API、plan 持久化）。 |
| 1.3.0 | 2026-08-15 | 新增 SOLO 模式（应用 2.3.0）：流式思考过程实时显示（兼容 reasoning_content/reasoning）；工具调用活动时间线（图标+动词+目标+执行状态+结果详情）；任务完成报告卡片（文件清单+工具统计）；文件变更撤销/重做/保存体系（file_changes 表 + FileChangeService + 6 个 API）；summary/file_changes SSE 事件与 [DONE] 延迟发送；历史加载后报告卡片批量回填（findMsgEl 兼容流式 id 与 data-msg-id 定位）。测试：FileChangeServiceTest 7 用例 + FileChangeApiTest 5 用例（路由→控制器→服务贯通、undo→redo→accept 全链路、批量查询分组、未认证拦截）。 |
| 1.2.0 | 2026-08-14 | 资源体系更新（应用 2.2.0）：内置规则新增 CMSPRO.md（共 3 条）；内置技能新增 app-maintenance / app-technical-analysis / laravel-testing（共 29 条）；doc/ 目录同步 CmsPro-v5-应用开发文档、应用视图规范、CMSPRO-UI开发规范三份开发文档；工具调用能力扩充至 11 个（新增 file_delete、parse_file、php_sandbox、http_request、db_query）；brainstorming 技能做 Web 环境适配（移除本地服务器视觉伴侣依赖）。同日优化验证：工具路径解析三级规则（项目目录/无项目回退 app/Apps 根/新项目冷启动）；parse_file 新增 PHP 文件结构解析；php_sandbox 使用 PHP_BINARY 规避 Web 环境 PATH 缺失；思考过程流式解析兼容 reasoning_content 与 reasoning 双字段（非流式同步返回并持久化 thinking）。再次修复对话实测缺陷：路径解析重构为读写分级（只读工具开放项目根、写工具锁定 app/Apps）；支持 Windows 绝对路径与相对路径两级回退；docs/ 自动映射应用内文档副本；file_search/code_search 搜索根自动扩大并排除 vendor 等目录；冷启动支持创建全新应用目录树；run_command 白名单扩充至 19 个（新增 optimize:clear/about/event:list/schedule:list）。 |
| 1.1.0 | 2026-08-12 | 文档审查更新：更新目录结构（新增 Models/Services/Rules/Skills/Sql）；补充数据库表（会话表、模型配置表、规则表、技能表）；更新路由清单（移除已废弃的向导生成页面，补充会话/模型/规则/技能/文件/Artisan/上传等 API）；补充模型管理页面说明；内置技能数量更新为 26 条；补充工具调用能力（function calling）说明。应用版本 2.0.1 |
| 1.0.0 | 2026-06-26 | 初始文档版本（对应应用 1.0.0） |
