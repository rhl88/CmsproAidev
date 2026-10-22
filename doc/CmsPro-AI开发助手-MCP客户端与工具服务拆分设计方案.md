# CmsPro AI开发助手 MCP 客户端与工具服务拆分设计方案

> 版本：1.1.0 | 日期：2026-10-21
> 设计对象：CmsproAidev v2.11.10（应用 ID：`cmspro.aidev`）
> 对应优化项：第 5 项（协议封闭 → MCP client 支持，🟡中）+ 第 6 项（ToolService/AidevService 巨型单文件拆分，🟢低）
> 报告性质：设计方案（评审用，经确认后实施）
> **实施状态：两项均已交付。** 第 6 项拆分见 v2.11.9 前的拆分提交；第 5 项 MCP MVP（Streamable HTTP）于 v2.11.10 交付，实现细节见《CmsPro-AI开发助手应用文档.md》「工具调用能力 → MCP 客户端（外部工具接入）」章节。与实际实现的差异：新增了「鉴权头掩码回显」与「工具发现自动补建 confirm 审批」两项管理端便利能力；stdio 传输仍为 Phase 2 未实现。

---

## 一、结论摘要（实施后回填）

| 设计项 | 核心内容 | 工程量（估算） | 实施结果 |
|------|------|------|------|
| 第 6 项 · 服务拆分 | ToolService（2711 行）/ AidevService（1649 行）按职责域拆为门面 + 协作类，**public API 全程不变** | 1-1.5 人天 | ★★★ 已交付（ToolService 2711→623 行门面 + 7 协作类；AidevService 1649→1419 行 + ModelRetryHandler） |
| 第 5 项 · MCP 客户端 | 自研轻量 MCP client（Streamable HTTP 传输 MVP），MCP 服务器工具经 `mcp__{server}__{tool}` 命名空间并入现有工具体系 | 2.5-3 人天（MVP） | ★★★ 已交付（v2.11.10，新增 50 用例全绿，全量回归 381 通过） |

**实施顺序：先拆分（第 6 项）、后 MCP（第 5 项）**——已按此执行，拆分提供了干净地基，MCP 接入收敛为「定义追加 + 一个前缀分支」的纯增量。

---

## 二、现状盘点（拆分与接入的起点）

### 2.1 ToolService.php（2711 行）职责分布

| 行区间 | 职责 | 规模 |
|------|------|------|
| L214-696 | `getToolDefinitions()`：18 个工具定义（内联数组） | ~480 行 |
| L697-758 | `executeTool()`：禁用检查 + 根路径解析 + `match` 分发 + 索引同步钩子 | ~60 行 |
| L171-213 | 工具设置：`needsApproval()` / `getDisabledToolNames()`（实例缓存） | ~40 行 |
| L825-1424 | 文件类执行器：search/read/write/edit/delete/list/parse/diagnostics + 路径安全（`resolveSecurePath` / `isSelfAppPath` / `isSensitiveFile`） | ~600 行 |
| L1198-1414 | 编辑模糊匹配链：`locateEditSpans` + 行 trim / 块锚定 / 空白归一 5 个策略方法 | ~220 行 |
| L1461-1576 | `code_search`（递归 + 索引联动） | ~115 行 |
| L1577-1687 | `run_command`（36 白名单命令） | ~110 行 |
| L1957-2078 | `fetch_page` + `htmlToMarkdown` | ~120 行 |
| L2396-2481 | `php_sandbox` | ~85 行 |
| L2482-2572 | `http_request` + `db_query` | ~90 行 |
| L776-824 / L2079-2230 | `Task` 子代理 / `todo_write` / `ask_user` | ~190 行 |
| L1884-1956 | `generate_image` + 附件路径 | ~70 行 |

**问题**：单文件承载定义、分发、7 类执行器、路径安全、模糊匹配 5 种职责；新增工具（尤其 MCP）将持续膨胀 `match` 分支与定义段。

### 2.2 AidevService.php（1649 行）职责分布

| 行区间 | 职责 | 规模 |
|------|------|------|
| L27-124 | 配置加载 / 工具过滤 | ~100 行 |
| L291-442 | 非流式 `chatLite` / `chat` / `finalizeWithoutTools` | ~150 行 |
| L443-497 + L1206-1257 + L644-796 | HTTP 发送 + 限流重试域（`waitForRpmSlot` / `isRateLimitError` / `parseRateLimitDetail` / `resolveRetryDelay` 等 9 方法） | ~400 行 |
| L797-1140 | `chatStream()`：agent loop 主链路 | ~344 行 |
| L1258-1386 | `processStreamRound()`：流轮次处理 | ~128 行 |
| L1424-1648 | 旧版文件生成（`parseGeneratedFiles` / `writeFiles`） | ~225 行 |

**问题**：限流重试域与对话主链路耦合；`chatStream` 单方法 344 行，是后续 MCP 工具轮询/审批集成的触碰点。

### 2.3 可复用的既有设施

- **表/模型模式**：`Install::createTables()` 统一建表（表前缀 `app_cmspro_aidev_`），`upgrade()` 处理增量升级；
- **敏感字段加密**：`SearchSetting::multi_keys` 用 `Crypt::encryptString`（MCP 服务器鉴权头可直接套用）;
- **管理界面样板**：`Views/Admin/search.blade.php`（多 Key 开关 + 列表交互）与 `SearchSettingApiTest` 测试模式；
- **后台任务**：`BackgroundJobLauncher` + Cache 参数中转（MCP 工具发现刷新可复用）；
- **审批体系**：`ToolSetting`（tool_name / enabled / approval_mode）+ confirm 审批流，MCP 工具可直接纳入。

---

## 三、设计一：MCP 客户端（优化点 5，MVP）

### 3.1 协议要点（MCP 2025-03-26 规范）

- **消息层**：JSON-RPC 2.0；生命周期为 `initialize` 握手 → `notifications/initialized` → 常规请求；
- **传输（MVP 采用）**：Streamable HTTP——单端点 `POST`，请求头 `Accept: application/json, text/event-stream`，响应为单 JSON 对象或 SSE 流（事件内即最终 JSON-RPC 响应）；会话经 `Mcp-Session-Id` 响应头建立；
- **工具发现**：`tools/list`（支持 `nextCursor` 分页）→ `{tools: [{name, description, inputSchema}], nextCursor}`；
- **工具调用**：`tools/call`（`{name, arguments}`）→ `{content: [{type: "text"|"image"|"resource", ...}], isError}`；协议错误走 JSON-RPC `error`，执行错误走 `isError: true`，两类错误分别处理；
- **stdio 传输**（`proc_open` 子进程，stdin/stdout 行式 JSON-RPC）：**列入 Phase 2**，MVP 不实现。

### 3.2 架构

```mermaid
flowchart LR
    subgraph 现有链路
        CTRL[AidevApiController<br/>chatStream] --> AIS[AidevService<br/>chatStream agent loop]
        AIS -->|tools 定义| TS[ToolService 门面]
        AIS -->|tool_call 分发| TS
    end
    subgraph 新增 MCP 域
        TS -->|mcp__ 前缀工具| MCS[McpClientService]
        TS -->|定义合并| MCS
        MCS --> HT[McpHttpTransport<br/>Streamable HTTP + SSE 解析]
        MCS --> M[McpServer 模型<br/>mcp_servers 表]
        HT --> EXT1[外部 MCP 服务器 A<br/>如 Octop /mcp/agents]
        HT --> EXT2[外部 MCP 服务器 B]
    end
    ADMIN[后台管理界面<br/>mcp.blade.php] --> M
    ADMIN -->|连接测试/工具发现| MCS
```

### 3.3 新增文件清单

| 文件 | 职责 |
|------|------|
| `Services/Mcp/McpClientService.php` | 门面：`listTools(McpServer)` / `callTool(McpServer, string, array)` / `testConnection(McpServer)`；封装 initialize 握手、会话管理（请求级持有 `Mcp-Session-Id`）、超时、错误归一化（统一返回 `['success' => bool, 'output'/'error' => ...]` 与现有工具结果同构） |
| `Services/Mcp/McpHttpTransport.php` | Streamable HTTP 传输：单次 `POST` → 按响应头分流（`application/json` 直解 / `text/event-stream` 逐事件解析取最终响应）；强制 `timeout`（Guzzle `connect_timeout` + `timeout`） |
| `Models/McpServer.php` | 模型：`mcp_servers` 表 |
| `Controllers/Admin/Api/McpServerApiController.php` | 管理端点：`GET/POST/PUT/DELETE mcp-servers` + `POST mcp-servers/{id}/test`（连接测试）+ `POST mcp-servers/{id}/sync`（工具发现，刷新 tools 缓存） |
| `Views/Admin/mcp.blade.php` | 管理界面：服务器列表 + 表单（传输类型/端点/鉴权头/超时/启用）+ 测试与发现按钮 + 已发现工具预览 |
| `Routes/admin_api.php` | 追加路由（`auth:admin` 域内） |

### 3.4 数据表：`app_cmspro_aidev_mcp_servers`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigIncrements | |
| name | string(50) 唯一 | 命名空间标识，限 `[a-z0-9-]`（不含下划线，保证工具名可逆解析） |
| transport_type | string(10) | `http`（MVP）/ `stdio`（Phase 2 预留） |
| endpoint_url | string(500) nullable | Streamable HTTP 端点 |
| command / args_json / env_json | string/json nullable | stdio 预留（Phase 2） |
| headers_json | text nullable | **加密存储**（`Crypt::encryptString`），承载 `Authorization` 等鉴权头 |
| enabled | boolean | 服务器级开关 |
| timeout_seconds | unsignedTinyInteger 默认 30 | 单次 RPC 超时 |
| tools_cache | json nullable | 最近一次 `tools/list` 结果（含转换后的 OpenAI 定义） |
| last_error | string(1000) nullable | 最近连接/调用错误（运维排障） |
| last_synced_at | timestamp nullable | 工具发现时间 |
| create_time / update_time | timestamp | |

升级路径：`Install::upgrade()` 检测版本 < 2.12.0 时建表；`createTables()` 同步纳入（测试环境用）。

### 3.5 与 agent loop 的集成（改动点全部收敛在 ToolService）

1. **定义合并**：`getToolDefinitions()` 末尾追加启用服务器的 `tools_cache` 定义；工具命名 `mcp__{server_name}__{tool_name}`（双下划线 + name 无下划线约束 → 可精确逆向解析出 server 与原工具名）；
2. **分发**：`executeTool()` 的 `match` 前增加前缀分支——`str_starts_with($toolName, 'mcp__')` → 解析出 server_name → `McpClientService::callTool()`；
3. **审批与禁用**：MCP 工具与内置工具共用 `ToolSetting` 审批/禁用体系；**新发现的 MCP 工具默认 `approval_mode=confirm`**（人工在环，符合 MCP 规范的安全建议），管理员可在工具设置中调整；
4. **结果归一化**：`content[]` 逐项序列化（`text` 直取 / `image` 转 `![image](data:...)` 摘要 / 其他类型取摘要），`isError: true` → `['success' => false, 'error' => ...]`；输出设上限（默认 32KB 截断，防撑爆上下文）；
5. **错误隔离**：单服务器超时/故障只影响该工具调用（返回结构化错误，agent loop 继续其他轮次），不中断对话流。

### 3.6 安全设计

- 鉴权头/密钥加密落库，管理界面回显仅尾 4 位；
- 每次调用强制超时（服务器级配置，默认 30s）；
- MCP 工具调用写入 `ToolLog`（含来源服务器名），审批与审计链路完整；
- 服务器级 `enabled` 开关 + 工具级 `ToolSetting` 双层控制；
- MVP 仅支持 `http://127.0.0.1`、`https://` 端点（内网 http 明文限本机回环，公网强制 https）。

### 3.7 分期

| 阶段 | 内容 | 工程量 |
|------|------|------|
| Phase 1（本轮 MVP） | Streamable HTTP 传输 + 表/模型/管理界面/测试 + 工具命名空间接入 + 审批/超时/禁用 + 测试与文档 | 2.5-3 人天 |
| Phase 2（后续） | stdio 传输（`proc_open`）；`tools_cache` TTL 过期自动重发现；`notifications/tools/list_changed` 处理 | +1.5 人天 |
| Phase 3（可选） | resources / prompts 能力映射 | 另行评估 |

### 3.8 本地服务无缝接入（2.11.13 实装）

「CmsPro 本地服务」（CmsproLocalservice）内置 MCP 服务端（32 个本机操作工具）后，
本应用提供**一键接入**，覆盖本地服务与 AI 助手同机部署的主场景：

- **检测**（`LocalServiceMcp::detect()`）：读 apps 表判断本地服务安装/启用状态，
  经其 `McpService` public 接口读取 MCP 开关与端点，并检测本应用是否已接入；
  页面顶部渲染检测条（未安装不显示 / 未启用灰色 / MCP 未开黄色 / 可接入蓝色 / 已接入绿色）。
- **接入**（`LocalServiceMcp::integrate()`，一键动作）：
  1. MCP 服务未开启时自动开启（点击接入即视为明确开启授权）；
  2. 创建（或复用修复）专属凭据「AI开发助手」——全工具授权、永不过期；
  3. 注册本应用 MCP 服务器 `local-service`（端点 `http://127.0.0.1:9501/mcp-xxx/mcp`，
     `Authorization: Bearer <token>` 加密存储）；
  4. 立即工具发现 + 登记默认人工审批（复用 `McpClientService::registerDefaultApproval`）。
- **跨应用协作约定**：全部经本地服务的 `McpService` / `ServiceManager` public 接口操作，
  CmsproLocalservice 零改动；所有跨应用调用 try-catch 降级为可读错误，不影响本应用自身。
- **端点**：`GET  mcp-servers/local-service/detect`、`POST mcp-servers/local-service/integrate`。
- 安全：全工具授权由管理员点击动作背书；工具执行仍受双重防护——本应用「新工具默认
  人工审批」+ 本地服务高风险二次确认门（waiting_confirm）。

配套（本地服务侧 1.2.0）：配置热重载 `/api/mcp/reload`——凭据/配置变更经
`syncConfig()` 落盘后自动触发，免重启即时生效；快照原子替换，限流计数与确认门跨重载保留。

---

## 四、设计二：ToolService / AidevService 拆分（优化点 6）

### 4.1 拆分原则

1. **门面不变**：`ToolService` / `AidevService` 的全部 public 方法签名保持不变（控制器、子代理、测试零改动）；
2. **行为不变**：纯代码搬迁 + 构造注入，不改任何执行逻辑与返回结构；全量测试（当前 308 个）必须全绿；
3. **渐进克制**：本轮只拆职责边界清晰的域，不为拆而拆；`chatStream` 主链路**本轮不动**（MCP Phase 1 不触碰它，Phase 2 视需要再议）。

### 4.2 ToolService 拆分目标结构

```
ToolService.php（门面，~700 行）
├── getToolDefinitions()      → 委托 ToolDefinitionProvider
├── executeTool()             → 保留分发职责（match），执行逻辑委托各类
├── needsApproval() / setSessionId() 等 → 原样保留
├── db_query / Task / ask_user / todo_write 执行器 → 原样保留（交互域，小）
Services/Tools/
├── ToolDefinitionProvider.php   18 个工具定义（~480 行纯数据）
├── FileTools.php                文件读写编辑删/搜索/解析/诊断（~600 行）
├── EditMatcher.php              编辑模糊匹配链 5 策略（~220 行）
├── CodeSearchTool.php           code_search + 递归（~115 行）
├── CommandTools.php             run_command + php_sandbox（~195 行）
└── WebTools.php                 fetch_page + htmlToMarkdown + http_request（~210 行）
Support/
└── ToolPathResolver.php         resolveProjectPath / resolveSecurePath / isSelfAppPath / isSensitiveFile（~150 行，FileTools 与门面共用）
```

依赖注入方式：`ToolService` 构造函数注入上述类（Laravel 容器自动解析），FileTools 等需要的共享状态（`$sessionId` / `$onProgress`）经方法参数或 setter 传递，不引入服务定位反模式。

### 4.3 AidevService 拆分目标结构

```
AidevService.php（门面，~1200 行）
├── chatStream / processStreamRound / getSystemPrompt → 原样保留（主链路不动）
├── chatLite / chat / testConnection → 原样保留
Support/
└── ModelRetryHandler.php      限流重试域 9 方法 + sendChatRequest / requestStreamWithRetry（~400 行）
```

`waitForRpmSlot` / `isRateLimitError` / `parseRateLimitDetail` / `resolveRetryDelay` / `shouldRetryOnRateLimit` / `extractRateLimitText` / `isModelUnavailableError` / `loadAutoModelCandidates` / `modelConfigToArray` 迁入 `ModelRetryHandler`，AidevService 经注入实例调用；`sendChatRequest` / `requestStreamWithRetry` 一并迁入（HTTP 发送与重试天然同域）。

**旧版文件生成域（`parseGeneratedFiles` / `writeFiles` 等 ~225 行）**：先查调用方（预计仅测试引用），若确认无生产调用方则保留在门面不动、仅标注 `@deprecated`，不在本轮搬迁（降低回归面）。

### 4.4 测试策略

- 拆分前：全量基线（当前 305 passed + 3 skipped，已修复 3 个迁移路径 bug 后为 308 passed 基线待重跑确认）；
- 拆分中：每迁移一个类跑一次全量；红灯立即定位（纯搬迁类故障可快速回滚单类）；
- 拆分后：新增 `ToolDefinitionProviderTest`（定义数量/结构不变性断言）与 `EditMatcherTest`（匹配策略纯函数测试），其余复用现有测试即回归。

---

## 五、实施顺序与依赖（6 先于 5 的理由）

1. **避免二次返工**：MCP 直接在现结构上接入，`getToolDefinitions()`（+480 行定义段）与 `executeTool()` 的 match 还要继续膨胀；拆分后接入变为「定义追加 + 一个前缀分支」的纯增量；
2. **风险递进合理**：拆分是行为不变的纯重构（测试全绿即安全），MCP 是新功能（需联调外部服务器）；先做低风险项建立干净地基；
3. **交付节奏**：两批独立交付——第一批（拆分）1-1.5 人天，第二批（MCP MVP）2.5-3 人天，每批独立回归、独立提交。

原清单第 5 项优先级（🟡中）高于第 6 项（🟢低），本方案建议对调，特此提请确认。

---

## 六、验收标准

| 项 | 标准 |
|------|------|
| 拆分回归 | `php artisan test app/Apps/CmsproAidev/Tests` 全绿（308+ 用例），public API 无 breaking change |
| MCP 管理端 | 后台可增删改查 MCP 服务器；「测试连接」对真实 MCP 服务器完成 initialize + tools/list 并展示工具清单 |
| MCP 工具链路 | 配置启用后，`mcp__{server}__{tool}` 出现在工具定义中；agent 对话中可调用并返回归一化结果；默认走 confirm 审批 |
| MCP 安全 | 鉴权头加密落库；超时生效；单服务器故障不中断对话流；调用入 ToolLog |
| 文档与版本 | doc/ 同步更新；manifest 版本递增；应用目录内 git 提交 |

---

## 七、待确认决策点

1. **实施顺序**：先拆分（第 6 项）再 MCP（第 5 项）——是否同意对调原优先级？
2. **MVP 传输范围**：仅 Streamable HTTP（推荐，覆盖 Octop `/mcp/agents` 等主流远程服务器），stdio 列 Phase 2？
3. **交付批次**：本会话两批连续实施，还是先交付拆分批、MCP 批另行安排？
