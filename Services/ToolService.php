<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ToolSetting;
use App\Apps\CmsproAidev\Models\McpServer;
use App\Apps\CmsproAidev\Services\Mcp\McpClientService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Apps\CmsproAidev\Services\Tools\CodeSearchTool;
use App\Apps\CmsproAidev\Services\Tools\CommandTools;
use App\Apps\CmsproAidev\Services\Tools\EditMatcher;
use App\Apps\CmsproAidev\Services\Tools\FileTools;
use App\Apps\CmsproAidev\Services\Tools\ToolDefinitionProvider;
use App\Apps\CmsproAidev\Services\Tools\WebTools;
use App\Apps\CmsproAidev\Support\ToolPathResolver;

/**
 * AI 工具服务 - Agent 开发通用标准工具体系（门面，优化点 6 拆分后）
 *
 * 职责收敛为：工具定义聚合与禁用过滤（ToolDefinitionProvider）、
 * 工具分发（executeTool，各执行器见 Services/Tools/）、
 * 工具审批/禁用设置（ToolSetting）、以及未拆出的域
 * （Task 子代理 / ask_user / todo_write / db_query / generate_image）。
 * 路径安全见 Support/ToolPathResolver，白名单命令见 Services/Tools/CommandTools。
 *
 * 统一工具调用规范：
 * 1. 工具定义遵循 OpenAI function calling 协议（type=function + name/description/parameters）；
 * 2. 所有工具入参为对象（object）类型，必填参数通过 required 声明；
 * 3. 所有工具返回统一结构：成功 ['success' => true, ...数据体]，失败 ['success' => false, 'error' => string]；
 * 4. 文件类工具仅允许操作 app/Apps/ 目录（file_read/code_search 可读项目根），路径穿越一律拒绝；
 * 5. 执行类工具（沙盒/命令/HTTP/SQL）均带超时与白名单/只读约束，禁止破坏性操作。
 */
class ToolService
{
    private ToolPathResolver $paths;
    private EditMatcher $matcher;
    private FileTools $files;
    private CodeSearchTool $codeSearch;
    private CommandTools $commands;
    private WebTools $web;
    private ToolDefinitionProvider $definitions;
    private GitService $git;

    /**
     * 构造参数全部可选：缺省时从容器解析，保持 new ToolService() 零参兼容；
     * 显式传入时供测试替换替身（协作类均为纯逻辑，替换无副作用）
     */
    public function __construct(
        ?ToolPathResolver $paths = null,
        ?EditMatcher $matcher = null,
        ?FileTools $files = null,
        ?CodeSearchTool $codeSearch = null,
        ?CommandTools $commands = null,
        ?WebTools $web = null,
        ?ToolDefinitionProvider $definitions = null,
        ?GitService $git = null
    ) {
        $this->paths = $paths ?? app(ToolPathResolver::class);
        $this->matcher = $matcher ?? app(EditMatcher::class);
        $this->files = $files ?? app(FileTools::class);
        $this->codeSearch = $codeSearch ?? app(CodeSearchTool::class);
        $this->commands = $commands ?? app(CommandTools::class);
        $this->web = $web ?? app(WebTools::class);
        $this->definitions = $definitions ?? app(ToolDefinitionProvider::class);
        $this->git = $git ?? app(GitService::class);
    }

    /**
     * 数据库查询单次返回最大行数
     */
    public const DB_MAX_ROWS = 100;

    /**
     * 审批模式常量：confirm=需人工审批
     */
    public const APPROVAL_MODE_CONFIRM = 'confirm';

    /**
     * 会话级命令批准模式（对话框下方切换，默认手动）：
     * - manual：按工具设置逐个判定是否需人工审批（默认，安全）
     * - auto：本会话所有工具跳过审批直接执行（信任模式，适合全自动跑任务）
     */
    public const SESSION_APPROVAL_MANUAL = 'manual';

    public const SESSION_APPROVAL_AUTO = 'auto';

    /**
     * 当前会话的命令批准模式（由对话请求携带，实例生命周期内生效）
     */
    private string $sessionApprovalMode = self::SESSION_APPROVAL_MANUAL;

    /**
     * 当前正在执行的工具调用 ID（用于取消检测）
     */
    private ?string $currentCallId = null;

    /**
     * 长任务进度回调（SSE keep-alive 维持连接）
     */
    private $onProgress = null;

    /**
     * 当前会话 ID（由控制器在流式对话时注入，供子代理记录使用）
     */
    private ?int $sessionId = null;

    /**
     * 禁用工具名列表缓存（实例生命周期内复用）
     * 对话请求内工具启停状态不变，缓存避免 getToolDefinitions 与每次 executeTool 重复查询
     *
     * @var array<string>|null
     */
    private ?array $disabledToolNamesCache = null;

    /**
     * 工具审批设置缓存（按工具名，含 null 表示无记录）
     *
     * @var array<string, \App\Apps\CmsproAidev\Models\ToolSetting|null>
     */
    private array $toolSettingCache = [];

    /**
     * 设置会话级命令批准模式（manual=手动批准 / auto=自动通过）
     */
    public function setSessionApprovalMode(string $mode): void
    {
        $this->sessionApprovalMode = $mode === self::SESSION_APPROVAL_AUTO
            ? self::SESSION_APPROVAL_AUTO
            : self::SESSION_APPROVAL_MANUAL;
    }

    /**
     * 当前会话级命令批准模式
     */
    public function getSessionApprovalMode(): string
    {
        return $this->sessionApprovalMode;
    }

    /**
     * 判断工具是否需要人工审批后才执行
     * 会话批准模式为 auto 时全部直接执行；否则按工具设置判定：
     * 工具已启用且审批模式为 confirm 时需审批；无记录/未启用/auto 模式均直接执行
     * （run_command 的 confirm 安全默认由安装种子保证）
     */
    public function needsApproval(string $toolName): bool
    {
        // 会话级自动通过：信任模式下跳过全部审批（含 MCP 工具与 run_command）
        if ($this->sessionApprovalMode === self::SESSION_APPROVAL_AUTO) {
            return false;
        }

        if (!array_key_exists($toolName, $this->toolSettingCache)) {
            try {
                $this->toolSettingCache[$toolName] = ToolSetting::where('tool_name', $toolName)->first();
            } catch (\Throwable $e) {
                // 表不存在等异常场景按无需审批处理，保证对话链路不中断
                return false;
            }
        }
        $setting = $this->toolSettingCache[$toolName];
        return $setting !== null
            && (int) $setting->enabled === 1
            && $setting->approval_mode === self::APPROVAL_MODE_CONFIRM;
    }

    /**
     * 获取禁用工具名列表（实例级缓存）
     * 表不存在时视为无禁用（新装场景）且不缓存，以便表建立后即恢复正常
     *
     * @return string[]
     */
    private function getDisabledToolNames(): array
    {
        if ($this->disabledToolNamesCache !== null) {
            return $this->disabledToolNamesCache;
        }
        try {
            $this->disabledToolNamesCache = ToolSetting::where('enabled', 0)
                ->pluck('tool_name')
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
        return $this->disabledToolNamesCache;
    }

    /**
     * 执行工具调用
     *
     * @param string $callId 当前工具调用 ID（用于取消检测）
     * @param callable|null $onProgress 长任务进度回调（每 15 秒调用一次，用于 SSE keep-alive 维持连接）
     */
    public function executeTool(string $toolName, array $arguments, int $projectId, ?string $callId = null, ?callable $onProgress = null): array
    {
        $this->currentCallId = $callId;
        $this->onProgress = $onProgress;
        // 防御性拦截：被禁用的工具即使被调用也拒绝执行（与 getToolDefinitions 过滤保持一致）
        if (in_array($toolName, $this->getDisabledToolNames(), true)) {
            return ['success' => false, 'error' => "工具 {$toolName} 已被禁用"];
        }
        try {
            // MCP 命名空间工具：mcp__{server}__{tool} → 交由 McpClientService 调用
            // 单独前置分支，与内置工具的 match 分发解耦（MCP 工具集为运行时动态发现）
            $mcpTarget = McpServer::parseToolName($toolName);
            if ($mcpTarget !== null) {
                return $this->executeMcpTool($mcpTarget['server'], $mcpTarget['tool'], $arguments);
            }

            $projectFreeTools = ['run_command', 'php_sandbox', 'http_request', 'db_query', 'ask_user', 'generate_image', 'fetch_page'];
            $readonlyTools = ['file_read', 'file_search', 'code_search', 'list_directory', 'parse_file', 'get_diagnostics'];

            if (!in_array($toolName, $projectFreeTools, true)) {
                // 默认根：选中项目且应用目录存在 → 项目目录（相对路径优先按项目解析）
                // 回退根：只读工具 → 项目根 base_path()（可读 docs/、框架代码）；写工具 → app/Apps/
                $projectPath = $this->paths->resolveProjectPath($projectId);
                if ($projectPath) {
                    $rootPath = $projectPath;
                } elseif (in_array($toolName, $readonlyTools, true)) {
                    $rootPath = base_path();
                } else {
                    $rootPath = base_path('app/Apps');
                }
            } else {
                $rootPath = base_path();
            }

            $result = match ($toolName) {
                'file_search' => $this->files->executeFileSearch($rootPath, $arguments),
                'file_read' => $this->files->executeFileRead($rootPath, $arguments),
                'file_write' => $this->files->executeFileWrite($rootPath, $arguments),
                'edit_file' => $this->files->executeEditFile($rootPath, $arguments),
                'file_delete' => $this->files->executeFileDelete($rootPath, $arguments),
                'code_search' => $this->codeSearch->executeCodeSearch($rootPath, $arguments, $projectId),
                'list_directory' => $this->files->executeListDirectory($rootPath, $arguments),
                'parse_file' => $this->files->executeParseFile($rootPath, $arguments),
                'get_diagnostics' => $this->files->executeGetDiagnostics($rootPath, $arguments),
                'php_sandbox' => $this->commands->executePhpSandbox($arguments, $this->currentCallId, $this->onProgress),
                'run_command' => $this->commands->executeRunCommand($arguments, $this->currentCallId, $this->onProgress),
                'http_request' => $this->web->executeHttpRequest($arguments),
                'db_query' => $this->executeDbQuery($arguments),
                'generate_image' => $this->executeGenerateImage($this->paths->resolveProjectPath($projectId) ?: base_path(), $arguments),
                'fetch_page' => $this->web->executeFetchPage($arguments),
                'todo_write' => $this->executeTodoWrite($arguments),
                'ask_user' => $this->executeAskUser($arguments),
                'git_commit' => $this->executeGitCommit($arguments, $projectId),
                'Task' => $this->executeTaskSubAgent($arguments, $projectId),
                default => ['success' => false, 'error' => "未知工具：{$toolName}"],
            };

            // 写入钩子：文件写/编/删成功后同步代码符号索引（失败不影响工具结果）
            $this->syncCodeIndexAfterWrite($toolName, $result, $projectId);

            return $result;
        } catch (\Throwable $e) {
            Log::error('工具执行失败', ['tool' => $toolName, 'error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * 受控提交（git_commit）：调用 GitService 完成逐文件暂存与规范提交
     * GitService 返回 message 风格，此处统一转换为工具规范的 error 字段
     */
    private function executeGitCommit(array $arguments, int $projectId): array
    {
        $paths = $arguments['paths'] ?? null;
        $message = trim((string) ($arguments['message'] ?? ''));

        if (!is_array($paths) || $paths === []) {
            return ['success' => false, 'error' => 'paths 不能为空：须列出本次改动涉及的具体文件相对路径（禁止全量提交）'];
        }
        if ($message === '') {
            return ['success' => false, 'error' => 'message 不能为空：须为 type(scope): subject 中文格式（如 feat(demo): 新增项目标签筛选功能）'];
        }

        $result = $this->git->commit($projectId, $paths, $message);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['message'] ?? '提交失败'];
        }

        return $result;
    }

    /**
     * 设置当前会话 ID
     */
    public function setSessionId(?int $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    /**
     * 获取当前会话 ID
     */
    private function currentSessionId(): ?int
    {
        return $this->sessionId;
    }

    /**
     * 执行 Task 子代理
     * 单层简化版：创建子任务记录，构建独立上下文调用 AI，结果返回给主会话
     */
    private function executeTaskSubAgent(array $arguments, int $projectId): array
    {
        $subAgentService = app(SubAgentService::class);
        $title = (string) ($arguments['title'] ?? '');
        $instruction = isset($arguments['instruction']) ? (string) $arguments['instruction'] : null;

        $validation = $subAgentService->validate($title, $instruction);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        try {
            // 创建子任务记录
            $sessionId = $this->currentSessionId() ?: 0;
            $subtask = $subAgentService->create($sessionId, $title, $instruction);
            $subAgentService->finish($subtask->id, 'running');

            // 构建子代理消息并调用 AI
            $messages = $subAgentService->buildMessages($title, $instruction);
            $aidevService = app(AidevService::class);
            $response = $aidevService->chat($messages, null, $projectId);

            if (!$response['success']) {
                $subAgentService->finish($subtask->id, 'failed', $response['message'] ?? '子代理执行失败');
                return ['success' => false, 'error' => $response['message'] ?? '子代理执行失败'];
            }

            $result = $response['content'] ?? '';
            $subAgentService->finish($subtask->id, 'completed', $result);

            return [
                'success' => true,
                'subtask_id' => $subtask->id,
                'title' => $title,
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            Log::error('子代理执行失败', ['error' => $e->getMessage()]);
            // 子任务已创建时标记为失败，避免状态永久停留在 running
            if (isset($subtask) && $subtask->id) {
                $subAgentService->finish($subtask->id, 'failed', '子代理执行异常：' . $e->getMessage());
            }
            return ['success' => false, 'error' => '子代理执行失败：' . $e->getMessage()];
        }
    }

    /**
     * 写入钩子：文件写/编/删成功后同步代码符号索引（v2.11.0）
     * 仅在项目上下文存在时生效；索引失败静默降级，不影响工具执行结果
     */
    private function syncCodeIndexAfterWrite(string $toolName, array $result, ?int $projectId): void
    {
        if (empty($projectId) || empty($result['success'])) {
            return;
        }
        if (!in_array($toolName, ['file_write', 'edit_file', 'file_delete'], true)) {
            return;
        }

        try {
            $indexService = app(CodeIndexService::class);
            if ($toolName === 'file_delete') {
                // 批量删除：遍历 results 中成功项；单文件：直接 path
                if (isset($result['results']) && is_array($result['results'])) {
                    foreach ($result['results'] as $single) {
                        if (!empty($single['success']) && !empty($single['path'])) {
                            $indexService->removeFile((int) $projectId, $single['path']);
                        }
                    }
                } elseif (!empty($result['path'])) {
                    $indexService->removeFile((int) $projectId, $result['path']);
                }
                return;
            }

            if (!empty($result['path'])) {
                $indexService->indexFile((int) $projectId, $result['path']);
            }
        } catch (\Throwable $e) {
            Log::warning('代码索引同步失败', ['tool' => $toolName, 'project_id' => $projectId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * AI 生成图片：按附件规范保存到 public/uploads/{应用id}/{年}/{月}/{日}/{随机文件名}
     *
     * 应用 id 取目标项目 manifest.json 的 id 字段；无项目（或 manifest 缺失）时兜底 cmspro.aidev。
     * 参考《CmsPro-v5-应用开发文档.md》附件上传路径规范（强制）。
     */
    private function executeGenerateImage(string $rootPath, array $arguments): array
    {
        $prompt = trim((string) ($arguments['prompt'] ?? ''));
        $allowedSizes = ['square_hd', 'square', 'portrait_4_3', 'portrait_16_9', 'landscape_4_3', 'landscape_16_9'];
        $imageSize = $arguments['image_size'] ?? 'square';

        if ($prompt === '') {
            return ['success' => false, 'error' => '图片生成提示词（prompt）不能为空'];
        }
        if (!in_array($imageSize, $allowedSizes, true)) {
            return ['success' => false, 'error' => '无效的 image_size，可选值：' . implode(' / ', $allowedSizes)];
        }

        try {
            $client = new \GuzzleHttp\Client(['timeout' => 120, 'verify' => false]);
            $url = 'https://trae-api-cn.mchost.guru/api/ide/v1/text_to_image'
                . '?prompt=' . rawurlencode($prompt)
                . '&image_size=' . rawurlencode($imageSize);
            $response = $client->get($url);
            $body = (string) $response->getBody();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '图片生成请求失败：' . $e->getMessage()];
        }

        if ($response->getStatusCode() !== 200 || $body === '') {
            return ['success' => false, 'error' => '图片生成失败（HTTP ' . $response->getStatusCode() . '）'];
        }

        [$relativePath, $accessUrl] = $this->buildAttachmentPath($rootPath);
        $fullPath = base_path($relativePath);
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($fullPath, $body);

        return [
            'success' => true,
            'path' => $relativePath,
            'url' => $accessUrl,
            'size' => strlen($body),
            'image_size' => $imageSize,
        ];
    }

    /**
     * 构造符合附件规范的保存路径（不落盘）
     *
     * @param string $rootPath 目标项目应用目录（用于读取 manifest.json 应用 id），无项目时传项目根
     * @return array{0: string, 1: string} [项目根相对路径 public/uploads/{应用id}/{年}/{月}/{日}/{随机名}.png, 访问 URL /uploads/...]
     */
    private function buildAttachmentPath(string $rootPath): array
    {
        $appId = 'cmspro.aidev';
        $manifest = rtrim($rootPath, '/\\') . '/manifest.json';
        if (is_file($manifest)) {
            $decoded = json_decode((string) file_get_contents($manifest), true);
            if (is_array($decoded) && !empty($decoded['id']) && is_string($decoded['id'])) {
                $appId = $decoded['id'];
            }
        }

        $fileName = \Illuminate\Support\Str::random(40) . '.png';
        $relativePath = 'public/uploads/' . $appId . '/' . date('Y/m/d') . '/' . $fileName;

        return [$relativePath, '/' . $relativePath];
    }

    /**
     * 更新任务计划步骤清单（整表覆盖式，SOLO 模式计划卡片数据源）
     *
     * @param array $arguments{todos: array<int, array{content: string, status: string}>}
     */
    private function executeTodoWrite(array $arguments): array
    {
        $todos = $arguments['todos'] ?? null;
        if (!is_array($todos) || $todos === []) {
            return ['success' => false, 'error' => 'todos 不能为空，且必须为数组'];
        }
        if (count($todos) > 50) {
            return ['success' => false, 'error' => '步骤数量超过上限（50）'];
        }

        $validStatuses = ['pending', 'in_progress', 'completed'];
        $normalized = [];
        foreach ($todos as $index => $todo) {
            if (!is_array($todo)) {
                return ['success' => false, 'error' => "第 {$index} 项必须是对象（含 content/status）"];
            }
            $content = trim((string) ($todo['content'] ?? ''));
            if ($content === '') {
                return ['success' => false, 'error' => "第 {$index} 项 content 不能为空"];
            }
            if (mb_strlen($content) > 200) {
                $content = mb_substr($content, 0, 200);
            }
            $status = $todo['status'] ?? 'pending';
            if (!in_array($status, $validStatuses, true)) {
                return ['success' => false, 'error' => "第 {$index} 项 status 无效（仅支持 pending/in_progress/completed）"];
            }
            $normalized[] = ['content' => $content, 'status' => $status];
        }

        return [
            'success' => true,
            'todos' => $normalized,
            'count' => count($normalized),
        ];
    }

    /**
     * 向用户提出选项询问（ask_user）
     * 工具本身无副作用：校验参数后返回提示信息，
     * 交互卡片由前端依据 tool_call 事件参数渲染
     */
    private function executeAskUser(array $arguments): array
    {
        // 多步骤模式：steps 数组（每步 choice 选项步骤 / text 文本补充步骤）
        if (array_key_exists('steps', $arguments)) {
            return $this->validateAskUserSteps($arguments['steps']);
        }

        // 单步模式：顶层 question + choices
        $question = trim((string) ($arguments['question'] ?? ''));
        if ($question === '') {
            return ['success' => false, 'error' => 'question 不能为空'];
        }

        $choices = $arguments['choices'] ?? [];
        if (!is_array($choices) || count($choices) < 2) {
            return ['success' => false, 'error' => 'choices 必须为 2-4 项的数组'];
        }
        if (count($choices) > 4) {
            return ['success' => false, 'error' => 'choices 最多 4 项'];
        }
        foreach ($choices as $i => $choice) {
            $label = is_array($choice) ? trim((string) ($choice['label'] ?? '')) : '';
            if ($label === '') {
                return ['success' => false, 'error' => '第 ' . ($i + 1) . ' 个选项缺少 label'];
            }
        }

        $count = count($choices);
        $multi = !empty($arguments['multi_select']);

        return [
            'success' => true,
            'result' => [
                'message' => sprintf(
                    '已向用户展示 %d 个选项（%s），等待选择后继续',
                    $count,
                    $multi ? '多选' : '单选'
                ),
            ],
        ];
    }

    /**
     * 校验 ask_user 多步骤向导参数
     * 规则：1-4 步；choice 步骤 question 非空 + choices 2-4 项且有 label；
     * text 步骤最多 1 个（通常放最后，选填）
     */
    private function validateAskUserSteps(mixed $steps): array
    {
        if (!is_array($steps) || count($steps) < 1) {
            return ['success' => false, 'error' => 'steps 必须为 1-4 步的数组'];
        }
        if (count($steps) > 4) {
            return ['success' => false, 'error' => 'steps 最多 4 步'];
        }

        $choiceSteps = 0;
        $textSteps = 0;
        foreach ($steps as $i => $step) {
            $no = $i + 1;
            if (!is_array($step)) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步必须是对象'];
            }
            $question = trim((string) ($step['question'] ?? ''));
            if ($question === '') {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 question 不能为空'];
            }
            $type = $step['type'] ?? 'choice';
            if ($type === 'text') {
                $textSteps++;
                if ($textSteps > 1) {
                    return ['success' => false, 'error' => 'text 步骤最多 1 个'];
                }
                continue;
            }
            if ($type !== 'choice') {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 type 仅支持 choice/text'];
            }
            $choiceSteps++;
            $choices = $step['choices'] ?? [];
            if (!is_array($choices) || count($choices) < 2) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 choices 必须为 2-4 项的数组'];
            }
            if (count($choices) > 4) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 choices 最多 4 项'];
            }
            foreach ($choices as $j => $choice) {
                $label = is_array($choice) ? trim((string) ($choice['label'] ?? '')) : '';
                if ($label === '') {
                    return ['success' => false, 'error' => '第 ' . $no . ' 步第 ' . ($j + 1) . ' 个选项缺少 label'];
                }
            }
        }

        return [
            'success' => true,
            'result' => [
                'message' => sprintf(
                    '已向用户展示 %d 步向导（%d 个选择步骤%s），等待用户逐步完成后继续',
                    count($steps),
                    $choiceSteps,
                    $textSteps > 0 ? '、1 个文本补充' : ''
                ),
            ],
        ];
    }

    /**
     * 数据库只读查询：仅 SELECT/EXPLAIN/SHOW，强制 LIMIT
     */
    private function executeDbQuery(array $arguments): array
    {
        $sql = trim($arguments['sql'] ?? '');
        if ($sql === '') {
            return ['success' => false, 'error' => 'SQL 不能为空'];
        }

        // 只读校验（禁止多语句与写操作），\b 词边界兼容 select*from 等无空格写法
        $sqlLower = strtolower($sql);
        if (!preg_match('/^\s*(select|explain|show)\b/i', $sql)) {
            return ['success' => false, 'error' => '仅允许 SELECT/EXPLAIN/SHOW 只读查询'];
        }
        if (str_contains($sqlLower, ';') && trim(substr($sql, strpos($sql, ';') + 1)) !== '') {
            return ['success' => false, 'error' => '禁止执行多条 SQL 语句'];
        }

        // 禁止 SELECT INTO OUTFILE/DUMPFILE：MySQL 允许以 SELECT 语法向服务器写文件（需 FILE 权限），
        // 首词只读校验无法拦截，此处黑名单兜底（纵深防御，无论连接账号是否具 FILE 权限）
        if (preg_match('/\binto\s+(outfile|dumpfile)\b/i', $sql)) {
            return ['success' => false, 'error' => '禁止使用 INTO OUTFILE / DUMPFILE（只读查询不允许导出到文件）'];
        }

        // 仅 SELECT 自动追加 LIMIT；SHOW/EXPLAIN 语法不支持尾部 LIMIT（如 SHOW TABLES LIMIT 会语法错误）
        if (preg_match('/^\s*select\b/i', $sql) && !preg_match('/\blimit\s+\d+/i', $sql)) {
            $sql .= ' LIMIT ' . self::DB_MAX_ROWS;
        }

        try {
            $rows = DB::select($sql);
            return [
                'success' => true,
                'sql' => $sql,
                'row_count' => count($rows),
                'rows' => array_slice($rows, 0, self::DB_MAX_ROWS),
            ];
        } catch (\Throwable $e) {
            // 错误信息附带方言提示，避免 AI 反复用 sqlite_master 等 SQLite 语法
            $hint = str_contains($e->getMessage(), 'sqlite_master')
                ? '（当前数据库为 MySQL：查表清单用 SHOW TABLES，查建表语句用 SHOW CREATE TABLE 表名，禁止 sqlite_master 等 SQLite 方言）'
                : '';
            return ['success' => false, 'error' => '查询失败：' . $e->getMessage() . $hint];
        }
    }

    /**
     * 执行 MCP 命名空间工具（mcp__{server}__{tool}）。
     *
     * 服务器不存在/未启用/调用失败均返回结构化错误——单服务器故障只影响该次调用，
     * agent 对话流继续（与 MCP 规范的安全建议一致）。
     */
    private function executeMcpTool(string $serverName, string $toolName, array $arguments): array
    {
        try {
            $server = McpServer::where('name', $serverName)->first();
            if ($server === null) {
                return ['success' => false, 'error' => "MCP 服务器 {$serverName} 不存在或已被删除"];
            }
            if ((int) $server->enabled !== 1) {
                return ['success' => false, 'error' => "MCP 服务器 {$serverName} 未启用"];
            }

            return app(McpClientService::class)->callTool($server, $toolName, $arguments);
        } catch (\Throwable $e) {
            Log::error('MCP 工具执行失败', [
                'server' => $serverName,
                'tool' => $toolName,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => "MCP 工具 {$serverName}/{$toolName} 执行失败：".$e->getMessage()];
        }
    }

    /**
     * 构建启用服务器的 MCP 工具定义（mcp__{server}__{tool}）。
     *
     * 工具清单取自各服务器最近一次 tools/list 的缓存（tools_cache），
     * 由管理端「工具发现」写入，避免每次对话都请求远端。缓存为空的服务器不产出定义。
     *
     * @return array<int, array>
     */
    private function buildMcpToolDefinitions(): array
    {
        try {
            $servers = McpServer::enabled()->get();
        } catch (\Throwable $e) {
            // 表不存在等场景视为无 MCP 服务器，保证对话链路不中断
            return [];
        }

        $definitions = [];
        foreach ($servers as $server) {
            foreach ($server->getToolsCache() as $tool) {
                if (!is_array($tool) || empty($tool['name'])) {
                    continue;
                }

                $toolName = (string) $tool['name'];
                $schema = $tool['inputSchema'] ?? $tool['input_schema'] ?? null;
                if (!is_array($schema) || ($schema['type'] ?? '') !== 'object') {
                    // 远端未提供合法对象 schema 时兜底为空对象，保证 function calling 可用
                    $schema = ['type' => 'object', 'properties' => new \stdClass()];
                }

                $description = trim((string) ($tool['description'] ?? ''));
                $prefix = "[MCP:{$server->name}] ";

                $definitions[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => McpServer::buildToolName($server->name, $toolName),
                        'description' => $prefix.($description !== '' ? $description : $toolName),
                        'parameters' => $schema,
                    ],
                ];
            }
        }

        return $definitions;
    }

    /**
     * 获取工具定义（OpenAI function calling 格式）
     *
     * @param bool $includeDisabled 是否包含被禁用的工具（默认 false，对话链路只传启用工具；
     *                             工具设置页传 true 取全量定义，保证禁用后仍可重新启用）
     */
    public function getToolDefinitions(bool $includeDisabled = false): array
    {
        $definitions = $this->definitions->all();

        // 并入启用 MCP 服务器已发现的工具（含禁用清单位置在下，保证统一过滤）
        foreach ($this->buildMcpToolDefinitions() as $mcpDefinition) {
            $definitions[] = $mcpDefinition;
        }

        // 过滤被禁用的工具（设置页取全量定义时跳过）
        if ($includeDisabled) {
            return $definitions;
        }
        $disabled = $this->getDisabledToolNames();
        if (!empty($disabled)) {
            $definitions = array_values(array_filter($definitions, function ($def) use ($disabled) {
                $name = $def['function']['name'] ?? '';
                return !in_array($name, $disabled, true);
            }));
        }

        return $definitions;
    }

    /**
     * 全量白名单命令（门面委托：单一数据源位于 CommandTools）
     *
     * @return string[]
     */
    public static function getAllowedCommands(): array
    {
        return CommandTools::getAllowedCommands();
    }

    /**
     * 命令分组清单（门面委托：设置页展示用）
     *
     * @return array<int, array{group: string, commands: string[]}>
     */
    public static function getCommandGroups(): array
    {
        return CommandTools::getCommandGroups();
    }

    /**
     * 标记指定 call_id 的工具调用为已取消（门面委托）
     */
    public static function markCancel(string $callId): void
    {
        CommandTools::markCancel($callId);
    }
}
