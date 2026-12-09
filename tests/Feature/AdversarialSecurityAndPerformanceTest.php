<?php

namespace Tests\Feature;

use App\Jobs\ProcessPasswordResetRequestJob;
use App\Mail\SecurePasswordResetMail;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\SecurePasswordResetToken;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\ProviderDocumentService;
use App\Services\SecurePasswordResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdversarialSecurityAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function makeProvider(array $overrides = []): ServiceProvider
    {
        return ServiceProvider::create(array_merge([
            'name'                   => 'مقدم خدمة أمان',
            'business_name'          => 'مؤسسة الأمان',
            'email'                  => 'sec-prov-' . uniqid() . '@example.com',
            'phone'                  => '055' . random_int(1000000, 9999999),
            'password'               => 'InitialPass#2026',
            'service_type'           => 'serviced_suites',
            'city'                   => 'الرياض',
            'national_id_number'     => '1098765432',
            'bank_name'              => 'الراجحي',
            'bank_account_name'      => 'مقدم خدمة أمان',
            'iban'                   => 'SA0380000000608010167519',
            'is_active'              => true,
            'approval_status'        => 'approved',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now()->subDay(),
            'subscription_ends_at'   => now()->addMonth(),
        ], $overrides));
    }

    /**
     * MANDATORY TEST 1 — Enumeration & Timing Parity Test
     * Proves identical HTTP 200 status, identical response body, queued background dispatch,
     * and statistically matching surface latency for existing vs. non-existing emails.
     */
    public function test_1_forgot_password_enumeration_and_timing_parity_for_both_guards(): void
    {
        Queue::fake();

        $admin    = User::factory()->create(['email' => 'real-admin@thiqa.me']);
        $provider = $this->makeProvider(['email' => 'real-provider@thiqa.me']);

        // Warm up routing/container once
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])
            ->postJson(route('password.email'), ['email' => 'warmup@thiqa.me'])
            ->assertOk();

        // A. Admin endpoint (/forgot-password) — existing vs non-existing
        $t0 = hrtime(true);
        $existingAdminRes = $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])
            ->postJson(route('password.email'), ['email' => $admin->email]);
        $existingAdminMs = (hrtime(true) - $t0) / 1e6;

        $t1 = hrtime(true);
        $missingAdminRes = $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.2'])
            ->postJson(route('password.email'), ['email' => 'does-not-exist-admin@thiqa.me']);
        $missingAdminMs = (hrtime(true) - $t1) / 1e6;

        $existingAdminRes->assertStatus(200);
        $missingAdminRes->assertStatus(200);
        $this->assertSame($existingAdminRes->getContent(), $missingAdminRes->getContent());
        $this->assertSame(SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE, $existingAdminRes->json('message'));
        $this->assertLessThan(150.0, abs($existingAdminMs - $missingAdminMs));

        // B. Provider endpoint (/provider/forgot-password) — existing vs non-existing
        $t2 = hrtime(true);
        $existingProvRes = $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.1'])
            ->postJson(route('provider.password.otp.send'), ['email' => $provider->email]);
        $existingProvMs = (hrtime(true) - $t2) / 1e6;

        $t3 = hrtime(true);
        $missingProvRes = $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.2'])
            ->postJson(route('provider.password.otp.send'), ['email' => 'does-not-exist-prov@thiqa.me']);
        $missingProvMs = (hrtime(true) - $t3) / 1e6;

        $existingProvRes->assertStatus(200);
        $missingProvRes->assertStatus(200);
        $this->assertSame($existingProvRes->getContent(), $missingProvRes->getContent());
        $this->assertLessThan(150.0, abs($existingProvMs - $missingProvMs));

        // Both existing and non-existing requests were offloaded asynchronously to the Queue
        Queue::assertPushed(ProcessPasswordResetRequestJob::class, 5);
    }

    /**
     * MANDATORY TEST 2 — 100-Request Rate Limiter Stress Test
     * Proves distributed cache-backed limits:
     * - Forgot Password: max 3/hr per email AND max 10/hr per IP
     * - Login: max 5/15m per account+IP
     */
    public function test_2_rate_limiter_stress_test_100_consecutive_requests(): void
    {
        Queue::fake();

        // A. 100 consecutive requests to Forgot Password for the SAME email -> strictly 3 allowed, 97 blocked (429)
        $allowedEmail = 0;
        $blockedEmail = 0;
        for ($i = 1; $i <= 100; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.' . (($i % 200) + 1)])
                ->postJson(route('password.email'), ['email' => 'victim@thiqa.me']);
            if ($res->getStatusCode() === 200) {
                $allowedEmail++;
            } elseif ($res->getStatusCode() === 429) {
                $blockedEmail++;
            }
        }
        $this->assertSame(3, $allowedEmail, 'Expected strictly 3/hr per email');
        $this->assertSame(97, $blockedEmail, 'Expected remaining 97 requests to be blocked with 429');

        // B. 25 consecutive requests from the SAME IP across distinct emails -> strictly 10 allowed, 15 blocked (429)
        $allowedIp = 0;
        $blockedIp = 0;
        for ($i = 1; $i <= 25; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '10.2.9.9'])
                ->postJson(route('provider.password.otp.send'), ['email' => "unique{$i}@thiqa.me"]);
            if ($res->getStatusCode() === 200) {
                $allowedIp++;
            } elseif ($res->getStatusCode() === 429) {
                $blockedIp++;
            }
        }
        $this->assertSame(10, $allowedIp, 'Expected strictly 10/hr per IP');
        $this->assertSame(15, $blockedIp, 'Expected remaining 15 requests from same IP to return 429');

        // C. 100 consecutive Login attempts for same account+IP -> strictly 5 processed, 95 blocked (429)
        $processedLogin = 0;
        $blockedLogin   = 0;
        for ($i = 1; $i <= 100; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '10.2.8.8'])
                ->post(route('login'), [
                    'email'    => 'bruteforce@thiqa.me',
                    'password' => 'WrongPassword#123',
                ]);
            if ($res->getStatusCode() === 429) {
                $blockedLogin++;
            } else {
                $processedLogin++;
            }
        }
        $this->assertSame(5, $processedLogin, 'Expected strictly 5 login attempts per 15 minutes');
        $this->assertSame(95, $blockedLogin, 'Expected remaining 95 login attempts to return 429');
    }

    /**
     * MANDATORY TEST 3 — 256-Bit Hashed Token, 15-Min TTL, Single-Use, Cron Cleanup,
     * Argon2id Hashing & Atomic Global Session Revocation Verification.
     */
    public function test_3_token_hardening_argon2id_cron_purge_and_global_session_revocation(): void
    {
        Mail::fake();

        $provider = $this->makeProvider([
            'email'           => 'hijacked-provider@thiqa.me',
            'password'        => 'OldCompromised#1',
            'remember_token'  => 'old-remember-token-1234567890',
            'session_version' => 1,
        ]);

        // 1. Dispatch & execute async job (testing worker path end-to-end)
        $job = new ProcessPasswordResetRequestJob('provider', $provider->email, '10.3.3.3');
        $job->handle(app(SecurePasswordResetService::class));

        $capturedUrl = null;
        Mail::assertSent(SecurePasswordResetMail::class, function (SecurePasswordResetMail $mail) use ($provider, &$capturedUrl) {
            $capturedUrl = $mail->resetUrl;
            return $mail->hasTo($provider->email) && $mail->ttlMinutes === 15;
        });

        $rawToken = basename((string) parse_url((string) $capturedUrl, PHP_URL_PATH));
        // 32 bytes CSPRNG = 64 hex characters (256 bits)
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $rawToken);

        // Plaintext raw token MUST NEVER exist in database; ONLY its SHA-256 hash is stored
        $this->assertDatabaseMissing('secure_password_reset_tokens', ['token_hash' => $rawToken]);
        $expectedHash = hash('sha256', $rawToken);
        $tokenRow = SecurePasswordResetToken::where('token_hash', $expectedHash)->firstOrFail();
        $this->assertTrue($tokenRow->expires_at->lessThanOrEqualTo(now()->addMinutes(16)));
        $this->assertTrue($tokenRow->expires_at->greaterThan(now()->addMinutes(13)));

        // 2. Verify expired tokens are rejected & purged by scheduled Cron command
        $expiredRaw = bin2hex(random_bytes(32));
        $expiredRow = SecurePasswordResetToken::create([
            'guard'              => 'provider',
            'authenticatable_id' => $provider->id,
            'email_hash'         => SecurePasswordResetToken::hashEmail($provider->email),
            'token_hash'         => SecurePasswordResetToken::hashRawToken($expiredRaw),
            'expires_at'         => now()->subMinute(),
            'created_at'         => now()->subMinutes(16),
        ]);
        $this->postJson(route('provider.password.reset.submit'), [
            'token'                 => $expiredRaw,
            'password'              => 'ShouldFail#12345',
            'password_confirmation' => 'ShouldFail#12345',
        ])->assertStatus(422);

        Artisan::call('auth:purge-expired-reset-tokens');
        $this->assertDatabaseMissing('secure_password_reset_tokens', ['id' => $expiredRow->id]);
        $this->assertDatabaseHas('secure_password_reset_tokens', ['id' => $tokenRow->id]);

        // 3. Victim completes password reset with the valid 256-bit token
        $this->postJson(route('provider.password.reset.submit'), [
            'token'                 => $rawToken,
            'password'              => 'BrandNewArgon2#99',
            'password_confirmation' => 'BrandNewArgon2#99',
        ])->assertOk();

        $provider->refresh();

        // Password MUST be hashed with Argon2id
        $this->assertSame('argon2id', Hash::info($provider->getRawOriginal('password'))['algoName']);
        $this->assertTrue(Hash::check('BrandNewArgon2#99', $provider->password));

        // Remember token rotated & session_version incremented atomically (1 -> 2)
        $this->assertNotSame('old-remember-token-1234567890', $provider->remember_token);
        $this->assertSame(2, $provider->session_version);

        // 4. Single-use enforcement: reusing the exact same token MUST FAIL (422)
        $this->postJson(route('provider.password.reset.submit'), [
            'token'                 => $rawToken,
            'password'              => 'ReusedAttempt#99',
            'password_confirmation' => 'ReusedAttempt#99',
        ])->assertStatus(422);

        // 5. Global Session Revocation: an attacker holding a stale session (session_version = 1)
        //    is IMMEDIATELY kicked out and redirected to /login on their very next request!
        $this->actingAs($provider, 'provider')
            ->withSession(['auth_provider_session_version' => 1])
            ->get(route('provider.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest('provider');

        // 6. Verify legacy Bcrypt user can still log in seamlessly and is upgraded to Argon2id
        $legacyProvider = $this->makeProvider([
            'email' => 'legacy-bcrypt@thiqa.me',
        ]);
        DB::table('service_providers')
            ->where('id', $legacyProvider->id)
            ->update(['password' => Hash::driver('bcrypt')->make('LegacyPass#2026')]);

        $this->assertSame('bcrypt', Hash::info($legacyProvider->fresh()->getRawOriginal('password'))['algoName']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.3.9.9'])
            ->post(route('login'), [
                'email'    => 'legacy-bcrypt@thiqa.me',
                'password' => 'LegacyPass#2026',
            ])
            ->assertRedirect(route('provider.dashboard'));

        $this->assertSame('argon2id', Hash::info($legacyProvider->fresh()->getRawOriginal('password'))['algoName']);
    }

    /**
     * MANDATORY TEST 4 — Server-Side Validation & Price/Privilege Tampering Test
     * Proves direct API requests with tampered price/amount/plan/approval_status fail safely.
     */
    public function test_4_server_side_validation_and_price_tampering_rejection(): void
    {
        $provider = $this->makeProvider();

        // Tampered zero & negative amounts rejected (422)
        foreach ([0, -5, -9999, 'NaN'] as $bad) {
            $this->actingAs($provider, 'provider')
                ->postJson(route('provider.invoices.store'), [
                    'customer_name'  => 'عميل اختبار',
                    'customer_phone' => '0551234567',
                    'title'          => 'خدمة اختبار',
                    'amount'         => $bad,
                    'agreed_amount'  => $bad,
                ])
                ->assertStatus(422);
        }

        // Tampered subscription checkout (forged amount=0 or invalid plan) rejected server-side
        $this->actingAs($provider, 'provider')
            ->postJson(route('provider.subscription.checkout'), [
                'plan_months'    => 1,
                'payment_method' => 'standard',
                'amount'         => 0,
            ])
            ->assertStatus(422);

        // Registration privilege escalation attempt (as unauthenticated guest):
        // client sends approval_status='approved' & subscription_status='active'
        auth('provider')->logout();
        Storage::fake('local');
        $this->post(route('provider.register.submit'), [
            'name'                  => 'مخترق اختباري',
            'business_name'         => 'نشاط اختباري',
            'email'                 => 'tamper-reg@example.com',
            'phone'                 => '0558887766',
            'national_id_number'    => '1099887766',
            'commercial_register'   => 'FL-99887766',
            'service_type'          => 'other',
            'custom_service_name'   => 'استشارات',
            'service_description'   => 'وصف الخدمة الاختبارية بالكامل',
            'bank_name'             => 'الراجحي',
            'bank_account_name'     => 'مخترق اختباري',
            'iban'                  => 'SA0380000000608010167519',
            'legal_accepted'        => '1',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id.png', 200, 200),
            'commercial_doc'        => UploadedFile::fake()->createWithContent('cr.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
            // Forged privileged fields injected by attacker:
            'approval_status'       => 'approved',
            'subscription_status'   => 'active',
            'wallet_balance'        => 999999,
        ])->assertRedirect(route('provider.dashboard'));

        $created = ServiceProvider::where('email', 'tamper-reg@example.com')->firstOrFail();
        $this->assertSame('pending', $created->approval_status);
        $this->assertSame('inactive', $created->subscription_status);
        $this->assertEquals(0.0, (float) $created->wallet_balance);
    }

    /**
     * TEST 5 — Performance, Zero-N+1, WebP Compression, Streaming CSV & Zero-Secret Frontend Verification.
     */
    public function test_5_performance_webp_zero_n_plus_1_streaming_csv_and_no_frontend_secrets(): void
    {
        // 1. Verify optimized WebP static assets exist and are significantly smaller than raw PNGs
        $this->assertFileExists(public_path('images/image.webp'));
        $this->assertFileExists(public_path('images/thiqa-gold-logo.webp'));
        $this->assertLessThan(filesize(public_path('images/image.png')) / 5, filesize(public_path('images/image.webp')));

        // 2. Verify uploaded JPG/PNG images are automatically compressed to WebP
        Storage::fake('local');
        $bigImg     = UploadedFile::fake()->image('raw_photo.jpg', 1800, 1200);
        $storedWebp = ProviderDocumentService::store($bigImg, 'perf-docs', 'kyc');
        $this->assertStringEndsWith('.webp', $storedWebp);
        $webpBytes = Storage::disk('local')->get($storedWebp);
        $this->assertStringStartsWith('RIFF', $webpBytes);
        $this->assertStringContainsString('WEBP', substr($webpBytes, 0, 16));

        // 3. Verify zero secret API keys appear in built frontend assets
        $buildDir = public_path('build/assets');
        if (is_dir($buildDir)) {
            foreach (glob($buildDir . '/*') as $asset) {
                $content = (string) file_get_contents($asset);
                $this->assertStringNotContainsString('TELR_AUTH_KEY', $content);
                $this->assertStringNotContainsString('TAMARA_API_TOKEN', $content);
                $this->assertStringNotContainsString('TAMARA_NOTIFICATION_TOKEN', $content);
                $this->assertStringNotContainsString('sk_live_', $content);
            }
        }

        // 4. Verify DashboardController executes single-pass aggregates (zero 12-query loop) + caches cleanly
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $firstLoadQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $cachedLoadQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(12, $firstLoadQueries, 'Dashboard first load should avoid N+1 loops');
        $this->assertLessThan($firstLoadQueries, $cachedLoadQueries, 'Second dashboard load should hit cache');

        // 5. Verify ExportController streams CSV and neutralizes formula injection (=CMD...)
        $customer = Customer::create([
            'name'        => '=CMD("calc")',
            'national_id' => '1099887766',
            'phone'       => '0551110000',
            'type'        => 'lessee',
        ]);
        $csvRes = $this->actingAs($admin)->get(route('export.customers'));
        $csvRes->assertOk();
        $csvBody = $csvRes->streamedContent();
        $this->assertStringContainsString("'=CMD", $csvBody);
    }
}
