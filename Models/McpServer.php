<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * MCP 服务器配置模型。
 *
 * 承载外部 MCP（Model Context Protocol）服务器的接入配置：传输类型、端点、
 * 鉴权头（加密存储）、超时、启停，以及最近一次 tools/list 的工具清单缓存。
 *
 * 工具命名空间：MCP 服务器发现的工具以 `mcp__{name}__{tool}` 形式并入本应用的
 * 工具体系（name 限 [a-z0-9-]，不含下划线，保证工具名可逆解析出服务器与原工具名）。
 */
class McpServer extends Model
{
    protected $table = 'app_cmspro_aidev_mcp_servers';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    /** 工具名命名空间前缀 */
    public const TOOL_PREFIX = 'mcp__';

    /** 传输类型：Streamable HTTP（MVP） */
    public const TRANSPORT_HTTP = 'http';

    /** 传输类型：stdio 子进程（Phase 2 预留） */
    public const TRANSPORT_STDIO = 'stdio';

    protected $fillable = [
        'name', 'transport_type', 'endpoint_url', 'command', 'args_json', 'env_json',
        'headers_json', 'enabled', 'timeout_seconds', 'tools_cache', 'last_error', 'last_synced_at',
    ];

    /**
     * 属性默认值（与建表默认值一致；Eloquent 不回读数据库默认值，故在此显式声明）
     */
    protected $attributes = [
        'transport_type' => self::TRANSPORT_HTTP,
        'enabled' => 1,
        'timeout_seconds' => 30,
    ];

    protected $hidden = ['headers_json'];

    protected $casts = [
        'enabled' => 'integer',
        'timeout_seconds' => 'integer',
        'last_synced_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 启用的服务器
     */
    public function scopeEnabled($query)
    {
        return $query->where('enabled', 1);
    }

    /**
     * 服务器名是否合法：仅 [a-z0-9-]，1-50 字符。
     *
     * 不含下划线是关键约束——工具名以 `__` 分隔 server 与 tool，
     * 若 server 名含下划线则无法可靠反向解析。
     */
    public static function isNameValid(string $name): bool
    {
        return preg_match('/^[a-z0-9-]{1,50}$/', $name) === 1;
    }

    /**
     * 拼接命名空间工具名。
     */
    public static function buildToolName(string $serverName, string $toolName): string
    {
        return self::TOOL_PREFIX.$serverName.'__'.$toolName;
    }

    /**
     * 反向解析命名空间工具名。
     *
     * @return array{server: string, tool: string}|null 非 MCP 工具或格式错误返回 null
     */
    public static function parseToolName(string $toolName): ?array
    {
        if (!str_starts_with($toolName, self::TOOL_PREFIX)) {
            return null;
        }

        $rest = substr($toolName, strlen(self::TOOL_PREFIX));
        $pos = strpos($rest, '__');
        if ($pos === false || $pos === 0) {
            return null;
        }

        $server = substr($rest, 0, $pos);
        $tool = substr($rest, $pos + 2);
        if ($tool === '' || !self::isNameValid($server)) {
            return null;
        }

        return ['server' => $server, 'tool' => $tool];
    }

    /**
     * 读取解密后的鉴权头映射（密文损坏或无配置时返回空数组）。
     *
     * @return array<string, string>
     */
    public function getDecryptedHeaders(): array
    {
        if (empty($this->headers_json)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString((string) $this->headers_json), true);
        } catch (\Throwable $e) {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        // 规范化：仅保留字符串键值对
        $headers = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key) && is_string($value) && trim($key) !== '') {
                $headers[$key] = $value;
            }
        }

        return $headers;
    }

    /**
     * 加密保存鉴权头映射（空数组写 null）。
     *
     * @param array<string, string> $headers
     */
    public function setEncryptedHeaders(array $headers): void
    {
        $headers = array_filter(
            $headers,
            fn ($value, $key) => is_string($key) && trim($key) !== '' && is_string($value) && $value !== '',
            ARRAY_FILTER_USE_BOTH
        );

        $this->headers_json = $headers === []
            ? null
            : Crypt::encryptString(json_encode($headers, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 鉴权头掩码视图（仅保留各值尾 4 位，供管理界面回显）。
     *
     * @return array<string, string>
     */
    public function getMaskedHeaders(): array
    {
        $masked = [];
        foreach ($this->getDecryptedHeaders() as $key => $value) {
            $hint = mb_strlen($value) > 4 ? mb_substr($value, -4) : '';
            $masked[$key] = $hint !== '' ? '****'.$hint : '****';
        }

        return $masked;
    }

    /**
     * 读取工具清单缓存（无缓存或损坏时返回空数组）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolsCache(): array
    {
        if (empty($this->tools_cache)) {
            return [];
        }

        $decoded = is_array($this->tools_cache)
            ? $this->tools_cache
            : json_decode((string) $this->tools_cache, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * 写入工具清单缓存。
     *
     * @param array<int, array<string, mixed>> $tools
     */
    public function setToolsCache(array $tools): void
    {
        $this->tools_cache = $tools === [] ? null : json_encode($tools, JSON_UNESCAPED_UNICODE);
    }
}