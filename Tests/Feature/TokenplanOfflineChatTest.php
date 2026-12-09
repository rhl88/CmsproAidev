<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\ModelConfig;
use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Services\AidevService;
use App\Apps\CmsproAidev\Support\TokenplanBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 未登录官方账号时的对话行为
 *
 * 前端已禁止选中 CMSPRO 官方模型，这里验证服务端兜底：
 * 未登录（令牌为空）直接调用官方模型，官网网关必须拒绝，不能静默放行。
 */
class TokenplanOfflineChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new Install())->install();
    }

    /**
     * 造一条「未登录」的账号记录：地址与客户端凭据在，令牌为空
     */
    protected function offlineAccount(): TokenplanAccount
    {
        $account = new TokenplanAccount();
        $account->base_url = 'http://official.test';
        $account->client_id = 'aidev_offline_site';
        $account->setClientSecret('secret');
        $account->setAccessToken('');
        $account->token_type = 'Bearer';
        $account->status = TokenplanAccount::STATUS_DISCONNECTED;
        $account->expires_at = null;
        $account->save();

        return $account;
    }

    /**
     * 造一条官方模型影子记录（令牌为空，模拟历史同步残留）
     */
    protected function offlineTokenplanModel(string $key = 'deepseek-v4.1-flash'): ModelConfig
    {
        $model = new ModelConfig();
        $model->name = $key;
        $model->source = ModelConfig::SOURCE_TOKENPLAN;
        $model->provider = 'CMSPRO官方';
        $model->api_base = 'http://official.test/open/llm/tokenplan/v1';
        $model->model = $key;
        $model->max_tokens = 8192;
        $model->temperature = 0.7;
        $model->top_p = 1.0;
        $model->context_length = 128000;
        $model->supports_tools = 1;
        $model->status = 1;
        $model->is_default = 0;
        $model->save();

        return $model;
    }

    public function test_未登录时官方连接状态为未连接(): void
    {
        $this->offlineAccount();

        $status = TokenplanBridge::status();

        $this->assertFalse((bool) ($status['connected'] ?? false), '令牌为空时必须判为未登录');
    }

    public function test_官网SSE形式的令牌错误不会被当作成功(): void
    {
        // 实测报文：空令牌请求 https://v5.cmspro.cn/open/llm/tokenplan/v1/chat/completions，
        // 官网返回 HTTP 200 + SSE 流内 error，而不是 401
        $raw = 'data: {"choices":[{"delta":{},"finish_reason":"stop","index":0}],"error":{"code":null,"message":"访问令牌无效或已过期，请在 AI 开发助手中重新连接官方","param":null,"type":"api_error"}}' . "\n\n"
            . "data: [DONE]\n\n";

        $result = app(\App\Apps\CmsproAidev\Support\ModelRetryHandler::class)->parseChatResponse($raw);

        $this->assertFalse($result['success'], '流内 error 不得被当作成功');
        $this->assertStringContainsString('访问令牌无效或已过期', (string) $result['message']);
    }

    public function test_正常JSON响应仍判为成功(): void
    {
        $raw = '{"choices":[{"message":{"content":"ok"}}],"usage":{"total_tokens":3}}';

        $result = app(\App\Apps\CmsproAidev\Support\ModelRetryHandler::class)->parseChatResponse($raw);

        $this->assertTrue($result['success']);
        $this->assertSame('ok', $result['body']['choices'][0]['message']['content']);
    }

    public function test_JSON形式的error字段同样判为失败(): void
    {
        $raw = '{"error":{"message":"额度不足","type":"api_error"}}';

        $result = app(\App\Apps\CmsproAidev\Support\ModelRetryHandler::class)->parseChatResponse($raw);

        $this->assertFalse($result['success']);
        $this->assertSame('额度不足', $result['message']);
    }

    public function test_断开登录后官方模型记录被清空(): void
    {
        $account = new TokenplanAccount();
        $account->base_url = 'http://official.test';
        $account->client_id = 'aidev_online_site';
        $account->setClientSecret('secret');
        $account->setAccessToken('token-abc');
        $account->token_type = 'Bearer';
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->save();

        $model = $this->offlineTokenplanModel('xing4.1-preview');
        $model->setEncryptedApiKey('token-abc');
        $model->save();

        app(\App\Apps\CmsproAidev\Support\TokenplanRemote::class)->disconnect();

        $this->assertSame(
            0,
            ModelConfig::where('source', ModelConfig::SOURCE_TOKENPLAN)->count(),
            '断开后官方模型记录应清空，前端不会再展示'
        );
    }

    public function test_断开后会话里残留的官方模型id不会再发出官方请求(): void
    {
        $account = new TokenplanAccount();
        $account->base_url = 'http://official.test';
        $account->client_id = 'aidev_online_site2';
        $account->setClientSecret('secret');
        $account->setAccessToken('token-abc');
        $account->token_type = 'Bearer';
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->save();

        $model = $this->offlineTokenplanModel('qwen3.8-max');
        $model->setEncryptedApiKey('token-abc');
        $model->save();
        $oldId = (int) $model->id;

        app(\App\Apps\CmsproAidev\Support\TokenplanRemote::class)->disconnect();

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]], 200)]);

        $result = app(AidevService::class)->chatLite([['role' => 'user', 'content' => 'hi']], $oldId);

        $officialRequests = Http::recorded(function ($request) {
            return str_contains((string) $request->url(), 'official.test');
        })->count();

        $this->assertSame(0, $officialRequests, '记录已删后不得再向官网网关发请求，避免带失效令牌对话');
        $this->assertFalse($result['success'], '残留的官方模型 id 不应静默换模型成功');
    }
}
