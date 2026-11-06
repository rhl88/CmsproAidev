<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MCP 服务端审计模型。
 *
 * 记录每一次 MCP 端点调用：来源 IP、凭据、工具、动作结果与耗时。
 * 只落参数摘要，不落参数全文（可能含代码与密钥），可追溯但不二次泄露。
 */
class McpAudit extends Model
{
    protected $table = 'app_cmspro_aidev_mcp_audits';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = null;

    /** 动作常量 */
    public const ACTION_INITIALIZE = 'initialize';
    public const ACTION_TOOLS_LIST = 'tools_list';
    public const ACTION_OK = 'ok';
    public const ACTION_DENIED = 'denied';
    public const ACTION_WAITING = 'waiting';
    public const ACTION_ERROR = 'error';

    protected $fillable = [
        'ip', 'mcp_key_id', 'tool', 'action', 'message', 'duration_ms',
    ];

    protected $casts = [
        'mcp_key_id' => 'integer',
        'duration_ms' => 'float',
        'create_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 写入审计（静默失败，不阻断主链路）。
     */
    public static function record(
        string $ip,
        ?int $keyId,
        string $tool,
        string $action,
        string $message = '',
        float $durationMs = 0
    ): void {
        try {
            self::create([
                'ip' => mb_substr($ip, 0, 45),
                'mcp_key_id' => $keyId,
                'tool' => mb_substr($tool, 0, 64),
                'action' => mb_substr($action, 0, 16),
                'message' => mb_substr($message, 0, 500),
                'duration_ms' => round($durationMs, 2),
            ]);
        } catch (\Throwable $e) {
            // 审计失败不阻断工具调用
        }
    }
}
