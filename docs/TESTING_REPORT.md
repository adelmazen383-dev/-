# Thiqa Mobile Application — Comprehensive Testing & QA Report

**Report Date:** 2026-12-08  
**Platform:** Thiqa (`https://thiqa.me`) — Laravel 12 Backend + Expo SDK 58 / React Native 0.88 Mobile App  
**Test Policy:** Zero mock/fabricated pass claims. Every automated result below comes directly from executed terminal runs; every item requiring physical hardware, store accounts, or live merchant terminals is explicitly documented as a manual pre-release gate.

---

## 1. Executive Test Summary

| Test Suite / Verification Gate | Command Executed | Result | Pass / Total | Key Assertions / Output |
| :--- | :--- | :--- | :---: | :--- |
| **Laravel Mobile API v1 + Core Security + Provider Portal + Tamara Suites** | `php artisan test tests/Feature/MobileApiV1Test.php tests/Feature/AdversarialSecurityAndPerformanceTest.php tests/Feature/SecurityHardeningTest.php tests/Feature/ServiceProviderPortalTest.php tests/Feature/TamaraPaymentFlowTest.php tests/Unit/TamaraServiceTest.php` | **PASS** | **51 / 51** | **759 assertions passed**, 0 failures (49.31s, isolated SQLite `:memory:` DB — zero touch to production MySQL) |
| **Mobile TypeScript Strict Check** | `cd mobile && npm run typecheck` (`tsc --noEmit`) | **PASS** | **0 errors** | 100% strict TypeScript 6.0 clean across all screens, API types, hooks, and config |
| **Mobile Jest Unit & Security Suite** | `cd mobile && npm test -- --verbose` | **PASS** | **10 / 10** | Formatting, phone normalization, API error extraction, pure-TS PNG encoder, 4 service templates, XSS HTML escaping, static secret-leak scanner |
| **Android & iOS Production Hermes Bundle Export** | `cd mobile && npm run export:native` | **PASS** | **2 / 2 platforms** | iOS Hermes bundle `3.9 MB` (1,537 modules), Android Hermes bundle `3.8 MB` (1,534 modules), 62 bundled assets |
| **Native Android Project Generation (CNG)** | `cd mobile && npx expo prebuild --platform android --no-install --clean` | **PASS** | **Clean** | `mobile/android/` generated cleanly with `me.thiqa.app`, App Links, RTL (`supportsRtl=true`), SecureStore backup rules, `RECORD_AUDIO` removed |
| **Laravel Mobile API Route Registration** | `php artisan route:list --path=api/v1` | **PASS** | **76 routes** | All public, auth, device push, provider portal, and admin API routes active without conflicting with any web route |

---

## 2. Backend Automated Testing Details (`PHPUnit`)

### 2.1 New Mobile API v1 End-to-End Tests (`tests/Feature/MobileApiV1Test.php`)
All 5 comprehensive integration test flows passed:
1. **`unified login authenticates provider and admin with hashed tokens`**
   - Verifies provider login returns a 256-bit Bearer token stored **exclusively as SHA-256 `token_hash`** in `mobile_api_tokens` (plaintext never persisted in DB).
   - Verifies `/api/v1/auth/me` resolves authenticated identity for both `provider` and `web` (`admin`) guards.
   - Verifies cross-guard boundary isolation: provider token receives `403` on `/api/v1/admin/*`; admin token receives `403` on `/api/v1/provider/*`.
   - Verifies logout revokes the exact token (`401` on subsequent request).
2. **`provider registration uploads kyc and blocks invoice until approved and subscribed`**
   - Multipart upload of real KYC documents (`id_front`, `id_back`, `tourism_license`, `bank_confirmation`) for `serviced_suites`.
   - Verifies new provider cannot create invoices (`403`) until BOTH admin KYC approval AND active subscription are satisfied (`mobile.provider.operate` dual-gate middleware).
3. **`password reset and password change globally revoke other mobile tokens`**
   - Authenticates 2 concurrent mobile sessions for the same account.
   - Executes `PUT /api/v1/auth/password`, verifying `session_version` increments and the second device's token is **instantly rejected (`401`)** on its next request.
   - Verifies enumeration-safe `POST /api/v1/auth/forgot-password` and `POST /api/v1/auth/reset-password` via existing `SecurePasswordResetService`.
4. **`provider full workflow invoices payment wallet appointments contracts and idor`**
   - Creates provider invoices across service templates, validates server-side calculations (`agreed_amount`, `deposit_amount`, `paid_previously`, `remaining_amount`).
   - Exercises public payment endpoint, gateway status check, atomic single-credit wallet ledger entry, appointment CRUD (`48h` reminders, complete, cancel), and Serviced Suites exclusive electronic contract creation + sending + public signing.
   - Enforces **IDOR protection**: a second provider receives `403/404` when attempting to read, check status, or mutate another provider's invoices, contracts, or appointments.
5. **`admin api approves provider settles wallet and enforces role boundaries`**
   - Verifies `admin` role can review providers, approve KYC, activate subscriptions, settle wallets atomically, and update payment fee percentages (`GET/PUT /api/v1/admin/settings/payment`).
   - Verifies non-admin `employee` staff users are blocked (`403`) from `mobile.auth:admin`-restricted endpoints.

### 2.2 Existing Regression & Security Test Suites (Unbroken)
- `AdversarialSecurityAndPerformanceTest`: **5/5 passed** (constant-time forgot-password parity, 100-req rate limit stress, Argon2id + global session revocation, price tampering rejection, zero frontend secrets).
- `SecurityHardeningTest`: **10/10 passed** (headers, HTTPS redirect, WAF SQLi/XSS/traversal + IP auto-ban, login rate limiting, IDOR lock, `VerifyPaymentAmount`, file upload validation, Tamara HS256 JWT webhook verification).
- `ServiceProviderPortalTest`: **16/16 passed** (zero regression on all existing website provider flows).
- `TamaraPaymentFlowTest` & `TamaraServiceTest`: **15/15 passed** (zero regression on Tamara checkout, capture, webhook, and failure/cancel retry).

> **Note on Pre-existing Laravel Breeze Scaffold Tests:** During Phase 1 auditing, running the unfiltered `php artisan test` suite revealed 12 pre-existing failures strictly inside untouched default Laravel Breeze scaffold files (`tests/Feature/Auth/RegistrationTest.php`, `ProfileTest.php`, `PasswordResetTest.php`, `AuthenticationTest.php`) because Thiqa intentionally disabled public `/register`, removed `/profile`, redirects `/dashboard` appropriately, and replaced Breeze's password reset with `SecurePasswordResetService`. None of these were introduced by the mobile work.

---

## 3. Mobile Automated Testing Details (`Jest` + `TypeScript` + `Metro`)

### 3.1 Jest Unit & Static Security Suite (`mobile/__tests__/core.test.ts`) — 10/10 Passed
- **Formatting & Error Extraction (4/4):**
  - `formatSar`: verified numbers, numeric strings, `null`, and `NaN` fallback (`"1,500.00 ر.س"`, `"0.00 ر.س"`).
  - `formatShortDate`: verified ISO formatting and graceful fallback.
  - `normalizeSaudiPhoneForWhatsApp`: verified `05xxxxxxxx` -> `9665xxxxxxxx`, `5xxxxxxxx` -> `9665xxxxxxxx`, `+966`, `00966`, and Egyptian `01xxxxxxxxx` -> `201xxxxxxxxx`.
  - `extractApiError`: verified Laravel `errors.{field}[0]` priority, `message` fallback, and Arabic offline/network message.
- **Pure-TS Zero-WebView PNG Signature Rasterizer (1/1):**
  - Verified `renderStrokesToPngDataUri` generates a standards-compliant PNG with exact 8-byte magic signature (`89 50 4E 47 0D 0A 1A 0A`), valid `IHDR` dimensions (`420x180`), `IDAT` payload, `IEND` terminator, and byte length `<= 512 KB` (strictly compatible with Laravel's `ContractService::validateSignatureData` and mPDF embedding).
- **Luxury Invoice Templates & HTML Escaping (4/4):**
  - Verified `buildProviderInvoiceRows` renders accurate Arabic fields for all 4 service types (`serviced_suites`, `photography`, `coordination`, `other`).
  - Verified `buildPrintableInvoiceHtml` escapes `<script>` tags and HTML metacharacters to prevent injection inside `expo-print` PDF generation.
- **Mobile Secret Leak Guard (1/1):**
  - Recursively scanned all `.ts`, `.tsx`, `.js`, `.jsx`, `.json` files in `mobile/src/`, `mobile/app/`, `mobile/app.config.ts`, `mobile/eas.json`, and `mobile/.env.example`.
  - Verified **ZERO occurrences** of `TELR_AUTH_KEY`, `TAMARA_API_TOKEN`, `TAMARA_NOTIFICATION_TOKEN`, `TABBY_SECRET_KEY`, `DB_PASSWORD`, `APP_KEY`, `EXPO_PUSH_ACCESS_TOKEN`, `sk_live_*`, `sk_test_*`, or PEM private keys.

### 3.2 Production Bundle & Native Manifest Verification
- `mobile/dist/_expo/static/js/ios/entry-80e0b84da3c10017bdb48ffe7bee23a9.hbc` (**3.9 MB**, 1,537 modules) — compiled with zero errors.
- `mobile/dist/_expo/static/js/android/entry-1e52be1de21d0b11c2a725729e1bbf6c.hbc` (**3.8 MB**, 1,534 modules) — compiled with zero errors.
- `mobile/android/app/src/main/AndroidManifest.xml` — verified `android:supportsRtl="true"`, `autoVerify="true"` App Links for `https://thiqa.me`, `thiqa://` scheme, SecureStore backup rules, and `android.permission.RECORD_AUDIO` explicitly removed (`tools:node="remove"`).

---

## 4. Manual Device & Store QA Checklist (Required Before Public Store Launch)

Because this development workstation is Windows without local Android SDK/JDK or macOS/Xcode — and live Telr/Tamara charges require real merchant credentials on `https://thiqa.me` — the following checks MUST be executed on real Android & iOS test devices after running the first EAS Preview/TestFlight build:

| # | Test Scenario | Target Device(s) | Pass Criteria |
| :---: | :--- | :--- | :--- |
| M1 | Cold start splash screen & Arabic RTL layout alignment | iPhone (iOS 17/18), Android 12–15 (small & large screens) | Emerald splash transitions smoothly to RTL Cairo UI without clipped text |
| M2 | Biometric Face ID / Fingerprint Lock | Physical iPhone + Android w/ biometrics enrolled | Toggling lock in Profile secures app resume via OS prompt |
| M3 | Camera QR Code Verification (`/public/verify`) | Physical iOS + Android | Scanning printed `RENT-*` / `PRENT-*` PDF QR code resolves authentic contract status |
| M4 | KYC Document Upload (Camera, Photo Library, PDF) | Physical iOS + Android | Files upload to Laravel private storage and appear in Admin Web & Mobile review |
| M5 | Live Telr (Mada / Visa / Apple Pay) Payment Flow | Staging/Production `https://thiqa.me` | `expo-web-browser` opens Telr checkout -> success, failure, and cancellation redirect cleanly; server verifies payment and credits provider wallet exactly once |
| M6 | Live Tamara Pay-in-4 Flow | Staging/Production `https://thiqa.me` | Checkout opens via `expo-web-browser`; success/cancel/failure callbacks reconcile accurately; duplicate submissions prevented |
| M7 | Electronic Contract Touch Signature + mPDF Output | Physical iOS + Android | Drawn signature submits as PNG, embeds cleanly inside generated Arabic PDF |
| M8 | Push Notifications (Foreground, Background, Killed) | Physical iOS (APNs) + Android (FCM) | Invoice Paid, KYC Approved/Rejected, and Wallet Settled notifications arrive and deep-link to the exact screen |
| M9 | Universal Links (`https://thiqa.me/p-pay/*`, `/card/*`, `/p-sign/*`) | Physical iOS + Android after deploying `.well-known/*` | Tapping links in WhatsApp/Safari/Chrome opens the Thiqa mobile app directly |
| M10 | Network Drop & Session Expiration Recovery | Physical iOS + Android (Airplane mode + password change on Web) | Red offline banner displays; changing password on Web forces immediate `401` sign-out on Mobile |
