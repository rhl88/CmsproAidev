<?php

namespace App\Apps\CmsproAidev\Controllers\Admin\Api;

use App\Apps\CmsproAidev\Services\CodeIndexService;
use App\Apps\CmsproAidev\Services\FileChangeService;
use App\Apps\CmsproAidev\Services\ProjectService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * 文件管理 API 控制器
 * 负责项目文件树的读取、保存、安全路径校验、文件变更撤销/保存
 */
class FileApiController extends Controller
{
    public function __construct(
        protected ProjectService $projectService,
        protected FileChangeService $fileChangeService,
        protected CodeIndexService $codeIndexService
    ) {}

    /**
     * 全量重建项目代码符号索引（v2.11.0）
     * 项目结构调整或索引缺失时手动触发；日常写入由工具钩子自动增量同步
     */
    public function rebuildCodeIndex(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
        ]);

        $result = $this->codeIndexService->rebuildProject((int) $request->input('project_id'));

        if (!$result['success']) {
            return ApiResponse::error(400, $result['message']);
        }

        return ApiResponse::success($result);
    }

    /**
     * 查询文件变更清单（历史消息回填撤销/保存状态用）
     * 支持两种参数：
     * - conversation_id：查单条消息，返回变更数组
     * - conversation_ids：逗号分隔多条消息，返回按 conversation_id 分组的对象
     */
    public function fileChangeList(Request $request): array
    {
        $request->validate([
            'conversation_id' => 'nullable|integer|exists:app_cmspro_aidev_conversations,id',
            'conversation_ids' => 'nullable|string|max:5000',
        ]);

        // 批量模式：按消息 ID 分组返回
        $idsParam = (string) $request->input('conversation_ids', '');
        if ($idsParam !== '') {
            $ids = array_filter(array_map('intval', explode(',', $idsParam)));
            return ApiResponse::success(
                $this->fileChangeService->getByConversationIds($ids)
            );
        }

        $conversationId = (int) $request->input('conversation_id', 0);
        if ($conversationId <= 0) {
            return ApiResponse::error(400, '请提供 conversation_id 或 conversation_ids 参数');
        }

        return ApiResponse::success(
            $this->fileChangeService->getByConversation($conversationId)
        );
    }

    /**
     * 撤销单条文件变更（恢复操作前状态）
     */
    public function undoFileChange(Request $request, int $id): array
    {
        $result = $this->fileChangeService->undo($id);

        return $result['success']
            ? ApiResponse::success($result['change'])
            : ApiResponse::error(400, $result['message']);
    }

    /**
     * 重做已撤销的文件变更
     */
    public function redoFileChange(Request $request, int $id): array
    {
        $result = $this->fileChangeService->redo($id);

        return $result['success']
            ? ApiResponse::success($result['change'])
            : ApiResponse::error(400, $result['message']);
    }

    /**
     * 保存（确认）单条文件变更
     */
    public function acceptFileChange(Request $request, int $id): array
    {
        $result = $this->fileChangeService->accept($id);

        return $result['success']
            ? ApiResponse::success($result['change'])
            : ApiResponse::error(400, $result['message']);
    }

    /**
     * 批量保存某条消息下所有待处理的变更
     */
    public function acceptAllFileChanges(Request $request): array
    {
        $request->validate([
            'conversation_id' => 'required|integer|exists:app_cmspro_aidev_conversations,id',
        ]);

        $result = $this->fileChangeService->acceptAll((int) $request->input('conversation_id'));

        return ApiResponse::success(['count' => $result['count'], 'message' => $result['message']]);
    }

    /**
     * 获取单条文件变更的行级 diff（操作前快照 vs 当前文件）
     */
    public function getDiff(Request $request, int $id): array
    {
        $result = $this->fileChangeService->getDiff($id);

        return $result['success']
            ? ApiResponse::success($result)
            : ApiResponse::error(400, $result['message'] ?? '无法生成 diff');
    }

    /**
     * 获取项目应用的文件树
     */
    public function fileTree(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
        ]);

        $projectId = $request->input('project_id');
        $rootPath = $this->projectService->getAppRootPath($projectId);

        if (!$rootPath) {
            return ApiResponse::error(400, '项目应用目录不存在');
        }

        $tree = $this->scanDirectory($rootPath, '');

        // 追加 app/Apps 应用目录节点：以项目根相对路径为基准（app/Apps/...），
        // 供前端在文件树内手风琴展开浏览全部应用，并通过「引用到对话」注入 @app/Apps/... 路径
        // （该相对项目根的路径由 AI 侧 file_read 的项目根回退机制定位，无需依赖当前应用根）。
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot) {
            $children = $this->scanDirectory($appsRoot, 'app/Apps');
            // 对直接子目录（各应用文件夹）读取 manifest.json 的应用中文名，
            // 供前端在文件夹节点右侧显示灰色应用名称。
            foreach ($children as &$child) {
                if ($child['type'] === 'directory') {
                    $manifestPath = $appsRoot . '/' . $child['name'] . '/manifest.json';
                    if (is_file($manifestPath)) {
                        $manifest = json_decode((string) file_get_contents($manifestPath), true);
                        if (is_array($manifest) && !empty($manifest['name'])) {
                            $child['label'] = (string) $manifest['name'];
                        }
                    }
                }
            }
            unset($child);

            $tree[] = [
                'type' => 'directory',
                'name' => 'app/Apps',
                'path' => 'app/Apps',
                'children' => $children,
            ];
        }

        return ApiResponse::success($tree);
    }

    /**
     * 读取项目应用中的文件内容
     */
    public function fileRead(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
            'path' => 'required|string|max:500',
        ]);

        $projectId = $request->input('project_id');
        $relativePath = $request->input('path');
        $fullPath = $this->resolveSecurePath($projectId, $relativePath);

        if ($fullPath === null) {
            return ApiResponse::error(400, '非法文件路径');
        }

        if (!file_exists($fullPath) || !is_file($fullPath)) {
            return ApiResponse::error(400, '文件不存在');
        }

        $content = file_get_contents($fullPath);

        return ApiResponse::success([
            'path' => $relativePath,
            'content' => $content,
            'size' => filesize($fullPath),
        ]);
    }

    /**
     * 读取文件二进制内容（文件树双击预览图片/音视频）
     * 返回原生二进制响应（正确 Content-Type），供 <img>/<video>/<audio> 直接引用
     */
    public function fileContent(Request $request)
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
            'path' => 'required|string|max:500',
        ]);

        $projectId = (int) $request->input('project_id');
        $relativePath = $request->input('path');
        $fullPath = $this->resolveSecurePath($projectId, $relativePath);

        if ($fullPath === null) {
            return ApiResponse::error(400, '非法文件路径');
        }

        if (!is_file($fullPath)) {
            return ApiResponse::error(400, '文件不存在');
        }

        // 预览体积上限：避免超大媒体文件一次性读入内存（默认 50MB）
        if (filesize($fullPath) > self::MAX_PREVIEW_BYTES) {
            return ApiResponse::error(400, '文件过大，无法预览（超过 50MB）');
        }

        $content = file_get_contents($fullPath);

        return response($content, 200, [
            'Content-Type' => $this->guessMimeType($fullPath),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * 预览文件体积上限（50MB）
     */
    private const MAX_PREVIEW_BYTES = 50 * 1024 * 1024;

    /**
     * 根据文件扩展名推断 MIME 类型（图片/音视频预览用）
     */
    private function guessMimeType(string $filePath): string
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $map = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'bmp' => 'image/bmp',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'm4v' => 'video/x-m4v',
            'avi' => 'video/x-msvideo',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'flac' => 'audio/flac',
            'aac' => 'audio/aac',
            'm4a' => 'audio/mp4',
            'ogg' => 'audio/ogg',
            'oga' => 'audio/ogg',
        ];

        return $map[$ext] ?? 'application/octet-stream';
    }

    /**
     * 保存项目应用中的文件
     */
    public function fileSave(Request $request): array
    {
        $request->validate([
            'project_id' => 'required|integer|exists:app_cmspro_aidev_projects,id',
            'path' => 'required|string|max:500',
            'content' => 'required|string',
        ]);

        $projectId = $request->input('project_id');
        $relativePath = $request->input('path');
        $content = $request->input('content');
        $fullPath = $this->resolveSecurePath($projectId, $relativePath);

        if ($fullPath === null) {
            return ApiResponse::error(400, '非法文件路径');
        }

        // 备份已有文件
        if (file_exists($fullPath)) {
            $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            $backupPath = $backupDir . '/' . str_replace(['/', '\\'], '_', $relativePath);
            copy($fullPath, $backupPath);
        }

        // 确保目录存在
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($fullPath, $content);

        return ApiResponse::success([
            'path' => $relativePath,
            'message' => '保存成功',
        ]);
    }

    /**
     * 安全校验：解析并验证文件路径在允许范围内
     */
    private function resolveSecurePath(int $projectId, string $relativePath): ?string
    {
        // 禁止路径穿越
        if (str_contains($relativePath, '..') || str_starts_with($relativePath, '/')) {
            return null;
        }

        $rootPath = $this->projectService->getAppRootPath($projectId);
        if (!$rootPath) {
            return null;
        }

        $fullPath = $rootPath . '/' . $relativePath;
        $appsRoot = realpath(base_path('app/Apps'));

        // 文件已存在：验证 realpath 在允许范围内
        if (file_exists($fullPath)) {
            $realPath = realpath($fullPath);
            if (!$realPath || !str_starts_with($realPath, $appsRoot)) {
                return null;
            }
            return $realPath;
        }

        // 文件不存在：验证目录在允许范围内
        $dir = dirname($fullPath);
        if (is_dir($dir)) {
            $realDir = realpath($dir);
            if (!$realDir || !str_starts_with($realDir, $appsRoot)) {
                return null;
            }
        } else {
            // 目录也不存在：字符串前缀校验
            $normalizedDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $dir);
            $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot);
            if (!str_starts_with($normalizedDir, $normalizedApps)) {
                return null;
            }
        }

        return $fullPath;
    }

    /**
     * 递归扫描目录，构建文件树
     */
    private function scanDirectory(string $dirPath, string $relativePath): array
    {
        $excludeDirs = ['.git', 'node_modules', '__pycache__', '.idea', '.vscode'];
        $excludeFiles = ['.gitkeep', '.DS_Store', 'Thumbs.db'];
        $result = [];

        $items = scandir($dirPath);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            // 过滤含非法 UTF-8 字节的文件/目录名：
            // scandir() 在 Linux 下返回文件名原始字节，若含非法 UTF-8 字节（如 GBK 编码中文名、
            // 乱码二进制），放入 JSON 响应时 json_encode 将抛 "Malformed UTF-8 characters"，
            // 导致文件树整个接口 500。此类异常名无法可靠映射为真实路径，直接跳过展示。
            if (mb_check_encoding($item, 'UTF-8') === false) {
                continue;
            }

            $fullPath = $dirPath . '/' . $item;
            $itemRelativePath = ($relativePath !== '' ? $relativePath . '/' : '') . $item;

            if (is_dir($fullPath)) {
                if (in_array($item, $excludeDirs)) {
                    continue;
                }
                $children = $this->scanDirectory($fullPath, $itemRelativePath);
                $result[] = [
                    'type' => 'directory',
                    'name' => $item,
                    'path' => $itemRelativePath,
                    'children' => $children,
                ];
            } else {
                if (in_array($item, $excludeFiles)) {
                    continue;
                }
                $result[] = [
                    'type' => 'file',
                    'name' => $item,
                    'path' => $itemRelativePath,
                    'size' => filesize($fullPath),
                ];
            }
        }

        // 排序：目录在前，文件在后；同类型按名称排序
        usort($result, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'directory' ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });

        return $result;
    }
}
