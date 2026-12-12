<?php

namespace Tests\Feature;

use App\Jobs\RetryAttendanceCodeWhatsAppJob;
use App\Mail\AdminWhatsAppAlertMail;
use App\Models\ProviderInvoice;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Models\WhatsAppMessageLog;
use App\Services\ProviderAccountDeletionService;
use App\Services\ProviderAttendanceService;
use App\Services\WhatsAppConfigService;
use App\Services\WhatsAppHealthMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProviderAttendanceVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        ProviderAttendanceService::$lastTestingCode    = null;
        ProviderAttendanceService::$lastTestingMessage = null;

        config([
            'services.telr.store_id'             => '36090',
            'services.telr.auth_key'             => 'test-telr-auth-key',
            'services.telr.test_mode'            => '1',
            'services.tamara.api_url'            => 'https://api-sandbox.tamara.co',
            'services.tamara.api_token'          => 'test-tamara-token',
            'services.tamara.notification_token' => 'test-tamara-notif-secret',
        ]);

        WhatsAppConfigService::saveSettings([
            'default_country_code' => '966',
            'local_bridge_url'     => 'http://127.0.0.1:3001',
            'local_bridge_secret'  => 'test-gateway-secret-123456',
            'message_template'     => WhatsAppConfigService::defaultTemplate(),
        ]);
    }

    private function createAdmin(): User
    {
        $role  = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }

    private function createActiveProvider(array $overrides = []): ServiceProvider
    {
        return ServiceProvider::create(array_merge([
            'name'                   => 'أحمد الحربي',
            'business_name'          => 'نخبة التنسيق',
            'email'                  => 'att-provider@example.com',
            'phone'                  => '0551112233',
            'password'               => 'Password123!',
            'service_type'           => 'coordination',
            'service_description'    => 'تنسيق مناسبات وحفلات راقية',
            'bank_name'              => 'الراجحي',
            'bank_account_name'      => 'أحمد الحربي',
            'iban'                   => 'SA0380000000608010167519',
            'is_active'              => true,
            'approval_status'        => 'approved',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
            'wallet_balance'         => 0.00,
        ], $overrides));
    }

    public function test_full_pay_first_then_verify_code_workflow_holds_money_until_code_entered_with_zero_provider_leakage(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createActiveProvider();

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response([
                'ok'         => true,
                'message_id' => 'WA-BRIDGE-001',
                'to'         => '966559876543',
            ], 200),
            'https://secure.telr.com/gateway/order.json' => Http::response([
                'order' => ['status' => ['code' => 3, 'text' => 'Authorised']],
            ], 200),
        ]);

        // 1. Provider creates an invoice -> system auto-generates 6-digit code and dispatches directly via built-in gateway
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'خالد العتيبي',
                'customer_phone' => '0559876543',
                'title'          => 'باقة تنسيق قاعة',
                'agreed_amount'  => 1500,
                'amount'         => 1500,
                'payment_method' => 'all',
            ])
            ->assertRedirect();

        $invoice    = $provider->invoices()->firstOrFail();
        $secretCode = ProviderAttendanceService::$lastTestingCode;
        $msgBody    = (string) ProviderAttendanceService::$lastTestingMessage;

        $this->assertTrue($invoice->requiresAttendanceVerification());
        $this->assertFalse($invoice->isAttendanceVerified());
        $this->assertNotNull($invoice->attendance_code_hash);
        $this->assertSame('sent', $invoice->attendance_code_delivery_status);
        $this->assertSame('whatsapp_local_bridge', $invoice->attendance_code_channel);
        $this->assertSame('WA-BRIDGE-001', $invoice->attendance_code_message_id);

        $this->assertNotNull($secretCode);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $secretCode);
        $this->assertStringContainsString($secretCode, $msgBody);
        $this->assertStringNotContainsString('/p-pay/', $msgBody);

        // WhatsApp log records delivery cleanly WITHOUT storing raw/encrypted code
        $log = WhatsAppMessageLog::where('provider_invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame('966559876543', $log->recipient_phone);
        $this->assertSame('sent', $log->status);
        $this->assertSame('local_bridge', $log->driver);
        $this->assertSame('system_auto', $log->triggered_by);
        $this->assertNull($log->sandbox_code_enc);
        $this->assertNull($log->message_preview_enc);

        // 2. ZERO LEAKAGE CHECK: Provider pages, public payment page, and Admin pages NEVER leak the secret code
        $this->assertArrayNotHasKey('attendance_code_hash', $invoice->toArray());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.show', $invoice))
            ->assertOk()
            ->assertDontSee($secretCode)
            ->assertSee('تأكيد حضور مقدم الخدمة للعميل');

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.index'))
            ->assertOk()
            ->assertDontSee($secretCode);

        $this->get(route('provider-pay.show', $invoice->public_token))
            ->assertOk()
            ->assertDontSee($secretCode)
            ->assertSee('حماية العميل');

        // 3. Customer pays via Telr -> invoice becomes PAID, but money stays HELD (wallet_balance remains 0.00!)
        $invoice->update(['telr_order_ref' => 'TELR-ATT-001', 'payment_method' => 'standard']);

        $this->get(route('provider-pay.telr.callback', [
            'invoice' => $invoice->invoice_number,
            'status'  => 'success',
        ]))->assertRedirect(route('provider-pay.show', $invoice->public_token));

        $invoice->refresh();
        $provider->refresh();

        $this->assertTrue($invoice->isPaid());
        $this->assertFalse($invoice->isWalletCredited());
        $this->assertTrue($invoice->isAmountHeld());
        $this->assertEquals(1500.00, $invoice->heldAmount());
        $this->assertEquals(0.00, (float) $provider->wallet_balance);
        $this->assertEquals(0.00, (float) $provider->total_earned);
        $this->assertEquals(1500.00, $provider->heldBalance());
        $this->assertDatabaseCount('provider_wallet_transactions', 0);

        // Wallet page shows held amount clearly and Admin cannot settle 0.00 wallet
        $this->actingAs($provider, 'provider')
            ->get(route('provider.wallet'))
            ->assertOk()
            ->assertSee('المبالغ المعلقة')
            ->assertSee('1,500.00')
            ->assertDontSee($secretCode);

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.wallet.settle', $provider), ['settle_mode' => 'full'])
            ->assertSessionHas('error');

        // Provider account deletion blocked while funds are held
        $delResult = app(ProviderAccountDeletionService::class)->execute($provider, 'Password123!');
        $this->assertFalse($delResult['ok']);
        $this->assertSame('unsettled_held_balance', $delResult['code']);

        // 4. Wrong code rejected; money stays held
        $wrongCode = $secretCode === '111111' ? '222222' : '111111';
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $wrongCode,
            ])
            ->assertSessionHasErrors('verification_code');

        $this->assertEquals(0.00, (float) $provider->fresh()->wallet_balance);
        $this->assertEquals(1500.00, $provider->fresh()->heldBalance());

        // 5. Provider enters correct code using Arabic-Indic numerals -> atomically releases 1,500.00 to wallet!
        $arabicCode = str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            $secretCode
        );

        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $arabicCode,
            ])
            ->assertSessionHas('success');

        $invoice->refresh();
        $provider->refresh();

        $this->assertTrue($invoice->isAttendanceVerified());
        $this->assertTrue($invoice->isWalletCredited());
        $this->assertFalse($invoice->isAmountHeld());
        $this->assertEquals(0.00, $provider->heldBalance());
        $this->assertEquals(1500.00, (float) $provider->wallet_balance);
        $this->assertEquals(1500.00, (float) $provider->total_earned);
        $this->assertDatabaseCount('provider_wallet_transactions', 1);

        // 6. Replaying verification NEVER double-credits wallet
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $secretCode,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(1500.00, (float) $provider->fresh()->wallet_balance);
        $this->assertDatabaseCount('provider_wallet_transactions', 1);
    }

    public function test_verify_attendance_before_payment_credits_wallet_immediately_when_customer_pays(): void
    {
        $provider = $this->createActiveProvider([
            'email'        => 'photo-att@example.com',
            'phone'        => '0552223344',
            'service_type' => 'photography',
        ]);

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response([
                'ok'         => true,
                'message_id' => 'WA-BRIDGE-002',
                'to'         => '966501234567',
            ], 200),
            'https://api-sandbox.tamara.co/orders/tmr-att-001' => Http::response([
                'order_id' => 'tmr-att-001',
                'status'   => 'approved',
            ], 200),
            'https://api-sandbox.tamara.co/orders/tmr-att-001/authorise' => Http::response([
                'order_id'      => 'tmr-att-001',
                'status'        => 'authorised',
                'auto_captured' => true,
            ], 200),
        ]);

        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'   => 'سلمان الدوسري',
                'customer_phone'  => '0501234567',
                'title'           => 'جلسة تصوير VIP',
                'agreed_amount'   => 900,
                'amount'          => 900,
                'service_details' => ['session_type' => 'مناسبة'],
            ])
            ->assertRedirect();

        $invoice = $provider->invoices()->firstOrFail();
        $code    = ProviderAttendanceService::$lastTestingCode;

        // 1. Provider enters code BEFORE customer pays
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $code,
            ])
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertTrue($invoice->isAttendanceVerified());
        $this->assertFalse($invoice->isPaid());
        $this->assertEquals(0.00, (float) $provider->fresh()->wallet_balance);

        // 2. Customer pays via Tamara -> wallet credits immediately!
        $invoice->update(['payment_method' => 'tamara', 'tamara_order_id' => 'tmr-att-001']);

        $this->get(route('provider-pay.tamara.callback', [
            'token'   => $invoice->public_token,
            'status'  => 'success',
            'orderId' => 'tmr-att-001',
        ]))->assertRedirect(route('provider-pay.show', $invoice->public_token));

        $invoice->refresh();
        $provider->refresh();

        $this->assertTrue($invoice->isPaid());
        $this->assertTrue($invoice->isWalletCredited());
        $this->assertFalse($invoice->isAmountHeld());
        $this->assertEquals(900.00, (float) $provider->wallet_balance);
    }

    public function test_brute_force_lockout_cross_tenant_idor_and_admin_resend_and_override(): void
    {
        $admin     = $this->createAdmin();
        $providerA = $this->createActiveProvider(['email' => 'prov-a@example.com', 'phone' => '0551000001']);
        $providerB = $this->createActiveProvider(['email' => 'prov-b@example.com', 'phone' => '0551000002']);

        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response([
                'ok'         => true,
                'message_id' => 'WA-BRIDGE-003',
            ], 200),
        ]);

        $this->actingAs($providerA, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'عميل أ',
                'customer_phone' => '0553334444',
                'title'          => 'خدمة تنسيق',
                'agreed_amount'  => 600,
                'amount'         => 600,
            ])->assertRedirect();

        $invoice = $providerA->invoices()->firstOrFail();
        $oldCode = ProviderAttendanceService::$lastTestingCode;

        // Cross-tenant IDOR: Provider B cannot verify Provider A's invoice
        $this->actingAs($providerB, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $oldCode,
            ])->assertStatus(403);

        // Provider cannot access Admin WhatsApp settings
        $this->actingAs($providerA, 'provider')
            ->get(route('admin.providers.whatsapp.index'))
            ->assertRedirect(route('login'));

        // 5 consecutive wrong attempts trigger 15-minute lockout
        $wrong = $oldCode === '999999' ? '888888' : '999999';
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($providerA, 'provider')
                ->post(route('provider.invoices.verify-attendance', $invoice), [
                    'verification_code' => $wrong,
                ])->assertSessionHasErrors('verification_code');
        }

        $invoice->refresh();
        $this->assertTrue($invoice->isAttendanceLocked());

        // Even the correct code is blocked during lockout
        $this->actingAs($providerA, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $oldCode,
            ])->assertSessionHasErrors('verification_code');

        // Admin resends a fresh code (clears lockout & updates phone)
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.invoices.resend-attendance-code', $invoice), [
                'customer_phone' => '0556667777',
            ])->assertSessionHas('success');

        $invoice->refresh();
        $this->assertFalse($invoice->isAttendanceLocked());
        $this->assertSame('0556667777', $invoice->customer_phone);

        // Admin confirms payment -> amount is HELD until attendance verified
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.invoices.confirm-paid', $invoice), ['payment_method' => 'standard'])
            ->assertSessionHas('success');

        $this->assertTrue($invoice->fresh()->isAmountHeld());
        $this->assertEquals(0.00, (float) $providerA->fresh()->wallet_balance);

        // Admin override confirms attendance and releases held funds atomically
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.invoices.confirm-attendance', $invoice))
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertTrue($invoice->isAttendanceVerified());
        $this->assertSame($admin->id, $invoice->attendance_verified_by_admin_id);
        $this->assertTrue($invoice->isWalletCredited());
        $this->assertEquals(600.00, (float) $providerA->fresh()->wallet_balance);
    }

    public function test_built_in_whatsapp_gateway_settings_qr_status_saudi_only_validation_and_resilience(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createActiveProvider(['email' => 'bridge-wa@example.com', 'phone' => '0558889990']);

        // Admin settings page renders ONLY our built-in gateway (no UltraMsg / Meta / Webhook / Sandbox / Egypt clutter)
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.whatsapp.index'))
            ->assertOk()
            ->assertSee('ربط واتساب الإدارة بالمسح الضوئي')
            ->assertSee('+966 / 05xxxxxxxx')
            ->assertDontSee('UltraMsg')
            ->assertDontSee('Meta WhatsApp Cloud API')
            ->assertDontSee('Sandbox')
            ->assertDontSee('01xxxxxxxxx');

        // Admin saves settings
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.whatsapp.save'), [
                'local_bridge_url'     => 'http://127.0.0.1:3001',
                'local_bridge_secret'  => 'bridge-secret-xyz',
                'message_template'     => WhatsAppConfigService::defaultTemplate(),
            ])->assertSessionHas('success');

        Http::fake([
            'http://127.0.0.1:3001/status' => Http::response([
                'ok'              => true,
                'state'           => 'qr_ready',
                'qr_data_url'     => 'data:image/png;base64,iVBORw0KGgo=',
                'connected_phone' => null,
                'connected_name'  => null,
            ], 200),
            'http://127.0.0.1:3001/send' => Http::sequence()
                ->push(['ok' => true, 'message_id' => 'BAE5-SA-1', 'to' => '966551234567'], 200)
                ->push(['ok' => false, 'error' => 'بوابة الواتساب المدمجة غير متصلة حالياً.'], 503),
        ]);

        // Admin reads QR status; provider is blocked
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.providers.whatsapp.bridge-status'))
            ->assertOk()
            ->assertJsonPath('online', true)
            ->assertJsonPath('state', 'qr_ready');

        auth('web')->logout();
        $this->actingAs($provider, 'provider')
            ->get(route('admin.providers.whatsapp.bridge-status'))
            ->assertRedirect(route('login'));

        // Non-Saudi numbers MUST be rejected cleanly on invoice creation
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'رقم غير سعودي',
                'customer_phone' => '01153676772',
                'title'          => 'حجز جناح فاخر',
                'agreed_amount'  => 800,
                'amount'         => 800,
            ])->assertSessionHasErrors('customer_phone');

        // Saudi mobile written in Arabic-Indic digits (+966/05) auto-formats to 966551234567
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'فهد السبيعي',
                'customer_phone' => '٠٥٥١٢٣٤٥٦٧',
                'title'          => 'حجز جناح فاخر',
                'agreed_amount'  => 800,
                'amount'         => 800,
            ])->assertRedirect();

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:3001/send'
                && $request->hasHeader('X-Gateway-Secret', 'bridge-secret-xyz')
                && $request['to'] === '966551234567'
                && preg_match('/\*\d{6}\*/', (string) $request['message']) === 1;
        });

        $sentInv = $provider->invoices()->latest('id')->firstOrFail();
        $this->assertSame('0551234567', $sentInv->customer_phone);
        $this->assertSame('sent', $sentInv->attendance_code_delivery_status);
        $this->assertSame('BAE5-SA-1', $sentInv->attendance_code_message_id);

        // Graceful resilience: if gateway returns 503 disconnected, invoice STILL creates cleanly and logs error for Admin
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'ماجد السبيعي',
                'customer_phone' => '0507778889',
                'title'          => 'تنسيق استقبال',
                'agreed_amount'  => 500,
                'amount'         => 500,
            ])->assertRedirect();

        $failedInv = $provider->invoices()->latest('id')->firstOrFail();
        $this->assertSame('failed', $failedInv->attendance_code_delivery_status);
        $this->assertStringContainsString('غير متصلة', (string) $failedInv->attendance_code_delivery_error);
    }

    public function test_all_four_service_types_enforce_attendance_verification_and_hold_paid_funds(): void
    {
        Http::fake([
            'http://127.0.0.1:3001/send' => Http::response([
                'ok'         => true,
                'message_id' => 'WA-ALL-TYPES',
            ], 200),
        ]);

        foreach (['coordination', 'photography', 'serviced_suites', 'other'] as $idx => $type) {
            $prov = $this->createActiveProvider([
                'email'               => "alltype-{$idx}@example.com",
                'phone'               => "055700010{$idx}",
                'service_type'        => $type,
                'custom_service_name' => $type === 'other' ? 'خدمة ضيافة' : null,
                'property_kind'       => $type === 'serviced_suites' ? 'شقة' : null,
            ]);

            $this->actingAs($prov, 'provider')
                ->post(route('provider.invoices.store'), [
                    'customer_name'   => "عميل {$type}",
                    'customer_phone'  => "055900010{$idx}",
                    'title'           => "باقة {$type}",
                    'agreed_amount'   => 350,
                    'amount'          => 350,
                    'service_details' => $type === 'photography' ? ['session_type' => 'تصوير'] : [],
                ])->assertRedirect();

            $inv = $prov->invoices()->firstOrFail();
            $this->assertTrue($inv->requiresAttendanceVerification(), "Service type {$type} must require attendance verification.");
            $this->assertSame('sent', $inv->attendance_code_delivery_status);
        }
    }

    public function test_auto_retry_queue_and_scheduler_recover_transient_failure_and_alert_on_permanent_failure(): void
    {
        Mail::fake();
        Queue::fake();

        $admin    = $this->createAdmin();
        $provider = $this->createActiveProvider(['email' => 'retry-prov@example.com', 'phone' => '0554445566']);

        // Configure dedicated alert email
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.whatsapp.save'), [
                'local_bridge_url'   => 'http://127.0.0.1:3001',
                'alert_email'        => 'ops-alerts@thiqa.me',
                'overdue_held_hours' => 48,
                'message_template'   => WhatsAppConfigService::defaultTemplate(),
            ])->assertSessionHas('success');

        // 1. Transient 503 failure -> schedules RetryAttendanceCodeWhatsAppJob & sets next_retry_at
        Http::fake([
            'http://127.0.0.1:3001/send' => Http::sequence()
                ->push(['ok' => false, 'error' => 'انقطاع مؤقت بالبوابة'], 503)
                ->push(['ok' => true, 'message_id' => 'WA-RETRY-OK', 'to' => '966559998877'], 200)
                ->push(['ok' => false, 'error' => 'الرقم غير مسجل على واتساب'], 422),
        ]);

        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'تركي العتيبي',
                'customer_phone' => '0559998877',
                'title'          => 'تنسيق حفل',
                'agreed_amount'  => 700,
                'amount'         => 700,
            ])->assertRedirect();

        $invoice = $provider->invoices()->firstOrFail();
        $this->assertSame('failed', $invoice->attendance_code_delivery_status);
        $this->assertSame(0, (int) $invoice->attendance_code_retry_count);
        $this->assertNotNull($invoice->attendance_code_next_retry_at);
        $this->assertTrue($invoice->isPendingAutoRetry());

        Queue::assertPushed(RetryAttendanceCodeWhatsAppJob::class, function ($job) use ($invoice) {
            return $job->invoiceId === $invoice->id;
        });

        // Fast-forward retry timestamp and run scheduler command -> recovers automatically!
        $invoice->update(['attendance_code_next_retry_at' => now()->subSeconds(5)]);
        Artisan::call('whatsapp:retry-attendance-codes');

        $invoice->refresh();
        $this->assertSame('sent', $invoice->attendance_code_delivery_status);
        $this->assertSame(1, (int) $invoice->attendance_code_retry_count);
        $this->assertNull($invoice->attendance_code_next_retry_at);
        $this->assertSame('WA-RETRY-OK', $invoice->attendance_code_message_id);

        $retryLog = WhatsAppMessageLog::where('provider_invoice_id', $invoice->id)
            ->where('triggered_by', 'auto_retry')
            ->first();
        $this->assertNotNull($retryLog);
        $this->assertSame('sent', $retryLog->status);

        // Fresh retried code works for provider attendance verification
        $retriedCode = (string) ProviderAttendanceService::$lastTestingCode;
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.verify-attendance', $invoice), [
                'verification_code' => $retriedCode,
            ])->assertSessionHas('success');
        $this->assertTrue($invoice->fresh()->isAttendanceVerified());

        // 2. Permanent 422 failure (number not on WhatsApp) -> does NOT schedule retry, alerts Admin immediately via email!
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'عميل بدون واتساب',
                'customer_phone' => '0501119999',
                'title'          => 'حجز عادي',
                'agreed_amount'  => 400,
                'amount'         => 400,
            ])->assertRedirect();

        $permFailed = $provider->invoices()->latest('id')->firstOrFail();
        $this->assertSame('failed', $permFailed->attendance_code_delivery_status);
        $this->assertNull($permFailed->attendance_code_next_retry_at);

        Mail::assertSent(AdminWhatsAppAlertMail::class, function (AdminWhatsAppAlertMail $mail) use ($permFailed) {
            return $mail->hasTo('ops-alerts@thiqa.me')
                && $mail->alertType === 'delivery_failed'
                && str_contains($mail->alertTitle, $permFailed->invoice_number);
        });
    }

    public function test_gateway_disconnect_monitor_alerts_admin_with_throttling_and_top_banner(): void
    {
        Mail::fake();
        Cache::flush();

        $admin = $this->createAdmin();

        WhatsAppConfigService::saveSettings([
            'local_bridge_url'    => 'http://127.0.0.1:3001',
            'local_bridge_secret' => 'test-gateway-secret-123456',
            'alert_email'         => 'monitor@thiqa.me',
            'message_template'    => WhatsAppConfigService::defaultTemplate(),
        ]);

        Http::fake([
            'http://127.0.0.1:3001/status' => Http::response([
                'ok'         => true,
                'state'      => 'disconnected',
                'last_error' => 'تم فصل جلسة واتساب من الجوال.',
            ], 200),
        ]);

        // Run monitor command twice within the same hour -> sends exactly ONE alert email (anti-spam throttle)
        Artisan::call('whatsapp:monitor-health');
        Artisan::call('whatsapp:monitor-health');

        Mail::assertSent(AdminWhatsAppAlertMail::class, 1);
        Mail::assertSent(AdminWhatsAppAlertMail::class, function (AdminWhatsAppAlertMail $mail) {
            return $mail->hasTo('monitor@thiqa.me')
                && $mail->alertType === 'gateway_disconnected';
        });

        // Admin panel immediately shows the global red alert banner server-side with ZERO extra HTTP requests
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.dashboard'))
            ->assertOk()
            ->assertSee('تنبيه عاجل: بوابة الواتساب التلقائية غير متصلة حالياً!')
            ->assertSee('تم فصل جلسة واتساب من الجوال.');
    }

    public function test_overdue_held_balance_aging_monitor_filters_and_dispute_resolution(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createActiveProvider(['email' => 'overdue-prov@example.com', 'phone' => '0557776655']);

        // Create one overdue held invoice (paid 72h ago) and one recent held invoice (paid 5h ago)
        $overdueInvoice = ProviderInvoice::create([
            'service_provider_id'              => $provider->id,
            'service_type'                     => 'coordination',
            'customer_name'                    => 'عبدالله المتأخر',
            'customer_phone'                   => '0551230001',
            'title'                            => 'حفل متأخر التحقق',
            'amount'                           => 1250.00,
            'agreed_amount'                    => 1250.00,
            'total_payable'                    => 1250.00,
            'status'                           => 'paid',
            'paid_at'                          => now()->subHours(72),
            'attendance_verification_required' => true,
            'attendance_code_hash'             => 'dummy-hash-1',
            'attendance_code_delivery_status'  => 'sent',
        ]);

        $recentInvoice = ProviderInvoice::create([
            'service_provider_id'              => $provider->id,
            'service_type'                     => 'coordination',
            'customer_name'                    => 'فيصل الحديث',
            'customer_phone'                   => '0551230002',
            'title'                            => 'حفل حديث السداد',
            'amount'                           => 450.00,
            'agreed_amount'                    => 450.00,
            'total_payable'                    => 450.00,
            'status'                           => 'paid',
            'paid_at'                          => now()->subHours(5),
            'attendance_verification_required' => true,
            'attendance_code_hash'             => 'dummy-hash-2',
            'attendance_code_delivery_status'  => 'sent',
        ]);

        $this->assertTrue($overdueInvoice->isHeldOverdue(48));
        $this->assertFalse($recentInvoice->isHeldOverdue(48));
        $this->assertSame(1, ProviderInvoice::overdueHeldBalance(48)->count());

        // Dashboard shows overdue dispute panel and global alert banner
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.dashboard'))
            ->assertOk()
            ->assertSee('مبالغ معلقة متأخرة تتطلب متابعة وحسم')
            ->assertSee($overdueInvoice->invoice_number)
            ->assertSee('1,250.00');

        // Admin Invoices overdue_held filter shows ONLY the overdue invoice
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.invoices.index', ['attendance_status' => 'overdue_held']))
            ->assertOk()
            ->assertSee($overdueInvoice->invoice_number)
            ->assertDontSee($recentInvoice->invoice_number);

        // Admin Wallets & Invoice detail show overdue dispute indicators
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.wallets.index'))
            ->assertOk()
            ->assertSee('منها 1 متأخرة');

        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.invoices.show', $overdueInvoice))
            ->assertOk()
            ->assertSee('تنبيه متابعة نزاع');

        // Admin resolves dispute via confirm-attendance -> releases funds and clears overdue count!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.invoices.confirm-attendance', $overdueInvoice))
            ->assertSessionHas('success');

        $this->assertSame(0, ProviderInvoice::overdueHeldBalance(48)->count());
        $this->assertEquals(1250.00, (float) $provider->fresh()->wallet_balance);
    }

    public function test_mobile_api_v1_provider_and_admin_attendance_whatsapp_and_alerts_parity(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createActiveProvider(['email' => 'mob-parity@example.com', 'phone' => '0551237788']);

        $adminToken    = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password'])->json('token');
        $providerToken = $this->postJson('/api/v1/auth/login', ['email' => $provider->email, 'password' => 'Password123!'])->json('token');

        Http::fake([
            'http://127.0.0.1:3001/status' => Http::response([
                'ok'              => true,
                'state'           => 'connected',
                'connected_phone' => '966550000001',
                'connected_name'  => 'إدارة ثقة',
            ], 200),
            'http://127.0.0.1:3001/send' => Http::response([
                'ok'         => true,
                'message_id' => 'WA-MOB-001',
                'to'         => '966551112299',
            ], 200),
        ]);

        // 1. Mobile API rejects non-Saudi phone on invoice creation
        $this->withToken($providerToken)
            ->postJson('/api/v1/provider/invoices', [
                'customer_name'  => 'رقم دولي',
                'customer_phone' => '01220735077',
                'title'          => 'حجز',
                'amount'         => 500,
            ])->assertStatus(422)->assertJsonValidationErrors('customer_phone');

        // 2. Provider creates invoice via Mobile API -> auto-sends code; then mark paid (held)
        $createRes = $this->withToken($providerToken)
            ->postJson('/api/v1/provider/invoices', [
                'customer_name'  => 'راشد القحطاني',
                'customer_phone' => '0551112299',
                'title'          => 'تنسيق استقبال',
                'amount'         => 950,
            ])->assertStatus(201);

        $invId = (int) $createRes->json('invoice.id');
        $code  = (string) ProviderAttendanceService::$lastTestingCode;
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        // Mark paid 60h ago so it's both held & overdue
        ProviderInvoice::whereKey($invId)->update([
            'status'  => 'paid',
            'paid_at' => now()->subHours(60),
        ]);

        // Provider API held filter + wallet + dashboard show held balance and never leak code
        $this->withToken($providerToken)
            ->getJson('/api/v1/provider/invoices?status=held')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_amount_held', true)
            ->assertDontSee($code);

        $this->withToken($providerToken)
            ->getJson('/api/v1/provider/wallet')
            ->assertOk()
            ->assertJsonPath('summary.held_balance', 950)
            ->assertJsonCount(1, 'held_invoices');

        // 3. Admin Mobile API dashboard, wallets, overdue filter, and WhatsApp gateway settings endpoints
        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('providers_overview.overdue_held_count', 1)
            ->assertJsonCount(1, 'overdue_held_invoices');

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/wallets')
            ->assertOk()
            ->assertJsonPath('totals.held_count', 1)
            ->assertJsonPath('totals.overdue_held_count', 1)
            ->assertJsonCount(1, 'held_invoices');

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/settings/whatsapp')
            ->assertOk()
            ->assertJsonPath('whatsapp.driver', 'local_bridge')
            ->assertJsonPath('whatsapp.overdue_held_hours', 48);

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/settings/whatsapp/bridge-status')
            ->assertOk()
            ->assertJsonPath('online', true)
            ->assertJsonPath('state', 'connected');

        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/settings/whatsapp', [
                'local_bridge_url'   => 'http://127.0.0.1:3001',
                'alert_email'        => 'ops@thiqa.me',
                'overdue_held_hours' => 24,
                'message_template'   => WhatsAppConfigService::defaultTemplate(),
            ])->assertOk()->assertJsonPath('whatsapp.overdue_held_hours', 24);

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/settings/whatsapp/test', ['test_phone' => '0551112299'])
            ->assertOk()
            ->assertJsonPath('sent', true);

        // 4. Provider verifies attendance via Mobile API -> releases 950 SAR to wallet!
        $this->withToken($providerToken)
            ->postJson("/api/v1/provider/invoices/{$invId}/verify-attendance", [
                'verification_code' => $code,
            ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('released_to_wallet', true);

        $this->assertEquals(950.00, (float) $provider->fresh()->wallet_balance);
    }
}
