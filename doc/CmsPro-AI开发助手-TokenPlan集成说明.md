# TokenPlan 集成说明（AI 开发助手侧）

TokenPlan（`cmspro.tokenplan`）**只部署在 CMSPRO 官网**，为所有客户站点的 AI 开发助手
提供「CMSPRO官方」模型。客户站点**不安装** TokenPlan，安装 AI 开发助手后**一切内置**：

- 官网地址内置为 `https://v5.cmspro.cn`（官方站统一口径；客户端站点不能把自己域名写成官网）
- 站点身份（`site_id` + `site_secret`）安装时自动生成，管理员看不到也不需要填
- 不需要在官网建 OAuth 客户端、不需要配回调白名单
- 点一次「登录官方」登录官方账号，之后自动拉取官方模型并按官网策略计费

> 域名分工（官方）：业务/接口与 OAuth 回调在 `v5.cmspro.cn`，统一登录页在
> `sso.cmspro.cn`（`/oauth/authorize`），Go 通道反代 `/open/llm/`。
> 授权页地址由官网 TokenPlan 的「SSO 地址」配置决定。

## 一、前置条件

官网（一次性，由 TokenPlan 自动完成）：

1. 安装 `cmspro.tokenplan`，配置模型策略（倍率、是否免费、免费日额度）
2. 安装/升级时自动创建一个固定 OAuth 客户端 `cmspro_aidev_official`
   （`client_type=oauth`，回调固定 `{APP_URL}/api/tokenplan/site/callback`），
   全站所有客户站点共用它，**不需要再建第二个客户端**
3. `APP_URL` 必须是官网对外正式地址；CmsproSso 设 `quick_mode=server`
4. Nginx 把 `/open/llm/` 反代到 Go（`127.0.0.1:9501`），详见 TokenPlan 应用 `doc/README.md` 第八章

客户站点：

1. 安装 AI 开发助手后无需任何配置（官网地址与站点身份已内置）
2. 能访问官网（浏览器要跳官网登录，服务器要调登记/换令牌接口）
3. 若客户端与官网同机，网关地址可填 `http://127.0.0.1:9501/open/llm/tokenplan/v1` 绕开外网

## 二、连接流程（管理员视角只有一步）

后台「模型管理」→ 官方分组右侧「登录官方」→ 直接弹独立官方登录窗口（与「模型服务」页一致，
官网地址与本站身份安装时已内置，无需先填表单）：

1. 客户端向官网 `POST /api/tokenplan/site/register` 自助登记（幂等，携带 site_id）
2. 官网 `POST /api/tokenplan/site/handoff` 校验密钥，返回一次性授权跳转地址
3. 浏览器跳官网统一授权入口 → 302 到统一登录页 `https://sso.cmspro.cn/oauth/authorize`（已登录则直接确认）
4. 官网回调换令牌、取官方账号、绑定站点 → 302 回本站
   `/admin/cmspro/aidev/tokenplan/callback?ticket=…`
5. 客户端用 ticket + 站点密钥换长期站点令牌（`tps_…`，一年，重连即轮换）
6. 拉官方模型清单：请求官网 `GET /api/tokenplan/models`（PHP 直出，与「模型策略」同源），
   upsert 成本地 `source=tokenplan` 记录（`api_base=Go 网关`、`api_key=站点令牌`）

> 清单为什么不走 Go 的 `/v1/models`：Go 内部接口限制了来源（「内部接口仅允许本机调用」），
> 一旦 Go→PHP 来源校验不通过，清单会被一并拦成 SSE 错误，客户端就只能沿用旧记录，
> 表现为「只显示个别模型」或与官网策略页不一致。同步清单改走 PHP 端点即可绕开该限制，
> 对话仍走 Go（计费在 Go 侧）。

### 订阅与额度入口（v2.20.13 起）

「模型服务」不再作为左侧独立菜单（`admin_menus.code='admin_cmspro_aidev_tokenplan'`，升级自动移除），
页面与路由保留，改为两个弹层入口：

- 模型管理页：官方分组条右侧「订阅与额度」按钮 → 弹层内嵌 `/admin/cmspro/aidev/tokenplan`
- 对话页：模型下拉里「CMSPRO官方（x）」组头右侧同名按钮 → 同一个弹层

同版本还把模型页基座提示条里的「设置基座默认模型」「管理基座模型」由新开窗口改为弹层。

### 套餐与价格：带票据打开官网价目页（v2.20.14 起）

价目页是官网页面，在弹层 iframe 里属跨站访问，官网登录 Cookie 会被浏览器当第三方 Cookie
拦掉，用户会在弹层里反复被要求登录。改法：

1. 点「套餐与价格」先请求 `POST /admin/cmspro/aidev/tokenplan/pricing-url`；
2. 本站服务端用已保存的站点令牌（`tps_…`）向官网 `POST /api/tokenplan/site/pricing-session`
   换一张 2 小时内的票据，返回 `https://官网/api/tokenplan/pricing?ticket=…`；
3. 弹层打开该地址，官网据此显示「已登录 CMSPRO 官方：昵称（站点名）」，可直接微信/支付宝
   扫码购买，支付成功后额度自动落到本站点；
4. 换票据失败（未连接官方/官网不可达）时回退到无票据价目页，只读浏览并提示原因。

之后打开模型页/点「刷新」自动同步清单：`TokenplanRemote::syncLocalModels()`
把 `x_multiplier` / `x_is_free` / `x_free` 落到本地 `app_cmspro_aidev_models` 的
`multiplier` / `is_free` / `free_quota` 三列（客户端不装 TokenPlan，本地没有策略表，
这是倍率与免费标记的唯一来源）。字段为 `null` 表示官网未返回，页面显示「倍率未知」
而不是臆造 `×1`；官网返回空清单时同步接口直接报错，不会静默当作「已对齐」。

## 三、数据与字段

表 `app_cmspro_aidev_tokenplan_accounts`（单行语义）：

| 字段 | 说明 |
| --- | --- |
| `base_url` | 官网地址（安装时内置 `https://v5.cmspro.cn`；为空时读取回退同值，可在「模型服务」页查看） |
| `gateway_base_url` | Go 网关地址（留空由 `base_url` 推导为 `{官网}/open/llm/tokenplan/v1`，本地联调或 Go 独立部署时可单独填） |
| `client_id` | 实为站点标识 `site_id`（安装时自动生成，如 `aidev_9058b41b…`） |
| `client_secret` | 实为站点密钥（安装时自动生成，Crypt 加密，后台不展示不填写） |
| `access_token` / `expires_at` | 站点令牌（加密），过期或断开即失效 |
| `official_uid` / `official_account` / `official_nickname` | 回填的官方账号信息 |
| `status` | `1` 已连接 / `0` 未连接 |
| `last_check_at` | 最近一次身份校验时间 |

官网侧记录：`app_cmspro_tokenplan_sites`（站点自助登记、令牌哈希、绑定账号），
`app_cmspro_tokenplan_settings`（统一授权入口的 SSO 客户端密钥，只存官网）。

## 四、后台接口（`Routes/admin.php`，`web` + `auth:admin`）

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/admin/cmspro/aidev/tokenplan` | **模型服务概览页**（客户端视角）：套餐、剩余 Token/会话、今日用量、连接信息 |
| GET | `/admin/cmspro/aidev/tokenplan/connect` | 登记站点并跳官网统一授权入口（直连场景保留） |
| GET | `/admin/cmspro/aidev/tokenplan/connect-url` | 同上但只返回授权地址 JSON，供前端**独立弹窗**打开（页面实际用这个） |
| GET | `/admin/cmspro/aidev/tokenplan/done` | 登录结果页（弹窗内打开）：`ok=1` 通知父页面并自动关窗，`ok=0&msg=` 显示原因待用户关闭 |
| GET | `/admin/cmspro/aidev/tokenplan/callback` | 接收一次性 ticket，换令牌并同步模型 |
| GET | `/admin/cmspro/aidev/tokenplan/status` | 连接状态 JSON（含 `subscription`、`usage{today_sessions,today_tokens,today_billed,month_tokens}`、`pricing_url`） |
| POST | `/admin/cmspro/aidev/tokenplan/save` | 保存官网地址与网关地址（自动生成/保留站点身份） |
| POST | `/admin/cmspro/aidev/tokenplan/disconnect` | 断开：清令牌与官方模型记录，保留站点身份 |

### 4.1 概览页与购买的边界

客户端不存钱、不下单：

- 额度与用量：整页数据来自官网 `GET /api/tokenplan/me`（经 `status` 代理），本站不重复记账。
- **当前套餐不显示「未购买」**：未购买套餐的站点在官网自动归属**默认套餐**（官网套餐管理里标记唯一的默认套餐），
  `me` 返回的 `subscription` 带 `is_default=1` 与默认套餐额度，页面提示「未购买套餐，自动使用默认套餐」。
- 模型清单：模型页打开/点「刷新」时调用 `POST /admin/cmspro/aidev/tokenplan/sync` 重新拉 `/v1/models`，
  倍率、免费标记、上下架立即与官网「模型策略」页对齐（无需重新登录）。
- 套餐购买：点「套餐与价格」打开官网公开价目页 `{base_url}/api/tokenplan/pricing`，
  登录官网账户后在官网完成购买，额度变动由官网订阅表实时生效。
- 概览页只读：没有本地充值、没有本地订单、没有本地套餐编辑入口。

### 4.2 登录官方为什么要独立弹窗

后台页面本身运行在框架 iframe 容器里，整页跳 `sso.cmspro.cn` 会被容器拦截或在授权回来时
无法同步状态。做法与 CmsproSso 账号绑定一致（`Views/Admin/_partials/_js_official_login.blade.php`）：

1. 点击瞬间同步 `window.open('', 'cmspro_aidev_official_login', …)` 抢占独立弹窗（异步回调里开窗会被拦）；
2. 弹窗内先写「正在打开官方登录页」，前端再取 `/tokenplan/connect-url` 或先 `save` 再取；
3. 拿到授权地址后让弹窗自己跳转，走完 SSO 授权回本后台回调；
4. 回调处理完统一跳 `/tokenplan/done`：成功时结果页 `postMessage`（带 `sid` 会话号）通知父页面并
   **自动关闭弹窗**，父页面收到消息即整页刷新；失败时结果页显示原因、**不自动关闭**，父页面只提示不关窗；
5. 会话号防串扰：前端每次点登录生成 `sid`，经 `connect-url` 存进 state 上下文，结果页原样带回；
   父页面只认与本次相同的 `sid`，旧弹窗残留的失败消息不会把新一次登录提示成「未完成」；
6. 兜底：若结果页没发出消息（如用户手动关窗），父页面每 800ms 检测 `win.closed` 也会刷新一次。

模型页的「登录官方」与「模型服务」页共用同一 helper，点击直接开窗、成功后自动关窗并刷新；
官网地址 / 网关地址 / 断开连接改由旁边的「连接设置」层处理，那里只做保存与断开，不再触发登录。

## 五、排错

| 现象 | 原因 | 处理 |
| --- | --- | --- |
| 弹层提示「未配置」 | 账号表 `base_url` 为空 | 正常会回退 `https://v5.cmspro.cn`；出现说明 `TokenplanAccount` 行缺失（重新执行一次应用升级/安装种子即可） |
| 保存提示「官网暂不可达」 | 服务器访问不到官网 | 检查网络/域名解析；地址必须 http(s) 可达 |
| 授权页提示「链接已失效」 | handoff 超过 10 分钟或已消费 | 回后台重新点「登录官方」 |
| 点登录没反应/提示窗口被拦截 | 浏览器拦截弹出窗口 | 允许本站弹窗后重试；弹窗名固定 `cmspro_aidev_official_login`，重复点击复用同一窗口 |
| 结果页「官网换取登录令牌失败」 | 官网明文密钥与统一登录客户端 `secret_hash` 不是同一对（历史升级只写过一边，换令牌返回 `invalid_client`） | 在官网「TokenPlan → 应用设置 → 统一授权客户端」点**重新生成并同步密钥**（`POST /api/admin/cmspro/tokenplan/settings/repair-sso`），再回客户端重新点「登录官方」 |
| 结果页「官网登录未完成：已取消官方登录授权」 | SSO 回跳带 `error=access_denied`，或授权码缺失 | 重新发起一次登录；若反复出现，先按上一条修复密钥，再查官网 `storage/logs` 里 SSO 令牌交换的响应体 |
| 拉模型清单为空 | 网关 `/open/llm/...` 404 | 客户端 Nginx 未反代；测试可把网关地址填成 Go 直连地址 |
| 对话 401 | 站点令牌过期/已轮换 | 断开后重新登录官方 |
| 对话 429 / 402 | 免费额度用尽 / 默认套餐或付费套餐额度用尽 | 「模型服务」页看余额，去官网价目页购买更高档套餐 |
| 对话无输出 / 空回复 | 官网对未授权的请求返回 **HTTP 200 + 流内 `error`**（不是 401），非流式请求按 JSON 解析会判成成功 | v2.20.17 起 `ModelRetryHandler::parseChatResponse()` 会识别 JSON 与 SSE 两种形态的 `error.message`，界面直接显示官网原因（如「访问令牌无效或已过期」） |

### 未登录状态到底能不能对话（v2.20.17 起明确）

- 不能。直接向 `https://v5.cmspro.cn/open/llm/tokenplan/v1/chat/completions` 发空令牌请求，实测返回 `HTTP 200`，`choices[0].delta` 为空、`finish_reason=stop`，真正的失败原因在 `error.message`：「访问令牌无效或已过期，请在 AI 开发助手中重新连接官方」。网关在无站点身份时不做默认套餐归属，不放行任何生成内容。
- 流式对话（主路径）本来就会把流内 `error` 转成 `type=error` 红条；本次补上非流式请求（记忆提取等）的同类识别，避免「假成功 + 空回复」。

### 未绑定官方账号时官方模型不可选（v2.20.16 起）

对话页模型下拉里，「CMSPRO官方（x）」分组仍展示已同步的模型（保留免费/倍数标签），但未绑定官方账号时整组置灰：

- 点击官方模型不会切换选中，只提示「未绑定 CMSPRO 官方账号，请先在『订阅与额度』中绑定后再选用」。
- 绑定状态取自 `GET /admin/cmspro/aidev/tokenplan/status` 的 `connected` 字段；该接口异常时按已绑定处理，避免误禁。
- 若当前选中的正是官方模型（例如绑定后被断开），加载下拉后会自动回退到可用的非官方模型（优先默认模型），输入框模型名同步更新。

## 六、边界

- 未登录官方：模型列表与对话行为与接入前完全一致（探测异常静默降级）；但用官方模型对话会被官网拒绝并显示官网原因，不会产出内容。
- 官方模型记录只允许改启用状态，其余字段由同步覆盖，避免本地改写导致计费口径不一致。
- 远端模式不预占额度：准入与扣减都在官网 Go 侧，客户端仅透传 429/401/402 的提示。
- 站点令牌只在服务端之间流转，浏览器只看得到一次性 handoff / ticket。
- **站点身份与同站点其它 AI 应用共享（v2.20.18 起）**：本机只生成一对 `site_` 标识与密钥，落在 `storage/app/cmspro/official_site.json`（0600），AI 基座等应用读同一个文件。同一台站点只有一个 `site_id`，官网「用户管理」只有一条站点、一份套餐，不会因装了多个 AI 应用被算成多个用户重复扣费。
- 旧 `aidev_` 身份在下次登录/登记时自动迁移为共享身份，旧站点令牌随之清空，需要重新登录一次；迁移不影响本地会话与模型记录。
- 官网侧允许多令牌（v1.1.18 起，`app_cmspro_tokenplan_site_tokens`）：两个应用各自登录各持一份令牌，互不顶掉，都归属同一个站点。
- **「登录账号」显示口径（v2.20.19 起）**：统一为 `昵称（UID:2）`（如 `cmspro（UID:2）`）。昵称由官网按「昵称 → 用户名」兜底，本地为空时会用官网 `/api/tokenplan/me` 的值回填一次，老账号不用重新登录也能补上名字。
- **无模型可选时的模型按钮（v2.20.20 起）**：对话页模型按钮初始文案是「加载中...」，之前接口返回空列表、请求失败或没有 `is_default` 模型时没有任何分支改写它，按钮会一直卡在加载中。现在三种情况都收口：空列表 → 「暂无可用模型」（点开下拉提示去「模型管理」添加）；接口失败 → 「模型列表加载失败，请刷新页面重试」；有模型但无默认模型 → 自动选中第一个。
- **登录回调地址随本次请求携带（v2.20.21 起）**：`handoff` 除了 `return_path` 还带上 `callback_url`（当前浏览器访问本站所用的同源完整 URL，如内网 IP / localhost / 端口），官网授权完成后直接 302 回它，不再依赖官网登记的 `site_url`。内网/本地访问后台时也能回到当前浏览器可访问的地址，且在 `site_url` 被别的主机覆盖时不受影响；老版本官网忽略该字段，行为不变。