<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * 联网搜索配置模型（单行表，id 固定为 1）
 *
 * 搜索服务（Tavily/SearXNG）与内置免Key搜索引擎的独立配置存储，与模型管理完全解耦。
 * provider 为空且 builtin_engines 为空才表示未启用联网搜索；api_key 加密存储，
 * builtin_engines 不含敏感信息故以 JSON 明文存储。
 */
class SearchSetting extends Model
{
    protected $table = 'app_cmspro_aidev_search_settings';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['provider', 'builtin_engines', 'api_key', 'api_base', 'is_multi_key', 'multi_keys'];

    protected $hidden = ['api_key', 'multi_keys'];

    /**
     * 内置免Key搜索引擎可选值（白名单，顺序即配额「余数优先」顺序）
     *
     * 各引擎的端点与解析类型见 Config/aidev.php 的 builtin_search_engines，
     * 本常量为取值范围与默认启用集合的唯一来源。
     */
    public const DEFAULT_BUILTIN_ENGINES = ['bing', 'gnews', 'wiki', 'hackernews'];

    protected $casts = [
        'is_multi_key' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 获取唯一配置行（不存在时返回空配置实例，不落库）
     *
     * 未落库时 provider 为空、内置引擎取默认全勾，与建表列默认值保持一致。
     */
    public static function fetch(): self
    {
        return self::find(1) ?? new self([
            'provider' => '',
            'builtin_engines' => json_encode(self::DEFAULT_BUILTIN_ENGINES),
            'api_key' => null,
            'api_base' => '',
        ]);
    }

    /**
     * 读取已启用的内置免Key搜索引擎（JSON 解码 + 白名单过滤 + 规范化顺序）
     *
     * @return array<int, string> 如 ['bing', 'wiki']；空数组表示未启用内置引擎
     */
    public function getBuiltinEngines(): array
    {
        $raw = $this->builtin_engines;
        if (empty($raw)) {
            return [];
        }
        // 兼容历史脏数据：非 JSON 时按逗号分隔串解析
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $decoded = array_filter(array_map('trim', explode(',', (string) $raw)));
        }
        $engines = array_map('strval', $decoded);
        // 按白名单顺序输出，过滤未知值，保证与配额分配顺序一致
        return array_values(array_intersect(self::DEFAULT_BUILTIN_ENGINES, $engines));
    }

    /**
     * 写入已启用的内置免Key搜索引擎（白名单过滤后以 JSON 数组明文存储，不含敏感信息）
     *
     * @param array<int, string> $engines 空数组表示未启用内置引擎
     */
    public function setBuiltinEnginesList(array $engines): void
    {
        $allowed = array_values(array_intersect(
            self::DEFAULT_BUILTIN_ENGINES,
            array_map('strval', $engines)
        ));
        $this->builtin_engines = $allowed === [] ? '' : json_encode($allowed);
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
