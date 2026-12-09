# Thiqa Mobile Application — Installation, Build & Store Deployment Guide

This guide covers every step required to deploy the additive Laravel Mobile API v1 to `https://thiqa.me`, run the mobile app locally, compile signed Android (APK / AAB) and iOS (IPA) binaries via **Expo Application Services (EAS)** or local native toolchains, and publish to **Google Play Console** and **Apple App Store Connect**.

> **Zero Fabricated Credentials Policy:** No Android keystores (`.jks`), Google Play service keys, Apple `.p12` certificates, or provisioning profiles were fabricated. EAS Build automatically manages or imports your official signing credentials using your own Google Play & Apple Developer accounts.

---

## Part 1 — Deploying the Additive Laravel Mobile API v1 to Production

> **Database Safety Guarantee:** The 2 new migrations ONLY create `mobile_api_tokens` and `mobile_device_tokens`. They NEVER touch, drop, rename, or alter any existing table or record.

### 1.1 Pre-Deployment Backup (Mandatory Best Practice)
```bash
# On the production server (never skip backups before any migration):
mysqldump -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" > "thiqa_backup_$(date +%F_%H%M).sql"
```

### 1.2 Upload / Deploy New Backend Files
Deploy the following additive files + updated `bootstrap/app.php` to your Laravel server:
- `bootstrap/app.php`
- `routes/api.php`
- `database/migrations/2026_12_07_010000_create_mobile_api_tokens_table.php`
- `database/migrations/2026_12_07_020000_create_mobile_device_tokens_table.php`
- `app/Models/MobileApiToken.php`
- `app/Models/MobileDeviceToken.php`
- `app/Services/MobilePushNotificationService.php`
- `app/Support/MobileApiPresenter.php`
- `app/Http/Middleware/AuthenticateMobileToken.php`
- `app/Http/Middleware/EnsureMobileProviderCanOperate.php`
- `app/Http/Middleware/EnsureMobileProviderServicedSuites.php`
- `app/Http/Controllers/Api/V1/*.php` (8 controllers)

### 1.3 Run Additive Migrations & Refresh Caches
```bash
# Run ONLY pending additive migrations (NEVER run migrate:fresh or db:wipe!)
php artisan migrate --force

# Verify the 76 mobile API routes are live
php artisan route:list --path=api/v1

# Optimize caches
php artisan config:cache
php artisan route:cache
```

### 1.4 Verify API Health
```bash
curl -sS https://thiqa.me/api/v1/public/config | head -c 400
```
Expected response: HTTP `200 OK` returning JSON with Thiqa brand metadata, service types, and subscription settings.

### 1.5 Optional Push Notification Token Security
In server `.env` (optional — Expo Push API works out-of-the-box, or with enhanced security):
```env
EXPO_PUSH_ACCESS_TOKEN=your_expo_access_token_from_expo_dev
```
Add inside `config/services.php` if you enable Expo push access tokens:
```php
'expo' => [
    'access_token' => env('EXPO_PUSH_ACCESS_TOKEN'),
],
```

### 1.6 Deep Linking / Universal Links & Android App Links (Server `.well-known`)
To make `https://thiqa.me/p-pay/*`, `/card/*`, `/verify`, `/p-sign/*`, `/sign/*`, and `/provider/reset-password/*` open directly inside the Thiqa app:

1. **iOS Universal Links** — place at `public/.well-known/apple-app-site-association` (served with `Content-Type: application/json`, no `.json` extension):
```json
{
  "applinks": {
    "details": [
      {
        "appIDs": ["<YOUR_APPLE_TEAM_ID>.me.thiqa.app"],
        "components": [
          { "/": "/p-pay/*" },
          { "/": "/card/*" },
          { "/": "/verify" },
          { "/": "/verify/*" },
          { "/": "/p-sign/*" },
          { "/": "/sign/*" },
          { "/": "/provider/reset-password/*" }
        ]
      }
    ]
  }
}
```
2. **Android App Links** — place at `public/.well-known/assetlinks.json`:
```json
[
  {
    "relation": ["delegate_permission/common.handle_all_urls"],
    "target": {
      "namespace": "android_app",
      "package_name": "me.thiqa.app",
      "sha256_cert_fingerprints": [
        "<YOUR_GOOGLE_PLAY_APP_SIGNING_SHA256_FINGERPRINT>"
      ]
    }
  }
]
```
*(Retrieve the SHA-256 fingerprint from Google Play Console -> Setup -> App Signing after your first upload, or via `eas credentials`.)*

---

## Part 2 — Local Mobile Development Setup

### Prerequisites
- Node.js `>= 20` (tested on Node `24.15.0`)
- npm `>= 10`
- Expo account (free at `https://expo.dev`) for EAS Cloud Builds

### Installation
```bash
cd mobile
cp .env.example .env
npm install --legacy-peer-deps
```

### Verification Commands
```bash
# Strict TypeScript verification
npm run typecheck

# Unit & static secret-leak tests
npm test

# Export Android & iOS production Hermes JS bundles locally
npm run export:native

# Launch development server (scan QR with Expo Go or Development Build)
npm start
```

---

## Part 3 — Building Android (APK & AAB) and iOS (IPA) Binaries

### Why EAS Cloud Build Is Recommended
This workstation is Windows without JDK 17 / Android SDK or macOS / Xcode. **Expo EAS Build** compiles signed production **Android APK**, **Google Play AAB**, and **Apple App Store IPA** directly on Expo's Linux & macOS cloud build servers — **no Mac hardware required** to build and submit iOS!

### 3.1 One-Time EAS Project Linking
```bash
npm install -g eas-cli
eas login
cd mobile
eas init
```
Copy the generated `projectId` into `mobile/.env` as `EXPO_PUBLIC_EAS_PROJECT_ID=<your-project-id>` (or into `app.config.ts`).

### 3.2 Build Android Testing APK (Direct Install on Any Android Phone)
```bash
cd mobile
npm run build:android:apk
# Equivalent: eas build --platform android --profile preview-apk
```
- EAS prompts once to generate a secure **Android Keystore** (stored encrypted in EAS; back it up via `eas credentials`).
- When complete, EAS gives you a direct `.apk` download URL and QR code for instant QA installation.

### 3.3 Build Android Production AAB (For Google Play Store)
```bash
cd mobile
npm run build:android:aab
# Equivalent: eas build --platform android --profile production
```
- Produces a signed `.aab` (`package: me.thiqa.app`, `versionCode: 1`, `EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT=false`).

### 3.4 Optional: Local Native Android Build (If JDK 17 + Android SDK Are Installed)
The native Gradle project is already generated in `mobile/android/`:
```bash
cd mobile/android
# Configure release signing in android/gradle.properties + android/app/build.gradle first
./gradlew assembleRelease   # Outputs APK in android/app/build/outputs/apk/release/
./gradlew bundleRelease     # Outputs AAB in android/app/build/outputs/bundle/release/
```

### 3.5 Build iOS Production IPA (For TestFlight & Apple App Store)
Requires an active **Apple Developer Program** membership (\$99/year).
```bash
cd mobile
npm run build:ios
# Equivalent: eas build --platform ios --profile production
```
- EAS prompts you to log into your Apple ID (`App Store Connect` / `Apple Developer`) and automatically creates & securely manages:
  - Bundle ID `me.thiqa.app` (with Push Notifications & Associated Domains enabled)
  - Distribution Certificate (`.p12`)
  - App Store Provisioning Profile
  - APNs Push Key (`.p8`) — automatically configured for Expo Push Notifications!
- On macOS with Xcode installed, you can alternatively run `npx expo prebuild --platform ios` and open `mobile/ios/Thiqa.xcworkspace` in Xcode -> Product -> Archive.

---

## Part 4 — Google Play Store Submission Checklist

1. **Create App in Google Play Console:**
   - App Name: `ثقة | Thiqa`
   - Default Language: `العربية (ar)`
   - Package Name: `me.thiqa.app`
2. **Firebase Cloud Messaging (FCM v1) for Android Push Notifications:**
   - Create a Firebase project -> add Android app `me.thiqa.app` -> download `google-services.json` -> upload FCM Server Service Account Key to EAS (`eas credentials` -> Android -> Push Notifications).
3. **Play Console Declarations:**
   - **Data Safety Form:** Declare Name, Email, Phone, National ID / KYC documents (collected for account verification & contract generation), Financial info (handled via Telr/Tamara), encrypted in transit (HTTPS) & at rest.
   - **Privacy Policy URL:** `https://thiqa.me/privacy`
   - **Account Deletion / Support Contact:** Provide Thiqa official support email/WhatsApp URL (`https://thiqa.me/terms`).
   - **App Access (Reviewers):** Provide a pre-approved demo Service Provider test account (email + password) in Play Console -> App Content -> App Access so Google reviewers can test invoice creation, wallet, and appointments.
4. **Upload AAB & Rollout:**
   - Upload via `eas submit --platform android --profile production` (or drag `.aab` into **Internal Testing** -> **Closed Testing** -> **Production**).
   - Provide Arabic & English screenshots (phone 16:9 / 9:16), feature graphic (`1024x500`), and `512x512` icon (derived from `mobile/assets/icon.png`).

---

## Part 5 — Apple App Store & TestFlight Submission Checklist

1. **App Store Connect Setup:**
   - Create New App -> Bundle ID `me.thiqa.app`, SKU `thiqa-mobile-001`, Primary Language `Arabic`.
2. **Submit Build to TestFlight:**
   ```bash
   cd mobile
   eas submit --platform ios --profile production
   ```
   - Test thoroughly via Apple TestFlight on real iPhones (see `docs/TESTING_REPORT.md` Section 4).
3. **App Review Notes (CRITICAL for Fast Approval):**
   - Provide a **demo Provider account** (email + password) already KYC-approved with an active subscription so Apple reviewers can test every screen.
   - Include this compliance note in **App Review Information -> Notes**:
     > *"Thiqa is a B2B invoicing, electronic contracting, and booking management platform for verified real-world service providers (serviced suites, event coordination, photography). Customer payments processed via Telr/Tamara/Apple Pay are strictly for physical/real-world services consumed outside the app (Guideline 3.1.3(e)). Provider account subscriptions are managed outside the app with no external checkout links inside the iOS build (Guideline 3.1.1 / 3.1.3(a) Reader/B2B companion compliance)."*
   - Export Compliance: `ITSAppUsesNonExemptEncryption` is already set to `false` in `app.config.ts` (uses standard OS HTTPS/TLS only).
   - Privacy Policy URL: `https://thiqa.me/privacy`
4. **Submit for App Review** and release to Saudi Arabia / GCC / Global storefronts.
