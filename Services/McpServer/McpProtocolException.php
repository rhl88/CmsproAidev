<?php

namespace App\Apps\CmsproAidev\Services\McpServer;

use RuntimeException;

/**
 * MCP 协议异常。
 *
 * 服务端协议层错误（方法不存在、参数非法等），由控制器捕获并转为
 * JSON-RPC error 响应（code/message 原样透传给客户端）。
 */
class McpProtocolException extends RuntimeException
{
    public function __construct(
        protected int $rpcCode,
        string $message
    ) {
        parent::__construct($message);
    }

    /**
     * JSON-RPC 错误码（-32700 解析错误 / -32600 无效请求 / -32601 方法不存在 / -32602 参数非法 / -32603 内部错误）。
     */
    public function getRpcCode(): int
    {
        return $this->rpcCode;
    }
}
