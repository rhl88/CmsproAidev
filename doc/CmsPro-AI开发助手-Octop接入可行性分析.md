# CmsPro AI开发助手接入腾讯云 Octop 可行性分析报告

> 版本：1.0.0 | 日期：2026-10-21
> 分析对象：CmsproAidev v2.11.8（应用 ID：`cmspro.aidev`）× [TencentCloud/Octop](https://github.com/TencentCloud/Octop)（v1.0.2，MIT 协议）
> 报告性质：技术可行性分析（评审用，未涉及代码改动）

---

## 一、结论摘要

**CmsproAidev 可以接入 Octop，存在三条技术上可行的路径**，方向与代价各不相同：

| 路径 | 方向 | 通道 | 工程量（估算） | 推荐度 |
|------|------|------|------|------|
| 路径一 · 工具增强 | CmsproAidev → Octop | HTTP（MCP 网关） | 小（1-2 人天） | ★★★ 建议起步 |
| 路径二 · 引擎替换 | CmsproAidev → Octop | HTTP（WebSocket API） | 大（8-12 人天） | ★★ 长期方案 |
| 路径三 · 反向委派 | Octop → CmsproAidev | stdio（ACP JSON-RPC） | 中（4-6 人天） | ★★★ Octop 官方机制 |

三条路径可独立实施、互不冲突；CMSPRO 侧改动全部可收敛在 `app/Apps/CmsproAidev/` 白名单内。前置条件：需自托管部署 Octop（Python 3.12+），路径三要求与 CMSPRO 同机部署。

---

## 二、双方架构现状

### 2.1 CmsproAidev（CMSPRO 侧）

**形态**：CMSPRO v5 应用（PHP >= 8.1 / Laravel），运行于后台 `auth:admin` 体系内。

**Agent 引擎（自研）**：核心位于 [AidevService.php](../Services/AidevService.php) `chatStream()`（L797 起）：

- OpenAI 兼容流式 API + Function-Call 多轮工具循环（`maxToolRounds` 限次，默认 10）；
- Auto Mode（`modelId=0`）多候选模型自动换模重试（429/402/503）；
- SSE 输出通道：`POST /admin/cmspro/aidev/api/chat/stream`，事件类型含 `thinking` / `content` / `tool_call` / `summary` / `error` 等；
- 对话入口：`Routes/admin_api.php`，会话/检查点/审批/文件变更均有独立 REST 端点。

**工具体系（18 个）**：定义于 [ToolService.php](../Services/ToolService.php)，含 `file_read` / `file_write` / `edit_file` / `code_search` / `php_sandbox` / `run_command`（36 个 Artisan 白名单命令）/ `db_query` / `generate_image` / `fetch_page` / `todo_write` / `ask_user` / `Task`（内部子代理，经 `SubAgentService` 同模型跑子任务）等；支持 confirm 审批模式（`/tools/{id}/approve` + 轮询状态）。

**上下文体系**：系统提示词（CMSPRO 开发规范）+ 3 规则 + 29 技能 + 场景化智能体（`Agent` 模型）+ 提炼式记忆（`Memory`）+ 会话检查点（`Checkpoint`）。

**协议能力现状**：**无 MCP、无 ACP、无 A2A**。外部集成点仅有三类：OpenAI 兼容模型渠道（`ModelConfig`）、搜索服务（Tavily/SearXNG，`WebSearchService`）、图片生成。子代理 `Task` 工具为进程内同模型调用，非外部 agent 协议。

### 2.2 Octop（腾讯云侧）

**形态**：自托管多用户多智能体 AI 助手平台（Python 3.12+ / FastAPI，单进程架构，数据落 `~/.octop/`）。Agent 运行时为子项目 octop-harness，网关为 octop-gateway。

**对外协议（接入面）**：

| 通道 | 协议 | 说明 |
|------|------|------|
| HTTP API | JWT Bearer（默认 24h）+ REST | 会话/历史/工作区/专家管理全覆盖；对话主端点为 **WebSocket**：`/api/agents/{id}/chat/ws`，客户端发 `user_turn` 帧，收流式 chunk 至 `done`；HITL 审批恢复走 SSE |
| MCP 网关 | Streamable HTTP + JWT | `/api/mcp/agents` 暴露 3 个 MCP 工具：`list_octop_experts` / `call_octop_expert`（开启隔离专家会话，返回 `thread_id` 可续接）/ `resume_octop_expert` |
| ACP（出站） | stdio JSON-RPC | Octop 专家经 `acp_runner` 工具委派外部编码 agent；内置 runner：opencode / codebuddy / claude_code / codex / kimi_code / cursor_cli / pi；**支持自定义 runner**（控制台 `/acp` 页配置 command + args） |
| ACP（入站） | stdio JSON-RPC | `octop acp --agent <id>` 把专家暴露为 ACP 服务器（供 Zed 等 IDE 驱动） |

**工作区机制**（关键）：专家工作区默认 `~/.octop/agents/<id>/`，**创建专家时 `workspace_dir` 可覆盖**；backend 可插拔（本地 filesystem / local_shell、Docker 沙箱、COS/S3、PostgreSQL）；Linux + bwrap 时有命令沙箱。这意味着**可以让 Octop 专家直接在 CMSPRO 项目目录内工作**。

**上下文体系**：AGENTS.md / SOUL.md / skills（Claude Code 风格 markdown 体系）、MEMORY.md 分层记忆、MBTI 人格、HITL 工具审批、tool guard shell 规则（YAML 可配）。

### 2.3 架构对照

| 维度 | CmsproAidev | Octop |
|------|-------------|-------|
| 语言/运行时 | PHP 8.1+ / Laravel | Python 3.12+ / FastAPI |
| Agent loop | 自研（AidevService 内多轮 Function-Call） | octop-harness |
| 规则/技能形态 | markdown 规则 + SKILL.md 技能（数据库存储） | AGENTS.md + skills/SKILL.md（文件系统） |
| 审批机制 | confirm 工具审批 + 前端轮询 | HITL 审批 + tool guard |
| 会话持久化 | MySQL（Session/Conversation/Checkpoint） | SQLite/PostgreSQL + sessions JSONL |
| 部署位置 | CMSPRO Web 服务内 | 独立进程（`octop run`），需单独部署 |

---

## 三、接入路径分析

### 3.1 路径一：工具增强（call_octop_expert）

**目标**：CMSPRO 的 AI 助手在对话中可把子任务委派给 Octop 专家（浏览器自动化、通用研究、长任务），作为现有 `Task` 子代理的"外部版"。

**数据流**：

```mermaid
flowchart LR
    A[CmsproAidev agent loop] -->|Function-Call: call_octop_expert| B[ToolService 执行分支]
    B -->|HTTP: JWT 登录 + Streamable HTTP| C[Octop MCP 网关 /api/mcp/agents]
    C --> D[Octop 专家会话 call_octop_expert]
    D -->|结果文本 / thread_id 续接| B
    B -->|工具结果回注消息循环| A
```

**CMSPRO 侧改动清单**（均在应用白名单内）：

1. `Services/ToolService.php`：新增 `call_octop_expert` 工具定义与执行分支；
2. 新增 `Services/Octop/McpGatewayClient.php`：JWT 登录、专家列表、会话调用/续接（HTTP 客户端用 Laravel `Http` facade 即可，无需新依赖）；
3. 设置项：Octop 服务地址、账号（密码建议 Laravel Crypt 加密存储，参照 API Key 处理方式）；
4. `Tests/`：`Http::fake()` 模拟网关的单元/功能测试；
5. `doc/` 三类文档同步更新。

**优点**：不动 agent loop、无 WebSocket/stdio 依赖、跨机部署即可（HTTP）、失败可静默降级为普通工具缺失。**局限**：CmsproAidev 的 18 工具体系不变，Octop 仅充当"可调用的外部专家"，并非引擎级接入。

**工程量估算**：1-2 人天（含测试与文档）。

### 3.2 路径二：引擎替换（WebSocket API 桥接）

**目标**：后台"对话开发"页面底层 agent 引擎可选 Octop 专家（模型管理中出现"Octop 专家"类型条目），自研 PHP loop 保留为默认引擎。

**数据流**：

```mermaid
flowchart LR
    A[前端 SSE /chat/stream] --> B[AidevService::chatStream 引擎路由]
    B -->|默认| C[自研 PHP agent loop 现状不变]
    B -->|选择 Octop 专家| D[Octop 桥接服务]
    D -->|JWT + WebSocket user_turn 帧| E[Octop 专家 /chat/ws]
    E -->|流式 chunk / HITL 审批帧| D
    D -->|事件映射: SSE thinking/content/tool_call| A
```

**关键技术点**：

1. **事件映射**：Octop WebSocket chunk → CmsproAidev SSE 事件（`thinking`/`content`/`tool_call`/`error`），需逐类对齐；
2. **文件落点**：Octop 专家创建时将 `workspace_dir` / `root_dir` 覆盖为 `E:/wwwroot/cmspro/code/app/Apps/{目标应用}`，agent 的文件读写直接落 CMSPRO 项目目录；CMSPRO 开发规范平移至专家的 AGENTS.md / skills（两边 markdown 体系概念同构，迁移映射自然）；
3. **会话映射**：`Session` ↔ `thread_id`（`GET /sessions`、`POST /sessions` 已有 REST 支持）；
4. **审批映射**：Octop HITL（`hitl/resume` SSE 端点）↔ CmsproAidev confirm 审批（`/tools/{id}/approve` + 轮询）；
5. **依赖**：PHP WebSocket 客户端库（如 textalk/websocket）；**应用级 composer 依赖机制需先查《CmsPro-v5-应用开发文档》确认声明方式**，框架级 `composer.json` 为保护区不可改动。

**CMSPRO 侧改动清单**：新增 `Services/Octop/ApiClientService.php`（JWT + WS 客户端 + 事件转换）、`AidevService` 引擎路由、`ModelConfig` 或独立设置承载"Octop 专家"条目、会话/审批映射层、前端兼容（SSE 事件不变则前端零改动）、测试与文档。

**风险**：

- **安全模型不对齐（最大风险）**：Octop 专家的 `execute` 是通用 shell，不识别 CmsproAidev 的写入范围锁（`app/Apps/`）与 Artisan 白名单；需在 Octop 侧用 tool guard 规则（YAML）+ 技能约束重建安全边界，属运维配置而非代码；
- **会话/记忆双轨**：两边各有 checkpoint/记忆体系，需明确 source of truth；
- WS 客户端库依赖与 PHP-FPM 长连接占用（SSE 期间 worker 被占用，与现状 `chatStream` 行为一致，无恶化）。

**工程量估算**：8-12 人天（含测试、文档与联调）。

### 3.3 路径三：反向委派（ACP 自定义 runner）

**目标**：Octop 用户在聊天中委派"CMSPRO 应用开发"任务，Octop 专家经 `acp_runner` 调用本机 CmsproAidev 执行；CmsproAidev 内部 agent loop 与安全边界完全不变。

**数据流**：

```mermaid
flowchart LR
    A[Octop 专家聊天] -->|acp_runner 工具: action=start| B[Octop 启动子进程: php artisan aidev:acp]
    B -->|ACP stdio: initialize / session/new / session/prompt| C[CmsproAidev ACP 服务器<br>Console/Commands/AcpServerCommand]
    C -->|内部调用 AidevService::chatStream| D[现有 PHP agent loop<br>18 工具 / 白名单 / 审批]
    C -->|session/update 流式通知| B
    C -->|permission 请求: ask_user / confirm| B
    B -->|审批选项呈现于 Octop 聊天| A
```

**关键技术点**：

1. **ACP 协议层（PHP）**：应用内新增 artisan 命令 `aidev:acp`，实现 JSON-RPC over stdio 循环（`initialize` / `session/new` / `session/prompt` / `session/update` 通知 / `permission` 请求），PHP CLI + `STDIN`/`STDOUT` 常驻进程可实现，需 bootstrap Laravel；
2. **桥接**：`AidevService::chatStream()` 返回的 Generator 事件（SSE 字符串）解析后转 ACP `session/update` 通知；`ask_user` / confirm 审批映射为 ACP `permission` 请求（Octop 聊天中呈现选项，经 `action=respond` 回传）；
3. **Octop 侧配置**：控制台 `/acp` 页添加自定义 runner——`command=php`，`args=[<artisan路径>, aidev:acp]`（官方文档明确支持，需重启 `octop run` 生效）；
4. **部署约束**：runner 为本地子进程，**Octop 必须与 CMSPRO 同机**（或至少与 PHP CLI 可达）。

**优点**：Octop 官方机制（CodeBuddy / Claude Code 同款路径）、CmsproAidev 内部安全边界（写入范围、Artisan 白名单、审批）完整保留、会话各自独立无双轨问题。

**工程量估算**：4-6 人天（ACP 协议层约数百行 + 桥接 + 测试）。

### 3.4 不推荐方案及原因

| 方案 | 原因 |
|------|------|
| PHP `proc_open` 起 `octop acp` 做 stdio 客户端桥接 | PHP-FPM 短生命周期与长驻 ACP 会话进程冲突，需常驻 worker 维护子进程与跨请求会话状态，复杂度高且与 Web 服务禁令精神相悖 |
| 用 MCP server 方式承载完整 agent 委派 | MCP 工具模型面向无状态调用，会话型 agent 委派需自建会话状态层；ACP runner 即为此场景设计，属重复造轮子 |
| Octop 作为"模型渠道"加入 ModelConfig | Octop 不暴露 OpenAI 兼容 API，无法套用现有 `api_base + api_key + model` 渠道模型 |

---

## 四、关键差异与风险清单

| # | 风险/差异 | 影响路径 | 缓解措施 |
|---|-----------|----------|----------|
| 1 | Octop 部署成本（Python 3.12+ 自托管） | 全部 | 复用现有服务器；Windows 下 filesystem backend 可用（bwrap 沙箱等 Linux 特性不可用，影响有限） |
| 2 | 安全模型不对齐（execute 通用 shell vs 白名单） | 路径二 | Octop 侧 tool guard YAML + 技能约束重建边界；或仅在受控环境启用该引擎 |
| 3 | 应用级 composer 依赖机制待确认 | 路径二 | 开工前查《CmsPro-v5-应用开发文档》应用级依赖声明方式 |
| 4 | WS/SSE 事件映射遗漏（HITL、steer、turn 生命周期帧） | 路径二 | 以 `/api/agents/{id}/sessions/{thread_id}/history` 与轨迹端点为对账依据补齐映射 |
| 5 | ACP 协议演进风险 | 路径三 | 锁定 octop-harness `[acp]` 版本；协议层独立成类便于跟进 |
| 6 | 同机部署约束 | 路径三 | 文档明确标注；跨机场景改走路径一/二 |
| 7 | 双系统会话/记忆数据一致性 | 路径二 | 明确 CMSPRO 为 source of truth，Octop thread 仅作运行载体 |

---

## 五、框架合规性检查（CMSPRO 白名单）

- 三条路径的 CMSPRO 侧改动点（新增 Service、Console 命令、工具定义、设置项、Tests、doc 同步）全部位于 `app/Apps/CmsproAidev/` 内，**不触碰保护区**；
- 不涉及系统路由/中间件/迁移外目录；数据库如需新表（如 Octop 连接配置）遵循 `app_cmspro_aidev_` 前缀与幂等迁移规范；
- 不自建 Web 服务：路径一/二为出站 HTTP 调用，路径三为 artisan CLI 进程，均合规；
- 开发时同步更新 `doc/` 三类应用文档与本报告版本历史。

---

## 六、结论与建议

1. **可以接入**。Octop 提供的三条官方通道（MCP 网关、HTTP/WebSocket API、ACP 自定义 runner）覆盖了"CmsproAidev 调用 Octop"与"Octop 调度 CmsproAidev"两个方向。
2. **建议演进顺序**：路径一（1-2 人天，快速验证 Octop 能力与运维成本）→ 评估收益后决定是否投入路径三（让 Octop 生态调度 CMSPRO 开发）或路径二（深度引擎化，收益最大但改造与安全治理成本最高）。
3. **路径二启动前**必须先完成两项前置确认：应用级 composer 依赖机制；Octop 侧 tool guard 安全边界配置方案。
4. 本报告仅分析未改代码；正式开发时按《app-technical-analysis》《laravel-testing》技能流程执行（设计确认 → TDD → 测试全绿 → 文档同步）。

---

## 七、参考资料

**CMSPRO 侧（本地）**：

- [CmsPro-AI开发助手应用文档](CmsPro-AI开发助手应用文档.md)（v1.11.6）
- [CmsPro-AI开发助手-扩展指南](CmsPro-AI开发助手-扩展指南.md)
- [AidevService.php](../Services/AidevService.php) `chatStream()` L797 起（agent loop）
- [ToolService.php](../Services/ToolService.php)（18 工具定义）
- [Routes/admin_api.php](../Routes/admin_api.php)（API 全景）

**Octop 侧（官方仓库）**：

- README（架构、功能、部署）：https://github.com/TencentCloud/Octop
- ACP 协议与 runner：https://github.com/TencentCloud/Octop/blob/main/docs/acp.md
- HTTP API（JWT / WebSocket 对话 / MCP 网关）：https://github.com/TencentCloud/Octop/blob/main/docs/api.md
- 工作区与 backend 机制：https://github.com/TencentCloud/Octop/blob/main/docs/agent-backend-file-io.md

---

## 八、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-10-21 | 初版：三条接入路径可行性分析 |
