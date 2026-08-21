<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Memory;
use Illuminate\Support\Facades\Log;

/**
 * 提炼式记忆服务
 *
 * 每轮对话结束后，由模型从本轮问答中提炼「值得长期记住的稳定信息」
 * （用户偏好、项目事实、关键决策）入库，替代原文全量落库，控制记忆体积：
 * - 每轮最多提炼 3 条，每条截断 200 字，无可记内容输出空数组
 * - 提炼提示词附带会话已有记忆清单，模型侧去重 + 程序侧兜底去重
 * - 会话记忆超上限（200 条）时淘汰最旧条目
 * - 提炼调用失败静默跳过，不影响主对话流程
 */
class MemoryExtractionService
{
    /** 每轮提炼条数上限 */
    public const MAX_ITEMS_PER_ROUND = 3;

    /** 单条记忆长度上限（字符） */
    public const MAX_ITEM_LENGTH = 200;

    /** 提炼输入（用户消息/AI 回复）截断长度（字符） */
    public const INPUT_TRUNCATE = 2000;

    /** 会话记忆条数上限，超出淘汰最旧 */
    public const SESSION_LIMIT = 200;

    /** 去重比对时取出的已有记忆条数 */
    public const DEDUP_SCAN_SIZE = 50;

    public function __construct(
        private readonly AidevService $aidevService,
        private readonly RagService $ragService,
    ) {}

    /**
     * 从本轮对话提炼记忆并入库（失败静默跳过）
     *
     * @param int $sessionId 会话 ID
     * @param string $userMessage 本轮用户消息（空串表示无，如 regenerate 场景）
     * @param string $aiReply 本轮 AI 回复
     * @param int|null $modelId 会话使用的模型 ID（提炼复用同一模型）
     */
    public function extractAndStore(int $sessionId, string $userMessage, string $aiReply, ?int $modelId = null): void
    {
        try {
            $userMessage = trim($userMessage);
            $aiReply = trim($aiReply);
            if ($userMessage === '' && $aiReply === '') {
                return;
            }

            $items = $this->requestExtraction($sessionId, $userMessage, $aiReply, $modelId);
            if (empty($items)) {
                return;
            }

            $this->storeItems($sessionId, $items);
        } catch (\Throwable $e) {
            // 提炼是增值动作，任何异常不阻断主流程
            Log::debug('记忆提炼失败，已跳过', ['session_id' => $sessionId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 调用模型提炼记忆条目
     *
     * @return string[] 提炼出的记忆条目（已过滤截断），失败返回空数组
     */
    private function requestExtraction(int $sessionId, string $userMessage, string $aiReply, ?int $modelId): array
    {
        $existing = Memory::where('session_id', $sessionId)
            ->orderByDesc('id')
            ->limit(self::DEDUP_SCAN_SIZE)
            ->pluck('content')
            ->all();

        $existingBlock = empty($existing)
            ? '（暂无）'
            : implode("\n", array_map(static fn (string $c, int $i) => ($i + 1) . '. ' . $c, $existing, array_keys($existing)));

        $dialogBlock = '';
        if ($userMessage !== '') {
            $dialogBlock .= "用户：" . mb_substr($userMessage, 0, self::INPUT_TRUNCATE) . "\n";
        }
        $dialogBlock .= "助手：" . mb_substr($aiReply, 0, self::INPUT_TRUNCATE);

        $messages = [[
            'role' => 'system',
            'content' => "你是会话记忆管理器。从本轮对话中提炼「值得长期记住的稳定信息」，仅包括：\n"
                . "- 用户明确表达的偏好或约束（如代码风格、技术选型、命名习惯）\n"
                . "- 项目关键事实（如目录结构、依赖版本、架构决策）\n"
                . "- 用户确认过的重要业务决策或结论\n\n"
                . "要求：\n"
                . "- 每条一句话，不超过" . self::MAX_ITEM_LENGTH . "字，最多" . self::MAX_ITEMS_PER_ROUND . "条\n"
                . "- 没有值得记录的信息时返回空数组 []\n"
                . "- 不记录对话原文、临时性问题、代码片段本身\n"
                . "- 与已有记忆重复或语义相近的不要输出\n\n"
                . "该会话已有记忆：\n" . $existingBlock . "\n\n"
                . "仅输出 JSON 字符串数组（如 [\"条目1\", \"条目2\"]），不要输出任何其他内容。",
        ], [
            'role' => 'user',
            'content' => "本轮对话：\n" . $dialogBlock,
        ]];

        $response = $this->aidevService->chatLite($messages, $modelId);
        if (!$response['success'] || $response['content'] === '') {
            return [];
        }

        return $this->parseItems($response['content']);
    }

    /**
     * 解析模型输出为记忆条目数组
     *
     * @return string[] 合法的记忆条目
     */
    public function parseItems(string $content): array
    {
        $start = strpos($content, '[');
        $end = strrpos($content, ']');
        if ($start === false || $end === false || $end <= $start) {
            return [];
        }

        $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
        if (!is_array($decoded)) {
            return [];
        }

        $items = [];
        foreach ($decoded as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $items[] = mb_substr($item, 0, self::MAX_ITEM_LENGTH);
        }
        return array_slice(array_unique($items), 0, self::MAX_ITEMS_PER_ROUND);
    }

    /**
     * 条目去重后入库，超会话上限淘汰最旧
     *
     * @param string[] $items 待入库条目
     */
    private function storeItems(int $sessionId, array $items): void
    {
        $existing = Memory::where('session_id', $sessionId)
            ->orderByDesc('id')
            ->limit(self::DEDUP_SCAN_SIZE)
            ->pluck('content')
            ->map(static fn (string $c) => trim($c))
            ->all();

        $stored = 0;
        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '' || in_array($item, $existing, true)) {
                continue;
            }
            $this->ragService->addMemory($sessionId, $item, 'fact');
            $existing[] = $item;
            $stored++;
        }

        if ($stored > 0) {
            $this->evictOverLimit($sessionId);
        }
    }

    /**
     * 会话记忆超出上限时删除最旧条目
     */
    private function evictOverLimit(int $sessionId): void
    {
        $count = Memory::where('session_id', $sessionId)->count();
        if ($count <= self::SESSION_LIMIT) {
            return;
        }

        Memory::where('session_id', $sessionId)
            ->orderBy('id')
            ->limit($count - self::SESSION_LIMIT)
            ->delete();
    }
}