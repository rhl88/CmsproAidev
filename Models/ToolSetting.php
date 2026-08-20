<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

class ToolSetting extends Model
{
    protected $table = 'app_cmspro_aidev_tool_settings';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['tool_name', 'enabled', 'approval_mode'];

    protected $casts = [
        'enabled' => 'integer',
    ];
}
