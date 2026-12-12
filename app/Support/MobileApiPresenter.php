<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\ProviderAppointment;
use App\Models\ProviderContract;
use App\Models\ProviderInvoice;
use App\Models\ProviderSubscription;
use App\Models\ProviderSubscriptionOrder;
use App\Models\ProviderWalletTransaction;
use App\Models\ServiceProvider;
use App\Models\User;

class MobileApiPresenter
{
    public static function user(User $user): array
    {
        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->values()->all() : [];
        $isAdmin = in_array('admin', $roles, true);

        return [
            'id'               => $user->id,
            'guard'            => 'web',
            'name'             => $user->name,
            'email'            => $user->email,
            'is_active'        => (bool) $user->is_active,
            'invoice_template' => $user->invoice_template ?: 'taotheeq',
            'roles'            => $roles,
            'is_admin'         => $isAdmin,
            'created_at'       => $user->created_at?->toIso8601String(),
        ];
    }

    public static function provider(ServiceProvider $provider): array
    {
        $docs = [];
        foreach ($provider->uploadedDocuments() as $key => $info) {
            $docs[] = [
                'key'      => $key,
                'label'    => $info['label'],
                'is_image' => (bool) $info['is_image'],
                'is_pdf'   => (bool) $info['is_pdf'],
                'url'      => url("/api/v1/provider/profile/documents/{$key}"),
            ];
        }

        return [
            'id'                          => $provider->id,
            'guard'                       => 'provider',
            'name'                        => $provider->name,
            'business_name'               => $provider->business_name,
            'email'                       => $provider->email,
            'phone'                       => $provider->phone,
            'service_type'                => $provider->service_type,
            'service_type_label'          => $provider->service_type_label,
            'property_kind'               => $provider->property_kind,
            'custom_service_name'         => $provider->custom_service_name,
            'service_description'         => $provider->service_description,
            'city'                        => $provider->city,
            'commercial_register'         => $provider->commercial_register,
            'national_id_number'          => $provider->national_id_number,
            'bank_name'                   => $provider->bank_name,
            'bank_account_name'           => $provider->bank_account_name,
            'iban'                        => $provider->iban,
            'bank_owner_confirmed'        => (bool) $provider->bank_owner_confirmed,
            'is_active'                   => (bool) $provider->is_active,
            'approval_status'             => $provider->approval_status ?: 'pending',
            'approval_status_label'       => $provider->approvalStatusLabel(),
            'rejection_reason'            => $provider->rejection_reason,
            'is_account_approved'         => $provider->isAccountApproved(),
            'is_serviced_suites'          => $provider->isServicedSuites(),
            'subscription_status'         => $provider->effectiveSubscriptionStatus(),
            'subscription_status_label'   => $provider->subscriptionStatusLabel(),
            'has_active_subscription'     => $provider->hasActiveSubscription(),
            'is_first_month_free_trial'   => $provider->isOnFreeTrial(),
            'is_free_trial_expired'       => $provider->isFreeTrialExpired(),
            'free_trial_eligible'         => ! $provider->hasUsedFreeTrial() && ! $provider->hasActiveSubscription(),
            'trial_used_at'               => $provider->trial_used_at?->toIso8601String(),
            'subscription_starts_at'      => $provider->subscription_starts_at?->toIso8601String(),
            'subscription_ends_at'        => $provider->subscription_ends_at?->toIso8601String(),
            'subscription_days_remaining' => $provider->subscriptionDaysRemaining(),
            'can_operate'                 => $provider->canOperate(),
            'wallet_balance'              => round((float) $provider->wallet_balance, 2),
            'held_balance'                => $provider->heldBalance(),
            'total_earned'                => round((float) $provider->total_earned, 2),
            'total_settled'               => round((float) $provider->total_settled, 2),
            'documents'                   => $docs,
            'last_login_at'               => $provider->last_login_at?->toIso8601String(),
            'created_at'                  => $provider->created_at?->toIso8601String(),
        ];
    }

    public static function providerInvoice(ProviderInvoice $invoice, bool $includeProvider = false, bool $includeAdminMeta = false): array
    {
        $waPhone = preg_replace('/[^0-9]/', '', (string) $invoice->customer_phone);
        if (str_starts_with($waPhone, '05')) {
            $waPhone = '966' . substr($waPhone, 1);
        }
        $publicUrl = route('provider-pay.show', $invoice->public_token);
        $waText = "مرحباً {$invoice->customer_name}،\nإليك رابط فاتورة ({$invoice->title}) بقيمة "
            . number_format((float) $invoice->amount, 2) . " ر.س:\n{$publicUrl}";

        $data = [
            'id'                     => $invoice->id,
            'invoice_number'         => $invoice->invoice_number,
            'public_token'           => $invoice->public_token,
            'public_payment_url'     => $publicUrl,
            'whatsapp_share_url'     => "https://wa.me/{$waPhone}?text=" . rawurlencode($waText),
            'service_type'           => $invoice->service_type,
            'service_type_label'     => $invoice->serviceTypeEnum()->label(),
            'customer_name'          => $invoice->customer_name,
            'customer_phone'         => $invoice->customer_phone,
            'customer_email'         => $invoice->customer_email,
            'customer_national_id'   => $invoice->customer_national_id,
            'title'                  => $invoice->title,
            'description'            => $invoice->description,
            'service_details'        => is_array($invoice->service_details) ? $invoice->service_details : [],
            'amount'                 => round((float) $invoice->amount, 2),
            'agreed_amount'          => $invoice->effectiveAgreedAmount(),
            'deposit_amount'         => round((float) $invoice->deposit_amount, 2),
            'paid_previously'        => round((float) $invoice->paid_previously, 2),
            'remaining_amount'       => $invoice->effectiveRemainingAmount(),
            'gateway_fee_percentage' => round((float) $invoice->gateway_fee_percentage, 2),
            'gateway_fee_amount'     => round((float) $invoice->gateway_fee_amount, 2),
            'total_payable'          => round((float) $invoice->total_payable, 2),
            'payment_method'         => $invoice->payment_method,
            'payment_method_label'   => $invoice->paymentMethodCleanLabel(),
            'payment_type'           => $invoice->payment_type,
            'payment_type_label'     => $invoice->paymentTypeLabel(),
            'status'                 => $invoice->status,
            'status_label'           => $invoice->statusLabel(),
            'is_paid'                => $invoice->isPaid(),
            'is_wallet_credited'     => $invoice->isWalletCredited(),
            'is_amount_held'         => $invoice->isAmountHeld(),
            'held_amount'            => $invoice->heldAmount(),
            'is_held_overdue'        => $invoice->isHeldOverdue(),
            'held_duration_hours'    => $invoice->heldDurationHours(),
            'held_duration_label'    => $invoice->isAmountHeld() ? $invoice->heldDurationLabel() : null,
            'attendance_verification_required' => $invoice->requiresAttendanceVerification(),
            'is_attendance_verified' => $invoice->isAttendanceVerified(),
            'attendance_status_label'=> $invoice->attendanceStatusLabel(),
            'attendance_verified_at' => $invoice->attendance_verified_at?->toIso8601String(),
            'attendance_code_sent'   => $invoice->attendance_code_delivery_status === 'sent',
            'attendance_delivery_status' => $invoice->attendance_code_delivery_status,
            'attendance_delivery_error'  => $includeAdminMeta ? $invoice->attendance_code_delivery_error : null,
            'attendance_retry_count' => $includeAdminMeta ? (int) ($invoice->attendance_code_retry_count ?? 0) : 0,
            'is_pending_auto_retry'  => $includeAdminMeta ? $invoice->isPendingAutoRetry() : false,
            'paid_at'                => $invoice->paid_at?->toIso8601String(),
            'wallet_credited_at'     => $invoice->wallet_credited_at?->toIso8601String(),
            'notes'                  => $invoice->notes,
            'has_attachment'         => ! empty($invoice->quote_attachment_path),
            'attachment_is_image'    => \App\Services\ProviderDocumentService::isImage($invoice->quote_attachment_path),
            'attachment_url'         => $invoice->quote_attachment_path
                ? url("/api/v1/provider/invoices/{$invoice->id}/attachment")
                : null,
            'public_attachment_url'  => $invoice->quote_attachment_path
                ? route('provider-pay.attachment', $invoice->public_token)
                : null,
            'has_gateway_session'    => ! empty($invoice->telr_order_ref) || ! empty($invoice->tamara_order_id),
            'tamara_status'          => $invoice->tamara_status,
            'created_at'             => $invoice->created_at?->toIso8601String(),
        ];

        if ($includeProvider && $invoice->relationLoaded('provider') && $invoice->provider) {
            $data['provider'] = [
                'id'                 => $invoice->provider->id,
                'name'               => $invoice->provider->name,
                'business_name'      => $invoice->provider->business_name,
                'phone'              => $invoice->provider->phone,
                'city'               => $invoice->provider->city,
                'service_type'       => $invoice->provider->service_type,
                'service_type_label' => $invoice->provider->service_type_label,
            ];
        }

        return $data;
    }

    public static function walletTransaction(ProviderWalletTransaction $tx): array
    {
        return [
            'id'             => $tx->id,
            'type'           => $tx->type,
            'type_label'     => $tx->typeLabel(),
            'amount'         => round((float) $tx->amount, 2),
            'balance_before' => round((float) $tx->balance_before, 2),
            'balance_after'  => round((float) $tx->balance_after, 2),
            'reference'      => $tx->reference,
            'notes'          => $tx->notes,
            'invoice_id'     => $tx->provider_invoice_id,
            'invoice_number' => $tx->relationLoaded('invoice') ? $tx->invoice?->invoice_number : null,
            'provider_name'  => $tx->relationLoaded('provider') ? $tx->provider?->business_name : null,
            'created_at'     => $tx->created_at?->toIso8601String(),
        ];
    }

    public static function appointment(ProviderAppointment $appt): array
    {
        return [
            'id'              => $appt->id,
            'title'           => $appt->title,
            'customer_name'   => $appt->customer_name,
            'customer_phone'  => $appt->customer_phone,
            'location'        => $appt->location,
            'appointment_at'  => $appt->appointment_at?->toIso8601String(),
            'formatted_time'  => $appt->formattedDateTime(),
            'remaining_label' => $appt->remainingLabel(),
            'notes'           => $appt->notes,
            'status'          => $appt->status,
            'status_label'    => $appt->statusLabel(),
            'is_within_48h'   => $appt->isWithin48Hours(),
            'is_urgent'       => $appt->isUrgent(),
            'is_overdue'      => $appt->isOverdue(),
            'created_at'      => $appt->created_at?->toIso8601String(),
        ];
    }

    public static function providerContract(ProviderContract $contract): array
    {
        $status = $contract->status;
        $statusValue = $status instanceof \App\Enums\ContractStatus ? $status->value : (string) $status;
        $statusLabel = $status instanceof \App\Enums\ContractStatus ? $status->label() : $statusValue;

        $isLessorTurn = $statusValue === 'signed_by_lessee';
        $signUrl = route('provider-sign.show', $contract->verification_token);

        return [
            'id'                     => $contract->id,
            'contract_number'        => $contract->contract_number,
            'provider_invoice_id'    => $contract->provider_invoice_id,
            'lessor_name'            => $contract->lessor_name,
            'lessor_national_id'     => $contract->lessor_national_id,
            'lessor_phone'           => $contract->lessor_phone,
            'lessee_name'            => $contract->lessee_name,
            'lessee_national_id'     => $contract->lessee_national_id,
            'lessee_phone'           => $contract->lessee_phone,
            'property_details'       => $contract->property_details,
            'start_date'             => $contract->start_date?->toIso8601String(),
            'end_date'               => $contract->end_date?->toIso8601String(),
            'rent_amount'            => round((float) $contract->rent_amount, 2),
            'deposit_amount'         => round((float) $contract->deposit_amount, 2),
            'tourism_license_number' => $contract->tourism_license_number,
            'additional_terms'       => $contract->additional_terms,
            'status'                 => $statusValue,
            'status_label'           => $statusLabel,
            'is_terminal'            => $contract->isTerminal(),
            'is_expired'             => $contract->isExpired(),
            'next_signer_role'       => $contract->isTerminal() ? null : ($isLessorTurn ? 'lessor' : 'lessee'),
            'verification_token'     => $contract->verification_token,
            'sign_url'               => $signUrl,
            'verify_url'             => url('/verify?contract_number=' . urlencode($contract->contract_number)),
            'pdf_url'                => $contract->pdf_path ? asset($contract->pdf_path) : null,
            'signed_pdf_url'         => $contract->signed_pdf_path ? asset($contract->signed_pdf_path) : null,
            'sent_at'                => $contract->sent_at?->toIso8601String(),
            'viewed_at'              => $contract->viewed_at?->toIso8601String(),
            'signed_at'              => $contract->signed_at?->toIso8601String(),
            'rejected_at'            => $contract->rejected_at?->toIso8601String(),
            'logs'                   => $contract->relationLoaded('logs')
                ? $contract->logs->map(fn ($l) => [
                    'id'         => $l->id,
                    'event'      => $l->event,
                    'created_at' => $l->created_at?->toIso8601String(),
                ])->values()->all()
                : [],
            'created_at'             => $contract->created_at?->toIso8601String(),
        ];
    }

    public static function subscriptionOrder(ProviderSubscriptionOrder $order): array
    {
        return [
            'id'                   => $order->id,
            'order_number'         => $order->order_number,
            'duration_months'      => (int) $order->duration_months,
            'plan_name'            => $order->plan_name,
            'amount'               => round((float) $order->amount, 2),
            'payment_method'       => $order->payment_method,
            'payment_method_label' => $order->paymentMethodLabel(),
            'status'               => $order->status,
            'status_label'         => $order->statusLabel(),
            'is_paid'              => $order->isPaid(),
            'is_pending_payment'   => $order->isPendingPayment(),
            'paid_at'              => $order->paid_at?->toIso8601String(),
            'created_at'           => $order->created_at?->toIso8601String(),
        ];
    }

    public static function subscriptionRecord(ProviderSubscription $sub): array
    {
        return [
            'id'                => $sub->id,
            'plan_name'         => $sub->plan_name,
            'duration_months'   => (int) $sub->duration_months,
            'amount'            => round((float) $sub->amount, 2),
            'starts_at'         => $sub->starts_at?->toIso8601String(),
            'ends_at'           => $sub->ends_at?->toIso8601String(),
            'status'            => $sub->status,
            'payment_reference' => $sub->payment_reference,
            'notes'             => $sub->notes,
            'created_at'        => $sub->created_at?->toIso8601String(),
        ];
    }

    public static function coreInvoice(Invoice $invoice): array
    {
        return [
            'id'                   => $invoice->id,
            'invoice_number'       => $invoice->invoice_number,
            'booking_card_token'   => $invoice->booking_card_token,
            'booking_card_url'     => route('booking-card.show', $invoice->booking_card_token),
            'public_invoice_url'   => route('invoices.public', $invoice->booking_card_token),
            'template'             => $invoice->template ?: 'taotheeq',
            'customer_name'        => $invoice->customer_name,
            'phone'                => $invoice->phone,
            'national_id'          => $invoice->national_id,
            'apartment_number'     => $invoice->apartment_number,
            'suite_number'         => $invoice->suite_number,
            'property_name'        => $invoice->property_name,
            'property_location'    => $invoice->property_location,
            'property_phone'       => $invoice->property_phone,
            'check_in_date'        => $invoice->check_in_date?->format('Y-m-d'),
            'check_out_date'       => $invoice->check_out_date?->format('Y-m-d'),
            'nights_count'         => $invoice->nights_count,
            'amount'               => round((float) $invoice->amount, 2),
            'agreed_amount'        => round((float) ($invoice->agreed_amount ?: $invoice->amount), 2),
            'amount_paid'          => round((float) ($invoice->amount_paid ?? 0), 2),
            'remaining_amount'     => round((float) ($invoice->remaining_amount ?? 0), 2),
            'deposit_amount'       => round((float) ($invoice->deposit_amount ?? 0), 2),
            'base_amount'          => round((float) $invoice->base_amount, 2),
            'fee_percentage'       => round((float) ($invoice->fee_percentage ?? 0), 2),
            'fee_amount'           => round((float) ($invoice->fee_amount ?? 0), 2),
            'total_payable'        => round((float) $invoice->effective_total_payable, 2),
            'payment_method'       => $invoice->payment_method ?: 'all',
            'payment_method_label' => $invoice->payment_method_label,
            'status'               => $invoice->status,
            'status_label'         => $invoice->statusLabel(),
            'is_paid'              => $invoice->isPaid(),
            'telr_order_ref'       => $invoice->telr_order_ref,
            'telr_transaction_url' => $invoice->telr_transaction_url,
            'tamara_order_id'      => $invoice->tamara_order_id,
            'tamara_status'        => $invoice->tamara_status,
            'tamara_status_label'  => $invoice->tamara_status ? $invoice->tamaraStatusLabel() : null,
            'tamara_url'           => $invoice->tamara_url,
            'notes'                => $invoice->notes,
            'paid_at'              => $invoice->paid_at?->toIso8601String(),
            'created_at'           => $invoice->created_at?->toIso8601String(),
        ];
    }

    public static function coreContract(Contract $contract): array
    {
        $status = $contract->status;
        $statusValue = $status instanceof \App\Enums\ContractStatus ? $status->value : (string) $status;
        $statusLabel = $status instanceof \App\Enums\ContractStatus ? $status->label() : $statusValue;
        $isLessorTurn = $statusValue === 'signed_by_lessee';

        return [
            'id'                     => $contract->id,
            'contract_number'        => $contract->contract_number,
            'customer_id'            => $contract->customer_id,
            'lessor_id'              => $contract->lessor_id,
            'customer_name'          => $contract->relationLoaded('customer') ? $contract->customer?->name : null,
            'customer_phone'         => $contract->relationLoaded('customer') ? $contract->customer?->phone : null,
            'customer_national_id'   => $contract->relationLoaded('customer') ? $contract->customer?->national_id : null,
            'lessor_name'            => $contract->relationLoaded('lessor') ? $contract->lessor?->name : null,
            'lessor_phone'           => $contract->relationLoaded('lessor') ? $contract->lessor?->phone : null,
            'property_details'       => $contract->property_details,
            'start_date'             => $contract->start_date?->toIso8601String(),
            'end_date'               => $contract->end_date?->toIso8601String(),
            'rent_amount'            => round((float) $contract->rent_amount, 2),
            'deposit_amount'         => round((float) ($contract->deposit_amount ?? 0), 2),
            'site_profit'            => round((float) ($contract->site_profit ?? 0), 2),
            'tourism_license_number' => $contract->tourism_license_number,
            'additional_terms'       => $contract->additional_terms,
            'status'                 => $statusValue,
            'status_label'           => $statusLabel,
            'is_terminal'            => $contract->isTerminal(),
            'next_signer_role'       => $contract->isTerminal() ? null : ($isLessorTurn ? 'lessor' : 'lessee'),
            'verification_token'     => $contract->verification_token,
            'sign_url'               => route('sign.show', $contract->verification_token),
            'verify_url'             => url('/verify?contract_number=' . urlencode($contract->contract_number)),
            'pdf_url'                => $contract->pdf_path ? asset($contract->pdf_path) : null,
            'signed_pdf_url'         => $contract->signed_pdf_path ? asset($contract->signed_pdf_path) : null,
            'signed_at'              => $contract->signed_at?->toIso8601String(),
            'created_at'             => $contract->created_at?->toIso8601String(),
        ];
    }
}
