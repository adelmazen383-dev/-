<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurePasswordResetToken extends Model
{
    public const TTL_MINUTES = 15;
    public const TOKEN_BYTES = 32; // 256 bits -> 64 hex chars

    protected $table = 'secure_password_reset_tokens';

    public $timestamps = false;

    protected $fillable = [
        'guard',
        'authenticatable_id',
        'email_hash',
        'token_hash',
        'ip_address',
        'expires_at',
        'used_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at'    => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public static function hashRawToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public static function hashEmail(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public function isExpired(): bool
    {
        return ! $this->expires_at || $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && ! $this->isExpired();
    }

    public static function purgeExpired(): int
    {
        return static::where('expires_at', '<', now())
            ->orWhere(function ($q) {
                $q->whereNotNull('used_at')
                    ->where('used_at', '<', now()->subHours(24));
            })
            ->delete();
    }
}
