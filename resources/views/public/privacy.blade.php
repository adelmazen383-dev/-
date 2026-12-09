<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#064e3b">
    <title>سياسة الخصوصية | منصة ثقة</title>
    <meta name="description" content="سياسة الخصوصية وحماية البيانات في منصة ثقة (thiqa.me) — مؤسسة موقع أمر التجارية بالمملكة العربية السعودية.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/privacy') }}">
    <link rel="alternate" hreflang="ar-SA" href="{{ url('/privacy') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/image.png') }}">
    <meta property="og:title" content="سياسة الخصوصية | منصة ثقة">
    <meta property="og:image" content="{{ asset('images/og-thiqa.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Cairo', sans-serif; }
        body { background: #064e3b; background-image: radial-gradient(circle at 50% 20%, #065f46 0%, #022c22 100%); min-height: 100vh; color: #f8fafc; }
        .container { max-width: 800px; margin: 0 auto; padding: 24px 16px; }
        @media (min-width: 640px) { .container { padding: 40px 24px; } }
        .back-link { color: #34d399; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; margin-bottom: 24px; }
        .back-link:hover { text-decoration: underline; }
        h1 { font-size: 32px; font-weight: 800; color: #34d399; margin-bottom: 8px; }
        .subtitle { color: rgba(248,250,252,0.5); margin-bottom: 32px; font-size: 14px; }
        .content-card { background: rgba(6, 78, 59, 0.6); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: 16px; padding: 32px; backdrop-filter: blur(12px); }
        .content-card h2 { color: #34d399; font-size: 20px; font-weight: 700; margin: 24px 0 12px; }
        .content-card h2:first-child { margin-top: 0; }
        .content-card p, .content-card li { color: rgba(248,250,252,0.75); font-size: 15px; line-height: 1.9; }
        .content-card ul { padding-right: 20px; margin: 8px 0; }
        .content-card li { margin-bottom: 6px; }
        .footer-simple { text-align: center; padding: 40px 24px; color: rgba(248,250,252,0.3); font-size: 13px; border-top: 1px solid rgba(16,185,129,0.1); margin-top: 40px; }
        .footer-simple a { color: #34d399; text-decoration: none; }
    </style>
</head>
<body>
    <div class="container">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
            <a href="/" class="back-link" style="margin-bottom:0;">→ الرجوع للصفحة الرئيسية</a>
            <a href="{{ route('login') }}" style="color:#a7f3d0; font-size:13px; font-weight:700; text-decoration:none; background:rgba(16,185,129,0.15); border:1px solid rgba(52,211,153,0.3); padding:6px 14px; border-radius:8px;">تسجيل الدخول</a>
        </div>
        <h1>سياسة الخصوصية</h1>
        <p class="subtitle">آخر تحديث: {{ date('Y-m-d') }}</p>

        <div class="content-card">
            <h2>1. المعلومات التي نجمعها</h2>
            <p>نجمع المعلومات التالية عند استخدامك لموقع وتطبيق منصة ثقة:</p>
            <ul>
                <li>الاسم الكامل واسم المنشأة/النشاط التجاري ورقم الهوية الوطنية أو الإقامة</li>
                <li>رقم الجوال والبريد الإلكتروني والمدينة وعنوان السكن أو النشاط</li>
                <li>مستندات التوثيق لمقدمي الخدمات (صور الهوية، وثيقة العمل الحر أو السجل التجاري، وتراخيص السياحة أو التصوير، وبيانات الحساب البنكي والـ IBAN لتحويل المستحقات)</li>
                <li>بيانات الحجوزات والمواعيد والفواتير والعقود والتوقيعات الإلكترونية</li>
                <li>بيانات الدفع الإلكتروني (تُعالج مباشرة عبر بوابات الدفع المعتمدة مثل Telr وTamara وApple Pay ولا نقوم بتخزين أرقام بطاقاتكم البنكية على خوادمنا)</li>
            </ul>

            <h2>2. كيف نستخدم معلوماتك</h2>
            <p>نستخدم المعلومات المجمعة للأغراض التالية:</p>
            <ul>
                <li>التحقق من هوية مقدمي الخدمات واعتماد الحسابات ومنع إساءة استخدام الفترة التجريبية المجانية</li>
                <li>إنشاء وإدارة وتوثيق العقود والفواتير الإلكترونية وحجوزات المواعيد</li>
                <li>معالجة المدفوعات الإلكترونية وإضافة الأرصدة للمحفظة وتسوية التحويلات البنكية</li>
                <li>إرسال الإشعارات والتنبيهات الفورية وتحديثات الفواتير والاشتراكات</li>
                <li>تقديم الدعم الفني والالتزام بالمتطلبات النظامية والضريبية</li>
            </ul>

            <h2>3. أذونات تطبيق الجوال والأمان الحيوي</h2>
            <p>عند استخدام تطبيق ثقة للهواتف الذكية (iOS / Android)، نلتزم بمبدأ الحد الأدنى للأذونات:</p>
            <ul>
                <li><strong>الكاميرا (Camera):</strong> تُستخدم فقط عندما تختار مسح رمز الاستجابة السريع (QR) للتحقق من العقود والفواتير أو التقاط صورة لوثيقة توثيق أو فاتورة.</li>
                <li><strong>الصور والملفات (Photos / Files):</strong> تُستخدم فقط لرفع مستندات التوثيق (KYC) ومرفقات عروض الأسعار أو تحميل مستندات العقود والفواتير بناءً على طلبك.</li>
                <li><strong>الإشعارات الفورية (Push Notifications):</strong> اختيارية لتنبيهك عند سداد الفواتير أو اعتماد الحساب أو تحويل الرصيد البنكي، ويمكنك تعطيلها في أي وقت.</li>
                <li><strong>البصمة وFace ID (المصادقة الحيوية):</strong> ميزة اختيارية لقفل الشاشة وتسهيل الدخول وتتم معالجتها محلياً بالكامل عبر نظام التشغيل على جهازك دون إرسال أو تخزين أي بيانات حيوية على خوادم ثقة.</li>
            </ul>

            <h2>4. حماية البيانات</h2>
            <p>نطبق إجراءات أمنية صارمة لحماية بياناتك الشخصية، تشمل:</p>
            <ul>
                <li>تشفير SSL/TLS لجميع الاتصالات وحماية كلمات المرور بخوارزميات التجزئة الآمنة</li>
                <li>معالجة المدفوعات عبر بوابات معتمدة متوافقة مع معايير PCI DSS (مثل Telr وTamara)</li>
                <li>تقييد الوصول إلى ملفات التوثيق عبر روابط موقّعة مؤقتة وللمصرح لهم فقط</li>
                <li>نسخ احتياطية مشفرة منتظمة وسجلات تدقيق للعمليات الحساسة</li>
            </ul>

            <h2>5. مشاركة البيانات</h2>
            <p>لا نبيع أو نؤجر بياناتك الشخصية لأي طرف ثالث. قد نشارك معلوماتك بالقدر اللازم فقط مع:</p>
            <ul>
                <li>مزودي خدمات الدفع (Telr وTamara وApple Pay) لمعالجة المعاملات المالية</li>
                <li>الجهات الحكومية والرقابية المختصة عند الاقتضاء بموجب القانون</li>
                <li>البنية التقنية الأساسية (مثل خوادم الاستضافة وخدمات الإشعارات Expo Push لتسليم التنبيهات)</li>
            </ul>

            <h2>6. حقوقك وحذف الحساب نهائياً</h2>
            <p>لديك الحق الكامل في:</p>
            <ul>
                <li>الاطلاع على بياناتك الشخصية ووثائقك المحفوظة لدينا وطلب تصحيحها</li>
                <li>إلغاء الاشتراك في الإشعارات أو إنهاء جلسات الدخول</li>
                <li><strong>حذف حسابك وبياناتك نهائياً:</strong> يمكنك حذف حسابك مباشرة من داخل التطبيق (من شاشة «الحساب» ← «طلب حذف الحساب نهائياً») أو عبر الصفحة المخصصة للويب والمتاجر: <a href="/delete-account" style="color:#34d399; font-weight:700;">https://thiqa.me/delete-account</a> (مع الإبقاء على سجلات الفواتير والعقود الموثقة المرتبطة بالتزامات قانونية ومالية نظامية فقط وفق الأنظمة السعودية).</li>
            </ul>

            <h2>7. ملفات تعريف الارتباط (Cookies) والتخزين المحلي</h2>
            <p>نستخدم ملفات تعريف الارتباط الضرورية على الويب والتخزين المشفر الآمن على تطبيق الجوال لحفظ جلسة الدخول وتفضيلات اللغة والأمان.</p>

            <h2>8. التواصل بخصوص الخصوصية والدعم</h2>
            <p>لأي استفسارات أو طلبات متعلقة بخصوصية بياناتك:</p>
            <ul>
                <li>الهاتف / واتساب: +966 59 781 9851</li>
                <li>البريد الإلكتروني: info@thiqa.me</li>
                <li>مركز الدعم والمساعدة: <a href="/support" style="color:#34d399; font-weight:700;">https://thiqa.me/support</a></li>
                <li>صفحة حذف الحساب: <a href="/delete-account" style="color:#34d399; font-weight:700;">https://thiqa.me/delete-account</a></li>
            </ul>
        </div>
    </div>

    <div class="footer-simple">
        <p>© {{ date('Y') }} ثقة - منصة توثيق العقود وبوابة مقدمي الخدمات. مؤسسة موقع أمر التجارية. | <a href="/terms">الشروط والأحكام</a> | <a href="/refund-policy">الاسترجاع</a> | <a href="/support">الدعم</a> | <a href="/delete-account">حذف الحساب</a></p>
    </div>
</body>
</html>
