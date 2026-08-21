# AI开发助手应用文档

## 元信息

- 应用 ID：`cmspro.aidev`
- 文档版本：1.11.1
- 应用版本：2.11.1
- 依赖：PHP >= 8.1 / CmsPro >= 5.0.0

## 官方地址

https://www.cmspro.cn/apps/cmspro.aidev

## 应用概述

AI开发助手是 CmsPro v5 的内置开发工具应用，通过与 AI 对话为开发者生成符合 CmsPro 规范的应用代码。核心能力包括：

- **对话开发**：在项目上下文中与 AI 自由对话，AI 自动解析代码并写入文件（SSE 流式响应 + Markdown 渲染 + 代码高亮）
- **工具体系**：18 个 AI 调用工具——文件读写/局部编辑/行号分页、语法检查、正则与通配搜索、任务清单、图片生成、模拟浏览器抓取等，confirm 工具支持人工审批；run_command 白名单覆盖 36 个 Artisan 命令（迁移/缓存/测试/只读调试/队列运维）
- **文件安全**：写入范围限制在 `app/Apps/` 目录，已有文件自动备份，支持撤销/重做
- **模型管理**：内置 20 个免费模型（Kilo/Zen 渠道），支持自定义模型、渠道用量统计
- **联网搜索**：独立搜索设置（Tavily/SearXNG），对话开启联网后 AI 自动调用 search_web 获取最新信息
- **规则与技能管理**：内置 3 条行为规则与 29 个技能，支持自定义扩展
- **数据层扩展**：会话记忆（qa/summary + 向量 embedding）、子代理任务状态机、工具启用设置
- **SOLO 深度对齐（2.11.0）**：场景化智能体（含 Code Review 专入口）、会话级检查点整体还原、@文件附加上下文、代码符号索引、AGENTS.md 目录级规则、真实预览 + 控制台日志、指令模板（/ 命令）、Git 工作树隔离（分支徽标）、记忆库透明化管理
- **提炼式记忆（2.11.1）**：每轮对话由模型提炼稳定事实/偏好/决策入库（替代原文全量落库），每会话上限 200 条自动淘汰最旧，双层去重，失败静默降级

## 目录结构

```
CmsproAidev/
├── Install.php              # 应用安装器（自包含建表与种子，17 张表 + 3 规则 + 29 技能 + 内置智能体/指令模板）
├── manifest.json            # 应用清单（id/name/version/依赖/菜单/权限）
├── Models/                  # Eloquent 模型（Project/Session/Conversation/ModelConfig/...）
├── Services/                # 服务层（AidevService/ToolService/FileChangeService 等）
├── Controllers/             # 控制器（后台 API 与页面）
├── Views/                   # 视图（对话开发/模型管理/搜索设置/规则技能管理页面）
├── Rules/                   # 内置规则内容（安装时导入）
├── Skills/                  # 内置技能内容（安装时导入，每技能一个目录含 SKILL.md）
├── Assets/                  # 前端静态资源
└── doc/                     # 应用文档
```

## 文档引用

- [CmsPro-AI开发助手应用文档](doc/CmsPro-AI开发助手应用文档.md)：完整功能、数据库表结构、API 与版本历史
- [CmsPro-AI开发助手-扩展指南](doc/CmsPro-AI开发助手-扩展指南.md)：服务层调用、模型引用、二次开发指引
- [CmsPro-AI开发助手-使用指南](doc/CmsPro-AI开发助手-使用指南.md)：安装、配置与日常使用说明
