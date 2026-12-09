<?php

namespace App\Apps\CmsproAidev\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 模型请求限流重试处理器（自 AidevService 拆出，优化点 6 纯重构）
 *
 * 职责域：
 * 1. 请求发送：sendChatRequest（非流式）/ requestStreamWithRetry（流式），
 *    含 RPM 闸门匀速放行与 429 自动重试（Retry-After 优先、指数退避加抖动封顶 30 秒）；
 * 2. 限流判定：isRateLimitError / parseRateLimitDetail（区分额度耗尽与临时限流）/
 *    shouldRetryOnRateLimit / extractRateLimitText / resolveRetryDelay / waitForRpmSlot；
 * 3. Auto Mode 判定：isModelUnavailableError（429/402/503 触发换模，404/500 不切换）；
 * 4. 错误文案：formatErrorMessage（超时/鉴权/限流/404 归类为用户可读提示）。
 */
class ModelRetryHandler
{
    /**
     * 发送非流式聊天请求（含 RPM 闸门与 429 指数退避重试）
     */
    public function sendChatRequest(array $config, array $payload): array
    {
        $timeout = max(10, (int) ($config['timeout_seconds'] ?? 120));
        $maxRetries = max(0, (int) ($config['max_retries'] ?? 2));
        $startTime = microtime(true);
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $this->waitForRpmSlot($config);
                $client = new Client(['timeout' => $timeout, 'connect_timeout' => 15, 'verify' => false]);
                $endpoint = rtrim($config['api_base'], '/') . '/chat/completions';
                $response = $client->post($endpoint, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $config['api_key'],
                        'Content-Type' => 'application/json',
                    ],
                    'json' => $payload,
                ]);
                $raw = $response->getBody()->getContents();
                $duration = round((microtime(true) - $startTime) * 1000);

                return $this->parseChatResponse($raw, $duration);
            } catch (GuzzleException $e) {
                // 429 限频：按 Retry-After / 指数退避自动重试（额度耗尽类不重试）
                if ($attempt <= $maxRetries && $this->shouldRetryOnRateLimit($e)) {
                    Log::warning('AI调用限频，自动重试', [
                        'model' => $config['model'],
                        'attempt' => $attempt,
                        'max_retries' => $maxRetries,
                    ]);
                    sleep($this->resolveRetryDelay($e, $attempt));
                    continue;
                }
                Log::error('AI调用失败', [
                    'provider' => $config['provider'],
                    'model' => $config['model'],
                    'error' => $e->getMessage(),
                ]);
                return ['success' => false, 'message' => $this->formatErrorMessage($e)];
            }
        }
    }

    /**
     * 解析非流式响应体
     *
     * 官网 TokenPlan 网关会把「令牌无效」这类失败以 HTTP 200 + SSE 流内 error 返回，
     * 直接 json_decode 会得到 null 并被当作成功（表现为空回复）。这里统一识别：
     * 1. 标准 JSON 且带 error.message → 失败；
     * 2. 非 JSON（SSE 或纯文本）→ 从 data: 行提取 error.message，提不到则判为无法解析。
     *
     * @return array{success:bool,body:array|null,message?:string,duration:int}
     */
    public function parseChatResponse(string $raw, int $duration = 0): array
    {
        $body = json_decode($raw, true);

        if (is_array($body)) {
            if (isset($body['error']['message']) && is_string($body['error']['message']) && $body['error']['message'] !== '') {
                return ['success' => false, 'message' => $body['error']['message'], 'duration' => $duration];
            }

            return ['success' => true, 'body' => $body, 'duration' => $duration];
        }

        // 非 JSON：按 SSE 逐行找 error 字段
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);

            if (! str_starts_with($line, 'data:')) {
                continue;
            }

            $data = trim(substr($line, 5));

            if ($data === '' || $data === '[DONE]') {
                continue;
            }

            $chunk = json_decode($data, true);

            if (is_array($chunk) && isset($chunk['error']['message']) && is_string($chunk['error']['message']) && $chunk['error']['message'] !== '') {
                return ['success' => false, 'message' => $chunk['error']['message'], 'duration' => $duration];
            }
        }

        return ['success' => false, 'message' => 'AI 服务返回了无法解析的响应', 'duration' => $duration];
    }

    public function formatErrorMessage(\Throwable $e): string
    {
        // AI 基座已归一化错误类型，直接采用其面向用户的提示
        if ($e instanceof \App\Apps\CmsproAibase\Support\AiException) {
            return $e->friendlyMessage();
        }

        $message = $e->getMessage();

        if (str_contains($message, 'timeout') || str_contains($message, 'timed out') || str_contains($message, 'Unable to read from stream')) {
            return 'AI请求超时，请稍后重试';
        }
        if (str_contains($message, '401') || str_contains($message, '403')) {
            return 'API密钥无效，请检查设置中的API密钥';
        }
        if ($this->isRateLimitError($e)) {
            $detail = $this->parseRateLimitDetail($e);
            if ($detail['type'] === 'unretryable') {
                return '该模型' . $detail['wait_hint'] . '，建议更换模型后重试';
            }
            return 'API请求频率超限，请稍后重试';
        }
        if (str_contains($message, '404')) {
            return '模型不存在，请检查模型名称是否正确';
        }

        return 'AI服务调用失败：' . $message;
    }

    /**
     * RPM 闸门：模型级每分钟请求上限（Cache 互斥窗口匀速放行，0 表示不限）
     * 窗口时长 = 60 / rpm_limit 秒，同一模型请求在窗口内串行排队
     */
    public function waitForRpmSlot(array $config): void
    {
        $rpm = (int) ($config['rpm_limit'] ?? 0);
        if ($rpm <= 0) {
            return;
        }
        $interval = max(1, (int) ceil(60 / $rpm));
        $key = 'aidev:rpm_gate:' . md5(($config['model'] ?? '') . '|' . ($config['api_base'] ?? ''));
        $waited = 0;
        // 尝试占槽；占不到则每秒重试，最长等待一个窗口防止死等
        while (!Cache::add($key, 1, $interval)) {
            if ($waited >= $interval) {
                break;
            }
            sleep(1);
            $waited++;
        }
    }

    /**
     * 判断异常是否为限频错误（429 / rate limit 类）
     */
    public function isRateLimitError(\Throwable $e): bool
    {
        if ($e instanceof RequestException && $e->hasResponse()) {
            return $e->getResponse()->getStatusCode() === 429;
        }
        $message = strtolower($e->getMessage());
        return str_contains($message, '429') || str_contains($message, 'rate limit');
    }

    /**
     * Auto Mode 模型不可用判定：此类错误触发自动切换下一候选模型
     * 429 限频/额度耗尽、402 需付费、503 服务过载均为「当前模型暂时不可用」，
     * 换模型可恢复；404/500 等属于配置或服务问题，切换无意义
     */
    public function isModelUnavailableError(\Throwable $e): bool
    {
        // AI 基座错误：限流/超时/网络/上游 5xx 可通过换模型恢复
        if ($e instanceof \App\Apps\CmsproAibase\Support\AiException) {
            if (in_array($e->httpStatus, [429, 402, 503], true)) {
                return true;
            }
            return in_array($e->errorType, [
                \App\Apps\CmsproAibase\Support\AiException::TYPE_RATE_LIMIT,
                \App\Apps\CmsproAibase\Support\AiException::TYPE_TIMEOUT,
                \App\Apps\CmsproAibase\Support\AiException::TYPE_NETWORK,
                \App\Apps\CmsproAibase\Support\AiException::TYPE_UPSTREAM,
            ], true);
        }

        if ($e instanceof RequestException && $e->hasResponse()) {
            return in_array($e->getResponse()->getStatusCode(), [429, 402, 503], true);
        }
        $message = strtolower($e->getMessage());
        return str_contains($message, '429') || str_contains($message, '402')
            || str_contains($message, 'rate limit');
    }

    /**
     * 解析限流错误详情：区分「额度耗尽/长窗口限流」与「临时限流」
     *
     * 免费渠道（sensenova/cline 等）的 429 有两类：
     * - unretryable：Daily free limit reached / quota exceeded / Try again in Xh（小时级），
     *   重试无意义，应立即告知用户更换模型；
     * - retryable：秒级窗口限流，指数退避重试可恢复。
     *
     * @return array{type: string, wait_hint: string, wait_seconds: int|null}
     */
    public function parseRateLimitDetail(\Throwable $e): array
    {
        $text = $this->extractRateLimitText($e);

        // 额度耗尽类（日志实测：sensenova "Daily free limit reached"、OpenAI "quota exceeded"）
        if (preg_match('/daily\s+free\s+limit|monthly\s+limit|quota\s*(?:exceeded|exhausted)|insufficient_quota/i', $text)) {
            return ['type' => 'unretryable', 'wait_hint' => '额度耗尽（次日恢复）', 'wait_seconds' => null];
        }

        // 小时级等待提示："Try again in 22h 30m" / "in 2h"
        if (preg_match('/in\s+(\d+)\s*h(?:\s*(\d+)\s*m)?/i', $text, $m)) {
            $hours = (int) $m[1];
            $minutes = isset($m[2]) ? (int) $m[2] : 0;
            $hint = $hours . ' 小时' . ($minutes > 0 ? " {$minutes} 分钟" : '');
            return ['type' => 'unretryable', 'wait_hint' => "约 {$hint}后恢复", 'wait_seconds' => null];
        }

        // 分钟级等待提示："Try again in 45m"（超过 1 分钟不值得在请求内等待）
        if (preg_match('/in\s+(\d+)\s*m/i', $text, $m) && (int) $m[1] > 1) {
            return ['type' => 'unretryable', 'wait_hint' => '约 ' . (int) $m[1] . ' 分钟后恢复', 'wait_seconds' => null];
        }

        return ['type' => 'retryable', 'wait_hint' => '', 'wait_seconds' => null];
    }

    /**
     * 限流异常是否值得自动重试（额度耗尽类不重试，直接返回准确提示）
     */
    public function shouldRetryOnRateLimit(\Throwable $e): bool
    {
        return $this->isRateLimitError($e)
            && $this->parseRateLimitDetail($e)['type'] === 'retryable';
    }

    /**
     * 提取限流错误的可读文本（优先响应体 error.message，回退异常消息）
     */
    public function extractRateLimitText(\Throwable $e): string
    {
        $body = '';
        if ($e instanceof RequestException && $e->hasResponse()) {
            // PSR-7 stream 的 __toString 自动 rewind，可安全重复读取
            $body = (string) $e->getResponse()->getBody();
        }
        if ($body !== '') {
            $json = json_decode($body, true);
            if (is_array($json) && isset($json['error']['message']) && is_string($json['error']['message'])) {
                return $json['error']['message'];
            }
            return $body;
        }
        return $e->getMessage();
    }

    /**
     * 计算重试等待秒数：优先响应头 Retry-After，否则指数退避 + 随机抖动（封顶 30 秒）
     * 抖动用于错开并发请求的重试时机，避免多个会话同步撞限流
     */
    public function resolveRetryDelay(\Throwable $e, int $attempt): int
    {
        if ($e instanceof RequestException && $e->hasResponse()) {
            $retryAfter = $e->getResponse()->getHeaderLine('Retry-After');
            if ($retryAfter !== '' && is_numeric($retryAfter) && (int) $retryAfter > 0) {
                return min(60, (int) $retryAfter);
            }
        }
        $base = min(30, (int) pow(2, $attempt));
        return $base + random_int(0, 2);
    }

    /**
     * 建立流式请求连接（含 RPM 闸门与 429 指数退避重试）
     * 仅重试连接建立阶段；读取流中途的失败无法安全重试（部分内容已产出）
     *
     * 超时策略：总时长不限（timeout=0），connect_timeout=15 秒建立连接，
     * read_timeout 取模型配置 timeout_seconds（读空闲超时：连续 N 秒无数据才断开），
     * 与 OpenAI SDK 读超时语义一致，长流式生成不会中途被总时长硬限掐断
     */
    public function requestStreamWithRetry(array $config, array $payload): \Psr\Http\Message\ResponseInterface
    {
        // 读空闲超时：连续 N 秒未从流中读到数据才断开（对齐 OpenAI SDK 读超时语义）
        // 只要上游持续产出 token 就不会触发，长生成不再被总时长硬限掐断
        $readTimeout = max(10, (int) ($config['timeout_seconds'] ?? 120));
        $maxRetries = max(0, (int) ($config['max_retries'] ?? 2));
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $this->waitForRpmSlot($config);
                $client = new Client([
                    'timeout' => 0,
                    'connect_timeout' => 15,
                    'read_timeout' => $readTimeout,
                    'verify' => false,
                ]);
                $endpoint = rtrim($config['api_base'], '/') . '/chat/completions';
                return $client->post($endpoint, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $config['api_key'],
                        'Content-Type' => 'application/json',
                    ],
                    'json' => $payload,
                    'stream' => true,
                ]);
            } catch (GuzzleException $e) {
                // 429 限频：按 Retry-After / 指数退避自动重试（额度耗尽类不重试，直接抛出转为精确提示）
                if ($attempt <= $maxRetries && $this->shouldRetryOnRateLimit($e)) {
                    Log::warning('AI流式调用限频，自动重试', [
                        'model' => $config['model'],
                        'attempt' => $attempt,
                        'max_retries' => $maxRetries,
                    ]);
                    sleep($this->resolveRetryDelay($e, $attempt));
                    continue;
                }
                throw $e;
            }
        }
    }
}
