<?php

use App\Http\Controllers\Api\V1\AdminCoreApiController;
use App\Http\Controllers\Api\V1\AdminProvidersApiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProviderAppointmentApiController;
use App\Http\Controllers\Api\V1\ProviderContractApiController;
use App\Http\Controllers\Api\V1\ProviderDashboardController;
use App\Http\Controllers\Api\V1\ProviderInvoiceApiController;
use App\Http\Controllers\Api\V1\PublicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Thiqa Mobile REST API v1 Routes (`/api/v1/*`)
|--------------------------------------------------------------------------
| Completely additive — zero interference with existing web/Blade routes.
*/

Route::prefix('v1')->group(function () {

    // ─── 1. Public & Unauthenticated Endpoints ──────────────────────────────
    Route::prefix('public')->middleware('throttle:60,1')->group(function () {
        Route::get('/config', [PublicController::class, 'config']);
        Route::get('/verify', [PublicController::class, 'verifyContract']);
        Route::get('/legal/{slug}', [PublicController::class, 'legal']);

        // Public Provider Invoice Payment
        Route::get('/provider-invoices/{token}', [PublicController::class, 'showProviderInvoice']);
        Route::post('/provider-invoices/{token}/pay', [PublicController::class, 'payProviderInvoice'])
            ->middleware('throttle:20,5');

        // Public Core Booking Card Payment
        Route::get('/booking-cards/{token}', [PublicController::class, 'showBookingCard']);
        Route::post('/booking-cards/{token}/pay', [PublicController::class, 'payBookingCard'])
            ->middleware('throttle:20,5');

        // Public Electronic Contract Signing (type = core | provider)
        Route::middleware('throttle:15,1')->group(function () {
            Route::get('/sign/{type}/{token}', [PublicController::class, 'showContractForSigning'])
                ->whereIn('type', ['core', 'provider']);
            Route::post('/sign/{type}/{token}', [PublicController::class, 'submitContractSignature'])
                ->whereIn('type', ['core', 'provider']);
            Route::post('/sign/{type}/{token}/reject', [PublicController::class, 'rejectContractSignature'])
                ->whereIn('type', ['core', 'provider']);
        });
    });

    // ─── 2. Unified Mobile Authentication ───────────────────────────────────
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        Route::post('/register', [AuthController::class, 'registerProvider'])->middleware('throttle:auth-register');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-forgot-password');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password');

        Route::middleware('mobile.auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/password', [AuthController::class, 'updatePassword']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        });

        // Apple App Store Guideline 5.1.1(v) — In-App Permanent Account Deletion (self-registered providers)
        Route::delete('/account', [AuthController::class, 'deleteAccount'])
            ->middleware('mobile.auth:provider');
    });

    // Push Notification Device Tokens (Authenticated — either guard)
    Route::middleware('mobile.auth')->prefix('devices')->group(function () {
        Route::post('/push-token', [AuthController::class, 'registerPushToken']);
        Route::delete('/push-token', [AuthController::class, 'unregisterPushToken']);
    });

    // ─── 3. Authenticated Service Provider Portal (`provider` guard) ────────
    Route::prefix('provider')->middleware('mobile.auth:provider')->group(function () {
        Route::get('/dashboard', [ProviderDashboardController::class, 'dashboard']);
        Route::get('/wallet', [ProviderDashboardController::class, 'wallet']);
        Route::get('/profile', [ProviderDashboardController::class, 'profile']);
        Route::get('/profile/documents/{docKey}', [ProviderDashboardController::class, 'downloadDocument']);

        // Subscriptions
        Route::get('/subscription', [ProviderDashboardController::class, 'subscription']);
        Route::post('/subscription/checkout', [ProviderDashboardController::class, 'subscriptionCheckout'])
            ->middleware('throttle:15,5');
        Route::post('/subscription/orders/{order}/check-status', [ProviderDashboardController::class, 'checkSubscriptionOrderStatus']);

        // Appointments ("مواعيدي")
        Route::prefix('appointments')->group(function () {
            Route::get('/', [ProviderAppointmentApiController::class, 'index']);
            Route::post('/', [ProviderAppointmentApiController::class, 'store']);
            Route::put('/{appointment}', [ProviderAppointmentApiController::class, 'update']);
            Route::post('/{appointment}/complete', [ProviderAppointmentApiController::class, 'complete']);
            Route::post('/{appointment}/cancel', [ProviderAppointmentApiController::class, 'cancel']);
            Route::delete('/{appointment}', [ProviderAppointmentApiController::class, 'destroy']);
        });

        // Provider Invoices
        Route::get('/invoices', [ProviderInvoiceApiController::class, 'index']);
        Route::post('/invoices', [ProviderInvoiceApiController::class, 'store'])->middleware('mobile.provider.operate');
        Route::get('/invoices/{invoice}', [ProviderInvoiceApiController::class, 'show']);
        Route::get('/invoices/{invoice}/attachment', [ProviderInvoiceApiController::class, 'downloadAttachment']);
        Route::post('/invoices/{invoice}/check-status', [ProviderInvoiceApiController::class, 'checkStatus']);
        Route::post('/invoices/{invoice}/verify-attendance', [ProviderInvoiceApiController::class, 'verifyAttendance'])
            ->middleware('throttle:attendance-verify');

        // Electronic Contracts (EXCLUSIVELY for Serviced Suites)
        Route::prefix('contracts')->middleware('mobile.provider.serviced_suites')->group(function () {
            Route::get('/', [ProviderContractApiController::class, 'index']);
            Route::get('/prefill', [ProviderContractApiController::class, 'prefill']);
            Route::middleware('mobile.provider.operate')->group(function () {
                Route::post('/', [ProviderContractApiController::class, 'store']);
                Route::put('/{contract}', [ProviderContractApiController::class, 'update']);
                Route::post('/{contract}/send', [ProviderContractApiController::class, 'send']);
                Route::post('/{contract}/cancel', [ProviderContractApiController::class, 'cancel']);
                Route::post('/{contract}/regenerate-pdf', [ProviderContractApiController::class, 'regeneratePdf']);
                Route::delete('/{contract}', [ProviderContractApiController::class, 'destroy']);
            });
            Route::get('/{contract}', [ProviderContractApiController::class, 'show']);
        });
    });

    // ─── 4. Authenticated Staff & Admin Portal (`web` guard) ────────────────
    Route::prefix('admin')->middleware('mobile.auth:web')->group(function () {
        Route::get('/dashboard', [AdminCoreApiController::class, 'dashboard']);

        // Core Invoices
        Route::get('/invoices', [AdminCoreApiController::class, 'invoicesIndex']);
        Route::post('/invoices', [AdminCoreApiController::class, 'invoicesStore']);
        Route::get('/invoices/{invoice}', [AdminCoreApiController::class, 'invoicesShow']);
        Route::post('/invoices/{invoice}/check-status', [AdminCoreApiController::class, 'invoicesCheckStatus']);
        Route::post('/invoices/{invoice}/mark-as-paid', [AdminCoreApiController::class, 'invoicesMarkPaid']);
        Route::post('/invoices/{invoice}/retry-telr', [AdminCoreApiController::class, 'invoicesRetryTelr']);
        Route::post('/invoices/{invoice}/retry-tamara', [AdminCoreApiController::class, 'invoicesRetryTamara']);
        Route::post('/invoices/{invoice}/update-payment-link', [AdminCoreApiController::class, 'invoicesUpdatePaymentLink']);

        // Core Contracts
        Route::get('/contracts', [AdminCoreApiController::class, 'contractsIndex']);
        Route::post('/contracts', [AdminCoreApiController::class, 'contractsStore']);
        Route::get('/contracts/{contract}', [AdminCoreApiController::class, 'contractsShow']);
        Route::put('/contracts/{contract}', [AdminCoreApiController::class, 'contractsUpdate']);
        Route::delete('/contracts/{contract}', [AdminCoreApiController::class, 'contractsDestroy']);
        Route::post('/contracts/{contract}/send', [AdminCoreApiController::class, 'contractsSend']);
        Route::post('/contracts/{contract}/cancel', [AdminCoreApiController::class, 'contractsCancel']);
        Route::post('/contracts/{contract}/regenerate-pdf', [AdminCoreApiController::class, 'contractsRegeneratePdf']);

        // Core Clients
        Route::get('/clients', [AdminCoreApiController::class, 'clientsIndex']);
        Route::post('/clients', [AdminCoreApiController::class, 'clientsStore']);
        Route::put('/clients/{client}', [AdminCoreApiController::class, 'clientsUpdate']);
        Route::delete('/clients/{client}', [AdminCoreApiController::class, 'clientsDestroy']);

        // Admin-Only Routes (Spatie `admin` role)
        Route::middleware('mobile.auth:admin')->group(function () {
            Route::get('/settings/payment', [AdminCoreApiController::class, 'getPaymentSettings']);
            Route::put('/settings/payment', [AdminCoreApiController::class, 'updatePaymentSettings']);

            Route::get('/settings/subscriptions', [AdminProvidersApiController::class, 'getSubscriptionSettings']);
            Route::put('/settings/subscriptions', [AdminProvidersApiController::class, 'saveSubscriptionSettings']);

            Route::get('/settings/mail', [AdminProvidersApiController::class, 'getMailSettings']);
            Route::put('/settings/mail', [AdminProvidersApiController::class, 'saveMailSettings']);
            Route::post('/settings/mail/test', [AdminProvidersApiController::class, 'testMailSettings']);

            // Built-in WhatsApp Gateway, QR Linking, Health Alerts & Delivery Logs
            Route::get('/settings/whatsapp', [AdminProvidersApiController::class, 'getWhatsappSettings']);
            Route::put('/settings/whatsapp', [AdminProvidersApiController::class, 'saveWhatsappSettings']);
            Route::post('/settings/whatsapp/test', [AdminProvidersApiController::class, 'testWhatsappSettings']);
            Route::get('/settings/whatsapp/bridge-status', [AdminProvidersApiController::class, 'whatsappBridgeStatus']);
            Route::post('/settings/whatsapp/bridge-connect', [AdminProvidersApiController::class, 'whatsappBridgeConnect']);
            Route::post('/settings/whatsapp/bridge-logout', [AdminProvidersApiController::class, 'whatsappBridgeLogout']);

            // Staff & Admin Users Management
            Route::get('/users', [AdminCoreApiController::class, 'usersIndex']);
            Route::post('/users', [AdminCoreApiController::class, 'usersStore']);
            Route::post('/users/{user}/toggle-active', [AdminCoreApiController::class, 'usersToggleActive']);
            Route::post('/users/{user}/toggle-template', [AdminCoreApiController::class, 'usersToggleTemplate']);
            Route::delete('/users/{user}', [AdminCoreApiController::class, 'usersDestroy']);

            // Service Providers Management & Full KYC Dossier
            Route::get('/providers', [AdminProvidersApiController::class, 'index']);
            Route::get('/providers/{provider}', [AdminProvidersApiController::class, 'show']);
            Route::put('/providers/{provider}', [AdminProvidersApiController::class, 'updateProvider']);
            Route::get('/providers/{provider}/documents/{docKey}', [AdminProvidersApiController::class, 'downloadDocument']);
            Route::post('/providers/{provider}/approve-account', [AdminProvidersApiController::class, 'approveAccount']);
            Route::post('/providers/{provider}/reject-account', [AdminProvidersApiController::class, 'rejectAccount']);
            Route::post('/providers/{provider}/toggle-active', [AdminProvidersApiController::class, 'toggleActive']);
            Route::post('/providers/{provider}/subscription/activate', [AdminProvidersApiController::class, 'activateSubscription']);
            Route::post('/providers/{provider}/subscription/suspend', [AdminProvidersApiController::class, 'suspendSubscription']);
            Route::post('/providers/{provider}/wallet/settle', [AdminProvidersApiController::class, 'settleWallet']);

            // Subscription Orders Review
            Route::post('/subscription-orders/{order}/approve', [AdminProvidersApiController::class, 'approveSubscriptionOrder']);
            Route::post('/subscription-orders/{order}/reject', [AdminProvidersApiController::class, 'rejectSubscriptionOrder']);
            Route::post('/subscription-orders/{order}/verify', [AdminProvidersApiController::class, 'verifySubscriptionOrder']);

            // Provider Invoices & Wallets Center
            Route::get('/provider-invoices', [AdminProvidersApiController::class, 'providerInvoices']);
            Route::get('/provider-invoices/{invoice}/attachment', [AdminProvidersApiController::class, 'downloadProviderInvoiceAttachment']);
            Route::post('/provider-invoices/{invoice}/check-status', [AdminProvidersApiController::class, 'checkProviderInvoiceStatus']);
            Route::post('/provider-invoices/{invoice}/confirm-paid', [AdminProvidersApiController::class, 'confirmProviderInvoicePaid']);
            Route::post('/provider-invoices/{invoice}/resend-attendance-code', [AdminProvidersApiController::class, 'resendAttendanceCode']);
            Route::post('/provider-invoices/{invoice}/confirm-attendance', [AdminProvidersApiController::class, 'confirmAttendance']);
            Route::get('/wallets', [AdminProvidersApiController::class, 'wallets']);
        });
    });
});
