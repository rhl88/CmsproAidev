<?php

namespace App\Apps\CmsproAidev\Services\McpServer;

use App\Apps\CmsproAidev\Services\Tools\ToolDefinitionProvider;
use App\Apps\CmsproAidev\Services\ToolService;

/**
 * MCP 工具映射器。
 *
 * 把 ToolService 的 18 个内部工具中可暴露的 15 个映射为 MCP 工具：
 * - schema 转换：OpenAI function 定义 → MCP inputSchema（结构同构，仅外层包装差异）；
 * - 风险分级：低（只读）/ 中（沙箱内可恢复）/ 高（确认门），高风险工具注入 confirm 参数；
 * - 执行适配：归一化 executeTool 结果为 MCP content 结构，含结果体积上限。
 *
 * 不暴露（技术性原因）：ask_user（需对话 UI 应答）、Task（依赖会话状态机）、
 * generate_image（与开发维护无关且消耗模型配额）。
 */
class ToolMapper
{
    /** 风险分级 */
    public const RISK_LOW = 'low';
    public const RISK_MEDIUM = 'medium';
    public const RISK_HIGH = 'high';

    /**
     * 暴露清单：工具名 => [风险, 是否需确认]
     *
     * 顺序即 tools/list 输出顺序（只读在前）；管理端复用本表渲染风险分组。
     */
    public const EXPOSED = [
        'file_search' => [self::RISK_LOW, false],
        'file_read' => [self::RISK_LOW, false],
        'list_directory' => [self::RISK_LOW, false],
        'code_search' => [self::RISK_LOW, false],
        'parse_file' => [self::RISK_LOW, false],
        'get_diagnostics' => [self::RISK_LOW, false],
        'todo_write' => [self::RISK_LOW, false],
        'edit_file' => [self::RISK_MEDIUM, false],
        'file_write' => [self::RISK_MEDIUM, false],
        'run_command' => [self::RISK_MEDIUM, false],
        'php_sandbox' => [self::RISK_MEDIUM, false],
        'file_delete' => [self::RISK_HIGH, true],
        'http_request' => [self::RISK_HIGH, true],
        'fetch_page' => [self::RISK_HIGH, true],
        'db_query' => [self::RISK_HIGH, true],
    ];

    /** 无项目依赖的工具（与 ToolService 的 projectFreeTools 对齐，todo_write 一并纳入） */
    private const PROJECT_FREE = [
        'run_command', 'php_sandbox', 'http_request', 'db_query', 'fetch_page', 'todo_write',
    ];

    /** 确认参数说明（与本地服务同款语义） */
    private const CONFIRM_DESCRIPTION = '首次调用必须为 false，仅建立确认记录且不会执行。收到 waiting_confirm 状态后必须停止并询问用户。'
        .'只有收到一条后续用户消息明确同意，才可使用完全相同的业务参数设置为 true。';

    /** MCP 端结果体积上限兜底值（实际值由服务配置下发） */
    public const DEFAULT_RESULT_MAX_BYTES = 131072;

    public function __construct(
        protected ToolDefinitionProvider $definitions = new ToolDefinitionProvider(),
        protected ?ToolService $tools = null
    ) {
        $this->tools = $tools ?? app(ToolService::class);
    }

    /**
     * 暴露工具 ID 清单。
     *
     * @return array<int, string>
     */
    public function exposedToolIds(): array
    {
        return array_keys(self::EXPOSED);
    }

    /**
     * 工具是否在暴露清单内。
     */
    public function isExposed(string $toolId): bool
    {
        return isset(self::EXPOSED[$toolId]);
    }

    /**
     * 工具是否需要确认门。
     */
    public function needsConfirm(string $toolId): bool
    {
        return (bool) (self::EXPOSED[$toolId][1] ?? false);
    }

    /**
     * 工具是否依赖项目上下文。
     */
    public function needsProject(string $toolId): bool
    {
        return !in_array($toolId, self::PROJECT_FREE, true);
    }

    /**
     * 构造 tools/list 结果（按凭据授权集过滤 + 高风险注入 confirm 参数）。
     *
     * @param  array<int, string>  $authorizedIds  凭据授权的工具 ID
     * @return array<int, array{name: string, description: string, inputSchema: array}>
     */
    public function listTools(array $authorizedIds): array
    {
        $byName = [];
        foreach ($this->definitions->all() as $definition) {
            $name = (string) ($definition['function']['name'] ?? '');
            if ($name !== '') {
                $byName[$name] = $definition['function'];
            }
        }

        $tools = [];
        foreach (self::EXPOSED as $toolId => [$risk, $confirm]) {
            if (!in_array($toolId, $authorizedIds, true) || !isset($byName[$toolId])) {
                continue;
            }

            $function = $byName[$toolId];
            $schema = is_array($function['parameters'] ?? null) ? $function['parameters'] : ['type' => 'object', 'properties' => []];
            if ($confirm) {
                $schema = $this->injectConfirmParam($schema);
            }

            $tools[] = [
                'name' => $toolId,
                'description' => $this->annotateDescription((string) ($function['description'] ?? ''), $risk, $confirm),
                'inputSchema' => $schema,
            ];
        }

        return $tools;
    }

    /**
     * 执行工具并归一化为 MCP 结果结构。
     *
     * @param  string  $toolId  工具名（必须已在暴露清单且已过授权与确认门校验）
     * @param  array<string, mixed>  $arguments  业务参数（confirm 参数若存在将被剥离）
     * @param  int|null  $projectId  绑定项目 ID（无项目工具传 0）
     * @return array{content: array<int, array{type: string, text: string}>, isError: bool}
     */
    public function execute(string $toolId, array $arguments, ?int $projectId, int $resultMaxBytes = self::DEFAULT_RESULT_MAX_BYTES): array
    {
        unset($arguments['confirm']);

        try {
            $result = $this->tools->executeTool($toolId, $arguments, (int) $projectId);
        } catch (\Throwable $e) {
            return $this->executeError('工具执行异常：'.$e->getMessage());
        }

        if (!is_array($result)) {
            return $this->executeError('工具未返回有效结果');
        }

        if (empty($result['success'])) {
            return $this->executeError((string) ($result['error'] ?? '工具执行失败'));
        }

        $payload = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false || strlen($payload) > $resultMaxBytes) {
            return $this->executeError(sprintf(
                '工具结果超过 %s 字节上限，请缩小范围后重试（如分段读取、增加过滤条件）',
                number_format($resultMaxBytes)
            ));
        }

        return [
            'content' => [['type' => 'text', 'text' => $payload]],
            'isError' => false,
        ];
    }

    /**
     * 高风险工具注入 confirm 参数（默认 false，与本地服务同款）。
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    protected function injectConfirmParam(array $schema): array
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $properties['confirm'] = [
            'type' => 'boolean',
            'default' => false,
            'description' => self::CONFIRM_DESCRIPTION,
        ];
        $schema['properties'] = $properties;

        return $schema;
    }

    /**
     * 工具描述补注：风险等级与确认门提示（AI 可据此正确决策）。
     */
    protected function annotateDescription(string $description, string $risk, bool $confirm): string
    {
        $riskLabel = [self::RISK_LOW => '低风险', self::RISK_MEDIUM => '中风险', self::RISK_HIGH => '高风险'][$risk] ?? $risk;
        $suffix = '【'.$riskLabel.'】';
        if ($confirm) {
            $suffix .= '首次调用不会执行（返回 waiting_confirm），必须先向用户说明并取得明确同意后，以相同参数加 confirm=true 重调。';
        }

        return $description.' '.$suffix;
    }

    /**
     * 错误内容结构（公开：供协议层直接返回错误，如确认门拒绝、未绑定项目）。
     *
     * @return array{content: array<int, array{type: string, text: string}>, isError: bool}
     */
    public function executeError(string $message): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $message]],
            'isError' => true,
        ];
    }
}
