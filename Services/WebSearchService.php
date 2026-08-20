<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ModelConfig;
use Illuminate\Support\Facades\Http;

/**
 * 联网搜索服务：统一自实现 Function-Call 搜索入口
 *
 * 搜索服务作为一种特殊"模型"在模型管理页配置（provider=tavily/searxng），
 * 对话开启联网搜索后由 AidevService::chatStream 向对话模型下发 search_web
 * 工具定义；模型输出 tool_call 时由此服务调用 Tavily / SearXNG 执行真实
 * 搜索，结果以 tool 消息回填 messages 后再次请求模型，SSE 流式返回。
 *
 * 设计约束：与对话模型通用逻辑解耦——所有对话模型（DeepSeek/GLM/SenseNova/
 * Groq 等 OpenAI 兼容渠道）共用同一套 function-calling 流程，无需按供应商适配。
 */
class WebSearchService
{
    /** 搜索类 provider（区别于对话模型，模型管理页按此识别用途） */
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
     * 获取当前启用的搜索模型（is_default 优先，其次按 id 升序取第一个）
     */
    public function getSearchModel(): ?ModelConfig
    {
        return ModelConfig::whereIn('provider', self::SEARCH_PROVIDERS)
            ->where('status', 1)
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * 执行联网搜索（统一入口，按搜索模型的 provider 分发）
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

        $model = $this->getSearchModel();
        if ($model === null) {
            return ['success' => false, 'query' => $query, 'error' => '未配置联网搜索模型，请在「模型管理」中添加 Tavily 或 SearXNG 搜索模型并启用'];
        }

        return $model->provider === 'searxng'
            ? $this->searchWithSearxng($model, $query, $maxResults)
            : $this->searchWithTavily($model, $query, $maxResults);
    }

    /**
     * Tavily 搜索：POST {api_base}/search，Bearer 认证
     */
    private function searchWithTavily(ModelConfig $model, string $query, int $maxResults): array
    {
        $apiKey = $model->getDecryptedApiKey();
        if (empty($apiKey)) {
            return ['success' => false, 'query' => $query, 'error' => 'Tavily 搜索模型未配置 API Key'];
        }
        $base = rtrim($model->api_base ?: self::DEFAULT_API_BASE['tavily'], '/');

        try {
            $response = Http::withToken($apiKey)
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
     */
    private function searchWithSearxng(ModelConfig $model, string $query, int $maxResults): array
    {
        $base = rtrim((string) $model->api_base, '/');
        if ($base === '') {
            return ['success' => false, 'query' => $query, 'error' => 'SearXNG 搜索模型未配置实例地址（API 地址），如 http://127.0.0.1:8080'];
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
