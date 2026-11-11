<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\SearchSetting;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * 联网搜索服务：统一自实现 Function-Call 搜索入口
 *
 * 搜索服务为独立配置（搜索设置页，search_settings 单行表存储，与模型管理
 * 完全解耦），对话开启联网搜索后由 AidevService::chatStream 向对话模型下发
 * search_web 工具定义；模型输出 tool_call 时由此服务执行真实搜索，结果以 tool
 * 消息回填 messages 后再次请求模型，SSE 流式返回。
 *
 * 搜索源分两类且可同时启用：① provider（Tavily / SearXNG / 百度搜索，需 API Key 或实例地址）；
 * ② 内置免Key搜索引擎（Bing / Google 新闻 / 中文维基百科 / Hacker News，端点见
 * Config/aidev.php）。多源时结果条数按源均分，内置源以 Http::pool 并发抓取，单源
 * 失败静默跳过，跨源按 URL 去重。
 *
 * 设计约束：与对话模型通用逻辑解耦——所有对话模型（DeepSeek/GLM/SenseNova/
 * Groq 等 OpenAI 兼容渠道）共用同一套 function-calling 流程，无需按供应商适配。
 */
class WebSearchService
{
    /** 支持的搜索服务提供商 */
    public const SEARCH_PROVIDERS = ['tavily', 'searxng', 'baidu'];

    /** provider 默认 API 地址（SearXNG 为自建实例，无默认地址） */
    public const DEFAULT_API_BASE = [
        'tavily' => 'https://api.tavily.com',
        'baidu' => 'https://qianfan.baidubce.com/v2/ai_search',
    ];

    /**
     * 百度搜索网关错误码中文提示
     *
     * 百度免费额度为「每月 1500 次、按天发放」，与本地多Key的累计计数语义不符，
     * 故不做本地额度计数，额度/限流/欠费一律透出上游真因并给出可操作建议。
     */
    private const BAIDU_ERROR_HINTS = [
        'QUOTA_USER_DAILY_FREE' => '当日免费额度已用尽（每月 1500 次按天发放），可次日再试或在百度智能云开通按量后付费',
        'RATE_LIMIT_SEARCH_QPS' => '请求过于频繁触发 QPS 限流，请稍后重试',
        'BILLING_INSUFFICIENT_BALANCE' => '百度智能云账户余额不足，请前往控制台充值',
    ];

    /** 单次搜索结果条数上限（防止 tool 消息过大挤占上下文） */
    public const MAX_RESULTS_LIMIT = 10;

    /** 内置免Key引擎连接超时（秒）：含境外源，快速失败避免拖慢对话响应 */
    private const BUILTIN_CONNECT_TIMEOUT = 5;

    /** 内置免Key引擎读取超时（秒） */
    private const BUILTIN_TIMEOUT = 15;

    /** 内置免Key引擎统一 User-Agent（维基百科等要求显式声明调用方标识） */
    private const BUILTIN_USER_AGENT = 'CmsproAidev-WebSearch/1.0';

    /** Hacker News 讨论页地址前缀（Ask/Show HN 等无外链条目的回退地址） */
    private const HN_ITEM_URL_PREFIX = 'https://news.ycombinator.com/item?id=';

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
     * 获取搜索配置（provider + 内置引擎 + 解密后的 API Key + 实例地址 + 多Key列表）
     *
     * @return array{provider: string, builtin_engines: array<int, string>, api_key: string, api_base: string, is_multi_key: bool, multi_keys: array}
     */
    public function getSearchConfig(): array
    {
        $setting = SearchSetting::fetch();

        return [
            'provider' => (string) ($setting->provider ?? ''),
            'builtin_engines' => $setting->getBuiltinEngines(),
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
     * @param array<int, string> $builtinEngines 已启用的内置免Key搜索引擎，空数组表示未启用
     */
    public function saveSearchConfig(string $provider, string $apiKey, string $apiBase, bool $isMultiKey = false, array $multiKeys = [], array $builtinEngines = []): void
    {
        $setting = SearchSetting::find(1) ?? new SearchSetting();
        if ($setting->id === null) {
            $setting->id = 1;
        }
        $setting->provider = $provider;
        $setting->setBuiltinEnginesList($builtinEngines);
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
     * 搜索服务是否已启用（provider 配置就绪，或已勾选至少一个内置免Key引擎）
     */
    public function isSearchConfigured(): bool
    {
        $config = $this->getSearchConfig();

        return $this->isProviderReady($config) || $this->enabledBuiltinEngines($config) !== [];
    }

    /**
     * provider 是否配置就绪（取值合法且密钥/实例地址可用；多Key模式要求有可用额度的密钥）
     *
     * @param array{provider: string, api_key: string, api_base: string, is_multi_key: bool, multi_keys: array} $config
     */
    private function isProviderReady(array $config): bool
    {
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
     * 当前生效的内置免Key引擎（配置值与注册表取交集，按注册表顺序输出）
     *
     * @param array{builtin_engines?: array<int, string>} $config
     * @return array<int, string>
     */
    private function enabledBuiltinEngines(array $config): array
    {
        return array_values(array_intersect(
            array_keys($this->builtinEngineRegistry()),
            $config['builtin_engines'] ?? []
        ));
    }

    /**
     * 内置免Key引擎注册表（端点与解析类型集中在 Config/aidev.php，调整端点无需改代码）
     *
     * @return array<string, array{label: string, type: string, url: string, headers?: array<string, string>, link_prefix?: string, note?: string}>
     */
    public function builtinEngineRegistry(): array
    {
        $registry = (array) config('apps.cmspro.aidev.builtin_search_engines', []);
        // 以模型白名单为准过滤，避免配置误增未知引擎导致解析器缺失
        return array_intersect_key($registry, array_flip(SearchSetting::DEFAULT_BUILTIN_ENGINES));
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
     * 执行联网搜索（统一入口：provider 与内置免Key引擎并行生效，条数均分后合并去重）
     *
     * @return array{success: bool, query: string, provider?: string, results?: array<int, array{title: string, url: string, content: string, source: string}>, sources?: array<int, array{source: string, count: int, error: string}>, error?: string}
     */
    public function searchWeb(string $query, int $maxResults = 5): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['success' => false, 'query' => $query, 'error' => '搜索关键词不能为空'];
        }
        $maxResults = max(1, min(self::MAX_RESULTS_LIMIT, $maxResults > 0 ? $maxResults : 5));

        $config = $this->getSearchConfig();
        $providerSelected = $this->isProviderSelected($config);
        $engines = $this->enabledBuiltinEngines($config);

        if (!$providerSelected && $engines === []) {
            return ['success' => false, 'query' => $query, 'error' => '未配置联网搜索服务，请在「搜索设置」中选择 Tavily / SearXNG / 百度搜索或勾选内置免Key搜索引擎'];
        }

        // 总条数在各源间均分，provider 排最前优先获得余数配额
        $quotas = $this->splitQuota($maxResults, ($providerSelected ? 1 : 0) + count($engines));
        // 逐源记录「抓到几条 / 为何失败」，供后台连通性测试展示各源实际效果
        $sources = [];
        $results = [];

        if ($providerSelected) {
            $providerResult = match ($config['provider']) {
                'searxng' => $this->searchWithSearxng($config, $query, $quotas[0]),
                'baidu' => $this->searchWithBaidu($config, $query, $quotas[0]),
                default => $this->searchWithTavily($config, $query, $quotas[0]),
            };
            if (!empty($providerResult['success'])) {
                $results = $this->tagSource($providerResult['results'] ?? [], $config['provider']);
                $sources[] = ['source' => $config['provider'], 'count' => count($results), 'error' => ''];
            } else {
                // provider 失败不阻断内置引擎，仅记录状态供全部失败时回传
                $sources[] = [
                    'source' => $config['provider'],
                    'count' => 0,
                    'error' => (string) ($providerResult['error'] ?? '搜索失败'),
                ];
            }
            $quotas = array_slice($quotas, 1);
        }

        $results = array_merge($results, $this->searchBuiltinEngines($engines, $query, $quotas, $sources));
        $errors = array_values(array_filter(array_column($sources, 'error')));

        if ($results === []) {
            return [
                'success' => false,
                'query' => $query,
                'error' => $errors === [] ? '搜索无结果' : implode('；', $errors),
                'sources' => $sources,
            ];
        }

        $results = array_slice($this->dedupeByUrl($results), 0, $maxResults);

        return [
            'success' => true,
            'query' => $query,
            'provider' => implode(',', array_values(array_unique(array_column($results, 'source')))),
            'results' => $results,
            'sources' => $sources,
        ];
    }

    /**
     * 是否已选择搜索服务 provider（不校验其配置是否齐备）
     *
     * 与 isProviderReady 的区别：provider 已选但配置不全（SearXNG 缺实例地址、
     * Tavily 密钥全部用尽）时仍进入对应分支，由分支回传具体原因，便于后台定位。
     */
    private function isProviderSelected(array $config): bool
    {
        return in_array($config['provider'] ?? '', self::SEARCH_PROVIDERS, true);
    }

    /**
     * 结果条数配额均分到各搜索源：余数依次分给靠前的源，每源至少 1 条
     *
     * @return array<int, int> 长度等于 $sourceCount 的配额列表
     */
    private function splitQuota(int $total, int $sourceCount): array
    {
        if ($sourceCount <= 0) {
            return [];
        }
        $base = intdiv($total, $sourceCount);
        $remainder = $total % $sourceCount;
        $quotas = [];
        for ($i = 0; $i < $sourceCount; $i++) {
            $quotas[] = max(1, $base + ($i < $remainder ? 1 : 0));
        }
        return $quotas;
    }

    /**
     * 并发抓取内置免Key搜索引擎（Http::pool 真并行；单源失败静默跳过，仅记录该源状态）
     *
     * @param array<int, string> $engines 生效引擎标识（注册表顺序）
     * @param array<int, int> $quotas 与 $engines 一一对应的结果条数配额
     * @param array<int, array{source: string, count: int, error: string}> $sources 引用传入，追加各源抓取状态
     * @return array<int, array{title: string, url: string, content: string, source: string}>
     */
    private function searchBuiltinEngines(array $engines, string $query, array $quotas, array &$sources): array
    {
        if ($engines === []) {
            return [];
        }
        $registry = $this->builtinEngineRegistry();

        $responses = Http::pool(function (Pool $pool) use ($engines, $registry, $query) {
            foreach ($engines as $engine) {
                $definition = $registry[$engine];
                $pool->as($engine)
                    ->connectTimeout(self::BUILTIN_CONNECT_TIMEOUT)
                    ->timeout(self::BUILTIN_TIMEOUT)
                    ->withHeaders(array_merge(
                        ['User-Agent' => self::BUILTIN_USER_AGENT],
                        (array) ($definition['headers'] ?? [])
                    ))
                    ->get(str_replace('{query}', rawurlencode($query), $definition['url']));
            }
        });

        $results = [];
        foreach ($engines as $index => $engine) {
            $response = $responses[$engine] ?? null;
            // 连接异常（DNS 失败/超时/证书错误）以 Throwable 形式返回，不影响其他源
            if ($response instanceof \Throwable) {
                $sources[] = ['source' => $engine, 'count' => 0, 'error' => $engine . ' 网络异常'];
                continue;
            }
            if ($response === null) {
                $sources[] = ['source' => $engine, 'count' => 0, 'error' => $engine . ' 无响应'];
                continue;
            }
            if ($response->failed()) {
                $sources[] = [
                    'source' => $engine,
                    'count' => 0,
                    'error' => $this->buildFailureMessage($engine, $response->status(), $response->body()),
                ];
                continue;
            }
            $items = $this->parseBuiltinResponse($registry[$engine], $response->body());
            if ($items === []) {
                $sources[] = ['source' => $engine, 'count' => 0, 'error' => $engine . ' 无结果'];
                continue;
            }
            $items = $this->tagSource(array_slice($items, 0, max(1, (int) ($quotas[$index] ?? 1))), $engine);
            $sources[] = ['source' => $engine, 'count' => count($items), 'error' => ''];
            $results = array_merge($results, $items);
        }

        return $results;
    }

    /**
     * 内置引擎请求失败的错误文案：HTTP 状态码 + 上游给出的可读原因
     *
     * 只显示状态码不足以定位问题——例如维基百科对数据中心出口 IP 限流时，返回的
     * HTML 错误页正文含「Error: 403, Too Many Reqs」，透出后即可直接判断是上游限流
     * 而非本站配置错误。
     */
    private function buildFailureMessage(string $engine, int $status, string $body): string
    {
        $message = $engine . ' 返回异常（HTTP ' . $status . '）';
        $reason = $this->extractUpstreamReason($body);

        return $reason === '' ? $message : $message . '：' . $reason;
    }

    /**
     * 从失败响应体提取上游可读原因（限流 / 鉴权失败 / 参数错误等），提取不到返回空串
     *
     * 错误响应体积不受本服务控制，仅取前 64KB 参与匹配，避免超大响应拖慢正则
     */
    private function extractUpstreamReason(string $body): string
    {
        $body = trim(substr($body, 0, 65536));
        if ($body === '') {
            return '';
        }

        $payload = json_decode($body, true);

        return is_array($payload)
            ? $this->reasonFromJsonPayload($payload)
            : $this->reasonFromHtmlBody($body);
    }

    /**
     * JSON 错误体取因：依次尝试常见错误字段（MediaWiki error.info、通用 message/detail/error）
     *
     * @param array<string, mixed> $payload
     */
    private function reasonFromJsonPayload(array $payload): string
    {
        $candidates = [
            $payload['error']['info'] ?? '',
            $payload['error']['message'] ?? '',
            $payload['message'] ?? '',
            $payload['detail'] ?? '',
            $payload['error'] ?? '',
        ];
        foreach ($candidates as $candidate) {
            // 部分上游把 error 返回为对象数组，无可读字符串时跳过
            if (!is_string($candidate)) {
                continue;
            }
            $reason = mb_substr($this->cleanText($candidate), 0, 160);
            if ($reason !== '') {
                return $reason;
            }
        }

        return '';
    }

    /**
     * HTML 错误页取因：优先匹配正文「Error: xxx at <日期>」行（Wikimedia 限流格式），
     * 其次退回 <title> 文本
     */
    private function reasonFromHtmlBody(string $body): string
    {
        if (preg_match('/Error:\s*(.{1,160}?)\s+at\s+[A-Z][a-z]{2},/', $body, $matches) === 1) {
            return trim($matches[1]);
        }
        if (preg_match('/<title>(.*?)<\/title>/is', $body, $matches) === 1) {
            return mb_substr($this->cleanText($matches[1]), 0, 160);
        }

        return '';
    }

    /**
     * 按注册表声明的解析类型分派内置引擎响应解析
     *
     * @param array{type: string, link_prefix?: string, note?: string} $definition
     * @return array<int, array{title: string, url: string, content: string}>
     */
    private function parseBuiltinResponse(array $definition, string $body): array
    {
        return match ((string) ($definition['type'] ?? '')) {
            'rss' => $this->parseRssResults($body, $definition),
            'wiki' => $this->parseWikiResults($body, $definition),
            'hn' => $this->parseHackerNewsResults($body),
            default => [],
        };
    }

    /**
     * 解析 RSS 2.0 响应（Bing 网页搜索、Google 新闻）
     *
     * @param array{note?: string} $definition
     * @return array<int, array{title: string, url: string, content: string}>
     */
    private function parseRssResults(string $body, array $definition): array
    {
        $xml = $this->loadXml($body);
        if ($xml === null) {
            return [];
        }
        $items = [];
        foreach (($xml->xpath('//item') ?: []) as $node) {
            $title = $this->cleanText((string) ($node->title ?? ''));
            $link = trim((string) ($node->link ?? ''));
            if ($title === '' || $link === '') {
                continue;
            }
            $publishedAt = $this->formatRssDate((string) ($node->pubDate ?? ''));
            $hints = array_values(array_filter([
                $publishedAt !== '' ? '发布：' . $publishedAt : '',
                (string) ($definition['note'] ?? ''),
            ]));
            $items[] = [
                'title' => $title,
                'url' => $link,
                'content' => $this->buildContent(
                    $this->cleanText((string) ($node->description ?? '')),
                    implode('；', $hints)
                ),
            ];
        }
        return $items;
    }

    /**
     * 解析维基百科搜索 API 响应（结果在 query.search，无 URL 字段需按标题拼接词条地址）
     *
     * @param array{link_prefix?: string, note?: string} $definition
     * @return array<int, array{title: string, url: string, content: string}>
     */
    private function parseWikiResults(string $body, array $definition): array
    {
        $linkPrefix = rtrim((string) ($definition['link_prefix'] ?? ''), '/');
        if ($linkPrefix === '') {
            return [];
        }
        $data = json_decode($body, true);
        $hits = is_array($data) && isset($data['query']['search']) && is_array($data['query']['search'])
            ? $data['query']['search']
            : [];

        $items = [];
        foreach ($hits as $hit) {
            $title = $this->cleanText((string) ($hit['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            // 词条地址：空格转下划线后整体编码；snippet 含 <span class="searchmatch"> 高亮标签需清洗
            $items[] = [
                'title' => $title,
                'url' => $linkPrefix . '/' . rawurlencode(str_replace(' ', '_', $title)),
                'content' => $this->buildContent(
                    $this->cleanText((string) ($hit['snippet'] ?? '')),
                    (string) ($definition['note'] ?? '')
                ),
            ];
        }
        return $items;
    }

    /**
     * 解析 Hacker News（Algolia）搜索响应（结果在 hits，url 可为空需回退讨论页）
     *
     * @return array<int, array{title: string, url: string, content: string}>
     */
    private function parseHackerNewsResults(string $body): array
    {
        $data = json_decode($body, true);
        $hits = is_array($data) && isset($data['hits']) && is_array($data['hits']) ? $data['hits'] : [];

        $items = [];
        foreach ($hits as $hit) {
            $title = $this->cleanText((string) ($hit['title'] ?? ''));
            $url = trim((string) ($hit['url'] ?? ''));
            // Ask/Show HN 等无外链条目回退到 HN 讨论页
            if ($url === '') {
                $objectID = trim((string) ($hit['objectID'] ?? ''));
                if ($objectID === '') {
                    continue;
                }
                $url = self::HN_ITEM_URL_PREFIX . rawurlencode($objectID);
            }
            if ($title === '') {
                continue;
            }
            // created_at 为 ISO 8601，与项目日期规范不符，故不输出时间字段，改用热度信息
            $storyText = $this->cleanText((string) ($hit['story_text'] ?? ''));
            $items[] = [
                'title' => $title,
                'url' => $url,
                'content' => $this->buildContent($storyText !== '' ? $storyText : sprintf(
                    '%d 分 / %d 评论 / 作者 %s',
                    (int) ($hit['points'] ?? 0),
                    (int) ($hit['num_comments'] ?? 0),
                    $this->cleanText((string) ($hit['author'] ?? ''))
                ), ''),
            ];
        }
        return $items;
    }

    /**
     * 安全解析 XML（解析失败返回 null，不抛异常也不残留全局 libxml 错误状态）
     */
    private function loadXml(string $body): ?\SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $xml instanceof \SimpleXMLElement ? $xml : null;
    }

    /**
     * RSS pubDate（RFC 822）统一转项目规范格式 Y-m-d H:i:s，无法解析返回空串
     */
    private function formatRssDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $timestamp = strtotime($raw);
        return $timestamp === false ? '' : date('Y-m-d H:i:s', $timestamp);
    }

    /**
     * 清洗富文本片段：还原实体、去标签、压缩空白（各源摘要普遍含 HTML 高亮标签）
     */
    private function cleanText(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($decoded)) ?? '');
        return $plain;
    }

    /**
     * 拼接结果正文：摘要优先，追加发布时间/来源说明等提示，保证不为空串
     */
    private function buildContent(string $summary, string $hint): string
    {
        $summary = trim($summary);
        $hint = trim($hint);
        if ($summary === '') {
            return $hint === '' ? '（无摘要）' : '（' . $hint . '）';
        }
        return $hint === '' ? $summary : $summary . '（' . $hint . '）';
    }

    /**
     * 为结果条目补充来源标识，便于前端与模型区分不同搜索源
     *
     * @param array<int, array{title: string, url: string, content: string}> $results
     * @return array<int, array{title: string, url: string, content: string, source: string}>
     */
    private function tagSource(array $results, string $source): array
    {
        return array_map(function (array $item) use ($source) {
            $item['source'] = $source;
            return $item;
        }, array_values($results));
    }

    /**
     * 跨源按 URL 去重，保留先出现的条目（provider 结果优先于内置引擎）
     *
     * @param array<int, array{url: string}> $results
     */
    private function dedupeByUrl(array $results): array
    {
        $seen = [];
        $unique = [];
        foreach ($results as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url !== '') {
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
            }
            $unique[] = $item;
        }
        return $unique;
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
        $request = fn (string $apiKey) => $this->tavilyRequest($base, $apiKey, $query, $maxResults);

        return !empty($config['is_multi_key'])
            ? $this->runWithMultiKey($config, $query, 'Tavily', $request)
            : $this->runWithSingleKey($config, $query, 'Tavily', $request);
    }

    /**
     * 多Key模式统一执行器（Tavily / 百度搜索共用）
     *
     * 候选密钥序列按「第一个未用完的排最前、其余非空密钥作为补位」构建；认证失败
     * （401/403）不记账并切换下一密钥重试，成功响应记账 used_count+1 后返回。
     *
     * @param array{is_multi_key: bool, multi_keys: array} $config
     * @param callable(string): (array{status?: int, body: array}|null) $request 单密钥请求回调，返回 null 表示网络异常
     */
    private function runWithMultiKey(array $config, string $query, string $label, callable $request): array
    {
        $picked = $this->pickMultiKey($config);
        if ($picked === null) {
            return ['success' => false, 'query' => $query, 'error' => '多Key模式全部密钥使用次数已达上限，请在「搜索设置」中增加新密钥或调整次数上限'];
        }
        $candidates = [$picked];
        foreach ($config['multi_keys'] as $index => $item) {
            if ($index !== $picked['index'] && (string) ($item['key'] ?? '') !== '') {
                $candidates[] = ['index' => (int) $index, 'key' => (string) $item['key']];
            }
        }

        $lastError = '';
        foreach ($candidates as $candidate) {
            $result = $request($candidate['key']);
            // 网络异常与密钥无关，直接返回
            if ($result === null) {
                return ['success' => false, 'query' => $query, 'error' => '搜索请求失败：网络异常'];
            }
            // 认证失败：密钥失效，不记账，切换下一个密钥重试
            if (in_array($result['status'], [401, 403], true)) {
                $lastError = $label . ' 认证失败（HTTP ' . $result['status'] . '），密钥 ' . ($candidate['index'] + 1) . ' 已失效，已自动切换下一密钥';
                continue;
            }
            if ($result['body']['success']) {
                $this->recordMultiKeyUsage($candidate['index']);
            }
            return $result['body'];
        }

        return ['success' => false, 'query' => $query, 'error' => $lastError !== '' ? $lastError : $label . ' 搜索失败'];
    }

    /**
     * 单Key模式统一执行器（Tavily / 百度搜索共用）：密钥缺失与认证失败给出明确提示
     *
     * @param array{api_key: string} $config
     * @param callable(string): (array{status?: int, body: array}|null) $request 单密钥请求回调
     */
    private function runWithSingleKey(array $config, string $query, string $label, callable $request): array
    {
        if (empty($config['api_key'])) {
            return ['success' => false, 'query' => $query, 'error' => $label . ' 未配置 API Key，请在「搜索设置」中填写'];
        }
        $result = $request($config['api_key']);
        if ($result === null) {
            return ['success' => false, 'query' => $query, 'error' => '搜索请求失败'];
        }
        if (in_array($result['status'], [401, 403], true)) {
            return ['success' => false, 'query' => $query, 'error' => $label . ' 认证失败（HTTP ' . $result['status'] . '），请检查 API Key'];
        }

        return $result['body'];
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

    /**
     * 百度搜索（百度智能云千帆 AI 搜索）：POST {api_base}/web_search，Bearer 认证
     *
     * 免费额度为每月 1500 次、按天发放（约 50 次/天），额度用尽 / QPS 限流 / 账户欠费
     * 均由上游网关返回 HTTP 429 + code，本地不做额度计数，直接透出上游真因。
     * 接口文档：https://cloud.baidu.com/doc/qianfan-api/s/Wmbq4z7e5
     *
     * @param array{provider: string, api_key: string, api_base: string, is_multi_key: bool, multi_keys: array} $config
     */
    private function searchWithBaidu(array $config, string $query, int $maxResults): array
    {
        $base = rtrim($config['api_base'] ?: self::DEFAULT_API_BASE['baidu'], '/');
        $request = fn (string $apiKey) => $this->baiduRequest($base, $apiKey, $query, $maxResults);

        return !empty($config['is_multi_key'])
            ? $this->runWithMultiKey($config, $query, '百度搜索', $request)
            : $this->runWithSingleKey($config, $query, '百度搜索', $request);
    }

    /**
     * 百度搜索单次请求：只开网页模态（resource_type_filter 仅 web），按配额截断
     *
     * 百度的服务错误码（InternalError / InvalidArgument）与鉴权失败均以 HTTP 200 + code
     * 返回，不能只看状态码；鉴权失败统一归一为 status 401，以复用多Key的密钥切换逻辑。
     *
     * @return array{status?: int, body: array}|null 请求异常返回 null
     */
    private function baiduRequest(string $base, string $apiKey, string $query, int $maxResults): ?array
    {
        try {
            $response = Http::withToken($apiKey)
                ->timeout(30)
                ->post($base . '/web_search', [
                    // 百度仅支持单轮输入，多轮时以最后一条 content 为查询词
                    'messages' => [['role' => 'user', 'content' => $query]],
                    'search_source' => 'baidu_search_v2',
                    'edition' => 'standard',
                    'resource_type_filter' => [['type' => 'web', 'top_k' => $maxResults]],
                ]);
        } catch (\Throwable $e) {
            return null;
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $code = (string) ($payload['code'] ?? '');
        $message = (string) ($payload['message'] ?? '');
        $status = $response->status();
        // 鉴权失败可能是 HTTP 200 + code 216003，归一为 401 触发密钥切换
        if ($code === '216003' || str_contains($message, 'Authentication error')) {
            $status = 401;
        }

        if ($status !== 200 || $code !== '') {
            return [
                'status' => $status,
                'body' => [
                    'success' => false,
                    'query' => $query,
                    'error' => $this->baiduFailureMessage($status, $code, $message, $response->body()),
                ],
            ];
        }

        return [
            'status' => $status,
            'body' => [
                'success' => true,
                'query' => $query,
                'provider' => 'baidu',
                'results' => $this->parseBaiduReferences($payload, $maxResults),
            ],
        ];
    }

    /**
     * 百度搜索失败文案：网关错误码给中文提示（额度/限流/欠费），其次透出上游 code+message，
     * 最后回退通用上游原因解析（应对网关返回 HTML 或非标准 JSON 的情况）
     */
    private function baiduFailureMessage(int $status, string $code, string $message, string $body): string
    {
        $hint = self::BAIDU_ERROR_HINTS[$code] ?? '';
        if ($hint !== '') {
            return '百度搜索' . $hint;
        }
        // 百度服务错误码以 HTTP 200 返回，此时不提状态码避免误导
        $prefix = $status === 200 ? '百度搜索请求失败' : '百度搜索返回异常（HTTP ' . $status . '）';
        $reason = $this->extractUpstreamReason($body);
        if ($code !== '') {
            $reason = $message !== '' ? $code . '：' . $message : $code;
        }

        return $reason === '' ? $prefix : $prefix . '：' . $reason;
    }

    /**
     * 解析百度 references 为统一结果结构：url 为空的条目丢弃，content 缺失时回退 snippet
     *
     * @param array<string, mixed> $payload
     * @return array<int, array{title: string, url: string, content: string}>
     */
    private function parseBaiduReferences(array $payload, int $maxResults): array
    {
        $results = [];
        foreach ((array) ($payload['references'] ?? []) as $item) {
            if (count($results) >= $maxResults) {
                break;
            }
            $url = trim((string) ($item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $content = $this->cleanText((string) ($item['content'] ?? ''));
            $results[] = [
                'title' => $this->cleanText((string) ($item['title'] ?? '')),
                'url' => $url,
                'content' => $content !== '' ? $content : $this->cleanText((string) ($item['snippet'] ?? '')),
            ];
        }

        return $results;
    }
}
