<?php

namespace App\Apps\CmsproAidev\Support;

/**
 * 站点级身份（与同站点其它 AI 应用共享）
 *
 * 官网 TokenPlan 按 site_id 建站点、挂订阅。一台 CMSPRO 站点同时装 AI 开发助手、
 * AI 基座等多个需要登录官网的应用时，各应用各生成一份身份，会让同一个站点、
 * 同一个官方账号被算成多个站点，套餐与额度重复支出。
 *
 * 这里把身份落到站点级共享文件：谁先初始化谁生成，后来者复用同一对
 * site_id / site_secret，官网始终只有一条站点记录。文件只在本机存储层，
 * 不进 Web 根，密钥读写后仍各自加密存库。
 */
class SiteIdentity
{
    /** 与官网 SITE_ID_PATTERN 兼容的通用前缀，不再体现是哪个应用 */
    public const PREFIX = 'site_';

    public const ID_PATTERN = '/^[a-z0-9]{2,12}_[a-f0-9]{8,40}$/i';

    protected string $path;

    public function __construct(?string $path = null)
    {
        $this->path = ($path !== null && $path !== '')
            ? $path
            : (string) (getenv('CMSPRO_SITE_IDENTITY_PATH') ?: storage_path('app/cmspro/official_site.json'));
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * 取共享身份，文件不存在时生成并落盘
     *
     * @return array{site_id:string,site_secret:string}
     */
    public function get(): array
    {
        return $this->existing() ?? $this->create();
    }

    /**
     * 只读已存在的共享身份（不创建）
     *
     * @return array{site_id:string,site_secret:string}|null
     */
    public function existing(): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        $raw = @file_get_contents($this->path);

        return is_string($raw) ? $this->decode($raw) : null;
    }

    /**
     * 生成并写入；加锁后二次确认，避免两个应用并发初始化各写一份
     *
     * @return array{site_id:string,site_secret:string}
     */
    protected function create(): array
    {
        $identity = [
            'site_id' => self::PREFIX . bin2hex(random_bytes(8)),
            'site_secret' => bin2hex(random_bytes(32)),
            'create_time' => date('Y-m-d H:i:s'),
        ];

        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $handle = @fopen($this->path, 'c+');
        if ($handle === false) {
            return ['site_id' => $identity['site_id'], 'site_secret' => $identity['site_secret']];
        }

        try {
            flock($handle, LOCK_EX);

            $raw = stream_get_contents($handle);
            $existing = is_string($raw) ? $this->decode($raw) : null;
            if ($existing !== null) {
                return $existing;
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            fflush($handle);
            @chmod($this->path, 0600);

            return ['site_id' => $identity['site_id'], 'site_secret' => $identity['site_secret']];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array{site_id:string,site_secret:string}|null
     */
    protected function decode(string $raw): ?array
    {
        $data = json_decode($raw, true);

        if (! is_array($data)) {
            return null;
        }

        $siteId = trim((string) ($data['site_id'] ?? ''));
        $secret = trim((string) ($data['site_secret'] ?? ''));

        if ($siteId === '' || $secret === '' || ! preg_match(self::ID_PATTERN, $siteId)) {
            return null;
        }

        return ['site_id' => $siteId, 'site_secret' => $secret];
    }
}
