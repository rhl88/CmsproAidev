<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\ModelUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ModelService
{
    /**
     * 模型列表展示所需字段
     */
    protected function formatModel(ModelConfig $model): array
    {
        $limits = $model->channelLimits();
        $usage = $limits
            ? ModelUsage::channelUsage($model->channel, $limits)
            : ['channel' => $model->channel, 'hour_requests' => 0, 'hour_limit' => 0, 'day_requests' => 0, 'day_limit' => 0, 'day_tokens' => 0];

        // 系统内置模型：提供商统一展示为 cmspro，API 地址不对管理页暴露
        $isBuiltin = (int) $model->is_builtin === 1;
        $provider = $isBuiltin ? 'cmspro' : $model->provider;

        return [
            'id' => $model->id,
            'name' => $model->name,
            'provider' => $provider,
            'api_base' => $isBuiltin ? null : $model->api_base,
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
            'is_builtin' => $model->is_builtin,
            'is_valid' => $model->isValidUpstream() ? 1 : 0,
            'channel' => $model->channel,
            'channel_name' => $limits['name'] ?? null,
            'has_api_key' => !empty($model->api_key),
            'api_key' => $model->getDecryptedApiKey(),
            'usage' => $usage,
            'create_time' => $model->create_time ? $model->create_time->format('Y-m-d H:i:s') : null,
        ];
    }

    /**
     * 获取所有启用的对话模型（列表展示，脱敏 API Key）
     */
    public function list(): array
    {
        return ModelConfig::where('status', 1)
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($model) => $this->formatModel($model))
            ->toArray();
    }

    /**
     * 获取所有模型（含禁用，用于管理页）
     */
    public function listAll(): array
    {
        return ModelConfig::orderBy('is_default', 'desc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($model) => $this->formatModel($model))
            ->toArray();
    }

    /**
     * 查找模型（含解密 API Key）
     */
    public function find(int $id): ?ModelConfig
    {
        return ModelConfig::find($id);
    }

    /**
     * 创建模型配置
     */
    public function create(array $data): ModelConfig
    {
        DB::beginTransaction();
        try {
            $model = new ModelConfig();
            $model->name = $data['name'];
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
     */
    public function update(int $id, array $data): bool
    {
        $model = ModelConfig::find($id);
        if (!$model) {
            return false;
        }
        // 系统内置模型仅允许切换状态（禁用/启用），其余字段禁止编辑
        if ($model->isBuiltin()) {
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
        // 系统内置模型禁止删除
        if ($model->isBuiltin()) {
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
     * 从提供商 API 拉取可用模型列表（OpenAI 兼容 /models 接口）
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
            if ($saved) {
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
     * 内置免费模型清单（唯一权威定义）
     * channel: kilo -> https://api.kilo.ai/api/gateway（200次/小时/IP）
     *          zen  -> https://opencode.ai/zen/v1（100次/IP/UTC天）
     */
    public function builtinModels(): array
    {
        $kiloBase = 'https://api.kilo.ai/api/gateway';
        $zenBase = 'https://opencode.ai/zen/v1';

        return [
            // ===== Kilo Gateway 免费模型 =====
            ['channel' => 'kilo', 'name' => 'Kilo Auto Free', 'model' => 'kilo-auto/free', 'api_base' => $kiloBase, 'max_tokens' => 10000, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'StepFun Step 3.7 Flash', 'model' => 'stepfun/step-3.7-flash:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 1],
            ['channel' => 'kilo', 'name' => 'Poolside Laguna S 2.1', 'model' => 'poolside/laguna-s-2.1:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'Tencent Hy3', 'model' => 'tencent/hy3:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'Liquid LFM 2.5 2.6B', 'model' => 'liquid/lfm-2.5-2.6b:free', 'api_base' => $kiloBase, 'max_tokens' => 4096, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'NVIDIA Nemotron 3.5 Lightning', 'model' => 'nvidia/nemotron-3.5-lightning:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'Poolside Laguna XS 2.1', 'model' => 'poolside/laguna-xs-2.1:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'Cohere North Mini Code', 'model' => 'cohere/north-mini-code:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'NVIDIA Nemotron 3.5 Content Safety', 'model' => 'nvidia/nemotron-3.5-content-safety:free', 'api_base' => $kiloBase, 'max_tokens' => 4096, 'supports_vision' => 1],
            ['channel' => 'kilo', 'name' => 'NVIDIA Nemotron 3 Ultra 550B', 'model' => 'nvidia/nemotron-3-ultra-550b-a55b:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'NVIDIA Nemotron 3 Nano Omni', 'model' => 'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 1],
            ['channel' => 'kilo', 'name' => 'NVIDIA Nemotron 3 Super 120B', 'model' => 'nvidia/nemotron-3-super-120b-a12b:free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'kilo', 'name' => 'OpenRouter Free', 'model' => 'openrouter/free', 'api_base' => $kiloBase, 'max_tokens' => 8192, 'supports_vision' => 1],

            // ===== OpenCode Zen 免费模型 =====
            ['channel' => 'zen', 'name' => 'Big Pickle', 'model' => 'big-pickle', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'MiMo V2.5 Free', 'model' => 'mimo-v2.5-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'Hy3 Free', 'model' => 'hy3-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'Laguna S 2.1 Free', 'model' => 'laguna-s-2.1-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'Nemotron 3 Ultra Free', 'model' => 'nemotron-3-ultra-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'Nemotron 3.5 Lightning Free', 'model' => 'nemotron-3.5-lightning-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],
            ['channel' => 'zen', 'name' => 'DeepSeek V4 Flash Free', 'model' => 'deepseek-v4-flash-free', 'api_base' => $zenBase, 'max_tokens' => 8192, 'supports_vision' => 0],

        ];
    }

    /**
     * 同步内置免费模型（差异化更新）
     *
     * 对比内置清单与数据库中的内置模型记录：
     * - 新增：清单中存在但数据库缺失 → 插入
     * - 更新：清单与数据库字段不一致（名称/最大Token/图片支持）→ 更新
     * - 删除：数据库中存在但清单已移除 → 删除（仅限 is_builtin=1 且未被设为默认）
     *
     * @return array{added: int, updated: int, removed: int}
     */
    public function syncBuiltinModels(): array
    {
        $builtins = $this->builtinModels();
        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0];

        // 数据库现有内置模型（按 model + api_base 索引）
        $existing = ModelConfig::where('is_builtin', 1)->get()->keyBy(function ($m) {
            return $m->model . '|' . $m->api_base;
        });

        $now = date('Y-m-d H:i:s');

        DB::beginTransaction();
        try {
            foreach ($builtins as $item) {
                $key = $item['model'] . '|' . $item['api_base'];
                $model = $existing->get($key);

                if (!$model) {
                    // 新增
                    ModelConfig::create([
                        'name' => $item['name'],
                        'provider' => 'custom',
                        'api_key' => null,
                        'api_base' => $item['api_base'],
                        'model' => $item['model'],
                        'max_tokens' => $item['max_tokens'],
                        'temperature' => 0.7,
                        'supports_vision' => $item['supports_vision'],
                        'supports_tools' => 1,
                        'is_default' => 0,
                        'status' => 1,
                        'is_builtin' => 1,
                        'channel' => $item['channel'],
                        'create_time' => $now,
                        'update_time' => $now,
                    ]);
                    $stats['added']++;
                    continue;
                }

                // 更新：名称/最大Token/图片支持 任一变化
                $changed = false;
                if ($model->name !== $item['name']) { $model->name = $item['name']; $changed = true; }
                if ((int) $model->max_tokens !== (int) $item['max_tokens']) { $model->max_tokens = $item['max_tokens']; $changed = true; }
                if ((int) $model->supports_vision !== (int) $item['supports_vision']) { $model->supports_vision = $item['supports_vision']; $changed = true; }
                if ($model->channel !== $item['channel']) { $model->channel = $item['channel']; $changed = true; }

                if ($changed) {
                    $model->update_time = $now;
                    $model->save();
                    $stats['updated']++;
                }
            }

            // 删除：数据库内置模型不在清单中，且未被设为默认
            $builtinKeys = array_map(fn ($item) => $item['model'] . '|' . $item['api_base'], $builtins);
            foreach ($existing as $key => $model) {
                if (!in_array($key, $builtinKeys, true) && (int) $model->is_default !== 1) {
                    $model->delete();
                    $stats['removed']++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('同步内置模型失败', ['error' => $e->getMessage()]);
            throw $e;
        }

        return $stats;
    }

    /**
     * 上游有效性在线比对（点击「刷新模型」时随内置清单同步一起执行）
     *
     * 拉取内置模型所属上游的 /models 清单，与库内记录比对：
     * - 上游已下线（清单中不存在）→ 标记 is_valid=0，记录保留不物理删除
     * - 上游重新可用 → 恢复 is_valid=1
     * 上游不可达或响应异常时跳过该上游、保持原有状态，绝不误判为失效。
     *
     * @return array{checked: bool, invalid: int, restored: int, failed: array}
     */
    public function checkBuiltinValidity(): array
    {
        $result = ['checked' => true, 'invalid' => 0, 'restored' => 0, 'failed' => []];

        $groups = ModelConfig::where('is_builtin', 1)
            ->get(['id', 'model', 'api_base', 'is_valid'])
            ->groupBy('api_base');

        $now = date('Y-m-d H:i:s');
        foreach ($groups as $apiBase => $rows) {
            $upstream = $this->fetchUpstreamModelIds((string) $apiBase);
            if ($upstream === null) {
                $result['failed'][] = (string) $apiBase;
                continue;
            }
            $diff = $this->applyValidity($rows, $upstream, $now);
            $result['invalid'] += $diff['invalid'];
            $result['restored'] += $diff['restored'];
        }

        $result['checked'] = empty($result['failed']);
        if (!$result['checked']) {
            Log::warning('上游模型清单不可达，本次跳过失效比对', ['api_base' => $result['failed']]);
        }

        return $result;
    }

    /**
     * 按上游清单落地有效性状态
     *
     * 使用查询构造器批量更新，避免触碰 update_time（刷新模型不应让全部内置模型的更新时间漂移）。
     *
     * @param \Illuminate\Support\Collection $rows 同一上游下的内置模型记录
     * @param array $upstream 上游模型标识清单
     * @return array{invalid: int, restored: int}
     */
    protected function applyValidity(\Illuminate\Support\Collection $rows, array $upstream, string $now): array
    {
        $toInvalid = [];
        $toRestore = [];
        foreach ($rows as $row) {
            $online = in_array($row->model, $upstream, true);
            if (!$online && $row->isValidUpstream()) {
                $toInvalid[] = $row->id;
            } elseif ($online && !$row->isValidUpstream()) {
                $toRestore[] = $row->id;
            }
        }

        ModelConfig::whereIn('id', $rows->pluck('id')->all())->update(['last_check_time' => $now]);
        if ($toInvalid) {
            ModelConfig::whereIn('id', $toInvalid)->update(['is_valid' => 0]);
        }
        if ($toRestore) {
            ModelConfig::whereIn('id', $toRestore)->update(['is_valid' => 1]);
        }

        return ['invalid' => count($toInvalid), 'restored' => count($toRestore)];
    }

    /**
     * 拉取上游 /models 清单中的模型标识（内置渠道 kilo/zen 支持匿名访问）
     *
     * @return array|null 模型标识列表；null 表示上游不可用或响应异常，调用方须跳过比对
     */
    protected function fetchUpstreamModelIds(string $apiBase): ?array
    {
        if ($apiBase === '') {
            return null;
        }

        try {
            $response = Http::timeout(8)->withoutVerifying()->get(rtrim($apiBase, '/') . '/models');
            $items = $response->successful() ? ($response->json()['data'] ?? null) : null;
        } catch (\Throwable $e) {
            Log::warning('上游模型清单请求异常', ['api_base' => $apiBase, 'error' => $e->getMessage()]);
            return null;
        }

        if (!is_array($items)) {
            return null;
        }

        $ids = [];
        foreach ($items as $item) {
            if (!empty($item['id'])) {
                $ids[] = (string) $item['id'];
            }
        }

        // 空清单视为上游异常响应，避免把全部内置模型误判为失效
        return $ids === [] ? null : $ids;
    }

    /**
     * 内置模型完整性自愈（幂等）
     *
     * 新环境安装时，种子迁移可能因环境因素（旧安装包、OPcache 缓存、
     * 迁移中断等）导致内置模型少导入（如 deepseek-v4-flash-free 缺失）。
     * 此方法校验内置清单是否全部入库，发现缺失时自动执行差异化同步补齐。
     *
     * 注意：仅当清单存在缺失时才触发同步，避免常规请求产生写操作；
     * 同步不会改动用户对内置模型的禁用状态（status 不在更新字段内）。
     *
     * @return array{added: int, updated: int, removed: int}|null 同步统计；null 表示无需修复或表未就绪
     */
    public function ensureBuiltinModels(): ?array
    {
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            return null;
        }

        // 清单键集合（model|api_base）
        $expected = [];
        foreach ($this->builtinModels() as $item) {
            $expected[$item['model'] . '|' . $item['api_base']] = true;
        }

        // 库内已有的内置模型键，从清单集合中剔除
        $existing = ModelConfig::where('is_builtin', 1)->get(['model', 'api_base']);
        foreach ($existing as $row) {
            unset($expected[$row->model . '|' . $row->api_base]);
        }

        // 清单全部在库，无需修复
        if (empty($expected)) {
            return null;
        }

        Log::info('检测到内置模型缺失，自动补齐', ['missing' => array_keys($expected)]);
        return $this->syncBuiltinModels();
    }
}
