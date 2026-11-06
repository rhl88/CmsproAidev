<?php

namespace App\Apps\CmsproAidev\Services\McpServer;

use Illuminate\Support\Facades\Cache;

/**
 * MCP 高风险工具确认门（二段式）。
 *
 * 与本地服务（CmsproLocalservice Go 实现）同款语义：
 * - 首次调用（confirm=false）只建立确认记录，不执行，返回 waiting_confirm；
 * - 用户明确同意后，AI 以完全相同的业务参数 + confirm=true 重调才真正执行；
 * - 确认键 = 凭据ID + 工具 + 完整业务参数（规范化后哈希），参数任一变化需重新确认；
 * - 记录 TTL 到期自动失效；确认时原子消费，防并发/重试双执行；
 * - 按凭据隔离，凭据 A 的确认不能用于凭据 B。
 *
 * 实现说明：PHP-FPM 多进程下无法像 Go 一样用进程内 map，改用 Cache 共享存储；
 * 消费动作用 Cache::forget 的返回值保证原子性（删除成功 = 首次消费）。
 */
class McpConfirmGate
{
    private const CACHE_PREFIX = 'aidev_mcp_confirm:';

    public function __construct(protected int $ttlSeconds = 600)
    {
    }

    /**
     * 运行时更新 TTL（服务配置每次请求读取，门实例按请求创建时可携带）。
     */
    public function setTtl(int $seconds): void
    {
        $this->ttlSeconds = max(1, $seconds);
    }

    /** 等待用户确认 */
    public const STATE_WAITING = 'waiting';

    /** 确认通过（记录已消费） */
    public const STATE_CONFIRMED = 'confirmed';

    /** 拒绝（无记录 / 已过期 / 已消费） */
    public const STATE_REJECTED = 'rejected';

    /**
     * 校验确认门。
     *
     * @param  int  $keyId  凭据 ID（隔离维度）
     * @param  string  $toolId  工具名
     * @param  array<string, mixed>  $arguments  业务参数（confirm 参数需在调用前剥离）
     * @param  bool  $confirmed  本次调用是否携带确认标记
     * @return array{state: string, message: string}
     */
    public function check(int $keyId, string $toolId, array $arguments, bool $confirmed): array
    {
        $cacheKey = $this->cacheKey($keyId, $toolId, $arguments);

        if (!$confirmed) {
            // 建立/刷新确认记录：参数任一变化即生成新键，旧记录自然过期
            Cache::put($cacheKey, 1, max(1, $this->ttlSeconds));

            return [
                'state' => self::STATE_WAITING,
                'message' => '等待用户确认',
            ];
        }

        // 原子消费：删除成功 = 首次确认；失败 = 无记录/已过期/已被并发消费
        if (Cache::forget($cacheKey)) {
            return [
                'state' => self::STATE_CONFIRMED,
                'message' => '确认通过',
            ];
        }

        return [
            'state' => self::STATE_REJECTED,
            'message' => '确认记录不存在或已失效（TTL '.max(1, $this->ttlSeconds).' 秒内未确认，或已被消费），请重新发起调用',
        ];
    }

    /**
     * 计算确认缓存键。
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function cacheKey(int $keyId, string $toolId, array $arguments): string
    {
        return self::CACHE_PREFIX.hash('sha256', $keyId.'|'.$toolId.'|'.json_encode($this->normalize($arguments)));
    }

    /**
     * 参数规范化：递归按键排序 + 标量类型规整，保证「完全相同业务参数」判定稳定。
     *
     * @param  mixed  $value
     * @return mixed
     */
    protected function normalize($value)
    {
        if (is_array($value)) {
            $isList = array_is_list($value);
            $normalized = [];
            foreach ($value as $k => $v) {
                $normalized[$k] = $this->normalize($v);
            }
            if (!$isList) {
                ksort($normalized);
            }

            return $normalized;
        }

        if (is_bool($value) || $value === null || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        // 不可序列化类型降级为类型标记，避免 json_encode 失败导致确认键不稳定
        return '('.gettype($value).')';
    }
}
