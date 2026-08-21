<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Conversation extends Model
{
    protected $table = 'app_cmspro_aidev_conversations';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = null;

    protected $fillable = ['project_id', 'session_id', 'role', 'content', 'model', 'thinking_content', 'generated_files', 'input_images', 'attachments', 'plan', 'tokens_used'];

    protected $casts = [
        'generated_files' => 'array',
        'input_images' => 'array',
        'attachments' => 'array',
        'plan' => 'array',
        'tokens_used' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }
}
