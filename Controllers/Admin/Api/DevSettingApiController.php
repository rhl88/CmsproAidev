<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\DevSetting;
use App\Apps\CmsproAidev\Services\RulePackageSyncService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 开发信息配置 API 控制器
 *
 * 应用安装到新环境后，CMSPRO.md 规则内「当前开发信息」段（站点地址/账号）为
 * 打包时的开发机信息。首次使用时引导填写实际值，保存后以应用包内 Rules/CMSPRO.md
 * 文件为模板真源重写该段并更新 rules 表 content，AI 对话即时按实际环境访问站点。
 */
class DevSettingApiController extends Controller
{
    /**
     * CMSPRO.md 规则内「当前开发信息」段匹配（标题 + 三行列表，兼容 CRLF/LF 行尾）
     */
    private const DEV_SECTION_PATTERN = '/### 当前开发信息\r?\n- 开发环境访问地址：[^\r\n]*\r?\n- 开发环境后台账号：[^\r\n]*\r?\n- 开发环境前端账号：[^\r\n]*/';

    /**
     * 获取开发信息配置（对话页首次使用检测与管理页表单回显共用）
     */
    public function settings(): array
    {
        $setting = DevSetting::fetch();

        return ApiResponse::success([
            'site_url' => (string) $setting->site_url,
            'admin_account' => (string) $setting->admin_account,
            'frontend_account' => (string) $setting->frontend_account,
            'configured' => $setting->isConfigured(),
            'skipped' => (int) $setting->skipped === 1,
        ]);
    }

    /**
     * 保存开发信息：写配置表 + 以 Rules/CMSPRO.md 文件为模板真源重写
     * rules 表 CMSPRO.md 记录的「当前开发信息」段（幂等，多次保存不叠加）
     */
    public function saveSettings(Request $request): array
    {
        $validated = $request->validate([
            'site_url' => 'required|url|max:500',
            'admin_account' => 'nullable|string|max:255',
            'frontend_account' => 'nullable|string|max:255',
        ], [
            'site_url.required' => '请填写开发环境访问地址',
            'site_url.url' => '访问地址格式不正确（需以 http:// 或 https:// 开头）',
        ]);

        $siteUrl = trim($validated['site_url']);
        $adminAccount = trim((string) ($validated['admin_account'] ?? ''));
        $frontendAccount = trim((string) ($validated['frontend_account'] ?? ''));

        DevSetting::updateOrCreate(['id' => 1], [
            'site_url' => $siteUrl,
            'admin_account' => $adminAccount,
            'frontend_account' => $frontendAccount,
            'skipped' => 0,
        ]);

        // 已启用规则技能包在线同步的站点，规则来自规则包（其「当前开发信息」段为占位符），
        // 按包内各规则文件逐一回填实际环境信息。
        if (trim((string) DevSetting::fetch()->rules_package_version) !== '') {
            app(RulePackageSyncService::class)->applyDevInfoToRules();

            return ApiResponse::success([
                'configured' => true,
                'rule_updated' => true,
            ]);
        }

        $ruleUpdated = $this->syncRuleContent($siteUrl, $adminAccount, $frontendAccount);

        return ApiResponse::success([
            'configured' => true,
            'rule_updated' => $ruleUpdated,
        ]);
    }

    /**
     * 跳过首次使用引导（不再自动弹窗，保存配置时自动清除）
     */
    public function skip(): array
    {
        DevSetting::updateOrCreate(['id' => 1], ['skipped' => 1]);

        return ApiResponse::success(['skipped' => true]);
    }

    /**
     * 重写 rules 表 CMSPRO.md 记录的「当前开发信息」段
     *
     * 以应用包内 Rules/CMSPRO.md 文件为模板真源（避免对已替换内容叠加替换），
     * 文件缺失时回落以 rules 表当前 content 为源。返回是否更新成功。
     */
    private function syncRuleContent(string $siteUrl, string $adminAccount, string $frontendAccount): bool
    {
        try {
            $template = file_get_contents(__DIR__ . '/../../../Rules/CMSPRO.md');
            if ($template === false || trim($template) === '') {
                $template = (string) DB::table('app_cmspro_aidev_rules')->where('source', 'CMSPRO.md')->value('content');
            }
            if (trim($template) === '') {
                Log::warning('开发信息同步失败：CMSPRO.md 模板源为空', ['app' => 'cmspro.aidev']);
                return false;
            }

            // 空账号显示「未配置」，保持段落结构完整供 AI 阅读
            $section = '### 当前开发信息' . "\n"
                . '- 开发环境访问地址：' . $siteUrl . "\n"
                . '- 开发环境后台账号：' . ($adminAccount !== '' ? $adminAccount : '未配置') . "\n"
                . '- 开发环境前端账号：' . ($frontendAccount !== '' ? $frontendAccount : '未配置');

            $newContent = preg_replace_callback(self::DEV_SECTION_PATTERN, fn () => $section, $template, 1, $count);
            if ($count !== 1) {
                Log::warning('开发信息同步失败：未匹配到「当前开发信息」段', ['app' => 'cmspro.aidev']);
                return false;
            }

            $updated = DB::table('app_cmspro_aidev_rules')
                ->where('source', 'CMSPRO.md')
                ->update(['content' => $newContent, 'update_time' => date('Y-m-d H:i:s')]);

            return $updated > 0;
        } catch (\Throwable $e) {
            Log::error('开发信息同步规则异常：' . $e->getMessage(), ['app' => 'cmspro.aidev']);
            return false;
        }
    }
}
