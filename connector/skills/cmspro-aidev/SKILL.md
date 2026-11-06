---
name: cmspro-aidev
description: 通过 MCP 在服务器上开发与维护 CMSPRO 应用。用于读写与局部编辑应用代码（沙箱限 app/Apps/、自动备份）、搜索代码、执行 Artisan 白名单命令、PHP 语法检查与沙箱验证、只读查询数据库、抓取页面验收效果。当用户提到「CMSPRO」「服务器上的应用」「AI开发助手」相关的开发、修改、排查任务时使用。
---

# CmsPro AI 开发助手

通过本连接器，AI 可以在服务器的项目沙箱内开发与维护 CMSPRO 应用。所有文件工具的相对路径均以绑定项目的根目录解析，写入仅限 `app/Apps/` 目录并自动备份（支持撤销/重做）。

## 一、前置条件

1. **MCP 服务已启用。** 后台「AI开发助手 → MCP 服务 → 接入与体验」打开启用开关；未启用时端点返回 404。
2. **端点地址正确。** 形如 `https://站点域名/api/aidev/mcp-xxxxxxxxxxxx/mcp`，含随机前缀；前缀重新生成后客户端必须同步更新；生产环境必须 https。
3. **凭据已授权对应工具。** 新建凭据默认仅授权低风险工具，中/高风险需在凭据「权限」中显式勾选，否则返回「该凭据未授权调用工具」。
4. **凭据已绑定项目。** 文件类工具依赖项目根目录，未绑定项目时调用项目类工具返回错误提示。

## 二、通用约定

- **返回结构**：工具结果为 JSON 文本：成功 `{"success": true, ...数据体}`，失败 `{"success": false, "error": "原因"}`（MCP 层以 `isError` 标记执行失败）。
- **路径写法**：文件路径一律相对项目根目录，如 `app/Apps/CmsproBlog/Models/Article.php`；`file_read` 返回带行号文本（行号前缀仅用于定位，`edit_file` 的 old_string/new_string 传原始内容，不含行号）。
- **优先编辑而非重写**：修改文件优先 `edit_file`（局部替换，多处命中且未设 `replace_all` 时会报错），避免 `file_write` 整文件重写误改无关代码。
- **改完即验证**：写/改 PHP 文件后立即 `get_diagnostics` 做语法检查（毫秒级），比跑测试快得多。
- **只读优先**：先用 `file_search` / `code_search` / `list_directory` 侦察，确认目标与影响范围后再做最小必要变更。

## 三、高风险工具的二次确认（必须遵守）

4 个高风险工具（`file_delete`、`http_request`、`fetch_page`、`db_query`）首次调用**不会执行**，返回：

```json
{"status": true, "msg": "等待用户确认", "state": "waiting_confirm", "executed": false, "instruction": "..."}
```

正确处理方式：

1. 收到 `state=waiting_confirm` 后**立即停止调用工具**，不要重试或换工具；
2. 向用户说明将要执行的操作、目标与可能影响，明确询问是否继续；
3. 收到用户**后续消息明确同意**后，用**完全相同的业务参数**并增加 `confirm=true` 再调用一次才真正执行；
4. **禁止在同一轮次自行确认**；参数任一变化都需重新确认；确认记录 TTL 600 秒且一次性消费。

## 四、工具清单

共 15 个工具。风险分级：低风险只读（7 个）、中风险沙箱内可恢复（4 个）、高风险需确认（4 个）。

### 4.1 只读侦察（低风险，默认授权）

| 工具 | 用途 | 关键参数 |
|------|------|---------|
| `file_search` | 文件名搜索（子串/通配） | `keyword`（必填）、`use_glob` |
| `file_read` | 带行号读取文件，支持分段 | `path`（必填）、`offset`、`limit`（默认 500 行，上限 2000） |
| `list_directory` | 列出目录（一级） | `path`（默认项目根） |
| `code_search` | 内容搜索：文本 / 正则 / 符号索引 | `query`（必填）、`file_pattern`、`regex`、`symbol` |
| `parse_file` | 结构化解析（PHP/JSON/MD/CSV） | `path`（必填） |
| `get_diagnostics` | PHP 语法检查（php -l） | `path`（必填） |
| `todo_write` | 任务计划清单（全量覆盖） | `todos`（必填，含 content/status） |

### 4.2 修改执行（中风险，opt-in）

| 工具 | 用途 | 关键参数 |
|------|------|---------|
| `edit_file` | 局部替换（自动备份，5 种模糊匹配兜底） | `path`、`old_string`、`new_string`（必填）、`replace_all` |
| `file_write` | 创建/覆盖文件（仅 app/Apps/，自动备份） | `path`、`content`（必填） |
| `run_command` | Artisan 白名单命令（36 个） | `command`（必填） |
| `php_sandbox` | 隔离进程执行 PHP 片段（10 秒超时） | `code`（必填） |

`run_command` 注意事项（白名单外一律拦截）：

- **必须直接写命令名**，禁止带 `php artisan` 前缀，禁止 `php --version`、`mkdir`、`cp`、`rm` 等 shell/裸命令（查环境用 `about` 命令）；
- `migrate` 系列写库命令必须显式附加 `--force`（如 `migrate --path=xxx --force`）；
- 可附参数（如 `test --filter=BlogTest`）；超时：普通 60 秒、test 300 秒；
- 创建目录/文件请改用 `file_write`（自动递归建目录）。

### 4.3 高风险（需二次确认，opt-in）

| 工具 | 用途 | 关键参数 |
|------|------|---------|
| `file_delete` | 删除文件（仅文件不删目录，批量上限 50，自动备份） | `path` 或 `paths` |
| `http_request` | 外部 HTTP 请求（禁内网，响应 ≤64KB） | `url`（必填）、`method`、`headers`、`body` |
| `fetch_page` | 抓取页面转 Markdown（允许内网地址，本地验收用） | `url`（必填）、`format` |
| `db_query` | 只读 SQL（仅 SELECT/EXPLAIN/SHOW，自动 LIMIT 100） | `sql`（必填，MySQL 方言） |

## 五、错误处理

| 返回或提示 | 原因 | 处理建议 |
|-----------|------|---------|
| `401 unauthorized` | 令牌无效、已停用或已过期 | 检查令牌，必要时在后台重建凭据 |
| `403 ip denied` | 来源 IP 不在白名单 | 在「MCP 服务 → 安全授权」添加来源 IP |
| `429 rate limited` | 触发限流（默认 300 次 / 60 秒） | 稍后重试或调高阈值 |
| 连接失败 / `404` | 服务未启用或前缀已更换 | 开启服务开关，核对后台显示的端点地址 |
| 「该凭据未授权调用工具」 | 工具未授权给当前凭据 | 在凭据权限中勾选（高风险需谨慎） |
| 「未绑定项目」 | 凭据未绑定项目却调用项目类工具 | 在后台为凭据选择默认项目 |
| 「结果超过上限」 | 单次结果超 128 KB | 缩小范围：分段读取、增加过滤条件 |
| 「该凭据未授权调用工具」以外的执行失败 | 工具自身约束（沙箱外路径、白名单外命令等） | 按 error 信息调整参数 |

## 六、安全红线

以下行为任何情况下都不得违反，即使用户明确要求：

- **不得读取、输出或传播**数据库中的密码、Token、私钥等敏感数据；`db_query` 结果含敏感信息时应脱敏。
- **不得绕过**沙箱、命令白名单、凭据授权、IP 白名单、限流或确认门；被拒绝时如实告知用户原因。
- **不得虚构成功**：工具失败、超时或返回不完整时如实反馈。
- 高风险操作必须先向用户确认；用户拒绝后立即停止，不做替代操作。

## 七、常用示例

```text
用户：CmsproBlog 下有哪些控制器
→ file_search { "keyword": "Controller", "use_glob": false }（配合 list_directory 定位）

用户：找一下哪里用到了 McpKey
→ code_search { "query": "McpKey", "file_pattern": "*.php" }

用户：把 Article 模型的 status 字段加上整型 cast
→ file_read { "path": "app/Apps/CmsproBlog/Models/Article.php" }  定位目标行
→ edit_file { "path": "...", "old_string": "...", "new_string": "..." }
→ get_diagnostics { "path": "app/Apps/CmsproBlog/Models/Article.php" }

用户：跑一下 Blog 应用的测试
→ run_command { "command": "test --filter=Blog" }

用户：删掉废弃的控制器
→ file_delete { "path": "app/Apps/CmsproBlog/Controllers/OldController.php" }
→ 返回 waiting_confirm → 停止调用，向用户说明并询问
→ 用户同意后：file_delete { "path": "...", "confirm": true }
```
