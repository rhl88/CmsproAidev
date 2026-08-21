<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AI提示词模板（指令文件）模型
 *
 * 对话输入框输入 / 时弹出模板列表，选中后内容插入输入框，
 * 降低高频任务的输入成本。
 */
class Prompt extends Model
{
    protected $table = 'app_cmspro_aidev_prompts';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['name', 'description', 'content', 'sort', 'enabled', 'is_builtin'];

    protected $casts = [
        'sort' => 'integer',
        'enabled' => 'integer',
        'is_builtin' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}