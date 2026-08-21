<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Session;
use App\Apps\CmsproAidev\Services\SessionService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SessionApiController extends Controller
{
    public function __construct(
        protected SessionService $sessionService
    ) {}

    /**
     * 会话列表（使用 withSum 聚合，避免 N+1 查询）
     */
    public function index(Request $request): array
    {
        $projectId = (int) $request->query('project_id', 0);
        if ($projectId <= 0) {
            return ApiResponse::error(400, 'project_id 参数必填');
        }

        $sessions = Session::where('project_id', $projectId)
            ->withSum('conversations as total_tokens', 'tokens_used')
            ->orderBy('create_time', 'desc')
            ->get(['id', 'project_id', 'title', 'parent_id', 'model_id', 'agent_id', 'status', 'create_time'])
            ->toArray();

        // total_tokens 可能为 null（无对话时），统一转为 int
        foreach ($sessions as &$session) {
            $session['total_tokens'] = (int) ($session['total_tokens'] ?? 0);
        }

        return ApiResponse::success($sessions);
    }

    /**
     * 新建会话
     */
    public function store(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer',
            'title' => 'nullable|string|max:200',
            'model_id' => 'nullable|integer',
            'agent_id' => 'nullable|integer',
        ]);

        $session = $this->sessionService->create(
            (int) $request->input('project_id'),
            $request->input('title', '新会话'),
            $request->input('model_id') ? (int) $request->input('model_id') : null,
            $request->filled('agent_id') ? (int) $request->input('agent_id') : null
        );

        return ApiResponse::success($session);
    }

    /**
     * 更新会话
     */
    public function update(Request $request, $id): array
    {
        $request->validate([
            'title' => 'nullable|string|max:200',
            'model_id' => 'nullable|integer',
            'agent_id' => 'nullable|integer',
            'status' => 'nullable|integer|in:0,1',
        ]);

        $result = $this->sessionService->update($id, $request->only(['title', 'model_id', 'agent_id', 'status']));
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '更新失败');
    }

    /**
     * 删除会话
     */
    public function destroy($id): array
    {
        $result = $this->sessionService->delete($id);
        if ($result) {
            return ApiResponse::success();
        }
        return ApiResponse::error(400, '删除失败');
    }

    /**
     * Fork 会话
     */
    public function fork(Request $request, $id): array
    {
        $request->validate([
            'from_message_id' => 'required|integer',
        ]);

        $newSession = $this->sessionService->fork($id, (int) $request->input('from_message_id'));
        if ($newSession) {
            return ApiResponse::success($newSession);
        }
        return ApiResponse::error(400, 'Fork 失败');
    }

    /**
     * 获取会话的对话列表
     */
    public function conversations($id): array
    {
        $session = $this->sessionService->find($id);
        if (!$session) {
            return ApiResponse::error(400, '会话不存在');
        }

        $conversations = Conversation::where('session_id', $id)
            ->orderBy('id', 'asc')
            ->get(['id', 'role', 'model', 'content', 'thinking_content', 'generated_files', 'input_images', 'plan', 'tokens_used', 'create_time']);

        return ApiResponse::success($conversations);
    }

    /**
     * 搜索会话内消息
     */
    public function search(Request $request, $id): array
    {
        $request->validate([
            'keyword' => 'required|string|max:200',
        ]);

        $results = $this->sessionService->search($id, $request->input('keyword'));
        return ApiResponse::success($results);
    }

    /**
     * 导出会话为 Markdown 文件
     */
    public function export($id)
    {
        $session = $this->sessionService->find($id);
        if (!$session) {
            return ApiResponse::error(400, '会话不存在');
        }

        $conversations = Conversation::where('session_id', $id)
            ->orderBy('id', 'asc')
            ->get(['role', 'content', 'thinking_content', 'model', 'tokens_used', 'create_time']);

        $md = $this->buildSessionMd($session->title ?? ('会话 #' . $id), $conversations);

        $filename = 'session_' . preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}]/u', '_', $session->title ?? 'export') . '_' . date('Ymd_His') . '.md';
        $filename = preg_replace('/\s+/', '_', $filename);

        return response($md, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * 生成会话 Markdown 内容
     */
    private function buildSessionMd(string $title, $conversations): string
    {
        $md = "# {$title} - 对话记录\n\n";
        $md .= "> 导出时间：" . date('Y-m-d H:i:s') . "\n\n---\n\n";

        foreach ($conversations as $item) {
            $role = $item['role'] === 'user' ? '## 用户' : '## AI助手';
            $md .= $role . "\n\n";

            // 思考过程折叠
            if (!empty($item['thinking_content'])) {
                $md .= "<details>\n<summary>思考过程</summary>\n\n" . $item['thinking_content'] . "\n\n</details>\n\n";
            }

            $md .= $item['content'] . "\n\n";

            // 元信息
            $meta = [];
            if (!empty($item['model'])) {
                $meta[] = '模型：' . $item['model'];
            }
            if (!empty($item['tokens_used'])) {
                $meta[] = '消耗：' . $item['tokens_used'] . ' tokens';
            }
            if (!empty($meta)) {
                $md .= '> ' . implode(' | ', $meta) . "\n\n";
            }

            $md .= "---\n\n";
        }

        return $md;
    }
}
