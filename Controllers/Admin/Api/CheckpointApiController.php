<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\CheckpointService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * 会话级检查点 API（v2.11.0）
 */
class CheckpointApiController extends Controller
{
    public function __construct(
        protected CheckpointService $checkpointService
    ) {}

    /**
     * 会话检查点列表
     */
    public function index(int $sessionId): array
    {
        return ApiResponse::success($this->checkpointService->listBySession($sessionId));
    }

    /**
     * 还原到指定 AI 消息锚点（保留锚点及之前的对话，回滚其后文件变更）
     */
    public function restore(Request $request): array
    {
        $request->validate([
            'conversation_id' => 'required|integer',
        ]);

        $result = $this->checkpointService->restoreByConversation((int) $request->input('conversation_id'));
        if (!$result['success']) {
            return ApiResponse::error(400, $result['message']);
        }

        return ApiResponse::success($result, $result['message']);
    }
}