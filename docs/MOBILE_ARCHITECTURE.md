# Thiqa Mobile Application — Architecture & Technology Decision (`MOBILE_ARCHITECTURE.md`)

---

## 1. Mobile Technology Selection (Phase 3)

### Candidate Evaluation Matrix

| Criterion | React Native + Expo (TypeScript) | Flutter (Dart) | Separate Native (Kotlin + Swift) |
| :--- | :--- | :--- | :--- |
| **Android & iOS Shared Codebase** | Single TS codebase (~98% shared) | Single Dart codebase | 2 separate codebases (2x cost & drift) |
| **Genuine Native Experience** | Real native views, native navigation stacks, native haptics/biometrics/Keychain | Custom Skia/Impeller rendering | Native |
| **Arabic RTL & Cairo Typography** | Built-in `I18nManager.forceRTL(true)` + `@expo-google-fonts/cairo` | Built-in `Directionality.rtl` | Native per platform |
| **PCI-Compliant Payment Checkout (Telr / Tamara / Apple Pay)** | `expo-web-browser` (`ASWebAuthenticationSession` / Chrome Custom Tabs) supports native Apple Pay & 3DS2 seamlessly | `flutter_custom_tabs` | Native |
| **Push Notifications & Deep Links** | First-class `expo-notifications` & Expo Router Universal Links / App Links | Firebase Messaging + GoRouter | Manual per platform |
| **Build & CI Readiness on Current Environment** | **Node.js v24 + npm v11 installed locally; EAS Build builds both Android AAB/APK & iOS IPA without macOS** | Flutter/Dart SDK NOT installed locally | Neither Android Studio nor macOS/Xcode available |
| **Maintainability with Existing Team** | Matches existing modern JS/CSS/Laravel ecosystem | Separate Dart language ecosystem | Requires 2 specialist native teams |

### Decision: **React Native with Expo (SDK 54, TypeScript Strict Mode, Expo Router)**
- **Not a WebView wrapper**: Every screen (Dashboards, Invoice Creation Wizard for all 4 service types, Luxury Obsidian/Gold Invoice Renderer, Wallet Ledger, Appointments Organizer, Serviced Suites Contracts & 5-Step Progress Tracker, Public Contract Verification + QR Scanner, Native Touch Signature Pad, Staff/Admin Console) is rendered with **genuine native React Native components**.
- **In-app secure system browser (`expo-web-browser`)** is used exclusively at the final PCI-DSS payment gateway checkout step (Telr/Apple Pay/Mada/Tabby & Tamara), which preserves 100% of existing server-side payment security, 3DS2 authentication, and native Apple Pay sheet support while returning automatically to the app via deep link callback!

---

## 2. Store Payment Policy Compliance Analysis (Phase 7 — Mandatory)

Evaluating **Apple App Store Review Guidelines (3.1.1 & 3.1.3)** and **Google Play Payments Policy** reveals TWO completely distinct payment categories inside Thiqa:

### Category A: Customer Payments for Real-World Services (`Invoice` & `ProviderInvoice`)
- **What is being purchased:** Hotel apartments / serviced suites stays, event & wedding coordination, photography sessions, physical real-world services.
- **Policy Rule:**
  - **Apple Guideline 3.1.3(e) — Goods and Services Outside of the App:** Explicitly states apps allowing users to purchase physical goods or services consumed outside of the app **must use payment methods other than In-App Purchase** (such as Apple Pay, credit/debit cards, BNPL).
  - **Google Play Payments Policy:** Explicitly exempts physical goods and offline/real-world services.
- **Verdict:** **100% COMPLIANT** to process via existing **Telr (Apple Pay / Mada / Visa / Mastercard / Tabby)** and **Tamara (Pay in 4)** gateways!

### Category B: Service Provider Monthly Platform Subscriptions (`ProviderSubscriptionOrder`)
- **What is being purchased:** Monthly / quarterly / annual SaaS subscription (`199 SAR/mo`, `549 SAR/3mo`, etc.) that unlocks digital features inside the app (creating new invoices and contracts).
- **Policy Risk:**
  - **Apple Guideline 3.1.1 (In-App Purchase):** Prohibits unlocking digital app functionality via third-party payment gateways or direct "Subscribe here on web" checkout buttons inside the iOS app unless using Apple IAP (or qualifying under Reader / Enterprise / regional storefront rules).
  - **Google Play Payments Policy:** Requires Google Play Billing for digital subscriptions unlocking in-app features (unless operating strictly as a companion app to an existing B2B web account without in-app checkout links).
- **Store-Compliant Mobile Implementation Adopted:**
  1. **Default App Store / Google Play Mode (`EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT=false`)**:
     - Follows the **Multiplatform B2B Companion Pattern (Apple Guideline 3.1.3(b) / 3.1.3(f))**: The Subscription screen cleanly displays the provider's current KYC approval status, active subscription status & remaining days, available plan details/benefits, past subscription orders, and a live **"تحديث حالة الدفع / Sync Status"** button (`POST /api/v1/provider/subscription/orders/{id}/check-status`).
     - Does **not** render direct third-party Telr/Tamara checkout buttons or external payment-steering links inside Store builds, eliminating the #1 cause of Apple 3.1.1 / Google Play rejection while preserving 100% of Thiqa's zero-commission subscription revenue via the existing web portal (`https://thiqa.me/provider/subscription`)!
  2. **Enterprise / Sideloaded APK / Future IAP Extensibility**:
     - The Laravel API (`POST /api/v1/provider/subscription/checkout`) is fully built and tested server-side.
     - Setting `EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT=true` (for direct enterprise Android APK distribution) enables direct Telr/Tamara subscription checkout right inside the app, and an IAP verification adapter can be plugged into the same `ProviderSubscriptionService::activate()` method if Thiqa later elects to offer Apple IAP / Google Play Billing.

---

## 3. High-Level System Architecture

```mermaid
flowchart LR
    subgraph Mobile["Thiqa Mobile App (React Native + Expo, iOS & Android)"]
        UI["Native RTL Screens (Cairo, Deep Emerald & Luxury Gold)"]
        Store["SecureStore (Bearer Token) + Biometric Gate"]
        Query["TanStack Query Cache + NetInfo Offline Guard"]
        Native["Camera/QR · Document Picker · Signature Pad · Share · Push"]
        Browser["expo-web-browser (ASWebAuth / Chrome Custom Tabs)"]
    end

    subgraph Backend["Existing Laravel 12 Backend (https://thiqa.me)"]
        API["NEW: /api/v1/* (Hashed Token Auth + session_version Guard)"]
        Web["UNCHANGED: Web Routes, Blade Admin Dashboard & Public Pages"]
        Services["REUSED: TelrService, TamaraService, ProviderPaymentService,\nProviderWalletService, ProviderContractService,\nProviderDocumentService, SecurePasswordResetService"]
        Push["NEW: MobilePushNotificationService (Expo Push API)"]
    end

    subgraph Infra["Protected Infrastructure"]
        DB[("MySQL (18 Existing Tables Untouched +\n2 Additive Tables: mobile_api_tokens, mobile_device_tokens)")]
        Redis[("Redis Cache, Rate Limiters & Queues")]
        Gateways["Telr (Apple Pay, Mada, Visa, Tabby) & Tamara APIs"]
    end

    UI --> Query --> API
    Store --> API
    API --> Services --> DB
    API --> Redis
    Web --> Services
    Browser --> Gateways
    Gateways -- "Verified Callbacks & HS256 Webhooks" --> Web
    Services --> Push --> Native
```

---

## 4. Mobile App Directory & Navigation Structure (`mobile/`)

```text
mobile/
├── app.config.ts               # Dynamic Expo config (Bundle ID, Package, Deep Links, Icons, Splash, RTL)
├── eas.json                    # EAS Build profiles (development, preview-apk, production-aab, production-ios)
├── package.json
├── tsconfig.json               # Strict TypeScript
├── assets/                     # Thiqa icons, adaptive icon, splash logo (sourced from public/images/)
├── src/
│   ├── theme/                  # Thiqa brand tokens (Deep Emerald #064e3b, Obsidian #141311, Gold #c8a464, Cairo font)
│   ├── types/                  # Strict TypeScript contracts for every API resource
│   ├── api/                    # Axios client w/ Bearer interceptor, 401 session-expired handler, typed endpoints
│   ├── context/                # AuthContext (SecureStore + Biometric lock + Push registration + guard routing)
│   ├── components/             # Reusable native UI (ScreenHeader, LuxuryInvoiceCard, SkeletonLoader, EmptyState,
│   │                           # StatusBadge, OfflineBanner, SignatureCanvas, MetricTile, ActionButton)
│   └── utils/                  # Currency formatting (SAR), Arabic date/time helpers, WhatsApp link builder, share helpers
└── app/                        # Expo Router file-based native navigation
    ├── _layout.tsx             # Root providers (SafeArea, QueryClient, Cairo fonts, RTL init, Deep Links, Biometric lock)
    ├── index.tsx               # Auth/Role smart router -> (auth)/welcome | (provider) | (admin)
    ├── (auth)/
    │   ├── welcome.tsx         # Branded landing w/ Login, Provider Signup & Quick Contract Verify
    │   ├── login.tsx           # Unified Email + Password login (Provider + Admin/Staff) + Biometric quick login
    │   ├── register.tsx        # Multi-step Provider registration + KYC camera/gallery/PDF upload
    │   ├── forgot-password.tsx # Enumeration-safe password reset request
    │   └── reset-password.tsx  # Deep-linked 256-bit token password reset
    ├── (provider)/             # Bottom Tabs: الرئيسية · فواتيري · (+) جديدة · المحفظة · المزيد
    │   ├── _layout.tsx         # Native RTL Bottom Tab Bar with elevated center "+" FAB
    │   ├── index.tsx           # Provider Dashboard (Dual Gate banner, 48h reminders modal/strip, KPIs, recent items)
    │   ├── invoices/           # List + Search/Filter, Create (4 service templates + attachment), Detail (Luxury view/Share/Check Status)
    │   ├── wallet.tsx          # Wallet balance hero, earned/settled cards, IBAN, paginated transaction ledger
    │   ├── appointments/       # Full CRUD + 48h/6h urgent badges + complete/cancel/call customer
    │   ├── contracts/          # Serviced Suites exclusive: List, Create (with invoice prefill), Detail (5-step progress, PDF, share)
    │   ├── subscription.tsx    # Store-compliant subscription status, plans overview, orders log, sync status
    │   └── profile.tsx         # Read-only KYC dossier, bank info, document previewer, biometric toggle, change password, logout
    ├── (admin)/                # Staff & Admin Native Workspace (Bottom Tabs: لوحة التحكم · الفواتير · العقود · المزودون · المزيد)
    │   ├── _layout.tsx
    │   ├── index.tsx           # Core Executive Dashboard + Pending KYC badge + Provider Portal overview
    │   ├── invoices/           # Core Invoices list, create booking invoice, detail (Telr/Tamara check/retry/mark paid)
    │   ├── contracts/          # Core Contracts list, create, detail (send/cancel/regenerate PDF/share sign link)
    │   ├── clients.tsx         # Core Clients CRUD (Lessors & Lessees)
    │   ├── providers/          # Provider list, dossier (KYC approve/reject, activate/suspend sub, settle wallet), provider invoices
    │   └── more.tsx            # Payment fee settings editor, Profile/Password, Web Admin link, Logout
    └── public/                 # Deep-linkable Public Flows (No login required)
        ├── verify.tsx          # Contract verification (RENT-* & PRENT-*) + Native QR Scanner
        ├── pay/[token].tsx     # Public Provider Invoice luxury payment screen (Telr/Apple Pay/Mada/Tabby/Tamara)
        ├── card/[token].tsx    # Public Core Booking Card payment screen
        ├── sign/[type]/[token].tsx # Native two-party touch signature pad + PDF download
        └── legal/[slug].tsx    # Terms, Privacy Policy & Refund Policy
```

---

## 5. Security Architecture (Mobile + API)

1. **Zero Hardcoded Secrets**: Only `EXPO_PUBLIC_API_BASE_URL` (e.g., `https://thiqa.me`) is in the client. Zero Telr keys, Tamara tokens, DB credentials, or push server keys exist anywhere in `mobile/`.
2. **Hardware-Backed Token Storage**: Bearer token stored solely in `expo-secure-store` (iOS Keychain / Android Keystore) — never `AsyncStorage`.
3. **Global Session Revocation Parity**: Every API request validates `token.session_version_snapshot === account.session_version` AND `account.is_active === true`. Changing or resetting a password instantly terminates all mobile tokens and web sessions.
4. **Biometric App Lock**: Optional Face ID / Touch ID / Fingerprint lock on app resume via `expo-local-authentication`.
5. **Server-Side Financial Authority**: All invoice totals, gateway fees, subscription prices, payment statuses, and wallet credits are computed and verified 100% server-side. The mobile app never sends or trusts client-side payment status.
6. **Rate Limiting & WAF**: All `/api/v1/auth/*` endpoints reuse the exact distributed Redis rate limiters (`auth-login`, `auth-register`, `auth-forgot-password`, `auth-reset-password`), plus `VerifyPaymentAmount` and `SuspiciousActivityMonitor`.
7. **Deep Link Payment Callback Safety**: When `expo-web-browser` finishes a Telr/Tamara checkout, the app always calls the backend server-to-server verification endpoint (`check-status`) to display the true authoritative status.
