<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 模型服务概览页（客户端视角）
 *
 * TokenPlan 只部署在官网提供模型服务；客户端看到的额度、用量、套餐入口
 * 都在 AI 开发助手这一页，购买跳官网价目页。
 */
class TokenplanPageTest extends TestCase
{
    use RefreshDatabase;

    protected ?string $siteIdentityFile = null;

    protected function setUp(): void
    {
        parent::setUp();

        // 站点身份落在 storage 共享文件：测试改指临时路径，避免污染真实站点身份
        $this->siteIdentityFile = tempnam(sys_get_temp_dir(), 'cmspro_aidev_page_site_') ?: null;
        if ($this->siteIdentityFile !== null) {
            putenv('CMSPRO_SITE_IDENTITY_PATH=' . $this->siteIdentityFile);
        }

        // 内存库 apps 表为空，应用路由不会自动注册，手动注册以启用待测路由
        $this->app->register(\App\Apps\CmsproAidev\ServiceProvider::class);
    }

    protected function tearDown(): void
    {
        putenv('CMSPRO_SITE_IDENTITY_PATH');

        if ($this->siteIdentityFile !== null && is_file($this->siteIdentityFile)) {
            @unlink($this->siteIdentityFile);
        }

        parent::tearDown();
    }

    protected function admin(): AdminUser
    {
        return AdminUser::create([
            'username' => 'tp_page_' . uniqid(),
            'password' => bcrypt('123456'),
            'status' => 1,
        ]);
    }

    public function test_概览页可渲染且含额度与用量要素(): void
    {
        $response = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan');

        $response->assertOk();

        $content = $response->getContent();

        foreach (['订阅与额度', '当前套餐', '剩余 Token', '剩余会话', '今日 Token', '套餐与价格'] as $keyword) {
            $this->assertStringContainsString($keyword, $content, '页面缺少：' . $keyword);
        }

        $this->assertStringContainsString('$.ajaxSetup', $content, '应有 CSRF 注入');
        $this->assertStringContainsString('statusCode', $content, '应处理 401');
        $this->assertStringContainsString('/admin/cmspro/aidev/tokenplan/status', $content, '应读取连接状态');
        $this->assertStringContainsString('data-permission', $content, '按钮应有权限属性');

        // 套餐与价格用弹层内嵌官网价目页，不再跳浏览器新标签
        $this->assertStringContainsString('layer.open', $content, '价目页应走弹层');
        $this->assertStringNotContainsString("window.open(state.pricing", $content, '不得退回新窗口打开');
    }

    public function test_未登录访问跳转登录页(): void
    {
        $this->get('/admin/cmspro/aidev/tokenplan')->assertRedirect();
    }

    public function test_正式环境只显示连接状态与登录账号(): void
    {
        config(['app.dev_mode' => false]);

        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('连接状态', $content);
        $this->assertStringContainsString('登录账号', $content);
        $this->assertStringContainsString('（UID:', $content, '登录账号按「昵称（UID:x）」展示');
        $this->assertStringContainsString('official_nickname', $content, '昵称取自官方返回，空则由官网回退用户名');
        $this->assertStringNotContainsString('info-label">官方账号', $content, '标签文案应改为登录账号');
        $this->assertStringNotContainsString('id="iSiteId"', $content, '正式环境不显示本站身份');
        $this->assertStringNotContainsString('id="iSiteUrl"', $content);
        $this->assertStringNotContainsString('info-label">官网地址', $content, '正式环境不显示官网地址');
        $this->assertStringNotContainsString('info-label">Go 网关', $content, '正式环境不显示网关地址');
    }

    public function test_开发模式显示完整连接信息(): void
    {
        config(['app.dev_mode' => true]);

        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk()
            ->getContent();

        foreach (['登录账号', '本站身份', '本站地址', '官网地址', 'Go 网关'] as $label) {
            $this->assertStringContainsString($label, $content, '开发模式应显示：' . $label);
        }

        $this->assertStringContainsString('id="iSiteId"', $content);
        $this->assertStringContainsString('id="iSiteUrl"', $content);
        $this->assertStringContainsString('id="iBase"', $content);
        $this->assertStringContainsString('id="iGateway"', $content);
    }

    public function test_登录官方使用独立弹窗而非整页跳转(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk()
            ->getContent();

        // 后台页面在 iframe 容器里，整页跳授权页会被拦；统一走独立弹窗 helper
        $this->assertStringContainsString('aidevOpenOfficialLogin', $content);
        $this->assertStringContainsString('window.open(\'\', \'cmspro_aidev_official_login\'', $content);
        $this->assertStringContainsString('/admin/cmspro/aidev/tokenplan/connect-url', $content);
        $this->assertStringNotContainsString("window.location.href = '/admin/cmspro/aidev/tokenplan/connect'", $content);
    }

    public function test_模型页登录官方与模型服务页走同一弹窗(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/models')
            ->assertOk()
            ->getContent();

        // 与「模型服务」页保持一致：点「登录官方」直接开独立授权窗口，不再先弹设置层
        $this->assertStringContainsString('aidevOpenOfficialLogin', $content);
        $this->assertStringNotContainsString('保存并授权登录', $content);

        // 连接设置层已移除（改地址/断开在「模型服务」页）
        $this->assertStringNotContainsString('btnTokenplanSettings', $content);
        $this->assertStringNotContainsString('CMSPRO 官方连接设置', $content);
    }

    public function test_模型页的AI基座设置改为弹层而非新开窗口(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/models')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString("window.open('/admin/cmspro/aibase/defaults'", $content);
        // 统一走 openBaseLayer（弹层 iframe 封装）
        $this->assertStringContainsString("openBaseLayer('AI 基座设置（默认模型）', '/admin/cmspro/aibase/defaults')", $content);
        $this->assertStringContainsString('type: 2', $content);
    }

    public function test_授权地址接口未登录返回401(): void
    {
        $this->getJson('/admin/cmspro/aidev/tokenplan/connect-url')->assertStatus(401);
    }

    public function test_官网不可达时授权地址接口返回失败码(): void
    {
        (new \App\Apps\CmsproAidev\Install())->install();

        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 500)]);

        $this->actingAs($this->admin(), 'admin')
            ->getJson('/admin/cmspro/aidev/tokenplan/connect-url')
            ->assertOk()
            ->assertJsonPath('code', 40002);
    }

    public function test_授权地址请求携带本次完整回调地址(): void
    {
        (new \App\Apps\CmsproAidev\Install())->install();

        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_contains((string) $request->url(), '/api/tokenplan/site/handoff')) {
                return \Illuminate\Support\Facades\Http::response(['code' => 0, 'message' => 'ok', 'data' => [
                    'authorize_url' => 'https://v5.cmspro.cn/api/tokenplan/site/authorize?handoff=abc',
                ]]);
            }

            return \Illuminate\Support\Facades\Http::response(['code' => 0, 'message' => 'ok', 'data' => ['site_id' => 'test']]);
        });

        $this->actingAs($this->admin(), 'admin')
            ->getJson('/admin/cmspro/aidev/tokenplan/connect-url')
            ->assertOk()
            ->assertJsonPath('code', 0);

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            return str_contains((string) $request->url(), '/api/tokenplan/site/handoff')
                && ($request['return_path'] ?? '') === '/admin/cmspro/aidev/tokenplan/callback'
                && ($request['callback_url'] ?? '') === url('/admin/cmspro/aidev/tokenplan/callback');
        });
    }

    public function test_登录结果页成功时通知父页面并自动关窗(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan/done?ok=1&sid=abc123')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('已登录 CMSPRO 官方账号', $content);
        $this->assertStringContainsString('cmspro_aidev_tokenplan_login', $content, '应给父页面发结果消息');
        $this->assertStringContainsString('var SID = "abc123"', $content, '结果消息要带发起页面的会话号');
        $this->assertStringContainsString('window.close()', $content, '成功后应自动关闭弹窗');
    }

    public function test_登录结果页失败时保留原因不自动关窗(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan/done?ok=0&msg=' . urlencode('测试失败原因'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('官方登录未完成', $content);
        $this->assertStringContainsString('测试失败原因', $content);
    }

    public function test_登录失败按错误码给出可定位提示而不是一律说取消(): void
    {
        (new \App\Apps\CmsproAidev\Install())->install();

        // 用户取消
        \Illuminate\Support\Facades\Cache::put('cmspro_aidev_oauth_state:st-cancel', ['sid' => 'sid-1'], 600);
        $cancel = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan/callback?state=st-cancel&error=access_denied');
        $cancel->assertRedirect();
        $location = urldecode((string) $cancel->headers->get('Location'));
        $this->assertStringContainsString('ok=0', $location);
        $this->assertStringContainsString('sid=sid-1', $location, '失败也要把会话号带回发起页');
        $this->assertStringContainsString('已取消官方登录授权', $location);

        // 官网换 SSO 令牌失败：不能显示成"取消"，要提示检查密钥
        \Illuminate\Support\Facades\Cache::put('cmspro_aidev_oauth_state:st-exchange', ['sid' => 'sid-2'], 600);
        $exchange = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan/callback?state=st-exchange&error=sso_exchange_failed');
        $exchange->assertRedirect();
        $exchangeLocation = urldecode((string) $exchange->headers->get('Location'));
        $this->assertStringContainsString('换取登录令牌失败', $exchangeLocation);
        $this->assertStringNotContainsString('已取消官方登录授权', $exchangeLocation);
    }

    public function test_状态接口未登录返回401(): void
    {
        $this->getJson('/admin/cmspro/aidev/tokenplan/status')->assertStatus(401);
    }

    public function test_当前套餐按默认套餐展示而不是未购买(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk()
            ->getContent();

        // 未购买套餐的站点自动归属官网默认套餐：页面要能识别 is_default 并给出默认套餐说明
        $this->assertStringContainsString('isDefaultPlan', $content);
        $this->assertStringContainsString('自动使用默认套餐', $content);
        $this->assertStringContainsString('官网未配置默认套餐', $content, '默认套餐缺失时应提示联系官网管理员');
    }

    public function test_模型页打开时自动同步官方模型清单(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/models')
            ->assertOk()
            ->getContent();

        // 倍率与免费策略以官网「模型策略」页为准：已连接时打开页面/点刷新都要同步
        $this->assertStringContainsString('/admin/cmspro/aidev/tokenplan/sync', $content);
        $this->assertStringContainsString('syncOfficialModels', $content);
    }

    public function test_基座提示条链接改为弹层而非新开窗口(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/models')
            ->assertOk()
            ->getContent();

        // 「设置基座默认模型」「管理基座模型」不再新开浏览器窗口，统一走弹层 iframe
        $this->assertStringNotContainsString('target="_blank" class="base-tips-link"', $content);
        $this->assertStringContainsString('data-url="/admin/cmspro/aibase/defaults" class="base-tips-link"', $content);
        $this->assertStringContainsString('data-url="/admin/cmspro/aibase/models" class="base-tips-link"', $content);
        $this->assertStringContainsString("content: url", $content, '弹层内容应取链接上的 data-url');
    }

    public function test_模型页官方分组右侧提供订阅与额度弹层(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/models')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="btnTokenplanQuota"', $content);
        $this->assertStringContainsString('订阅与额度', $content);
        $this->assertStringContainsString("content: '/admin/cmspro/aidev/tokenplan'", $content, '弹层应内嵌订阅与额度页');
    }

    public function test_对话页官方分组右侧提供订阅与额度按钮(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('md-group-action', $content, '官方分组右侧应有动作按钮');
        $this->assertStringContainsString('openTokenplan', $content);
        $this->assertStringContainsString('订阅与额度', $content);
        $this->assertStringContainsString("content: '/admin/cmspro/aidev/tokenplan'", $content);
    }

    public function test_无模型时对话页模型按钮不卡在加载中(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev')
            ->assertOk()
            ->getContent();

        // 空列表 / 接口失败 / 无默认模型三种情况都要把按钮从初始「加载中...」切成空态或首个模型
        $this->assertStringContainsString('showEmpty', $content);
        $this->assertStringContainsString('暂无可用模型', $content);
        $this->assertStringContainsString('模型列表加载失败，请刷新页面重试', $content);
        $this->assertStringContainsString('if (!picked)', $content, '无默认模型时应回退到第一个模型');
    }

    public function test_套餐与价格按钮先换带票据的地址(): void
    {
        $content = $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk()
            ->getContent();

        // 价目页是在弹层 iframe 里打开的跨站页面：先由本站服务端换票据，
        // 官网据此识别本站绑定的官方账号，页面里可直接购买
        $this->assertStringContainsString('/admin/cmspro/aidev/tokenplan/pricing-url', $content);
        $this->assertStringContainsString('openPricing', $content);
    }

    public function test_未连接官方时价目页地址接口给兜底地址(): void
    {
        (new \App\Apps\CmsproAidev\Install())->install();

        $this->actingAs($this->admin(), 'admin')
            ->postJson('/admin/cmspro/aidev/tokenplan/pricing-url')
            ->assertOk()
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('data.url', \App\Apps\CmsproAidev\Support\TokenplanRemote::DEFAULT_OFFICIAL_BASE . '/api/tokenplan/pricing');
    }

    public function test_价目页地址接口未登录返回401(): void
    {
        $this->postJson('/admin/cmspro/aidev/tokenplan/pricing-url')->assertStatus(401);
    }

    public function test_模型服务独立菜单已移除但页面仍可访问(): void
    {
        // 菜单从 manifest 移除：安装/升级的菜单表不应再有该项
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../manifest.json'), true);
        $codes = [];

        foreach ((array) ($manifest['menus'] ?? []) as $menu) {
            foreach ((array) ($menu['children'] ?? []) as $child) {
                $codes[] = (string) ($child['code'] ?? '');
            }
        }

        $this->assertNotContains('admin_cmspro_aidev_tokenplan', $codes, 'manifest 不应再含「模型服务」菜单');

        // 页面本身保留（弹层入口要用），路由照常可渲染
        $this->actingAs($this->admin(), 'admin')
            ->get('/admin/cmspro/aidev/tokenplan')
            ->assertOk();
    }
}
