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
     * 获取搜索设置（API Key 明文返回，仅管理端可见；多Key含使用次数）
     */
    public function settings(): array
    {
        $config = $this->webSearchService->getSearchConfig();

        return ApiResponse::success([
            'provider' => $config['provider'],
            'api_key' => $config['api_key'],
            'api_base' => $config['api_base'],
            'is_multi_key' => $config['is_multi_key'],
            'multi_keys' => $config['multi_keys'],
            'configured' => $this->webSearchService->isSearchConfigured(),
        ]);
    }

    /**
     * 保存搜索设置（api_key 加密存储，留空保持原值；多Key列表整体加密，
     * 按 key 匹配保留原有 used_count，避免编辑回显后保存丢失使用次数）
     */
    public function saveSettings(Request $request): array
    {
        // 前端表单以 JSON 字符串提交 multi_keys，验证前解码合并
        if (is_string($request->input('multi_keys'))) {
            $decoded = json_decode($request->input('multi_keys'), true);
            $request->merge(['multi_keys' => is_array($decoded) ? $decoded : []]);
        }

        $validated = $request->validate([
            'provider' => 'nullable|string|in:,tavily,searxng',
            'api_key' => 'nullable|string|max:500',
            'api_base' => 'nullable|string|max:500',
            'is_multi_key' => 'nullable|boolean',
            'multi_keys' => 'nullable|array|max:50',
            'multi_keys.*.key' => 'required_with:multi_keys|string|max:500',
            'multi_keys.*.remark' => 'nullable|string|max:100',
            'multi_keys.*.max_uses' => 'nullable|integer|min:0|max:1000000',
        ]);

        $provider = (string) ($validated['provider'] ?? '');
        $apiKey = trim((string) ($validated['api_key'] ?? ''));
        $apiBase = trim((string) ($validated['api_base'] ?? ''));
        $isMultiKey = !empty($validated['is_multi_key']);

        // 规范化多Key列表：去空行、去重，合并保留原使用次数
        $current = $this->webSearchService->getSearchConfig();
        $currentUsage = [];
        foreach ($current['multi_keys'] as $item) {
            $currentUsage[$item['key']] = (int) $item['used_count'];
        }
        $multiKeys = [];
        $seenKeys = [];
        foreach ((array) ($validated['multi_keys'] ?? []) as $item) {
            $key = trim((string) ($item['key'] ?? ''));
            if ($key === '' || isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $multiKeys[] = [
                'key' => $key,
                'remark' => trim((string) ($item['remark'] ?? '')),
                'max_uses' => max(0, (int) ($item['max_uses'] ?? 0)),
                'used_count' => $currentUsage[$key] ?? 0,
            ];
        }

        if ($provider !== '') {
            // SearXNG 必填实例地址（SearXNG 无多Key概念）
            if ($provider === 'searxng' && $apiBase === '') {
                return ApiResponse::error(40001, 'SearXNG 必须填写实例地址');
            }
            if ($provider === 'tavily') {
                if ($isMultiKey && $multiKeys === []) {
                    return ApiResponse::error(40001, '多Key模式至少需要填写一个有效密钥');
                }
                if (!$isMultiKey && $apiKey === '' && $current['api_key'] === '') {
                    return ApiResponse::error(40001, 'Tavily 必须填写 API Key');
                }
            }
        }

        $this->webSearchService->saveSearchConfig($provider, $apiKey, $apiBase, $isMultiKey, $multiKeys);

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
