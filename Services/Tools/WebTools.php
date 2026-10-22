<?php

namespace App\Apps\CmsproAidev\Services\Tools;

/**
 * 网络类工具（自 ToolService 拆出，优化点 6 纯重构）
 *
 * 覆盖：http_request（GET/POST，内网地址拦截，响应体截断）、
 * fetch_page（抓取网页转 Markdown）。
 */
class WebTools
{
    /**
     * HTTP 请求超时（秒）与响应体上限（字节）
     */
    private const HTTP_TIMEOUT = 15;
    private const HTTP_MAX_BODY = 65536;
    /**
     * 模拟浏览器访问：抓取页面 HTML，转换为 Markdown 返回可读内容
     *
     * 与 http_request 的关键差异：允许 localhost/内网地址（本地开发环境验收刚需）
     */
    public function executeFetchPage(array $arguments): array
    {
        $url = trim((string) ($arguments['url'] ?? ''));
        if ($url === '') {
            return ['success' => false, 'error' => 'URL 不能为空'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'error' => 'URL 必须以 http/https 开头'];
        }
        $format = $arguments['format'] ?? 'markdown';
        if (!in_array($format, ['markdown', 'raw'], true)) {
            return ['success' => false, 'error' => '无效的 format，可选值：markdown / raw'];
        }

        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 30,
                'verify' => false,
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) CmsproAidev/2.9.0',
                ],
            ]);
            $response = $client->get($url);
            $contentType = $response->getHeaderLine('Content-Type');
            $body = (string) $response->getBody();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '页面抓取失败：' . $e->getMessage()];
        }

        $statusCode = $response->getStatusCode();
        $title = null;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1])));
        }

        if (str_contains($contentType, 'text/html')) {
            if ($format === 'markdown') {
                // HTML → Markdown：保留标题/链接/图片/代码块结构，大幅降低 token 噪音
                $body = $this->htmlToMarkdown($body);
            } else {
                // raw：仅剥离 script/style/noscript 块与注释
                $body = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1\s*>/is', '', $body) ?? $body;
                $body = preg_replace('/<!--.*?-->/s', '', $body) ?? $body;
            }
        }
        $maxLen = 131072; // 128KB
        $truncated = strlen($body) > $maxLen;
        if ($truncated) {
            $body = substr($body, 0, $maxLen) . "\n... (内容已截断)";
        }

        return [
            'success' => true,
            'url' => $url,
            'status_code' => $statusCode,
            'content_type' => $contentType ?: null,
            'title' => $title,
            'format' => $format,
            'content' => $body,
            'truncated' => $truncated,
        ];
    }
    /**
     * HTML 转 Markdown（参考 baotacode/aicode webfetch 的轻量转换）
     *
     * 保留语义结构：h1-h6 标题、链接、图片、代码块、粗斜体、列表；
     * 剥离 script/style/noscript 与注释，解码 HTML 实体，折叠多余空行
     */
    private function htmlToMarkdown(string $html): string
    {
        // 移除脚本/样式块、注释与 head 区（title 已单独提取，避免正文残留头部文本）
        $html = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<head\b[^>]*>.*?<\/head\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;

        // 标题 h1-h6 → # 前缀
        for ($i = 1; $i <= 6; $i++) {
            $html = preg_replace(
                '/<h' . $i . '[^>]*>(.*?)<\/h' . $i . '>/is',
                "\n" . str_repeat('#', $i) . ' $1' . "\n",
                $html
            ) ?? $html;
        }

        // 段落与换行（\b 防止 <p> 误匹配 <pre>）
        $html = preg_replace('/<p\b[^>]*>(.*?)<\/p>/is', "\n$1\n", $html) ?? $html;
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;

        // 粗体 / 斜体（\b 防止 <b> 误匹配 <body>、<i> 误匹配 <img>）
        $html = preg_replace('/<(b|strong)\b[^>]*>(.*?)<\/\1>/is', '**$2**', $html) ?? $html;
        $html = preg_replace('/<(i|em)\b[^>]*>(.*?)<\/\1>/is', '*$2*', $html) ?? $html;

        // 链接 / 图片
        $html = preg_replace('/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', '[$2]($1)', $html) ?? $html;
        $html = preg_replace('/<img\b[^>]*src="([^"]*)"[^>]*alt="([^"]*)"[^>]*>/is', '![$2]($1)', $html) ?? $html;
        $html = preg_replace('/<img\b[^>]*src="([^"]*)"[^>]*>/i', '![]($1)', $html) ?? $html;

        // 代码块（pre+code）与行内代码
        $html = preg_replace('/<pre\b[^>]*>\s*<code\b[^>]*>(.*?)<\/code>\s*<\/pre>/is', "\n```\n$1\n```\n", $html) ?? $html;
        $html = preg_replace('/<code\b[^>]*>(.*?)<\/code>/is', '`$1`', $html) ?? $html;

        // 列表（\b 防止 <li> 误匹配 <link>）
        $html = preg_replace('/<li\b[^>]*>(.*?)<\/li>/is', '- $1' . "\n", $html) ?? $html;
        $html = preg_replace('/<\/?(ul|ol)\b[^>]*>/i', '', $html) ?? $html;

        // 剥离剩余标签并解码实体
        $html = preg_replace('/<[^>]+>/', '', $html) ?? $html;
        $html = str_replace('&nbsp;', ' ', $html);
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // 折叠连续空行
        $html = preg_replace('/\n{3,}/', "\n\n", $html) ?? $html;

        return trim($html);
    }
    /**
     * HTTP 请求：GET/POST，内网地址拦截，响应体截断
     */
    public function executeHttpRequest(array $arguments): array
    {
        $url = trim($arguments['url'] ?? '');
        $method = strtoupper($arguments['method'] ?? 'GET');
        if (!in_array($method, ['GET', 'POST'], true)) {
            return ['success' => false, 'error' => '仅支持 GET/POST 方法'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'error' => 'URL 必须以 http/https 开头'];
        }

        // SSRF 基础防护：拦截内网地址与 localhost
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $bannedHosts = ['localhost', '0.0.0.0', '[::1]'];
        if (in_array(strtolower($host), $bannedHosts, true)
            || preg_match('/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host)) {
            return ['success' => false, 'error' => '禁止请求内网地址'];
        }

        try {
            $client = new \GuzzleHttp\Client(['timeout' => self::HTTP_TIMEOUT, 'verify' => false]);
            $options = [];
            if (!empty($arguments['headers']) && is_array($arguments['headers'])) {
                $options['headers'] = $arguments['headers'];
            }
            if ($method === 'POST' && isset($arguments['body'])) {
                $options['body'] = (string) $arguments['body'];
            }
            $response = $client->request($method, $url, $options);

            return [
                'success' => true,
                'status_code' => $response->getStatusCode(),
                'headers' => $response->getHeaders(),
                'body' => mb_substr($response->getBody()->getContents(), 0, self::HTTP_MAX_BODY),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'HTTP 请求失败：' . $e->getMessage()];
        }
    }}
