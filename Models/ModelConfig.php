<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class ModelConfig extends Model
{
    protected $table = 'app_cmspro_aidev_models';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'name', 'provider', 'api_key', 'api_base', 'model',
        'max_tokens', 'temperature', 'top_p', 'context_length',
        'tool_rounds_limit', 'rpm_limit', 'timeout_seconds', 'max_retries',
        'supports_vision', 'supports_tools', 'is_default', 'status',
        'is_builtin', 'channel', 'is_valid', 'last_check_time',
    ];

    protected $hidden = ['api_key'];

    protected $casts = [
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
        'is_builtin' => 'integer',
        'is_valid' => 'integer',
        'last_check_time' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 内置渠道限流配置（channel => [hour_limit, day_limit]）
     * kilo：免费额度 200 次/小时/IP（该 IP 全部请求合计）
     * zen：免费额度 100 次/IP/UTC 天（该 IP 全部请求合计）
     */
    public const CHANNELS = [
        'kilo' => ['name' => 'Kilo', 'hour_limit' => 200, 'day_limit' => 0, 'api_base' => 'https://api.kilo.ai/api/gateway'],
        'zen' => ['name' => 'Zen', 'hour_limit' => 0, 'day_limit' => 100, 'api_base' => 'https://opencode.ai/zen/v1'],
    ];

    /**
     * 判断是否系统内置模型
     */
    public function isBuiltin(): bool
    {
        return (int) $this->is_builtin === 1;
    }

    /**
     * 上游是否仍有效（从未校验过时视为有效）
     */
    public function isValidUpstream(): bool
    {
        return (int) ($this->is_valid ?? 1) === 1;
    }

    /**
     * 获取渠道限流配置（无渠道返回 null）
     */
    public function channelLimits(): ?array
    {
        if (empty($this->channel)) {
            return null;
        }
        return self::CHANNELS[$this->channel] ?? null;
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
