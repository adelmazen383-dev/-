# دليل متطلبات Apple App Store الكامل وتنفيذها في تطبيق ثقة (Thiqa)

يوضح هذا الدليل كافة المتطلبات التقنية والسياسية الرسمية لمتجر **Apple App Store (2025/2026)**، وما تم **تنفيذه واختباره فعلياً داخل الكود**، وما يلزم إعداده داخل حساب **App Store Connect** عند الرفع.

---

## القسم الأول: متطلبات داخل التطبيق (تم تنفيذها والتحقق منها بالكامل)

| # | متطلب Apple App Store | رقم السياسة / الكود | التنفيذ الفعلي داخل مشروع ثقة | الحالة |
| :---: | :--- | :--- | :--- | :---: |
| 1 | **حذف الحساب نهائياً من داخل التطبيق** | Guideline `5.1.1(v)` | إضافة نقطة `DELETE /api/v1/auth/account` في [AuthController.php](file:///c:/Users/adelm/OneDrive/Desktop/العقد/app/Http/Controllers/Api/V1/AuthController.php) و [routes/api.php](file:///c:/Users/adelm/OneDrive/Desktop/العقد/routes/api.php) + قسم **"حذف الحساب نهائياً"** في شاشة الحساب [profile.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(provider)/profile.tsx). يتطلب تأكيد كلمة المرور، يحذف التوكنات وملفات KYC الخاصة فوراً، ويحذف السجل كلياً إن لم توجد فواتير/عقود سابقة أو يمحو البيانات الشخصية نهائياً مع الاحتفاظ النظامي المجهّل للسجلات المالية فقط. | منفّذ ومُختبر |
| 2 | **بيان الخصوصية البرمجي (`PrivacyInfo.xcprivacy`)** | `ITMS-91053` | إضافة إعداد `ios.privacyManifests` كاملاً في [app.config.ts](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app.config.ts) متضمناً أكواد الأسباب المطلوبة (`CA92.1` لـ UserDefaults، `C617.1` لـ FileTimestamp، `35F9.1` لـ SystemBootTime، `E174.1` لـ DiskSpace)، وإقرار `NSPrivacyTracking: false` وقائمة `NSPrivacyCollectedDataTypes` المطابقة للتطبيق. | منفّذ ومُختبر |
| 3 | **سياسات الدفع والاشتراكات ومنع التوجيه الخارجي** | Guidelines `3.1.1` و `3.1.3(e)` | **1)** مدفوعات العملاء للفواتير عبر Telr/Tamara/Apple Pay تدفع لخدمات حقيقية خارج التطبيق (أجنحة فندقية، تنسيق، تصوير) وهي مسموحة صراحةً وفق `3.1.3(e)`.<br>**2)** اشتراكات المنشآت داخل نسخة المتجر (`EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT=false`) في [subscription.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(provider)/subscription.tsx) تعمل بوضع B2B Companion النظيف بدون أسعار أو روابط دفع خارجي أو توجيه لمواقع خارجية لتجنب رفض `3.1.1`. | منفّذ ومُختبر |
| 4 | **إتاحة سياسة الخصوصية والشروط والموافقة الصريحة** | Guidelines `5.1.1` و `1.5` | روابط مباشرة لـ **سياسة الخصوصية** و**الشروط والأحكام** و**سياسة الاسترداد** في شاشة الترحيب [welcome.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(auth)/welcome.tsx)، وشاشة الحساب [profile.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(provider)/profile.tsx)، وشاشة الإدارة [more.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(admin)/more.tsx)، بالإضافة إلى **مفتاح موافقة إلزامي** قبل إنشاء الحساب في [register.tsx](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app/(auth)/register.tsx). | منفّذ ومُختبر |
| 5 | **أيقونة App Store خالية من الشفافية (Alpha Channel)** | `ITMS-90717` | فحص آلي مؤكد أن [icon.png](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/assets/icon.png) بأبعاد `1024×1024` بصيغة `RGB` (Color Type `2` — بدون قناة شفافية Alpha). | منفّذ ومُختبر |
| 6 | **إقرار التشفير وأمان النقل (HTTPS ATS)** | Export Compliance / ATS | ضبط `ITSAppUsesNonExemptEncryption: false` و `usesNonExemptEncryption: false` (لا حاجة لإجراءات تصدير التشفير)، وضبط `NSAppTransportSecurity.NSAllowsArbitraryLoads: false` لإلزام HTTPS فقط في [app.config.ts](file:///c:/Users/adelm/OneDrive/Desktop/العقد/mobile/app.config.ts). | منفّذ ومُختبر |
| 7 | **نصوص أذونات النظام باللغة العربية الواضحة** | Guideline `5.1.1` | توضيح السبب الحقيقي لكل إذن في `infoPlist`: الكاميرا (`NSCameraUsageDescription`)، مكتبة الصور (`NSPhotoLibraryUsageDescription`)، حفظ الملفات (`NSPhotoLibraryAddUsageDescription`)، وبصمة الوجه (`NSFaceIDUsageDescription`). | منفّذ ومُختبر |
| 8 | **تحسين التوافق مع iPhone وتجنب رفض iPad** | Guideline `2.4.1` | ضبط `ios.supportsTablet: false` للإصدار `1.0.0` (يعمل التطبيق بسلاسة على iPhone دون فرض رفع لقطات شاشة iPad 13 بوصة منفصلة أو تعريض المراجعة لرفض تخطيط شاشات التابلت). | منفّذ ومُختبر |
| 9 | **تسجيل الدخول عبر Apple (`Sign in with Apple`)** | Guideline `4.8` | **غير مطلوب حالياً** لأن التطبيق لا يستخدم أي تسجيل دخول عبر طرف ثالث (مثل Google أو Facebook)؛ المصادقة حصرية بالبريد وكلمة المرور فقط. (إذا أضفت لاحقاً Google Login يصبح Sign in with Apple إلزامياً). | مطابق |
| 10 | **تجربة تطبيق أصلي (وليس WebView)** | Guideline `4.2` | شاشات أصلية بالكامل عبر React Native + Expo Router، بصمة الوجه، ماسح QR بالكاميرا، توقيع إلكتروني باللمس، طباعة PDF، وتخزين Keychain الآمن. | مطابق |

---

## القسم الثاني: ما يلزم إعداده في حساب Apple Developer & App Store Connect

هذه الخطوات تُنفذ لمرة واحدة من خلال حسابك الرسمي في أبل:

### 1. الاشتراك والهوية
- اشتراك **Apple Developer Program** فعّال (\$99 سنوياً) على `https://developer.apple.com`.
- إنشاء تطبيق جديد في **App Store Connect** (`https://appstoreconnect.apple.com`):
  - **App Name:** `ثقة | Thiqa` (أو `ثقة - الفواتير والعقود`)
  - **Bundle ID:** `me.thiqa.app`
  - **Primary Language:** `Arabic`
  - **Category:** `Business` (Primary) / `Finance` (Secondary)
  - **Age Rating:** `4+` (أجب "لا" على جميع أسئلة المحتوى غير المناسب)

### 2. الروابط الإلزامية في App Store Connect
- **Privacy Policy URL:** `https://thiqa.me/privacy` *(يجب أن يعمل الرابط بدون تسجيل دخول ويعرض سياسة الخصوصية + آلية حذف البيانات)*
- **Support URL:** `https://thiqa.me/terms` *(أو صفحة تواصل/دعم فني عاملة على `thiqa.me` تحتوي بريد الدعم وواتساب)*

### 3. بطاقة الخصوصية (App Privacy Nutrition Labels)
اختر عند الإعداد في App Store Connect ما يطابق تماماً `PrivacyInfo.xcprivacy` داخل التطبيق:
- **هل تجمع بيانات؟** نعم.
- **البيانات المجمّعة (مرتبطة بهوية المستخدم — Linked to User — وغير مستخدمة للتتبع `Not Used for Tracking`):**
  - **Contact Info:** Name, Email Address, Phone Number -> الغرض: `App Functionality`
  - **Identifiers:** User ID -> الغرض: `App Functionality`
  - **User Content:** Photos or Videos / Other User Content (وثائق التوثيق ومرفقات الفواتير) -> الغرض: `App Functionality`
- **هل يوجد تتبع إعلاني (ATT)?** **لا** (لا حاجة لإظهار نافذة App Tracking Transparency).

### 4. لقطات الشاشة المطلوبة (Screenshots)
بما أن `supportsTablet: false`، يكفي رفع مجموعة واحدة عالية الدقة لـ **iPhone 6.9"** (أو **6.7"**) بأبعاد:
- **`1320 × 2868`** بكسل (أو **`1290 × 2796`** بكسل) — من 3 إلى 6 لقطات تعرض:
  1. لوحة تحكم مقدم الخدمة والمؤشرات
  2. إنشاء الفاتورة الإلكترونية الفاخرة (`LuxuryInvoiceView`)
  3. المحفظة وكشف الحساب
  4. إدارة المواعيد والتنبيهات
  5. العقود الإلكترونية والتوقيع الرقمي / ماسح QR

### 5. حساب تجريبي لمراجع أبل + ملاحظات المراجعة (مهم جداً للقبول من أول مرة!)
في قسم **App Review Information** داخل App Store Connect:
1. فعّل **Sign-in required** وضع بيانات حساب **مقدم خدمة معتمد (KYC Approved) باشتراك نشط (Active Subscription)** خصيصاً لمراجع أبل حتى يتمكن من تجربة إنشاء الفواتير والمحفظة والمواعيد والعقود، وكذلك أخبره أنه يستطيع أيضاً تجربة تسجيل حساب جديد وحذفه من داخل التطبيق.
2. انسخ النص التالي في خانة **Notes** لمراجع أبل:

```text
Thiqa (https://thiqa.me) is a B2B invoicing, electronic contracting, and appointment management platform for verified real-world service providers in Saudi Arabia (serviced suites, event coordination, and photography).

1. Reviewer Demo Account:
   The provided credentials belong to an approved Service Provider account with an active business subscription so you can test creating invoices, viewing wallet transactions, managing appointments, and issuing electronic contracts. You may also register a brand-new provider account in-app and permanently delete it via Profile -> "حذف الحساب نهائياً" (Guideline 5.1.1(v)).

2. Payments & Subscriptions Compliance (Guidelines 3.1.1 & 3.1.3(e)):
   - Customer invoice payments via Telr/Tamara/Apple Pay are strictly for physical/real-world services consumed outside the app (hotel/serviced suite stays, photography sessions, event coordination), complying with Guideline 3.1.3(e).
   - Business provider subscriptions are NOT sold inside the iOS app, and no external purchase links, prices, or steering CTAs appear in this iOS build (Guideline 3.1.1 / B2B companion compliance).

3. Hardware Features:
   - Camera: Used to scan contract verification QR codes (Public Verify screen) and photograph KYC/quote documents.
   - Face ID: Optional local app unlock toggle in Profile.
```

---

## القسم الثالث: أوامر البناء والرفع لـ TestFlight و App Store (تعمل من Windows مباشرة)

بعد نشر تحديثات Laravel (`php artisan migrate --force`) وملف `public/.well-known/apple-app-site-association`:

```bash
cd mobile

# 1. تسجيل الدخول لـ Expo وربط المشروع (لمرة واحدة)
npm install -g eas-cli
eas login
eas init

# 2. بناء نسخة iOS الإنتاجية (.ipa موقّعة تلقائياً على خوادم أبل/Expo macOS)
npm run build:ios

# 3. رفع النسخة مباشرة إلى Apple TestFlight / App Store Connect
eas submit --platform ios --profile production
```

> **ملاحظة:** أثناء `npm run build:ios` سيطلب منك EAS تسجيل الدخول بحساب Apple Developer لمرة واحدة لإنشاء وإدارة شهادة التوزيع (Distribution Certificate)، ملف التوفير (Provisioning Profile)، ومفتاح إشعارات APNs (`.p8`) تلقائياً وبأمان تام.
