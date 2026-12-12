<?php

use App\Http\Controllers\Admin\ServiceProviderAdminController;
use App\Http\Controllers\Provider\AppointmentController as ProviderAppointmentController;
use App\Http\Controllers\Provider\AuthController as ProviderAuthController;
use App\Http\Controllers\Provider\ContractController as ProviderContractController;
use App\Http\Controllers\Provider\ContractSignatureController as ProviderContractSignatureController;
use App\Http\Controllers\Provider\DashboardController as ProviderDashboardController;
use App\Http\Controllers\Provider\InvoiceController as ProviderInvoiceController;
use App\Http\Controllers\Provider\PublicPaymentController as ProviderPublicPaymentController;
use App\Http\Controllers\Provider\SubscriptionPaymentController as ProviderSubscriptionPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Service Providers Portal Routes (Completely Isolated from Core Site)
|--------------------------------------------------------------------------
*/

// ─── 0. Public SEO Landing Page & Dynamic XML Sitemap ───
Route::get('/providers', fn () => view('provider.landing'))->name('provider.landing');

Route::get('/sitemap.xml', function () {
    $lastmod = now()->toAtomString();
    $urls = [
        ['loc' => url('/'),                  'changefreq' => 'daily',   'priority' => '1.0'],
        ['loc' => url('/providers'),         'changefreq' => 'weekly',  'priority' => '0.95'],
        ['loc' => url('/provider/register'), 'changefreq' => 'monthly', 'priority' => '0.85'],
        ['loc' => url('/login'),             'changefreq' => 'monthly', 'priority' => '0.8'],
        ['loc' => url('/verify'),            'changefreq' => 'monthly', 'priority' => '0.7'],
        ['loc' => url('/terms'),             'changefreq' => 'yearly',  'priority' => '0.4'],
        ['loc' => url('/privacy'),           'changefreq' => 'yearly',  'priority' => '0.4'],
        ['loc' => url('/refund-policy'),     'changefreq' => 'yearly',  'priority' => '0.4'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>' . e($u['loc']) . "</loc>\n";
        $xml .= '    <lastmod>' . $lastmod . "</lastmod>\n";
        $xml .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
        $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= "</urlset>\n";

    return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
})->name('seo.sitemap');

// ─── 1. Public Customer Payment Portal for Service Provider Invoices ───
Route::prefix('p-pay')->name('provider-pay.')->middleware('throttle:30,1')->group(function () {
    Route::get('/telr/callback', [ProviderPublicPaymentController::class, 'telrCallback'])->name('telr.callback');
    Route::match(['get', 'post'], '/tamara/callback', [ProviderPublicPaymentController::class, 'tamaraCallback'])->name('tamara.callback');
    Route::post('/tamara/webhook', [ProviderPublicPaymentController::class, 'tamaraWebhook'])->name('tamara.webhook');

    Route::get('/{token}', [ProviderPublicPaymentController::class, 'show'])->name('show');
    Route::get('/{token}/attachment', [ProviderPublicPaymentController::class, 'downloadAttachment'])->name('attachment');
    Route::match(['get', 'post'], '/{token}/pay', [ProviderPublicPaymentController::class, 'selectMethod'])
        ->middleware('throttle:20,5')
        ->name('select');
});

// ─── 1.5 Public Electronic Signing for Serviced Suites Provider Contracts ───
Route::prefix('p-sign')->name('provider-sign.')->middleware('throttle:10,1')->group(function () {
    Route::get('/{token}', [ProviderContractSignatureController::class, 'show'])->name('show');
    Route::post('/{token}', [ProviderContractSignatureController::class, 'store'])->name('store');
    Route::post('/{token}/reject', [ProviderContractSignatureController::class, 'reject'])->name('reject');
});

// ─── 1.6 Public Payment Gateway Callbacks for Provider Subscription Checkout ───
Route::prefix('p-sub-pay')->name('provider-sub-pay.')->middleware('throttle:30,1')->group(function () {
    Route::get('/telr/callback', [ProviderSubscriptionPaymentController::class, 'telrCallback'])->name('telr.callback');
    Route::match(['get', 'post'], '/tamara/callback', [ProviderSubscriptionPaymentController::class, 'tamaraCallback'])->name('tamara.callback');
    Route::post('/tamara/webhook', [ProviderSubscriptionPaymentController::class, 'tamaraWebhook'])->name('tamara.webhook');
});

// ─── 2. Service Provider Authentication & OTP Password Recovery ───
Route::prefix('provider')->name('provider.')->group(function () {
    Route::middleware('provider.guest')->group(function () {
        Route::get('/login', [ProviderAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [ProviderAuthController::class, 'login'])->middleware('throttle:auth-login')->name('login.submit');

        Route::get('/register', [ProviderAuthController::class, 'showRegister'])->name('register');
        Route::post('/register', [ProviderAuthController::class, 'register'])->middleware('throttle:auth-register')->name('register.submit');

        Route::get('/forgot-password', [ProviderAuthController::class, 'showForgotPassword'])->name('password.request');
        Route::post('/forgot-password', [ProviderAuthController::class, 'sendOtp'])->middleware('throttle:auth-forgot-password')->name('password.otp.send');

        Route::get('/reset-password/{token}', [ProviderAuthController::class, 'showResetLinkForm'])->name('password.reset.form');
        Route::post('/reset-password', [ProviderAuthController::class, 'submitResetLink'])->middleware('throttle:auth-reset-password')->name('password.reset.submit');

        // Legacy OTP routes safely redirect to the hardened 256-bit reset flow
        Route::get('/reset-password-otp', [ProviderAuthController::class, 'showVerifyReset'])->name('password.verify.form');
        Route::post('/reset-password-otp/resend', [ProviderAuthController::class, 'resendOtp'])->middleware('throttle:auth-forgot-password')->name('password.otp.resend');
        Route::post('/reset-password-otp', [ProviderAuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password')->name('password.otp.reset');
    });

    // ─── 3. Authenticated Service Provider Portal ───
    Route::middleware('provider.auth')->group(function () {
        Route::post('/logout', [ProviderAuthController::class, 'logout'])->name('logout');

        Route::get('/dashboard', [ProviderDashboardController::class, 'index'])->name('dashboard');
        Route::get('/subscription', [ProviderDashboardController::class, 'subscription'])->name('subscription');
        Route::post('/subscription/checkout', [ProviderSubscriptionPaymentController::class, 'checkout'])
            ->middleware('throttle:15,5')
            ->name('subscription.checkout');
        Route::post('/subscription/orders/{order}/check-status', [ProviderSubscriptionPaymentController::class, 'checkStatus'])
            ->name('subscription.check-status');
        Route::get('/wallet', [ProviderDashboardController::class, 'wallet'])->name('wallet');
        Route::get('/profile', [ProviderDashboardController::class, 'profile'])->name('profile');
        Route::put('/profile', [ProviderDashboardController::class, 'updateProfile'])->name('profile.update');
        Route::put('/profile/password', [ProviderDashboardController::class, 'updatePassword'])->name('profile.password');
        Route::get('/profile/documents/{docKey}', [ProviderDashboardController::class, 'downloadDocument'])->name('profile.document');

        // Provider Appointments ("مواعيدي") + 48h Automatic Reminders
        Route::prefix('appointments')->name('appointments.')->group(function () {
            Route::get('/', [ProviderAppointmentController::class, 'index'])->name('index');
            Route::post('/', [ProviderAppointmentController::class, 'store'])->name('store');
            Route::get('/{appointment}/edit', [ProviderAppointmentController::class, 'edit'])->name('edit');
            Route::put('/{appointment}', [ProviderAppointmentController::class, 'update'])->name('update');
            Route::post('/{appointment}/complete', [ProviderAppointmentController::class, 'markCompleted'])->name('complete');
            Route::post('/{appointment}/cancel', [ProviderAppointmentController::class, 'cancel'])->name('cancel');
            Route::delete('/{appointment}', [ProviderAppointmentController::class, 'destroy'])->name('destroy');
        });

        // Provider Invoices (creating requires an active monthly subscription!)
        Route::get('/invoices', [ProviderInvoiceController::class, 'index'])->name('invoices.index');
        Route::middleware('provider.subscribed')->group(function () {
            Route::get('/invoices/create', [ProviderInvoiceController::class, 'create'])->name('invoices.create');
            Route::post('/invoices', [ProviderInvoiceController::class, 'store'])->name('invoices.store');
        });
        Route::get('/invoices/{invoice}', [ProviderInvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/print', [ProviderInvoiceController::class, 'print'])->name('invoices.print');
        Route::get('/invoices/{invoice}/attachment', [ProviderInvoiceController::class, 'downloadAttachment'])->name('invoices.attachment');
        Route::post('/invoices/{invoice}/check-status', [ProviderInvoiceController::class, 'checkStatus'])->name('invoices.check-status');
        Route::post('/invoices/{invoice}/verify-attendance', [ProviderInvoiceController::class, 'verifyAttendance'])
            ->middleware('throttle:attendance-verify')
            ->name('invoices.verify-attendance');

        // Electronic Contracts (EXCLUSIVELY for Serviced Suites / Hotel Apartments Providers)
        Route::prefix('contracts')
            ->name('contracts.')
            ->middleware('provider.serviced_suites')
            ->group(function () {
                Route::get('/', [ProviderContractController::class, 'index'])->name('index');
                Route::middleware('provider.subscribed')->group(function () {
                    Route::get('/create', [ProviderContractController::class, 'create'])->name('create');
                    Route::post('/', [ProviderContractController::class, 'store'])->name('store');
                    Route::get('/{contract}/edit', [ProviderContractController::class, 'edit'])->name('edit');
                    Route::put('/{contract}', [ProviderContractController::class, 'update'])->name('update');
                    Route::post('/{contract}/send', [ProviderContractController::class, 'send'])->name('send');
                    Route::post('/{contract}/cancel', [ProviderContractController::class, 'cancel'])->name('cancel');
                    Route::post('/{contract}/regenerate-pdf', [ProviderContractController::class, 'regeneratePdf'])->name('regenerate-pdf');
                    Route::delete('/{contract}', [ProviderContractController::class, 'destroy'])->name('destroy');
                });
                Route::get('/{contract}', [ProviderContractController::class, 'show'])->name('show');
            });
    });
});

// ─── 4. Isolated Admin Section for Managing Service Providers ───
Route::prefix('admin/service-providers')
    ->name('admin.providers.')
    ->middleware(['auth:web', 'verified', 'can:manageUsers,App\Models\Contract'])
    ->group(function () {
        Route::get('/', [ServiceProviderAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/list', [ServiceProviderAdminController::class, 'index'])->name('index');
        Route::get('/wallets', [ServiceProviderAdminController::class, 'wallets'])->name('wallets.index');

        Route::get('/invoices', [ServiceProviderAdminController::class, 'invoices'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [ServiceProviderAdminController::class, 'showInvoice'])->name('invoices.show');
        Route::get('/invoices/{invoice}/attachment', [ServiceProviderAdminController::class, 'downloadInvoiceAttachment'])->name('invoices.attachment');
        Route::post('/invoices/{invoice}/check-status', [ServiceProviderAdminController::class, 'checkInvoiceStatus'])->name('invoices.check-status');
        Route::post('/invoices/{invoice}/confirm-paid', [ServiceProviderAdminController::class, 'confirmInvoicePaid'])->name('invoices.confirm-paid');
        Route::post('/invoices/{invoice}/resend-attendance-code', [ServiceProviderAdminController::class, 'resendAttendanceCode'])->name('invoices.resend-attendance-code');
        Route::post('/invoices/{invoice}/confirm-attendance', [ServiceProviderAdminController::class, 'confirmAttendance'])->name('invoices.confirm-attendance');

        Route::get('/subscription-settings', [ServiceProviderAdminController::class, 'subscriptionSettings'])->name('subscription-settings.index');
        Route::post('/subscription-settings', [ServiceProviderAdminController::class, 'saveSubscriptionSettings'])->name('subscription-settings.save');

        Route::post('/subscription-orders/{order}/approve', [ServiceProviderAdminController::class, 'approveSubscriptionOrder'])->name('sub-orders.approve');
        Route::post('/subscription-orders/{order}/reject', [ServiceProviderAdminController::class, 'rejectSubscriptionOrder'])->name('sub-orders.reject');
        Route::post('/subscription-orders/{order}/verify', [ServiceProviderAdminController::class, 'verifySubscriptionOrder'])->name('sub-orders.verify');

        Route::get('/mail-settings', [ServiceProviderAdminController::class, 'mailSettings'])->name('mail.index');
        Route::post('/mail-settings', [ServiceProviderAdminController::class, 'saveMailSettings'])->name('mail.save');
        Route::post('/mail-settings/test', [ServiceProviderAdminController::class, 'testMailSettings'])->name('mail.test');

        Route::get('/whatsapp-settings', [ServiceProviderAdminController::class, 'whatsappSettings'])->name('whatsapp.index');
        Route::post('/whatsapp-settings', [ServiceProviderAdminController::class, 'saveWhatsappSettings'])->name('whatsapp.save');
        Route::post('/whatsapp-settings/test', [ServiceProviderAdminController::class, 'testWhatsappSettings'])->name('whatsapp.test');
        Route::get('/whatsapp-settings/bridge-status', [ServiceProviderAdminController::class, 'whatsappBridgeStatus'])->name('whatsapp.bridge-status');
        Route::post('/whatsapp-settings/bridge-connect', [ServiceProviderAdminController::class, 'whatsappBridgeConnect'])->name('whatsapp.bridge-connect');
        Route::post('/whatsapp-settings/bridge-logout', [ServiceProviderAdminController::class, 'whatsappBridgeLogout'])->name('whatsapp.bridge-logout');

        Route::get('/{provider}', [ServiceProviderAdminController::class, 'show'])->name('show');
        Route::put('/{provider}', [ServiceProviderAdminController::class, 'updateProvider'])->name('update');
        Route::get('/{provider}/documents/{docKey}', [ServiceProviderAdminController::class, 'downloadDocument'])->name('document');
        Route::post('/{provider}/subscription/activate', [ServiceProviderAdminController::class, 'activateSubscription'])->name('subscription.activate');
        Route::post('/{provider}/subscription/suspend', [ServiceProviderAdminController::class, 'suspendSubscription'])->name('subscription.suspend');
        Route::post('/{provider}/approve-account', [ServiceProviderAdminController::class, 'approveAccount'])->name('approve-account');
        Route::post('/{provider}/reject-account', [ServiceProviderAdminController::class, 'rejectAccount'])->name('reject-account');
        Route::post('/{provider}/toggle-active', [ServiceProviderAdminController::class, 'toggleActive'])->name('toggle-active');
        Route::post('/{provider}/wallet/settle', [ServiceProviderAdminController::class, 'settleWallet'])->name('wallet.settle');
    });
