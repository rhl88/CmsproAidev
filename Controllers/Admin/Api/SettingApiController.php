<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\AidevService;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * 设置管理 API 控制器
 * 负责 AI 服务配置的读写、加密存储
 */
class SettingApiController extends Controller
{
    public function __construct(
        protected AidevService $aidevService
    ) {}

    /**
     * 获取设置
     */
    public function settings(): array
    {
        $keys = ['ai_provider', 'ai_api_key', 'ai_api_base', 'ai_model', 'ai_max_tokens', 'ai_temperature'];
        $settings = [];

        foreach ($keys as $key) {
            $item = ConfigItem::where('code', 'app_cmspro_aidev_' . $key)->first();
            $value = $item ? $item->value : '';

            // 尝试解密 API Key
            if ($key === 'ai_api_key' && !empty($value)) {
                try {
                    $value = \Illuminate\Support\Facades\Crypt::decryptString($value);
                } catch (\Throwable $e) {
                    // 兼容未加密的旧数据
                }
            }

            $settings[$key] = $value;
        }

        return ApiResponse::success($settings);
    }

    /**
     * 保存设置
     */
    public function saveSettings(Request $request): array
    {
        $request->validate([
            'ai_provider' => 'nullable|string|max:20',
            'ai_api_key' => 'nullable|string|max:500',
            'ai_api_base' => 'nullable|string|max:500',
            'ai_model' => 'nullable|string|max:100',
            'ai_max_tokens' => 'nullable|integer|min:100',
            'ai_temperature' => 'nullable|numeric|min:0|max:1',
        ]);

        $data = $request->only(['ai_provider', 'ai_api_key', 'ai_api_base', 'ai_model', 'ai_max_tokens', 'ai_temperature']);

        foreach ($data as $key => $value) {
            // API Key 加密存储
            if ($key === 'ai_api_key' && !empty($value)) {
                $value = \Illuminate\Support\Facades\Crypt::encryptString($value);
            }
            // api_key 为空字符串时不更新
            if ($key === 'ai_api_key' && $value === '') {
                continue;
            }

            ConfigItem::updateOrCreate(
                ['code' => 'app_cmspro_aidev_' . $key],
                ['value' => (string) $value]
            );
        }

        // 刷新服务配置缓存
        $this->aidevService->refreshConfig();

        return ApiResponse::success();
    }
}
