<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AI会话检查点模型
 *
 * 每轮对话落库后自动创建检查点，记录还原锚点（本轮 AI 消息 ID）。
 * 还原检查点 = 撤销该锚点之后全部文件变更 + 截断之后的对话记录。
 */
class Checkpoint extends Model
{
    protected $table = 'app_cmspro_aidev_checkpoints';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['session_id', 'conversation_id', 'message_count', 'files_json'];

    protected $casts = [
        'session_id' => 'integer',
        'conversation_id' => 'integer',
        'message_count' => 'integer',
        'files_json' => 'array',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}