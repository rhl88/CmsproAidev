# AI开发助手 应用文档

> 应用ID：`cmspro.aidev` | 文档版本：1.16.0 | 应用版本：2.20.0 | 依赖：PHP ≥ 8.1, CmsPro ≥ 5.0.0（可选依赖应用：AI基座 `cmspro.aibase`，用于统一提供模型与密钥）

- 官方地址：https://www.cmspro.cn/apps/cmspro.aidev
- 本应用是 CmsPro v5 的内置 AI 开发工具，通过 AI 对话生成符合 CmsPro 规范的应用代码，基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

AI开发助手是 CmsPro v5 的内置开发工具应用，通过与 AI 对话为开发者生成符合 CmsPro 规范的应用代码。核心能力包括：

- **对话开发**：在项目上下文中与 AI 自由对话，AI 自动解析代码并写入文件（SSE 流式响应 + Markdown 渲染 + 代码高亮）
- **工具体系**：18 个 AI 调用工具——文件读写/局部编辑/行号分页、语法检查、正则与通配搜索、任务清单、图片生成、模拟浏览器抓取等，confirm 工具支持人工审批；run_command 白名单覆盖 36 个 Artisan 命令（迁移/缓存/测试/只读调试/队列运维）
- **文件安全**：写入范围限制在 `app/Apps/` 目录，已有文件自动备份，支持撤销/重做
- **模型管理**：AI 能力由「AI基座」统一提供——读到模型列表时**自动同步**基座语言模型（无需手动点同步），密钥、供应商、路由均在基座管理；「AI 基座设置」按钮直达基座默认模型页，未安装基座时提示安装；同时保留本应用自建模型（直连 API 地址与密钥）
- **联网搜索**：独立搜索设置（Tavily/SearXNG），对话开启联网后 AI 自动调用 search_web 获取最新信息
- **规则与技能管理**：内置 3 条行为规则与 29 个技能，支持自定义扩展
- **MCP 服务端（2.12.0）**：把 15 个工具（低风险只读 / 中风险沙箱执行 / 高风险确认门）以 Streamable HTTP 反向暴露给外部 AI 工具（WorkBuddy 连接器 `cmspro-aidev` 等），凭据×工具权限矩阵、IP 白名单、限流、审计落库，详见后台「MCP 服务」页与 `doc/CmsPro-AI开发助手-MCP服务端与WorkBuddy连接器设计方案.md`
- **数据层扩展**：会话记忆（qa/summary + 向量 embedding）、子代理任务状态机、工具启用设置
- **SOLO 深度对齐（2.11.0）**：场景化智能体（含 Code Review 专入口）、会话级检查点整体还原、@文件附加上下文、代码符号索引、AGENTS.md 目录级规则、真实预览 + 控制台日志、指令模板（/ 命令）、Git 工作树隔离（分支徽标）、记忆库透明化管理
- **提炼式记忆（2.11.1）**：每轮对话由模型提炼稳定事实/偏好/决策入库（替代原文全量落库），每会话上限 200 条自动淘汰最旧，双层去重，失败静默降级

## 2. 应用截图

> 截图来源：[官方应用页 · cmspro.aidev](https://www.cmspro.cn/apps/cmspro.aidev)（官网标注 v2.11.13）。每次发布与更新必须核对本节截图与官网「应用截图」是否一致，不一致时以官网为准同步更新。

![应用截图 1](https://www.cmspro.cn/uploads/2026/08/21/Ru0UxME0dQbIjLIDuHoIypER5ceEMMfN7N8HAl1g.png)

![应用截图 2](https://www.cmspro.cn/uploads/2026/08/21/P8ioWGN4DVHjx5EjoNcXzGBkbYGOTZPhYXATaTu9.png)

![应用截图 3](https://www.cmspro.cn/uploads/2026/08/21/Xt1IB641BA4P11v4U2JJErnDNChx1ocmgdHnrQrP.png)

![应用截图 4](https://www.cmspro.cn/uploads/2026/08/21/PDhCZxQt9oEDHlzpsg0EkLgQYSSt8aVodjy1TqI9.png)

![应用截图 5](https://www.cmspro.cn/uploads/2026/08/21/cIbtJvXVM8IHzEf1Mfeeq6Ytux3dgTWYbHMiDh6M.png)

![应用截图 6](https://www.cmspro.cn/uploads/2026/08/21/YHdTsxsc3GgiC8A7STINZVfVwt4JUAEN7bEUqzmj.png)

![应用截图 7](https://www.cmspro.cn/uploads/2026/08/21/5xSVB7Z8f8N9TNujfUMWM6QsIwnu33ivDTWsjctv.png)

![应用截图 8](https://www.cmspro.cn/uploads/2026/08/21/lTLkVCNddgXlkVf15aSGOccLqxmrjh05J1YO3eyE.png)

![应用截图 9](https://www.cmspro.cn/uploads/2026/08/21/gFcVRHpVlcAsD0q9WfnFXt8g3bZq9XzmxrgaL96O.png)

![应用截图 10](https://www.cmspro.cn/uploads/2026/08/21/DsSHfqgQnjn6kdchDCCqlcO5odAjp5nrot4xKBgy.png)

![应用截图 11](https://www.cmspro.cn/uploads/2026/08/21/er38ixkRDtbdd8YR9r0wjAlF3EXJTR4HfpqUx1ln.png)

## 3. 目录结构

```
CmsproAidev/
├── Assets/                    # 前端静态资源（高亮、Markdown 渲染等）
├── Config/                    # 应用配置默认值
├── connector/                 # WorkBuddy 连接器元数据（mcp.json / token-schema / 连接器技能）
├── Console/Commands/          # Artisan 命令（记忆提炼 ExtractMemoryCommand 等）
├── Controllers/
│   ├── Admin/                 # 后台控制器（业务入口、Api 子目录为后台接口）
│   └── Mcp/                   # MCP 服务端对外控制器（Streamable HTTP）
├── Models/                    # Eloquent 模型（Project/Session/Conversation/ModelConfig/McpKey 等）
├── Routes/                    # 路由（admin / admin_api / mcp_api）
├── Rules/                     # 内置行为规则内容（安装时导入）
├── Services/
│   ├── Mcp/                   # MCP 客户端与工具服务
│   ├── McpServer/             # MCP 服务端（工具注册、权限矩阵、审计、限流）
│   ├── Tools/                 # 18 个 AI 调用工具实现（文件/搜索/命令/网页等）
│   └── ...                    # 服务层（AidevService / ToolService / FileChangeService 等）
├── Skills/                    # 内置技能内容（每技能一个目录含 SKILL.md，安装时导入）
├── Support/                   # 支撑组件（模型重试、工具路径解析等）
├── Tests/                     # 应用测试（Unit + Feature），打包时排除
├── Views/                     # 视图（对话开发/模型管理/搜索设置/MCP 服务等页面）
├── doc/                       # 应用文档
├── .exportignore              # 打包排除规则（.git/、Tests/）
├── icon.svg                   # 应用图标
├── Install.php                # 应用安装器（建表与种子：17 张表 + 规则 + 技能 + 智能体/指令模板）
├── ServiceProvider.php        # 入口：路由/视图/命令注册
├── manifest.json              # 应用清单（id/name/version/依赖/菜单/权限/运行时文件）
└── README.md                  # 本文件
```

## 4. 应用文档

| 文档 | 说明 |
|------|------|
| [doc/CmsPro-AI开发助手应用文档.md](doc/CmsPro-AI开发助手应用文档.md) | 完整功能、数据库表结构、API 与版本历史 |
| [doc/CmsPro-AI开发助手-使用指南.md](doc/CmsPro-AI开发助手-使用指南.md) | 安装、配置与日常使用说明 |
| [doc/CmsPro-AI开发助手-扩展指南.md](doc/CmsPro-AI开发助手-扩展指南.md) | 服务层调用、模型引用、二次开发指引 |
| [doc/CmsPro-AI开发助手-MCP服务端与WorkBuddy连接器设计方案.md](doc/CmsPro-AI开发助手-MCP服务端与WorkBuddy连接器设计方案.md) | MCP 服务端架构、工具分级、凭据权限矩阵与连接器接入设计 |
| [doc/CmsPro-AI开发助手-MCP客户端与工具服务拆分设计方案.md](doc/CmsPro-AI开发助手-MCP客户端与工具服务拆分设计方案.md) | MCP 客户端与工具服务的模块拆分方案 |
| [doc/CmsPro-AI开发助手-MCP服务功能验收报告.md](doc/CmsPro-AI开发助手-MCP服务功能验收报告.md) | MCP 服务功能验收项与结论 |
| [doc/CmsPro-AI开发助手-Octop接入可行性分析.md](doc/CmsPro-AI开发助手-Octop接入可行性分析.md) | Octop 接入的可行性评估 |
| [doc/CmsPro-AI开发助手-文档与规则同步指南.md](doc/CmsPro-AI开发助手-文档与规则同步指南.md) | 应用文档与内置规则/技能的同步维护约定 |
| [doc/CmsPro-v5-应用开发文档.md](doc/CmsPro-v5-应用开发文档.md) | 内置的 CmsPro v5 应用开发规范全文 |
| [doc/应用视图规范.md](doc/应用视图规范.md) | 内置的后台视图开发规范 |
| [doc/CMSPRO-UI开发规范.md](doc/CMSPRO-UI开发规范.md) | 内置的 UI 视觉与交互规范 |
| [doc/CMSPRO-v5-应用开发常见问题.md](doc/CMSPRO-v5-应用开发常见问题.md) | 内置的应用开发问题案例库 |

## 5. 验证

```bash
# 在 code 目录执行（应用级测试单独运行，不纳入框架回归）
php artisan test app/Apps/CmsproAidev/Tests

# 结果：462 passed, 1 skipped (1904 assertions)
```