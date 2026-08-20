<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\WebSearchService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * 搜索设置 API 控制器
 * 联网搜索服务的独立配置读写（与模型管理解耦）、连通性测试
 */
class SearchSettingApiController extends Controller
{
    public function __construct(
        protected WebSearchService $webSearchService
    ) {}

    /**
     * 获取搜索设置（API Key 明文返回，仅管理端可见）
     */
    public function settings(): array
    {
        $config = $this->webSearchService->getSearchConfig();

        return ApiResponse::success([
            'provider' => $config['provider'],
            'api_key' => $config['api_key'],
            'api_base' => $config['api_base'],
            'configured' => $this->webSearchService->isSearchConfigured(),
        ]);
    }

    /**
     * 保存搜索设置（api_key 加密存储，留空保持原值）
     */
    public function saveSettings(Request $request): array
    {
        $validated = $request->validate([
            'provider' => 'nullable|string|in:,tavily,searxng',
            'api_key' => 'nullable|string|max:500',
            'api_base' => 'nullable|string|max:500',
        ]);

        $provider = (string) ($validated['provider'] ?? '');
        $apiKey = trim((string) ($validated['api_key'] ?? ''));
        $apiBase = trim((string) ($validated['api_base'] ?? ''));

        if ($provider !== '') {
            // SearXNG 必填实例地址，Tavily 必填 API Key（写入前校验，禁止半配置入库）
            if ($provider === 'searxng' && $apiBase === '') {
                return ApiResponse::error(40001, 'SearXNG 必须填写实例地址');
            }
            $current = $this->webSearchService->getSearchConfig();
            if ($provider === 'tavily' && $apiKey === '' && $current['api_key'] === '') {
                return ApiResponse::error(40001, 'Tavily 必须填写 API Key');
            }
        }

        $this->webSearchService->saveSearchConfig($provider, $apiKey, $apiBase);

        return ApiResponse::success(['configured' => $this->webSearchService->isSearchConfigured()]);
    }

    /**
     * 测试搜索（验证配置连通性，返回前 3 条结果）
     */
    public function test(Request $request): array
    {
        $validated = $request->validate([
            'query' => 'required|string|max:200',
        ]);

        $result = $this->webSearchService->searchWeb($validated['query'], 3);

        if (!$result['success']) {
            return ApiResponse::error(50001, $result['error'] ?? '搜索失败');
        }

        return ApiResponse::success([
            'provider' => $result['provider'],
            'query' => $result['query'],
            'count' => count($result['results']),
            'results' => $result['results'],
        ]);
    }
}
