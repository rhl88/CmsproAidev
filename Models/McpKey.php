<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MCP 服务端访问凭据模型。
 *
 * 承载 WorkBuddy 等外部 MCP 客户端的访问凭据：Bearer Token（hash 存储）、
 * 绑定项目、工具授权矩阵（凭据间独立）、有效期与启停。
 *
 * 安全设计：明文令牌仅在创建响应中返回一次，库内仅存 SHA-256 哈希，
 * 不支持查看已发令牌（丢失即重建）。
 */
class McpKey extends Model
{
    protected $table = 'app_cmspro_aidev_mcp_keys';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'name', 'token_hash', 'project_id', 'tool_ids', 'expires_at', 'enabled', 'last_used_at',
    ];

    protected $attributes = [
        'enabled' => 1,
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'enabled' => 'integer',
        'tool_ids' => 'array',
        'expires_at' => 'datetime:Y-m-d H:i:s',
        'last_used_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 生成访问令牌（aidev_ 前缀 + 32 位随机串）与对应哈希。
     *
     * @return array{token: string, hash: string}
     */
    public static function generateToken(): array
    {
        $token = 'aidev_'.bin2hex(random_bytes(16));

        return ['token' => $token, 'hash' => self::hashToken($token)];
    }

    /**
     * 计算令牌哈希（SHA-256）。
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * 按明文令牌查找有效凭据（启用且未过期）。
     */
    public static function findValidByToken(string $token): ?self
    {
        $key = self::where('token_hash', self::hashToken($token))->where('enabled', 1)->first();
        if ($key === null) {
            return null;
        }

        if ($key->expires_at !== null && $key->expires_at->isPast()) {
            return null;
        }

        return $key;
    }

    /**
     * 是否已授权指定工具。
     */
    public function hasTool(string $toolId): bool
    {
        return in_array($toolId, (array) $this->tool_ids, true);
    }

    /**
     * 授权工具与暴露清单的交集（该凭据实际可用的工具）。
     *
     * @param array<int, string> $exposedIds
     * @return array<int, string>
     */
    public function effectiveTools(array $exposedIds): array
    {
        return array_values(array_intersect($exposedIds, (array) $this->tool_ids));
    }

    /**
     * 记录最近使用时间（静默失败，不影响主链路）。
     */
    public function touchLastUsed(): void
    {
        try {
            self::where('id', $this->id)->update(['last_used_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            // 审计与统计非关键路径，失败不阻断工具调用
        }
    }

    /**
     * 掩码视图（列表展示用，不回传哈希）。
     */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'project_id' => $this->project_id !== null ? (int) $this->project_id : null,
            'tool_count' => is_array($this->tool_ids) ? count($this->tool_ids) : 0,
            'expires_at' => $this->expires_at?->format('Y-m-d H:i:s'),
            'enabled' => (int) $this->enabled,
            'expired' => $this->expires_at !== null && $this->expires_at->isPast(),
            'last_used_at' => $this->last_used_at?->format('Y-m-d H:i:s'),
            'create_time' => $this->create_time?->format('Y-m-d H:i:s'),
        ];
    }
}
