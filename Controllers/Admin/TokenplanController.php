<?php

namespace App\Apps\CmsproAidev\Controllers\Admin;

use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * CMSPRO 官方模型连接（统一授权入口）
 *
 * 安装 AI 开发助手后本站点身份（site_id + site_secret）已自动生成，
 * 管理员只需要点一次「连接官方」，不需要在官网建 OAuth 客户端、不需要填密钥：
 * 1. connect  → 向官网自助登记 + 换取一次性授权跳转地址
 * 2. authorize → 官网中转 SSO 登录（全站唯一入口）
 * 3. callback → 接收一次性 ticket，换长期站点令牌，拉官方模型清单
 *
 * 全程不改 CmsproSso；站点令牌只存本应用（加密列）。
 */
class TokenplanController extends Controller
{
    public function __construct(protected TokenplanRemote $remote)
    {
    }

    /**
     * 发起连接：登记站点并跳官网统一授权入口
     *
     * 页面不再整页跳这个地址（后台在 iframe 里，整页跳转会被拦），
     * 前端先用 connectUrl 取授权地址，再让独立弹窗跳过去；此路由保留给直连场景。
     */
    public function connect(Request $request): RedirectResponse
    {
        if (! $this->remote->configured()) {
            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0&msg=' . urlencode('本站尚未配置官网地址'));
        }

        $result = $this->remote->authorizeUrl();

        if (! $result['success'] || $result['url'] === '') {
            return redirect('/admin/cmspro/aidev/models?tokenplan=handoff_failed&msg=' . urlencode($result['message']));
        }

        return redirect()->away($result['url']);
    }

    /**
     * 只取官方授权地址（JSON），供前端独立弹窗打开
     *
     * 站点登记与 handoff 仍由服务端完成，浏览器只拿一次性授权 URL，不接触站点密钥。
     */
    public function connectUrl(Request $request): JsonResponse
    {
        if (! $this->remote->configured()) {
            return response()->json(['code' => 40001, 'message' => '尚未配置官网地址', 'data' => null]);
        }

        // 前端会话号：只用于把登录结果精确回传给发起页（限长，避免当数据用）
        $sid = mb_substr((string) $request->query('sid', ''), 0, 64);

        $result = $this->remote->authorizeUrl($sid);

        if (! $result['success'] || $result['url'] === '') {
            return response()->json([
                'code' => 40002,
                'message' => $result['message'] !== '' ? $result['message'] : '无法获取官方登录地址',
                'data' => null,
            ]);
        }

        return response()->json(['code' => 0, 'message' => 'ok', 'data' => ['url' => $result['url']]]);
    }

    /**
     * 授权回跳：用一次性 ticket 换站点令牌并完成绑定
     */
    public function callback(Request $request): RedirectResponse
    {
        $error = (string) $request->query('error', '');
        $state = (string) $request->query('state', '');
        $ticket = (string) $request->query('ticket', '');

        // 先取回本次登录上下文：state 里带着发起页面的会话号，结果页要把它原样带回，
        // 否则旧弹窗残留的失败消息会把新一次登录的父页面也提示成「未完成」
        $session = $state !== '' ? $this->remote->consumeState($state) : null;
        $sid = is_array($session) ? (string) ($session['sid'] ?? '') : '';
        $sidQuery = $sid !== '' ? '&sid=' . urlencode($sid) : '';

        // 只有「带 error 且没有 ticket」才算失败；官网成功回跳若夹带 message/error 仍按成功处理
        if ($error !== '' && $ticket === '') {
            $msg = $this->describeLoginError($error);
            $detail = trim((string) $request->query('detail', ''));

            // 官网透出的失败原因（如 SSO 401 invalid_client）直接跟在提示后面，省去来回查日志
            if ($detail !== '') {
                $msg .= '（' . mb_substr($detail, 0, 200) . '）';
            }

            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0' . $sidQuery . '&msg=' . urlencode($msg));
        }

        if ($session === null) {
            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0&msg=' . urlencode('登录请求已失效，请回到后台重新点「登录官方」'));
        }

        if ($ticket === '') {
            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0' . $sidQuery . '&msg=' . urlencode('官网未返回登录凭据，请重新登录'));
        }

        $result = $this->remote->exchange($ticket);

        if (! $result['success'] || $result['token'] === '') {
            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0&msg=' . urlencode($result['message'] !== '' ? $result['message'] : '换取站点令牌失败'));
        }

        $account = $this->remote->account();

        if ($account === null) {
            return redirect('/admin/cmspro/aidev/tokenplan/done?ok=0&msg=' . urlencode('本站尚未配置官网地址'));
        }

        $account->setAccessToken($result['token']);
        $account->expires_at = $result['expires_in'] > 0
            ? date('Y-m-d H:i:s', time() + $result['expires_in'])
            : null;
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->last_check_at = date('Y-m-d H:i:s');
        $account->save();

        // 官网 /me：确认绑定状态并回填官方账号信息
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

        return redirect('/admin/cmspro/aidev/tokenplan/done?ok=1' . $sidQuery);
    }

    /**
     * 官网回跳错误码 → 能定位问题的提示
     *
     * 不能把所有 error 都显示成「已取消授权」：no_code / sso_exchange_failed
     * 属于配置或链路问题，说成取消会让人以为是自己点了拒绝，排查时看不到真实原因。
     */
    protected function describeLoginError(string $error): string
    {
        return match ($error) {
            'access_denied' => '已取消官方登录授权',
            'no_code' => '官网未收到登录凭据（授权码缺失），请回到后台重新登录',
            'sso_exchange_failed' => '官网换取登录令牌失败：多为官网未部署最新 TokenPlan 或 SSO 地址/密钥不匹配，请联系官网管理员查看 TokenPlan 应用设置与官网日志',
            'invalid_client' => '官网 SSO 客户端校验失败（invalid_client）：请检查官网 TokenPlan 的 SSO 客户端与密钥',
            'invalid_grant' => '官网上一次登录凭据已用过或已过期（invalid_grant），请重新登录',
            'invalid_request' => '官方登录请求参数不合法（invalid_request），请重新登录',
            default => '官方登录失败：' . $error,
        };
    }

    /**
     * 登录结果页（在独立弹窗里打开）
     *
     * 成功时把结果 postMessage 给父页面并自动关闭弹窗，父页面收到消息后刷新；
     * 失败时保留原因提示，由用户确认后关闭（不自动关，避免原因一闪而过）。
     */
    public function done(Request $request): \Illuminate\Contracts\View\View
    {
        return view('cmspro.aidev::Admin.tokenplan_done', [
            'ok' => (string) $request->query('ok', '0') === '1',
            'message' => (string) $request->query('msg', ''),
            'sid' => mb_substr((string) $request->query('sid', ''), 0, 64),
        ]);
    }

    /**
     * 模型服务概览页（客户端视角）
     *
     * TokenPlan 只部署在官网、提供模型服务；客户端看到的「额度/用量/套餐」
     * 由官网 /api/tokenplan/me 返回，购买跳官网价目页，本地不存钱也不存订单。
     */
    public function page(): \Illuminate\Contracts\View\View
    {
        return view('cmspro.aidev::Admin.tokenplan');
    }

    /**
     * 连接状态（模型页轮询/刷新用）
     */
    public function status(): JsonResponse
    {
        $account = $this->remote->account();
        $me = $this->remote->me();

        // 昵称：本地为空时用官网 me 的「昵称或用户名」回填并落库，
        // 老账号是早期授权写入的，可能只存了空昵称，页面就只剩 uid
        $nickname = trim((string) ($account->official_nickname ?? ''));
        if ($nickname === '' && $account !== null && $me['success']) {
            $nickname = trim((string) ($me['data']['official_nickname'] ?? ''));
            if ($nickname !== '') {
                $account->official_nickname = $nickname;
                $account->save();
            }
        }

        $emptyUsage = ['today_sessions' => 0, 'today_tokens' => 0, 'today_billed' => 0, 'month_tokens' => 0];

        return response()->json([
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'configured' => $this->remote->configured(),
                'connected' => $this->remote->connected(),
                'base_url' => $this->remote->baseUrl(),
                'gateway_base_url' => (string) ($account->gateway_base_url ?? ''),
                'models_base' => $this->remote->modelsBase(),
                'site_id' => (string) ($account->client_id ?? ''),
                'site_url' => $this->remote->siteUrl(),
                'official_uid' => (string) ($account->official_uid ?? ''),
                'official_nickname' => $nickname,
                'bound' => (bool) ($me['success'] ? ($me['data']['bound'] ?? false) : false),
                'models' => (int) ($me['success'] ? ($me['data']['models'] ?? 0) : 0),
                'subscription' => $me['success'] ? ($me['data']['subscription'] ?? null) : null,
                'usage' => $me['success'] ? (array) ($me['data']['usage'] ?? $emptyUsage) : $emptyUsage,
                'pricing_url' => $this->remote->baseUrl() . '/api/tokenplan/pricing',
                'error' => $me['success'] ? '' : $me['message'],
            ],
        ]);
    }

    /**
     * 价目页地址（带登录票据）
     *
     * 「套餐与价格」按钮走这里：先在服务端用站点令牌向官网换票据，
     * 再把带票据的地址交给弹层，页面显示与官网登录一致的身份，可直接扫码购买。
     */
    public function pricingUrl(): JsonResponse
    {
        $session = $this->remote->pricingSession();

        if (! $session['success'] || $session['url'] === '') {
            return response()->json([
                'code' => 40001,
                'message' => $session['message'] !== '' ? $session['message'] : '无法打开官网价目页',
                'data' => ['url' => $this->remote->baseUrl() . '/api/tokenplan/pricing'],
            ]);
        }

        return response()->json([
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'url' => $session['url'],
                'ticket' => $session['ticket'],
                'expires_at' => $session['expires_at'],
            ],
        ]);
    }

    /**
     * 保存连接参数（只需官网地址；本站身份自动生成，无需任何客户端凭据）
     */
    public function save(Request $request): JsonResponse
    {
        $baseUrl = rtrim(trim((string) $request->input('base_url', '')), '/');
        $gatewayBase = rtrim(trim((string) $request->input('gateway_base_url', '')), '/');

        if ($baseUrl === '' || ! filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            return $this->fail('请填写有效的官网地址，例如 https://v5.cmspro.cn');
        }

        if ($gatewayBase !== '' && ! filter_var($gatewayBase, FILTER_VALIDATE_URL)) {
            return $this->fail('Go 网关地址格式不正确，应形如 https://官网域名/open/llm/tokenplan/v1');
        }

        $account = $this->remote->account() ?? new TokenplanAccount();
        $account->base_url = $baseUrl;
        $account->gateway_base_url = $gatewayBase;
        $account->save();

        // 身份自动生成（首次保存后即有 site_id + site_secret）
        $this->remote->ensureIdentity();

        $register = $this->remote->register();

        return response()->json([
            'code' => 0,
            'message' => $register['success'] ? '已保存并完成站点登记' : '已保存，官网暂不可达',
            'data' => [
                'site_id' => (string) ($account->client_id ?? ''),
                'site_url' => $this->remote->siteUrl(),
                'registered' => $register['success'],
                'models_base' => $this->remote->modelsBase(),
            ],
        ]);
    }

    /**
     * 同步官方模型清单（模型页打开/刷新时调用，保证与官网「模型策略」一致）
     */
    public function sync(): JsonResponse
    {
        if (! $this->remote->configured()) {
            return $this->fail('尚未配置官网地址');
        }

        if (! $this->remote->connected()) {
            return $this->fail('尚未连接 CMSPRO 官方账号');
        }

        // 先确认官网真的返回了清单：空清单继续返回成功会让页面误以为「已对齐」
        if ($this->remote->models(true) === []) {
            return $this->fail('官网未返回模型清单：请确认官网已部署最新 TokenPlan、已安装 AI 基座，并在「模型策略」中启用模型；若官网地址填错或站点令牌不属于该官网（401），也会得到同样提示');
        }

        $stats = $this->remote->syncLocalModels();

        return response()->json(['code' => 0, 'message' => 'ok', 'data' => $stats]);
    }

    /**
     * 断开连接：清令牌并移除官方模型记录，保留站点身份便于重连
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
