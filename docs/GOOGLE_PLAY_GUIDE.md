# دليل متطلبات Google Play Store الكامل وتنفيذها في تطبيق ثقة (Thiqa)

يوضح هذا الدليل كافة المتطلبات التقنية والسياسية الرسمية لمتجر **Google Play (2025/2026)**، وما تم **تنفيذه والتحقق منه فعلياً داخل الكود**، وما يلزم إعداده داخل **Google Play Console** عند النشر.

---

## القسم الأول: متطلبات داخل التطبيق والسيرفر (تم تنفيذها والتحقق منها بالكامل)

| # | متطلب Google Play Store | السياسة / المعيار | التنفيذ الفعلي داخل مشروع ثقة | الحالة |
| :---: | :--- | :--- | :--- | :---: |
| 1 | **إصدار Android المستهدف (`targetSdkVersion`)** | API 35 / Android 16 (API 36) | مشروع Expo SDK 58 مضبوط تلقائياً على `compileSdkVersion = 36` و `targetSdkVersion = 36` (Android 16) مع `minSdkVersion = 24` — متوافق بالكامل مع متطلبات 2025 و 2026 و 2027. | منفّذ ومُختبر |
| 2 | **دعم صفحات الذاكرة `16 KB Page Size` ومعمارية 64-bit** | Android 15+ Native Alignment | تفعيل `expo.useLegacyPackaging=false` ومعمارية `arm64-v8a` في [gradle.properties](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/android/gradle.properties)، مع تفعيل ضغط وتصغير الكود **R8** (`android.enableMinifyInReleaseBuilds=true`) و **Edge-to-Edge** (`edgeToEdgeEnabled=true`). | منفّذ ومُختبر |
| 3 | **حذف الحساب المزدوج (داخل التطبيق + رابط ويب عام)** | User Data / Account Deletion Policy | **1) داخل التطبيق:** زر **"حذف الحساب نهائياً"** في [profile.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(provider)/profile.tsx) عبر `DELETE /api/v1/auth/account`.<br>**2) رابط الويب العام الإلزامي:** صفحة ويب عامة عاملة بدون تسجيل دخول على **`https://thiqa.me/delete-account`** في [PublicAccountDeletionController.php](file:///c:/Users/adelm/OneDrive/Desktop/العقد/app/Http/Controllers/PublicAccountDeletionController.php) و [delete-account.blade.php](file:///c:/Users/adelm/OneDrive/Desktop/العقد/resources/views/public/delete-account.blade.php) تعمل بنفس الخدمة المشتركة [ProviderAccountDeletionService.php](file:///c:/Users/adelm/OneDrive/Desktop/العقد/app/Services/ProviderAccountDeletionService.php). | منفّذ ومُختبر |
| 4 | **إزالة الصلاحيات الحساسة والمرفوضة من الـ Manifest** | Photo & Video Permissions / Restricted Permissions | حظر وإزالة 7 صلاحيات حساسة نهائياً عبر `blockedPermissions` في [app.config.ts](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app.config.ts) والتحقق من `tools:node="remove"` في [AndroidManifest.xml](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/android/app/src/main/AndroidManifest.xml): `READ_EXTERNAL_STORAGE`، `WRITE_EXTERNAL_STORAGE`، `READ_MEDIA_IMAGES`، `READ_MEDIA_VIDEO`، `SYSTEM_ALERT_WINDOW`، `RECORD_AUDIO`، و `com.google.android.gms.permission.AD_ID` (يستخدم التطبيق System Photo Picker بدون صلاحيات تخزين واسعة). | منفّذ ومُختبر |
| 5 | **حماية النسخ الاحتياطي وتأمين التوكنات** | Android Security Best Practices | ضبط `android:allowBackup="false"` في [app.config.ts](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app.config.ts) و [AndroidManifest.xml](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/android/app/src/main/AndroidManifest.xml) مع تخزين التوكنات حصراً داخل **Android Keystore (`expo-secure-store`)**. | منفّذ ومُختبر |
| 6 | **امتثال سياسة المدفوعات والاشتراكات** | Google Play Payments Policy | دفع العملاء للفواتير (أجنحة فندقية، تنسيق، تصوير) عبر **Chrome Custom Tabs (`expo-web-browser`)** إلى Telr/Tamara مسموح صراحةً للخدمات الواقعية خارج التطبيق. وفي نسخة المتجر (`EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT=false`) تعمل شاشة الاشتراك [subscription.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(provider)/subscription.tsx) كـ B2B Companion بدون بيع اشتراكات خارجية. | منفّذ ومُختبر |
| 7 | **تجهيز ملفات الصور الرسمية الإلزامية لمتجر Google Play** | Store Listing Graphic Assets | تم توليد الأيقونة الرسمية **`512×512`** في [play-icon-512x512.png](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/store-assets/google-play/play-icon-512x512.png) والصورة المميزة (Feature Graphic) **`1024×500`** في [feature-graphic-1024x500.png](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/store-assets/google-play/feature-graphic-1024x500.png) بهوية ثقة الذهبية والزمردية. | منفّذ ومُختبر |
| 8 | **صيغة الحزمة الإنتاجية (`AAB`) وحزمة الاختبار (`APK`)** | Android App Bundle Mandate | ملف [eas.json](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/eas.json) جاهز ببروفايل `production` لإنتاج `.aab` موقّع لـ Google Play وبروفايل `preview-apk` لإنتاج `.apk` للتجربة المباشرة. | منفّذ ومُختبر |

---

## القسم الثاني: ما يلزم إعداده داخل Google Play Console

### 1. نوع حساب المطور وشرط الاختبار المغلق (12 مختبراً لمدة 14 يوماً)
- **حساب مطور فردي (Personal Account أُنشئ بعد 13 نوفمبر 2023):** تشترط جوجل تشغيل مسار **Closed Testing** بمشاركة **12 مختبراً حقيقياً على الأقل (Opt-in)** لمدة **14 يوماً متواصلة** قبل فتح زر التقديم للإنتاج (Production). *(يُنصح بدعوة 15–18 مختبراً للاحتياط حتى لا ينخفض العدد عن 12).*
- **حساب شركة / مؤسسة (Organization Account برقم D-U-N-S):** **مُعفى تماماً** من شرط الـ 12 مختبراً و 14 يوماً، ويمكنك النشر للإنتاج مباشرة بعد المراجعة! *(مناسب جداً لمؤسسة موقع أمر التجارية / ثقة).*

### 2. إعدادات قسم App Content (إلزامية قبل المراجعة)
1. **Privacy Policy URL:**
   - `https://thiqa.me/privacy`
2. **Data Safety Form (أمان البيانات):**
   - **Account Deletion URL (إلزامي):** `https://thiqa.me/delete-account`
   - **Does your app collect or share required user data?** -> `Yes`
   - **Is all data encrypted in transit?** -> `Yes` (HTTPS TLS)
   - **Do you provide a way for users to request that their data is deleted?** -> `Yes`
   - **البيانات المجمّعة (`Collected`, NOT `Shared` لأغراض إعلانية, الغرض: `App functionality` و `Account management`):**
     - Personal info: Name, Email address, Phone number, User IDs, Other info (الهوية / السجل التجاري للتحقق KYC)
     - Photos and videos / Files and docs: وثائق التوثيق ومرفقات عروض الأسعار (اختيارية/حسب نوع النشاط)
     - Financial info: Purchase history / سجل الفواتير (بيانات البطاقات لا تخزّن في ثقة بل تعالج عبر Telr/Tamara)
3. **Advertising ID Declaration:**
   - اختر **`No`** — تم حظر صلاحية `com.google.android.gms.permission.AD_ID` برمجياً من الـ Manifest لضمان التطابق التام.
4. **Financial Features Declaration (الميزات المالية):**
   - اختر الخيار المطابق لنشاط ثقة: **Payment facilitation / Business invoicing** (إنشاء فواتير وتحصيل عبر بوابات دفع مرخصة Telr و Tamara — وليس بنكاً أو قروضاً شخصية أو عملات رقمية).
5. **App Access (بيانات المراجع):**
   - اختر **"All or some functionality is restricted"** وأضف بيانات **حساب مقدم خدمة تجريبي معتمد (KYC Approved) باشتراك نشط** مع توضيح خطوات اختبار إنشاء فاتورة والمحفظة والمواعيد والعقود، وتجربة حذف الحساب.
6. **Content Rating (تصنيف المحتوى — IARC):**
   - أكمل الاستبيان القصير -> سيصدر تصنيف **`3+` / `Everyone`**.

### 3. تفعيل إشعارات Android Push (FCM v1)
1. أنشئ مشروعاً في **Firebase Console** وأضف تطبيق Android باسم الحزمة `me.thiqa.app`.
2. حمّل ملف **Service Account Private Key (JSON)** من `Project Settings -> Service Accounts -> Generate new private key`.
3. ارفع المفتاح إلى Expo EAS عبر الأمر `eas credentials` -> `Android` -> `Push Notifications (FCM V1)`.

### 4. تفعيل Android App Links (`assetlinks.json`)
بعد رفع أول نسخة AAB على Play Console، انسخ بصمة **SHA-256** من `Setup -> App Integrity -> App signing key certificate` وضعها في ملف `public/.well-known/assetlinks.json` على `https://thiqa.me`:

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

---

## القسم الثالث: أوامر البناء والرفع لـ Google Play

بعد رفع تحديثات Laravel الجديدة على `https://thiqa.me` (بما فيها صفحة `/delete-account`) وتشغيل `php artisan migrate --force`:

```bash
cd mobile

# 1. تسجيل الدخول لـ Expo وربط المشروع (لمرة واحدة)
npm install -g eas-cli
eas login
eas init

# 2. بناء ملف APK للتجربة الفورية على أجهزة Android:
npm run build:android:apk

# 3. بناء ملف AAB الإنتاجي الموقّع لرفعه على Google Play Console:
npm run build:android:aab

# 4. (اختياري) الرفع الآلي إلى Internal Testing Track:
eas submit --platform android --profile production
```

> **ملاحظة مهمة:** إذا سبق ورفعت مسودة `.aab` قديمة على أي Track (Internal / Closed)، تأكد من إلغاء تنشيطها عند رفع النسخة النهائية الجديدة (`versionCode` أعلى) لأن Google Play يفحص كل الحزم النشطة في كل المسارات.
