<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Support\BaseAiBridge;
use App\Apps\CmsproAidev\Support\TokenplanBridge;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 对话模型配置服务
 *
 * 模型有三个来源：
 * - local     ：本应用自建（管理员填写 API 地址与密钥），沿用原有直连逻辑；
 * - aibase    ：由「AI基座」统一提供，供应商与密钥都在基座里管理；
 * - tokenplan ：CMSPRO官方模型，来自官网 TokenPlan，经官网 Go 通道调用
 *               （客户端站点不安装 TokenPlan，连接由 OAuth 令牌证明）。
 *
 * 历史上内置的 Kilo/Zen 免费渠道已整体移除，不再写入任何免费模型记录。
 */
class ModelService
{
    /** 基座模型自动同步节流键（避免每次列表读取都查基座） */
    private const BASE_SYNC_CACHE_KEY = 'cmspro.aidev.base_models_synced';

    /** 自动同步节流秒数 */
    private const BASE_SYNC_CACHE_TTL = 60;

    /** 官方模型同步节流键 */
    private const TOKENPLAN_SYNC_CACHE_KEY = 'cmspro.aidev.tokenplan_models_synced';

    public function __construct(protected BaseAiBridge $bridge = new BaseAiBridge())
    {
    }

    /**
     * 模型列表展示所需字段
     */
    protected function formatModel(ModelConfig $model): array
    {
        $isBase = $model->isFromBase();
        $isTp = $model->isFromTokenplan();

        return [
            'id' => $model->id,
            'name' => $model->name,
            'source' => $isTp ? ModelConfig::SOURCE_TOKENPLAN : ($isBase ? ModelConfig::SOURCE_AIBASE : ModelConfig::SOURCE_LOCAL),
            'base_model_id' => (int) ($model->base_model_id ?? 0),
            'provider' => $isTp ? 'CMSPRO官方' : ($isBase ? ModelConfig::SOURCE_AIBASE : $model->provider),
            'api_base' => ($isBase || $isTp) ? null : $model->api_base,
            'model' => $model->model,
            'max_tokens' => $model->max_tokens,
            'temperature' => $model->temperature,
            'top_p' => $model->top_p,
            'context_length' => $model->context_length,
            'tool_rounds_limit' => $model->tool_rounds_limit,
            'rpm_limit' => $model->rpm_limit,
            'timeout_seconds' => $model->timeout_seconds,
            'max_retries' => $model->max_retries,
            'supports_vision' => $model->supports_vision,
            'supports_tools' => $model->supports_tools,
            'is_default' => $model->is_default,
            'status' => $model->status,
            // 官方影子记录自带同步来的倍率/免费标记（官网清单为准）；其余来源无此语义
            'multiplier' => $isTp ? $model->multiplier : null,
            'is_free' => $isTp ? (int) $model->is_free : null,
            'free_quota' => $isTp ? $model->free_quota : null,
            'has_api_key' => $isTp ? true : ($isBase ? false : !empty($model->api_key)),
            'api_key' => ($isBase || $isTp) ? null : $model->getDecryptedApiKey(),
            'create_time' => $model->create_time ? $model->create_time->format('Y-m-d H:i:s') : null,
        ];
    }

    /**
     * 获取所有启用的对话模型（列表展示，脱敏 API Key）
     *
     * 读取前自动同步 AI 基座模型清单：管理员无需手动点「同步」，
     * 打开模型页/对话页即可直接选用基座的语言模型。
     */
    public function list(): array
    {
        $this->ensureBaseModels();
        $this->ensureTokenplanModels();

        $models = ModelConfig::where('status', 1)
            ->orderBy('source', 'desc')
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($model) => $this->formatModel($model))
            ->toArray();

        return $this->sortByOrigin(TokenplanBridge::decorate($models));
    }

    /**
     * 获取所有模型（含禁用，用于管理页）
     */
    public function listAll(): array
    {
        $this->ensureBaseModels();
        $this->ensureTokenplanModels();

        $models = ModelConfig::orderBy('source', 'desc')
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($model) => $this->formatModel($model))
            ->toArray();

        return $this->sortByOrigin(TokenplanBridge::decorate($models));
    }

    /**
     * 分组顺序：CMSPRO官方（tokenplan）→ 本应用自建（local）→ AI 基座（aibase）
     *
     * 官方模型固定置顶，保证对话页「选择模型」第一眼看到官方套餐模型。
     */
    protected function sortByOrigin(array $models): array
    {
        $weight = ['tokenplan' => 0, 'local' => 1, 'aibase' => 2];

        usort($models, function ($a, $b) use ($weight) {
            $wa = $weight[$a['source'] ?? 'local'] ?? 3;
            $wb = $weight[$b['source'] ?? 'local'] ?? 3;

            if ($wa !== $wb) {
                return $wa <=> $wb;
            }

            return ((int) ($b['is_default'] ?? 0)) <=> ((int) ($a['is_default'] ?? 0))
                ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
        });

        return $models;
    }

    /**
     * 查找模型（含解密 API Key）
     */
    public function find(int $id): ?ModelConfig
    {
        return ModelConfig::find($id);
    }

    /**
     * 创建本应用自建模型配置
     *
     * 基座来源的记录只能由 syncBaseModels() 写入，不接受手工创建。
     */
    public function create(array $data): ModelConfig
    {
        DB::beginTransaction();
        try {
            $model = new ModelConfig();
            $model->name = $data['name'];
            $model->source = ModelConfig::SOURCE_LOCAL;
            $model->base_model_id = 0;
            $model->provider = $data['provider'] ?? 'openai';
            $model->api_base = $data['api_base'] ?? null;
            $model->model = $data['model'];
            $model->max_tokens = $data['max_tokens'] ?? 4000;
            $model->temperature = $data['temperature'] ?? 0.7;
            $model->top_p = $data['top_p'] ?? 1.0;
            $model->context_length = $data['context_length'] ?? 128000;
            $model->tool_rounds_limit = $data['tool_rounds_limit'] ?? 10;
            $model->rpm_limit = $data['rpm_limit'] ?? 0;
            $model->timeout_seconds = $data['timeout_seconds'] ?? 120;
            $model->max_retries = $data['max_retries'] ?? 2;
            $model->supports_tools = $data['supports_tools'] ?? 1;
            $model->supports_vision = $data['supports_vision'] ?? 0;
            $model->status = $data['status'] ?? 1;

            if (!empty($data['api_key'])) {
                $model->setEncryptedApiKey($data['api_key']);
            }

            $model->save();

            if (!empty($data['is_default'])) {
                $this->setDefault($model->id);
            }

            DB::commit();
            return $model;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('创建模型配置失败', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * 更新模型配置
     *
     * 基座来源的记录只允许切换启用状态，连接参数由基座统一管理。
     */
    public function update(int $id, array $data): bool
    {
        $model = ModelConfig::find($id);
        if (!$model) {
            return false;
        }

        if ($model->isFromBase() || $model->isFromTokenplan()) {
            if (count($data) === 1 && array_key_exists('status', $data)) {
                $model->status = (int) $data['status'];
                return $model->save();
            }
            return false;
        }

        DB::beginTransaction();
        try {
            $model->name = $data['name'] ?? $model->name;
            $model->provider = $data['provider'] ?? $model->provider;
            $model->api_base = $data['api_base'] ?? $model->api_base;
            $model->model = $data['model'] ?? $model->model;
            $model->max_tokens = $data['max_tokens'] ?? $model->max_tokens;
            $model->temperature = $data['temperature'] ?? $model->temperature;
            $model->top_p = $data['top_p'] ?? $model->top_p;
            $model->context_length = $data['context_length'] ?? $model->context_length;
            $model->tool_rounds_limit = $data['tool_rounds_limit'] ?? $model->tool_rounds_limit;
            $model->rpm_limit = $data['rpm_limit'] ?? $model->rpm_limit;
            $model->timeout_seconds = $data['timeout_seconds'] ?? $model->timeout_seconds;
            $model->max_retries = $data['max_retries'] ?? $model->max_retries;
            $model->supports_tools = $data['supports_tools'] ?? $model->supports_tools;
            $model->supports_vision = $data['supports_vision'] ?? $model->supports_vision;
            $model->status = $data['status'] ?? $model->status;

            if (isset($data['api_key']) && $data['api_key'] !== '') {
                $model->setEncryptedApiKey($data['api_key']);
            }

            $model->save();

            if (!empty($data['is_default'])) {
                $this->setDefault($id);
            }

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('更新模型配置失败', ['id' => $id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 删除模型配置
     */
    public function delete(int $id): bool
    {
        $model = ModelConfig::find($id);
        if (!$model) {
            return false;
        }
        return $model->delete();
    }

    /**
     * 设为默认模型（取消其他默认）
     */
    public function setDefault(int $id): bool
    {
        $target = ModelConfig::find($id);
        if ($target === null) {
            return false;
        }

        DB::beginTransaction();
        try {
            ModelConfig::where('is_default', 1)->update(['is_default' => 0]);
            ModelConfig::where('id', $id)->update(['is_default' => 1]);
            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('设置默认模型失败', ['id' => $id, 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * 获取默认模型
     */
    public function getDefault(): ?ModelConfig
    {
        return ModelConfig::where('is_default', 1)
            ->where('status', 1)
            ->first()
            ?? ModelConfig::where('status', 1)->first();
    }

    /**
     * 从提供商 API 拉取可用模型列表（OpenAI 兼容 /models 接口，仅本应用自建模型使用）
     *
     * @param array $params provider/api_base/api_key，或 model_id（使用已保存配置的密钥）
     * @return array 模型标识列表
     */
    public function fetchAvailableModels(array $params): array
    {
        $provider = $params['provider'] ?? 'openai';
        $apiBase = trim($params['api_base'] ?? '');
        $apiKey = trim($params['api_key'] ?? '');

        // 编辑已有模型时未重新填写密钥，则使用已保存的密钥
        if ($apiKey === '' && !empty($params['model_id'])) {
            $saved = ModelConfig::find((int) $params['model_id']);
            if ($saved && !$saved->isFromBase()) {
                $apiKey = $saved->getDecryptedApiKey() ?? '';
            }
        }

        // 解析 API 地址：自定义必须提供，否则按提供商取默认
        if ($apiBase === '') {
            if ($provider === 'custom') {
                throw new \InvalidArgumentException('自定义提供商必须填写 API 地址');
            }
            $defaults = [
                'openai' => 'https://api.openai.com/v1',
                'deepseek' => 'https://api.deepseek.com/v1',
            ];
            $apiBase = $defaults[$provider] ?? '';
        }

        $client = new \GuzzleHttp\Client(['timeout' => 15, 'verify' => false]);
        $response = $client->get(rtrim($apiBase, '/') . '/models', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
            ],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        $models = $data['data'] ?? [];

        $list = [];
        foreach ($models as $item) {
            if (!empty($item['id'])) {
                $list[] = $item['id'];
            }
        }
        sort($list);
        return $list;
    }

    /**
     * AI 基座状态与可用语言模型清单（管理页展示 / 选择弹层用）
     *
     * @return array{available: bool, installed: bool, reason: string, models: array}
     */
    public function baseCatalog(): array
    {
        $status = $this->bridge->status();
        $available = (bool) $status['available'];

        return [
            'installed' => (bool) $status['installed'],
            'available' => $available,
            'reason' => $available ? '' : (string) $status['reason'],
            'models' => $available ? $this->bridge->catalog() : [],
        ];
    }

    /**
     * 自动同步 AI 基座模型清单（静默、带节流）
     *
     * 列表读取前调用：基座已安装且可用时把语言模型差异化同步到本应用，
     * 因此管理员无需手动同步；基座未安装/不可用时直接跳过，不阻断列表。
     */
    public function ensureBaseModels(): void
    {
        $status = $this->bridge->status();

        if (! $status['available']) {
            return;
        }

        if (Cache::has(self::BASE_SYNC_CACHE_KEY)) {
            return;
        }

        try {
            $this->syncBaseModels();
            Cache::put(self::BASE_SYNC_CACHE_KEY, 1, self::BASE_SYNC_CACHE_TTL);
        } catch (\Throwable $e) {
            // 同步失败不影响列表读取，下次读取自动重试
            Log::warning('自动同步 AI 基座模型失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 自动同步 CMSPRO官方模型（连接有效时，带节流）
     *
     * 官方模型清单、倍率、上下架都由官网控制，本地只保留可调用的影子记录：
     * 每次读列表时按 60 秒节流拉一次，避免每个请求都打官网。
     */
    public function ensureTokenplanModels(): void
    {
        try {
            $remote = app(TokenplanRemote::class);
        } catch (\Throwable $e) {
            return;
        }

        if (! $remote->connected()) {
            return;
        }

        if (Cache::has(self::TOKENPLAN_SYNC_CACHE_KEY)) {
            return;
        }

        try {
            $remote->syncLocalModels();
            Cache::put(self::TOKENPLAN_SYNC_CACHE_KEY, 1, self::BASE_SYNC_CACHE_TTL);
        } catch (\Throwable $e) {
            Log::warning('自动同步 CMSPRO官方模型失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 同步 AI 基座模型清单（差异化新增/更新/删除）
     *
     * - 新增：基座有、本应用没有 → 建一条 aibase 来源记录（默认启用，首个自动设为默认）
     * - 更新：名称/能力/上下文/输出上限变化 → 同步（保留管理员设置的启用与默认状态）
     * - 删除：本应用记录对应的基座模型已下线或已停用 → 移除该记录
     *
     * @return array{added: int, updated: int, removed: int}
     * @throws \RuntimeException 基座不可用时抛出，由控制器转换为友好提示
     */
    public function syncBaseModels(): array
    {
        $status = $this->bridge->status();

        if (! $status['available']) {
            throw new \RuntimeException($status['reason'] ?: 'AI 基座不可用');
        }

        $catalog = $this->bridge->catalog();
        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0];
        $now = date('Y-m-d H:i:s');

        $existing = ModelConfig::where('source', ModelConfig::SOURCE_AIBASE)
            ->get()
            ->keyBy(fn ($m) => (int) $m->base_model_id);

        $hasDefault = ModelConfig::where('is_default', 1)->where('status', 1)->exists();

        DB::beginTransaction();
        try {
            foreach ($catalog as $item) {
                $model = $existing->get((int) $item['id']);

                if (!$model) {
                    ModelConfig::create([
                        'name' => $item['name'],
                        'source' => ModelConfig::SOURCE_AIBASE,
                        'base_model_id' => (int) $item['id'],
                        'provider' => ModelConfig::SOURCE_AIBASE,
                        'api_key' => null,
                        'api_base' => null,
                        'model' => $item['model'],
                        'max_tokens' => $this->outputTokens($item['max_output']),
                        'temperature' => 0.7,
                        'top_p' => 1.0,
                        'context_length' => $item['context_length'] > 0 ? $item['context_length'] : 128000,
                        'tool_rounds_limit' => 10,
                        'rpm_limit' => 0,
                        'timeout_seconds' => 120,
                        'max_retries' => 2,
                        'supports_tools' => (int) $item['supports_tools'],
                        'supports_vision' => (int) $item['supports_vision'],
                        'is_default' => $hasDefault ? 0 : 1,
                        'status' => 1,
                    ]);
                    $hasDefault = true;
                    $stats['added']++;
                    continue;
                }

                $changed = false;
                if ($model->name !== $item['name']) { $model->name = $item['name']; $changed = true; }
                if ($model->model !== $item['model']) { $model->model = $item['model']; $changed = true; }

                $maxTokens = $this->outputTokens($item['max_output']);
                if ((int) $model->max_tokens !== $maxTokens) { $model->max_tokens = $maxTokens; $changed = true; }

                $context = $item['context_length'] > 0 ? $item['context_length'] : 128000;
                if ((int) $model->context_length !== $context) { $model->context_length = $context; $changed = true; }

                if ((int) $model->supports_tools !== (int) $item['supports_tools']) {
                    $model->supports_tools = (int) $item['supports_tools'];
                    $changed = true;
                }
                if ((int) $model->supports_vision !== (int) $item['supports_vision']) {
                    $model->supports_vision = (int) $item['supports_vision'];
                    $changed = true;
                }

                if ($changed) {
                    $model->update_time = $now;
                    $model->save();
                    $stats['updated']++;
                }
            }

            // 基座已下线/停用的模型：本应用同步移除对应记录
            $catalogIds = array_map(fn ($item) => (int) $item['id'], $catalog);
            foreach ($existing as $baseModelId => $model) {
                if (!in_array((int) $baseModelId, $catalogIds, true)) {
                    $model->delete();
                    $stats['removed']++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('同步 AI 基座模型失败', ['error' => $e->getMessage()]);
            throw $e;
        }

        return $stats;
    }

    /**
     * 基座模型输出上限 → 本应用 max_tokens
     *
     * 基座未声明输出上限（0）时给一个保守值，避免把空值直接发给上游。
     */
    protected function outputTokens(int $maxOutput): int
    {
        return $maxOutput > 0 ? $maxOutput : 8192;
    }
}
