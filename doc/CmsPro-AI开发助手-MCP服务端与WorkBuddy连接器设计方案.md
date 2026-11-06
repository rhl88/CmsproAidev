# CmsPro AI开发助手 MCP 服务端与 WorkBuddy 连接器设计方案

> 版本：1.1.0（实施完成） | 日期：2026-10-29
> 设计对象：CmsproAidev v2.11.10（应用 ID：`cmspro.aidev`），实施版本 v2.12.0
> 关联文档：《CmsPro-AI开发助手-MCP客户端与工具服务拆分设计方案.md》《CmsPro-本地服务-MCP服务指南.md》《探讨本地MCP对接CMSPRO开发维护.md》
> 状态：**已实施（v2.12.0）**。开放问题按建议项落地：凭据 hash 存储 / 单凭据绑定单项目 / generate_image 不注册 / X-Real-IP 规则与本地服务一致 / 连接器 timeout 取 330000ms 覆盖 test 命令长耗时。MCP 服务端新增 25 个测试用例全绿，应用全量回归 425 通过。

---

## 一、背景与目标

### 1.1 问题

WorkBuddy 连接器若直连本地服务（CmsproLocalservice）的 MCP，存在两层障碍：

- **网络层**：MCP 端点硬编码只监听 `127.0.0.1:9501`，WorkBuddy 在开发者本机无法跨机访问，必须 SSH 隧道或反代；
- **安全层**：本地服务暴露的是**裸本机能力**——文件操作无路径沙箱、`SystemExec` 可执行任意命令、凭据明文落盘。令牌一旦泄露等于交出服务器 shell。

### 1.2 方案

把 **AI 开发助手（CmsproAidev）的工具体系反向暴露为 MCP 服务端**，WorkBuddy 连接器对接 Aidev 而非 Localservice：

- Aidev 工具自带**写入沙箱（仅 `app/Apps/`）+ 命令白名单（36 个 Artisan）+ 自动备份/撤销 + 敏感文件拦截**，安全模型高一个量级；
- Aidev 是站点 Web 应用，走 **HTTPS 域名**，天然满足 WorkBuddy 连接器「远程服务必须 HTTPS」的要求，跨机问题一并消解；
- `file_read` 行号分页、`edit_file` 局部编辑、`code_search` 正则/符号搜索补齐了探讨文档列出的全部开发短板。

### 1.3 目标

1. Aidev 新增 MCP 服务端角色（已有客户端，v2.11.10 交付），把工具体系暴露给外部 AI 工具；
2. 交付 WorkBuddy 连接器 `cmspro-aidev`（`source: cmspro-aidev`，type mcp，auth_mode token）；
3. 原规划的 `cmspro-localservice` 连接器**不再交付**（已按决策删除其开发目录）。

---

## 二、安全模型对比

| 维度 | Localservice MCP（放弃直连的原因） | Aidev MCP 服务端（本方案） |
|------|------|------|
| 文件写入范围 | 全盘，无路径沙箱 | 仅 `app/Apps/`，敏感文件拦截，禁写 Aidev 自身应用 |
| 命令执行 | 任意 shell（`cmd /C`） | 36 个 Artisan 白名单，白名单外一律拦截 |
| 编辑方式 | 整文件重写 | `edit_file` 局部替换 + 模糊匹配链 |
| 破坏性操作恢复 | 无备份 | 写/删/改前自动备份，支持撤销/重做 |
| 大文件读取 | `FileRead` 的 offset/limit 未实现，50KB 直接失败 | `file_read` 行号分页（默认 500 行，上限 2000） |
| 代码搜索 | 无 | `code_search`（文本/正则/符号索引） |
| 语法验证 | 无 | `get_diagnostics`（php -l）+ `php_sandbox` |
| 网络暴露面 | 仅 127.0.0.1，跨机需隧道 | HTTPS 站点端点 + 随机路由前缀 |
| 鉴权 | Bearer Token（凭据明文存 JSON 文件） | Bearer Token（**推荐 hash 存储**，见 5.1） |
| 审计 | 调用落本地服务日志 | 调用落库 `mcp_audits`（含 IP/凭据/工具/结果/耗时） |

结论：**同样的「凭据泄露」威胁下，Aidev 路径的损失上限是「`app/Apps/` 内的文件被改（可撤销、有备份）+ 36 个白名单命令被执行」，Localservice 路径是「整台服务器 shell」。**

---

## 三、总体架构

```mermaid
flowchart LR
    WB[WorkBuddy 连接器<br/>cmspro-aidev] -->|HTTPS POST /mcp| EP[公开路由<br/>api/aidev/mcp-&#123;prefix&#125;/mcp]
    EP --> AUTH[凭据鉴权<br/>Bearer Token]
    AUTH --> GATE[门控<br/>IP 白名单 / 限流 / 确认门]
    GATE --> RPC[McpServerService<br/>JSON-RPC 2.0 分发]
    RPC --> MAP[ToolMapper<br/>schema 转换 / 结果归一化]
    MAP --> TS[ToolService 门面<br/>executeTool]
    TS --> T18[18 个既有工具执行器<br/>沙箱 / 白名单 / 备份]
    ADMIN[后台「MCP 服务」页] --> K[(mcp_keys<br/>凭据×工具矩阵)]
    ADMIN --> S[(DevSetting<br/>服务级配置)]
    RPC --> AUD[(mcp_audits<br/>审计)]
```

分层职责：

- **协议层**（新）：JSON-RPC 2.0 分发（`initialize` / `tools/list` / `tools/call`），Streamable HTTP 单端点，与既有 `McpHttpTransport`（客户端）协议语义对齐；
- **门控层**（新）：凭据鉴权 → IP 白名单 → 滑动窗口限流 → 高风险确认门，顺序执行、全部通过才进执行；
- **工具层**（复用）：`ToolService::executeTool()`，零改动复用其沙箱、白名单、备份、日志；MCP 调用标识为 `source=mcp`，便于审计区分。

---

## 四、端点与传输

| 项 | 设计 |
|----|------|
| 端点 | `https://<站点域名>/api/aidev/mcp-{12位随机}/mcp` |
| 路由注册 | `ServiceProvider::registerRoutes()` 新增公开路由组（先例：CmsproSso `oauth-api.php`），中间件**不带** `auth:admin`，仅 `throttle` 兜底；Bearer 鉴权由控制器内完成 |
| 传输 | Streamable HTTP：单端点 `POST`，请求头 `Accept: application/json, text/event-stream`，响应单 JSON 对象；`Mcp-Session-Id` 请求级持有（与客户端实现同语义） |
| 方法 | 仅 `POST`（`initialize` / `tools/list` / `tools/call`）；`GET`/`DELETE` 返回 405 |
| 超时 | 单次请求 60 秒（`run_command` 的 test 命令最长 300 秒 → MCP 层对 `run_command` 上调至 320 秒并在工具描述中注明） |
| 结果上限 | 单次结果 128 KB，超限返回明确错误（Aidev 工具自身已有行数/64KB 级限制，此处为兜底） |
| 生产要求 | 站点必须 HTTPS；HTTP 仅限本地开发调试（连接器表单描述中注明） |

**随机前缀**与本地服务同款：防端口扫描/盲扫，后台可重新生成，更换后所有客户端需同步更新。

---

## 五、数据设计

### 5.1 凭据表 `app_cmspro_aidev_mcp_keys`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigIncrements | |
| name | string(50) | 展示名（如「我的 WorkBuddy」） |
| token_hash | string(64) | `hash('sha256', $token)`；明文仅创建响应返回一次。**推荐 hash 存储**（优于本地服务的明文落盘）；兼容性代价：不支持「查看令牌」，只支持重建 |
| project_id | unsignedInteger nullable | 绑定默认项目；空 = 仅可调用无项目工具（见 7） |
| tool_ids | json | 已授权工具 ID 数组（权限矩阵，凭据间独立） |
| expires_at | datetime nullable | 空 = 永不过期；可选 7/30/90 天 |
| enabled | boolean | 启停开关 |
| last_used_at | datetime nullable | 最近调用时间（列表展示） |
| timestamps | | created_at / updated_at |

默认授权策略：新建凭据仅授权**低风险工具**；中/高风险 opt-in 显式勾选。

### 5.2 服务级配置（复用 `DevSetting`，key = `mcp_service`）

```json
{
  "enabled": false,
  "path_prefix": "/mcp-xxxxxxxxxxxx",
  "ip_allowlist": ["*"],
  "rate_limit_max": 300,
  "rate_limit_window": 60,
  "confirm_ttl": 600,
  "result_max_bytes": 131072
}
```

IP 白名单语义与本地服务一致：`*` 放行全部 / 单 IP / CIDR / 区间；**空数组拦截所有**（安全默认）。配置保存即生效（每次请求读缓存键，保存时清缓存，无需重启进程——与 Go 服务不同，PHP 无常驻快照）。

### 5.3 审计表 `app_cmspro_aidev_mcp_audits`

| 字段 | 说明 |
|------|------|
| id / created_at | |
| ip | 来源 IP（对端 IP；反代场景按本地服务同款规则信任回环对端的 `X-Real-IP`） |
| mcp_key_id / tool / action | 凭据、工具、动作（`initialize`/`tools_list`/`ok`/`denied`/`waiting`/`error`） |
| message | 摘要（含确认门状态、错误信息） |
| duration_ms | 耗时 |

不落参数全文（可能含代码与密钥），只落参数摘要哈希——审计可追溯但不二次泄露。

### 5.4 安装与升级

按应用惯例在 `Install.php` 追加建表与 `upgrade()` 增量分支（第 17→19 张表：+`mcp_keys`、+`mcp_audits`）。

---

## 六、工具暴露清单（18 → 15）

来源：`ToolDefinitionProvider`（OpenAI function 定义）。`ToolMapper` 负责转 MCP `inputSchema`（结构同构，仅外层包装差异）并按凭据授权集过滤。

### 6.1 暴露（15 个）

| 工具 | 风险 | 确认门 | 说明 |
|------|------|--------|------|
| `file_search` | 低 | - | 文件名搜索（子串/通配） |
| `file_read` | 低 | - | 带行号读取，offset/limit 分段 |
| `list_directory` | 低 | - | 列目录（一级） |
| `code_search` | 低 | - | 文本/正则/符号搜索 |
| `parse_file` | 低 | - | PHP/JSON/MD/CSV 结构化解析 |
| `get_diagnostics` | 低 | - | php -l 语法检查 |
| `todo_write` | 低 | - | 任务清单（无项目依赖） |
| `edit_file` | 中 | - | 局部编辑，自动备份 |
| `file_write` | 中 | - | 创建/覆盖，仅 `app/Apps/`，自动备份 |
| `run_command` | 中 | - | 36 个 Artisan 白名单 |
| `php_sandbox` | 中 | - | 隔离进程执行 PHP 片段（10 秒超时） |
| `file_delete` | 高 | ✓ | 删文件（批量上限 50），自动备份 |
| `http_request` | 高 | ✓ | 外发 HTTP（禁内网，响应 ≤64KB） |
| `fetch_page` | 高 | ✓ | 抓页面（**可达内网**，SSRF 风险最高） |
| `db_query` | 高 | ✓ | 只读 SQL（SELECT/EXPLAIN/SHOW，自动 LIMIT 100），可读全库数据 |

按既定决策：`http_request` / `db_query` / `fetch_page` **全部注册**，通过「凭据 opt-in + 确认门」的密钥机制控制，不在服务端砍功能。

### 6.2 不暴露（3 个，技术性原因）

| 工具 | 原因 |
|------|------|
| `ask_user` | 需要前端对话 UI 逐步应答，MCP 无此交互面 |
| `Task` | 依赖会话与子代理状态机，脱离会话无意义 |
| `generate_image` | 与开发维护无关且消耗模型配额；如后续有「AI 出配图」诉求可加开关注册（开放问题 3） |

---

## 七、执行语义

### 7.1 项目上下文绑定

- `executeTool()` 需要 `projectId`；MCP 调用无会话，**项目由凭据绑定**（创建凭据时必选一个项目）；
- `projectFreeTools`（`run_command` / `php_sandbox` / `http_request` / `db_query` / `fetch_page` / `todo_write`）不依赖项目，任何凭据可调；
- 未绑定项目的凭据调用项目类工具 → 返回「该凭据未绑定项目」；
- 文件工具的相对路径一律按绑定项目根目录解析（与对话内行为一致）。

### 7.2 高风险确认门（二段式）

与本地服务同款语义，AI 侧协议为：

1. 首次调用（`confirm` 缺省/false）→ **不执行**，返回 `{state: "waiting_confirm", executed: false, instruction: ...}`；
2. AI 必须停止调用，向用户说明操作与影响，等待用户**后续消息明确同意**；
3. 用户同意后以**完全相同业务参数 + `confirm: true`** 重调，才真正执行。

安全细节（沿用本地服务已验证实现）：

- 确认键 = `凭据ID + 工具 + 完整业务参数哈希`，参数任一变化需重新确认；
- 确认记录 TTL 600 秒（`confirm_ttl` 可配），过期重发；
- 记录**一次性消费**（原子取出并删除），防并发/重试双执行；
- **按凭据隔离**，凭据 A 的确认不能用于凭据 B。

实现落点：新 `McpConfirmGate` 类（Cache 驱动，替代本地服务的进程内 map——PHP-FPM 多进程必须走共享存储）。

### 7.3 门控顺序

```
Bearer Token → 凭据有效性（enabled / 未过期）→ IP 白名单 → 限流
→ 工具在凭据授权集 →（高风险）确认门 → executeTool 执行 → 结果归一化
```

任一步失败即返回：HTTP 层错误（401/403/429）或 JSON-RPC error / `isError: true` 内容，并写审计。

---

## 八、管理端点与界面

### 8.1 后台管理端点（`api/admin/cmspro/aidev/mcp-service/*`，走 `auth:admin`）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/config` | 服务配置 + 端点地址 + 接入提示词 |
| POST | `/config` | 保存配置 |
| POST | `/config/regenerate-prefix` | 重新生成前缀 |
| GET | `/keys` | 凭据列表（令牌掩码） |
| POST | `/keys` | 创建凭据（响应返回一次明文） |
| PUT | `/keys/{id}` | 更新（名称/项目/有效期/启停/授权工具） |
| DELETE | `/keys/{id}` | 删除凭据 |
| POST | `/keys/{id}/toggle` | 启停 |
| POST | `/keys/{id}/low-risk-only` | 仅授权低风险 |
| GET | `/audits` | 审计列表（分页） |

### 8.2 管理界面

后台新增「MCP 服务」页（两 Tab，样式对齐本地服务 `mcp/index.blade.php`）：

- **接入与体验**：端点地址复制、接入提示词、工具清单（按风险分组展示）；
- **安全授权**：启用开关、IP 白名单、限流、确认 TTL，凭据 CRUD + 权限勾选弹窗（按低/中/高分组）。

---

## 九、WorkBuddy 连接器

### 9.1 目录结构

```
app/Apps/CmsproAidev/connector/
├── connector-meta.json          # source: cmspro-aidev，auth_mode: token
├── mcp.json
├── token-schema.json
├── icon.svg
└── skills/cmspro-aidev/SKILL.md
```

### 9.2 mcp.json

```json
{
  "mcpServers": {
    "cmspro-aidev": {
      "type": "streamableHttp",
      "url": "${MCP_ENDPOINT}",
      "headers": { "Authorization": "Bearer ${MCP_TOKEN}" },
      "timeout": 330000
    }
  }
}
```

`timeout` 取 330 秒以覆盖 `run_command` 的 test 命令 300 秒上限（官方建议 30 秒为常态，此处为白名单内长命令的必要放宽，SKILL 中注明）。

### 9.3 token-schema.json 要点

- `MCP_ENDPOINT`（text，必填）：形如 `https://your-site.com/api/aidev/mcp-xxxxxxxxxxxx/mcp`，后台复制；生产必须 HTTPS；
- `MCP_TOKEN`（password，必填）：创建凭据时一次性返回的明文令牌。

### 9.4 connector-meta.json 要点

- `source`: `cmspro-aidev`（kebab-case，全局唯一）；`type`: `mcp`；`auth_mode`: `token`；
- `minWorkbuddyVersion`: `4.23.0`（token 模式最低版本）；
- `examples_zh`：如「看看 app/Apps/CmsproBlog 里的控制器列表」「把某文件里的 X 方法改成 Y」「跑一下 Blog 应用的测试」「查一下 xx 表最近 10 条数据」。

### 9.5 SKILL.md 重点

- 15 个工具的用途 / 参数 / 必填 / 返回（`success` + `output`/`error` 结构）；
- 高风险确认门流程（同第 7.2 节语义）；
- 路径相对项目根、仅 `app/Apps/` 可写、run_command 禁带 `php artisan` 前缀等使用约束；
- 错误处理表（401 / 403 / 429 / 未绑定项目 / 未授权工具 / 结果超限 / 前缀变更 404）；
- 安全红线（不传播库内敏感数据、不虚构结果、拒绝后不绕行）。

---

## 十、测试计划

| 组 | 用例 |
|----|------|
| 协议 | initialize 握手（capabilities/serverInfo/instructions）；tools/list 分页；tools/call 正常/isError/JSON-RPC error；GET 405；非 JSON body |
| 鉴权与门控 | 无 Token 401；无效/停用/过期凭据 401；IP 白名单命中与拒绝（含 X-Real-IP 信任条件）；限流 429；未授权工具拒绝 |
| 确认门 | waiting_confirm 不执行；同参数 confirm=true 执行；参数变化重新确认；TTL 过期；一次性消费（并发）；按凭据隔离 |
| 工具适配 | 15 个工具逐个 schema 转换快照；低风险只读断言无副作用；file_write/edit_file 沙箱外路径拒绝；run_command 白名单外拦截；db_query 非只读 SQL 拦截 |
| 项目绑定 | 凭据未绑定项目调用项目类工具；绑定后路径解析正确 |
| 管理端点 | 配置读写、前缀重生成、凭据 CRUD、权限矩阵更新 |
| 回归 | 既有 Aidev 全量测试不回归（对话链路、MCP 客户端域） |

验证方式（服务开启后）：

```bash
# 1. 握手  2. 工具发现  3. 只读调用（get_diagnostics）  4. 高风险首调（db_query → waiting_confirm）
curl -X POST https://<域名>/api/aidev/mcp-xxxxxxxxxxxx/mcp \
  -H "Authorization: Bearer aidev_xxxxxxxx" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}'
```

---

## 十一、实施步骤与工作量

| 步骤 | 内容 | 估算 |
|------|------|------|
| 1 | 建表（Install 增量）+ `McpKey` / `McpAudit` 模型 | 0.5 天 |
| 2 | `Services/McpServer/`：协议层 + 门控层（含确认门 Cache 实现） | 1 天 |
| 3 | `ToolMapper`：15 工具 schema 转换 + executeTool 适配 + 结果归一化 | 1 天 |
| 4 | 公开路由 + 控制器 + 管理端点 | 0.5 天 |
| 5 | 管理界面（两 Tab + 凭据权限弹窗） | 1 天 |
| 6 | 测试用例（上表全量）+ 修复 | 1 天 |
| 7 | 连接器目录 + SKILL + 应用文档同步更新 | 0.5 天 |
| 合计 | | **约 5.5 人天** |

依赖约束：不改 `ToolService` 现有 public API（沿用拆分方案纪律）；不动 CmsproLocalservice；全部改动收敛在 `app/Apps/CmsproAidev/` 白名单内。

---

## 十二、开放问题（评审确认）

| # | 问题 | 建议 |
|---|------|------|
| 1 | 凭据令牌存储：hash（更安全，不可找回）vs 明文（同本地服务现状，可查看） | **hash**；丢失即重建 |
| 2 | 单凭据绑定单项目 vs 多项目 + 调用参数 `project_id` 覆盖 | **单项目**（最小面）；多项目等真实需求出现再加 |
| 3 | `generate_image` 是否注册 | 默认不注册；加配置开关备而不启 |
| 4 | 反代场景 `X-Real-IP` 信任规则是否与本地服务完全一致 | 一致（仅回环对端信任） |
| 5 | 连接器 timeout 330 秒是否会被 WorkBuddy 客户端策略拒绝 | 实测确认；不行则对 test 命令改为异步任务 + 轮询（二期） |

---

## 版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.1.0 | 2026-10-29 | 实施完成（应用 v2.12.0）。新增 `Services/McpServer/`（协议分发 / 门控 / 确认门 / 工具映射）、`McpKey` / `McpAudit` / `McpServiceSetting` 三表三模型、公开端点 `/api/aidev/{prefix}/mcp`、管理端点与「MCP 服务」页、连接器目录 `connector/`（source: cmspro-aidev）。新增测试 25 用例，全量回归 425 通过 |
| 1.0.0 | 2026-10-29 | 首版评审稿。含安全模型对比、架构、表设计、15 工具暴露清单与分级、二段式确认门、项目绑定、连接器设计、测试计划与实施估算 |
