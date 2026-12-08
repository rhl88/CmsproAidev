# TokenPlan 集成说明（AI 开发助手侧）

TokenPlan（`cmspro.tokenplan`）是可选依赖应用，为对话提供「CMSPRO官方」模型分组。
Aidev 侧只做三件事：打标、排序、计费挂点，**不代理 AI 请求**——
模型调用仍由 AI 基座经本地服务的 Go 通道（`127.0.0.1:9501`）转发。

## 一、桥接层

`Support/TokenplanBridge.php`：以 `class_exists(App\Apps\CmsproTokenplan\Services\Gateway::class)`
探测应用是否安装，任何异常静默降级（未安装时所有方法等同空操作，不影响原有模型链路）。

| 方法 | 说明 |
| --- | --- |
| `installed()` | TokenPlan 是否可用 |
| `gateway()` | 取 Gateway 单例，异常返回 null |
| `status()` | 返回 `installed / bound / models / fingerprint` 等 |
| `decorate(array $models)` | 对基座来源模型打 `source=tokenplan`、`multiplier`、`is_free` 标记（id 不变） |
| `begin(int $baseModelId, string $sessionId)` | 调用前准入；不放行时返回 `allowed=false` 与原因 |
| `addUsage(string $logKey, array $usage)` | 每轮结束累加 Token（同一 `log_key` 复用，避免重复计会话） |
| `finish(string $logKey)` | 对话收尾 |

## 二、模型列表

`Services/ModelService.php` 的 `list()` / `listAll()` 末尾调用 `TokenplanBridge::decorate()`，
再经 `sortByOrigin()` 排序：`tokenplan(0) → local(1) → aibase(2)`，同级按默认、ID。
打标只改元数据不改 id，因此会话记录、默认模型、Auto Mode 候选链全部无需改动。

## 三、计费挂点

`Services/AidevService.php`：

- `chatViaBase()`：`base_model_id` 校验后 `begin()`，失败直接返回原因；
  调用返回后 `addUsage($result->usage->toArray())` + `finish()`。
- `chatStream()`（基座来源）：注入缓存控制后、工具循环前 `begin()`，
  不放行时下发 `error` 事件 + `[DONE]` 并结束；每轮 `$stream->getReturn()`
  后 `addUsage($streamResult['usage'])` + `finish()`。

免费模型只在 TokenPlan 内做每日会话/Token 限额校验，不扣套餐；
付费模型要求已绑定官方账号且有有效订阅。

## 四、视图

- `Views/Admin/_partials/_js_model.blade.php`：模型下拉按来源分三组，
  「CMSPRO官方」置顶（显示「免费」或 `×倍率` 徽标，未绑定时组头提示
  「未绑定官方账号」，状态取自 `GET /admin/cmspro/tokenplan/account/status`），
  其后「自建模型」，最后「AI 基座模型」（默认收起）。
- `Views/Admin/models.blade.php`：来源列显示「CMSPRO官方」+ 倍率；
  `api_base` / `API Key` 显示「由 TokenPlan 管理」；操作列仅「策略设置」
  （跳转 `/admin/cmspro/tokenplan/policies`）；分组计数条新增官方模型计数。

## 五、边界

- TokenPlan 未安装：Bridge 探测失败 → 模型列表与对话行为与接入前完全一致。
- TokenPlan 已安装但未配置任何策略：`decorate` 不打标，对话页不出现官方分组。
- TokenPlan 已安装且配置了策略但未绑定账号：免费模型可用，付费模型在准入时
  返回「需先绑定 CMSPRO 官方账号」。
