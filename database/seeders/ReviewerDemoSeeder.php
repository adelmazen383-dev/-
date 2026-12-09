<?php

namespace Database\Seeders;

use App\Enums\ContractStatus;
use App\Models\ProviderAppointment;
use App\Models\ProviderContract;
use App\Models\ProviderInvoice;
use App\Models\ProviderSubscription;
use App\Models\ProviderWalletTransaction;
use App\Models\ServiceProvider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ReviewerDemoSeeder extends Seeder
{
    public const DEMO_EMAIL = 'reviewer@thiqa.me';
    public const DEMO_PASSWORD = 'Thiqa@Review2026!';

    /**
     * Create or update a pre-approved, subscribed demo Service Provider account
     * for Google Play Console & Apple App Store review teams.
     */
    public function run(): void
    {
        $now = now();

        $provider = ServiceProvider::updateOrCreate(
            ['email' => self::DEMO_EMAIL],
            [
                'name'                  => 'حساب المراجعة التجريبي - ثقة',
                'business_name'         => 'أجنحة ثقة الفندقية المخدومة',
                'phone'                 => '0500099887',
                'password'              => Hash::driver('argon2id')->make(self::DEMO_PASSWORD),
                'service_type'          => 'serviced_suites',
                'property_kind'         => 'جناح فندقي',
                'service_description'   => 'أجنحة وشقق فندقية مخدومة بالكامل مخصصة لمراجعة وتجربة خدمات منصة ثقة.',
                'city'                  => 'الرياض',
                'commercial_register'   => '1010990011',
                'national_id_number'    => '1099001122',
                'bank_name'             => 'مصرف الراجحي',
                'bank_account_name'     => 'أجنحة ثقة الفندقية المخدومة',
                'iban'                  => 'SA0380000000608010167519',
                'bank_owner_confirmed'  => true,
                'is_active'             => true,
                'approval_status'       => 'approved',
                'approved_at'           => $now,
                'rejection_reason'      => null,
                'subscription_status'   => 'active',
                'subscription_starts_at'=> $now,
                'subscription_ends_at'  => $now->copy()->addYear(),
                'is_on_trial'           => false,
                'trial_used_at'         => $now,
                'wallet_balance'        => 1500.00,
                'total_earned'          => 2500.00,
                'total_settled'         => 1000.00,
            ]
        );

        ProviderSubscription::firstOrCreate(
            [
                'service_provider_id' => $provider->id,
                'payment_reference'   => 'DEMO-REVIEWER-SUB-01',
            ],
            [
                'plan_name'       => 'الباقة السنوية للمراجعة التجريبية',
                'duration_months' => 12,
                'amount'          => 1990.00,
                'starts_at'       => $now,
                'ends_at'         => $now->copy()->addYear(),
                'status'          => 'active',
                'notes'           => 'اشتراك مفعّل تلقائياً لفريق مراجعة متاجر Google Play و Apple App Store.',
            ]
        );

        $paidInvoice = ProviderInvoice::firstOrCreate(
            ['invoice_number' => 'PRV-DEMO-2026-001'],
            [
                'service_provider_id'    => $provider->id,
                'public_token'           => 'demo-reviewer-paid-invoice-token-001',
                'service_type'           => 'serviced_suites',
                'customer_name'          => 'سعود العبدالله',
                'customer_phone'         => '0551234567',
                'customer_email'         => 'demo-guest@thiqa.me',
                'customer_national_id'   => '1088776655',
                'title'                  => 'حجز جناح تنفيذي رقم 204',
                'description'            => 'إقامة فندقية شاملة الضيافة والخدمات.',
                'service_details'        => [
                    'property_kind' => 'جناح فندقي',
                    'floor_number'  => 'الدور الثاني',
                    'suite_number'  => 'جناح 204',
                    'check_in'      => $now->copy()->addDay()->format('Y-m-d'),
                    'check_out'     => $now->copy()->addDays(4)->format('Y-m-d'),
                ],
                'amount'                 => 1500.00,
                'agreed_amount'          => 1500.00,
                'deposit_amount'         => 0.00,
                'paid_previously'        => 0.00,
                'remaining_amount'       => 0.00,
                'gateway_fee_percentage' => 0.00,
                'gateway_fee_amount'     => 0.00,
                'total_payable'          => 1500.00,
                'payment_method'         => 'standard',
                'payment_type'           => 'full',
                'status'                 => 'paid',
                'paid_at'                => $now->copy()->subDay(),
                'verified_at'            => $now->copy()->subDay(),
                'wallet_credited_at'     => $now->copy()->subDay(),
            ]
        );

        ProviderInvoice::firstOrCreate(
            ['invoice_number' => 'PRV-DEMO-2026-002'],
            [
                'service_provider_id'    => $provider->id,
                'public_token'           => 'demo-reviewer-pending-invoice-token-002',
                'service_type'           => 'serviced_suites',
                'customer_name'          => 'فيصل القحطاني',
                'customer_phone'         => '0557654321',
                'customer_email'         => 'demo-guest2@thiqa.me',
                'customer_national_id'   => '1077665544',
                'title'                  => 'حجز فيلا الضيافة رقم 7',
                'description'            => 'حجز نهاية أسبوع مع خدمات الضيافة.',
                'service_details'        => [
                    'property_kind' => 'فيلا',
                    'floor_number'  => 'الأرضي والأول',
                    'suite_number'  => 'فيلا 7',
                    'check_in'      => $now->copy()->addDays(5)->format('Y-m-d'),
                    'check_out'     => $now->copy()->addDays(7)->format('Y-m-d'),
                ],
                'amount'                 => 2200.00,
                'agreed_amount'          => 2200.00,
                'deposit_amount'         => 500.00,
                'paid_previously'        => 0.00,
                'remaining_amount'       => 2200.00,
                'gateway_fee_percentage' => 0.00,
                'gateway_fee_amount'     => 0.00,
                'total_payable'          => 2200.00,
                'payment_method'         => 'all',
                'payment_type'           => 'full',
                'status'                 => 'pending',
            ]
        );

        ProviderWalletTransaction::firstOrCreate(
            [
                'service_provider_id' => $provider->id,
                'reference'           => 'DEMO-CREDIT-2026-001',
            ],
            [
                'provider_invoice_id' => $paidInvoice->id,
                'type'                => 'credit',
                'amount'              => 1500.00,
                'balance_before'      => 0.00,
                'balance_after'       => 1500.00,
                'notes'               => 'إيداع تلقائي من فاتورة حجز رقم PRV-DEMO-2026-001',
            ]
        );

        ProviderAppointment::firstOrCreate(
            [
                'service_provider_id' => $provider->id,
                'title'               => 'تسليم جناح 204 واستقبال الضيف',
            ],
            [
                'customer_name'  => 'سعود العبدالله',
                'customer_phone' => '0551234567',
                'location'       => 'الرياض - حي الملقا',
                'appointment_at' => $now->copy()->addHours(18),
                'notes'          => 'موعد تجريبي لاستعراض تنبيهات المواعيد القادمة.',
                'status'         => ProviderAppointment::STATUS_UPCOMING,
            ]
        );

        ProviderContract::firstOrCreate(
            ['contract_number' => 'PC-DEMO-2026-001'],
            [
                'service_provider_id'    => $provider->id,
                'provider_invoice_id'    => $paidInvoice->id,
                'lessor_name'            => $provider->business_name,
                'lessor_national_id'     => '1099001122',
                'lessor_phone'           => '0500099887',
                'lessee_name'            => 'سعود العبدالله',
                'lessee_national_id'     => '1088776655',
                'lessee_phone'           => '0551234567',
                'property_details'       => 'جناح فندقي تنفيذي رقم 204 - حي الملقا - الرياض',
                'start_date'             => $now->copy()->addDay(),
                'end_date'               => $now->copy()->addDays(4),
                'rent_amount'            => 1500.00,
                'deposit_amount'         => 500.00,
                'tourism_license_number' => 'MT-31004455',
                'additional_terms'       => 'يلتزم المستأجر بالمحافظة على مرافق الوحدة السكنية وتسليمها بالحالة المستلمة.',
                'status'                 => ContractStatus::SENT,
                'sent_at'                => $now->copy()->subHours(6),
            ]
        );
    }
}
