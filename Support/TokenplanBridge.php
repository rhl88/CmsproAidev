<?php

namespace App\Apps\CmsproAidev\Support;

/**
 * TokenPlan 桥接
 *
 * Aidev 与 TokenPlan 之间唯一的耦合点：TokenPlan 未安装时全部方法安全降级
 * （返回未安装状态、不拦截调用），安装后由 TokenPlan 提供「CMSPRO官方」
 * 模型标记、调用前额度校验与调用后计费。
 *
 * 注意：这里不转发 AI 请求。模型调用仍走 AI 基座 → Go 通道
 * （本地服务 127.0.0.1:9501 goroutine 透传），TokenPlan 只做策略与计费。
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
     * TokenPlan 状态（未安装时 installed=false）
     */
    public static function status(): array
    {
        $gateway = self::gateway();

        if ($gateway === null) {
            return [
                'installed' => false,
                'bound' => false,
                'account' => '',
                'models' => 0,
            ];
        }

        try {
            return $gateway->status();
        } catch (\Throwable $e) {
            return [
                'installed' => true,
                'bound' => false,
                'account' => '',
                'models' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 给模型列表打 CMSPRO官方 标记（含倍率与免费额度）
     */
    public static function decorate(array $models): array
    {
        $gateway = self::gateway();

        if ($gateway === null || empty($models)) {
            return $models;
        }

        try {
            return $gateway->decorate($models);
        } catch (\Throwable $e) {
            return $models;
        }
    }

    /**
     * 调用前准入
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
            // 计费侧异常不阻断对话，交由上层日志排查
            \Illuminate\Support\Facades\Log::warning('TokenPlan 准入校验失败', ['error' => $e->getMessage()]);

            return ['allowed' => true, 'reason' => '', 'log_key' => '', 'is_free' => false, 'multiplier' => 1.0];
        }
    }

    /**
     * 轮次结束累加用量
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
     * 对话结束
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
