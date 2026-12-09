<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome-public');
})->name('home');

Route::get('/terms', function () {
    return view('public.terms');
})->name('terms');

Route::get('/privacy', function () {
    return view('public.privacy');
})->name('privacy');

Route::get('/refund-policy', function () {
    return view('public.refund-policy');
})->name('refund-policy');

// Google Play Data Safety mandatory public Web Account Deletion URL (`https://thiqa.me/delete-account`)
Route::get('/delete-account', [\App\Http\Controllers\PublicAccountDeletionController::class, 'show'])
    ->name('account.delete.show');
Route::post('/delete-account', [\App\Http\Controllers\PublicAccountDeletionController::class, 'destroy'])
    ->middleware('throttle:5,10')
    ->name('account.delete.destroy');

// Apple App Store & Google Play mandatory public Support URL (`https://thiqa.me/support`)
Route::get('/support', function () {
    return view('public.support');
})->name('support');

// iOS Universal Links & Android App Links domain verification endpoints (exact JSON, zero redirect)
Route::get('/.well-known/apple-app-site-association', [\App\Http\Controllers\MobileStoreWellKnownController::class, 'appleAppSiteAssociation'])
    ->name('well-known.apple');
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\MobileStoreWellKnownController::class, 'androidAssetLinks'])
    ->name('well-known.android');

// ─── Public Routes (with Rate Limiting) ────────────────────

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/verify', [VerificationController::class, 'index'])->name('verify.index');
    Route::get('/telr/callback', [\App\Http\Controllers\InvoiceController::class, 'telrCallback'])->name('telr.callback');
    Route::match(['get', 'post'], '/payment/tabby/callback', [\App\Http\Controllers\InvoiceController::class, 'tabbyCallback'])->name('payment.tabby.callback');
    Route::post('/payment/tabby/webhook', [\App\Http\Controllers\InvoiceController::class, 'tabbyWebhook'])->name('payment.tabby.webhook');
    Route::match(['get', 'post'], '/payment/tamara/callback', [\App\Http\Controllers\InvoiceController::class, 'tamaraCallback'])->name('payment.tamara.callback');
    Route::post('/payment/tamara/webhook', [\App\Http\Controllers\InvoiceController::class, 'tamaraWebhook'])->name('payment.tamara.webhook');
    Route::get('/card/{token}', [\App\Http\Controllers\InvoiceController::class, 'publicBookingCard'])->name('booking-card.show');
    // ─── Strict rate limit on payment action (20 attempts per 5 min) ───
    Route::match(['get', 'post'], '/card/{token}/pay', [\App\Http\Controllers\InvoiceController::class, 'selectPaymentMethod'])->middleware('throttle:20,5')->name('booking-card.pay');
    Route::post('/card/{token}/confirm-bnpl', [\App\Http\Controllers\InvoiceController::class, 'confirmBnplPayment'])->middleware('throttle:10,5')->name('booking-card.confirm-bnpl');
    Route::get('/invoice/{token}', [\App\Http\Controllers\InvoiceController::class, 'publicInvoice'])->name('invoices.public');
});

Route::middleware('throttle:10,1')->group(function () {
    Route::get('/sign/{token}', [SignatureController::class, 'show'])->name('sign.show');
    Route::post('/sign/{token}', [SignatureController::class, 'store'])->name('sign.store');
    Route::post('/sign/{token}/reject', [SignatureController::class, 'reject'])->name('sign.reject');
});

// ─── Authenticated Admin Routes ────────────────────────────

Route::middleware(['auth:web', 'verified'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Invoices
    Route::resource('invoices', \App\Http\Controllers\InvoiceController::class)->except(['edit', 'update', 'destroy']);
    Route::get('/invoices/{invoice}/print', [\App\Http\Controllers\InvoiceController::class, 'invoicePrint'])->name('invoices.print');
    Route::get('/invoices/{invoice}/card', [\App\Http\Controllers\InvoiceController::class, 'bookingCard'])->name('invoices.booking-card');
    Route::post('/invoices/{invoice}/check-status', [\App\Http\Controllers\InvoiceController::class, 'checkStatus'])->name('invoices.check-status');
    Route::post('/invoices/{invoice}/retry-telr', [\App\Http\Controllers\InvoiceController::class, 'retryTelr'])->name('invoices.retry-telr');
    Route::post('/invoices/{invoice}/retry-tamara', [\App\Http\Controllers\InvoiceController::class, 'retryTamara'])->name('invoices.retry-tamara');
    Route::post('/invoices/{invoice}/update-payment-link', [\App\Http\Controllers\InvoiceController::class, 'updatePaymentLink'])->name('invoices.update-payment-link');
    Route::post('/invoices/{invoice}/mark-as-paid', [\App\Http\Controllers\InvoiceController::class, 'markAsPaid'])->name('invoices.mark-as-paid');

    // Clients
    Route::resource('clients', ClientController::class);

    // Contracts
    Route::resource('contracts', ContractController::class)->except(['edit', 'update']);
    Route::get('/contracts/{contract}/edit', [ContractController::class, 'edit'])->name('contracts.edit');
    Route::put('/contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
    Route::post('/contracts/{contract}/cancel', [ContractController::class, 'cancel'])->name('contracts.cancel');
    Route::post('/contracts/{contract}/send', [ContractController::class, 'send'])->name('contracts.send');
    Route::post('/contracts/{contract}/regenerate-pdf', [ContractController::class, 'regeneratePdf'])->name('contracts.regenerate-pdf');

    // User Management (Admin only)
    Route::middleware('can:manageUsers,App\Models\Contract')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::post('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle');
        Route::post('/users/{user}/toggle-template', [UserController::class, 'toggleTemplate'])->name('users.toggle-template');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Payment Fees Settings
        Route::get('/settings/payment', [\App\Http\Controllers\SettingController::class, 'index'])->name('settings.payment');
        Route::post('/settings/payment', [\App\Http\Controllers\SettingController::class, 'update'])->name('settings.payment.update');
    });

    // Export
    Route::get('/export/contracts', [ExportController::class, 'contracts'])->name('export.contracts');
    Route::get('/export/customers', [ExportController::class, 'customers'])->name('export.customers');
});

require __DIR__ . '/auth.php';
require __DIR__ . '/service-providers.php';
