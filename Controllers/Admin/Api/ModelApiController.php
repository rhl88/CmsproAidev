<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\ModelService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ModelApiController extends Controller
{
    public function __construct(
        protected ModelService $modelService
    ) {}

    /**
     * 模型列表（仅启用的，用于对话界面下拉）
     */
    public function index(): array
    {
        $this->ensureBuiltinModels();
        $models = $this->modelService->list();
        return ApiResponse::success($models);
    }

    /**
     * 所有模型（含禁用，用于管理页）
     */
    public function listAll(): array
    {
        $this->ensureBuiltinModels();
        $models = $this->modelService->listAll();
        return ApiResponse::success($models);
    }

    /**
     * 内置模型完整性自愈：安装迁移可能因环境因素少导入模型，
     * 列表加载时校验并自动补齐缺失的内置模型（幂等，自愈失败不影响列表返回）
     */
    protected function ensureBuiltinModels(): void
    {
        try {
            $this->modelService->ensureBuiltinModels();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('内置模型自愈失败', [
                'app' => 'cmspro.aidev',
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 新建模型配置
     */
    public function store(Request $request): array
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'provider' => 'nullable|string|in:openai,deepseek,custom',
            'api_key' => 'nullable|string|max:2000',
            'api_base' => 'nullable|string|max:500',
            'model' => 'required|string|max:100',
            'max_tokens' => 'nullable|integer|min:100',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'top_p' => 'nullable|numeric|min:0|max:1',
            'context_length' => 'nullable|integer|min:1000|max:2000000',
            'tool_rounds_limit' => 'nullable|integer|min:1|max:100',
            'rpm_limit' => 'nullable|integer|min:0|max:10000',
            'timeout_seconds' => 'nullable|integer|min:10|max:600',
            'max_retries' => 'nullable|integer|min:0|max:10',
            'supports_vision' => 'nullable|integer|in:0,1',
            'supports_tools' => 'nullable|integer|in:0,1',
            'is_default' => 'nullable|integer|in:0,1',
            'status' => 'nullable|integer|in:0,1',
        ]);

        try {
            $model = $this->modelService->create($request->all());
            return ApiResponse::success($model);
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '创建失败：' . $e->getMessage());
        }
    }

    /**
     * 更新模型配置
     */
    public function update(Request $request, $id): array
    {
        $request->validate([
            'name' => 'nullable|string|max:100',
            'provider' => 'nullable|string|in:openai,deepseek,custom',
            'api_key' => 'nullable|string|max:2000',
            'api_base' => 'nullable|string|max:500',
            'model' => 'nullable|string|max:100',
            'max_tokens' => 'nullable|integer|min:100',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'top_p' => 'nullable|numeric|min:0|max:1',
            'context_length' => 'nullable|integer|min:1000|max:2000000',
            'tool_rounds_limit' => 'nullable|integer|min:1|max:100',
            'rpm_limit' => 'nullable|integer|min:0|max:10000',
            'timeout_seconds' => 'nullable|integer|min:10|max:600',
            'max_retries' => 'nullable|integer|min:0|max:10',
            'supports_vision' => 'nullable|integer|in:0,1',
            'supports_tools' => 'nullable|integer|in:0,1',
            'is_default' => 'nullable|integer|in:0,1',
            'status' => 'nullable|integer|in:0,1',
        ]);

        // 系统内置模型仅允许切换状态（禁用/启用），其余字段禁止编辑
        $model = $this->modelService->find((int) $id);
        if ($model && $model->isBuiltin()) {
            $data = $request->all();
            if (count($data) === 1 && array_key_exists('status', $data)) {
                $result = $this->modelService->update($id, ['status' => (int) $data['status']]);
                return $result ? ApiResponse::success() : ApiResponse::error(400, '更新失败');
            }
            return ApiResponse::error(400, '系统内置模型不可编辑');
        }

        $result = $this->modelService->update($id, $request->all());
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '更新失败');
    }

    /**
     * 删除模型配置
     */
    public function destroy($id): array
    {
        // 系统内置模型禁止删除，返回明确提示
        $model = $this->modelService->find((int) $id);
        if ($model && $model->isBuiltin()) {
            return ApiResponse::error(400, '系统内置模型不可删除');
        }

        $result = $this->modelService->delete($id);
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '删除失败');
    }

    /**
     * 设为默认模型
     */
    public function setDefault($id): array
    {
        $result = $this->modelService->setDefault($id);
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '设置失败');
    }

    /**
     * 从提供商 API 拉取可用模型列表（表单"获取模型"按钮）
     */
    public function available(Request $request): array
    {
        $request->validate([
            'provider' => 'nullable|string|in:openai,deepseek,custom',
            'api_base' => 'nullable|string|max:500',
            'api_key' => 'nullable|string|max:2000',
            'model_id' => 'nullable|integer',
        ]);

        try {
            $list = $this->modelService->fetchAvailableModels($request->all());
            return ApiResponse::success($list);
        } catch (\InvalidArgumentException $e) {
            return ApiResponse::error(400, $e->getMessage());
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '获取模型列表失败：' . $e->getMessage());
        }
    }

    /**
     * 刷新内置免费模型
     *
     * 两步：① 按内置清单差异化同步（新增/更新/删除）；
     *      ② 拉取上游 /models 在线比对，把已下线的内置模型标记为失效（记录保留）。
     */
    public function syncBuiltin(): array
    {
        try {
            $stats = $this->modelService->syncBuiltinModels();
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '刷新内置模型失败：' . $e->getMessage());
        }

        return ApiResponse::success(array_merge($stats, $this->checkBuiltinValidity()));
    }

    /**
     * 上游有效性比对（降级保护：比对失败不影响清单同步结果，仅回报 checked=false）
     *
     * @return array{checked: bool, invalid: int, restored: int, failed: array}
     */
    protected function checkBuiltinValidity(): array
    {
        try {
            return $this->modelService->checkBuiltinValidity();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('内置模型上游有效性比对失败', [
                'app' => 'cmspro.aidev',
                'error' => $e->getMessage(),
            ]);
            return ['checked' => false, 'invalid' => 0, 'restored' => 0, 'failed' => []];
        }
    }
}
