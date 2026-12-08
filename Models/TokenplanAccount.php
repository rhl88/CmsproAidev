<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * TokenPlan 官方连接
 *
 * 客户端站点（本应用部署处）不安装 TokenPlan 应用，只保存连接官网所需的
 * OAuth 客户端凭据与访问令牌；密钥、令牌都用 Crypt 加密落库，读取时解密。
 *
 * 单行语义：status=1 的那条即当前连接，重新授权会复用同一行。
 */
class TokenplanAccount extends Model
{
    protected $table = 'app_cmspro_aidev_tokenplan_accounts';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const STATUS_CONNECTED = 1;
    public const STATUS_DISCONNECTED = 0;

    protected $fillable = [
        'base_url', 'gateway_base_url', 'client_id', 'client_secret', 'access_token', 'token_type',
        'expires_at', 'official_uid', 'official_account', 'official_nickname',
        'status', 'last_check_at',
    ];

    protected $hidden = ['client_secret', 'access_token'];

    protected $casts = [
        'status' => 'integer',
        'expires_at' => 'datetime:Y-m-d H:i:s',
        'last_check_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 当前连接记录
     *
     * 优先取已连接那条；从未授权过（status=0）也返回最新一条，
     * 这样「保存了官网地址与凭据、还没走授权」的状态也能读出来。
     */
    public static function current(): ?self
    {
        return static::where('status', self::STATUS_CONNECTED)->orderByDesc('id')->first()
            ?? static::orderByDesc('id')->first();
    }

    /**
     * 读取客户端密钥
     */
    public function getClientSecret(): string
    {
        return $this->decrypt($this->getRawOriginal('client_secret'));
    }

    public function setClientSecret(string $secret): void
    {
        $this->attributes['client_secret'] = $secret === '' ? null : Crypt::encryptString($secret);
    }

    /**
     * 读取访问令牌
     */
    public function getAccessToken(): string
    {
        return $this->decrypt($this->getRawOriginal('access_token'));
    }

    public function setAccessToken(string $token): void
    {
        $this->attributes['access_token'] = $token === '' ? null : Crypt::encryptString($token);
    }

    /**
     * 令牌是否可用（未过期、状态连接）
     */
    public function tokenUsable(): bool
    {
        if ($this->status !== self::STATUS_CONNECTED || $this->getAccessToken() === '') {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    protected function decrypt(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
