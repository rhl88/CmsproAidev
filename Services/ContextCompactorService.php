<?php

namespace App\Apps\CmsproAidev\Services;

/**
 * 上下文压缩服务
 * - 长对话自动压缩：保留最近 N 轮，其余交给 AI 生成摘要
 * - 微压缩：裁剪超过阈值的 tool 结果
 * - 摘要格式：<analysis>（思考）+ <summary>（结果）
 */
class ContextCompactorService
{
    /** 自动压缩触发的 token 阈值 */
    public const COMPACT_TOKEN_THRESHOLD = 8000;
    /** 默认保留最近轮数 */
    public const PRESERVE_ROUNDS = 1;
    /** tool 结果超过该字符数触发微压缩 */
    public const MICRO_COMPRESS_CHARS = 2000;

    /**
     * 将消息分割为对话轮次（user 消息为起点）
     */
    public function splitIntoRounds(array $messages): array
    {
        $rounds = [];
        $current = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'user' && !empty($current)) {
                $rounds[] = $current;
                $current = [];
            }
            $current[] = $msg;
        }
        if (!empty($current)) {
            $rounds[] = $current;
        }
        return $rounds;
    }

    /**
     * 保留最后 N 轮消息
     */
    public function preserveLastRounds(array $messages, int $rounds = self::PRESERVE_ROUNDS): array
    {
        $roundList = $this->splitIntoRounds($messages);
        $kept = array_slice($roundList, -$rounds);
        $result = [];
        foreach ($kept as $round) {
            foreach ($round as $msg) {
                $result[] = $msg;
            }
        }
        return $result;
    }

    /**
     * 构建压缩请求消息（交给 AI 生成摘要）
     */
    public function buildSummaryMessages(array $messages): array
    {
        $compactPrompt = "你是一个对话摘要助手。请将以下对话压缩为简洁的摘要，保留所有关键信息（项目需求、用户偏好、已决定的技术方案、已完成/待办事项、重要约束）。\n\n"
            . "输出格式：\n<analysis>简要分析对话要点</analysis>\n<summary>最终摘要内容（300字以内）</summary>\n\n对话内容：\n";
        foreach ($messages as $msg) {
            $compactPrompt .= ($msg['role'] === 'user' ? '用户：' : ($msg['role'] === 'assistant' ? '助手：' : '工具：'))
                . (is_string($msg['content'] ?? '') ? $msg['content'] : json_encode($msg['content'], JSON_UNESCAPED_UNICODE))
                . "\n";
        }
        return [['role' => 'system', 'content' => $compactPrompt]];
    }

    /**
     * 从压缩响应中提取 <summary> 内容
     */
    public function extractSummary(string $text): string
    {
        if (preg_match('/<summary>\s*([\s\S]*?)\s*<\/summary>/i', $text, $m)) {
            return trim($m[1]);
        }
        // 无标签时返回全文
        return trim($text);
    }

    /**
     * 微压缩：裁剪超过阈值的 tool 结果
     */
    public function microCompress(array $messages): array
    {
        foreach ($messages as &$msg) {
            if (($msg['role'] ?? '') === 'tool' && is_string($msg['content'] ?? '')) {
                $content = $msg['content'];
                if (mb_strlen($content) > self::MICRO_COMPRESS_CHARS) {
                    $msg['content'] = mb_substr($content, 0, self::MICRO_COMPRESS_CHARS)
                        . "\n...(已截断，原始内容过长)";
                }
            }
        }
        return $messages;
    }

    /**
     * 判断消息是否超过压缩阈值
     */
    public function shouldCompact(array $messages, int $threshold = self::COMPACT_TOKEN_THRESHOLD): bool
    {
        $service = app(MemoryService::class);
        return $service->estimateMessagesTokens($messages) > $threshold;
    }
}
