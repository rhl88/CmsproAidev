<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

class ModelUsage extends Model
{
    protected $table = 'app_cmspro_aidev_model_usages';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public $timestamps = true;

    protected $fillable = [
        'channel', 'period_type', 'period_key', 'request_count', 'token_count',
    ];

    protected $casts = [
        'request_count' => 'integer',
        'token_count' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 记录一次渠道请求用量（按小时/天两个周期累计）
     * 使用原子自增，避免并发下丢失计数
     */
    public static function recordUsage(string $channel, int $tokens = 0): void
    {
        if (empty($channel)) {
            return;
        }

        $now = time();
        $periods = [
            ['period_type' => 'hour', 'period_key' => date('YmdH', $now)],
            ['period_type' => 'day', 'period_key' => date('Ymd', $now)],
        ];

        foreach ($periods as $period) {
            $row = self::firstOrCreate(
                [
                    'channel' => $channel,
                    'period_type' => $period['period_type'],
                    'period_key' => $period['period_key'],
                ],
                [
                    'request_count' => 0,
                    'token_count' => 0,
                ]
            );

            // 原子自增，防止并发覆盖
            self::where('id', $row->id)
                ->increment('request_count', 1, ['token_count' => $row->token_count + $tokens]);
        }
    }

    /**
     * 查询指定渠道的当前周期用量
     * 返回：当日请求数 / 当日上限，当小时请求数 / 小时上限，当日Token
     */
    public static function channelUsage(string $channel, array $limits = []): array
    {
        $defaults = [
            'hour_limit' => 0,
            'day_limit' => 0,
        ];
        $limits = array_merge($defaults, $limits);

        $now = time();
        $hourKey = date('YmdH', $now);
        $dayKey = date('Ymd', $now);

        $hourRow = self::where('channel', $channel)
            ->where('period_type', 'hour')
            ->where('period_key', $hourKey)
            ->first();

        $dayRow = self::where('channel', $channel)
            ->where('period_type', 'day')
            ->where('period_key', $dayKey)
            ->first();

        return [
            'channel' => $channel,
            'hour_requests' => $hourRow ? (int) $hourRow->request_count : 0,
            'hour_limit' => (int) $limits['hour_limit'],
            'day_requests' => $dayRow ? (int) $dayRow->request_count : 0,
            'day_limit' => (int) $limits['day_limit'],
            'day_tokens' => $dayRow ? (int) $dayRow->token_count : 0,
        ];
    }
}
