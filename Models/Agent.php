<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AI智能体（场景预设）模型
 *
 * 每个智能体定义独立的角色提示词增量与可见工具集，
 * 会话绑定智能体后，系统提示词与工具定义按智能体配置过滤。
 */
class Agent extends Model
{
    protected $table = 'app_cmspro_aidev_agents';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'name', 'code', 'icon', 'description', 'system_prompt_addition',
        'tools_json', 'model_id', 'sort', 'enabled', 'is_builtin',
    ];

    protected $casts = [
        'model_id' => 'integer',
        'sort' => 'integer',
        'enabled' => 'integer',
        'is_builtin' => 'integer',
        'tools_json' => 'array',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 获取智能体可见工具集（null 表示全部工具）
     *
     * @return array|null
     */
    public function visibleTools(): ?array
    {
        $tools = $this->tools_json;
        if (empty($tools) || !is_array($tools)) {
            return null;
        }
        return array_values($tools);
    }
}