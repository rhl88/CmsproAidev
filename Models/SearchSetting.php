<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * 联网搜索配置模型（单行表，id 固定为 1）
 *
 * 搜索服务（Tavily/SearXNG）的独立配置存储，与模型管理完全解耦。
 * provider 为空字符串表示未启用联网搜索；api_key 加密存储。
 */
class SearchSetting extends Model
{
    protected $table = 'app_cmspro_aidev_search_settings';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['provider', 'api_key', 'api_base'];

    protected $hidden = ['api_key'];

    protected $casts = [
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 获取唯一配置行（不存在时返回空配置实例，不落库）
     */
    public static function fetch(): self
    {
        return self::find(1) ?? new self(['provider' => '', 'api_key' => null, 'api_base' => '']);
    }

    public function getDecryptedApiKey(): ?string
    {
        if (empty($this->api_key)) {
            return '';
        }
        try {
            return Crypt::decryptString($this->api_key);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function setEncryptedApiKey(string $apiKey): void
    {
        $this->api_key = $apiKey === '' ? null : Crypt::encryptString($apiKey);
    }
}
