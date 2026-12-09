# Thiqa (`thiqa.me`) — Phase 1 Complete Project Audit

- **Audit Date:** 2026-12-07
- **Platform:** Thiqa (`https://thiqa.me`) — Contract Documentation, Booking Invoices & Isolated Service Providers Portal (Saudi Arabia, SAR, Arabic RTL)
- **Audit Scope:** Full read-only inspection of `composer.json`, `package.json`, `bootstrap/`, `config/`, `routes/`, `app/` (Controllers, Models, Middleware, Services, Enums, Policies, Requests, Jobs, Mail, Commands), `database/migrations/`, `resources/views/`, `resources/css/`, `public/images/`, and `tests/`.

---

## 1. Core Technology & Environment Inventory

| Component | Verified Value | Notes |
| :--- | :--- | :--- |
| **Framework** | Laravel `^12.0` (`laravel/framework`) | Modern Laravel 12 `bootstrap/app.php` middleware & routing configuration |
| **PHP Version** | `^8.2` (Local: `8.2.12`, Production: `8.4.28`) | Argon2id (`PASSWORD_ARGON2ID`), GD WebP, Imagick, `phpredis` verified |
| **Primary Database** | MySQL (Production) / SQLite `:memory:` (PHPUnit) | 18 active tables across core platform, Spatie RBAC, Service Providers, and security auth |
| **Cache / Queue / Session** | Redis (`phpredis`) in production | Database/file fallback in `.env.example`; `array`/`sync` in `phpunit.xml` |
| **Web Frontend** | Blade + Tailwind CSS + Alpine.js v3 + Vite v7 + Flatpickr | Full Arabic RTL (`dir="rtl"`), `Cairo` Google Font |
| **PDF & QR Generation** | `mpdf/mpdf ^8.3`, `barryvdh/laravel-dompdf ^3.1`, `khaled.alshamaa/ar-php`, `simplesoftwareio/simple-qrcode ^4.2` | Generates RTL Arabic draft & signed contracts with embedded PNG signatures & QR verification codes |
| **RBAC / Authorization** | `spatie/laravel-permission ^6.25` + `App\Policies\ContractPolicy` | Roles: `admin`, `employee` on `web` guard; completely isolated `provider` guard for `ServiceProvider` |
| **Existing REST API** | **None (`routes/api.php` absent; Sanctum/Passport not installed)** | Only JSON endpoints are public signing (`POST /sign/{token}`, `POST /p-sign/{token}`), payment webhooks, and optional JSON responses on `/card/{token}/pay` & forgot-password |
| **Local Mobile Toolchains** | Node.js `v24.15.0`, npm `11.12.1`, Git installed | Flutter/Dart & Xcode absent; React Native with Expo + EAS Build is optimal |

---

## 2. Authentication & Security Architecture

### 2.1 Dual Isolated Guards with Unified Login
- **`web` Guard (`App\Models\User`)**: Admin and Staff users (`admin` and `employee` roles). Public registration is intentionally disabled (`routes/auth.php`).
- **`provider` Guard (`App\Models\ServiceProvider`)**: Isolated Service Providers portal (`coordination`, `photography`, `serviced_suites`, `other`). Public self-registration with mandatory KYC document uploads (`Provider\AuthController::register`).
- **Unified Login (`App\Http\Requests\Auth\LoginRequest::authenticateUnified`)**:
  - Single login screen (`POST /login`) strictly accepts Email + Password (phone login rejected).
  - Checks `web` guard first, then `provider` guard.
  - Verifies `is_active = true` on both guards.
  - Transparently upgrades legacy Bcrypt hashes to `Argon2id` (`Hash::needsRehash()`).

### 2.2 Existing Hardened Security Controls
1. **Password Hashing**: `Argon2id` (`config/hashing.php`, memory 65536, time 4, threads 1).
2. **Global Session Revocation**: `session_version` column on both `users` and `service_providers` enforced by `EnsureSessionVersionValid` middleware; password reset/update increments `session_version`, rotates `remember_token`, and purges `sessions` rows.
3. **Hardened Password Reset (`SecurePasswordResetService`)**:
   - Constant-time enumeration-safe HTTP response (`~15–30ms`) via queued `ProcessPasswordResetRequestJob`.
   - 256-bit CSPRNG hex token (`bin2hex(random_bytes(32))`), stored **exclusively as SHA-256 `token_hash`** in `secure_password_reset_tokens`.
   - Strict 15-minute TTL, single-use atomic burn (`lockForUpdate()`), 15-minute scheduled purge (`auth:purge-expired-reset-tokens`).
4. **Distributed Rate Limiters (`AppServiceProvider`)**:
   - `auth-login`: 5/15m per `email|ip` + 20/15m per IP.
   - `auth-register`: 5/15m per IP.
   - `auth-forgot-password`: 3/hr per normalized email + 10/hr per IP.
   - `auth-reset-password`: 5/15m per IP.
5. **Global Security Middleware Stack (`bootstrap/app.php`)**:
   - `ForceHttps` (production HTTPS redirect)
   - `SecurityHeaders` (HSTS, CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy)
   - `SuspiciousActivityMonitor` (WAF detecting SQLi, XSS, traversal, sensitive probes, scanner UAs; 5-strike 24h IP ban; redacts sensitive fields)
   - `VerifyPaymentAmount` (enforces `1 <= amount <= 500000` on payment/invoice routes)
6. **File Upload Hardening (`ProviderDocumentService`)**:
   - Private `local` disk storage (never publicly accessible).
   - Server-side `finfo` magic-byte MIME validation (JPG/PNG/WEBP/PDF only, max 5MB).
   - Anti-polyglot payload scan (`<?php`, `<script`, `<svg`, `<!doctype html`).
   - Automatic GD image resizing (`<= 1600px`) & WebP re-encoding (strips EXIF & trailing payloads).
   - Authenticated inline/download streaming (`streamResponse`) with `X-Content-Type-Options: nosniff` & `Cache-Control: private, no-store`.

### 2.3 Security Observations Identified During Audit
- **Legacy `TabbyService.php` fallback keys**: Lines 18–20 contain hardcoded Tabby sandbox test keys (`pk_test_*` / `sk_test_*`) as `env()` fallback defaults. While Tabby live traffic is routed via Telr (`Store 36090`) and these are public sandbox keys, the mobile app must never touch Tabby directly and backend fallbacks should remain server-side only.
- **Mobile API Authentication Gap**: Because session cookies + CSRF tokens are fragile for native Android/iOS apps, we must introduce a dedicated, hashed Bearer token architecture (`mobile_api_tokens`) tied to `session_version` so global revocation on password change/reset automatically invalidates all mobile tokens alongside web sessions.
- **Baseline Test Suite Health**: Running `php artisan test` confirms all **46 custom Thiqa security, payment, provider portal, and performance tests PASS (59 total passing, 716 assertions)**. The 12 failing tests are untouched default Laravel Breeze scaffold tests (`RegistrationTest`, `ProfileTest`, `PasswordResetTest`, `AuthenticationTest`) whose expectations predate Thiqa's custom disabled public registration, removed `/profile` route, custom redirect to `/contracts`, and custom `SecurePasswordResetService`.

---

## 3. Payment & Invoice Architecture

Thiqa operates **three strictly isolated payment pipelines** sharing Telr & Tamara credentials (read strictly from server `config/services.php`):

| Pipeline | Model / Table | Public Payment Entry | Callbacks & Webhooks | Fee Logic | Wallet Settlement |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **1. Core Booking Invoices** | `Invoice` (`invoices`) | `/card/{booking_card_token}` (`POST /card/{token}/pay`) | `/telr/callback`, `/payment/tamara/callback`, `/payment/tamara/webhook`, `/payment/tabby/*` | `Setting::getFeePercentage()` (Visa 5%, Apple Pay 5%, Tabby 15%, Tamara 15%) | Core platform revenue (no provider wallet) |
| **2. Service Provider Customer Invoices** | `ProviderInvoice` (`provider_invoices`) | `/p-pay/{public_token}` (`POST /p-pay/{token}/pay`) | `/p-pay/telr/callback`, `/p-pay/tamara/callback`, `/p-pay/tamara/webhook` | `ProviderInvoice::calculateTotalForMethod()` (customer absorbs gateway fee; net `amount` credited to provider) | **Atomic & idempotent** `ProviderWalletService::creditFromInvoice()` using `lockForUpdate()` + `wallet_credited_at` |
| **3. Provider Monthly Subscriptions** | `ProviderSubscriptionOrder` (`provider_subscription_orders`) | `POST /provider/subscription/checkout` | `/p-sub-pay/telr/callback`, `/p-sub-pay/tamara/callback`, `/p-sub-pay/tamara/webhook` | Live admin-configured plan prices (1M/3M/6M/12M) via `ProviderSubscriptionConfigService` | Auto-activates `provider_subscriptions` upon server-to-server gateway verification; `approval_status` stays admin-gated |

### Gateway Verification Rules (Preserved Server-Side)
- **Telr (`secure.telr.com/gateway/order.json`)**: Supports `card` (Mada/Visa/MC), `applepay`, and `tabby` (`ivp_panels`). Verification uses `ivp_method=check`; status code `3` = Authorised (Paid), `2` = Pending, `-1` = Declined, `-2` = Cancelled.
- **Tamara (`api.tamara.co`)**: Pay-in-4 instalments (`PAY_BY_INSTALMENTS`, SAR, `ar_SA`). Server verifies via `GET /orders/{id}` → if `approved`, invokes `POST /orders/{id}/authorise` → if not `auto_captured`, invokes `POST /payments/capture`. Webhooks strictly verified via HS256 JWT signature (`TAMARA_NOTIFICATION_TOKEN`).

---

## 4. Complete User Journeys

### Journey A: Service Provider (Primary Mobile Audience)
1. **Onboarding & KYC**: Register via `/provider/register` choosing one of 4 service types (`coordination`, `photography`, `serviced_suites`, `other`), bank IBAN details, and service-specific KYC documents (National ID front/back, Tourism License, Commercial/Freelance Doc, Photography License).
2. **Dual Operational Gate (`ServiceProvider::canOperate()`)**:
   - Gate 1: Admin KYC Approval (`approval_status === 'approved'` and `is_active === true`).
   - Gate 2: Active Paid Subscription (`subscription_status === 'active'` and `subscription_ends_at > now()`).
3. **Invoice Issuance & Payment Collection**:
   - Create tailored luxury invoice for their service type (`coordination`, `photography`, `serviced_suites`, `other`) with optional quote attachment (image/PDF).
   - Share public payment link (`/p-pay/{public_token}`) via WhatsApp or native share sheet.
   - Customer pays via Apple Pay, Mada/Visa/MC, Tabby (4x), or Tamara (4x).
   - Verified payment atomically credits `wallet_balance` and logs a `credit` entry in `provider_wallet_transactions`.
   - Provider can manually trigger live gateway status sync (`check-status`) or preview/print/share invoice.
4. **Serviced Suites Electronic Contracts (Exclusive to `serviced_suites`)**:
   - Create contract standalone or pre-filled directly from an invoice (`?invoice_id=`).
   - Generates draft Arabic RTL PDF with QR verification code.
   - Two-step public electronic signing (`/p-sign/{verification_token}`): Step 1 Lessee signs → `signed_by_lessee`; Step 2 Lessor signs → `signed` + final signed PDF with embedded signatures & timestamps/IPs.
5. **Appointments Organizer ("مواعيدي")**:
   - Full CRUD + mark completed / cancel.
   - Automatic **48-hour upcoming reminders** (with **6-hour urgent highlighting**) displayed on dashboard & pushed via mobile notifications.
6. **Wallet & Payouts**:
   - View live `wallet_balance`, `total_earned`, `total_settled`, registered bank IBAN, and paginated transaction ledger (`credit` & `payout`).
   - End-of-day/periodic settlements executed by Admin.
7. **Account & Security**:
   - Profile details, KYC docs, and bank IBAN are **strictly read-only** for KYC integrity (edit requests go to Admin via WhatsApp/support).
   - Self-service password change (Argon2id + global session/token revocation).

### Journey B: Admin & Staff (`web` guard)
- **Staff (`employee`)**: Manage core clients, core contracts (create/edit/send/regenerate PDF), and core invoices (create, booking card, Taotheeq/Sindi print templates, check Telr/Tamara status, retry payment link, manual link update, mark paid, convert paid invoice directly to contract).
- **Admin (`admin`)**: Full Executive Dashboard (cached metrics + 6-month chart + expiring contracts), contract cancel/delete, staff user management, payment fee percentages, streaming CSV exports, AND the complete **Isolated Service Providers Admin Console** (metrics dashboard, pending KYC approval/rejection queue, provider dossier editing, manual subscription activation/suspension, subscription pricing & contact settings, provider invoices oversight & manual confirmation, wallets & settlement payouts, SMTP settings).

### Journey C: Public End-Customer / Guest
- View Thiqa services, Terms, Privacy Policy, Refund Policy.
- Verify any contract (`RENT-*` or `PRENT-*`) via contract number or QR code (`/verify`).
- View & pay public booking cards (`/card/{token}`) or provider invoices (`/p-pay/{token}`).
- Review & electronically sign or reject contracts (`/sign/{token}`, `/p-sign/{token}`).

---

## 5. Brand Identity & Visual System Audit

| Token | Value | Usage in `thiqa.me` |
| :--- | :--- | :--- |
| **Brand Logo (Primary)** | `public/images/image.png` / `.webp` | Gold geometric shield monogram + "توثيق العقود" Arabic wordmark |
| **Brand Logo (Luxury Crest)** | `public/images/thiqa-gold-logo.png` / `.webp` | Metallic gold shield icon on dark obsidian surfaces |
| **Primary Emerald Deep** | `#064e3b` / `#022c22` | App headers, navigation bars, executive status banners, hero backgrounds |
| **Primary Emerald Action** | `#059669` / `#10b981` | Primary CTAs, active tabs, success badges, progress checkmarks |
| **Emerald Highlight** | `#34d399` / `#a7f3d0` / `#ecfdf5` | Brand accents on dark surfaces, soft tinted chips & alert backgrounds |
| **Luxury Obsidian** | `#141311` | Luxury electronic invoice header, financial amount-due hero cards |
| **Luxury Gold** | `#c8a464` / `#d4af37` / `#e5cfa0` | Gold accents on obsidian invoice headers, VIP badges, borders |
| **Neutral Canvas & Surface** | `#f1f5f9` / `#f8fafc` / `#ffffff` | Screen backgrounds and elevated cards (`border: #e2e8f0`) |
| **Typography** | `Cairo` (400–900) | Primary Arabic RTL typeface across all screens, tabular numbers for SAR amounts |
| **Semantic Palette** | Amber `#d97706`, Rose `#e11d48`, Indigo `#4f46e5`, Tabby `#3efeba`, Tamara `#fb923c` | Status badges, urgent 6h alerts, wallet accents, BNPL method branding |
