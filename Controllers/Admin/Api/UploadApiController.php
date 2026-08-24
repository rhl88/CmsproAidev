<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Services\DiffService;
use App\Apps\CmsproAidev\Services\ProjectService;
use App\Http\Responses\ApiResponse;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

class UploadApiController extends Controller
{
    public function __construct(
        protected AidevService $aidevService,
        protected ProjectService $projectService,
        protected DiffService $diffService
    ) {}

    /**
     * 上传图片
     */
    public function uploadImage(Request $request): array
    {
        $request->validate([
            'image' => 'required|file|image|max:10240',
            'session_id' => 'nullable|integer',
        ]);

        $file = $request->file('image');

        // 统一走系统附件服务上传，记录上传者/IP/渠道/应用，目录按附件规范落 public/uploads/
        $result = app(AttachmentService::class)->upload($file, null, 'cmspro.aidev', [
            'channel' => 'aidev',
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        if (($result['code'] ?? 1) !== 0) {
            return $result;
        }

        $attachment = $result['data'];

        return ApiResponse::success([
            'path' => $attachment->path,
            'url' => $attachment->url,
            'name' => $attachment->name,
            'size' => $attachment->size,
        ]);
    }

    /**
     * AI 优化 prompt
     */
    public function optimizePrompt(Request $request): array
    {
        $request->validate([
            'text' => 'required|string|max:5000',
            'model_id' => 'nullable|integer',
        ]);

        if (!$this->aidevService->isConfigured()) {
            return ApiResponse::error(1001, 'AI服务未配置');
        }

        $text = $request->input('text');
        $modelId = $request->input('model_id');

        $messages = [
            ['role' => 'system', 'content' => '你是 Prompt 优化专家。优化用户输入的指令，使其更清晰、更具体、更易于 AI 理解。直接返回优化后的文本，不要添加任何解释或额外内容。'],
            ['role' => 'user', 'content' => $text],
        ];

        $response = $this->aidevService->chat($messages, $modelId ? (int) $modelId : null);

        if (!$response['success']) {
            return ApiResponse::error(1002, $response['message']);
        }

        return ApiResponse::success([
            'optimized' => trim($response['content']),
        ]);
    }

    /**
     * Diff 预览
     */
    public function diffPreview(Request $request): array
    {
        $request->validate([
            'file_path' => 'required|string|max:500',
            'new_content' => 'required|string',
        ]);

        $filePath = $request->input('file_path');
        $newContent = $request->input('new_content');

        // 安全检查：禁止路径穿越
        if (str_contains($filePath, '..')) {
            return ApiResponse::error(400, '非法文件路径');
        }

        $fullPath = base_path($filePath);
        if (!file_exists($fullPath)) {
            $oldContent = '';
        } else {
            $oldContent = file_get_contents($fullPath);
        }

        $diff = $this->diffService->structuredDiff($oldContent, $newContent);

        $stats = ['added' => 0, 'removed' => 0, 'context' => 0];
        foreach ($diff as $item) {
            $stats[$item['type']]++;
        }

        return ApiResponse::success([
            'diff' => $diff,
            'stats' => $stats,
            'file_path' => $filePath,
        ]);
    }

    /**
     * 文件模糊搜索（用于 @引用增强）
     */
    public function fileSearch(Request $request): array
    {
        $request->validate([
            'q' => 'required|string|max:100',
            'project_id' => 'nullable|integer',
        ]);

        $keyword = strtolower($request->input('q'));
        $projectId = (int) $request->input('project_id', 0);

        $rootPath = null;
        if ($projectId > 0) {
            $rootPath = $this->projectService->getAppRootPath($projectId);
        }
        if (!$rootPath) {
            $rootPath = base_path('app/Apps');
        }

        $results = [];
        $this->searchFiles($rootPath, $keyword, $results, '', 20);

        return ApiResponse::success($results);
    }

    private function searchFiles(string $dir, string $keyword, array &$results, string $relativePath, int $limit): void
    {
        if (count($results) >= $limit) {
            return;
        }

        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . '/' . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            if (is_dir($fullPath)) {
                $this->searchFiles($fullPath, $keyword, $results, $relPath, $limit);
            } else {
                if (str_contains(strtolower($item), $keyword)) {
                    $results[] = [
                        'path' => $relPath,
                        'name' => $item,
                        'is_dir' => false,
                    ];
                    if (count($results) >= $limit) {
                        return;
                    }
                }
            }
        }
    }
}
