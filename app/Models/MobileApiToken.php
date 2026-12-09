<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileApiToken extends Model
{
    public const TOKEN_BYTES = 32; // 256-bit entropy -> 64 hex chars
    public const TTL_DAYS    = 30;

    protected $table = 'mobile_api_tokens';

    protected $fillable = [
        'guard',
        'authenticatable_id',
        'token_hash',
        'session_version_snapshot',
        'device_name',
        'platform',
        'ip_address',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'authenticatable_id'       => 'integer',
            'session_version_snapshot' => 'integer',
            'last_used_at'             => 'datetime',
            'expires_at'               => 'datetime',
            'revoked_at'               => 'datetime',
        ];
    }

    public static function hashPlainToken(string $plainToken): string
    {
        return hash('sha256', trim($plainToken));
    }

    /**
     * Issue a new cryptographically secure 256-bit Bearer token.
     * Plaintext token is returned ONCE in memory and NEVER stored in the database.
     *
     * @return array{plain_text: string, model: self}
     */
    public static function issueFor(
        string $guard,
        User|ServiceProvider $account,
        ?string $deviceName = null,
        ?string $platform = null,
        ?string $ip = null
    ): array {
        $plain = 'thq_' . bin2hex(random_bytes(self::TOKEN_BYTES));
        $hash  = self::hashPlainToken($plain);

        $model = static::create([
            'guard'                    => $guard,
            'authenticatable_id'       => $account->id,
            'token_hash'               => $hash,
            'session_version_snapshot' => (int) ($account->session_version ?? 1),
            'device_name'              => $deviceName ? mb_substr(trim($deviceName), 0, 120) : null,
            'platform'                 => in_array($platform, ['ios', 'android', 'web'], true) ? $platform : null,
            'ip_address'               => $ip,
            'last_used_at'             => now(),
            'expires_at'               => now()->addDays(self::TTL_DAYS),
        ]);

        return [
            'plain_text' => $plain,
            'model'      => $model,
        ];
    }

    public static function findActiveByPlainToken(string $plainToken): ?self
    {
        $trimmed = trim($plainToken);
        if (strlen($trimmed) < 32 || strlen($trimmed) > 128) {
            return null;
        }

        $hash  = self::hashPlainToken($trimmed);
        $token = static::where('token_hash', $hash)
            ->whereNull('revoked_at')
            ->first();

        if (! $token || ! hash_equals($token->token_hash, $hash)) {
            return null;
        }

        if (! $token->expires_at || $token->expires_at->isPast()) {
            return null;
        }

        return $token;
    }

    public function resolveAccount(): User|ServiceProvider|null
    {
        return $this->guard === 'provider'
            ? ServiceProvider::find($this->authenticatable_id)
            : User::find($this->authenticatable_id);
    }

    public function revoke(): void
    {
        if ($this->revoked_at === null) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }

    public static function revokeAllFor(string $guard, int $authenticatableId, ?int $exceptTokenId = null): int
    {
        $query = static::where('guard', $guard)
            ->where('authenticatable_id', $authenticatableId)
            ->whereNull('revoked_at');

        if ($exceptTokenId !== null) {
            $query->where('id', '!=', $exceptTokenId);
        }

        return $query->update(['revoked_at' => now()]);
    }
}
