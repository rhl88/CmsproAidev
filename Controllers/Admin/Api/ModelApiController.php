<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\ModelConfig;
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
        $models = $this->modelService->list();
        return ApiResponse::success($models);
    }

    /**
     * 所有模型（含禁用，用于管理页）
     */
    public function listAll(): array
    {
        $models = $this->modelService->listAll();
        return ApiResponse::success($models);
    }

    /**
     * 新建模型配置（仅本应用自建；AI基座模型通过同步接口导入）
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
     *
     * AI基座来源的记录只允许切换启用状态；连接参数由基座统一管理。
     */
    public function update(Request $request, $id): array
    {
        $request->validate([
            'name' => 'nullable|string|max:100',
            'provider' => 'nullable|string|in:openai,deepseek,custom,aibase',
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

        $model = $this->modelService->find((int) $id);
        if ($model && $model->isFromBase()) {
            $data = $request->all();
            if (count($data) === 1 && array_key_exists('status', $data)) {
                $result = $this->modelService->update($id, ['status' => (int) $data['status']]);
                return $result ? ApiResponse::success() : ApiResponse::error(400, '更新失败');
            }
            return ApiResponse::error(400, 'AI基座模型由基座统一管理，仅可启用/禁用');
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
     * AI 基座状态与可用语言模型清单
     *
     * 管理页顶部状态条与「从基座导入」弹层使用。基座不可用时返回其原因
     * （未安装 / 未启用 / 未配置供应商或模型），不抛异常。
     */
    public function baseCatalog(): array
    {
        return ApiResponse::success($this->modelService->baseCatalog());
    }

    /**
     * 同步 AI 基座模型清单
     */
    public function syncBase(): array
    {
        try {
            $stats = $this->modelService->syncBaseModels();
        } catch (\RuntimeException $e) {
            return ApiResponse::error(400, $e->getMessage());
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '同步 AI 基座模型失败：' . $e->getMessage());
        }

        return ApiResponse::success($stats);
    }
}
