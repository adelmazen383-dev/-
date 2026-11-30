<?php

namespace Tests\Feature;

use App\Http\Middleware\ForceHttps;
use App\Models\Invoice;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\ProviderDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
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
            'name'                => 'مقدم خدمة اختباري',
            'business_name'       => 'منشأة اختبارية',
            'email'               => 'provider-sec-' . uniqid() . '@example.com',
            'phone'               => '055' . random_int(1000000, 9999999),
            'password'            => 'SecretPass#2026',
            'service_type'        => 'serviced_suites',
            'city'                => 'جدة',
            'national_id_number'  => '1098765432',
            'bank_name'           => 'مصرف الراجحي',
            'bank_account_name'   => 'مقدم خدمة اختباري',
            'iban'                => 'SA0380000000608010167519',
            'is_active'           => true,
            'approval_status'     => 'approved',
            'subscription_status' => 'active',
            'subscription_starts_at' => now()->subDay(),
            'subscription_ends_at'   => now()->addMonth(),
        ], $overrides));
    }

    public function test_security_headers_are_enforced_without_conflicts(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);

        $permissions = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=()', $permissions);
        $this->assertStringContainsString('microphone=()', $permissions);
        $this->assertStringContainsString('geolocation=()', $permissions);

        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    public function test_force_https_middleware_redirects_http_in_production(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $middleware = new ForceHttps();
            $request    = Request::create('http://thiqa.me/login?ref=test', 'GET');
            $response   = $middleware->handle($request, fn () => response('ok'));

            $this->assertSame(301, $response->getStatusCode());
            $this->assertSame('https://thiqa.me/login?ref=test', $response->headers->get('Location'));
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_waf_blocks_sqli_xss_path_traversal_sensitive_probes_and_scanners(): void
    {
        // SQLi
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.1'])
            ->get('/verify?code=1+UNION+SELECT+password+FROM+users')
            ->assertStatus(400);

        // XSS
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.2'])
            ->get('/verify?code=<script>alert(1)</script>')
            ->assertStatus(400);

        // Path Traversal
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.3'])
            ->get('/verify?file=../../etc/passwd')
            ->assertStatus(400);

        // Sensitive File Probes
        foreach (['/.env', '/.git/config', '/wp-login.php', '/composer.json', '/phpmyadmin', '/storage/logs/laravel.log'] as $i => $probe) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.' . ($i + 1)])
                ->get($probe)
                ->assertStatus(403);
        }

        // Offensive Scanner User-Agent
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.9'])
            ->withHeader('User-Agent', 'sqlmap/1.7.11#stable')
            ->get('/login')
            ->assertStatus(403);
    }

    public function test_waf_auto_bans_ip_after_five_suspicious_attempts_and_redacts_passwords(): void
    {
        $capturedContexts = [];
        Log::shouldReceive('channel')->with('security')->andReturnSelf();
        Log::shouldReceive('warning')->andReturnUsing(function ($msg, $context = []) use (&$capturedContexts) {
            $capturedContexts[] = json_encode($context);
        });
        Log::shouldReceive('critical')->andReturnUsing(function ($msg, $context = []) use (&$capturedContexts) {
            $capturedContexts[] = json_encode($context);
        });

        $attackerIp = '10.99.99.99';

        // 4 suspicious requests including a secret password field that MUST be redacted
        for ($i = 1; $i <= 4; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
                ->post('/login', [
                    'email'    => 'hacker@test.com <script>alert(1)</script>',
                    'password' => 'SUPER_SECRET_RAW_PASSWORD_98765',
                ])
                ->assertStatus(400);
        }

        // 5th attempt triggers automatic 24-hour IP ban
        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->get('/verify?q=UNION+SELECT+1')
            ->assertStatus(403);

        // Subsequent benign request from the banned IP is rejected with 403
        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->get('/login')
            ->assertStatus(403);

        // Verify password was NEVER leaked in any security log entry
        $allLogs = implode("\n", $capturedContexts);
        $this->assertStringNotContainsString('SUPER_SECRET_RAW_PASSWORD_98765', $allLogs);
    }

    public function test_login_endpoint_enforces_rate_limiting(): void
    {
        $ip = '10.20.30.40';

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', [
                    'email'    => 'nonexistent@thiqa.me',
                    'password' => 'WrongPassword123',
                ])
                ->assertStatus(302);
        }

        // 6th attempt within 1 minute hits strict throttle:5,1 (429 Too Many Requests)
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', [
                'email'    => 'nonexistent@thiqa.me',
                'password' => 'WrongPassword123',
            ])
            ->assertStatus(429);
    }

    public function test_admin_routes_and_invoice_print_idor_are_locked_down(): void
    {
        $admin = User::factory()->create();

        $invoice = Invoice::create([
            'user_id'            => $admin->id,
            'invoice_number'     => 'INV-SEC-0001',
            'booking_card_token' => bin2hex(random_bytes(24)),
            'customer_name'      => 'عميل سري',
            'phone'              => '0551234567',
            'national_id'        => '1012345678',
            'apartment_number'   => '101',
            'agreed_amount'      => 1500,
            'amount'             => 1000,
            'deposit_amount'     => 500,
            'total_payable'      => 1575,
            'fee_percentage'     => 5,
            'fee_amount'         => 75,
            'payment_method'     => 'visa',
            'status'             => 'pending',
        ]);

        $protectedAdminUrls = [
            '/dashboard',
            '/invoices',
            '/invoices/' . $invoice->id . '/print',
            '/contracts',
            '/users',
            '/settings/payment',
            '/admin/service-providers',
            '/admin/service-providers/subscription-settings',
        ];

        // 1. Unauthenticated guests are redirected to login for every admin & ID-based print route
        foreach ($protectedAdminUrls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // 2. Authenticated ServiceProvider (isolated guard) CANNOT access ANY admin route or /invoices/{id}/print
        $provider = $this->makeProvider();
        foreach ($protectedAdminUrls as $url) {
            $this->actingAs($provider, 'provider')->get($url)->assertRedirect(route('login'));
        }

        // 3. Legitimate unguessable-token public invoice link works cleanly for customers
        $this->get(route('invoices.public', $invoice->booking_card_token))
            ->assertOk()
            ->assertSee('INV-SEC-0001');
    }

    public function test_payment_amount_tampering_middleware_rejects_invalid_amounts(): void
    {
        $provider = $this->makeProvider();

        foreach (['-50', '0', 'not-a-number', '9999999'] as $badAmount) {
            $this->actingAs($provider, 'provider')
                ->postJson(route('provider.invoices.store'), [
                    'amount' => $badAmount,
                ])
                ->assertStatus(422);

            $this->actingAs($provider, 'provider')
                ->postJson(route('provider.subscription.checkout'), [
                    'amount' => $badAmount,
                ])
                ->assertStatus(422);
        }

        $admin = User::factory()->create();
        $this->actingAs($admin)
            ->postJson(route('invoices.store'), [
                'amount' => '-100',
            ])
            ->assertStatus(422);
    }

    public function test_file_upload_security_blocks_malicious_payloads_and_oversized_files(): void
    {
        Storage::fake('local');

        // 1. Disguised PHP payload renamed to .jpg
        $phpShell = UploadedFile::fake()->createWithContent(
            'shell.jpg',
            '<?php echo "disguised-php-upload-test"; ?>'
        );
        try {
            ProviderDocumentService::store($phpShell, 'test-docs', 'id');
            $this->fail('Disguised PHP payload should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // 2. SVG/XSS script disguised as .png
        $svgXss = UploadedFile::fake()->createWithContent(
            'xss.png',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        try {
            ProviderDocumentService::store($svgXss, 'test-docs', 'id');
            $this->fail('Disguised SVG/XSS file should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // 3. Invalid fake PDF without %PDF- header
        $fakePdf = UploadedFile::fake()->createWithContent(
            'fake.pdf',
            'THIS IS NOT A REAL PDF DOCUMENT'
        );
        try {
            ProviderDocumentService::store($fakePdf, 'test-docs', 'license');
            $this->fail('Invalid fake PDF should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // 4. Oversized file (> 5 MB)
        $oversized = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');
        try {
            ProviderDocumentService::store($oversized, 'test-docs', 'huge');
            $this->fail('Oversized file (>5MB) should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        // 5. Legitimate PNG image succeeds and is automatically optimized to WebP on private local disk
        $validPng = UploadedFile::fake()->image('my../../evil.png', 200, 200);
        $storedPath = ProviderDocumentService::store($validPng, 'test-docs', 'national_id');
        $this->assertStringStartsWith('test-docs/national_id_', $storedPath);
        $this->assertStringEndsWith('.webp', $storedPath);
        $this->assertStringNotContainsString('..', $storedPath);
        Storage::disk('local')->assertExists($storedPath);

        // 6. Legitimate PDF succeeds
        $validPdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $storedPdf = ProviderDocumentService::store($validPdf, 'test-docs', 'license');
        $this->assertStringEndsWith('.pdf', $storedPdf);
        Storage::disk('local')->assertExists($storedPdf);
    }

    public function test_tamara_webhooks_reject_unsigned_and_forged_jwt_tokens(): void
    {
        config(['services.tamara.notification_token' => 'real-secret-signing-key']);

        $webhookRoutes = [
            route('payment.tamara.webhook'),
            route('provider-pay.tamara.webhook'),
            route('provider-sub-pay.tamara.webhook'),
        ];

        foreach ($webhookRoutes as $url) {
            // Missing token
            $this->postJson($url, ['order_id' => 'ord-1', 'event_type' => 'order_approved'])
                ->assertStatus(401);

            // Forged JWT token
            $this->withHeader('Authorization', 'Bearer forged.jwt.signature')
                ->postJson($url, ['order_id' => 'ord-1', 'event_type' => 'order_approved'])
                ->assertStatus(401);
        }
    }

    public function test_passwords_sessions_database_and_public_artifacts_are_hardened(): void
    {
        // 1. Session encryption enabled by default
        $this->assertTrue((bool) config('session.encrypt'));

        // 2. MySQL native prepared statements enforced (emulate prepares disabled)
        $mysqlOptions = config('database.connections.mysql.options', []);
        $this->assertArrayHasKey(\PDO::ATTR_EMULATE_PREPARES, $mysqlOptions);
        $this->assertFalse($mysqlOptions[\PDO::ATTR_EMULATE_PREPARES]);

        // 3. Passwords are hashed with Argon2id and hidden from serialization
        $provider = $this->makeProvider(['password' => 'StrongPass!987']);
        $this->assertNotSame('StrongPass!987', $provider->getRawOriginal('password'));
        $this->assertSame('argon2id', Hash::info($provider->getRawOriginal('password'))['algoName']);
        $this->assertTrue(Hash::check('StrongPass!987', $provider->getRawOriginal('password')));
        $this->assertArrayNotHasKey('password', $provider->toArray());

        // 4. No leftover public test contract screenshots exposed
        $this->assertFileDoesNotExist(public_path('images/test_contract_page.png'));
        $this->assertFileDoesNotExist(public_path('images/test_signed_contract.png'));
    }
}
