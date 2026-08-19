<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Conversation;
use App\Apps\CmsproAidev\Models\Session;

/**
 * 会话记忆服务
 * - 启发式 token 估算（汉字≈1.75、英文单词≈1.3、其他≈0.25）
 * - 会话 token 累计统计
 * - 自动生成会话标题（基于首条用户消息）
 */
class MemoryService
{
    /**
     * 估算文本 token 数（模型无关启发式）
     */
    public function estimateTokens(string $text): int
    {
        if ($text === '') {
            return 0;
        }
        // 汉字
        preg_match_all('/[\x{4e00}-\x{9fff}]/u', $text, $chinese);
        $chineseCount = count($chinese[0] ?? []);
        // 英文单词
        preg_match_all('/[a-zA-Z]+/', $text, $words);
        $wordCount = count($words[0] ?? []);
        // 英文字母总数
        preg_match_all('/[a-zA-Z]/', $text, $letters);
        $letterCount = count($letters[0] ?? []);
        // 其他字符（数字/标点/空格等）
        $otherCount = mb_strlen($text) - $chineseCount - $letterCount;

        return (int) round($chineseCount * 1.75 + $wordCount * 1.3 + $otherCount * 0.25);
    }

    /**
     * 估算消息数组总 token 数
     */
    public function estimateMessagesTokens(array $messages): int
    {
        $total = 0;
        foreach ($messages as $msg) {
            $content = $msg['content'] ?? '';
            if (is_array($content)) {
                // 多模态 content（数组）：累加各 text 部分
                foreach ($content as $part) {
                    if (isset($part['text'])) {
                        $total += $this->estimateTokens((string) $part['text']);
                    }
                }
            } else {
                $total += $this->estimateTokens((string) $content);
            }
            if (!empty($msg['reasoning_content'])) {
                $total += $this->estimateTokens((string) $msg['reasoning_content']);
            }
        }
        return $total;
    }

    /**
     * 更新会话累计 token 数
     */
    public function updateSessionTokenCount(int $sessionId): int
    {
        $session = Session::find($sessionId);
        if (!$session) {
            return 0;
        }
        $contents = Conversation::where('session_id', $sessionId)
            ->whereIn('role', ['user', 'assistant'])
            ->pluck('content');
        $total = 0;
        foreach ($contents as $content) {
            $total += $this->estimateTokens((string) $content);
        }
        $session->update(['token_count' => $total]);
        return $total;
    }

    /**
     * 自动生成会话标题（基于首条用户消息截取）
     */
    public function generateTitleFromMessage(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message));
        if (mb_strlen($message) <= 20) {
            return $message === '' ? '新会话' : $message;
        }
        return mb_substr($message, 0, 20) . '...';
    }

    /**
     * 按滑动窗口截取历史消息（轮次制）
     * @param array $messages 全部历史消息
     * @param int $rounds 保留最近 N 轮（≤0 返回全部）
     */
    public function getSlidingWindow(array $messages, int $rounds = 20): array
    {
        if ($rounds <= 0) {
            return $messages;
        }
        // 按轮次分割：user 消息为起点，到下一个 user 消息前为一轮
        $roundsList = [];
        $current = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'user' && !empty($current)) {
                $roundsList[] = $current;
                $current = [];
            }
            $current[] = $msg;
        }
        if (!empty($current)) {
            $roundsList[] = $current;
        }
        $kept = array_slice($roundsList, -$rounds);
        $result = [];
        foreach ($kept as $round) {
            foreach ($round as $msg) {
                $result[] = $msg;
            }
        }
        return $result;
    }
}
