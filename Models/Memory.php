<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

class Memory extends Model
{
    protected $table = 'app_cmspro_aidev_memories';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = null;

    protected $fillable = ['session_id', 'content_type', 'content', 'embedding'];

    protected $casts = [
        'session_id' => 'integer',
        'embedding' => 'array',
        'create_time' => 'datetime:Y-m-d H:i:s',
    ];
}
