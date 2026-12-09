<?php

namespace Tests\Feature;

use App\Mail\ProviderPasswordResetOtpMail;
use App\Models\ProviderInvoice;
use App\Models\ProviderPasswordOtp;
use App\Models\ProviderSubscription;
use App\Models\ServiceProvider;
use App\Services\MobilePushNotificationService;
use App\Services\ProviderSubscriptionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceProviderPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('local');

        config([
            'services.telr.store_id'            => '36090',
            'services.telr.auth_key'            => 'test-telr-auth-key',
            'services.telr.test_mode'           => '1',
            'services.tamara.api_url'           => 'https://api-sandbox.tamara.co',
            'services.tamara.api_token'         => 'test-tamara-token',
            'services.tamara.notification_token'=> 'test-tamara-notif-secret',
        ]);
    }

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);
        return $admin;
    }

    private function createProvider(array $overrides = []): ServiceProvider
    {
        return ServiceProvider::create(array_merge([
            'name'                => 'سارة العتيبي',
            'business_name'       => 'لمسة فن للتنسيق',
            'email'               => 'provider@example.com',
            'phone'               => '0551234567',
            'password'            => 'Password123!',
            'service_type'        => 'coordination',
            'service_description' => 'تنسيق حفلات ومناسبات خاصة وتجهيز الغرف بالورد والبالونات',
            'bank_name'           => 'مصرف الراجحي',
            'bank_account_name'   => 'سارة العتيبي',
            'iban'                => 'SA0380000000608010167519',
            'is_active'           => true,
            'approval_status'     => 'approved',
            'subscription_status' => 'inactive',
            'wallet_balance'      => 0.00,
        ], $overrides));
    }

    public function test_serviced_suites_registration_enforces_id_front_back_tourism_license_and_bank_confirmation(): void
    {
        // Missing back ID, tourism license, commercial_doc, national_id_number, commercial_register, legal_accepted, and bank confirmation -> validation fails
        $this->post(route('provider.register.submit'), [
            'name'                  => 'خالد الحربي',
            'business_name'         => 'أجنحة النخبة',
            'email'                 => 'suites@example.com',
            'phone'                 => '0559998881',
            'service_type'          => 'serviced_suites',
            'property_kind'         => 'شقة',
            'service_description'   => 'أجنحة وشقق فندقية مخدومة فاخرة بالرياض',
            'bank_name'             => 'الأهلي',
            'bank_account_name'     => 'خالد الحربي',
            'iban'                  => 'SA0380000000608010167519',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id_front.jpg'),
        ])->assertSessionHasErrors([
            'national_id_number',
            'commercial_register',
            'national_id_back',
            'tourism_license',
            'commercial_doc',
            'bank_owner_confirmed',
            'legal_accepted',
        ]);

        // Complete valid submission succeeds and stores private files
        $this->post(route('provider.register.submit'), [
            'name'                  => 'خالد الحربي',
            'business_name'         => 'أجنحة النخبة',
            'email'                 => 'suites@example.com',
            'phone'                 => '0559998881',
            'national_id_number'    => '1012345678',
            'commercial_register'   => '1010998877',
            'service_type'          => 'serviced_suites',
            'property_kind'         => 'فيلا',
            'service_description'   => 'فلل وأجنحة فندقية مخدومة فاخرة بالرياض',
            'bank_name'             => 'الأهلي',
            'bank_account_name'     => 'خالد الحربي',
            'iban'                  => 'SA0380000000608010167519',
            'bank_owner_confirmed'  => '1',
            'legal_accepted'        => '1',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id_front.jpg'),
            'national_id_back'      => UploadedFile::fake()->image('id_back.jpg'),
            'tourism_license'       => UploadedFile::fake()->createWithContent('tourism.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
            'commercial_doc'        => UploadedFile::fake()->createWithContent('cr.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
        ])->assertRedirect(route('provider.dashboard'));

        $provider = ServiceProvider::where('email', 'suites@example.com')->firstOrFail();
        $this->assertTrue($provider->bank_owner_confirmed);
        $this->assertSame('فيلا', $provider->property_kind);
        $this->assertSame('1012345678', $provider->national_id_number);
        $this->assertSame('1010998877', $provider->commercial_register);
        $this->assertNotNull($provider->national_id_front_path);
        $this->assertNotNull($provider->national_id_back_path);
        $this->assertNotNull($provider->tourism_license_path);
        $this->assertNotNull($provider->commercial_doc_path);
        Storage::disk('local')->assertExists($provider->national_id_front_path);
        Storage::disk('local')->assertExists($provider->national_id_back_path);
        Storage::disk('local')->assertExists($provider->tourism_license_path);
        Storage::disk('local')->assertExists($provider->commercial_doc_path);
    }

    public function test_coordination_and_photography_registration_enforce_their_specific_documents(): void
    {
        // Coordination requires commercial/freelance doc, national ID, CR number, and legal acceptance
        $this->post(route('provider.register.submit'), [
            'name'                  => 'ريم الشمري',
            'business_name'         => 'تنظيم ريم',
            'email'                 => 'coord@example.com',
            'phone'                 => '0551112223',
            'service_type'          => 'coordination',
            'service_description'   => 'تنسيق حفلات ومناسبات راقية بجميع التفاصيل',
            'bank_name'             => 'الراجحي',
            'bank_account_name'     => 'ريم الشمري',
            'iban'                  => 'SA0380000000608010167519',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id.jpg'),
        ])->assertSessionHasErrors(['commercial_doc', 'national_id_number', 'commercial_register', 'legal_accepted']);

        // Photography requires BOTH photography_license and commercial_doc
        $this->post(route('provider.register.submit'), [
            'name'                  => 'عمر القحطاني',
            'business_name'         => 'عدسة عمر',
            'email'                 => 'photo@example.com',
            'phone'                 => '0551112224',
            'national_id_number'    => '1098765432',
            'commercial_register'   => 'FL-44556677',
            'service_type'          => 'photography',
            'service_description'   => 'تصوير فوتوغرافي وفيديو للمناسبات والمنتجات',
            'bank_name'             => 'الإنماء',
            'bank_account_name'     => 'عمر القحطاني',
            'iban'                  => 'SA0380000000608010167519',
            'legal_accepted'        => '1',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id.jpg'),
            'commercial_doc'        => UploadedFile::fake()->createWithContent('freelance.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
        ])->assertSessionHasErrors(['photography_license']);

        // Valid photography registration succeeds
        $this->post(route('provider.register.submit'), [
            'name'                  => 'عمر القحطاني',
            'business_name'         => 'عدسة عمر',
            'email'                 => 'photo@example.com',
            'phone'                 => '0551112224',
            'national_id_number'    => '1098765432',
            'commercial_register'   => 'FL-44556677',
            'service_type'          => 'photography',
            'service_description'   => 'تصوير فوتوغرافي وفيديو للمناسبات والمنتجات',
            'bank_name'             => 'الإنماء',
            'bank_account_name'     => 'عمر القحطاني',
            'iban'                  => 'SA0380000000608010167519',
            'legal_accepted'        => '1',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => UploadedFile::fake()->image('id.jpg'),
            'commercial_doc'        => UploadedFile::fake()->createWithContent('freelance.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
            'photography_license'   => UploadedFile::fake()->createWithContent('photo_lic.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
        ])->assertRedirect(route('provider.dashboard'));

        $photo = ServiceProvider::where('email', 'photo@example.com')->firstOrFail();
        Storage::disk('local')->assertExists($photo->photography_license_path);
        Storage::disk('local')->assertExists($photo->commercial_doc_path);
    }

    public function test_subscription_gate_blocks_invoice_creation_until_activated_and_blocks_again_when_expired(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createProvider(['subscription_status' => 'inactive']);

        // 1. Unsubscribed provider cannot access create form or store invoice
        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'));

        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'فهد الدوسري',
                'customer_phone' => '0501234567',
                'title'          => 'باقة تنسيق',
                'amount'         => 500,
            ])->assertRedirect(route('provider.dashboard'));

        $this->assertDatabaseCount('provider_invoices', 0);

        // 2. Admin activates monthly subscription
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription.activate', $provider), [
                'duration_months' => 1,
                'amount'          => 199,
            ])->assertRedirect();

        $provider->refresh();
        $this->assertTrue($provider->hasActiveSubscription());

        // 3. Now provider CAN create an invoice
        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'   => 'فهد الدوسري',
                'customer_phone'  => '0501234567',
                'title'           => 'باقة تنسيق VIP',
                'amount'          => 850.00,
                'service_details' => ['event_type' => 'تخرج', 'venue' => 'الرياض'],
            ])->assertRedirect();

        $this->assertDatabaseCount('provider_invoices', 1);

        // 4. Simulate subscription expiry -> immediately blocked from creating new invoices
        $provider->update(['subscription_ends_at' => now()->subMinute()]);
        $this->assertFalse($provider->fresh()->hasActiveSubscription());

        $this->actingAs($provider->fresh(), 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'));
    }

    public function test_verified_payment_credits_provider_wallet_once_and_admin_can_zero_wallet(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createProvider([
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        $invoice = ProviderInvoice::create([
            'service_provider_id' => $provider->id,
            'service_type'        => 'coordination',
            'customer_name'       => 'عبدالله السالم',
            'customer_phone'      => '0557778889',
            'title'               => 'تنسيق حفلة خاصة',
            'amount'              => 1200.00,
            'total_payable'       => 1260.00,
            'payment_method'      => 'standard',
            'status'              => 'pending',
            'telr_order_ref'      => 'TELR-PRV-001',
        ]);

        // Public page renders cleanly WITHOUT fee percentages
        $this->get(route('provider-pay.show', $invoice->public_token))
            ->assertOk()
            ->assertSee('تنسيق حفلة خاصة')
            ->assertDontSee('+5%')
            ->assertDontSee('+15%');

        // Mock Telr check returning code 3 (Authorised / Paid)
        Http::fake([
            'https://secure.telr.com/gateway/order.json' => Http::response([
                'order' => ['status' => ['code' => 3, 'text' => 'Paid']],
            ], 200),
        ]);

        // Callback verifies with Telr and credits provider wallet
        $this->get(route('provider-pay.telr.callback', [
            'invoice' => $invoice->invoice_number,
            'status'  => 'success',
        ]))->assertRedirect(route('provider-pay.show', $invoice->public_token));

        $invoice->refresh();
        $provider->refresh();

        $this->assertTrue($invoice->isPaid());
        $this->assertTrue($invoice->isWalletCredited());
        $this->assertEquals(1200.00, (float) $provider->wallet_balance);
        $this->assertEquals(1200.00, (float) $provider->total_earned);

        // Replaying callback MUST NOT double-credit wallet
        $this->get(route('provider-pay.telr.callback', [
            'invoice' => $invoice->invoice_number,
            'status'  => 'success',
        ]))->assertRedirect();

        $this->assertEquals(1200.00, (float) $provider->fresh()->wallet_balance);

        // Admin settles & zeroes wallet at end of day
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.wallet.settle', $provider), [
                'settle_mode' => 'full',
                'reference'   => 'TRF-EOD-001',
                'notes'       => 'تحويل نهاية اليوم',
            ])->assertRedirect();

        $provider->refresh();
        $this->assertEquals(0.00, (float) $provider->wallet_balance);
        $this->assertEquals(1200.00, (float) $provider->total_settled);
        $this->assertDatabaseHas('provider_wallet_transactions', [
            'service_provider_id' => $provider->id,
            'type'                => 'payout',
            'reference'           => 'TRF-EOD-001',
            'balance_after'       => 0.00,
        ]);
    }

    public function test_forgot_password_otp_flow_sends_email_enforces_security_and_resets_password(): void
    {
        Mail::fake();

        $provider = $this->createProvider([
            'email'    => 'otp-user@example.com',
            'phone'    => '0554443332',
            'password' => 'OldPassword123!',
        ]);

        // 1. Request password reset link via email (unified response — never leaks email existence)
        $this->post(route('provider.password.otp.send'), [
            'email' => 'otp-user@example.com',
        ])->assertRedirect();

        $capturedUrl = null;
        Mail::assertSent(\App\Mail\SecurePasswordResetMail::class, function (\App\Mail\SecurePasswordResetMail $mail) use ($provider, &$capturedUrl) {
            $capturedUrl = $mail->resetUrl;
            return $mail->hasTo($provider->email) && $mail->ttlMinutes === 15;
        });

        $this->assertNotNull($capturedUrl);
        $rawToken = basename((string) parse_url($capturedUrl, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $rawToken);

        // 2. Tampered token is rejected cleanly
        $this->post(route('provider.password.reset.submit'), [
            'token'                 => str_repeat('a', 64),
            'password'              => 'NewSecret999!',
            'password_confirmation' => 'NewSecret999!',
        ])->assertSessionHasErrors('token');

        // 3. Valid 256-bit token resets password with Argon2id, revokes sessions, and redirects to unified login
        $this->post(route('provider.password.reset.submit'), [
            'token'                 => $rawToken,
            'password'              => 'NewSecret999!',
            'password_confirmation' => 'NewSecret999!',
        ])->assertRedirect(route('login'));

        $provider->refresh();
        $this->assertSame('argon2id', Hash::info($provider->getRawOriginal('password'))['algoName']);
        $this->assertTrue(Hash::check('NewSecret999!', $provider->password));
        $this->assertFalse(Hash::check('OldPassword123!', $provider->password));

        // 4. Token cannot be reused (strict single-use)
        $this->post(route('provider.password.reset.submit'), [
            'token'                 => $rawToken,
            'password'              => 'AnotherPass999!',
            'password_confirmation' => 'AnotherPass999!',
        ])->assertSessionHasErrors('token');

        // 5. Provider can now log in with the new password via unified /login (email only)
        $this->post(route('login'), [
            'email'    => 'otp-user@example.com',
            'password' => 'NewSecret999!',
        ])->assertRedirect(route('provider.dashboard'));
    }

    public function test_admin_pages_and_private_documents_are_isolated_from_providers(): void
    {
        $admin    = $this->createAdmin();
        $docPath  = UploadedFile::fake()->image('secret_id.jpg')->store('provider-documents/1', 'local');
        $provider = $this->createProvider(['national_id_front_path' => $docPath]);

        // Provider CANNOT access admin service-provider routes
        $this->actingAs($provider, 'provider')
            ->get(route('admin.providers.dashboard'))
            ->assertRedirect(route('login'));

        // Admin CAN access isolated dashboard, list, invoices, wallets, mail settings, and private KYC document
        $this->actingAs($admin, 'web')->get(route('admin.providers.dashboard'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.show', $provider))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.invoices.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.wallets.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.mail.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.document', [$provider, 'national_id_front']))->assertOk();
    }

    public function test_all_four_service_invoice_templates_and_tamara_provider_payment_credit_wallet(): void
    {
        foreach (['coordination', 'photography', 'serviced_suites', 'other'] as $idx => $type) {
            $prov = $this->createProvider([
                'email'                  => "type{$idx}@example.com",
                'phone'                  => "055000010{$idx}",
                'service_type'           => $type,
                'custom_service_name'    => $type === 'other' ? 'ضيافة قهوة عربية' : null,
                'property_kind'          => $type === 'serviced_suites' ? 'شاليه' : null,
                'subscription_status'    => 'active',
                'subscription_starts_at' => now(),
                'subscription_ends_at'   => now()->addMonth(),
            ]);

            $inv = ProviderInvoice::create([
                'service_provider_id' => $prov->id,
                'service_type'        => $type,
                'customer_name'       => 'عميل تجريبي',
                'customer_phone'      => '0551230000',
                'title'               => "خدمة {$type}",
                'amount'              => 400.00,
                'total_payable'       => 400.00,
                'status'              => 'pending',
            ]);

            $this->get(route('provider-pay.show', $inv->public_token))
                ->assertOk()
                ->assertSee("خدمة {$type}");

            $this->actingAs($prov, 'provider')
                ->get(route('provider.invoices.print', $inv))
                ->assertOk()
                ->assertSee("خدمة {$type}");
        }

        // Verify Tamara checkout + callback credits wallet atomically
        $tamaraProvider = ServiceProvider::where('email', 'type0@example.com')->firstOrFail();
        $tamaraInv      = $tamaraProvider->invoices()->firstOrFail();

        Http::fake([
            'https://api-sandbox.tamara.co/checkout' => Http::response([
                'order_id'     => 'tmr-prv-999',
                'checkout_id'  => 'chk-prv-999',
                'checkout_url' => 'https://checkout-sandbox.tamara.co/prv-999',
                'status'       => 'new',
            ], 200),
            'https://api-sandbox.tamara.co/orders/tmr-prv-999' => Http::response([
                'order_id' => 'tmr-prv-999',
                'status'   => 'approved',
            ], 200),
            'https://api-sandbox.tamara.co/orders/tmr-prv-999/authorise' => Http::response([
                'order_id'      => 'tmr-prv-999',
                'status'        => 'authorised',
                'auto_captured' => true,
            ], 200),
        ]);

        $this->post(route('provider-pay.select', $tamaraInv->public_token), [
            'method' => 'tamara',
        ])->assertRedirect('https://checkout-sandbox.tamara.co/prv-999');

        $this->get(route('provider-pay.tamara.callback', [
            'token'   => $tamaraInv->public_token,
            'status'  => 'success',
            'orderId' => 'tmr-prv-999',
        ]))->assertRedirect(route('provider-pay.show', $tamaraInv->public_token));

        $this->assertTrue($tamaraInv->fresh()->isPaid());
        $this->assertEquals(400.00, (float) $tamaraProvider->fresh()->wallet_balance);
    }

    public function test_detailed_forms_for_photography_coordination_with_attachment_and_apartments_render_luxury_invoice(): void
    {
        $admin = $this->createAdmin();

        // 1. Coordination invoice with quote attachment + financial breakdown
        $coord = $this->createProvider([
            'email'                  => 'coord-detail@example.com',
            'phone'                  => '0558800001',
            'service_type'           => 'coordination',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        $this->actingAs($coord, 'provider')->post(route('provider.invoices.store'), [
            'customer_name'        => 'أحمد المنصور',
            'customer_phone'       => '0551231111',
            'customer_national_id' => '1099887766',
            'title'                => 'تنسيق مناسبة',
            'agreed_amount'        => 2000,
            'paid_previously'      => 500,
            'amount'               => 1000,
            'payment_method'       => 'tabby',
            'notes'                => 'تجهيز قبل الساعة 5 مساءً',
            'quote_attachment'     => UploadedFile::fake()->image('quote.jpg'),
            'service_details'      => [
                'region'           => 'الرياض',
                'venue'            => 'قاعة النرجس',
                'event_date'       => '2026-12-10',
                'event_time'       => '19:30',
                'responsible_name' => 'المنسق ناصر',
            ],
        ])->assertRedirect();

        $coordInv = $coord->invoices()->firstOrFail();
        $this->assertEquals(2000.00, (float) $coordInv->agreed_amount);
        $this->assertEquals(500.00, (float) $coordInv->paid_previously);
        $this->assertEquals(1500.00, (float) $coordInv->remaining_amount);
        $this->assertEquals(1000.00, (float) $coordInv->amount);
        $this->assertNotNull($coordInv->quote_attachment_path);
        Storage::disk('local')->assertExists($coordInv->quote_attachment_path);

        $this->get(route('provider-pay.show', $coordInv->public_token))
            ->assertOk()
            ->assertSee('فاتورة إلكترونية')
            ->assertSee('thiqa-gold-logo.png')
            ->assertSee('2,000.00')
            ->assertSee('500.00')
            ->assertSee('1,500.00')
            ->assertSee('1,000.00')
            ->assertSee('قاعة النرجس')
            ->assertSee('المنسق ناصر');

        // Attachment accessible by provider, customer token, and admin
        $this->actingAs($coord, 'provider')->get(route('provider.invoices.attachment', $coordInv))->assertOk();
        $this->get(route('provider-pay.attachment', $coordInv->public_token))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.providers.invoices.attachment', $coordInv))->assertOk();

        // 2. Serviced Suites / Apartment invoice with floor, suite, nights, deposit, full/partial, cash
        $apt = $this->createProvider([
            'email'                  => 'apt-detail@example.com',
            'phone'                  => '0558800002',
            'service_type'           => 'serviced_suites',
            'property_kind'          => 'شقة',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        $this->actingAs($apt, 'provider')->post(route('provider.invoices.store'), [
            'customer_name'        => 'سلطان العنزي',
            'customer_phone'       => '0552223334',
            'customer_national_id' => '1088776655',
            'title'                => 'حجز شقة فندقية',
            'agreed_amount'        => 1800,
            'deposit_amount'       => 300,
            'paid_previously'      => 600,
            'amount'               => 1500,
            'payment_method'       => 'cash',
            'payment_type'         => 'partial',
            'service_details'      => [
                'floor_number'   => 'الدور الرابع',
                'suite_number'   => 'شقة 402',
                'check_in_date'  => '2026-12-01',
                'check_out_date' => '2026-12-04',
                'nights'         => '3',
                'guests_count'   => '4',
            ],
        ])->assertRedirect();

        $aptInv = $apt->invoices()->firstOrFail();
        $this->assertEquals(1500.00, (float) $aptInv->remaining_amount);
        $this->assertSame('partial', $aptInv->payment_type);
        $this->assertSame('cash', $aptInv->payment_method);

        $this->get(route('provider-pay.show', $aptInv->public_token))
            ->assertOk()
            ->assertSee('الدور الرابع')
            ->assertSee('شقة 402')
            ->assertSee('3 ليلة')
            ->assertSee('دفع جزئي')
            ->assertSee('300.00');
    }

    public function test_uploaded_images_and_pdfs_stream_inline_with_exact_mime_headers_and_download_mode(): void
    {
        $admin = $this->createAdmin();

        // Register provider with BOTH a real PNG image AND a valid PDF file
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $pdfFile  = UploadedFile::fake()->createWithContent('tourism_license.pdf', $pdfBytes);
        $imgFile  = UploadedFile::fake()->image('national_id.png', 300, 200);

        $this->post(route('provider.register.submit'), [
            'name'                  => 'نواف العتيبي',
            'business_name'         => 'أجنحة نواف',
            'email'                 => 'pdf-img@example.com',
            'phone'                 => '0557770001',
            'national_id_number'    => '1055667788',
            'commercial_register'   => '4030112233',
            'service_type'          => 'serviced_suites',
            'property_kind'         => 'جناح فندقي',
            'service_description'   => 'أجنحة فندقية مخدومة بالكامل في جدة',
            'bank_name'             => 'الراجحي',
            'bank_account_name'     => 'نواف العتيبي',
            'iban'                  => 'SA0380000000608010167519',
            'bank_owner_confirmed'  => '1',
            'legal_accepted'        => '1',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'national_id_front'     => $imgFile,
            'national_id_back'      => UploadedFile::fake()->image('id_back.jpg', 300, 200),
            'tourism_license'       => $pdfFile,
            'commercial_doc'        => UploadedFile::fake()->createWithContent('cr_nawaf.pdf', $pdfBytes),
        ])->assertRedirect(route('provider.dashboard'));

        $provider = ServiceProvider::where('email', 'pdf-img@example.com')->firstOrFail();

        // Admin views uploaded PNG image (auto-compressed to WebP) inline -> exact image/webp + inline disposition
        $imgRes = $this->actingAs($admin, 'web')
            ->get(route('admin.providers.document', [$provider, 'national_id_front']));
        $imgRes->assertOk();
        $this->assertStringContainsString('image/webp', (string) $imgRes->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $imgRes->headers->get('Content-Disposition'));

        // Admin views PDF inline -> exact application/pdf + inline disposition + Accept-Ranges
        $pdfRes = $this->actingAs($admin, 'web')
            ->get(route('admin.providers.document', [$provider, 'tourism_license']));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $pdfRes->headers->get('Content-Disposition'));
        $this->assertSame('bytes', $pdfRes->headers->get('Accept-Ranges'));

        // Download mode (?download=1) -> attachment disposition
        $dlRes = $this->actingAs($admin, 'web')
            ->get(route('admin.providers.document', [$provider, 'tourism_license']) . '?download=1');
        $dlRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $dlRes->headers->get('Content-Disposition'));

        // Also test PDF quote attachment on an invoice
        $provider->update([
            'approval_status'        => 'approved',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        $this->actingAs($provider, 'provider')->post(route('provider.invoices.store'), [
            'customer_name'    => 'ماجد السبيعي',
            'customer_phone'   => '0553334445',
            'title'            => 'حجز جناح VIP',
            'agreed_amount'    => 1000,
            'amount'           => 1000,
            'quote_attachment' => UploadedFile::fake()->createWithContent('quote.pdf', $pdfBytes),
        ])->assertRedirect();

        $inv = $provider->invoices()->firstOrFail();

        $quotePdfRes = $this->get(route('provider-pay.attachment', $inv->public_token));
        $quotePdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $quotePdfRes->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $quotePdfRes->headers->get('Content-Disposition'));
    }

    public function test_seo_landing_page_sitemap_xml_structured_data_and_private_noindex(): void
    {
        // Public SEO landing page (/providers)
        $this->get(route('provider.landing'))
            ->assertOk()
            ->assertSee('rel="canonical"', false)
            ->assertSee('hreflang="ar-SA"', false)
            ->assertSee('og-thiqa.png', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('BreadcrumbList', false)
            ->assertSee('FAQPage', false)
            ->assertSee('og:title', false)
            ->assertSee('بوابة مقدمي الخدمات');

        // Homepage SEO + JSON-LD + Internal Links to /providers & /provider/register
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('rel="canonical"', false)
            ->assertSee('hreflang="ar-SA"', false)
            ->assertSee('og-thiqa.png', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('FAQPage', false)
            ->assertSee('ProfessionalService', false)
            ->assertSee('og:site_name', false)
            ->assertSee(route('provider.landing'), false)
            ->assertSee(route('provider.register'), false);

        // Dynamic XML Sitemap
        $sitemap = $this->get(route('seo.sitemap'));
        $sitemap->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $sitemap->assertSee('/providers', false)
            ->assertSee('/provider/register', false)
            ->assertSee('/login', false)
            ->assertSee('/verify', false)
            ->assertDontSee('/provider/login', false)
            ->assertSee('<urlset', false);

        // Private OTP & customer payment pages MUST be noindex, nofollow
        $this->get(route('provider.password.request'))
            ->assertOk()
            ->assertSee('noindex, nofollow', false);

        $provider = $this->createProvider();
        $inv = ProviderInvoice::create([
            'service_provider_id' => $provider->id,
            'service_type'        => 'coordination',
            'customer_name'       => 'عميل خاص',
            'customer_phone'      => '0550009999',
            'title'               => 'فاتورة خاصة',
            'amount'              => 300,
            'total_payable'       => 300,
            'status'              => 'pending',
        ]);

        $this->get(route('provider-pay.show', $inv->public_token))
            ->assertOk()
            ->assertSee('noindex, nofollow', false);
    }

    public function test_provider_login_accepts_email_only_rejects_phone_and_logout_works(): void
    {
        $admin = $this->createAdmin();
        $admin->update(['password' => 'AdminSecret123!']);

        $provider = $this->createProvider([
            'email'    => 'emailonly@example.com',
            'phone'    => '0556667778',
            'password' => 'SecretPass123!',
        ]);

        // 0. Legacy /provider/login cleanly 301-redirects to unified /login
        $this->get(route('provider.login'))
            ->assertStatus(301)
            ->assertRedirect(route('login'));

        // Unified /login page renders with Thiqa identity & registration CTA
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('بوابة الدخول الموحدة')
            ->assertSee(route('provider.register'), false);

        // 1. Attempting to log in with phone number MUST fail validation on email
        $this->post(route('login'), [
            'email'    => '0556667778',
            'password' => 'SecretPass123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('provider');
        $this->assertGuest('web');

        // 2. Logging in as Service Provider via unified /login succeeds & routes to provider.dashboard
        $this->post(route('login'), [
            'email'    => 'EmailOnly@Example.com',
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('provider.dashboard'));

        $this->assertAuthenticatedAs($provider, 'provider');
        $this->assertGuest('web');

        // 3. Dashboard and Profile show logout action cleanly
        $this->actingAs($provider, 'provider')
            ->get(route('provider.dashboard'))
            ->assertOk()
            ->assertSee(route('provider.logout'), false)
            ->assertSee('تسجيل الخروج');

        $this->actingAs($provider, 'provider')
            ->get(route('provider.profile'))
            ->assertOk()
            ->assertSee('تسجيل الخروج الآن');

        // 4. Logging out signs provider out cleanly and redirects to unified /login
        $this->actingAs($provider, 'provider')
            ->post(route('provider.logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest('provider');

        // 5. Logging in as Admin via the EXACT SAME unified /login succeeds & routes to Admin dashboard
        $this->post(route('login'), [
            'email'    => $admin->email,
            'password' => 'AdminSecret123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertGuest('provider');
    }

    public function test_admin_subscription_pricing_control_panel_updates_provider_subscription_and_contact_page(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createProvider([
            'email'               => 'sub-check@example.com',
            'phone'               => '0559990011',
            'subscription_status' => 'inactive',
        ]);

        // 1. Admin can view and save subscription pricing & contact channels
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.subscription-settings.index'))
            ->assertOk();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription-settings.save'), [
                'plan_1m_enabled'  => '1',
                'plan_1m_price'    => '249',
                'plan_1m_label'    => 'الباقة الشهرية المميزة',
                'plan_3m_enabled'  => '1',
                'plan_3m_price'    => '650',
                'plan_3m_label'    => 'باقة 3 أشهر الذهبية',
                'plan_6m_enabled'  => '1',
                'plan_6m_price'    => '1199',
                'plan_6m_label'    => 'باقة 6 أشهر',
                'plan_12m_enabled' => '0',
                'plan_12m_price'   => '1999',
                'plan_12m_label'   => 'الباقة السنوية',
                'features_text'    => "فواتير غير محدودة\nدعم فني فوري عبر الواتساب",
                'whatsapp'         => '0559991122',
                'phone'            => '0559991122',
                'email'            => 'sub@thiqa.me',
                'bank_name'        => 'مصرف الراجحي',
                'bank_account'     => 'مؤسسة موقع أمر التجارية',
                'bank_iban'        => 'sa0380000000608010167519',
                'contact_note'     => 'راسلنا الآن لتفعيل باقتك خلال دقائق.',
            ])->assertRedirect();

        // 2. Provider sees the configured plans, prices & direct checkout buttons (zero WhatsApp subscription clutter)
        $this->actingAs($provider, 'provider')
            ->get(route('provider.subscription'))
            ->assertOk()
            ->assertSee('الباقة الشهرية المميزة')
            ->assertSee('249.00')
            ->assertSee('650.00')
            ->assertSee('1,199.00')
            ->assertDontSee('1,999.00')
            ->assertSee('فواتير غير محدودة')
            ->assertSee('اشترك الآن');

        // Locked profile still shows edit-request WhatsApp link for Admin data changes
        $this->actingAs($provider, 'provider')
            ->get(route('provider.profile'))
            ->assertOk()
            ->assertSee('https://wa.me/966559991122', false);

        $this->actingAs($provider, 'provider')
            ->get(route('provider.dashboard'))
            ->assertOk()
            ->assertSee(route('provider.subscription'), false);
    }

    public function test_provider_profile_is_strictly_read_only_while_password_and_admin_edits_work(): void
    {
        $admin    = $this->createAdmin();
        $provider = $this->createProvider([
            'name'                => 'فهد الأصلي',
            'business_name'       => 'استوديو فهد',
            'email'               => 'locked@example.com',
            'phone'               => '0551119990',
            'password'            => 'OldPass123!',
            'service_type'        => 'photography',
            'service_description' => 'تصوير مناسبات احترافي',
            'iban'                => 'SA0380000000608010167519',
        ]);

        // 1. Profile view shows Read-Only badge and does NOT expose update form
        $this->actingAs($provider, 'provider')
            ->get(route('provider.profile'))
            ->assertOk()
            ->assertSee('للعرض فقط')
            ->assertDontSee('حفظ التعديلات');

        // 2. Direct PUT /provider/profile is blocked with 403 Forbidden and DB stays unchanged
        $this->actingAs($provider, 'provider')
            ->put(route('provider.profile.update'), [
                'name'          => 'اسم مختلف',
                'business_name' => 'نشاط مختلف',
                'service_type'  => 'coordination',
                'iban'          => 'SA9999999999999999999999',
            ])->assertForbidden();

        $provider->refresh();
        $this->assertSame('فهد الأصلي', $provider->name);
        $this->assertSame('استوديو فهد', $provider->business_name);
        $this->assertSame('photography', $provider->service_type);
        $this->assertSame('SA0380000000608010167519', $provider->iban);

        // 3. Provider CAN still change their own password
        $this->actingAs($provider, 'provider')
            ->put(route('provider.profile.password'), [
                'current_password'      => 'OldPass123!',
                'password'              => 'NewStrongPass99!',
                'password_confirmation' => 'NewStrongPass99!',
            ])->assertRedirect();

        $this->assertTrue(Hash::check('NewStrongPass99!', $provider->fresh()->password));

        // 4. Admin CAN update provider's locked details
        $this->actingAs($admin, 'web')
            ->put(route('admin.providers.update', $provider), [
                'name'                => 'فهد المعدل إدارياً',
                'business_name'       => 'استوديو فهد المعتمد',
                'service_type'        => 'coordination',
                'service_description' => 'تنسيق مناسبات وحفلات معتمد من الإدارة',
                'city'                => 'الرياض',
                'bank_name'           => 'مصرف الإنماء',
                'bank_account_name'   => 'فهد المعدل إدارياً',
                'iban'                => 'SA1122334455667788990011',
            ])->assertRedirect();

        $provider->refresh();
        $this->assertSame('فهد المعدل إدارياً', $provider->name);
        $this->assertSame('استوديو فهد المعتمد', $provider->business_name);
        $this->assertSame('coordination', $provider->service_type);
        $this->assertSame('SA1122334455667788990011', $provider->iban);
    }

    public function test_contracts_feature_is_exclusive_to_serviced_suites_and_runs_full_signing_and_verification_flow(): void
    {
        Storage::fake('public');

        // 1. Non-serviced-suites providers (coordination, photography, other) are strictly blocked (403)
        foreach (['coordination', 'photography', 'other'] as $idx => $type) {
            $nonHotel = $this->createProvider([
                'email'                  => "nocontract{$idx}@example.com",
                'phone'                  => "055300000{$idx}",
                'service_type'           => $type,
                'custom_service_name'    => $type === 'other' ? 'ضيافة' : null,
                'subscription_status'    => 'active',
                'subscription_starts_at' => now(),
                'subscription_ends_at'   => now()->addMonth(),
            ]);

            $this->actingAs($nonHotel, 'provider')
                ->get(route('provider.dashboard'))
                ->assertOk()
                ->assertDontSee(route('provider.contracts.index'), false);

            $this->actingAs($nonHotel, 'provider')
                ->get(route('provider.contracts.index'))
                ->assertForbidden();

            $this->actingAs($nonHotel, 'provider')
                ->get(route('provider.contracts.create'))
                ->assertForbidden();
        }

        // 2. Unsubscribed serviced_suites provider can see index but cannot create until subscribed
        $hotel = $this->createProvider([
            'name'                   => 'خالد المالك',
            'business_name'          => 'أجنحة النخبة الفندقية',
            'email'                  => 'hotel-contracts@example.com',
            'phone'                  => '0554000001',
            'national_id_number'     => '1011223344',
            'service_type'           => 'serviced_suites',
            'property_kind'          => 'شقة',
            'subscription_status'    => 'inactive',
        ]);

        $this->actingAs($hotel, 'provider')
            ->get(route('provider.contracts.index'))
            ->assertOk();

        $this->actingAs($hotel, 'provider')
            ->get(route('provider.contracts.create'))
            ->assertRedirect(route('provider.dashboard'));

        // Activate subscription
        $hotel->update([
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        // Dashboard shows Contracts link for serviced_suites
        $this->actingAs($hotel, 'provider')
            ->get(route('provider.dashboard'))
            ->assertOk()
            ->assertSee(route('provider.contracts.index'), false);

        // Create an apartment invoice and verify 1-click prefill link on invoice show page
        $inv = ProviderInvoice::create([
            'service_provider_id'  => $hotel->id,
            'service_type'         => 'serviced_suites',
            'customer_name'        => 'سلطان المستأجر',
            'customer_phone'       => '0557776665',
            'customer_national_id' => '1099887755',
            'title'                => 'حجز جناح 301',
            'agreed_amount'        => 2200,
            'deposit_amount'       => 500,
            'amount'               => 2200,
            'total_payable'        => 2200,
            'status'               => 'paid',
            'service_details'      => [
                'floor_number'   => 'الدور الثالث',
                'suite_number'   => 'جناح 301',
                'check_in_date'  => '2026-12-10',
                'check_out_date' => '2026-12-15',
            ],
        ]);

        $this->actingAs($hotel, 'provider')
            ->get(route('provider.invoices.show', $inv))
            ->assertOk()
            ->assertSee('إنشاء عقد إلكتروني لهذه الفاتورة');

        $this->actingAs($hotel, 'provider')
            ->get(route('provider.contracts.create', ['invoice_id' => $inv->id]))
            ->assertOk()
            ->assertSee('سلطان المستأجر')
            ->assertSee('جناح 301');

        // 3. Create contract -> generates unique PRENT number & Draft PDF
        $this->actingAs($hotel, 'provider')
            ->post(route('provider.contracts.store'), [
                'provider_invoice_id'    => $inv->id,
                'lessor_name'            => 'خالد المالك',
                'lessor_national_id'     => '1011223344',
                'lessor_phone'           => '0554000001',
                'lessee_name'            => 'سلطان المستأجر',
                'lessee_national_id'     => '1099887755',
                'lessee_phone'           => '0557776665',
                'property_details'       => 'أجنحة النخبة الفندقية — الدور الثالث — جناح 301',
                'start_date'             => '2026-12-10T15:00',
                'end_date'               => '2026-12-15T12:00',
                'rent_amount'            => 2200,
                'deposit_amount'         => 500,
                'tourism_license_number' => '50012345',
                'additional_terms'       => 'الهدوء والالتزام بالأنظمة',
            ])->assertRedirect();

        $contract = $hotel->contracts()->firstOrFail();
        $this->assertStringStartsWith('PRENT-', $contract->contract_number);
        $this->assertNotNull($contract->pdf_path);
        $this->assertFileExists(storage_path('app/public/' . str_replace('storage/', '', $contract->pdf_path)));

        // Core `contracts` table remains 100% isolated (0 rows)
        $this->assertDatabaseCount('contracts', 0);

        // 4. Another serviced_suites provider CANNOT view or edit this contract (403)
        $otherHotel = $this->createProvider([
            'email'                  => 'other-hotel@example.com',
            'phone'                  => '0554000002',
            'service_type'           => 'serviced_suites',
            'subscription_status'    => 'active',
            'subscription_starts_at' => now(),
            'subscription_ends_at'   => now()->addMonth(),
        ]);

        $this->actingAs($otherHotel, 'provider')
            ->get(route('provider.contracts.show', $contract))
            ->assertForbidden();

        // 5. Mark sent, then run full 2-party digital signature flow via /p-sign/{token}
        $this->actingAs($hotel, 'provider')
            ->post(route('provider.contracts.send', $contract))
            ->assertRedirect();

        $this->assertSame('sent', $contract->fresh()->status->value);

        // Valid 1x1 PNG base64 signature
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // Lessee opens signing page -> status becomes viewed, then signs -> signed_by_lessee
        $this->get(route('provider-sign.show', $contract->verification_token))
            ->assertOk()
            ->assertSee('سلطان المستأجر');

        $this->assertSame('viewed', $contract->fresh()->status->value);

        $this->postJson(route('provider-sign.store', $contract->verification_token), [
            'signature' => $tinyPng,
        ])->assertOk()->assertJson(['is_complete' => false]);

        $this->assertSame('signed_by_lessee', $contract->fresh()->status->value);

        // Lessor opens signing page & signs -> status becomes signed + signed PDF generated
        $this->get(route('provider-sign.show', $contract->verification_token))
            ->assertOk()
            ->assertSee('خالد المالك');

        $this->postJson(route('provider-sign.store', $contract->verification_token), [
            'signature' => $tinyPng,
        ])->assertOk()->assertJson(['is_complete' => true]);

        $contract->refresh();
        $this->assertSame('signed', $contract->status->value);
        $this->assertNotNull($contract->signed_pdf_path);
        $this->assertFileExists(storage_path('app/public/' . str_replace('storage/', '', $contract->signed_pdf_path)));

        // Re-opening /p-sign/{token} after completion redirects to public /verify
        $this->get(route('provider-sign.show', $contract->verification_token))
            ->assertRedirect('/verify?contract_number=' . urlencode($contract->contract_number));

        // 6. Public /verify?contract_number=PRENT-... verifies provider contract cleanly
        $this->get(route('verify.index', ['contract_number' => $contract->contract_number]))
            ->assertOk()
            ->assertSee($contract->contract_number)
            ->assertSee('عقد صالح وموقّع');
    }

    public function test_direct_subscription_auto_activates_logs_payment_details_and_blocks_invoices_and_contracts_until_admin_approves_account(): void
    {
        $admin = $this->createAdmin();

        // 1. Admin configures live dynamic plan prices (1M = 275, 3M = 710, 6M disabled)
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription-settings.save'), [
                'plan_1m_enabled'  => '1',
                'plan_1m_price'    => '275',
                'plan_1m_label'    => 'الباقة الشهرية',
                'plan_3m_enabled'  => '1',
                'plan_3m_price'    => '710',
                'plan_3m_label'    => 'باقة 3 أشهر',
                'plan_6m_enabled'  => '0',
                'plan_6m_price'    => '1200',
                'plan_6m_label'    => 'باقة 6 أشهر',
                'plan_12m_enabled' => '0',
                'plan_12m_price'   => '2000',
                'plan_12m_label'   => 'الباقة السنوية',
            ])->assertRedirect();

        // Brand-new Serviced Suites provider with PENDING Admin account approval
        $provider = $this->createProvider([
            'email'               => 'direct-sub@example.com',
            'phone'               => '0558881122',
            'service_type'        => 'serviced_suites',
            'property_kind'       => 'شقة',
            'approval_status'     => 'pending',
            'subscription_status' => 'inactive',
        ]);

        // Provider sees live Admin prices + "اشترك الآن" buttons (ZERO contact clutter)
        $this->actingAs($provider, 'provider')
            ->get(route('provider.subscription'))
            ->assertOk()
            ->assertSee('اشترك الآن — ادفع 275.00 ر.س')
            ->assertSee('اشترك الآن — ادفع 710.00 ر.س')
            ->assertDontSee('1,200.00');

        // Disabled plan (6 months) cannot be checked out
        $this->actingAs($provider, 'provider')
            ->post(route('provider.subscription.checkout'), [
                'duration_months' => 6,
                'method'          => 'telr',
            ])->assertRedirect(route('provider.subscription'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('provider_subscription_orders', 0);

        // Mock Telr order creation + status check (Code 3 = Paid)
        $capturedTelrAmount = null;
        Http::fake([
            'https://secure.telr.com/gateway/order.json' => function ($request) use (&$capturedTelrAmount) {
                $data = $request->data();
                if (($data['ivp_method'] ?? '') === 'create') {
                    $capturedTelrAmount = $data['ivp_amount'] ?? null;
                    return Http::response([
                        'order' => [
                            'ref' => 'TELR-SUB-001',
                            'url' => 'https://secure.telr.com/gateway/process.html?o=TELR-SUB-001',
                        ],
                    ], 200);
                }
                return Http::response([
                    'order' => ['status' => ['code' => 3, 'text' => 'Paid']],
                ], 200);
            },
        ]);

        // 2. Provider clicks "اشترك الآن" on 1-month plan -> redirects directly to Telr with EXACT live Admin price 275.00
        $this->actingAs($provider, 'provider')
            ->post(route('provider.subscription.checkout'), [
                'duration_months' => 1,
                'method'          => 'telr',
                'amount'          => 1, // tampered client value MUST be ignored!
            ])->assertRedirect('https://secure.telr.com/gateway/process.html?o=TELR-SUB-001');

        $this->assertSame('275.00', $capturedTelrAmount);

        $order = $provider->subscriptionOrders()->firstOrFail();
        $this->assertEquals(275.00, (float) $order->amount);
        $this->assertSame('pending_payment', $order->status);

        // 3. Telr callback verifies payment -> SUBSCRIPTION AUTO-ACTIVATES IMMEDIATELY & logs full payment details!
        $this->actingAs($provider, 'provider')
            ->get(route('provider-sub-pay.telr.callback', [
                'token'  => $order->public_token,
                'status' => 'success',
            ]))->assertRedirect(route('provider.subscription'))
            ->assertSessionHas('success');

        $order->refresh();
        $provider->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->provider_subscription_id);
        $this->assertTrue($provider->hasActiveSubscription());

        // Replaying callback MUST BE IDEMPOTENT (does NOT double-extend subscription!)
        $originalEnd = $provider->subscription_ends_at->toDateTimeString();
        $this->actingAs($provider, 'provider')
            ->get(route('provider-sub-pay.telr.callback', [
                'token'  => $order->public_token,
                'status' => 'success',
            ]))->assertRedirect(route('provider.subscription'));
        $this->assertSame($originalEnd, $provider->fresh()->subscription_ends_at->toDateTimeString());

        // 4. CRITICAL GATE: Even though subscription IS PAID & ACTIVE, account is still PENDING Admin approval ->
        // Provider MUST BE STRICTLY BLOCKED from issuing BOTH invoices AND contracts!
        $this->assertFalse($provider->isAccountApproved());
        $this->assertFalse($provider->canOperate());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($provider, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'عميل مرفوض',
                'customer_phone' => '0551112223',
                'title'          => 'حجز شقة',
                'amount'         => 500,
            ])->assertRedirect(route('provider.dashboard'));

        $this->actingAs($provider, 'provider')
            ->get(route('provider.contracts.create'))
            ->assertRedirect(route('provider.dashboard'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('provider_invoices', 0);
        $this->assertDatabaseCount('provider_contracts', 0);

        // 5. Admin dashboard & provider dossier clearly show the pending account AND exact payment timestamp + gateway details!
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.dashboard'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('TELR-SUB-001')
            ->assertSee('275.00')
            ->assertSee('اعتماد وتفعيل الحساب');

        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.show', $provider))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('TELR-SUB-001')
            ->assertSee('275.00')
            ->assertSee('اعتماد وتفعيل الحساب الآن');

        // 6. Admin approves & activates the provider's account -> BOTH invoices AND contracts unlock IMMEDIATELY!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $provider))
            ->assertRedirect()
            ->assertSessionHas('success');

        $provider->refresh();
        $this->assertTrue($provider->isAccountApproved());
        $this->assertTrue($provider->canOperate());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertOk();

        $this->actingAs($provider, 'provider')
            ->get(route('provider.contracts.create'))
            ->assertOk();

        // 7. Admin updates 1-month price to 350.00 -> existing order stays 275.00; already-approved provider2 pays 350.00 via Tamara
        // and immediately unlocks with ZERO Admin involvement!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription-settings.save'), [
                'plan_1m_enabled'  => '1',
                'plan_1m_price'    => '350',
                'plan_1m_label'    => 'الباقة الشهرية',
                'plan_3m_enabled'  => '1',
                'plan_3m_price'    => '710',
                'plan_3m_label'    => 'باقة 3 أشهر',
                'plan_6m_enabled'  => '0',
                'plan_6m_price'    => '1200',
                'plan_6m_label'    => 'باقة 6 أشهر',
                'plan_12m_enabled' => '0',
                'plan_12m_price'   => '2000',
                'plan_12m_label'   => 'الباقة السنوية',
            ])->assertRedirect();

        $this->assertEquals(275.00, (float) $order->fresh()->amount);

        $provider2 = $this->createProvider([
            'email'               => 'direct-sub-2@example.com',
            'phone'               => '0558883344',
            'approval_status'     => 'approved',
            'subscription_status' => 'inactive',
        ]);

        $capturedTamaraAmount = null;
        Http::fake([
            'https://api-sandbox.tamara.co/checkout' => function ($request) use (&$capturedTamaraAmount) {
                $capturedTamaraAmount = $request['total_amount']['amount'] ?? null;
                return Http::response([
                    'order_id'     => 'tmr-sub-002',
                    'checkout_id'  => 'chk-sub-002',
                    'checkout_url' => 'https://checkout-sandbox.tamara.co/sub-002',
                    'status'       => 'new',
                ], 200);
            },
            'https://api-sandbox.tamara.co/orders/tmr-sub-002' => Http::response([
                'order_id' => 'tmr-sub-002',
                'status'   => 'approved',
            ], 200),
            'https://api-sandbox.tamara.co/orders/tmr-sub-002/authorise' => Http::response([
                'order_id'      => 'tmr-sub-002',
                'status'        => 'authorised',
                'auto_captured' => true,
            ], 200),
        ]);

        $this->actingAs($provider2, 'provider')
            ->post(route('provider.subscription.checkout'), [
                'duration_months' => 1,
                'method'          => 'tamara',
            ])->assertRedirect('https://checkout-sandbox.tamara.co/sub-002');

        $this->assertEquals(350.0, (float) $capturedTamaraAmount);

        $order2 = $provider2->subscriptionOrders()->firstOrFail();
        $this->actingAs($provider2, 'provider')
            ->get(route('provider-sub-pay.tamara.callback', [
                'token'   => $order2->public_token,
                'status'  => 'success',
                'orderId' => 'tmr-sub-002',
            ]))->assertRedirect(route('provider.subscription'));

        $this->assertSame('paid', $order2->fresh()->status);
        $this->assertTrue($provider2->fresh()->hasActiveSubscription());
        $this->assertTrue($provider2->fresh()->canOperate());

        // Provider 2 can immediately create invoices with ZERO Admin involvement!
        $this->actingAs($provider2->fresh(), 'provider')
            ->get(route('provider.invoices.create'))
            ->assertOk();

        // 8. Admin rejects provider2's account -> immediately blocked from creating invoices even though subscription is active!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.reject-account', $provider2), [
                'rejection_reason' => 'الهوية منتهية الصلاحية',
            ])->assertRedirect();

        $this->assertFalse($provider2->fresh()->isAccountApproved());
        $this->actingAs($provider2->fresh(), 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'));
    }

    public function test_provider_appointments_crud_48h_reminder_banner_and_isolation(): void
    {
        $provider = $this->createProvider(['email' => 'appt-owner@example.com']);
        $other    = $this->createProvider(['email' => 'appt-other@example.com', 'phone' => '0559998811']);

        // 1. Add appointment 20 hours from now (inside 48h window)
        $soonAt = now()->addHours(20)->format('Y-m-d\TH:i');
        $this->actingAs($provider, 'provider')
            ->post(route('provider.appointments.store'), [
                'title'          => 'تسليم شاليه 150',
                'appointment_at' => $soonAt,
                'customer_name'  => 'فهد السبيعي',
                'customer_phone' => '0551234567',
                'location'       => 'جدة - حي الشاطئ',
                'notes'          => 'تجهيز المفاتيح قبل الوصول',
            ])->assertRedirect(route('provider.appointments.index'));

        // 2. Add appointment 5 days from now (OUTSIDE 48h window)
        $farAt = now()->addDays(5)->format('Y-m-d\TH:i');
        $this->actingAs($provider, 'provider')
            ->post(route('provider.appointments.store'), [
                'title'          => 'حجز الأسبوع القادم',
                'appointment_at' => $farAt,
            ])->assertRedirect(route('provider.appointments.index'));

        $soonAppt = $provider->appointments()->where('title', 'تسليم شاليه 150')->firstOrFail();
        $farAppt  = $provider->appointments()->where('title', 'حجز الأسبوع القادم')->firstOrFail();

        $this->assertTrue($soonAppt->isWithin48Hours());
        $this->assertFalse($farAppt->isWithin48Hours());

        // 3. Opening ANY portal page (dashboard, wallet) shows the persistent 48h reminder banner & modal ONLY for the 20h appointment
        foreach ([route('provider.dashboard'), route('provider.wallet')] as $url) {
            $resp = $this->actingAs($provider, 'provider')->get($url);
            $resp->assertOk();
            $resp->assertSee('appointments-48h-banner');
            $resp->assertSee('appointments-reminder-modal');
            $resp->assertSee('تسليم شاليه 150');
            $resp->assertDontSee('حجز الأسبوع القادم');
        }

        // 4. Another provider CANNOT edit, complete, cancel, or delete someone else's appointment (403 IDOR protection)
        $this->actingAs($other, 'provider')->get(route('provider.appointments.edit', $soonAppt))->assertStatus(403);
        $this->actingAs($other, 'provider')->post(route('provider.appointments.complete', $soonAppt))->assertStatus(403);
        $this->actingAs($other, 'provider')->delete(route('provider.appointments.destroy', $soonAppt))->assertStatus(403);

        // 5. Owner edits the far appointment and marks the soon appointment as completed -> 48h banner disappears!
        $this->actingAs($provider, 'provider')
            ->put(route('provider.appointments.update', $farAppt), [
                'title'          => 'حجز الأسبوع القادم (محدث)',
                'appointment_at' => $farAt,
                'status'         => 'upcoming',
            ])->assertRedirect(route('provider.appointments.index'));

        $this->assertSame('حجز الأسبوع القادم (محدث)', $farAppt->fresh()->title);

        $this->actingAs($provider, 'provider')
            ->post(route('provider.appointments.complete', $soonAppt))
            ->assertRedirect();

        $this->assertSame('completed', $soonAppt->fresh()->status);

        $dashAfterComplete = $this->actingAs($provider, 'provider')->get(route('provider.dashboard'));
        $dashAfterComplete->assertOk();
        $dashAfterComplete->assertDontSee('appointments-48h-banner');
        $dashAfterComplete->assertDontSee('appointments-reminder-modal');

        // 6. Owner can delete appointment cleanly
        $this->actingAs($provider, 'provider')
            ->delete(route('provider.appointments.destroy', $farAppt))
            ->assertRedirect(route('provider.appointments.index'));

        $this->assertDatabaseMissing('provider_appointments', ['id' => $farAppt->id]);
    }

    public function test_first_month_free_trial_activates_on_approval_blocks_on_expiry_upgrades_cleanly_and_prevents_abuse(): void
    {
        $admin = $this->createAdmin();

        // 1. Brand-new provider starts pending & inactive (blocked BEFORE Admin approval)
        $provider = $this->createProvider([
            'email'               => 'trial-new@example.com',
            'phone'               => '0551110001',
            'iban'                => 'SA1180000000608010167511',
            'national_id_number'  => '1099887766',
            'service_type'        => 'serviced_suites',
            'property_kind'       => 'شقة',
            'approval_status'     => 'pending',
            'subscription_status' => 'inactive',
        ]);

        $this->assertFalse($provider->isOnFreeTrial());
        $this->assertFalse($provider->hasUsedFreeTrial());
        $this->assertFalse($provider->canOperate());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'));

        // 2. Admin approves account -> ONE-TIME 1-month free trial activates automatically!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $provider))
            ->assertRedirect()
            ->assertSessionHas('success');

        $provider->refresh();
        $this->assertTrue($provider->isAccountApproved());
        $this->assertTrue($provider->hasActiveSubscription());
        $this->assertTrue($provider->isOnFreeTrial());
        $this->assertTrue($provider->hasUsedFreeTrial());
        $this->assertTrue($provider->canOperate());
        $this->assertSame('فترة تجريبية مجانية', $provider->subscriptionStatusLabel());
        $this->assertGreaterThanOrEqual(27, $provider->subscriptionDaysRemaining());

        $trialSub = ProviderSubscription::where('service_provider_id', $provider->id)->firstOrFail();
        $this->assertSame(ProviderSubscriptionService::FREE_TRIAL_REFERENCE, $trialSub->payment_reference);
        $this->assertEquals(0.00, (float) $trialSub->amount);
        $this->assertSame(1, (int) $trialSub->duration_months);

        // Provider sees free trial badges on dashboard & subscription page AND can create invoices & contracts immediately
        $this->actingAs($provider, 'provider')
            ->get(route('provider.dashboard'))
            ->assertOk()
            ->assertSee('فترة تجريبية مجانية');

        $this->actingAs($provider, 'provider')
            ->get(route('provider.subscription'))
            ->assertOk()
            ->assertSee('الفترة التجريبية المجانية');

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertOk();

        $this->actingAs($provider, 'provider')
            ->get(route('provider.contracts.create'))
            ->assertOk();

        // Admin index filter sub_status=trial includes this provider
        $this->actingAs($admin, 'web')
            ->get(route('admin.providers.index', ['sub_status' => 'trial']))
            ->assertOk()
            ->assertSee($provider->business_name);

        // 3. Re-approving after rejection MUST NOT grant a second free trial!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.reject-account', $provider), ['rejection_reason' => 'مراجعة مؤقتة'])
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $provider))
            ->assertRedirect();

        $this->assertSame(1, ProviderSubscription::where('service_provider_id', $provider->id)->count());

        // 4. After the 1-month free trial expires -> provider is IMMEDIATELY BLOCKED with trial-expired message!
        $provider->update(['subscription_ends_at' => now()->subMinute()]);
        $provider->refresh();

        $this->assertFalse($provider->hasActiveSubscription());
        $this->assertFalse($provider->isOnFreeTrial());
        $this->assertTrue($provider->isFreeTrialExpired());
        $this->assertFalse($provider->canOperate());
        $this->assertSame('انتهت الفترة التجريبية', $provider->subscriptionStatusLabel());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertRedirect(route('provider.dashboard'))
            ->assertSessionHas('error', 'انتهت فترتك التجريبية المجانية (الشهر الأول). يُرجى اختيار باقة والاشتراك الآن من صفحة الباقات لمتابعة إصدار الفواتير والعقود.');

        $this->actingAs($provider, 'provider')
            ->get(route('provider.contracts.create'))
            ->assertRedirect(route('provider.dashboard'))
            ->assertSessionHas('error');

        // 5. Provider upgrades to a paid subscription -> is_on_trial becomes false and access unlocks immediately!
        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription.activate', $provider), [
                'duration_months'   => 1,
                'amount'            => 199,
                'payment_reference' => 'PAID-UPGRADE-01',
            ])->assertRedirect();

        $provider->refresh();
        $this->assertTrue($provider->hasActiveSubscription());
        $this->assertFalse($provider->isOnFreeTrial());
        $this->assertFalse($provider->isFreeTrialExpired());
        $this->assertTrue($provider->canOperate());
        $this->assertSame('نشط', $provider->subscriptionStatusLabel());

        $this->actingAs($provider, 'provider')
            ->get(route('provider.invoices.create'))
            ->assertOk();

        // 6. Anti-abuse check: second account using the SAME IBAN or national ID MUST NOT get a second free trial!
        $duplicateAbuser = $this->createProvider([
            'email'               => 'trial-abuser@example.com',
            'phone'               => '0552220002',
            'iban'                => 'SA1180000000608010167511', // same IBAN as provider 1!
            'national_id_number'  => '1088776655',
            'approval_status'     => 'pending',
            'subscription_status' => 'inactive',
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $duplicateAbuser))
            ->assertRedirect();

        $duplicateAbuser->refresh();
        $this->assertTrue($duplicateAbuser->isAccountApproved());
        $this->assertFalse($duplicateAbuser->isOnFreeTrial());
        $this->assertFalse($duplicateAbuser->hasActiveSubscription());
        $this->assertFalse($duplicateAbuser->canOperate());
        $this->assertSame(0, ProviderSubscription::where('service_provider_id', $duplicateAbuser->id)->count());

        // 7. Upgrading DURING active free trial extends seamlessly from trial end date (zero lost days)!
        $earlyUpgrader = $this->createProvider([
            'email'               => 'trial-early-upgrade@example.com',
            'phone'               => '0553330003',
            'iban'                => 'SA2280000000608010167522',
            'national_id_number'  => '1077665544',
            'approval_status'     => 'pending',
            'subscription_status' => 'inactive',
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $earlyUpgrader))
            ->assertRedirect();

        $earlyUpgrader->refresh();
        $this->assertTrue($earlyUpgrader->isOnFreeTrial());
        $trialEnd = $earlyUpgrader->subscription_ends_at->copy();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.subscription.activate', $earlyUpgrader), [
                'duration_months'   => 1,
                'amount'            => 199,
                'payment_reference' => 'EARLY-PAID-01',
            ])->assertRedirect();

        $earlyUpgrader->refresh();
        $this->assertFalse($earlyUpgrader->isOnFreeTrial());
        $this->assertTrue($earlyUpgrader->hasActiveSubscription());
        $this->assertSame($trialEnd->copy()->addMonth()->format('Y-m-d'), $earlyUpgrader->subscription_ends_at->format('Y-m-d'));
    }

    public function test_website_and_mobile_parity_security_config_cache_and_push_dispatch(): void
    {
        // 1. Mobile .well-known deep links resolve strictly via config/services.php (safe under config:cache)
        Config::set('services.mobile.apple_team_id', 'XYZ987TEAM');
        Config::set('services.mobile.android_app_link_sha256', '11:22:33:44');

        $this->get('/.well-known/apple-app-site-association')
            ->assertOk()
            ->assertJsonPath('applinks.details.0.appIDs.0', 'XYZ987TEAM.me.thiqa.app');

        $this->get(route('provider.register'))->assertOk()->assertSee('legal_accepted');

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertJsonPath('0.target.sha256_cert_fingerprints.0', '11:22:33:44');

        // 2. Legacy TabbyService contains zero hardcoded sandbox secrets or runtime env() calls
        $tabbySource = (string) file_get_contents(app_path('Services/TabbyService.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(?:pk|sk)_test_[0-9a-zA-Z-]{8,}/', $tabbySource);
        $this->assertStringNotContainsString('Qas12', $tabbySource);
        $this->assertStringNotContainsString('env(', $tabbySource);

        // 3. Public legal/support/account-deletion routes return 200 and disclose mobile & payment parity
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Telr')
            ->assertSee('Tamara')
            ->assertSee('delete-account');
        $this->get('/terms')->assertOk()->assertSee('Tamara')->assertSee('Telr');
        $this->get('/support')->assertOk();
        $this->get('/delete-account')->assertOk();
        $this->get('/refund-policy')->assertOk();

        // 4. Operational gate parity: unapproved provider with future subscription date cannot store web invoices
        $unapprovedActive = $this->createProvider([
            'email'                => 'unapproved-active@example.com',
            'phone'                => '0554443322',
            'iban'                 => 'SA3380000000608010167533',
            'approval_status'      => 'pending',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($unapprovedActive, 'provider')
            ->post(route('provider.invoices.store'), [
                'customer_name'  => 'عميل اختبار',
                'customer_phone' => '0501112233',
                'title'          => 'فاتورة اختبارية',
                'amount'         => 200,
            ])->assertRedirect(route('provider.dashboard'));

        $this->assertDatabaseCount('provider_invoices', 0);

        // 5. Web Admin actions dispatch mobile push notifications matching Mobile API behavior
        $admin = $this->createAdmin();
        $provider = $this->createProvider([
            'email'           => 'web-push-target@example.com',
            'phone'           => '0554443399',
            'iban'            => 'SA4480000000608010167544',
            'approval_status' => 'pending',
            'wallet_balance'  => 500,
        ]);

        $invoice = ProviderInvoice::create([
            'service_provider_id' => $provider->id,
            'invoice_number'      => 'INV-PUSH-001',
            'service_type'        => $provider->service_type,
            'title'               => 'خدمة اختبار الإشعار',
            'amount'              => 300,
            'total_payable'       => 300,
            'customer_name'       => 'سالم السالم',
            'customer_phone'      => '0509988776',
            'status'              => 'pending',
            'public_token'        => 'tok-push-parity-001',
        ]);

        $pushSpy = $this->mock(MobilePushNotificationService::class);
        $pushSpy->shouldReceive('notifyAccountApproved')->once();
        $pushSpy->shouldReceive('notifyAccountRejected')->once();
        $pushSpy->shouldReceive('notifyInvoicePaid')->once();
        $pushSpy->shouldReceive('notifyWalletSettled')->once();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.approve-account', $provider))
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.invoices.confirm-paid', $invoice), ['payment_method' => 'standard'])
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.wallet.settle', $provider), ['settle_mode' => 'full', 'reference' => 'TRX-99'])
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->post(route('admin.providers.reject-account', $provider), ['rejection_reason' => 'سبب اختباري'])
            ->assertRedirect();

        // 6. Store reviewer demo seeder creates an active serviced-suites provider usable on Web & Mobile API
        $this->seed(\Database\Seeders\ReviewerDemoSeeder::class);
        $this->seed(\Database\Seeders\ReviewerDemoSeeder::class); // idempotent rerun

        $reviewer = ServiceProvider::where('email', \Database\Seeders\ReviewerDemoSeeder::DEMO_EMAIL)->firstOrFail();
        $this->assertTrue($reviewer->canOperate());
        $this->assertTrue($reviewer->isServicedSuites());

        $this->postJson('/api/v1/auth/login', [
            'email'       => \Database\Seeders\ReviewerDemoSeeder::DEMO_EMAIL,
            'password'    => \Database\Seeders\ReviewerDemoSeeder::DEMO_PASSWORD,
            'device_name' => 'ReviewTestDevice',
            'platform'    => 'ios',
        ])->assertOk()
          ->assertJsonPath('guard', 'provider')
          ->assertJsonPath('user.can_operate', true);
    }
}
