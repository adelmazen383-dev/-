# القائمة الموحدة النهائية للرفع على Apple App Store و Google Play معاً — تطبيق ثقة (Thiqa)

تجمع هذه القائمة كل ما تم تجهيزه داخل الكود والسيرفر، مع الخطوات النهائية المختصرة لرفع التطبيق على **المتجرين معاً** من جهاز واحد.

---

## 1. ملخص الجاهزية التقنية (تم تنفيذها والتحقق منها 100%)

| البند المشترك / الخاص | Apple App Store (iOS) | Google Play Store (Android) | الحالة |
| :--- | :--- | :--- | :---: |
| **معرّف التطبيق** | `me.thiqa.app` (Build `1`) | `me.thiqa.app` (versionCode `1`) | جاهز |
| **أحدث SDK وأداء الإنتاج** | Expo SDK 58 / RN 0.88 / Hermes | Android 16 (`targetSdk 36`), **16 KB Page Size**, `arm64-v8a`, R8, Edge-to-Edge | جاهز |
| **أمان النقل والتشفير** | `NSAllowsArbitraryLoads: false` + `ITSAppUsesNonExemptEncryption: false` | `usesCleartextTraffic="false"` + `allowBackup="false"` + Android Keystore | جاهز |
| **حذف الحساب والبيانات** | داخل التطبيق (`DELETE /api/v1/auth/account` + واجهة `profile.tsx`) | داخل التطبيق + رابط الويب العام `https://thiqa.me/delete-account` | جاهز |
| **الخصوصية والصلاحيات** | `PrivacyInfo.xcprivacy` كامل (`CA92.1`, `C617.1`, `35F9.1`, `E174.1`) + `NSPrivacyTracking: false` | إزالة 7 صلاحيات محظورة (`READ/WRITE_EXTERNAL_STORAGE`, `READ_MEDIA_*`, `SYSTEM_ALERT_WINDOW`, `RECORD_AUDIO`, `AD_ID`) | جاهز |
| **سياسة المدفوعات والاشتراكات** | عميل يدفع لخدمة واقعية (`3.1.3(e)`) + إخفاء بيع الاشتراكات في المتجر (`3.1.1`) | Chrome Custom Tabs لـ Telr/Tamara + إخفاء بيع الاشتراكات في نسخة Play | جاهز |
| **الروابط الرسمية على السيرفر** | `/privacy` · `/terms` · `/support` · `/.well-known/apple-app-site-association` | `/privacy` · `/terms` · `/support` · `/delete-account` · `/.well-known/assetlinks.json` | جاهز |
| **الأيقونات والصور الرسمية** | `1024×1024` RGB خالٍ من الشفافية (`icon.png`) | أيقونة `512×512` + Feature Graphic `1024×500` جاهزة في `mobile/store-assets/google-play/` | جاهز |
| **نصوص المتجرين (عربي/إنجليزي)** | جاهزة للنسخ في `mobile/store-assets/STORE_LISTING_AR_EN.md` | جاهزة للنسخ في `mobile/store-assets/STORE_LISTING_AR_EN.md` | جاهز |

---

## 2. خطوة تجهيز السيرفر (`https://thiqa.me`) — مرة واحدة (5 دقائق)

1. ارفع الملفات المضافة في Laravel (مع `bootstrap/app.php` و `routes/web.php` و `routes/api.php`) إلى السيرفر.
2. نفّذ الترحيل الإضافي فقط (لا يمس أي جدول حالي):
   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   ```
3. أضف المتغيرين التاليين إلى `.env` على السيرفر لتفعيل Universal Links و App Links تلقائياً:
   ```env
   APPLE_TEAM_ID=YOUR_10_CHAR_APPLE_TEAM_ID
   ANDROID_APP_LINK_SHA256=AA:BB:CC:..._FROM_GOOGLE_PLAY_APP_SIGNING
   ```
4. تأكد من فتح الروابط الأربعة في المتصفح:
   - `https://thiqa.me/support`
   - `https://thiqa.me/delete-account`
   - `https://thiqa.me/.well-known/apple-app-site-association`
   - `https://thiqa.me/.well-known/assetlinks.json`
5. جهّز **حساب مقدم خدمة تجريبي واحد معتمد (KYC Approved + اشتراك نشط)** لتسليمه لمراجعي أبل وجوجل.

---

## 3. خطوة البناء والرفع للمتجرين معاً (من Windows مباشرة — بدون Mac!)

```bash
cd mobile

# 1. تشغيل الفحص الآلي الشامل قبل البناء (يتأكد من كل اشتراطات أبل وجوجل):
npm run release:check

# 2. تسجيل الدخول في Expo وربط المشروع (لمرة واحدة):
npm install -g eas-cli
eas login
eas init

# 3. بناء نسخة Apple App Store (.ipa) + نسخة Google Play (.aab) معاً بضغطة واحدة:
npm run build:both

# (اختياري) بناء ملف APK للتجربة الفورية على أجهزة Android:
npm run build:android:apk

# 4. رفع النسختين مباشرة إلى TestFlight (Apple) و Internal Testing (Google Play):
npm run submit:both
```

---

## 4. خطوة استكمال البيانات داخل لوحتي المتجرين

- **نصوص الوصف والروابط الجاهزة للنسخ:** [STORE_LISTING_AR_EN.md](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/store-assets/STORE_LISTING_AR_EN.md)
- **تفاصيل App Store Connect (Nutrition Labels + نص App Review Notes):** [APPLE_APP_STORE_GUIDE.md](file:///c:/Users/adelm/OneDrive/Desktop/العقد/docs/APPLE_APP_STORE_GUIDE.md)
- **تفاصيل Google Play Console (Data Safety + Financial Features + 12 Testers/Organization + FCM v1):** [GOOGLE_PLAY_GUIDE.md](file:///c:/Users/adelm/OneDrive/Desktop/العقد/docs/GOOGLE_PLAY_GUIDE.md)
