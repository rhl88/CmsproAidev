<?php

namespace App\Apps\CmsproAidev\Controllers\Mcp;

use App\Apps\CmsproAidev\Models\McpAudit;
use App\Apps\CmsproAidev\Models\McpKey;
use App\Apps\CmsproAidev\Models\McpServiceSetting;
use App\Apps\CmsproAidev\Services\McpServer\McpGate;
use App\Apps\CmsproAidev\Services\McpServer\McpProtocolException;
use App\Apps\CmsproAidev\Services\McpServer\McpServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * MCP 服务端公开端点（Streamable HTTP，JSON-RPC 2.0）。
 *
 * 路由：POST /api/aidev/{path_prefix}/mcp（随机前缀防扫描）。
 * 不走 auth:admin——鉴权为独立 Bearer 凭据（McpKey），链路：
 * 服务开关 → 凭据鉴权 → IP 白名单 → 限流 → 协议分发 → 审计。
 *
 * 与本地服务行为对齐：服务未启用时返回 404（等价于端点未挂载）。
 */
class McpEndpointController extends Controller
{
    /**
     * MCP 端点入口。
     */
    public function handle(Request $request): JsonResponse
    {
        $start = microtime(true);
        $setting = McpServiceSetting::fetch();

        // 服务未启用：与本地服务一致返回 404（不暴露端点存在性）
        if ((int) $setting->enabled !== 1) {
            return response()->json(['message' => 'Not Found'], 404);
        }

        $gate = new McpGate($setting);
        $ip = $gate->resolveClientIp();

        // Bearer 鉴权
        $token = $this->extractBearer($request);
        $key = $token !== null ? McpKey::findValidByToken($token) : null;
        if ($key === null) {
            McpAudit::record($ip, null, 'auth', McpAudit::ACTION_DENIED, '令牌无效、已停用或已过期', $this->elapsed($start));

            return $this->rpcError($request, 401, -32001, 'unauthorized：令牌无效、已停用或已过期');
        }

        // IP 白名单
        $ipError = $gate->checkIp($ip);
        if ($ipError !== null) {
            McpAudit::record($ip, (int) $key->id, 'auth', McpAudit::ACTION_DENIED, $ipError, $this->elapsed($start));

            return $this->rpcError($request, 403, -32002, 'ip denied：'.$ipError);
        }

        // 限流
        $rateError = $gate->checkRateLimit((int) $key->id, $ip);
        if ($rateError !== null) {
            McpAudit::record($ip, (int) $key->id, 'auth', McpAudit::ACTION_DENIED, $rateError, $this->elapsed($start));

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32003, 'message' => 'rate limited：'.$rateError],
            ], 429);
        }

        $key->touchLastUsed();

        // 解析请求体
        $body = $request->json()->all();
        if (!is_array($body) || $body === []) {
            return $this->rpcError($request, 400, -32700, 'Parse error：请求体不是合法的 JSON');
        }

        $method = (string) ($body['method'] ?? '');

        // 通知（无 id，如 notifications/initialized）：202 空响应
        if ($method !== '' && !array_key_exists('id', $body)) {
            McpAudit::record($ip, (int) $key->id, $method, McpAudit::ACTION_OK, '通知', $this->elapsed($start));

            return response()->json([], 202);
        }

        $rpcId = $body['id'] ?? null;

        try {
            $result = app(McpServerService::class)->handle($key, $body, $setting);
        } catch (McpProtocolException $e) {
            McpAudit::record($ip, (int) $key->id, $method, McpAudit::ACTION_ERROR, $e->getMessage(), $this->elapsed($start));

            return $this->rpcErrorById($rpcId, 200, $e->getRpcCode(), $e->getMessage());
        } catch (\Throwable $e) {
            McpAudit::record($ip, (int) $key->id, $method, McpAudit::ACTION_ERROR, '内部错误: '.$e->getMessage(), $this->elapsed($start));

            return $this->rpcErrorById($rpcId, 200, -32603, '内部错误，请稍后重试');
        }

        // 审计：动作归类
        $action = match (true) {
            $method === 'initialize' => McpAudit::ACTION_INITIALIZE,
            $method === 'tools/list' => McpAudit::ACTION_TOOLS_LIST,
            default => McpAudit::ACTION_OK,
        };
        $calledTool = '';
        if ($method === 'tools/call') {
            $calledTool = (string) (($body['params']['name'] ?? '') ?: 'tools/call');
        }
        McpAudit::record($ip, (int) $key->id, $calledTool !== '' ? $calledTool : $method, $action, 'ok', $this->elapsed($start));

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $rpcId,
            'result' => $result,
        ]);
    }

    /**
     * 提取 Bearer Token。
     */
    protected function extractBearer(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');
        if ($header === '' || !preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return null;
        }

        return trim($m[1]) !== '' ? trim($m[1]) : null;
    }

    /**
     * 带 HTTP 状态码的 JSON-RPC error 响应（鉴权/门控阶段）。
     */
    protected function rpcError(Request $request, int $httpStatus, int $rpcCode, string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $request->json('id'),
            'error' => ['code' => $rpcCode, 'message' => $message],
        ], $httpStatus);
    }

    /**
     * 协议阶段错误（HTTP 200 + JSON-RPC error，符合规范）。
     */
    protected function rpcErrorById($rpcId, int $httpStatus, int $rpcCode, string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $rpcId,
            'error' => ['code' => $rpcCode, 'message' => $message],
        ], $httpStatus);
    }

    /**
     * 耗时毫秒。
     */
    protected function elapsed(float $start): float
    {
        return round((microtime(true) - $start) * 1000, 2);
    }
}
