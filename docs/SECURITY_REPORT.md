# Thiqa Mobile Application — Security & Store Compliance Report

**Report Date:** 2026-12-08  
**Scope:** Laravel Mobile REST API v1 (`routes/api.php`, `app/Http/Controllers/Api/V1/*`, `app/Http/Middleware/*Mobile*`, `app/Models/Mobile*`, `app/Services/MobilePushNotificationService.php`) + Expo React Native Client (`mobile/`)

---

## 1. Database & Existing Production Integrity Audit

Per Phase 2 critical requirements, verified via `git status` and migration inspection:
- **Zero existing database tables deleted, altered, renamed, or truncated.**
- **Zero destructive migrations** (`migrate:fresh`, `db:wipe`, or seeders were NEVER executed).
- **Strictly additive schema extensions only (2 isolated tables):**
  1. `database/migrations/2026_12_07_010000_create_mobile_api_tokens_table.php` (`mobile_api_tokens`)
  2. `database/migrations/2026_12_07_020000_create_mobile_device_tokens_table.php` (`mobile_device_tokens`)
- **Zero modifications to live `.env`, `config/*`, existing models, existing web controllers, existing Blade views, or existing web routes.**
- Only a single existing file (`bootstrap/app.php`) was minimally updated to register `routes/api.php` and the 3 additive `mobile.*` middleware aliases.

---

## 2. Authentication & Session Security Controls

| Security Control | Implementation | Verification |
| :--- | :--- | :--- |
| **Token Cryptography** | 256-bit CSPRNG token (`bin2hex(random_bytes(32))`) generated in `MobileApiToken::issue()`. Only `hash('sha256', $plain)` is stored in `mobile_api_tokens.token_hash`; plaintext is returned once at login and never logged or stored server-side. | Verified in `MobileApiV1Test` |
| **Constant-Time Verification** | Token lookup compares SHA-256 hashes indexed in DB and enforces `expires_at` (30-day rolling expiration) + `revoked_at === null`. | Verified in `AuthenticateMobileToken` |
| **Global Cross-Platform Revocation** | Every mobile token captures `session_version_snapshot` at issuance and compares it against the live `users.session_version` or `service_providers.session_version` on **every API request**. Changing or resetting a password on either Web or Mobile immediately invalidates all other Web sessions and Mobile Bearer tokens. | Verified in `MobileApiV1Test` |
| **Password Hashing** | Preserves Thiqa's existing **Argon2id** hashing configuration (`config/hashing.php`). | Verified in `SecurityHardeningTest` |
| **Client-Side Secure Storage** | Bearer tokens and biometric preferences are stored exclusively in **`expo-secure-store`** (iOS Keychain Services / Android Keystore-backed `EncryptedSharedPreferences`). Zero use of plaintext `AsyncStorage` for credentials. Android cloud backup of SecureStore is blocked via `@xml/secure_store_backup_rules` & `@xml/secure_store_data_extraction_rules`. | Verified in `mobile/src/api/client.ts` & `AndroidManifest.xml` |
| **Biometric App Lock** | Optional Face ID / Touch ID / Android Biometrics lock (`expo-local-authentication`) protects returning to active sessions on foreground resume (`BiometricLockOverlay`). | Implemented in `AuthContext.tsx` & `UI.tsx` |
| **Rate Limiting & Enumeration Protection** | Mobile auth routes reuse Thiqa's hardened limiters (`throttle:auth-login`, `auth-register`, `auth-forgot-password`, `auth-reset-password`) and `SecurePasswordResetService` constant-time anti-enumeration responses. | Verified in `routes/api.php` & `AdversarialSecurityAndPerformanceTest` |
| **RBAC & Dual Operational Gate** | Strict guard separation (`mobile.auth:provider`, `mobile.auth:web`, `mobile.auth:admin`), provider dual-gate (`mobile.provider.operate` enforces KYC approval + active subscription + `is_active`), `serviced_suites`-only contract gate (`mobile.provider.serviced_suites`), and per-resource ownership checks preventing IDOR. | Verified in `MobileApiV1Test` |

---

## 3. Financial, Payment & Store Policy Compliance

### 3.1 Server-Side Financial Authority
- **Zero Client-Side Trust:** The mobile app NEVER calculates or asserts payment completion. All invoice totals, remaining balances, gateway fees (`Setting::getFeePercentage`), and wallet credits are computed and enforced server-side.
- **Anti-Tampering Middleware:** Existing `VerifyPaymentAmount` middleware inspects all payment creation and checkout requests across `/api/v1/provider/invoices`, `/api/v1/admin/invoices`, `/api/v1/public/*/pay`, and `/api/v1/provider/subscription/checkout`.
- **Idempotent Atomic Wallet Credits:** Provider wallet credits run inside a DB transaction with `lockForUpdate()` (`ProviderWalletService`), guaranteeing an invoice can never double-credit a provider's balance even under concurrent `check-status` calls and gateway webhooks.
- **PCI-DSS Hosted Checkout Isolation:** Customer payments via Telr (Mada, Visa, Mastercard, Apple Pay, Tabby via Telr) and Tamara open in the OS-secured **`expo-web-browser`** (`ASWebAuthenticationSession` on iOS / Chrome Custom Tabs on Android). Card numbers never touch app JavaScript memory or Thiqa servers.

### 3.2 Apple App Store & Google Play Payment Policy Compliance
A mandatory legal/policy distinction was applied during Phase 7:
1. **Customer Invoice & Booking Payments (Telr / Tamara / Apple Pay):**
   - These pay for **real-world physical services consumed outside the app** (hotel/serviced suite stays, event coordination, photography sessions).
   - Explicitly permitted to use external payment gateways under **Apple App Store Review Guideline 3.1.3(e) (Goods and Services Outside of the App)** and **Google Play Payments Policy (Physical Goods & Real-World Services)**.
2. **Provider Monthly SaaS Subscriptions (99 SAR / month):**
   - Because monthly SaaS access unlocks digital invoice/contract creation tools inside the app, linking directly to external web checkout inside an iOS/Android store build risks rejection under **Apple Guideline 3.1.1** and **Google Play Billing Policy**.
   - **Implemented Safeguard:** `EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT` defaults to **`false`** in `.env.example`, `app.config.ts`, and all `eas.json` store build profiles. In store builds, `/(provider)/subscription` operates in **App Store–compliant B2B Reader/Companion Mode** (displays active subscription status, expiry countdown, past orders, and status sync, with no external payment link or CTA violating anti-steering rules; providers manage billing on `thiqa.me` or via approved enterprise channels).

---

## 4. Client Hardening & Secret Scan Findings

### 4.1 Mobile Client Automated Secret Scan
- Executed `mobile/__tests__/core.test.ts` (`Mobile Client Secret Leak Guard`) scanning every file in `mobile/src/`, `mobile/app/`, `mobile/app.config.ts`, `mobile/eas.json`, and `mobile/.env.example`.
- **Result:** **0 secrets exposed.** No Telr auth keys, Tamara tokens, Tabby keys, database credentials, Laravel `APP_KEY`, or Expo push access tokens exist in the mobile client.
- **Push Notification Architecture:** `MobilePushNotificationService` runs exclusively on the Laravel backend using server-side `config('services.expo.access_token')` (optional) — the mobile client only uploads its own device push token (`POST /api/v1/devices/push-token`) over authenticated HTTPS.
- **PDF/Print XSS Hardening:** `buildPrintableInvoiceHtml()` in `mobile/src/components/LuxuryInvoiceView.tsx` HTML-escapes all dynamic fields (`&`, `<`, `>`, `"`, `'`) before passing markup to `expo-print` (verified via automated unit test).
- **Minimal Android Permissions:** Unneeded `android.permission.RECORD_AUDIO` is explicitly stripped via `blockedPermissions` in `mobile/app.config.ts` (`tools:node="remove"` verified in `AndroidManifest.xml`).

### 4.2 Pre-Existing Backend Security Advisory (Action Recommended)
During Phase 1 audit (preserved untouched per strict Phase 2 rules), one pre-existing finding was identified in the legacy Laravel backend:
- **File:** `app/Services/TabbyService.php` (lines 18–20)
- **Observation:** Contains hardcoded Tabby sandbox fallback keys (`pk_test_*` / `sk_test_*`) as defaults inside `env(...)` calls, and calls `env()` inside constructor instead of reading solely from `config/services.php`. (Note: live Tabby payments currently route via Telr Store `36090`, and the mobile app does not interact with `TabbyService` directly.)
- **Recommendation (Post-Approval):** Remove the hardcoded fallback test strings in `app/Services/TabbyService.php` and configure `TABBY_PUBLIC_KEY` / `TABBY_SECRET_KEY` strictly via production `.env` + `config/services.php`.

---

## 5. Production Transport & Infrastructure Checklist
Before submitting to Apple App Store and Google Play, ensure on `https://thiqa.me`:
1. TLS 1.2/1.3 with valid HTTPS certificate (`ForceHttps` middleware active in production).
2. `APP_DEBUG=false` and `APP_ENV=production` in server `.env`.
3. `EXPO_PUSH_ACCESS_TOKEN` (optional, if Expo Enhanced Security for Push Notifications is enabled) stored only in server `.env`, never in mobile `.env`.
4. `.well-known/apple-app-site-association` and `.well-known/assetlinks.json` served over HTTPS with `Content-Type: application/json` (see `docs/DEPLOYMENT_GUIDE.md`).
