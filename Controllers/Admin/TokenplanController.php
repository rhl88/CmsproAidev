<?php

namespace App\Apps\CmsproAidev\Controllers\Admin;

use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * CMSPRO 官方账号连接（TokenPlan OAuth 客户端）
 *
 * 客户端站点不安装 TokenPlan，通过 CmsproSso 的 OAuth2 授权码流程拿到访问令牌：
 * 1. connect  → 跳官网 /sso/oauth/authorize（用户在官网登录并确认授权）
 * 2. callback → 校验 state、用 code 换令牌、落库，再调 /api/tokenplan/me
 *               由官网按令牌完成站点绑定并返回余额
 * 3. save     → 保存官网地址与 OAuth 客户端凭据（凭据由官网「客户端管理」发放）
 *
 * 全程不改 CmsproSso；令牌只存本应用（加密列）。
 */
class TokenplanController extends Controller
{
    public function __construct(protected TokenplanRemote $remote)
    {
    }

    /**
     * 发起授权：跳转官网授权页
     */
    public function connect(Request $request): RedirectResponse
    {
        if (! $this->remote->configured()) {
            return redirect('/admin/cmspro/aidev/models?tokenplan=no_config');
        }

        return redirect($this->remote->authorizeUrl());
    }

    /**
     * 授权回跳：换令牌并完成绑定
     */
    public function callback(Request $request): RedirectResponse
    {
        $error = (string) $request->query('error', '');

        if ($error !== '') {
            return redirect('/admin/cmspro/aidev/models?tokenplan=denied');
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if (! $this->remote->consumeState($state)) {
            return redirect('/admin/cmspro/aidev/models?tokenplan=invalid_state');
        }

        if ($code === '') {
            return redirect('/admin/cmspro/aidev/models?tokenplan=no_code');
        }

        $result = $this->remote->exchange($code);

        if (! $result['success'] || $result['token'] === '') {
            return redirect('/admin/cmspro/aidev/models?tokenplan=exchange_failed&msg=' . urlencode($result['message']));
        }

        $account = $this->remote->account();

        if ($account === null) {
            return redirect('/admin/cmspro/aidev/models?tokenplan=no_config');
        }

        $account->setAccessToken($result['token']);
        $account->expires_at = $result['expires_in'] > 0
            ? date('Y-m-d H:i:s', time() + $result['expires_in'])
            : null;
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->last_check_at = date('Y-m-d H:i:s');
        $account->save();

        // 官网 /me：顺带完成「令牌 → 站点」绑定，并回填官方账号信息
        $me = $this->remote->me();

        if ($me['success']) {
            $account->official_uid = (string) ($me['data']['official_uid'] ?? '');
            $account->official_nickname = (string) ($me['data']['official_nickname'] ?? '');
            $account->official_account = $account->official_nickname !== ''
                ? $account->official_nickname
                : $account->official_uid;
            $account->save();
        }

        // 拉官方模型清单，落成本应用可调用记录
        $this->remote->syncLocalModels();

        return redirect('/admin/cmspro/aidev/models?tokenplan=connected');
    }

    /**
     * 连接状态（模型页轮询/刷新用）
     */
    public function status(): JsonResponse
    {
        $account = $this->remote->account();
        $me = $this->remote->me();

        return response()->json([
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'configured' => $this->remote->configured(),
                'connected' => $this->remote->connected(),
                'base_url' => $this->remote->baseUrl(),
                'gateway_base_url' => (string) ($account->gateway_base_url ?? ''),
                'models_base' => $this->remote->modelsBase(),
                'client_id' => (string) ($account->client_id ?? ''),
                'redirect_uri' => $this->remote->redirectUri(),
                'official_uid' => (string) ($account->official_uid ?? ''),
                'official_nickname' => (string) ($account->official_nickname ?? ''),
                'bound' => (bool) ($me['success'] ? ($me['data']['bound'] ?? false) : false),
                'models' => (int) ($me['success'] ? ($me['data']['models'] ?? 0) : 0),
                'subscription' => $me['success'] ? ($me['data']['subscription'] ?? null) : null,
                'error' => $me['success'] ? '' : $me['message'],
            ],
        ]);
    }

    /**
     * 保存连接参数（官网地址 + OAuth 客户端凭据）
     */
    public function save(Request $request): JsonResponse
    {
        $baseUrl = rtrim(trim((string) $request->input('base_url', '')), '/');
        $gatewayBase = rtrim(trim((string) $request->input('gateway_base_url', '')), '/');
        $clientId = trim((string) $request->input('client_id', ''));
        $clientSecret = trim((string) $request->input('client_secret', ''));

        if ($baseUrl === '' || ! filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            return $this->fail('请填写有效的官网地址，例如 https://www.cmspro.cn');
        }

        if ($gatewayBase !== '' && ! filter_var($gatewayBase, FILTER_VALIDATE_URL)) {
            return $this->fail('Go 网关地址格式不正确，应形如 https://官网域名/open/llm/tokenplan/v1');
        }

        if ($clientId === '') {
            return $this->fail('请填写官网「客户端管理」发放的客户端 ID');
        }

        $account = $this->remote->account() ?? new TokenplanAccount();

        if ($clientSecret !== '' || ! $this->remote->configured()) {
            if ($clientSecret === '') {
                return $this->fail('首次连接必须填写客户端密钥');
            }
            $account->setClientSecret($clientSecret);
        }

        $account->base_url = $baseUrl;
        $account->gateway_base_url = $gatewayBase;
        $account->client_id = $clientId;
        $account->save();

        return response()->json([
            'code' => 0,
            'message' => '已保存',
            'data' => [
                'redirect_uri' => $this->remote->redirectUri(),
                'models_base' => $this->remote->modelsBase(),
            ],
        ]);
    }

    /**
     * 断开连接：清令牌并移除官方模型记录，保留地址与凭据便于重连
     */
    public function disconnect(): JsonResponse
    {
        $this->remote->disconnect();

        return response()->json(['code' => 0, 'message' => '已断开连接', 'data' => null]);
    }

    protected function fail(string $message): JsonResponse
    {
        return response()->json(['code' => 422, 'message' => $message, 'data' => null], 422);
    }
}
