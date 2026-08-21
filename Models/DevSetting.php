<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 开发信息配置模型（单行表，id 固定为 1）
 *
 * 应用安装到新环境后，CMSPRO.md 规则内「当前开发信息」段为打包时的开发机信息，
 * 首次使用时引导填写实际值并同步重写规则 content，供 AI 对话时按实际环境访问站点。
 */
class DevSetting extends Model
{
    protected $table = 'app_cmspro_aidev_dev_settings';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['site_url', 'admin_account', 'frontend_account', 'skipped'];

    protected $casts = [
        'skipped' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 获取唯一配置行（不存在时返回空配置实例，不落库）
     */
    public static function fetch(): self
    {
        return self::find(1) ?? new self(['site_url' => '', 'admin_account' => '', 'frontend_account' => '', 'skipped' => 0]);
    }

    /**
     * 是否已完成配置（站点地址非空即视为已配置）
     */
    public function isConfigured(): bool
    {
        return trim((string) $this->site_url) !== '';
    }
}
