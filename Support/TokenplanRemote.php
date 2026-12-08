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
     * 是否已填写连接参数（官网地址 + 客户端凭据）
     */
    public function configured(): bool
    {
        $account = $this->account();

        return $account !== null
            && trim($account->base_url) !== ''
            && trim($account->client_id) !== ''
            && $account->getClientSecret() !== '';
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
     */
    public function baseUrl(): string
    {
        return rtrim(trim((string) ($this->account()?->base_url ?? '')), '/');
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
     * 授权地址
     */
    public function authorizeUrl(): string
    {
        $state = bin2hex(random_bytes(16));

        Cache::put(self::stateKey($state), 1, self::STATE_TTL);

        return $this->baseUrl() . '/sso/oauth/authorize?' . http_build_query([
            'client_id' => (string) $this->account()?->client_id,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    /**
     * 校验并消费 state（一次性）
     */
    public function consumeState(string $state): bool
    {
        if ($state === '') {
            return false;
        }

        return Cache::pull(self::stateKey($state)) !== null;
    }

    /**
     * 授权码换令牌
     *
     * @return array{success:bool, message:string, token:string, expires_in:int}
     */
    public function exchange(string $code): array
    {
        $account = $this->account();

        if ($account === null || ! $this->configured()) {
            return ['success' => false, 'message' => '尚未配置官网地址或客户端凭据', 'token' => '', 'expires_in' => 0];
        }

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post($this->baseUrl() . '/api/cmspro/sso/oauth/token', [
                    'grant_type' => 'authorization_code',
                    'client_id' => (string) $account->client_id,
                    'client_secret' => $account->getClientSecret(),
                    'code' => $code,
                    'redirect_uri' => $this->redirectUri(),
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
     * 官方模型清单（官网 Go 通道 /v1/models）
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
                ->get($this->modelsBase() . '/models');
        } catch (\Throwable $e) {
            Log::warning('拉取 TokenPlan 模型清单失败', ['error' => $e->getMessage()]);

            return [];
        }

        $json = $response->json();
        $data = is_array($json) && isset($json['data']) && is_array($json['data']) ? $json['data'] : [];

        // 空结果不缓存：官网 Go 通道尚未就绪时，下一次读取要能立即重试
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

            if ($model === null) {
                ModelConfig::create([
                    'name' => $modelKey,
                    'source' => ModelConfig::SOURCE_TOKENPLAN,
                    'base_model_id' => 0,
                    'provider' => 'CMSPRO官方',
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
