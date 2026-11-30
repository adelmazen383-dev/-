<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, \Spatie\Permission\Traits\HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'invoice_template',
    ];

    public function isSindi(): bool
    {
        return $this->invoice_template === 'sindi';
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'session_version' => 'integer',
        ];
    }

    /**
     * Atomically invalidate all active sessions and remember tokens across all devices.
     */
    public function revokeAllSessions(?string $exceptSessionId = null): void
    {
        $nextVersion = ((int) ($this->session_version ?? 1)) + 1;

        $this->forceFill([
            'session_version' => $nextVersion,
            'remember_token'  => \Illuminate\Support\Str::random(60),
        ])->save();

        if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
            $query = \Illuminate\Support\Facades\DB::table('sessions')
                ->where('user_id', $this->id);

            if ($exceptSessionId) {
                $query->where('id', '!=', $exceptSessionId);
            }

            $query->delete();
        }
    }
}
