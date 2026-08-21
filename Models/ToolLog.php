<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI 对话工具调用日志
 *
 * 流式对话结束后按消息归档（每次调用一条记录），供前端历史回填时
 * 重建与实时流同构的工具活动流面板。
 */
class ToolLog extends Model
{
    protected $table = 'app_cmspro_aidev_tool_logs';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    /** 已完成 */
    public const STATUS_DONE = 'done';
    /** 待审批（confirm 模式工具挂起，等待用户批准/拒绝） */
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    /** 已批准执行中（受理响应已发送，工具在后台执行，前端轮询最终状态） */
    public const STATUS_EXECUTING = 'executing';
    /** 已拒绝（用户拒绝执行） */
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'session_id', 'conversation_id', 'call_id', 'name', 'arguments',
        'result', 'success', 'error', 'status',
    ];

    protected $casts = [
        'arguments' => 'array',
        'result' => 'array',
        'success' => 'boolean',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
