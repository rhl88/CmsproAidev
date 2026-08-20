<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\SearchSetting;
use Illuminate\Support\Facades\Http;

/**
 * 联网搜索服务：统一自实现 Function-Call 搜索入口
 *
 * 搜索服务为独立配置（搜索设置页，search_settings 单行表存储，与模型管理
 * 完全解耦），对话开启联网搜索后由 AidevService::chatStream 向对话模型下发
 * search_web 工具定义；模型输出 tool_call 时由此服务调用 Tavily / SearXNG
 * 执行真实搜索，结果以 tool 消息回填 messages 后再次请求模型，SSE 流式返回。
 *
 * 设计约束：与对话模型通用逻辑解耦——所有对话模型（DeepSeek/GLM/SenseNova/
 * Groq 等 OpenAI 兼容渠道）共用同一套 function-calling 流程，无需按供应商适配。
 */
class WebSearchService
{
    /** 支持的搜索服务提供商 */
    public const SEARCH_PROVIDERS = ['tavily', 'searxng'];

    /** provider 默认 API 地址（SearXNG 为自建实例，无默认地址） */
    public const DEFAULT_API_BASE = [
        'tavily' => 'https://api.tavily.com',
    ];

    /** 单次搜索结果条数上限（防止 tool 消息过大挤占上下文） */
    public const MAX_RESULTS_LIMIT = 10;

    /**
     * search_web 工具定义（OpenAI function-calling 格式）
     */
    public function getToolDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'search_web',
                'description' => '联网搜索最新信息。当问题涉及实时数据、最新事件、新版本发布、价格行情、新闻等训练数据截止日期之后的内容时调用。',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => '搜索关键词（建议用与问题最相关的简短语，中英文均可）',
                        ],
                        'max_results' => [
                            'type' => 'integer',
                            'description' => '返回结果数量（可选，默认 5，最大 10）',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];
    }

    /**
     * 获取搜索配置（provider + 解密后的 API Key + 实例地址 + 多Key列表）
     *
     * @return array{provider: string, api_key: string, api_base: string, is_multi_key: bool, multi_keys: array}
     */
    public function getSearchConfig(): array
    {
        $setting = SearchSetting::fetch();

        return [
            'provider' => (string) ($setting->provider ?? ''),
            'api_key' => (string) $setting->getDecryptedApiKey(),
            'api_base' => (string) ($setting->api_base ?? ''),
            'is_multi_key' => (int) ($setting->is_multi_key ?? 0) === 1,
            'multi_keys' => $setting->getDecryptedMultiKeys(),
        ];
    }

    /**
     * 保存搜索配置（单行 upsert；apiKey 留空保持原值）
     *
     * @param array<int, array{key: string, remark?: string, max_uses?: int, used_count?: int}> $multiKeys
     */
    public function saveSearchConfig(string $provider, string $apiKey, string $apiBase, bool $isMultiKey = false, array $multiKeys = []): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        if ($setting->id === null) {
            $setting->id = 1;
        }
        $setting->provider = $provider;
        $setting->api_base = $apiBase;
        $setting->is_multi_key = $isMultiKey ? 1 : 0;
        if ($isMultiKey) {
            $setting->setEncryptedMultiKeys($multiKeys);
            // 单 Key 字段冗余存第一个密钥，保证 isSearchConfigured 等单Key判定路径可用
            $firstKey = $multiKeys[0]['key'] ?? '';
            if ($firstKey !== '') {
                $setting->setEncryptedApiKey($firstKey);
            }
        } elseif ($apiKey !== '') {
            $setting->setEncryptedApiKey($apiKey);
            $setting->multi_keys = null;
        }
        $setting->save();
    }

    /**
     * 搜索服务是否已启用（provider 合法且配置就绪；多Key模式要求有可用额度的密钥）
     */
    public function isSearchConfigured(): bool
    {
        $config = $this->getSearchConfig();
        if (!in_array($config['provider'], self::SEARCH_PROVIDERS, true)) {
            return false;
        }
        if ($config['provider'] === 'searxng') {
            return $config['api_base'] !== '';
        }
        if ($config['is_multi_key']) {
            return $this->pickMultiKey($config) !== null;
        }
        return $config['api_key'] !== '';
    }

    /**
     * 多Key模式下选取当前应使用的密钥：第一个未用完（used_count < max_uses）的 key
     *
     * @param array{is_multi_key: bool, multi_keys: array} $config
     * @return array{index: int, key: string, remark: string, max_uses: int, used_count: int}|null
     */
    public function pickMultiKey(array $config): ?array
    {
        foreach ($config['multi_keys'] ?? [] as $index => $item) {
            if ((string) ($item['key'] ?? '') === '') {
                continue;
            }
            $maxUses = (int) ($item['max_uses'] ?? 0);
            // max_uses 为 0 表示不限次数
            if ($maxUses === 0 || (int) ($item['used_count'] ?? 0) < $maxUses) {
                return [
                    'index' => (int) $index,
                    'key' => (string) $item['key'],
                    'remark' => (string) ($item['remark'] ?? ''),
                    'max_uses' => $maxUses,
                    'used_count' => (int) ($item['used_count'] ?? 0),
                ];
            }
        }
        return null;
    }

    /**
     * 多Key使用次数记账：指定下标密钥 used_count +1 并持久化（成功调用后执行）
     */
    public function recordMultiKeyUsage(int $keyIndex): void
    {
        $setting = SearchSetting::find(1);
        if ($setting === null || (int) $setting->is_multi_key !== 1) {
            return;
        }
        $keys = $setting->getDecryptedMultiKeys();
        if (!isset($keys[$keyIndex])) {
            return;
        }
        $keys[$keyIndex]['used_count'] = (int) $keys[$keyIndex]['used_count'] + 1;
        $setting->setEncryptedMultiKeys($keys);
        // 只更新记账字段，避免覆盖用户并发编辑的其他配置（Eloquent dirty 属性级更新）
        SearchSetting::where('id', 1)->update([
            'multi_keys' => $setting->multi_keys,
            'update_time' => now(),
        ]);
    }

    /**
     * 执行联网搜索（统一入口，按搜索配置的 provider 分发）
     *
     * @return array{success: bool, query: string, provider?: string, results?: array<int, array{title: string, url: string, content: string}>, error?: string}
     */
    public function searchWeb(string $query, int $maxResults = 5): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['success' => false, 'query' => $query, 'error' => '搜索关键词不能为空'];
        }
        $maxResults = max(1, min(self::MAX_RESULTS_LIMIT, $maxResults > 0 ? $maxResults : 5));

        $config = $this->getSearchConfig();
        if (!in_array($config['provider'], self::SEARCH_PROVIDERS, true)) {
            return ['success' => false, 'query' => $query, 'error' => '未配置联网搜索服务，请在「搜索设置」中选择 Tavily 或 SearXNG 并完成配置'];
        }

        return $config['provider'] === 'searxng'
            ? $this->searchWithSearxng($config, $query, $maxResults)
            : $this->searchWithTavily($config, $query, $maxResults);
    }

    /**
     * Tavily 搜索：POST {api_base}/search，Bearer 认证
     * 多Key模式：选取第一个未用完的密钥，成功后记账 used_count+1；
     * 认证失败（401/403）时切换下一个密钥重试，全部失败才报错
     *
     * @param array{provider: string, api_key: string, api_base: string, is_multi_key: bool, multi_keys: array} $config
     */
    private function searchWithTavily(array $config, string $query, int $maxResults): array
    {
        $base = rtrim($config['api_base'] ?: self::DEFAULT_API_BASE['tavily'], '/');

        // 多Key模式：构建待尝试密钥序列（未用完的优先，认证失败的下一个补位）
        if (!empty($config['is_multi_key'])) {
            $picked = $this->pickMultiKey($config);
            if ($picked === null) {
                return ['success' => false, 'query' => $query, 'error' => '多Key模式全部密钥使用次数已达上限，请在「搜索设置」中增加新密钥或调整次数上限'];
            }
            $candidates = [$picked];
            foreach ($config['multi_keys'] as $index => $item) {
                if ($index !== $picked['index'] && (string) ($item['key'] ?? '') !== '') {
                    $candidates[] = [
                        'index' => (int) $index,
                        'key' => (string) $item['key'],
                        'max_uses' => (int) ($item['max_uses'] ?? 0),
                    ];
                }
            }

            $lastError = '';
            foreach ($candidates as $candidate) {
                $result = $this->tavilyRequest($base, $candidate['key'], $query, $maxResults);
                // 网络异常与密钥无关，直接返回
                if ($result === null) {
                    return ['success' => false, 'query' => $query, 'error' => '搜索请求失败：网络异常'];
                }
                // 认证失败（401/403）：密钥失效，不记账，切换下一个密钥重试
                if (in_array($result['status'], [401, 403], true)) {
                    $lastError = 'Tavily 认证失败（HTTP ' . $result['status'] . '），密钥 ' . ($candidate['index'] + 1) . ' 已失效，已自动切换下一密钥';
                    continue;
                }
                // 成功响应：记账使用次数后返回
                if ($result['body']['success']) {
                    $this->recordMultiKeyUsage($candidate['index']);
                }
                return $result['body'];
            }
            return ['success' => false, 'query' => $query, 'error' => $lastError !== '' ? $lastError : 'Tavily 搜索失败'];
        }

        // 单Key模式（原逻辑）
        if (empty($config['api_key'])) {
            return ['success' => false, 'query' => $query, 'error' => 'Tavily 未配置 API Key，请在「搜索设置」中填写'];
        }
        $result = $this->tavilyRequest($base, $config['api_key'], $query, $maxResults);
        if ($result !== null) {
            if (in_array($result['status'], [401, 403], true)) {
                return ['success' => false, 'query' => $query, 'error' => 'Tavily 认证失败（HTTP ' . $result['status'] . '），请检查 API Key'];
            }
            return $result['body'];
        }
        return ['success' => false, 'query' => $query, 'error' => '搜索请求失败'];
    }

    /**
     * Tavily 单次请求（成功返回解析结果，失败返回错误信息）
     *
     * @return array{status?: int, body: array}|null 请求异常返回 null
     */
    private function tavilyRequest(string $base, string $apiKey, string $query, int $maxResults): ?array
    {
        try {
            $response = Http::withToken($apiKey)
                ->timeout(30)
                ->post($base . '/search', [
                    'query' => $query,
                    'max_results' => $maxResults,
                    'search_depth' => 'basic',
                ]);
        } catch (\Throwable $e) {
            return null;
        }

        if ($response->failed()) {
            return ['status' => $response->status(), 'body' => ['success' => false, 'query' => $query, 'error' => 'Tavily 搜索失败（HTTP ' . $response->status() . '）']];
        }

        $results = [];
        foreach ((array) ($response->json('results') ?? []) as $item) {
            if (count($results) >= $maxResults) {
                break;
            }
            $results[] = [
                'title' => (string) ($item['title'] ?? ''),
                'url' => (string) ($item['url'] ?? ''),
                'content' => (string) ($item['content'] ?? ''),
            ];
        }

        return ['status' => $response->status(), 'body' => ['success' => true, 'query' => $query, 'provider' => 'tavily', 'results' => $results]];
    }

    /**
     * SearXNG 搜索：GET {api_base}/search?q=...&format=json（实例需开启 JSON 输出）
     *
     * @param array{provider: string, api_key: string, api_base: string} $config
     */
    private function searchWithSearxng(array $config, string $query, int $maxResults): array
    {
        $base = rtrim($config['api_base'], '/');
        if ($base === '') {
            return ['success' => false, 'query' => $query, 'error' => 'SearXNG 未配置实例地址，请在「搜索设置」中填写，如 http://127.0.0.1:8080'];
        }

        try {
            $response = Http::timeout(30)->get($base . '/search', [
                'q' => $query,
                'format' => 'json',
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'query' => $query, 'error' => '搜索请求失败：' . $e->getMessage()];
        }

        if ($response->status() === 403) {
            return ['success' => false, 'query' => $query, 'error' => 'SearXNG 拒绝访问（HTTP 403），请确认实例已开启 JSON 输出格式（settings.yml 配置 formats 含 json）'];
        }
        if ($response->failed()) {
            return ['success' => false, 'query' => $query, 'error' => 'SearXNG 搜索失败（HTTP ' . $response->status() . '）'];
        }

        $results = [];
        foreach ((array) ($response->json('results') ?? []) as $item) {
            if (count($results) >= $maxResults) {
                break;
            }
            $results[] = [
                'title' => (string) ($item['title'] ?? ''),
                'url' => (string) ($item['url'] ?? ''),
                'content' => (string) ($item['content'] ?? ''),
            ];
        }

        return ['success' => true, 'query' => $query, 'provider' => 'searxng', 'results' => $results];
    }
}
