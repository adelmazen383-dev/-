<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MobileApiToken;
use App\Models\MobileDeviceToken;
use App\Models\ProviderAppointment;
use App\Models\ProviderInvoice;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\SecurePasswordResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileApiV1Test extends TestCase
{
    use RefreshDatabase;

    private function createProvider(array $overrides = []): ServiceProvider
    {
        static $seq = 1;
        $n = $seq++;

        return ServiceProvider::create(array_merge([
            'name'                 => "مقدم خدمة {$n}",
            'business_name'        => "أجنحة ثقة {$n}",
            'email'                => "provider{$n}@example.com",
            'phone'                => '0550000' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
            'password'             => Hash::driver('argon2id')->make('SecretPass123!'),
            'service_type'         => 'serviced_suites',
            'property_kind'        => 'جناح فندقي',
            'service_description'  => 'تأجير أجنحة فندقية فاخرة مخدومة بالرياض',
            'city'                 => 'الرياض',
            'bank_name'            => 'مصرف الراجحي',
            'bank_account_name'    => "مقدم خدمة {$n}",
            'iban'                 => 'SA0380000000608010167519',
            'bank_owner_confirmed' => true,
            'is_active'            => true,
            'approval_status'      => 'approved',
            'subscription_status'  => 'active',
            'subscription_starts_at' => now()->subDay(),
            'subscription_ends_at'   => now()->addDays(29),
            'wallet_balance'       => 0.00,
            'total_earned'         => 0.00,
            'total_settled'        => 0.00,
        ], $overrides));
    }

    private function createAdmin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create([
            'email'     => 'admin@thiqa-test.com',
            'password'  => Hash::driver('argon2id')->make('AdminPass123!'),
            'is_active' => true,
        ]);
        $admin->assignRole('admin');
        return $admin;
    }

    private function createEmployee(): User
    {
        Role::firstOrCreate(['name' => 'employee', 'guard_name' => 'web']);
        $emp = User::factory()->create([
            'email'     => 'staff@thiqa-test.com',
            'password'  => Hash::driver('argon2id')->make('StaffPass123!'),
            'is_active' => true,
        ]);
        $emp->assignRole('employee');
        return $emp;
    }

    public function test_unified_login_authenticates_provider_and_admin_with_hashed_tokens(): void
    {
        $provider = $this->createProvider(['email' => 'p1@thiqa-test.com']);
        $admin    = $this->createAdmin();

        // Provider login
        $res1 = $this->postJson('/api/v1/auth/login', [
            'email'       => 'p1@thiqa-test.com',
            'password'    => 'SecretPass123!',
            'device_name' => 'iPhone 16 Pro',
            'platform'    => 'ios',
        ]);

        $res1->assertOk()
            ->assertJsonPath('guard', 'provider')
            ->assertJsonPath('user.email', 'p1@thiqa-test.com')
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'guard', 'user']);

        $plainToken = $res1->json('token');
        $this->assertDatabaseMissing('mobile_api_tokens', ['token_hash' => $plainToken]);
        $this->assertDatabaseHas('mobile_api_tokens', [
            'guard'      => 'provider',
            'token_hash' => MobileApiToken::hashPlainToken($plainToken),
        ]);

        // /me works with Bearer token
        $this->withToken($plainToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('guard', 'provider')
            ->assertJsonPath('user.id', $provider->id);

        // Admin login
        $res2 = $this->postJson('/api/v1/auth/login', [
            'email'    => $admin->email,
            'password' => 'AdminPass123!',
            'platform' => 'android',
        ]);

        $res2->assertOk()
            ->assertJsonPath('guard', 'web')
            ->assertJsonPath('user.is_admin', true);

        // Guard isolation: provider token CANNOT hit admin endpoints
        $this->withToken($plainToken)
            ->getJson('/api/v1/admin/providers')
            ->assertStatus(403);

        // Guard isolation: admin token CANNOT hit provider endpoints
        $this->withToken($res2->json('token'))
            ->getJson('/api/v1/provider/dashboard')
            ->assertStatus(403);
    }

    public function test_provider_registration_uploads_kyc_and_blocks_invoice_until_approved_and_subscribed(): void
    {
        Storage::fake('local');

        // 1. Missing National ID, Commercial Register number, or Commercial Register doc MUST be rejected
        $this->post('/api/v1/auth/register', [
            'name'                 => 'أحمد السالم',
            'business_name'        => 'شاليهات النخبة',
            'email'                => 'incomplete@thiqa-test.com',
            'phone'                => '0551234560',
            'service_type'         => 'serviced_suites',
            'service_description'  => 'تأجير شاليهات فندقية فاخرة بالرياض',
            'bank_name'            => 'مصرف الراجحي',
            'bank_account_name'    => 'أحمد السالم',
            'iban'                 => 'SA0380000000608010167519',
            'bank_owner_confirmed' => '1',
            'password'             => 'StrongPass123!',
            'password_confirmation'=> 'StrongPass123!',
            'national_id_front'    => UploadedFile::fake()->image('front.jpg', 400, 300),
            'national_id_back'     => UploadedFile::fake()->image('back.jpg', 400, 300),
            'tourism_license'      => UploadedFile::fake()->image('license.png', 400, 300),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['national_id_number', 'commercial_register', 'commercial_doc']);

        // 2. Complete registration WITH mandatory National ID, CR number, and CR document succeeds
        $res = $this->post('/api/v1/auth/register', [
            'name'                 => 'أحمد السالم',
            'business_name'        => 'شاليهات النخبة',
            'email'                => 'newprovider@thiqa-test.com',
            'phone'                => '0551234567',
            'service_type'         => 'serviced_suites',
            'property_kind'        => 'شاليه',
            'service_description'  => 'تأجير شاليهات فندقية فاخرة بالرياض',
            'city'                 => 'الرياض',
            'national_id_number'   => '1098765432',
            'commercial_register'  => '1010554433',
            'bank_name'            => 'مصرف الراجحي',
            'bank_account_name'    => 'أحمد السالم',
            'iban'                 => 'SA0380000000608010167519',
            'bank_owner_confirmed' => '1',
            'password'             => 'StrongPass123!',
            'password_confirmation'=> 'StrongPass123!',
            'national_id_front'    => UploadedFile::fake()->image('front.jpg', 400, 300),
            'national_id_back'     => UploadedFile::fake()->image('back.jpg', 400, 300),
            'tourism_license'      => UploadedFile::fake()->image('license.png', 400, 300),
            'commercial_doc'       => UploadedFile::fake()->image('cr.jpg', 400, 300),
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('guard', 'provider')
            ->assertJsonPath('user.approval_status', 'pending')
            ->assertJsonPath('user.national_id_number', '1098765432')
            ->assertJsonPath('user.commercial_register', '1010554433')
            ->assertJsonPath('user.can_operate', false);

        $token = $res->json('token');

        // Dual gate must block creating invoices before admin approval
        $this->withToken($token)
            ->postJson('/api/v1/provider/invoices', [
                'customer_name'  => 'سعد الحربي',
                'customer_phone' => '0559998877',
                'title'          => 'حجز ليلتين',
                'amount'         => 1500,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'ACCOUNT_PENDING_APPROVAL');
    }

    public function test_password_reset_and_password_change_globally_revoke_other_mobile_tokens(): void
    {
        Mail::fake();
        $provider = $this->createProvider(['email' => 'resetme@thiqa-test.com']);

        $t1 = MobileApiToken::issueFor('provider', $provider, 'Device A', 'ios', '127.0.0.1')['plain_text'];
        $t2 = MobileApiToken::issueFor('provider', $provider, 'Device B', 'android', '127.0.0.1')['plain_text'];

        // Device A updates password -> Device A stays valid, Device B MUST be revoked immediately!
        $this->withToken($t1)
            ->putJson('/api/v1/auth/password', [
                'current_password'      => 'SecretPass123!',
                'password'              => 'NewStrongPass456!',
                'password_confirmation' => 'NewStrongPass456!',
            ])
            ->assertOk();

        $this->withToken($t1)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($t2)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Forgot password returns identical 200 regardless of email existence
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'resetme@thiqa-test.com', 'guard' => 'provider'])
            ->assertOk()
            ->assertJsonPath('message', SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nonexistent@thiqa-test.com', 'guard' => 'provider'])
            ->assertOk()
            ->assertJsonPath('message', SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE);

        // Issue raw 256-bit token and reset -> revokes Device A too!
        $rawToken = app(SecurePasswordResetService::class)->issueTokenForAccount('provider', $provider->id, $provider->email, '127.0.0.1');
        $this->postJson('/api/v1/auth/reset-password', [
            'token'                 => $rawToken,
            'guard'                 => 'provider',
            'password'              => 'FinalResetPass789!',
            'password_confirmation' => 'FinalResetPass789!',
        ])->assertOk();

        $this->withToken($t1)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_provider_full_workflow_invoices_payment_wallet_appointments_contracts_and_idor(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        ContractTemplate::create([
            'name'         => 'قالب افتراضي',
            'html_content' => '<div>عقد {{CONTRACT_NUMBER}} - {{CUSTOMER_NAME}}</div>',
            'is_active'    => true,
        ]);

        $providerA = $this->createProvider(['service_type' => 'serviced_suites']);
        $providerB = $this->createProvider(['service_type' => 'photography']);

        $tokenA = MobileApiToken::issueFor('provider', $providerA)['plain_text'];
        $tokenB = MobileApiToken::issueFor('provider', $providerB)['plain_text'];

        // 1. Register push token
        $this->withToken($tokenA)
            ->postJson('/api/v1/devices/push-token', [
                'token'       => 'ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]',
                'platform'    => 'ios',
                'device_name' => 'iPhone 16',
            ])
            ->assertOk();
        $this->assertDatabaseHas('mobile_device_tokens', ['authenticatable_id' => $providerA->id, 'is_active' => true]);

        // 2. Create invoice with attachment
        $invRes = $this->withToken($tokenA)->post('/api/v1/provider/invoices', [
            'customer_name'  => 'خالد العتيبي',
            'customer_phone' => '0558887766',
            'title'          => 'حجز جناح ملكي 3 ليالي',
            'agreed_amount'  => 2400,
            'deposit_amount' => 300,
            'amount'         => 1200,
            'payment_method' => 'all',
            'service_details' => json_encode(['suite_number' => '304', 'nights' => '3']),
            'quote_attachment' => UploadedFile::fake()->image('quote.png', 300, 300),
        ], ['Accept' => 'application/json']);

        $invRes->assertStatus(201)
            ->assertJsonPath('invoice.customer_name', 'خالد العتيبي')
            ->assertJsonPath('invoice.amount', 1200)
            ->assertJsonPath('invoice.has_attachment', true);

        $invoiceId    = $invRes->json('invoice.id');
        $publicToken  = $invRes->json('invoice.public_token');

        // Cross-tenant IDOR: Provider B CANNOT view Provider A's invoice
        $this->withToken($tokenB)
            ->getJson("/api/v1/provider/invoices/{$invoiceId}")
            ->assertStatus(403);

        // 3. Public customer views invoice & starts Telr checkout (HTTP faked)
        config(['services.telr.store_id' => '36090', 'services.telr.auth_key' => 'test_key', 'services.telr.test_mode' => '1']);
        Http::fake([
            'https://secure.telr.com/gateway/order.json' => Http::sequence()
                ->push(['order' => ['ref' => 'TELR-REF-123', 'url' => 'https://secure.telr.com/pay/123']], 200)
                ->push(['order' => ['status' => ['code' => 3, 'text' => 'Authorised']]], 200),
        ]);

        $this->getJson("/api/v1/public/provider-invoices/{$publicToken}")
            ->assertOk()
            ->assertJsonPath('invoice.id', $invoiceId)
            ->assertJsonStructure(['invoice', 'methods' => ['apple_pay', 'standard', 'tabby', 'tamara']]);

        $this->postJson("/api/v1/public/provider-invoices/{$publicToken}/pay", ['method' => 'standard'])
            ->assertOk()
            ->assertJsonPath('checkout_url', 'https://secure.telr.com/pay/123');

        // 4. Provider checks status -> verified paid -> held awaiting customer attendance verification code
        $this->withToken($tokenA)
            ->postJson("/api/v1/provider/invoices/{$invoiceId}/check-status")
            ->assertOk()
            ->assertJsonPath('paid', true)
            ->assertJsonPath('invoice.is_amount_held', true)
            ->assertJsonPath('invoice.is_wallet_credited', false);

        $this->withToken($tokenA)
            ->getJson('/api/v1/provider/wallet')
            ->assertOk()
            ->assertJsonPath('summary.wallet_balance', 0)
            ->assertJsonPath('summary.held_balance', 1200)
            ->assertJsonCount(1, 'held_invoices');

        // Provider submits customer's WhatsApp attendance code -> held balance released atomically to wallet
        $attendanceCode = \App\Services\ProviderAttendanceService::$lastTestingCode;
        $this->assertNotNull($attendanceCode);

        $this->withToken($tokenA)
            ->postJson("/api/v1/provider/invoices/{$invoiceId}/verify-attendance", [
                'verification_code' => $attendanceCode,
            ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('released_to_wallet', true)
            ->assertJsonPath('invoice.is_wallet_credited', true);

        $this->withToken($tokenA)
            ->getJson('/api/v1/provider/wallet')
            ->assertOk()
            ->assertJsonPath('summary.wallet_balance', 1200)
            ->assertJsonPath('summary.held_balance', 0)
            ->assertJsonCount(1, 'transactions');

        // 5. Appointments CRUD + 48h reminder
        $apptRes = $this->withToken($tokenA)
            ->postJson('/api/v1/provider/appointments', [
                'title'          => 'تسليم جناح 304',
                'appointment_at' => now()->addHours(12)->format('Y-m-d H:i:s'),
                'customer_name'  => 'خالد العتيبي',
                'customer_phone' => '0558887766',
            ])
            ->assertStatus(201);

        $apptId = $apptRes->json('appointment.id');

        $this->withToken($tokenA)
            ->getJson('/api/v1/provider/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'reminders_48h');

        // Cross-tenant IDOR on appointment
        $this->withToken($tokenB)
            ->postJson("/api/v1/provider/appointments/{$apptId}/complete")
            ->assertStatus(403);

        $this->withToken($tokenA)
            ->postJson("/api/v1/provider/appointments/{$apptId}/complete")
            ->assertOk()
            ->assertJsonPath('appointment.status', ProviderAppointment::STATUS_COMPLETED);

        // 6. Serviced Suites Contracts (Exclusive!)
        $this->withToken($tokenB)
            ->getJson('/api/v1/provider/contracts')
            ->assertStatus(403)
            ->assertJsonPath('code', 'SERVICED_SUITES_ONLY');

        $contractRes = $this->withToken($tokenA)
            ->postJson('/api/v1/provider/contracts', [
                'provider_invoice_id' => $invoiceId,
                'lessor_name'         => $providerA->name,
                'lessor_national_id'  => '1012345678',
                'lessor_phone'        => $providerA->phone,
                'lessee_name'         => 'خالد العتيبي',
                'lessee_national_id'  => '1098765432',
                'lessee_phone'        => '0558887766',
                'property_details'    => 'جناح فندقي 304 — الرياض',
                'start_date'          => now()->addDay()->format('Y-m-d H:i:s'),
                'end_date'            => now()->addDays(4)->format('Y-m-d H:i:s'),
                'rent_amount'         => 2400,
                'deposit_amount'      => 300,
            ])
            ->assertStatus(201);

        $contractNum = $contractRes->json('contract.contract_number');
        $signToken   = $contractRes->json('contract.verification_token');

        // 7. Public contract verification finds PRENT-* contract
        $this->getJson('/api/v1/public/verify?contract_number=' . urlencode($contractNum))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('source', 'provider');

        // 8. Public two-step electronic signing via API
        $tinyPng = 'data:image/png;base64,' . base64_encode(
            file_get_contents(public_path('images/thiqa-gold-logo.png'))
        );

        $this->postJson("/api/v1/public/sign/provider/{$signToken}", ['signature' => $tinyPng])
            ->assertOk()
            ->assertJsonPath('is_complete', false);

        $this->postJson("/api/v1/public/sign/provider/{$signToken}", ['signature' => $tinyPng])
            ->assertOk()
            ->assertJsonPath('is_complete', true);
    }

    public function test_admin_api_approves_provider_settles_wallet_and_enforces_role_boundaries(): void
    {
        $admin    = $this->createAdmin();
        $employee = $this->createEmployee();
        $provider = $this->createProvider([
            'approval_status'     => 'pending',
            'subscription_status' => 'inactive',
            'wallet_balance'      => 750.00,
            'total_earned'        => 750.00,
        ]);

        $adminToken = MobileApiToken::issueFor('web', $admin)['plain_text'];
        $empToken   = MobileApiToken::issueFor('web', $employee)['plain_text'];

        // Employee can list clients/invoices but CANNOT approve providers or settle wallets
        $this->withToken($empToken)->getJson('/api/v1/admin/invoices')->assertOk();
        $this->withToken($empToken)->postJson("/api/v1/admin/providers/{$provider->id}/approve-account")->assertStatus(403);

        // Admin approves provider -> automatically activates 1st Free Month Trial!
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/providers/{$provider->id}/approve-account")
            ->assertOk()
            ->assertJsonPath('provider.approval_status', 'approved')
            ->assertJsonPath('free_trial_granted', true)
            ->assertJsonPath('provider.is_first_month_free_trial', true)
            ->assertJsonPath('provider.can_operate', true);

        // Admin can also extend/activate paid subscription and manage full parity endpoints
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/providers/{$provider->id}/subscription/activate", [
                'duration_months' => 1,
                'amount'          => 199,
            ])
            ->assertOk()
            ->assertJsonPath('provider.can_operate', true);

        // Full parity admin endpoints: subscription settings, mail settings, staff users
        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/settings/subscriptions')
            ->assertOk()
            ->assertJsonStructure(['config' => ['plans', 'features_list']]);

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/settings/mail')
            ->assertOk()
            ->assertJsonStructure(['mail']);

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/users', [
                'name'                  => 'موظف جديد',
                'email'                 => 'staff-new@thiqa-test.com',
                'password'              => 'StaffPass123!',
                'password_confirmation' => 'StaffPass123!',
                'role'                  => 'employee',
                'invoice_template'      => 'sindi',
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.invoice_template', 'sindi');

        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/providers/{$provider->id}/wallet/settle", [
                'settle_mode' => 'full',
                'reference'   => 'BANK-TRX-900',
            ])
            ->assertOk()
            ->assertJsonPath('provider.wallet_balance', 0)
            ->assertJsonPath('provider.total_settled', 750);

        // Admin updates payment fee settings
        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/settings/payment', [
                'fee_visa_percent'      => 4.5,
                'fee_apple_pay_percent' => 4.5,
                'fee_tabby_percent'     => 14,
                'fee_tamara_percent'    => 14,
            ])
            ->assertOk()
            ->assertJsonPath('settings.fee_visa_percent', 4.5);

        // Logout invalidates token
        $this->withToken($adminToken)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($adminToken)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_provider_in_app_account_deletion_complies_with_apple_guideline_5_1_1_v(): void
    {
        Storage::fake('local');

        // 1. Fresh provider with KYC file & zero invoices -> hard purge + KYC file deleted
        $freshProvider = $this->createProvider([
            'wallet_balance' => 0,
        ]);
        $kycPath = "provider-documents/{$freshProvider->id}/national_id_front.webp";
        Storage::disk('local')->put($kycPath, 'fake-kyc-bytes');
        $freshProvider->update(['national_id_front_path' => $kycPath]);

        $freshToken = MobileApiToken::issueFor('provider', $freshProvider)['plain_text'];

        // Wrong password rejected
        $this->withToken($freshToken)
            ->deleteJson('/api/v1/auth/account', ['current_password' => 'WrongPass999!'])
            ->assertStatus(422);

        // Correct password permanently purges account, KYC file, and tokens
        $this->withToken($freshToken)
            ->deleteJson('/api/v1/auth/account', ['current_password' => 'SecretPass123!'])
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('mode', 'purged');

        $this->assertDatabaseMissing('service_providers', ['id' => $freshProvider->id]);
        Storage::disk('local')->assertMissing($kycPath);
        $this->withToken($freshToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // 2. Provider with unsettled wallet balance -> blocked safely with guidance
        $providerWithBalance = $this->createProvider(['wallet_balance' => 450]);
        $balToken = MobileApiToken::issueFor('provider', $providerWithBalance)['plain_text'];

        $this->withToken($balToken)
            ->deleteJson('/api/v1/auth/account', ['current_password' => 'SecretPass123!'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'unsettled_wallet_balance');

        // 3. Once wallet balance is zero but historical invoice exists -> permanently anonymized, invoice preserved
        $providerWithBalance->update(['wallet_balance' => 0]);
        ProviderInvoice::create([
            'service_provider_id' => $providerWithBalance->id,
            'invoice_number'      => 'PRV-DEL-TEST-01',
            'public_token'        => \Illuminate\Support\Str::random(48),
            'service_type'        => 'photography',
            'customer_name'       => 'عميل سابق',
            'customer_phone'      => '0551112233',
            'title'               => 'جلسة سابقة',
            'amount'              => 450,
            'agreed_amount'       => 450,
            'total_payable'       => 450,
            'status'              => 'paid',
        ]);

        $this->withToken($balToken)
            ->deleteJson('/api/v1/auth/account', ['current_password' => 'SecretPass123!'])
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('mode', 'anonymized');

        $providerWithBalance->refresh();
        $this->assertSame('حساب محذوف', $providerWithBalance->name);
        $this->assertNull($providerWithBalance->iban);
        $this->assertFalse($providerWithBalance->is_active);
        $this->assertDatabaseHas('provider_invoices', ['invoice_number' => 'PRV-DEL-TEST-01']);
        $this->withToken($balToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // 4. Enterprise staff/admin account cannot call self-delete endpoint
        $admin = User::factory()->create(['is_active' => true]);
        $adminToken = MobileApiToken::issueFor('web', $admin)['plain_text'];
        $this->withToken($adminToken)
            ->deleteJson('/api/v1/auth/account', ['current_password' => 'password'])
            ->assertStatus(403);
    }

    public function test_google_play_public_web_account_deletion_page_works_without_login(): void
    {
        Storage::fake('local');

        // Public page accessible without authentication (Google Play Data Safety requirement)
        $this->get('/delete-account')
            ->assertOk()
            ->assertSee('حذف الحساب والبيانات نهائياً');

        $provider = $this->createProvider([
            'email'          => 'play-web-delete@example.com',
            'wallet_balance' => 0,
        ]);
        $kycPath = "provider-documents/{$provider->id}/id_front.webp";
        Storage::disk('local')->put($kycPath, 'kyc');
        $provider->update(['national_id_front_path' => $kycPath]);

        // Wrong password stays rejected
        $this->post('/delete-account', [
            'email'            => 'play-web-delete@example.com',
            'password'         => 'WrongPass!',
            'confirm_deletion' => '1',
        ])->assertSessionHasErrors('password');
        $this->assertDatabaseHas('service_providers', ['id' => $provider->id]);

        // Correct password permanently purges provider + KYC file
        $this->post('/delete-account', [
            'email'            => 'play-web-delete@example.com',
            'password'         => 'SecretPass123!',
            'confirm_deletion' => '1',
        ])->assertRedirect('/delete-account')
          ->assertSessionHas('deletion_success');

        $this->assertDatabaseMissing('service_providers', ['id' => $provider->id]);
        Storage::disk('local')->assertMissing($kycPath);
    }

    public function test_apple_and_google_store_support_and_well_known_association_routes(): void
    {
        // Support URL required by Apple App Store Connect & Google Play Console
        $this->get('/support')
            ->assertOk()
            ->assertSee('info@thiqa.me')
            ->assertSee('me.thiqa.app');

        // Apple Universal Links AASA (exact JSON, zero redirect)
        $this->get('/.well-known/apple-app-site-association')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure([
                'applinks' => ['details' => [['appIDs', 'components']]],
                'webcredentials' => ['apps'],
            ]);

        // Google Android App Links assetlinks.json (exact JSON, zero redirect)
        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('0.target.package_name', 'me.thiqa.app')
            ->assertJsonPath('0.target.namespace', 'android_app');
    }
}
