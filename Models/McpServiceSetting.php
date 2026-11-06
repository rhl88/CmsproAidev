<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MCP 服务端配置模型（单行表，id 固定为 1）。
 *
 * 承载服务开关、随机路由前缀、IP 白名单、限流、确认门 TTL 与结果体积上限。
 * 与凭据表（McpKey）分离：配置全局生效，凭据逐条独立授权。
 */
class McpServiceSetting extends Model
{
    protected $table = 'app_cmspro_aidev_mcp_service_settings';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'enabled', 'path_prefix', 'ip_allowlist', 'rate_limit_max', 'rate_limit_window',
        'confirm_ttl', 'result_max_bytes',
    ];

    protected $attributes = [
        'enabled' => 0,
        'path_prefix' => '',
        'rate_limit_max' => 300,
        'rate_limit_window' => 60,
        'confirm_ttl' => 600,
        'result_max_bytes' => 131072,
    ];

    protected $casts = [
        'enabled' => 'integer',
        'rate_limit_max' => 'integer',
        'rate_limit_window' => 'integer',
        'confirm_ttl' => 'integer',
        'result_max_bytes' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 获取唯一配置行（不存在时自动落库初始化，含随机前缀）
     */
    public static function fetch(): self
    {
        $setting = self::find(1);
        if ($setting !== null) {
            return $setting;
        }

        return self::create(['path_prefix' => self::generatePrefix()]);
    }

    /**
     * 生成随机路由前缀：/mcp-{12位大小写字母数字}（防扫描，与本地服务同款）
     */
    public static function generatePrefix(): string
    {
        $pool = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $rand = '';
        for ($i = 0; $i < 12; $i++) {
            $rand .= $pool[random_int(0, strlen($pool) - 1)];
        }

        return '/mcp-'.$rand;
    }

    /**
     * 重新生成前缀并保存。
     */
    public function regeneratePrefix(): string
    {
        $this->path_prefix = self::generatePrefix();
        $this->save();

        return $this->path_prefix;
    }

    /**
     * 读取 IP 白名单数组。
     *
     * @return array<int, string>
     */
    public function getIpAllowlist(): array
    {
        $decoded = json_decode((string) $this->ip_allowlist, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * 写入 IP 白名单（规范化：去空白、去空项）。
     *
     * @param array<int, string> $list
     */
    public function setIpAllowlist(array $list): void
    {
        $normalized = array_values(array_filter(
            array_map('trim', $list),
            fn ($item) => $item !== ''
        ));
        $this->ip_allowlist = json_encode($normalized, JSON_UNESCAPED_UNICODE);
    }

    /**
     * MCP 端点完整地址（基于当前请求 scheme/host，CLI 或配置异常时回退相对路径）。
     */
    public function endpointUrl(): string
    {
        $path = rtrim((string) $this->path_prefix, '/').'/mcp';

        if (app()->runningInConsole()) {
            return $path;
        }

        $scheme = request()->isSecure() ? 'https' : 'http';
        $host = request()->getHost();

        return $host !== '' ? "{$scheme}://{$host}/api/aidev{$path}" : "/api/aidev{$path}";
    }
}
