# Technical Specification (`spec.md`) — `thiqa.me` Security, Auth & Performance Hardening

- **Project:** `thiqa.me` (Contract Documentation & Isolated Service Providers Portal)
- **Mode:** `(B)` Full Audit, Refactor & Production Hardening of Existing Codebase
- **Tech Stack:** Laravel 12 · PHP 8.4.28 · MySQL (localhost) · Redis (`phpredis`, active on `127.0.0.1:6379`) · Tailwind CSS / Vite
- **Target Traffic Scale:** Medium-to-High (hundreds to thousands of daily users, burst-safe via Redis cache, Redis queues, and indexed MySQL queries)
- **Live Server Verified Capabilities (`191.218.161.215`):**
  - `PHP 8.4.28`, `PASSWORD_ARGON2ID = YES`, `GD WebP = YES`, `Imagick = YES`, `phpredis = YES`
  - `redis-server` = `active` (`redis-cli ping` -> `PONG`)
  - User `crontab` available (currently empty — no scheduler or queue worker configured yet)
  - Current `.env` drivers: `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `HASH_DRIVER` unset (defaults to `bcrypt`)

---

## 1. Current-State Read-Only Audit Findings

| Area | Current State | Gaps to Fix |
| :--- | :--- | :--- |
| **1.1 Secret API Keys** | All Telr, Tamara, and mail secrets read via `env()` / encrypted DB settings; zero secrets in JS/Blade. | Add automated assertion test verifying zero secret patterns in `public/build/` and Blade views; add Monthly Spending Limits reminder in deployment notes. |
| **1.2 DB Access & Tenant Isolation (MySQL Equivalent of RLS)** | MySQL runs locally (`127.0.0.1:3306`, port `3306` firewalled externally); no public anon DB key exists. | Verify least-privilege MySQL grants on `thiqa` user; audit & test strict cross-tenant ownership isolation across all provider/admin endpoints (`service_provider_id` & `auth:web` guard boundaries). |
| **1.3 Server-Side Validation & Pricing** | Server computes subscription prices & payment fees; `VerifyPaymentAmount` guards invalid numbers. | Expand adversarial tampering tests (negative/zero/forged price/plan/status payloads via direct JSON/POST calls on invoices, subscriptions, and contracts). |
| **1.4 Distributed Rate Limiting** | `CACHE_STORE=database`; `/login` is `throttle:5,1`; `/forgot-password` lacks dual per-email + per-IP hourly limits. | Switch cache/rate-limiter store to **Redis** (`CACHE_STORE=redis`); enforce Login `5 attempts / 15 minutes` and Forgot Password `3/hr per email` + `10/hr per IP` in Redis. |
| **1.5 `.env` & Git Hygiene** | `.env` was **never committed** in Git history (only `.env.example` exists in `git log --all`). | Expand `.gitignore` to cover `.env.*` (with `!.env.example`) so `.env.local` / `.env.staging` can never be committed accidentally. |
| **2.1–2.5 Forgot Password & Auth** | **Admin (`/forgot-password`)**: leaks email existence (enumeration), synchronous mail (timing leak), 60-min TTL, Bcrypt, no global session revocation. **Provider (`/provider/forgot-password`)**: uses **6-digit numeric OTP**, synchronous SMTP (timing leak), Bcrypt, no global session revocation, no cron cleanup. | Unify BOTH Admin & Provider Forgot Password on: **(a)** identical generic HTTP `200` / uniform response & constant-time surface (~30ms) via background Redis Queue job; **(b)** 32-byte (`random_bytes(32)`, 64 hex) CSPRNG link token stored **only as SHA-256 `token_hash`**; **(c)** `15-minute` strict TTL + single-use burn + scheduled Cron purge every 15 min; **(d)** queued email worker with automatic retries & backoff (`10s, 60s, 300s`); **(e)** `Argon2id` password hashing + atomic global session & `remember_token` revocation across ALL devices (`session_version` + `sessions` table purge). |
| **3.1 DB Indexes & N+1** | `DashboardController::getMonthlyChartData()` runs **12 queries in a loop**; `ServiceProviderAdminController::dashboard()` runs **13 uncached queries** (4 in a `foreach` loop); `layouts/app.blade.php` runs uncached pending count on every admin load; missing composite indexes on `contracts`, `customers`, `invoices`, `provider_invoices`, `service_providers`, `password_reset_tokens`. | Add composite migration indexes; refactor loops into grouped SQL aggregate queries; cache dashboard aggregates & sidebar badges in Redis with write-time invalidation. |
| **3.2 Pagination** | Most listings paginate, but `ExportController` runs unbounded `->get()` (risks OOM + CSV formula injection), and `wallets` / `pendingAccounts` / `ContractController::create` use unbounded `->get()`. | Convert CSV exports to `streamDownload()` with `chunk(500)` + CSV injection sanitization; paginate/bound remaining list queries (`LIMIT 20` default). |
| **3.3 Image Optimization & Lazy Loading** | `public/images/image.png` is **579.2 KB** raw PNG and `thiqa-gold-logo.png` is **157.2 KB**; uploaded KYC/quote images are stored raw up to 5 MB; **21 non-print `<img>` tags** lack `loading="lazy"`. | Convert static logos to compressed **WebP** (with PNG fallback where needed by PDF engines); auto-resize (`<= 1600px`) & convert uploaded JPG/PNG images to lightweight **WebP** in `ProviderDocumentService` (keeping PDFs intact); add `loading="lazy"` on below-the-fold images. |
| **3.4 Caching** | `Setting` caches individually in DB cache; dashboards & lookup tables hit MySQL directly. | Move `CACHE_STORE` to **Redis**; cache `Setting`, `ProviderSubscriptionConfigService`, active `ContractTemplate`s, admin pending count, and dashboard metrics with explicit invalidation hooks. |
| **3.5 Skeleton Loading** | No skeleton placeholders exist during page transitions, filter submits, or image loads. | Add reusable Blade Skeleton Loading components (`<x-skeleton>`) + lightweight Alpine/JS transition skeleton overlays for tables, cards, and async image previews so users never see blank white flashes. |

---

## 2. Detailed Architectural Decisions

### 2.1 Unified Hardened Password Reset Flow (Both Admin `users` & Service Providers `service_providers`)
1. **Endpoint Behavior (Unified Response + Constant-Time Surface):**
   - `POST /forgot-password` (Admin) and `POST /provider/forgot-password` (Service Provider) — plus JSON API support returning exact `HTTP 200 OK` when `Accept: application/json` is sent (so both web users and automated adversarial timing/enumeration tests see identical status & payload!).
   - **Unified Generic Message (identical whether email exists or not):**
     `"إذا كان هذا البريد الإلكتروني مسجلاً لدينا، فقد تم إرسال رابط إعادة تعيين كلمة المرور خلال لحظات."`
   - **Timing Attack Elimination:** The HTTP controller performs ONLY:
     1. Syntax validation (`email` format)
     2. Distributed Redis dual rate-limit check (`3/hr per normalized email` + `10/hr per IP`)
     3. Immediate dispatch of an asynchronous queued job (`ProcessPasswordResetRequestJob::dispatch($guard, $email, $ip)->onQueue('mail')`)
     4. Immediate constant-time response (`~15–30ms`) — **zero DB lookup and zero SMTP calls inside the HTTP request!**
2. **Cryptographic Token Storage & Lifecycle (Table `secure_password_reset_tokens`):**
   - Columns: `id`, `guard` (`web` | `provider`), `authenticatable_id`, `email_hash` (SHA-256 of lowercase email), `token_hash` (unique `char(64)` — SHA-256 of raw 64-hex token), `ip_address`, `expires_at` (indexed), `used_at` (nullable), `created_at`.
   - Raw token generated strictly via `bin2hex(random_bytes(32))` (256 bits of entropy = 64 hex chars).
   - **Plaintext raw token is NEVER stored anywhere** — it is placed ONLY in the outbound email link (`/reset-password/{rawToken}` or `/provider/reset-password/{rawToken}`), while only `hash('sha256', $rawToken)` is written to `secure_password_reset_tokens.token_hash`.
   - Lookup hashes the incoming token and verifies with `hash_equals()`, checks `used_at === null` and `expires_at->isFuture()` (**strict 15-minute TTL**).
   - **Single-Use Atomic Burn:** Inside `DB::transaction()` with `lockForUpdate()`, sets `used_at = now()` on the used token and invalidates any other active tokens for that `(guard, authenticatable_id)`.
   - **Automatic Cleanup:** Scheduled Laravel command `auth:purge-expired-reset-tokens` running every 15 minutes via `routes/console.php` + server `crontab`.
3. **Async Email Delivery via Redis Queue + Worker + Retry:**
   - `ProcessPasswordResetRequestJob` implements `ShouldQueue` with `$tries = 3`, `$backoff = [10, 60, 300]`, `$timeout = 30`.
   - Inside the worker: looks up the account, invalidates prior unused tokens, creates the hashed 256-bit token, applies `MailConfigService::apply()` (for provider SMTP), and dispatches the email. Transient SMTP failures automatically retry with exponential backoff; permanent failures land in `failed_jobs` and log cleanly to `security` channel without leaking tokens.
   - Note on legacy 6-digit OTP routes (`/provider/reset-password-otp`): Replaced cleanly by the 256-bit secure link flow (`/provider/reset-password/{token}`) while keeping a safe redirect from the old URL to `/provider/forgot-password` so bookmarked links never 404.
4. **Argon2id Hashing + Atomic Global Session & Remember-Token Revocation:**
   - Publish `config/hashing.php` with default driver `env('HASH_DRIVER', 'argon2id')` (`memory => 65536`, `threads => 1`, `time => 4`) — note Laravel transparently verifies legacy `bcrypt` hashes on existing logins and seamlessly rehashes to `argon2id` on password reset/change (zero disruption to existing users!).
   - Add `session_version` (`unsignedInteger`, default `1`) column to BOTH `users` and `service_providers`.
   - Store `auth_session_version` inside the session upon login. A lightweight middleware check verifies `session('auth_session_version') === $authenticatable->session_version` on every authenticated request.
   - On password reset (inside the same DB transaction):
     1. Hash new password with `Argon2id` (`Hash::driver('argon2id')->make($newPassword)`).
     2. Rotate `remember_token = Str::random(60)`.
     3. Increment `session_version` (`session_version + 1`).
     4. Delete all matching rows in `sessions` table (`where('user_id', $user->id)` for `web` guard).
     -> **Every existing session and remember cookie on every device/browser is revoked instantaneously and atomically!**

### 2.2 Distributed Redis Rate Limiting
- Configure `config/cache.php` and live `.env` to use `CACHE_STORE=redis` (with automatic `array`/`file` fallback in PHPUnit `phpunit.xml` so tests run cleanly without requiring a local Windows Redis server, AND dedicated Redis/Cache limiter stress tests!).
- Named rate limiters in `AppServiceProvider`:
  - `auth-login`: **5 attempts per 15 minutes** per `email|ip` + **20 attempts per 15 minutes** per IP.
  - `auth-register`: **5 attempts per 15 minutes** per IP.
  - `auth-forgot-password`: **3 attempts per 60 minutes per normalized email** AND **10 attempts per 60 minutes per IP**.
  - `auth-reset-password`: **5 attempts per 15 minutes** per IP.

### 2.3 Database Indexes, Caching, WebP Images & Skeletons
- **New Composite Indexes Migration (`2026_11_30_010000_add_performance_indexes.php`):**
  - `contracts`: `['status', 'end_date']`, `['status', 'created_at']`, `['signed_at']`
  - `customers`: `['type', 'name']`, `['email']`
  - `invoices`: `['status', 'created_at']`, `['user_id', 'created_at']`, `['phone']`
  - `provider_invoices`: `['service_provider_id', 'status', 'created_at']`
  - `provider_wallet_transactions`: `['service_provider_id', 'created_at']`
  - `service_providers`: `['is_active', 'subscription_status', 'subscription_ends_at']`, `['wallet_balance']`
  - `password_reset_tokens`: `['created_at']`
- **Caching Strategy (Redis):**
  - `Setting::get()` (3600s, invalidated on `Setting::set()`)
  - `admin.providers.dashboard_metrics` (120s, invalidated on provider register/approve/invoice paid/wallet settle/sub activate)
  - `admin.pending_accounts_count` (120s, invalidated on register/approve/reject)
  - `dashboard_monthly_chart` (300s, replacing 12 looped queries with 2 grouped queries!)
  - `active_contract_templates` (3600s)
- **Image Optimization (`WebP`) & Lazy Loading:**
  - Generate optimized WebP versions of `public/images/image.webp` (from 579 KB PNG -> ~25 KB) and `public/images/thiqa-gold-logo.webp` (from 157 KB PNG -> ~18 KB) while keeping `.png` files intact for mPDF/DomPDF print templates that require PNG.
  - Upgrade `ProviderDocumentService::store()` to resize uploaded JPG/PNG/WEBP images exceeding `1600px` max dimension and re-encode them to clean, metadata-stripped, compressed **WebP** (quality `82`) via GD — simultaneously shrinking file size by ~75% AND stripping EXIF/polyglot payloads! (PDF uploads remain strictly validated untouched PDFs.)
  - Add `loading="lazy" decoding="async"` across all below-the-fold `<img>` tags.
- **Skeleton Loading:**
  - Add reusable Blade component `<x-skeleton />` (card/table/stats variants with smooth pulse shimmer) and wire a lightweight navigation/filter skeleton overlay in `layouts/app.blade.php` and `layouts/provider.blade.php` + image skeleton placeholders on KYC document cards so no blank white screen ever appears.

---

## 3. Phased Implementation Plan (Two-Way Review After Every Phase)

We will execute strictly one phase at a time, performing an explicit self-audit and awaiting your confirmation before moving to the next phase:

- **Phase 1 — Git Hygiene, Argon2id Hashing & Global Session Revocation Infrastructure**
  - Harden `.gitignore` (`.env.*`, `!.env.example`)
  - Publish `config/hashing.php` defaulting to `argon2id`
  - Migration adding `session_version` to `users` & `service_providers` + `EnsureSessionVersionValid` middleware on both guards + password update revocation hooks
- **Phase 2 — Hardened Forgot Password (256-bit Hashed Tokens, 15m TTL, Single-Use, Constant-Time Surface, Async Queue Job + Retry & Cron Purge)**
  - `secure_password_reset_tokens` migration + `SecurePasswordResetToken` model
  - `SecurePasswordResetService` + queued `ProcessPasswordResetRequestJob` (`$tries = 3`, exponential backoff) + `SecurePasswordResetMail`
  - Refactor BOTH Admin (`/forgot-password`, `/reset-password/{token}`) and Provider (`/provider/forgot-password`, `/provider/reset-password/{token}`) controllers & views
  - Register `auth:purge-expired-reset-tokens` command + 15-min schedule in `routes/console.php`
- **Phase 3 — Distributed Redis Rate Limiting & Server-Side Validation Hardening**
  - Define named rate limiters in `AppServiceProvider` (`auth-login` 5/15m, `auth-forgot-password` 3/hr email + 10/hr IP, `auth-register` 5/15m, `auth-reset-password` 5/15m)
  - Apply to all auth routes; verify MySQL user privileges and server-side validation across all payment/subscription/invoice endpoints
- **Phase 4 — Database Performance (Composite Indexes, Zero N+1 Refactors, Streaming Exports, Pagination & Redis Caching)**
  - Composite indexes migration
  - Refactor `DashboardController::getMonthlyChartData()`, `ServiceProviderAdminController::dashboard()`, `layouts/app.blade.php` sidebar badge, `ExportController` (`streamDownload` + `chunk(500)` + CSV formula protection), and bounded/paginated queries
- **Phase 5 — Frontend Speed (WebP Optimization Pipeline, `loading="lazy"` & Skeleton Loading UI)**
  - Generate WebP site logos + update non-PDF views; upgrade `ProviderDocumentService` to resize & convert uploaded images to compressed WebP (stripping EXIF/polyglots); add `loading="lazy"` across views; add `<x-skeleton>` components & loading overlays
- **Phase 6 — Mandatory Adversarial Security & Performance Test Suite + Live Production Deployment (`thiqa.me`)**
  - Write & run automated tests for all 4 mandatory adversarial scenarios (Enumeration & Timing Parity, 100-Request Rate Limiter Stress Test, 256-bit Token/Argon2id/Global Session Revocation Verification, Server-Side Price Tampering Test, plus Zero-N+1 & WebP conversion assertions)
  - Deploy cleanly to `191.218.161.215`, switch live `.env` to `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `HASH_DRIVER=argon2id`, install `thiqa` user `crontab` for Laravel Scheduler + `flock`-guarded Redis Queue Worker, run live verification, and deliver the final Pass/Fail Pre-Launch Audit Table (including External API Monthly Spending Limits note).

---

## 4. Open Confirmations Before Phase 1
1. **Provider Password Reset UX Change:** Upgrading Provider Forgot Password from a **6-digit numeric OTP** to a **256-bit CSPRNG secure reset link** (`/provider/reset-password/{token}`, 15-min TTL) directly enforces Section 2.2 ("NEVER use guessable 6-digit codes"). Confirm this change is approved.
2. **MySQL Least-Privilege Note:** Since `thiqa.me` uses private localhost MySQL (not Supabase/Postgres), Section 1.2 (RLS) is satisfied via MySQL least-privilege DB user verification + strict Laravel Eloquent tenant ownership policies (`service_provider_id` & guard isolation) + automated cross-tenant IDOR tests. Confirm this mapping is approved.
3. **Production Queue Worker Strategy:** On `thiqa.me` (non-root SSH user `thiqa`), we will run the Redis Queue Worker cleanly via `crontab` + `flock` watchdog alongside `* * * * * php artisan schedule:run` (and optionally provide a `supervisor` unit snippet if you later want root-managed supervision). Confirm approval to proceed to **Phase 1**.
