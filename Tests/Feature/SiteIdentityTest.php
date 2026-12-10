<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Install;
use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Support\SiteIdentity;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 站点身份共享
 *
 * 同站点装着 AI 开发助手与 AI 基座时，必须共用同一个 site_id，
 * 否则官网会把同一个官方账号算成多个站点，套餐与额度重复支出。
 */
class SiteIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected ?string $siteIdentityFile = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siteIdentityFile = tempnam(sys_get_temp_dir(), 'cmspro_aidev_site_') ?: null;
        if ($this->siteIdentityFile !== null) {
            putenv('CMSPRO_SITE_IDENTITY_PATH=' . $this->siteIdentityFile);
        }

        (new Install())->install();
    }

    protected function tearDown(): void
    {
        putenv('CMSPRO_SITE_IDENTITY_PATH');

        if ($this->siteIdentityFile !== null && is_file($this->siteIdentityFile)) {
            @unlink($this->siteIdentityFile);
        }

        parent::tearDown();
    }

    protected function path(): string
    {
        return app(SiteIdentity::class)->path();
    }

    protected function makeAccount(string $clientId = '', string $token = ''): TokenplanAccount
    {
        $account = new TokenplanAccount();
        $account->base_url = 'https://v5.cmspro.cn';
        $account->client_id = $clientId;
        $account->setClientSecret(str_repeat('e', 64));
        $account->setAccessToken($token);
        $account->token_type = 'Bearer';
        $account->status = $token === '' ? TokenplanAccount::STATUS_DISCONNECTED : TokenplanAccount::STATUS_CONNECTED;
        $account->save();

        return $account;
    }

    public function test_默认身份文件与AI基座是同一个路径(): void
    {
        if (! class_exists(\App\Apps\CmsproAibase\Support\SiteIdentity::class)) {
            $this->markTestSkipped('未安装 AI 基座');
        }

        putenv('CMSPRO_SITE_IDENTITY_PATH');

        $aidev = new SiteIdentity();
        $aibase = new \App\Apps\CmsproAibase\Support\SiteIdentity();

        $this->assertSame($aibase->path(), $aidev->path(), '两个应用必须读写同一个站点身份文件');
        $this->assertStringContainsString('app/cmspro/official_site.json', str_replace('\\', '/', $aidev->path()));
    }

    public function test_首次使用生成共享身份并落盘(): void
    {
        $data = app(SiteIdentity::class)->get();

        $this->assertMatchesRegularExpression(SiteIdentity::ID_PATTERN, $data['site_id']);
        $this->assertStringStartsWith(SiteIdentity::PREFIX, $data['site_id']);
        $this->assertSame(64, strlen($data['site_secret']));
        $this->assertFileExists($this->path());
    }

    public function test_已有其它应用生成的身份会被复用(): void
    {
        $existing = ['site_id' => 'site_00ff00ff00ff00ff', 'site_secret' => str_repeat('f', 64)];
        @mkdir(dirname($this->path()), 0755, true);
        file_put_contents($this->path(), json_encode($existing));

        $data = app(SiteIdentity::class)->get();

        $this->assertSame('site_00ff00ff00ff00ff', $data['site_id']);
    }

    public function test_旧应用前缀身份迁移为共享身份并清空登录态(): void
    {
        $account = $this->makeAccount('aidev_0123456789abcdef', 'old-site-token');

        app(TokenplanRemote::class)->ensureIdentity();

        $account->refresh();

        $this->assertStringStartsWith(SiteIdentity::PREFIX, (string) $account->client_id, '旧身份应被替换');
        $this->assertSame('', $account->getAccessToken(), '旧令牌对新身份无效，必须清空');
        $this->assertSame(TokenplanAccount::STATUS_DISCONNECTED, (int) $account->status);
    }

    public function test_身份已一致时保持登录态(): void
    {
        $data = app(SiteIdentity::class)->get();

        $account = new TokenplanAccount();
        $account->base_url = 'https://v5.cmspro.cn';
        $account->client_id = $data['site_id'];
        $account->setClientSecret($data['site_secret']);
        $account->setAccessToken('valid-site-token');
        $account->token_type = 'Bearer';
        $account->status = TokenplanAccount::STATUS_CONNECTED;
        $account->save();

        app(TokenplanRemote::class)->ensureIdentity();

        $account->refresh();

        $this->assertSame('valid-site-token', $account->getAccessToken());
        $this->assertSame(TokenplanAccount::STATUS_CONNECTED, (int) $account->status);
    }

    public function test_共享身份生成后两处登记用的是同一个id(): void
    {
        $account = $this->makeAccount('aidev_0123456789abcdef', 'old-site-token');

        app(TokenplanRemote::class)->ensureIdentity();

        $siteId = (string) TokenplanAccount::query()->orderByDesc('id')->first()->client_id;

        $this->assertMatchesRegularExpression(SiteIdentity::ID_PATTERN, $siteId);
        $this->assertSame($siteId, app(SiteIdentity::class)->get()['site_id'], '入库身份必须与共享文件一致');
    }
}
