# Thiqa — Phase 2 Database & Backend Protection Policy

## 1. Zero-Impact Guarantee for Existing Production Database

The existing Laravel 12 backend and MySQL production database powering `https://thiqa.me` are **strictly protected**.

### Existing Production Tables (18 Tables — IMMUTABLE)
None of the following tables or any of their columns, indexes, constraints, or records will be deleted, renamed, altered, or truncated:

1. `users`
2. `password_reset_tokens`
3. `sessions`
4. `cache` / `cache_locks`
5. `jobs` / `job_batches` / `failed_jobs`
6. `customers`
7. `contract_templates`
8. `contracts`
9. `contract_signatures`
10. `contract_logs`
11. `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (Spatie Permission)
12. `invoices`
13. `settings`
14. `service_providers`
15. `provider_subscriptions`
16. `provider_subscription_orders`
17. `provider_invoices`
18. `provider_wallet_transactions`
19. `provider_password_otps`
20. `provider_contracts`, `provider_contract_signatures`, `provider_contract_logs`
21. `provider_appointments`
22. `secure_password_reset_tokens`

---

## 2. Hard Non-Negotiable Rules Enforced Throughout Development

- **NEVER** run `php artisan migrate:fresh`, `php artisan migrate:refresh`, `php artisan migrate:reset`, `php artisan db:wipe`, or destructive seeders.
- **NEVER** modify, drop, or rename existing migrations, tables, or columns.
- **NEVER** modify `.env` on the production server or expose database credentials, `APP_KEY`, Telr keys, Tamara tokens, or SMTP passwords in git commits, documentation, API responses, or the mobile app codebase.
- **NEVER** modify existing web routes (`routes/web.php`, `routes/auth.php`, `routes/service-providers.php`) in any breaking way. All mobile endpoints live strictly under `/api/v1/*` (`routes/api.php`).
- **ALL** automated backend tests run strictly against an isolated in-memory SQLite database (`phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).

---

## 3. Proposed Strictly Additive Database Tables (Zero Alteration to Existing Schema)

To support secure native mobile authentication and backend-controlled push notifications **without altering `users` or `service_providers`**, exactly **two new, standalone additive tables** are introduced via idempotent migrations (`if (!Schema::hasTable(...))`):

### Table 1: `mobile_api_tokens`
- **Migration:** `database/migrations/2026_12_07_010000_create_mobile_api_tokens_table.php`
- **Purpose:** Stores cryptographically secure 256-bit Bearer access tokens for both `web` (`User`) and `provider` (`ServiceProvider`) mobile sessions.
- **Why this approach is safer & cleaner than altering existing tables:**
  - Stores ONLY `SHA-256` hash (`token_hash`, `char(64)`, unique) — raw token is returned once on login/registration and never persisted.
  - Captures `session_version_snapshot` (`unsignedInteger`) at token issuance time. On every API request, middleware validates `$token->session_version_snapshot === $account->session_version`. Therefore, **any password change or password reset (web OR mobile) immediately revokes all mobile API tokens across every device automatically — with ZERO edits to `users` or `service_providers`!**
  - Supports automatic token expiration (`expires_at`, 30 days sliding or fixed), device tracking (`device_name`, `platform`), `last_used_at`, and explicit revocation (`revoked_at`).

| Column | Type | Purpose |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key |
| `guard` | `string(20)` | `'provider'` or `'web'` |
| `authenticatable_id` | `unsignedBigInteger` | ID in `service_providers` or `users` |
| `token_hash` | `char(64)` unique | `hash('sha256', $plainTextToken)` |
| `session_version_snapshot` | `unsignedInteger` | Must match account's current `session_version` |
| `device_name` | `string(120)` nullable | Human-readable device label (e.g., `iPhone 16 Pro`) |
| `platform` | `string(20)` nullable | `'ios'` \| `'android'` \| `'web'` |
| `ip_address` | `string(45)` nullable | Issuing IP address |
| `last_used_at` | `timestamp` nullable | Updated lazily on authenticated requests |
| `expires_at` | `timestamp` indexed | Token expiry (default 30 days) |
| `revoked_at` | `timestamp` nullable | Explicit logout / revocation timestamp |
| `created_at`, `updated_at` | `timestamps` | Audit timestamps |

### Table 2: `mobile_device_tokens`
- **Migration:** `database/migrations/2026_12_07_020000_create_mobile_device_tokens_table.php`
- **Purpose:** Stores registered Expo/FCM/APNs push notification tokens for backend-controlled notifications (invoice paid, wallet settled, account approved, contract signed, 48h appointment reminder).
- **Security:** Push delivery runs strictly on the Laravel backend (`MobilePushNotificationService`). Zero push provider credentials or server keys ever touch the mobile client.

| Column | Type | Purpose |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key |
| `guard` | `string(20)` | `'provider'` or `'web'` |
| `authenticatable_id` | `unsignedBigInteger` | Account owner ID |
| `token` | `string(255)` unique | Expo Push Token / FCM / APNs token |
| `platform` | `string(20)` | `'ios'` \| `'android'` |
| `device_name` | `string(120)` nullable | Optional device label |
| `is_active` | `boolean` default `true` | Disabled automatically on logout or `DeviceNotRegistered` receipt |
| `last_seen_at` | `timestamp` nullable | Last heartbeat / registration |
| `created_at`, `updated_at` | `timestamps` | Audit timestamps |

---

## 4. Rollback & Production Deployment Safety

- Both new migrations include clean `down()` methods dropping only the two new tables.
- Running `php artisan migrate` in production creates ONLY `mobile_api_tokens` and `mobile_device_tokens` — zero table locks on existing tables, zero downtime for `https://thiqa.me`.
- All existing web routes, Blade views, middleware, webhooks, and admin panels continue functioning identically.
