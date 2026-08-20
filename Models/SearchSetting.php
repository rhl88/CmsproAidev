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

    protected $fillable = ['provider', 'api_key', 'api_base', 'is_multi_key', 'multi_keys'];

    protected $hidden = ['api_key', 'multi_keys'];

    protected $casts = [
        'is_multi_key' => 'integer',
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

    /**
     * 解密多Key列表（JSON 数组：[{key, remark, max_uses, used_count}]）
     *
     * @return array<int, array{key: string, remark: string, max_uses: int, used_count: int}>
     */
    public function getDecryptedMultiKeys(): array
    {
        if (empty($this->multi_keys)) {
            return [];
        }
        try {
            $keys = json_decode(Crypt::decryptString($this->multi_keys), true);
        } catch (\Throwable $e) {
            return [];
        }
        if (!is_array($keys)) {
            return [];
        }
        // 规范化：补齐缺省字段，保证结构稳定
        return array_values(array_map(function ($item) {
            return [
                'key' => (string) ($item['key'] ?? ''),
                'remark' => (string) ($item['remark'] ?? ''),
                'max_uses' => max(0, (int) ($item['max_uses'] ?? 0)),
                'used_count' => max(0, (int) ($item['used_count'] ?? 0)),
            ];
        }, $keys));
    }

    /**
     * 加密保存多Key列表（整体 JSON 加密，含 Key 明文）
     *
     * @param array<int, array{key: string, remark?: string, max_uses?: int, used_count?: int}> $keys
     */
    public function setEncryptedMultiKeys(array $keys): void
    {
        $this->multi_keys = $keys === [] ? null : Crypt::encryptString(json_encode($keys, JSON_UNESCAPED_UNICODE));
    }
}
