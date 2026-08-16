<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

class Rule extends Model
{
    protected $table = 'app_cmspro_aidev_rules';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'name', 'source', 'content', 'priority', 'enabled', 'is_builtin',
    ];

    protected $casts = [
        'enabled' => 'integer',
        'is_builtin' => 'integer',
        'priority' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}
