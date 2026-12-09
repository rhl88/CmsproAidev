<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * 对话模型配置
 *
 * 两种来源：
 * - local ：由管理员在本应用内自行配置供应商地址与密钥（原有能力）；
 * - aibase：由「AI基座」应用统一提供供应商、密钥与模型，本应用只保存选用关系。
 *
 * 来源为 aibase 的记录不允许编辑连接参数，只能启用/禁用、设默认或移除；
 * 实际调用统一经 AI 基座门面转发，用量与密钥由基座统一管理。
 */
class ModelConfig extends Model
{
    protected $table = 'app_cmspro_aidev_models';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    /** 模型来源：本应用自建 */
    public const SOURCE_LOCAL = 'local';

    /** 模型来源：AI基座 */
    public const SOURCE_AIBASE = 'aibase';

    /** 模型来源：CMSPRO官方（官网 TokenPlan 经 Go 通道提供，客户端不装 TokenPlan） */
    public const SOURCE_TOKENPLAN = 'tokenplan';

    protected $fillable = [
        'name', 'source', 'base_model_id', 'provider', 'api_key', 'api_base', 'model',
        'multiplier', 'is_free', 'free_quota',
        'max_tokens', 'temperature', 'top_p', 'context_length',
        'tool_rounds_limit', 'rpm_limit', 'timeout_seconds', 'max_retries',
        'supports_vision', 'supports_tools', 'is_default', 'status',
    ];

    protected $hidden = ['api_key'];

    protected $casts = [
        'source' => 'string',
        'base_model_id' => 'integer',
        'multiplier' => 'float',
        'is_free' => 'integer',
        'max_tokens' => 'integer',
        'temperature' => 'float',
        'top_p' => 'float',
        'context_length' => 'integer',
        'tool_rounds_limit' => 'integer',
        'rpm_limit' => 'integer',
        'timeout_seconds' => 'integer',
        'max_retries' => 'integer',
        'supports_vision' => 'integer',
        'supports_tools' => 'integer',
        'is_default' => 'integer',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    protected $attributes = [
        'source' => self::SOURCE_LOCAL,
        'base_model_id' => 0,
    ];

    /**
     * 是否来自 AI 基座
     */
    public function isFromBase(): bool
    {
        return $this->source === self::SOURCE_AIBASE;
    }

    /**
     * 是否来自官网 TokenPlan（连接参数由远端同步维护，只读）
     */
    public function isFromTokenplan(): bool
    {
        return $this->source === self::SOURCE_TOKENPLAN;
    }

    /**
     * 获取解密后的 API Key
     */
    public function getDecryptedApiKey(): ?string
    {
        if (empty($this->api_key)) {
            return null;
        }
        try {
            return Crypt::decryptString($this->api_key);
        } catch (\Throwable $e) {
            return $this->api_key;
        }
    }

    /**
     * 设置加密的 API Key
     */
    public function setEncryptedApiKey(?string $value): void
    {
        $this->api_key = !empty($value) ? Crypt::encryptString($value) : null;
    }
}
