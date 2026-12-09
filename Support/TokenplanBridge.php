<?php

namespace App\Apps\CmsproAidev\Support;

/**
 * TokenPlan 桥接
 *
 * 两种部署形态，同一套调用：
 * 1. 客户端站点（常态）：不安装 TokenPlan，本类只读远端连接状态，
 *    模型由 TokenplanRemote 同步为 source=tokenplan 的本地记录，
 *    额度与计费全部在官网 Go 通道完成，本应用不做本地准入与记账。
 * 2. 官网自身（或单机自测）：本机装了 TokenPlan，走 Gateway 的本地策略与计费。
 *
 * 判断顺序固定为「本地优先、远端兜底」：本地已安装时行为与接入前完全一致。
 */
class TokenplanBridge
{
    protected const GATEWAY = 'App\\Apps\\CmsproTokenplan\\Services\\Gateway';

    public static function installed(): bool
    {
        return class_exists(self::GATEWAY);
    }

    public static function gateway(): ?object
    {
        if (! self::installed()) {
            return null;
        }

        try {
            return app(self::GATEWAY);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 远端是否已配置（官网地址 + 客户端凭据）
     */
    public static function remoteConfigured(): bool
    {
        if (self::installed()) {
            return false;
        }

        try {
            return app(TokenplanRemote::class)->configured();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 远端是否已连接（令牌可用）
     */
    public static function remoteConnected(): bool
    {
        if (self::installed()) {
            return false;
        }

        try {
            return app(TokenplanRemote::class)->connected();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * TokenPlan 状态（本地优先，其次远端；都没有则 installed=false）
     */
    public static function status(): array
    {
        $gateway = self::gateway();

        if ($gateway !== null) {
            try {
                return $gateway->status() + ['remote' => false];
            } catch (\Throwable $e) {
                return [
                    'installed' => true,
                    'bound' => false,
                    'account' => '',
                    'models' => 0,
                    'remote' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        try {
            $remote = app(TokenplanRemote::class);
        } catch (\Throwable $e) {
            return ['installed' => false, 'bound' => false, 'account' => '', 'models' => 0, 'remote' => true];
        }

        if (! $remote->configured()) {
            return [
                'installed' => false,
                'bound' => false,
                'account' => '',
                'models' => 0,
                'remote' => true,
                'configured' => false,
                'connected' => false,
                'base_url' => $remote->baseUrl(),
            ];
        }

        $me = $remote->me();
        $data = $me['success'] ? $me['data'] : [];

        return [
            'installed' => $me['success'],
            'bound' => (bool) ($data['bound'] ?? false),
            'account' => (string) ($data['official_nickname'] ?? ''),
            'models' => (int) ($data['models'] ?? 0),
            'remote' => true,
            'configured' => true,
            'connected' => $remote->connected(),
            'base_url' => $remote->baseUrl(),
            'error' => $me['success'] ? '' : $me['message'],
        ];
    }

    /**
     * 给模型列表打 CMSPRO官方 标记（含倍率与免费额度）
     *
     * 远端优先：官方模型清单、倍率、上下架已由 TokenplanRemote 同步为
     * source=tokenplan 的本地影子记录，连接有效时按 model key 用官网清单补
     * 倍率/免费信息。仅当远端未连接而本机装了 TokenPlan（官网自身部署）时，
     * 才回退到本地策略打标（按 base_model_id 匹配 AI 基座模型）。
     * 顺序不能反：本地开发机装了 TokenPlan 时，本地策略表与远端影子记录
     * 是两套数据，本地优先会把 AI 基座模型误标成官方、且影子记录全部失倍率。
     */
    public static function decorate(array $models): array
    {
        // 不走 remoteConnected()：它对「本机装了 TokenPlan」短路返回 false，
        // 而本地开发机恰恰同时装了两个应用，必须直接探测远端令牌是否可用
        $remoteUsable = false;

        try {
            $remote = app(TokenplanRemote::class);
            $remoteUsable = $remote->connected();
        } catch (\Throwable) {
            $remoteUsable = false;
        }

        if ($remoteUsable) {
            try {
                $meta = [];

                foreach ($remote->models() as $item) {
                    $key = (string) ($item['id'] ?? '');

                    if ($key !== '') {
                        $meta[$key] = $item;
                    }
                }

                foreach ($models as &$model) {
                    if (($model['source'] ?? '') !== 'tokenplan') {
                        continue;
                    }

                    $item = $meta[(string) ($model['model'] ?? '')] ?? null;

                    if ($item === null) {
                        continue;
                    }

                    $model['multiplier'] = (float) ($item['x_multiplier'] ?? 1.0);
                    $model['is_free'] = (bool) ($item['x_is_free'] ?? false);
                    $model['free_quota'] = $item['x_free'] ?? null;
                    $model['official_available'] = (bool) ($item['x_available'] ?? true);
                }
                unset($model);

                return $models;
            } catch (\Throwable $e) {
                // 元数据缺失不影响列表，继续走本地打标兜底
            }
        }

        $gateway = self::gateway();

        if ($gateway !== null) {
            try {
                return $gateway->decorate($models);
            } catch (\Throwable $e) {
                return $models;
            }
        }

        return $models;
    }

    /**
     * 调用前准入
     *
     * 远端模式下不预占额度：额度判定与扣减都在官网 Go 通道（决策 + 结算）完成，
     * 这里始终放行，避免本地重复计数。
     *
     * @return array{allowed:bool, reason:string, log_key:string, is_free:bool, multiplier:float}
     */
    public static function begin(int $baseModelId, string $sessionId = ''): array
    {
        $gateway = self::gateway();

        if ($gateway === null || $baseModelId <= 0) {
            return ['allowed' => true, 'reason' => '', 'log_key' => '', 'is_free' => false, 'multiplier' => 1.0];
        }

        try {
            return $gateway->begin($baseModelId, $sessionId);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('TokenPlan 准入校验失败', ['error' => $e->getMessage()]);

            return ['allowed' => true, 'reason' => '', 'log_key' => '', 'is_free' => false, 'multiplier' => 1.0];
        }
    }

    /**
     * 轮次结束累加用量（仅本地模式）
     */
    public static function addUsage(string $logKey, array $usage): void
    {
        if ($logKey === '') {
            return;
        }

        $gateway = self::gateway();
        if ($gateway === null) {
            return;
        }

        try {
            $gateway->addUsage($logKey, $usage);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('TokenPlan 用量记账失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 对话结束（仅本地模式）
     */
    public static function finish(string $logKey): void
    {
        if ($logKey === '') {
            return;
        }

        $gateway = self::gateway();
        if ($gateway === null) {
            return;
        }

        try {
            $gateway->finish($logKey);
        } catch (\Throwable $e) {
            // 忽略
        }
    }
}
