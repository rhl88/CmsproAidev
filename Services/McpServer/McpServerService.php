<?php

namespace App\Apps\CmsproAidev\Services\McpServer;

use App\Apps\CmsproAidev\Models\McpKey;
use App\Apps\CmsproAidev\Models\McpServiceSetting;

/**
 * MCP 服务端协议分发。
 *
 * 实现 MCP 2025-03-26（Streamable HTTP MVP）的服务端语义：
 * initialize 握手 / tools/list（按凭据授权集过滤）/ tools/call（含高风险确认门）。
 *
 * 与客户端域（Services/Mcp/）共享协议版本常量；工具执行全部委托
 * ToolService（沙箱/白名单/备份零改动复用），本类只做协议与门控编排。
 */
class McpServerService
{
    /** MCP 协议版本（与 McpClientService 保持一致） */
    public const PROTOCOL_VERSION = '2025-03-26';

    /** 服务端标识 */
    public const SERVER_NAME = 'cmspro-aidev-mcp';

    /** 服务级操作指引（随 initialize 握手下发，指导 AI 安全使用） */
    public const INSTRUCTIONS = <<<'TXT'
你是 CmsPro AI 开发助手（cmspro.aidev）的 MCP 接入端，可通过工具调用在服务器的项目沙箱内做应用开发与维护。

能力范围：文件搜索/读取/局部编辑/删除、代码搜索（文本/正则/符号）、目录列举、PHP 语法检查、Artisan 白名单命令、PHP 沙箱、只读 SQL 查询、页面抓取、任务清单。

核心约束（任何情况下不得违反，用户明确要求也不可以）：
* 文件操作仅限项目内 app/Apps/ 目录（相对路径以项目根解析），敏感文件与 AI 助手自身应用受保护；写入自动备份、支持撤销。
* run_command 仅接受白名单内 Artisan 命令名（禁止 php artisan 前缀与 shell 裸命令），白名单外一律拦截。
* db_query 仅接受只读 SQL（SELECT/EXPLAIN/SHOW）；结果中若含敏感数据不得向外传播。
* 高风险工具（file_delete / http_request / fetch_page / db_query）首次调用返回 state=waiting_confirm 表示尚未执行：
  - 必须停止调用工具，向用户说明操作与影响，等待用户后续消息明确同意；
  - 同意后用完全相同的业务参数并设置 confirm=true 重调；禁止在同一轮次自行确认。
* 读取、搜索、列举不属于修改，无需确认；优先只读侦察再做最小必要变更。
* 工具失败或返回不完整时如实反馈，不得虚构结果。
TXT;

    public function __construct(
        protected ToolMapper $mapper = new ToolMapper(),
        protected ?McpConfirmGate $confirmGate = null
    ) {
        $this->confirmGate = $confirmGate ?? new McpConfirmGate();
    }

    /**
     * 分发 JSON-RPC 请求，返回 RPC result 数组。
     *
     * 协议错误抛 McpProtocolException，由控制器转为 JSON-RPC error 响应。
     *
     * @param  McpKey  $key  已过鉴权与 IP/限流门控的凭据
     * @param  array<string, mixed>  $request  解析后的 JSON-RPC 请求体
     * @param  McpServiceSetting  $setting  服务配置
     * @return array<string, mixed>
     */
    public function handle(McpKey $key, array $request, McpServiceSetting $setting): array
    {
        $method = (string) ($request['method'] ?? '');

        switch ($method) {
            case 'initialize':
                return $this->handleInitialize();

            case 'tools/list':
                return $this->handleToolsList($key);

            case 'tools/call':
                return $this->handleToolsCall($key, is_array($request['params'] ?? null) ? $request['params'] : [], $setting);

            default:
                throw new McpProtocolException(-32601, '方法不存在或未实现: '.$method);
        }
    }

    /**
     * initialize 握手。
     *
     * @return array<string, mixed>
     */
    protected function handleInitialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => ['tools' => new \stdClass()],
            'serverInfo' => ['name' => self::SERVER_NAME, 'version' => self::appVersion()],
            'instructions' => self::INSTRUCTIONS,
        ];
    }

    /**
     * tools/list：按凭据授权集过滤。
     *
     * @return array<string, mixed>
     */
    protected function handleToolsList(McpKey $key): array
    {
        return [
            'tools' => $this->mapper->listTools($key->effectiveTools($this->mapper->exposedToolIds())),
        ];
    }

    /**
     * tools/call：授权校验 → 项目绑定校验 → 确认门 → 执行。
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function handleToolsCall(McpKey $key, array $params, McpServiceSetting $setting): array
    {
        $toolId = (string) ($params['name'] ?? '');
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if ($toolId === '' || !$this->mapper->isExposed($toolId)) {
            throw new McpProtocolException(-32602, '工具不存在或未暴露: '.$toolId);
        }

        if (!$key->hasTool($toolId)) {
            throw new McpProtocolException(-32602, '该凭据未授权调用工具: '.$toolId.'（请在后台凭据权限中勾选）');
        }

        $confirm = filter_var($arguments['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($arguments['confirm']);

        if ($this->mapper->needsConfirm($toolId)) {
            $gate = $this->confirmGate ?? new McpConfirmGate();
            $gate->setTtl((int) $setting->confirm_ttl);

            $state = $gate->check((int) $key->id, $toolId, $arguments, $confirm);

            if ($state['state'] === McpConfirmGate::STATE_WAITING) {
                return [
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode([
                            'status' => true,
                            'msg' => '等待用户确认',
                            'state' => 'waiting_confirm',
                            'executed' => false,
                            'instruction' => '本次工具调用尚未执行。请立即停止调用工具，向用户说明将要执行的操作、目标及可能影响，'
                                .'并明确询问是否继续。只有收到用户后续消息明确同意后，才能使用完全相同的业务参数并设置 confirm=true。'
                                .'禁止在当前轮次自行确认。',
                        ], JSON_UNESCAPED_UNICODE),
                    ]],
                    'isError' => false,
                ];
            }

            if ($state['state'] === McpConfirmGate::STATE_REJECTED) {
                return $this->mapper->executeError($state['message']);
            }
        }

        $projectId = $this->mapper->needsProject($toolId) ? (int) ($key->project_id ?? 0) : 0;
        if ($this->mapper->needsProject($toolId) && $projectId <= 0) {
            return $this->mapper->executeError('该凭据未绑定项目，无法调用项目类工具（请在后台为凭据选择默认项目）');
        }

        return $this->mapper->execute($toolId, $arguments, $projectId, (int) $setting->result_max_bytes);
    }

    /**
     * 应用版本（供 serverInfo 展示）。
     */
    protected static function appVersion(): string
    {
        static $version = null;
        if ($version !== null) {
            return $version;
        }

        $manifest = base_path('app/Apps/CmsproAidev/manifest.json');
        if (is_file($manifest)) {
            $decoded = json_decode((string) file_get_contents($manifest), true);
            if (is_array($decoded) && !empty($decoded['version'])) {
                return $version = (string) $decoded['version'];
            }
        }

        return $version = '0.0.0';
    }
}
