# CmsPro AI 开发助手 — MCP 服务功能验收报告

| 项目 | 内容 |
|------|------|
| 验收对象 | CmsproAidev v2.12.0 新增「MCP 服务端 + WorkBuddy 连接器」功能 |
| 验收日期 | 2026-10-29 |
| 验收依据 | app-acceptance 技能六维度清单（functionality F1-F62 / interaction I1-I39 / ui-consistency U1-U50 / performance P1-P21 / compatibility C1-C31 / code-standards S1-S33）+ 《CMSPRO-v5-应用开发常见问题》16 章比对 |
| 验收原则 | 只报告不整改（验收启动前用户已确认修复的 4 个缺陷单独记录） |

---

## 一、总体结论

**验收通过。** 六维度检查无 [严重]（一票否决）项，无未整改 [强制] 项；3 条 [建议] 优化项与 2 条备注项列出供决策。

MCP 服务端点全链路（服务开关 → Bearer 凭据 → IP 白名单 → 限流 → 协议分发 → 二段式确认门 → 审计）结构完整，25 个功能测试用例全绿，管理端 10 条 API 路由齐备。

## 二、测试回归

| 范围 | 结果 |
|------|------|
| 全量 `php artisan test` | **340 passed (1052 assertions)，0 失败**，1 warning（warning 无行级定位输出，经 MCP 子集单独运行排除出 MCP 范围） |
| MCP 子集 `McpServiceServerTest` | **25 passed (71 assertions)**，含 404/401/403/429 门控、握手、授权过滤、confirm 注入、确认门全流程、项目绑定、管理端点 |
| 备注 | 上一轮回归记录为 425 passed (1660)，本次 340——套件数量存在差异，当前全量绿，建议后续留意是否有用例被环境条件跳过 |

## 三、机检取证结果（通过项）

| 检查项 | 方法 | 结果 |
|--------|------|------|
| S7 硬编码密钥 | 正则全扫 | 无命中（令牌 SHA-256 存储，明文仅创建返回一次）✓ |
| S14 ISO 8601 日期 | 正则全扫 | 无命中 ✓ |
| U47 模型日期序列化 | 读 Models | McpKey/McpAudit/McpServiceSetting 均配置 `datetime:Y-m-d H:i:s` casts ✓ |
| S10 SQL 拼接 | 正则全扫 | MCP 新增代码无命中；存量 DB::select 为 MySQL 专有升级逻辑（含驱动判断）✓ |
| I7 emoji/原生 alert | 正则扫描 | 无 emoji；`layer.alert` 为 layui 组件（令牌一次性强提示，场景合理）✓ |
| I30/P15 `transition: all` | 正则全扫 | MCP 新增视图无命中（存量 `_partials`/`models.blade.php`/aidev.css/ace 三方库命中，不在本次范围）|
| U2 `@extends` | 正则扫描 | 无命中（独立完整 HTML，符合规范）✓ |
| U20 CDN/外部资源 | 正则扫描 | 无命中，资源全本地化 ✓ |
| F60 manifest 菜单 | 逐节点核对 | 新增「MCP 服务」节点 title/icon/path/code/order 完整（fa-share-alt FontAwesome）✓ |
| F61/F62 fetch 302 陷阱（常见问题第1章） | 读 McpEndpointController | 公开端点无 `$request->validate`、无 redirect，错误全显式 JSON（404/401/-32001/403/-32002/429/-32003）；管理端点走 web 中间件，CSRF 失败返回 JSON `code 41901`（用户实测证实），前端 `error` 回调按 JSON 解析 ✓ |
| C1/C2 建表（常见问题第7章） | 读 Install.php | 三表均 `Schema::create` + `hasTable` 幂等保护、字段全 `->comment()`、`addTableComment` 带驱动判断 ✓ |
| P1 索引 | 读建表定义 | 审计表联合索引 `(mcp_key_id, create_time)` + `create_time` 单列，符合最左前缀；`token_hash` 唯一索引 ✓ |
| U48 分页参数（常见问题第13章） | 交叉核对 | 管理端 audits 读取 `per_page`（默认20，上限100），前端传 `per_page: 50` 对齐；页面无 `table.render`（U33/U34 判 N/A）✓ |
| C30 视图大小写（常见问题第16章） | 大小写敏感全量比对脚本 | 25 引用 vs 25 磁盘视图：**0 大小写错位、0 引用不存在**（`Admin._xxx` 为测试 docblock 占位符，非实际调用）✓ |
| C31/U4 视图目录 | ls 核对 | `Views/Admin/` 平铺 + `_partials` 片段目录，无命名风格混用（存量应用平铺不强制迁移）✓ |

## 四、验收过程中已整改项（验收启动前，用户报告缺陷）

| # | 缺陷 | 根因 | 修复 | 验证 |
|---|------|------|------|------|
| 1 | 连接器 zip 上传报「URL 模板缺少 http(s):// 协议头」 | `${MCP_ENDPOINT}` 整体占位不符合平台「协议头必须固定」规则 | mcp.json 改为 `https://${MCP_HOST}/api/aidev/mcp-${MCP_PREFIX}/mcp`，token-schema 拆分为域名+前缀两字段 | connector.zip 已重新打包（5 文件 6937 字节），待平台上传复验 |
| 2 | 凭据弹窗缺「绑定项目/有效期」 | layui select 动态注入后未调 `form.render('select')` | 弹窗 `success` 回调补渲染；编辑弹窗补有效期下拉 | 页面操作验证 |
| 3 | 服务状态开关点击无响应 | layui switch 渲染后原生 change 事件不触发 | 改用 `form.on('switch(svcSwitch)')` + 失败回滚 | 页面操作验证 |
| 4 | 开关点击报 419/41901（页面已过期） | 独立 blade 页缺 CSRF token | `$.ajaxSetup({headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}'}})`（与 mcp.blade.php 同约定） | 语法检查通过；全量回归绿 |

## 五、问题清单（待决策）

| 编号 | 维度 | 级别 | 位置 | 问题 | 整改建议 |
|------|------|------|------|------|----------|
| A-01 | 性能 | [建议] | `Install.php` mcp_service_settings 表 `rate_limit_window` 注释 | 表注释写「滑动窗口」，实现为固定窗口（Cache 固定窗口 increment） | 二选一：改注释为「固定窗口」，或实现真正的滑动窗口 |
| A-02 | 性能 | [建议] | `app_cmspro_aidev_mcp_audits` 表 | 审计逐次落库、无清理策略，长期运行表持续增长 | 增加 Artisan 定时清理（如保留 30 天），或在文档标注运维清理方式 |
| A-03 | 备注 | — | 测试回归 | 全量用例数 340 与上一轮 425 存在差异 | 确认是否存在环境条件跳过的用例，必要时核对套件清单 |
| A-04 | 备注 | — | `Skills/app-acceptance/references/` | 应用内技能包六份清单文件在 git 中显示已删除（换为单文件 checklist.md），与本次 MCP 功能无关但属未提交变更 | Git 提交时知悉即可 |

## 六、亮点备注

1. **安全模型清晰**：未启用返回 404 不暴露端点存在性（与本地服务行为对齐）；令牌仅存 SHA-256；确认门用 `Cache::forget` 返回值实现原子消费，解决 PHP-FPM 多进程共享；高风险工具（file_delete/http_request/fetch_page/db_query）强制二段式确认。
2. **协议实现规范**：HTTP 200 + JSON-RPC error（协议阶段）与 401/403/429（门控阶段）分层正确；通知（无 id）返回 202；结果 128KB 上限截断。
3. **可观测性**：全链路审计（IP/凭据/工具/动作/耗时毫秒），鉴权失败也记录；管理端审计查询带分页。
4. **测试覆盖充分**：25 用例覆盖门控矩阵（404/401/403/429）、协议握手、授权过滤、确认门 TTL/一次性消费、项目绑定、管理端点鉴权。
5. **连接器配置体验**：token-schema 字段级说明（域名/前缀拆填指引、令牌一次性提示），docUrl 引导完整。

---

## 七、后续待办

1. **连接器上传复验**：重新打包的 `app/Apps/CmsproAidev/connector.zip` 请上传 WorkBuddy 连接器平台确认 URL 模板校验通过
2. **A-01/A-02 [建议] 项**：是否整改由用户决定
3. **Git 提交**：应用级仓库（CmsproAidev/.git）存在大量未提交变更（MCP 功能 + 存量技能包调整），需用户确认后执行
