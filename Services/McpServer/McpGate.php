<?php

namespace App\Apps\CmsproAidev\Services\McpServer;

use App\Apps\CmsproAidev\Models\McpServiceSetting;
use Illuminate\Support\Facades\Cache;

/**
 * MCP 门控：IP 白名单 + 滑动窗口限流。
 *
 * 与本地服务（CmsproLocalservice Go 实现）语义对齐：
 * - IP 白名单支持 `*`（放行全部）、单 IP、CIDR（10.0.0.0/8）、区间（192.168.1.1-192.168.1.50）；
 *   空清单拦截所有（安全默认）；
 * - X-Real-IP 仅当对端为回环地址时才信任（防伪造；适配反代场景）；
 * - 限流按「凭据 + 来源 IP」计数，超出返回拒绝。
 *
 * 限流实现说明：基于 Cache 的固定窗口计数（窗口边界重置），与本地服务的
 * 精确滑动窗口相比在窗口边缘略有放宽，属于可接受的近似（跨 PHP-FPM 进程
 * 必须走共享存储，精确滑动窗口成本不成比例）。
 */
class McpGate
{
    public function __construct(protected McpServiceSetting $setting)
    {
    }

    /**
     * 解析客户端真实 IP。
     *
     * 仅当对端为回环地址时信任 X-Real-IP（反代场景），其余一律用对端 IP。
     */
    public function resolveClientIp(): string
    {
        $remote = (string) request()->ip();

        if ($this->isLoopback($remote)) {
            $forwarded = trim((string) request()->header('X-Real-IP', ''));
            if ($forwarded !== '' && filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }

        return $remote !== '' ? $remote : '0.0.0.0';
    }

    /**
     * IP 白名单校验。
     *
     * @return string|null 拒绝原因，通过时返回 null
     */
    public function checkIp(string $ip): ?string
    {
        $list = $this->setting->getIpAllowlist();

        if ($list === []) {
            return '来源 IP 未在白名单内（白名单为空时拦截所有来源）';
        }

        if (in_array('*', $list, true)) {
            return null;
        }

        foreach ($list as $rule) {
            if ($this->ipMatches($ip, $rule)) {
                return null;
            }
        }

        return '来源 IP '.$ip.' 不在白名单内';
    }

    /**
     * 限流校验（按「凭据 + 来源 IP」固定窗口计数）。
     *
     * @return string|null 拒绝原因，通过时返回 null
     */
    public function checkRateLimit(int $keyId, string $ip): ?string
    {
        $max = max(1, (int) $this->setting->rate_limit_max);
        $window = max(1, (int) $this->setting->rate_limit_window);

        $bucket = (int) ceil(time() / $window);
        $cacheKey = sprintf('aidev_mcp_rl:%d:%s:%d', $keyId, md5($ip), $bucket);

        $count = (int) Cache::increment($cacheKey);
        if ($count === 1) {
            Cache::put($cacheKey, 1, $window + 5);
        }

        if ($count > $max) {
            return sprintf('触发限流（每 %d 秒最多 %d 次调用），请稍后重试', $window, $max);
        }

        return null;
    }

    /**
     * IP 是否命中规则。
     */
    protected function ipMatches(string $ip, string $rule): bool
    {
        // 区间：192.168.1.1-192.168.1.50
        if (str_contains($rule, '-')) {
            [$start, $end] = array_map('trim', explode('-', $rule, 2));
            $ipLong = ip2long($ip);
            $startLong = ip2long($start);
            $endLong = ip2long($end);
            if ($ipLong === false || $startLong === false || $endLong === false) {
                return false;
            }

            return $ipLong >= min($startLong, $endLong) && $ipLong <= max($startLong, $endLong);
        }

        // CIDR：10.0.0.0/8
        if (str_contains($rule, '/')) {
            [$subnet, $mask] = array_map('trim', explode('/', $rule, 2));
            if (!is_numeric($mask) || $mask < 0 || $mask > 128) {
                return false;
            }
            return $this->ipInCidr($ip, $subnet, (int) $mask);
        }

        // 单 IP
        return strcasecmp($ip, $rule) === 0;
    }

    /**
     * IPv4 CIDR 命中（IPv6 走前缀近似比较）。
     */
    protected function ipInCidr(string $ip, string $subnet, int $mask): bool
    {
        if (str_contains($ip, ':') || str_contains($subnet, ':')) {
            // IPv6：按二进制前缀比较
            $ipBin = @inet_pton($ip);
            $subnetBin = @inet_pton($subnet);
            if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
                return false;
            }
            $maxBits = strlen($subnetBin) * 8;
            if ($mask > $maxBits) {
                return false;
            }
            $fullBytes = intdiv($mask, 8);
            $restBits = $mask % 8;
            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                return false;
            }
            if ($restBits > 0) {
                $byte = ord($ipBin[$fullBytes]) ^ ord($subnetBin[$fullBytes]);
                $highMask = (0xFF << (8 - $restBits)) & 0xFF;

                return ($byte & $highMask) === 0;
            }

            return true;
        }

        // IPv4
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false || $mask > 32) {
            return false;
        }
        $maskLong = $mask === 0 ? 0 : (-1 << (32 - $mask)) & 0xFFFFFFFF;

        return ($ipLong & $maskLong) === ($subnetLong & $maskLong);
    }

    /**
     * 是否回环地址。
     */
    protected function isLoopback(string $ip): bool
    {
        return in_array($ip, ['127.0.0.1', '::1'], true)
            || str_starts_with($ip, '127.');
    }
}
