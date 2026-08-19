<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\Memory;
use Illuminate\Support\Facades\Log;

/**
 * 会话级 RAG 检索服务
 * - 优先使用 embedding 接口（模型支持时）向量化存储与检索
 * - embedding 不可用时自动降级为关键词检索
 */
class RagService
{
    /** 相似度阈值 */
    public const SIMILARITY_THRESHOLD = 0.3;

    /**
     * 添加记忆条目
     */
    public function addMemory(int $sessionId, string $content, string $contentType = 'qa'): void
    {
        $embedding = null;
        try {
            $embedding = $this->getEmbedding($content);
        } catch (\Throwable $e) {
            Log::debug('RAG embedding 失败，降级存储', ['error' => $e->getMessage()]);
        }
        Memory::create([
            'session_id' => $sessionId,
            'content_type' => $contentType,
            'content' => $content,
            'embedding' => $embedding,
        ]);
    }

    /**
     * 检索会话相关记忆
     */
    public function search(int $sessionId, string $query, int $limit = 5): array
    {
        // 优先 embedding 检索
        $queryEmbedding = null;
        try {
            $queryEmbedding = $this->getEmbedding($query);
        } catch (\Throwable $e) {
            $queryEmbedding = null;
        }

        if ($queryEmbedding) {
            $vectorResults = $this->vectorSearch($sessionId, $queryEmbedding, $limit);
            if (!empty($vectorResults)) {
                return $vectorResults;
            }
        }

        return $this->keywordSearch($sessionId, $query, $limit);
    }

    /**
     * embedding 向量检索
     */
    public function vectorSearch(int $sessionId, array $queryEmbedding, int $limit = 5): array
    {
        $memories = Memory::where('session_id', $sessionId)
            ->whereNotNull('embedding')
            ->orderBy('id', 'desc')
            ->limit(200)
            ->get();

        $scored = [];
        foreach ($memories as $memory) {
            $emb = $memory->embedding;
            if (empty($emb)) {
                continue;
            }
            $sim = $this->cosineSimilarity($queryEmbedding, $emb);
            if ($sim >= self::SIMILARITY_THRESHOLD) {
                $scored[] = ['content' => $memory->content, 'score' => $sim, 'id' => $memory->id];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $limit);
    }

    /**
     * 关键词检索（embedding 降级方案）
     */
    public function keywordSearch(int $sessionId, string $query, int $limit = 5): array
    {
        $keywords = preg_split('/[\s,，。；;、]+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($keywords)) {
            return [];
        }

        $memories = Memory::where('session_id', $sessionId)
            ->orderBy('id', 'desc')
            ->limit(200)
            ->get();

        $scored = [];
        foreach ($memories as $memory) {
            $score = 0;
            foreach ($keywords as $kw) {
                if (mb_strlen($kw) >= 2 && mb_strpos($memory->content, $kw) !== false) {
                    $score += mb_strlen($kw);
                }
            }
            if ($score > 0) {
                $scored[] = ['content' => $memory->content, 'score' => $score, 'id' => $memory->id];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $limit);
    }

    /**
     * 计算余弦相似度
     */
    public function cosineSimilarity(array $a, array $b): float
    {
        if (empty($a) || empty($b) || count($a) !== count($b)) {
            return 0.0;
        }
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        for ($i = 0; $i < count($a); $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }
        if ($normA == 0.0 || $normB == 0.0) {
            return 0.0;
        }
        return $dot / (sqrt($normA) * sqrt($normB));
    }

    /**
     * 获取文本 embedding（调用 embedding 接口）
     * 模型不支持时抛异常，由调用方降级
     */
    protected function getEmbedding(string $text): ?array
    {
        $modelConfig = $this->resolveEmbeddingModel();
        if (!$modelConfig) {
            return null;
        }

        try {
            $client = new \GuzzleHttp\Client(['timeout' => 15, 'verify' => false]);
            $endpoint = rtrim($modelConfig['api_base'], '/') . '/embeddings';
            $response = $client->post($endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $modelConfig['api_key'],
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $modelConfig['embedding_model'],
                    'input' => mb_substr($text, 0, 2000),
                ],
            ]);
            $body = json_decode($response->getBody()->getContents(), true);
            $embedding = $body['data'][0]['embedding'] ?? null;
            if (is_array($embedding)) {
                // 截断维度，避免向量过大（默认取前 256 维，够用于余弦相似度）
                return array_slice($embedding, 0, 256);
            }
            return null;
        } catch (\Throwable $e) {
            Log::debug('embedding 接口调用失败', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * 解析 embedding 模型配置：
     * 优先使用当前默认模型同源的 embedding 模型（model 名带 embedding 后缀），
     * 否则返回 null（调用方降级为关键词检索）
     */
    protected function resolveEmbeddingModel(): ?array
    {
        $defaultModel = \App\Apps\CmsproAidev\Models\ModelConfig::where('is_default', 1)
            ->where('status', 1)
            ->first();
        if (!$defaultModel || empty($defaultModel->api_base) || empty($defaultModel->getDecryptedApiKey())) {
            return null;
        }
        $base = rtrim($defaultModel->api_base, '/');
        // 尝试常见 embedding 模型名
        $candidates = ['text-embedding-3-small', 'bge-small-zh-v1.5', 'text-embedding-ada-002'];
        return [
            'api_base' => $base,
            'api_key' => $defaultModel->getDecryptedApiKey(),
            'embedding_model' => $candidates[0],
        ];
    }
}