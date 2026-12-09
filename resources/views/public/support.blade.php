<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#064e3b">
    <title>مركز الدعم والمساعدة | تطبيق ومنصة ثقة (Thiqa)</title>
    <meta name="description" content="الصفحة الرسمية للدعم الفني والمساعدة لتطبيق ثقة على متجري Apple App Store و Google Play — مؤسسة موقع أمر التجارية.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/support') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/image.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Cairo', sans-serif; }
        body { background: #064e3b; background-image: radial-gradient(circle at 50% 15%, #065f46 0%, #022c22 100%); min-height: 100vh; color: #f8fafc; }
        .container { max-width: 820px; margin: 0 auto; padding: 28px 16px 48px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 12px; flex-wrap: wrap; }
        .back-link { color: #34d399; text-decoration: none; font-weight: 700; font-size: 14px; }
        .back-link:hover { text-decoration: underline; }
        h1 { font-size: 30px; font-weight: 800; color: #34d399; margin-bottom: 8px; }
        .subtitle { color: rgba(248,250,252,0.75); font-size: 14.5px; line-height: 1.8; margin-bottom: 24px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .card { background: rgba(6, 78, 59, 0.62); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 16px; padding: 22px; margin-bottom: 18px; backdrop-filter: blur(12px); }
        .card h2 { color: #e5cfa0; font-size: 18px; font-weight: 800; margin-bottom: 10px; }
        .card h3 { color: #34d399; font-size: 15px; font-weight: 800; margin: 14px 0 4px; }
        .card p, .card li { color: rgba(248,250,252,0.82); font-size: 14px; line-height: 1.85; }
        .contact-btn {
            display: inline-block; margin-top: 10px; padding: 9px 16px; border-radius: 10px;
            background: #059669; color: #fff; text-decoration: none; font-weight: 700; font-size: 13.5px;
        }
        .contact-btn:hover { background: #10b981; }
        .links-row { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
        .pill-link {
            padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,0.08);
            border: 1px solid rgba(200,164,100,0.35); color: #e5cfa0; text-decoration: none; font-size: 13px; font-weight: 700;
        }
        .footer { text-align: center; margin-top: 32px; color: rgba(248,250,252,0.45); font-size: 13px; }
        .footer a { color: #34d399; text-decoration: none; margin: 0 8px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="top-bar">
            <a href="/" class="back-link">→ الرجوع إلى منصة ثقة</a>
            <a href="{{ route('verify.index') }}" class="back-link">التحقق من صحة عقد</a>
        </div>

        <h1>مركز الدعم والمساعدة — تطبيق ثقة</h1>
        <p class="subtitle">
            فريق الدعم الفني لـ <strong>منصة وتطبيق ثقة (Thiqa — me.thiqa.app)</strong> التابع لـ <strong>مؤسسة موقع أمر التجارية</strong> جاهز لمساعدة مقدمي الخدمات والعملاء في أي استفسار يتعلق بالتطبيق، التوثيق، الفواتير، أو العقود الإلكترونية.
        </p>

        <div class="grid">
            <div class="card" style="margin-bottom:0;">
                <h2>البريد الإلكتروني للدعم</h2>
                <p dir="ltr" style="text-align:right; font-weight:700; color:#fff;">info@thiqa.me</p>
                <p>نرد على رسائل الدعم الفني خلال 24 ساعة عمل.</p>
                <a class="contact-btn" href="mailto:info@thiqa.me">إرسال بريد للدعم</a>
            </div>
            <div class="card" style="margin-bottom:0;">
                <h2>الهاتف وواتساب الدعم</h2>
                <p dir="ltr" style="text-align:right; font-weight:700; color:#fff;">+966 59 781 9851</p>
                <p>متاح يومياً لخدمة مقدمي الخدمات والعملاء.</p>
                <a class="contact-btn" href="https://wa.me/966597819851" target="_blank" rel="noopener">التواصل عبر واتساب</a>
            </div>
        </div>

        <div class="card">
            <h2>الأسئلة الشائعة (FAQ)</h2>

            <h3>كيف يتم اعتماد حساب مقدم الخدمة؟</h3>
            <p>بعد التسجيل ورفع الوثائق النظامية المطلوبة حسب نوع النشاط، تراجع إدارة ثقة الوثائق وتصلك إشعارات فورية فور الاعتماد والتفعيل.</p>

            <h3>كيف يتحقق العميل من صحة عقد إلكتروني؟</h3>
            <p>يمكن للعميل مسح رمز QR المطبوع على ملف PDF العقد عبر التطبيق (قسم التحقق من العقد) أو إدخال رقم العقد مباشرة في صفحة <a href="{{ route('verify.index') }}" style="color:#34d399;">التحقق الفوري</a>.</p>

            <h3>كيف أحذف حسابي وبياناتي نهائياً؟</h3>
            <p>يمكنك حذف حسابك نهائياً مباشرة من داخل التطبيق عبر (<strong>حسابي ← حذف الحساب نهائياً</strong>)، أو من خلال <a href="{{ route('account.delete.show') }}" style="color:#34d399;">صفحة حذف الحساب الرسمية عبر الويب</a>.</p>

            <h3>هل يتم حفظ بيانات بطاقتي البنكية داخل تطبيق ثقة؟</h3>
            <p>لا؛ تتم جميع عمليات الدفع عبر بوابات الدفع المرخصة والمتوافقة مع معايير PCI-DSS (Telr و Tamara و Apple Pay) عبر المتصفح الآمن للنظام.</p>
        </div>

        <div class="card">
            <h2>الروابط القانونية والخصوصية</h2>
            <div class="links-row">
                <a class="pill-link" href="{{ route('privacy') }}">سياسة الخصوصية</a>
                <a class="pill-link" href="{{ route('terms') }}">الشروط والأحكام</a>
                <a class="pill-link" href="{{ route('refund-policy') }}">سياسة الاسترداد</a>
                <a class="pill-link" href="{{ route('account.delete.show') }}">حذف الحساب والبيانات</a>
            </div>
        </div>

        <div class="footer">
            © {{ date('Y') }} منصة ثقة (thiqa.me) — مؤسسة موقع أمر التجارية · App ID: me.thiqa.app
        </div>
    </div>
</body>
</html>
