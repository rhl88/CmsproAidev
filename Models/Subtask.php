<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

class Subtask extends Model
{
    protected $table = 'app_cmspro_aidev_subtasks';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['session_id', 'conversation_id', 'title', 'status', 'instruction', 'result'];

    protected $casts = [
        'session_id' => 'integer',
        'conversation_id' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}
