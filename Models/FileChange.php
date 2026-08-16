<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI 对话产生的文件变更记录
 *
 * 每次工具（file_write/file_delete）或代码块解析写入文件成功后记录一条，
 * 用于前端完成报告展示及撤销/重做/保存操作。
 */
class FileChange extends Model
{
    protected $table = 'app_cmspro_aidev_file_changes';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    /** 待处理（尚未撤销或保存） */
    public const STATUS_PENDING = 'pending';
    /** 用户已确认保存 */
    public const STATUS_ACCEPTED = 'accepted';
    /** 已撤销 */
    public const STATUS_UNDONE = 'undone';
    /** 撤销后重做 */
    public const STATUS_REDONE = 'redone';

    protected $fillable = [
        'project_id', 'conversation_id', 'file_path', 'action',
        'backup_path', 'undo_backup_path', 'lines_added', 'lines_deleted', 'status',
    ];

    protected $casts = [
        'lines_added' => 'integer',
        'lines_deleted' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
