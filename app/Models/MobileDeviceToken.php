<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileDeviceToken extends Model
{
    protected $table = 'mobile_device_tokens';

    protected $fillable = [
        'guard',
        'authenticatable_id',
        'token',
        'platform',
        'device_name',
        'is_active',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'authenticatable_id' => 'integer',
            'is_active'          => 'boolean',
            'last_seen_at'       => 'datetime',
        ];
    }

    public static function registerOrUpdate(
        string $guard,
        int $authenticatableId,
        string $token,
        string $platform = 'android',
        ?string $deviceName = null
    ): self {
        return static::updateOrCreate(
            ['token' => trim($token)],
            [
                'guard'              => $guard,
                'authenticatable_id' => $authenticatableId,
                'platform'           => in_array($platform, ['ios', 'android'], true) ? $platform : 'android',
                'device_name'        => $deviceName ? mb_substr(trim($deviceName), 0, 120) : null,
                'is_active'          => true,
                'last_seen_at'       => now(),
            ]
        );
    }

    public static function deactivateToken(string $token): void
    {
        static::where('token', trim($token))->update(['is_active' => false]);
    }
}
