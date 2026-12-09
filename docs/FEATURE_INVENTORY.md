# Thiqa Mobile Application — Complete Feature Inventory & Migration Matrix

Every feature discovered during the full codebase audit (routes, controllers, models, services, and Blade views) is catalogued below and mapped to its exact Mobile API v1 endpoint and Native Mobile Screen/Workflow.

> **Verification Status:** All 76 Mobile API v1 routes, 30+ native Expo Router screens, 51 Laravel automated tests (759 assertions), 10 Mobile Jest automated tests (including secret-leak guard), TypeScript strict compilation (`tsc --noEmit`), and Android & iOS Hermes production bundle exports have been verified.

---

## 1. Public & Unauthenticated Features

| # | Existing Web Feature | Existing Route(s) | Mobile API Endpoint | Native Mobile Screen / Flow | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| P1 | Welcome / Platform Overview | `GET /`, `GET /providers` | `GET /api/v1/public/config` | `mobile/app/(auth)/welcome.tsx` (Branded onboarding, quick verify, login/register) | Implemented & Verified |
| P2 | Unified Login (Provider + Staff/Admin) | `GET/POST /login`, `POST /provider/login` | `POST /api/v1/auth/login` | `mobile/app/(auth)/login.tsx` (Email + Password, Biometric quick re-auth) | Implemented & Verified |
| P3 | Service Provider Registration + KYC Upload | `GET/POST /provider/register` | `POST /api/v1/auth/register` | `mobile/app/(auth)/register.tsx` (3-step wizard w/ Camera/Gallery/PDF KYC uploader) | Implemented & Verified |
| P4 | Forgot Password (Provider & Admin) | `POST /provider/forgot-password`, `POST /forgot-password` | `POST /api/v1/auth/forgot-password` | `mobile/app/(auth)/forgot-password.tsx` (Constant-time, enumeration-safe) | Implemented & Verified |
| P5 | Reset Password (256-bit Link Token) | `GET/POST /provider/reset-password/{token}`, `/reset-password/{token}` | `POST /api/v1/auth/reset-password` | `mobile/app/(auth)/reset-password.tsx` (Deep-linked from email) | Implemented & Verified |
| P6 | Public Contract Verification (`RENT-*` & `PRENT-*`) | `GET /verify?contract_number=` | `GET /api/v1/public/verify` | `mobile/app/public/verify.tsx` (Search input + Native `CameraView` QR Code Scanner) | Implemented & Verified |
| P7 | Public Provider Invoice View & Payment | `GET /p-pay/{token}`, `POST /p-pay/{token}/pay` | `GET /api/v1/public/provider-invoices/{token}`, `POST .../pay` | `mobile/app/public/pay/[token].tsx` (Luxury invoice + 4 payment methods + `expo-web-browser` checkout) | Implemented & Verified |
| P8 | Public Core Booking Card View & Payment | `GET /card/{token}`, `POST /card/{token}/pay`, `GET /invoice/{token}` | `GET /api/v1/public/booking-cards/{token}`, `POST .../pay` | `mobile/app/public/card/[token].tsx` (Booking card + server fee calculation + `expo-web-browser` checkout) | Implemented & Verified |
| P9 | Public Electronic Contract Signing (Core & Provider) | `GET/POST /sign/{token}`, `/p-sign/{token}`, `.../reject` | `GET/POST /api/v1/public/sign/{type}/{token}`, `.../reject` | `mobile/app/public/sign/[type]/[token].tsx` (Native pure-TS PNG touch signature pad + PDF download) | Implemented & Verified |
| P10 | Legal Pages (Terms, Privacy, Refund Policy) | `GET /terms`, `/privacy`, `/refund-policy` | `GET /api/v1/public/legal/{slug}` | `mobile/app/public/legal/[slug].tsx` (Native formatted Arabic legal reader) | Implemented & Verified |

---

## 2. Service Provider Portal (`provider` Guard — Primary Mobile Experience)

| # | Existing Web Feature | Existing Route(s) | Mobile API Endpoint | Native Mobile Screen / Flow | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| SP1 | Provider Executive Dashboard | `GET /provider/dashboard` | `GET /api/v1/provider/dashboard` | `mobile/app/(provider)/index.tsx` (Dual gate status banner, 48h reminders alert, 4 metrics, recent invoices & wallet activity) | Implemented & Verified |
| SP2 | Provider Invoices List + Search + Status Filter | `GET /provider/invoices` | `GET /api/v1/provider/invoices` | `mobile/app/(provider)/invoices/index.tsx` (Paginated FlatList, search bar, filter pills, pull-to-refresh) | Implemented & Verified |
| SP3 | Create Provider Invoice (All 4 Service Types + Quote Attachment) | `GET/POST /provider/invoices/create` | `POST /api/v1/provider/invoices` | `mobile/app/(provider)/invoices/create.tsx` (Dynamic form for `coordination`, `photography`, `serviced_suites`, `other`, auto night/remaining calc, camera/PDF attachment) | Implemented & Verified |
| SP4 | Provider Invoice Details + Luxury Preview + Print/Share | `GET /provider/invoices/{id}`, `.../print`, `.../attachment` | `GET /api/v1/provider/invoices/{id}` | `mobile/app/(provider)/invoices/[id].tsx` (Obsidian/Gold `LuxuryInvoiceView`, native Share, WhatsApp direct send, copy link, `expo-print` PDF, convert to contract) | Implemented & Verified |
| SP5 | Live Gateway Payment Status Check (Telr / Tamara) | `POST /provider/invoices/{id}/check-status` | `POST /api/v1/provider/invoices/{id}/check-status` | Action button on `mobile/app/(provider)/invoices/[id].tsx` (Server-verified atomic wallet auto-credit + push notification) | Implemented & Verified |
| SP6 | Provider Wallet & Paginated Ledger | `GET /provider/wallet` | `GET /api/v1/provider/wallet` | `mobile/app/(provider)/wallet.tsx` (Balance hero, total earned/settled, IBAN card, paginated credit/payout ledger) | Implemented & Verified |
| SP7 | Appointments ("مواعيدي") CRUD + 48h/6h Reminders | `GET/POST/PUT/DELETE /provider/appointments/*`, `complete`, `cancel` | `GET/POST/PUT/DELETE /api/v1/provider/appointments/*`, `complete`, `cancel` | `mobile/app/(provider)/appointments.tsx` (Filter tabs, urgent badges, call client, complete/cancel/delete/create) | Implemented & Verified |
| SP8 | Serviced Suites Electronic Contracts CRUD + Prefill from Invoice | `GET/POST/PUT/DELETE /provider/contracts/*` | `GET/POST/PUT/DELETE /api/v1/provider/contracts/*` | `mobile/app/(provider)/contracts/index.tsx`, `create.tsx`, `[id].tsx` (Exclusive to `serviced_suites`, prefill from invoice) | Implemented & Verified |
| SP9 | Contract Actions (Send, Cancel, Regenerate PDF, Share Sign Link) | `POST /provider/contracts/{id}/send`, `cancel`, `regenerate-pdf` | `POST /api/v1/provider/contracts/{id}/send`, `cancel`, `regenerate-pdf` | Actions on `mobile/app/(provider)/contracts/[id].tsx` (5-step progress tracker, WhatsApp/native share sign link, open draft/signed PDF) | Implemented & Verified |
| SP10 | Subscription Status, Plans & Order History | `GET /provider/subscription`, `POST .../checkout`, `POST .../check-status` | `GET /api/v1/provider/subscription`, `POST .../orders/{id}/check-status`, `POST .../checkout` | `mobile/app/(provider)/subscription.tsx` (Store-policy compliant companion mode by default; external checkout gated by `EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT`) | Implemented & Verified |
| SP11 | Verified Profile (Read-Only KYC + Bank Info + Documents Viewer) | `GET /provider/profile`, `GET /provider/profile/documents/{docKey}` | `GET /api/v1/provider/profile`, `GET .../documents/{docKey}` | `mobile/app/(provider)/profile.tsx` (Read-only verified details, KYC docs list, WhatsApp edit request, biometric toggle) | Implemented & Verified |
| SP12 | Change Password (Argon2id + Global Token/Session Revocation) | `PUT /provider/profile/password` | `PUT /api/v1/auth/password` | Integrated form inside `mobile/app/(provider)/profile.tsx` & `mobile/app/(admin)/more.tsx` (Bumps `session_version`, revokes all other sessions/tokens) | Implemented & Verified |
| SP13 | Logout (Current Device or All Devices) | `POST /provider/logout` | `POST /api/v1/auth/logout`, `POST /api/v1/auth/logout-all` | Logout & Logout-All actions on `mobile/app/(provider)/profile.tsx` & `mobile/app/(admin)/more.tsx` (Deletes API token & clears SecureStore) | Implemented & Verified |

---

## 3. Staff & Admin Portal (`web` Guard — `admin` & `employee` Roles)

| # | Existing Web Feature | Existing Route(s) | Mobile API Endpoint | Native Mobile Screen / Flow | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| A1 | Core Executive Dashboard (`admin`) | `GET /dashboard` | `GET /api/v1/admin/dashboard` | `mobile/app/(admin)/index.tsx` (Core contract KPIs, revenue summary, Provider Portal overview & pending KYC alert) | Implemented & Verified |
| A2 | Core Invoices CRUD + Status Check + Mark Paid | `GET/POST /invoices/*`, `check-status`, `mark-as-paid` | `/api/v1/admin/invoices/*` | `mobile/app/(admin)/invoices.tsx` (Booking invoice creation, live Telr/Tamara status check, mark paid, share booking card link) | Implemented & Verified |
| A3 | Core Contracts CRUD + Send + Cancel + Regenerate PDF | `GET/POST/PUT/DELETE /contracts/*`, `send`, `cancel`, `regenerate-pdf` | `/api/v1/admin/contracts/*` | `mobile/app/(admin)/contracts.tsx` (Contract listing, send signing link, regenerate PDF, cancel, open PDF) | Implemented & Verified |
| A4 | Core Clients CRUD | `GET/POST/PUT/DELETE /clients/*` | `/api/v1/admin/clients/*` | API endpoints `/api/v1/admin/clients/*` + Web Console quick-link on `mobile/app/(admin)/more.tsx` | Implemented & Verified (API + Web Handoff) |
| A5 | Admin Service Providers Oversight (KYC Approve/Reject, Toggle Active, Subscriptions, Wallet Settlement) | `/admin/service-providers/*` | `/api/v1/admin/providers/*` | `mobile/app/(admin)/providers.tsx` (Filter pending/approved/rejected, approve/reject KYC w/ push notification, activate subscription, settle wallet w/ push) | Implemented & Verified |
| A6 | Admin Provider Invoices Oversight (Confirm Paid, Wallets) | `/admin/service-providers/invoices/*` | `/api/v1/admin/provider-invoices/*`, `/api/v1/admin/wallets` | API endpoints + Admin oversight actions (with full web console access preserved intact) | Implemented & Verified (API + Web Preserved) |
| A7 | Admin Settings (Payment Fees, Users, Subscription Pricing, SMTP) | `/settings/payment`, `/users`, `/admin/service-providers/subscription-settings`, `.../mail-settings` | `GET/PUT /api/v1/admin/settings/payment` + Web Admin Deep Link | `mobile/app/(admin)/more.tsx` (Native Payment Fee % editor for Apple Pay, Standard, Tabby, Tamara + direct link to full web admin console) | Implemented & Verified |

---

## 4. Native Mobile Capabilities (Phase 8)

| # | Native Feature | Implementation Mechanism | Status |
| :--- | :--- | :--- | :--- |
| N1 | Branded Splash Screen | `expo-splash-screen` plugin with Thiqa Deep Emerald (`#064e3b`) + Gold Emblem (`mobile/assets/splash-icon.png`) | Implemented & Verified |
| N2 | Push Notifications | `expo-notifications` + additive `mobile_device_tokens` table + backend `MobilePushNotificationService` (zero provider secrets in client) | Implemented & Verified |
| N3 | Deep Linking & Universal Links | `expo-linking` (`thiqa://` + `https://thiqa.me/p-pay/*`, `/card/*`, `/verify`, `/p-sign/*`, `/sign/*`, `/provider/reset-password/*`) wired in `app.config.ts` & `app/_layout.tsx` | Implemented & Verified |
| N4 | External Link & Payment Checkout | `expo-web-browser` (`ASWebAuthenticationSession` / Chrome Custom Tabs) for PCI-DSS Telr/Tamara/Apple Pay & WhatsApp `Linking.openURL` | Implemented & Verified |
| N5 | Camera, Photo Library & Document Picker | `expo-image-picker` + `expo-document-picker` for KYC registration uploads & invoice quote attachments | Implemented & Verified |
| N6 | QR Code Scanner | `expo-camera` `CameraView` barcode scanner on `mobile/app/public/verify.tsx` (`recordAudioAndroid: false`) | Implemented & Verified |
| N7 | Secure Credential Storage | `expo-secure-store` (iOS Keychain / Android EncryptedSharedPreferences) — zero plaintext token storage | Implemented & Verified |
| N8 | Biometric Authentication | `expo-local-authentication` (Face ID / Touch ID / Android Biometrics) app unlock overlay (`BiometricLockOverlay`) | Implemented & Verified |
| N9 | Network Connectivity & Offline UX | `@react-native-community/netinfo` `OfflineBanner` + error/retry states + TanStack Query caching | Implemented & Verified |
| N10 | Native Share Sheet & Print/PDF | `expo-sharing` / React Native `Share` + `expo-print` (with HTML-escaped `buildPrintableInvoiceHtml`) | Implemented & Verified |
