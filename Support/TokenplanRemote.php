<?php

namespace App\Apps\CmsproAidev\Support;

use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\TokenplanAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TokenPlan 远端客户端（OAuth 客户端 + 官方模型目录）
 *
 * 客户端站点不安装 TokenPlan：本类负责
 * 1. OAuth2 授权码流程（跳转官网 /sso/oauth/authorize，回跳本站 callback，换令牌）
 * 2. 凭 Bearer 令牌调官网自检接口 /api/tokenplan/me（官方侧顺手完成站点绑定）
 * 3. 拉官网 Go 通道模型清单，把官方模型同步成本应用可调用的本地记录
 *    （source=tokenplan，api_base 指向官网 Go 网关，api_key 为本次 OAuth 令牌）
 *
 * 不修改 CmsproSso：只按它的公开 API 契约做客户端。
 */
class TokenplanRemote
{
    /** 模型清单缓存（秒） */
    public const MODELS_TTL = 60;

    /** OAuth state 有效期（秒） */
    public const STATE_TTL = 600;

    protected const MODELS_CACHE = 'cmspro_aidev_tokenplan_models';

    /**
     * 当前连接记录
     */
    public function account(): ?TokenplanAccount
    {
        try {
            return TokenplanAccount::current();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 是否已具备连接条件（安装后即内置官网地址，开箱可用）
     */
    public function configured(): bool
    {
        // 账号表 base_url 为空时回退官方默认地址，因此安装后即视为已配置
        return $this->baseUrl() !== '';
    }

    /**
     * 确保本机站点身份存在（site_id + site_secret）
     *
     * 安装 AI 开发助手时即生成，管理员看不到也不需要填：它就是本站点在官网的
     * 唯一标识与请求签名密钥，用于自助登记与 ticket 兑换。
     */
    public function ensureIdentity(): bool
    {
        $account = $this->account();

        if ($account === null) {
            return false;
        }

        // 未显式配置官网地址时落库官方默认地址，保证注册/签名链路可用
        if (trim((string) $account->base_url) === '') {
            $account->base_url = $this->baseUrl();
            $account->save();
        }

        // 站点身份与同站点其它 AI 应用共用：一台机器只有一个 site_id，
        // 官网站点表只会有一条记录，避免同一账号被算成多个站点重复扣费
        $identity = app(SiteIdentity::class)->get();
        $changed = false;

        if ((string) $account->client_id !== $identity['site_id']) {
            $account->client_id = $identity['site_id'];
            $changed = true;
        }

        if ($account->getClientSecret() !== $identity['site_secret']) {
            $account->setClientSecret($identity['site_secret']);
            $changed = true;
        }

        if (! $changed) {
            return true;
        }

        // 身份换了（或首次生成）：旧站点令牌对新身份无效，清掉让用户重新登录一次
        if ($account->getAccessToken() !== '') {
            $account->setAccessToken('');
        }
        $account->status = TokenplanAccount::STATUS_DISCONNECTED;
        $account->official_uid = '';
        $account->official_account = '';
        $account->official_nickname = '';
        $account->expires_at = null;
        $account->save();

        return true;
    }

    /**
     * 站点根地址（回跳与登记用，scheme://host[:port]）
     */
    public function siteUrl(): string
    {
        $url = url('/');
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return rtrim($url, '/');
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * 站点名称（仅用于官网后台识别这是哪个客户）
     */
    public function siteName(): string
    {
        $name = trim((string) config('app.name', ''));

        if ($name !== '' && ! in_array(strtolower($name), ['laravel', 'cmspro'], true)) {
            return $name;
        }

        return (string) parse_url($this->siteUrl(), PHP_URL_HOST);
    }

    /**
     * 向官网自助登记本站（幂等）
     *
     * @return array{success:bool, message:string}
     */
    public function register(): array
    {
        if (! $this->ensureIdentity()) {
            return ['success' => false, 'message' => '尚未内置官网地址'];
        }

        $account = $this->account();

        try {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl() . '/api/tokenplan/site/register', [
                'site_id' => (string) $account->client_id,
                'site_url' => $this->siteUrl(),
                'site_name' => $this->siteName(),
                'site_secret' => $account->getClientSecret(),
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网：' . $e->getMessage()];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('登记接口返回 HTTP ' . $response->status())),
            ];
        }

        return ['success' => true, 'message' => 'ok'];
    }

    /**
     * 是否已拿到可用令牌
     */
    public function connected(): bool
    {
        $account = $this->account();

        return $account !== null && $account->tokenUsable();
    }

    /**
     * 官网基础地址（去尾斜杠）
     *
     * 账号表里为空时回退到官方站默认地址，保证安装后即指向官方站，而不是空着等人工填。
     */
    public function baseUrl(): string
    {
        $stored = rtrim(trim((string) ($this->account()?->base_url ?? '')), '/');

        if ($stored !== '') {
            return $stored;
        }

        return self::defaultBaseUrl();
    }

    /**
     * 官方站默认地址
     *
     * 全系统统一口径：官网业务站（统一登录页、TokenPlan 服务端接口、Go 网关反代）
     * 均在 https://v5.cmspro.cn；www 只是别名，不能再写回客户端本站域名（app.url）。
     */
    public const DEFAULT_OFFICIAL_BASE = 'https://v5.cmspro.cn';

    /**
     * 官方站默认地址（客户端可在「登录官方」弹层里改）
     */
    public static function defaultBaseUrl(): string
    {
        return self::DEFAULT_OFFICIAL_BASE;
    }

    /**
     * Go 网关基础地址（模型/对话数据面）
     *
     * 默认取「官网地址 + /open/llm/tokenplan/v1」；官网把 Go 放在独立域名/端口
     * （如内网 127.0.0.1:9501）时可单独配置，避免客户端绕公网 TLS。
     */
    public function modelsBase(): string
    {
        $explicit = trim((string) ($this->account()?->gateway_base_url ?? ''));

        if ($explicit !== '') {
            return rtrim($explicit, '/');
        }

        return $this->baseUrl() . '/open/llm/tokenplan/v1';
    }

    /**
     * 本站回调地址（必须与官网客户端白名单完全一致）
     */
    public function redirectUri(): string
    {
        return url('/admin/cmspro/aidev/tokenplan/callback');
    }

    /**
     * 发起官方连接：登记站点 → 换取一次性授权跳转地址
     *
     * 客户端只在服务端与官网交换 site_secret，浏览器只看到一次性 handoff，
     * 因此客户站点无需在官网建 OAuth 客户端、无需配置回调白名单。
     *
     * @return array{success:bool, message:string, url:string}
     */
    public function authorizeUrl(string $sid = ''): array
    {
        $register = $this->register();

        if (! $register['success']) {
            return ['success' => false, 'message' => $register['message'], 'url' => ''];
        }

        $account = $this->account();
        $state = bin2hex(random_bytes(16));

        // 记录发起本次登录的页面会话号，结果页据此回溯给对应页面
        Cache::put(self::stateKey($state), ['sid' => $sid], self::STATE_TTL);

        try {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl() . '/api/tokenplan/site/handoff', [
                'site_id' => (string) $account->client_id,
                'site_secret' => $account->getClientSecret(),
                'state' => $state,
                'return_path' => '/admin/cmspro/aidev/tokenplan/callback',
                // 本次登录的完整回调地址：浏览器此刻访问本站所用的 host（内网 IP / localhost 也可），
                // 官网授权完成后直接 302 回它，不再依赖官网登记的 site_url
                'callback_url' => $this->redirectUri(),
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网授权入口：' . $e->getMessage(), 'url' => ''];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('授权入口返回 HTTP ' . $response->status())),
                'url' => '',
            ];
        }

        return ['success' => true, 'message' => 'ok', 'url' => (string) ($json['data']['authorize_url'] ?? '')];
    }

    /**
     * 校验并消费 state（一次性）
     *
     * 返回本次登录的上下文（含前端传入的会话号 sid），用于结果页把「这次登录」的结果
     * 精确回传给发起它的页面，旧弹窗残留的失败消息不会串到新一次登录。
     *
     * @return array{sid:string}|null
     */
    public function consumeState(string $state): ?array
    {
        if ($state === '') {
            return null;
        }

        $payload = Cache::pull(self::stateKey($state));

        if ($payload === null) {
            return null;
        }

        return is_array($payload) ? $payload : ['sid' => ''];
    }

    /**
     * 用官网回跳的一次性 ticket 换站点令牌
     *
     * @return array{success:bool, message:string, token:string, expires_in:int}
     */
    public function exchange(string $ticket): array
    {
        $account = $this->account();

        if ($account === null || ! $this->configured()) {
            return ['success' => false, 'message' => '尚未内置官网地址', 'token' => '', 'expires_in' => 0];
        }

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post($this->baseUrl() . '/api/tokenplan/site/token', [
                    'site_id' => (string) $account->client_id,
                    'site_secret' => $account->getClientSecret(),
                    'ticket' => $ticket,
                ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网授权接口：' . $e->getMessage(), 'token' => '', 'expires_in' => 0];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('授权接口返回 HTTP ' . $response->status())),
                'token' => '',
                'expires_in' => 0,
            ];
        }

        return [
            'success' => true,
            'message' => 'ok',
            'token' => (string) ($json['data']['access_token'] ?? ''),
            'expires_in' => (int) ($json['data']['expires_in'] ?? 0),
        ];
    }

    /**
     * 官网自检（同时触发官网侧按令牌完成站点绑定）
     *
     * @return array{success:bool, message:string, data:array}
     */
    public function me(): array
    {
        $token = $this->account()?->getAccessToken() ?? '';

        if (! $this->connected() || $token === '') {
            return ['success' => false, 'message' => '尚未连接 CMSPRO 官方账号', 'data' => []];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->get($this->baseUrl() . '/api/tokenplan/me');
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网：' . $e->getMessage(), 'data' => []];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('官方接口返回 HTTP ' . $response->status())),
                'data' => [],
            ];
        }

        return ['success' => true, 'message' => 'ok', 'data' => (array) ($json['data'] ?? [])];
    }

    /**
     * 价目页登录票据
     *
     * 价目页是在本应用「订阅与额度」弹层里用 iframe 打开的官网页面，跨站 iframe 里
     * 官网登录 Cookie 属第三方 Cookie 会被浏览器拦掉。因此由本站服务端拿着站点令牌
     * 向官网换一张短期票据，浏览器只带票据打开页面，官网据此识别「哪个站点的哪个
     * 官方账号」，购买时同样凭票据下单，不会在弹层里反复要求登录。
     *
     * @return array{success:bool,message:string,url:string,ticket:string,expires_at:string}
     */
    public function pricingSession(): array
    {
        $token = $this->account()?->getAccessToken() ?? '';

        if (! $this->connected() || $token === '') {
            return ['success' => false, 'message' => '尚未连接 CMSPRO 官方账号', 'url' => '', 'ticket' => '', 'expires_at' => ''];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->acceptJson()
                ->post($this->baseUrl() . '/api/tokenplan/site/pricing-session');
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网价目接口：' . $e->getMessage(), 'url' => '', 'ticket' => '', 'expires_at' => ''];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('官网价目接口返回 HTTP ' . $response->status())),
                'url' => '',
                'ticket' => '',
                'expires_at' => '',
            ];
        }

        return [
            'success' => true,
            'message' => 'ok',
            'url' => (string) ($json['data']['url'] ?? ''),
            'ticket' => (string) ($json['data']['ticket'] ?? ''),
            'expires_at' => (string) ($json['data']['expires_at'] ?? ''),
        ];
    }

    /**
     * 官方模型清单
     *
     * 优先走官网 PHP 的 `GET /api/tokenplan/models`（与「模型策略」页同源，不经过
     * Go 内部接口，不会被「内部接口仅允许本机调用」拦掉）；返回结构与 OpenAI
     * `/v1/models` 一致（object=list + data 列表），兼容早期部署的裸结构。
     *
     * @return array<int,array<string,mixed>>
     */
    public function models(bool $fresh = false): array
    {
        if (! $fresh) {
            $cached = Cache::get(self::MODELS_CACHE);

            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        }

        $token = $this->account()?->getAccessToken() ?? '';

        if (! $this->connected() || $token === '') {
            return [];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->acceptJson()
                ->get($this->baseUrl() . '/api/tokenplan/models');
        } catch (\Throwable $e) {
            Log::warning('拉取 TokenPlan 模型清单失败', ['error' => $e->getMessage()]);

            return [];
        }

        $json = $response->json();
        $data = [];

        if (is_array($json)) {
            // ApiResponse 包裹：{code:0, data:{object:list, data:[...]}}
            $payload = $json['data'] ?? null;

            if (is_array($payload) && isset($payload['data']) && is_array($payload['data'])) {
                $data = $payload['data'];
            } elseif (is_array($payload) && (int) ($json['code'] ?? 0) === 0 && array_is_list($json['data'])) {
                // 兼容裸 OpenAI 结构：{object:list, data:[...]}
                $data = $payload;
            }

            if ($data === [] && isset($json['message']) && $json['message'] !== '') {
                Log::warning('TokenPlan 模型清单为空', ['message' => $json['message'], 'status' => $response->status()]);
            }
        }

        // 空结果不缓存：官网尚未升级/网关未就绪时，下一次读取要能立即重试
        if ($data !== []) {
            Cache::put(self::MODELS_CACHE, $data, self::MODELS_TTL);
        }

        return $data;
    }

    /**
     * 把官方模型同步成本应用可调用的模型记录（source=tokenplan）
     *
     * 官方模型不能直接写死在本地：倍率、免费策略、上下架都由官网控制，
     * 这里只同步「可用标识」，调用时 api_key 为本人令牌，计费在官网 Go 侧完成。
     *
     * @return array{added:int, updated:int, removed:int}
     */
    public function syncLocalModels(): array
    {
        $data = $this->models();
        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0];

        if ($data === [] || ! $this->connected()) {
            return $stats;
        }

        $token = $this->account()?->getAccessToken() ?? '';
        $apiBase = $this->modelsBase();
        $now = date('Y-m-d H:i:s');

        // 先按 model_key 去重：历史重复行会让 keyBy 只剩最后一条，导致同步时又新建一条
        $seen = [];
        foreach (ModelConfig::where('source', ModelConfig::SOURCE_TOKENPLAN)->orderBy('id')->get() as $row) {
            $key = (string) $row->model;

            if (isset($seen[$key])) {
                $row->delete();
                $stats['removed']++;
                continue;
            }

            $seen[$key] = $row->id;
        }

        $existing = ModelConfig::where('source', ModelConfig::SOURCE_TOKENPLAN)
            ->get()
            ->keyBy('model');

        $hasDefault = ModelConfig::where('is_default', 1)->where('status', 1)->exists();

        foreach ($data as $item) {
            $modelKey = (string) ($item['id'] ?? '');

            if ($modelKey === '') {
                continue;
            }

            $model = $existing->get($modelKey);

            // 官方倍率与免费标记随清单同步：客户端不装 TokenPlan，本地无策略表，
            // 页面上的「×N / 免费」只能来自官网 /v1/models 的 x_ 字段
            $multiplier = isset($item['x_multiplier']) ? (float) $item['x_multiplier'] : null;
            $isFree = isset($item['x_is_free']) ? (int) (bool) $item['x_is_free'] : null;
            $freeQuota = isset($item['x_free']) && is_array($item['x_free'])
                ? json_encode($item['x_free'], JSON_UNESCAPED_UNICODE)
                : null;

            if ($model === null) {
                ModelConfig::create([
                    'name' => $modelKey,
                    'source' => ModelConfig::SOURCE_TOKENPLAN,
                    'base_model_id' => 0,
                    'provider' => 'CMSPRO官方',
                    'multiplier' => $multiplier,
                    'is_free' => $isFree,
                    'free_quota' => $freeQuota,
                    'api_base' => $apiBase,
                    'model' => $modelKey,
                    'max_tokens' => 8192,
                    'temperature' => 0.7,
                    'top_p' => 1.0,
                    'context_length' => 128000,
                    'tool_rounds_limit' => 10,
                    'rpm_limit' => 0,
                    'timeout_seconds' => 120,
                    'max_retries' => 2,
                    'supports_tools' => 1,
                    'supports_vision' => 0,
                    'is_default' => $hasDefault ? 0 : 1,
                    'status' => 1,
                ]);

                // 密钥单独写：加密列不参与 create 的批量填充语义
                $model = ModelConfig::where('source', ModelConfig::SOURCE_TOKENPLAN)
                    ->where('model', $modelKey)
                    ->first();
                $model?->setEncryptedApiKey($token);
                $model?->save();

                $hasDefault = true;
                $stats['added']++;
                continue;
            }

            $model->name = $modelKey;
            $model->api_base = $apiBase;
            $model->multiplier = $multiplier;
            $model->is_free = $isFree;
            $model->free_quota = $freeQuota;
            $model->setEncryptedApiKey($token);
            $model->update_time = $now;
            $model->save();
            $stats['updated']++;
        }

        $remoteKeys = array_map(static fn ($item) => (string) ($item['id'] ?? ''), $data);

        foreach ($existing as $modelKey => $model) {
            if (! in_array((string) $modelKey, $remoteKeys, true)) {
                $model->delete();
                $stats['removed']++;
            }
        }

        return $stats;
    }

    /**
     * 断开连接：清空令牌与官网回填的账号信息（保留地址与客户端凭据，方便重连）
     */
    public function disconnect(): void
    {
        $account = $this->account();

        if ($account === null) {
            return;
        }

        $account->status = TokenplanAccount::STATUS_DISCONNECTED;
        $account->setAccessToken('');
        $account->expires_at = null;
        $account->official_uid = '';
        $account->official_account = '';
        $account->official_nickname = '';
        $account->save();

        Cache::forget(self::MODELS_CACHE);

        // 官方模型记录随之失效（令牌已清空，继续展示只会 401）
        ModelConfig::where('source', ModelConfig::SOURCE_TOKENPLAN)->delete();
    }

    protected static function stateKey(string $state): string
    {
        return 'cmspro_aidev_oauth_state:' . $state;
    }
}
