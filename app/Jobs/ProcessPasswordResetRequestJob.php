<?php

namespace App\Jobs;

use App\Mail\SecurePasswordResetMail;
use App\Models\SecurePasswordResetToken;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\MailConfigService;
use App\Services\SecurePasswordResetService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Asynchronous password-reset lookup, 256-bit token issuance, and email delivery.
 * Decouples HTTP response timing from DB/SMTP latency (eliminating timing side-channels)
 * and automatically retries transient email failures with exponential backoff.
 */
class ProcessPasswordResetRequestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $guard,
        public readonly string $email,
        public readonly ?string $ipAddress = null,
    ) {
    }

    public function handle(SecurePasswordResetService $resetService): void
    {
        $normalized = strtolower(trim($this->email));

        $account = $this->guard === 'provider'
            ? ServiceProvider::whereRaw('LOWER(email) = ?', [$normalized])->first()
            : User::whereRaw('LOWER(email) = ?', [$normalized])->first();

        // Silently exit if account does not exist or is suspended (zero enumeration)
        if (! $account || ! $account->is_active) {
            return;
        }

        // Generate 256-bit CSPRNG token and store ONLY its SHA-256 hash
        $rawToken = $resetService->issueTokenForAccount(
            $this->guard,
            (int) $account->id,
            $account->email,
            $this->ipAddress
        );

        $resetUrl = $this->guard === 'provider'
            ? route('provider.password.reset.form', ['token' => $rawToken])
            : route('password.reset', ['token' => $rawToken]);

        if ($this->guard === 'provider') {
            MailConfigService::apply();
        }

        Mail::to($account->email)->send(new SecurePasswordResetMail(
            recipientName: (string) $account->name,
            resetUrl: $resetUrl,
            ttlMinutes: SecurePasswordResetToken::TTL_MINUTES,
        ));
    }

    public function failed(\Throwable $exception): void
    {
        Log::channel('security')->error('PASSWORD_RESET_EMAIL_JOB_FAILED', [
            'guard'      => $this->guard,
            'email_hash' => SecurePasswordResetToken::hashEmail($this->email),
            'error'      => $exception->getMessage(),
        ]);
    }
}
