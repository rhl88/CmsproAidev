<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\DevSetting;
use App\Apps\CmsproAidev\Services\RulePackageSyncService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * 规则技能包在线同步 API 控制器。
 *
 * 规则技能包（docs/规则技能包/）由版本服务（Versionsvr）统一发布，本控制器提供
 * 「检查更新」与「同步」两个端点，使规则与技能的更新无需重新发布开发助手应用。
 */
class RulePackageApiController extends Controller
{
    public function __construct(protected RulePackageSyncService $service)
    {
    }

    /**
     * 检查规则技能包更新。
     */
    public function check(): array
    {
        return ApiResponse::success($this->service->checkUpdate());
    }

    /**
     * 同步最新规则技能包（清空全部内置项后全量写入，同步前自动备份）。
     */
    public function sync(Request $request): array
    {
        $version = $request->input('version');

        try {
            $result = $this->service->sync(is_string($version) ? $version : null);

            return ApiResponse::success($result, '规则技能包同步完成');
        } catch (Throwable $e) {
            return ApiResponse::error(50030, '规则技能包同步失败：'.$e->getMessage());
        }
    }

    /**
     * 当前同步状态（本地已同步版本与时间）。
     */
    public function status(): array
    {
        $setting = DevSetting::fetch();

        return ApiResponse::success([
            'local_version' => (string) $setting->rules_package_version,
            'synced_at' => $setting->rules_package_synced_at?->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 从应用包源文件恢复内置规则与技能（备份目录损坏时的第二安全网）。
     *
     * 仅补建缺失项，已存在的同名/同来源记录不覆盖。
     */
    public function restore(Request $request): array
    {
        try {
            $stats = $this->service->restoreFromAppPackage((bool) $request->input('include_skills', true));

            return ApiResponse::success($stats, sprintf(
                '已从应用包恢复：规则 %d 条、技能 %d 个（已存在的未覆盖）',
                $stats['rules'],
                $stats['skills']
            ));
        } catch (Throwable $e) {
            return ApiResponse::error(50031, '从应用包恢复失败：'.$e->getMessage());
        }
    }
}