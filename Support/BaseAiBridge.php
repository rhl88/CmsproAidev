<?php

namespace App\Apps\CmsproAidev\Support;

use App\Apps\CmsproAibase\Support\Ai;

/**
 * AI 基座桥接
 *
 * 本应用（AI开发助手）不再自带任何免费渠道，对话模型统一由「AI基座」
 * 应用提供供应商、密钥与模型清单。这一层负责：
 *
 * 1. 可用性探测：基座未安装/未启用/没有语言模型时给出明确原因，供管理页提示；
 * 2. 模型清单：把基座的语言模型转换为本应用可展示、可同步的结构；
 * 3. 运行配置：按基座模型 ID 组装本应用运行时配置（不含密钥，密钥由基座管理）；
 * 4. 调用转发：chat / stream 统一走 AiManager，用量与路由由基座统一记录。
 *
 * 所有基座类访问前均先做 class_exists 守卫：基座未安装时本应用仍可正常运行
 * （只是没有可用模型），不会因类不存在直接 500。
 */
class BaseAiBridge
{
    /** 调用方标识（基座用量归因） */
    public const CONSUMER = 'cmspro.aidev';

    /** 基座是否已安装并启用 */
    public static function installed(): bool
    {
        if (! class_exists(Ai::class)) {
            return false;
        }

        try {
            return Ai::installed();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** 基座语言能力是否可用 */
    public static function available(): bool
    {
        if (! self::installed()) {
            return false;
        }

        try {
            return Ai::available('language');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** 不可用原因（可直接展示给管理员） */
    public static function reason(): string
    {
        if (! class_exists(Ai::class)) {
            return '未安装「AI基座」应用';
        }

        if (! self::installed()) {
            return '未安装或未启用「AI基座」应用';
        }

        try {
            $reason = Ai::reason();

            return $reason !== '' ? $reason : 'AI 基座暂不可用';
        } catch (\Throwable $e) {
            return 'AI 基座暂不可用';
        }
    }

    /**
     * 基座状态快照（实例方法，便于测试替换）
     *
     * @return array{installed: bool, available: bool, reason: string}
     */
    public function status(): array
    {
        $available = self::available();

        return [
            'installed' => self::installed(),
            'available' => $available,
            'reason' => $available ? '' : self::reason(),
        ];
    }

    /**
     * 基座语言模型清单
     *
     * 只读，供管理页展示与「同步」使用；不落库、不改动基座配置。
     *
     * @return array<int, array{id:int, model:string, name:string, provider:string, context_length:int, max_output:int, supports_tools:int, supports_vision:int}>
     */
    public function catalog(): array
    {
        if (! self::installed()) {
            return [];
        }

        $modelClass = 'App\\Apps\\CmsproAibase\\Models\\Model';

        if (! class_exists($modelClass)) {
            return [];
        }

        try {
            $models = $modelClass::query()
                ->where('type', 'language')
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->with('provider')
                ->orderBy('sort')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            return [];
        }

        return $models->map(function ($model) {
            return [
                'id' => (int) $model->id,
                'model' => (string) $model->model_key,
                'name' => (string) ($model->name ?: $model->model_key),
                'provider' => (string) ($model->provider->name ?? ''),
                'context_length' => (int) $model->context_window,
                'max_output' => (int) $model->max_output,
                'supports_tools' => $model->can('tools') ? 1 : 0,
                'supports_vision' => $model->can('vision') ? 1 : 0,
            ];
        })->all();
    }

    /**
     * 按 ID 取基座模型（不存在或已停用时返回 null）
     */
    public function findModel(int $id): ?object
    {
        if (! self::installed() || $id <= 0) {
            return null;
        }

        $modelClass = 'App\\Apps\\CmsproAibase\\Models\\Model';

        if (! class_exists($modelClass)) {
            return null;
        }

        try {
            return $modelClass::query()
                ->where('id', $id)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 非流式对话
     *
     * @return object AiResult（text / usage / finishReason / meta）
     */
    public function chat(int $baseModelId, array $messages, array $options = []): object
    {
        return Ai::for(self::CONSUMER, (string) ($options['scene'] ?? 'chat'))
            ->chat($messages, $this->options($baseModelId, $options));
    }

    /**
     * 带工具的对话（基座负责多步循环，执行器回到本应用的工具服务）
     *
     * @param array    $tools    OpenAI 形状的工具定义
     * @param callable $executor function(string $name, array $args): mixed
     */
    public function tools(int $baseModelId, array $messages, array $tools, callable $executor, array $options = []): object
    {
        return Ai::for(self::CONSUMER, (string) ($options['scene'] ?? 'chat.tools'))
            ->tools($messages, $tools, $executor, $this->options($baseModelId, $options));
    }

    /**
     * 流式对话
     *
     * @param callable $onDelta function(string $text, array $meta): void
     */
    public function stream(int $baseModelId, array $messages, callable $onDelta, array $options = []): object
    {
        return Ai::for(self::CONSUMER, (string) ($options['scene'] ?? 'chat.stream'))
            ->stream($messages, $onDelta, $this->options($baseModelId, $options));
    }

    /**
     * 组装基座调用选项：只传业务参数，密钥/地址/供应商全部由基座解析
     */
    protected function options(int $baseModelId, array $options): array
    {
        $options['model_id'] = $baseModelId;

        // 本应用内部键不交给基座
        unset($options['base_model_id'], $options['source']);

        return array_filter($options, static fn ($value) => $value !== null && $value !== '');
    }
}
