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
     * 获取搜索配置（provider + 解密后的 API Key + 实例地址）
     *
     * @return array{provider: string, api_key: string, api_base: string}
     */
    public function getSearchConfig(): array
    {
        $setting = SearchSetting::fetch();

        return [
            'provider' => (string) ($setting->provider ?? ''),
            'api_key' => (string) $setting->getDecryptedApiKey(),
            'api_base' => (string) ($setting->api_base ?? ''),
        ];
    }

    /**
     * 保存搜索配置（单行 upsert；apiKey 留空保持原值）
     */
    public function saveSearchConfig(string $provider, string $apiKey, string $apiBase): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        if ($setting->id === null) {
            $setting->id = 1;
        }
        $setting->provider = $provider;
        $setting->api_base = $apiBase;
        if ($apiKey !== '') {
            $setting->setEncryptedApiKey($apiKey);
        }
        $setting->save();
    }

    /**
     * 搜索服务是否已启用（provider 合法且配置就绪）
     */
    public function isSearchConfigured(): bool
    {
        $config = $this->getSearchConfig();
        if (!in_array($config['provider'], self::SEARCH_PROVIDERS, true)) {
            return false;
        }
        return $config['provider'] === 'searxng' ? $config['api_base'] !== '' : $config['api_key'] !== '';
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
     *
     * @param array{provider: string, api_key: string, api_base: string} $config
     */
    private function searchWithTavily(array $config, string $query, int $maxResults): array
    {
        if (empty($config['api_key'])) {
            return ['success' => false, 'query' => $query, 'error' => 'Tavily 未配置 API Key，请在「搜索设置」中填写'];
        }
        $base = rtrim($config['api_base'] ?: self::DEFAULT_API_BASE['tavily'], '/');

        try {
            $response = Http::withToken($config['api_key'])
                ->timeout(30)
                ->post($base . '/search', [
                    'query' => $query,
                    'max_results' => $maxResults,
                    'search_depth' => 'basic',
                ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'query' => $query, 'error' => '搜索请求失败：' . $e->getMessage()];
        }

        if (in_array($response->status(), [401, 403], true)) {
            return ['success' => false, 'query' => $query, 'error' => 'Tavily 认证失败（HTTP ' . $response->status() . '），请检查 API Key'];
        }
        if ($response->failed()) {
            return ['success' => false, 'query' => $query, 'error' => 'Tavily 搜索失败（HTTP ' . $response->status() . '）'];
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

        return ['success' => true, 'query' => $query, 'provider' => 'tavily', 'results' => $results];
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
