# TokenPlan 集成说明（AI 开发助手侧）

TokenPlan（`cmspro.tokenplan`）**只部署在 CMSPRO 官网**，为各客户站点的 AI 开发助手提供
「CMSPRO官方」模型分组。客户端站点**不安装** TokenPlan，Aidev 自己实现 OAuth 客户端：

- 授权与身份：客户端 → 官网 CmsproSso OAuth → 拿到访问令牌
- 模型清单：客户端 → 官网 Go 通道 `GET {网关}/models`
- 对话请求：客户端 → 官网 Go 通道 `POST {网关}/chat/completions`（`Authorization: Bearer <令牌>`）
- 额度、倍率、免费策略：全部在官网 TokenPlan 判定与结算，客户端不再本地计费

Aidev 侧因此有两套形态，同一份代码自适应：

| 形态 | 判定 | 行为 |
| --- | --- | --- |
| 本地安装（官网自身） | `TokenplanBridge::gateway()` 能取到网关 | 优先走本地 Gateway，本地模拟/结算 |
| 远端官方（客户站点） | 取不到网关但已 OAuth 连接 | 走官网 Go 网关，`begin/addUsage/finish` 全部空操作 |

## 一、前置条件

官网（一次性，人工配置）：

1. 安装 `cmspro.tokenplan`，配置模型策略（倍率、是否免费、免费日额度）
2. CmsproSso 设 `quick_mode=server`（否则 OAuth 授权端不可用）
3. 官网后台「客户端管理」创建 `client_type=oauth` 的客户端，记下 `client_id` / `client_secret`，
   并把客户端站点的回调地址加入白名单：
   `http(s)://{客户端域名}/admin/cmspro/aidev/tokenplan/callback`
4. Nginx 把 `/open/llm/` 反代到 Go（`127.0.0.1:9501`），详情见 TokenPlan 应用 `doc/README.md` 第八章

客户端站点：

1. 能在浏览器访问官网（OAuth 跳转发生在用户浏览器）
2. 服务器能访问官网 Go 网关地址（服务端拉模型清单、转发对话）
3. 若客户端与官网同机，可直接用 `http://127.0.0.1:9501/open/llm/tokenplan/v1` 避开外网 TLS

## 二、连接流程

后台「模型管理」页 → 官方分组右侧「连接官方」→ 弹层填写：

| 字段 | 说明 |
| --- | --- |
| 官网地址 | 如 `https://www.cmspro.cn`，只用于授权/换令牌/身份查询（PHP 侧） |
| 客户端 ID / 密钥 | 官网客户端管理里创建的值，密钥 Crypt 加密入库 |
| 网关地址 | 可选；留空自动取「官网地址 + `/open/llm/tokenplan/v1`」，Go 与 PHP 不同域时单独填 |
| 回调地址 | 只读展示，需与官网白名单完全一致 |

点「保存并授权登录」→ 跳官网登录 → 确认授权 → 回调：

1. `state` 比对（Cache 600 秒，一次性）
2. `POST {官网}/api/cmspro/sso/oauth/token` 换令牌（`grant_type=authorization_code`）
3. `GET {官网}/api/tokenplan/me` 回填官方账号（`official_uid/nickname`）与绑定状态
4. `GET {网关}/models` 拉模型清单，upsert 成本地 `source=tokenplan` 的模型记录
   （`api_base=网关地址`、`api_key=令牌`）

之后打开模型页/对话页会自动按 60 秒节流同步清单，模型增删无需手工干预。
官方分组里的模型在对话页排在最前，`TokenplanBridge::decorate()` 用官网清单补齐
`multiplier` / `is_free` / `free_quota` / `official_available`。

## 三、数据与接口

表 `app_cmspro_aidev_tokenplan_accounts`（单行语义，取最新一条，`status=1` 优先生效）：

| 字段 | 说明 |
| --- | --- |
| `base_url` | 官网地址（PHP 决策面） |
| `gateway_base_url` | Go 网关地址（留空则由 `base_url` 推导） |
| `client_id` / `client_secret` | OAuth 客户端凭据，密钥加密 |
| `access_token` / `expires_at` | 访问令牌（加密），过期即视为断开 |
| `official_uid` / `official_account` / `official_nickname` | 回填的官方账号信息 |
| `status` | `1` 已连接 / `0` 已断开 |
| `last_check_at` | 最近一次身份校验时间 |

接口（`Routes/admin.php`，`web` + `auth:admin`）：

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/admin/cmspro/aidev/tokenplan/connect` | 跳官网授权页（未配置时回 `?tokenplan=no_config`） |
| GET | `/admin/cmspro/aidev/tokenplan/callback` | 授权回调，换令牌并同步模型 |
| GET | `/admin/cmspro/aidev/tokenplan/status` | 连接状态 JSON（供模型页/对话页提示） |
| POST | `/admin/cmspro/aidev/tokenplan/save` | 保存官网地址、客户端凭据、网关地址 |
| POST | `/admin/cmspro/aidev/tokenplan/disconnect` | 断开：清令牌与官方模型记录，保留地址凭据 |

## 四、视图

- `Views/Admin/models.blade.php`：官方分组标题带计数与未连接提示；「连接官方」按钮打开弹层；
  表格来源列显示「CMSPRO官方」，`API 地址` / `API Key` 显示「由 CMSPRO官方管理」；
  操作列只保留启停，策略设置只读引导「由官网 TokenPlan 后台管理」。
- `Views/Admin/_partials/_js_model.blade.php`：模型下拉分三组，
  「CMSPRO官方」置顶（显示「免费」或 `×倍率`），未连接时组头提示，状态取自
  `/admin/cmspro/aidev/tokenplan/status`。

## 五、排错

| 现象 | 原因 | 处理 |
| --- | --- | --- |
| 拉模型清单为空、下拉无官方模型 | 网关 `/open/llm/...` 返回 404 | 客户端站点 Nginx 未反代；测试可临时把网关地址填成 Go 直连地址 |
| 拉模型 401 | 令牌过期/被撤销 | 断开后重新授权 |
| 对话返回 429 | 免费额度用尽或订阅余量不足 | 官网后台看用量，或购买套餐 |
| 对话返回 402 | 付费模型无生效订阅 | 官网订阅套餐 |
| 弹层提示「未配置」 | `base_url` 或客户端凭据为空 | 补全后重试 |

## 六、边界

- 未安装/未连接 TokenPlan：模型列表与对话行为与接入前完全一致（探测异常静默降级）。
- 官方模型记录只允许改启用状态，其余字段由同步覆盖，避免本地改写导致计费口径不一致。
- 远端模式不预占额度：准入与扣减都在官网 Go 侧，客户端仅透传 429/401/402 的提示。
