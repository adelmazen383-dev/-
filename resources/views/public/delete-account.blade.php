<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#064e3b">
    <title>حذف الحساب والبيانات | منصة ثقة (Thiqa)</title>
    <meta name="description" content="الصفحة الرسمية لطلب الحذف النهائي لحساب مقدم الخدمة والبيانات الشخصية في تطبيق ومنصة ثقة (thiqa.me).">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/delete-account') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/image.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Cairo', sans-serif; }
        body { background: #064e3b; background-image: radial-gradient(circle at 50% 15%, #065f46 0%, #022c22 100%); min-height: 100vh; color: #f8fafc; }
        .container { max-width: 780px; margin: 0 auto; padding: 28px 16px 48px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 12px; flex-wrap: wrap; }
        .back-link { color: #34d399; text-decoration: none; font-weight: 700; font-size: 14px; }
        .back-link:hover { text-decoration: underline; }
        h1 { font-size: 28px; font-weight: 800; color: #34d399; margin-bottom: 8px; }
        .subtitle { color: rgba(248,250,252,0.72); font-size: 14.5px; line-height: 1.8; margin-bottom: 24px; }
        .card { background: rgba(6, 78, 59, 0.62); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 16px; padding: 24px; margin-bottom: 20px; backdrop-filter: blur(12px); }
        .card h2 { color: #e5cfa0; font-size: 18px; font-weight: 800; margin-bottom: 12px; }
        .card p, .card li { color: rgba(248,250,252,0.82); font-size: 14px; line-height: 1.9; }
        .card ul { padding-right: 20px; margin-top: 6px; }
        .card li { margin-bottom: 6px; }
        .danger-card { background: rgba(127, 29, 29, 0.32); border: 1px solid rgba(248, 113, 113, 0.45); }
        .alert-success { background: rgba(16, 185, 129, 0.2); border: 1px solid #34d399; color: #d1fae5; padding: 14px 16px; border-radius: 12px; margin-bottom: 20px; font-weight: 700; line-height: 1.8; }
        .alert-error { background: rgba(220, 38, 38, 0.22); border: 1px solid #f87171; color: #fee2e2; padding: 14px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; line-height: 1.8; }
        .field { margin-bottom: 14px; }
        label.field-label { display: block; font-size: 13.5px; font-weight: 700; color: #ecfdf5; margin-bottom: 6px; }
        input[type="email"], input[type="password"] {
            width: 100%; padding: 12px 14px; border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.22); background: rgba(2, 44, 34, 0.7);
            color: #fff; font-size: 14.5px; outline: none;
        }
        input[type="email"]:focus, input[type="password"]:focus { border-color: #34d399; }
        .check-row { display: flex; align-items: flex-start; gap: 10px; margin: 16px 0; font-size: 13.5px; color: #fecaca; line-height: 1.7; }
        .check-row input { margin-top: 5px; width: 18px; height: 18px; accent-color: #ef4444; }
        .btn-danger {
            width: 100%; padding: 13px 18px; border: none; border-radius: 12px;
            background: #dc2626; color: #fff; font-size: 15px; font-weight: 800; cursor: pointer;
        }
        .btn-danger:hover { background: #b91c1c; }
        .footer { text-align: center; margin-top: 32px; color: rgba(248,250,252,0.45); font-size: 13px; }
        .footer a { color: #34d399; text-decoration: none; margin: 0 8px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="top-bar">
            <a href="/" class="back-link">→ الرجوع إلى منصة ثقة</a>
            <a href="{{ route('privacy') }}" class="back-link">سياسة الخصوصية</a>
        </div>

        <h1>حذف الحساب والبيانات نهائياً</h1>
        <p class="subtitle">
            تتيح لك <strong>منصة وتطبيق ثقة (Thiqa — me.thiqa.app)</strong> حذف حساب مقدم الخدمة الخاص بك وبياناتك الشخصية نهائياً، سواء من داخل التطبيق (<strong>حسابي ← حذف الحساب نهائياً</strong>) أو مباشرة من خلال هذه الصفحة الرسمية في حال قمت بإزالة التطبيق.
        </p>

        @if (session('deletion_success'))
            <div class="alert-success">
                {{ session('deletion_success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert-error">
                @foreach ($errors->all() as $error)
                    <div>• {{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="card">
            <h2>1. البيانات التي يتم حذفها فوراً ونهائياً</h2>
            <ul>
                <li>بيانات الحساب الشخصية: الاسم، اسم المنشأة، البريد الإلكتروني، رقم الجوال، والمدينة.</li>
                <li>البيانات البنكية ووثائق التوثيق (KYC): رقم الهوية، السجل التجاري، رقم الآيبان (IBAN)، وكافة صور وملفات الهوية والتراخيص المرفوعة على الخادم.</li>
                <li>كافة جلسات الدخول، رموز المصادقة (`API Tokens`)، رموز إشعارات الجوال (`Push Tokens`)، وسجل المواعيد.</li>
            </ul>
        </div>

        <div class="card">
            <h2>2. البيانات المحتفظ بها بموجب الأنظمة (إن وجدت)</h2>
            <ul>
                <li>في حال عدم وجود أي فواتير أو عقود سابقة على حسابك، يتم <strong>حذف سجل الحساب بالكامل فوراً</strong> من قاعدة البيانات.</li>
                <li>في حال وجود فواتير مالية مدفوعة أو عقود إلكترونية موثّقة سابقاً، يتم محو جميع بياناتك الشخصية والبنكية ووثائقك نهائياً، مع الاحتفاظ بالسجلات المالية والعقود السابقة بصيغة <strong>مجهّلة الهوية</strong> فقط امتثالاً للأنظمة التجارية والزكوية في المملكة العربية السعودية.</li>
                <li>في حال وجود رصيد مستحق غير مسوّى في المحفظة، يلزم تسوية الرصيد وتحويله إلى حسابك البنكي أولاً لضمان عدم ضياع مستحقاتك.</li>
            </ul>
        </div>

        <div class="card danger-card">
            <h2>3. تنفيذ الحذف النهائي لحساب مقدم الخدمة</h2>
            <p style="margin-bottom: 16px;">
                أدخل البريد الإلكتروني وكلمة المرور الخاصة بحسابك لتأكيد هويتك وتنفيذ الحذف النهائي فوراً:
            </p>
            <form method="POST" action="{{ route('account.delete.destroy') }}">
                @csrf
                <div class="field">
                    <label class="field-label" for="email">البريد الإلكتروني المسجّل</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" dir="ltr" placeholder="name@example.com">
                </div>
                <div class="field">
                    <label class="field-label" for="password">كلمة المرور الحالية</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password" dir="ltr">
                </div>
                <label class="check-row">
                    <input type="checkbox" name="confirm_deletion" value="1" required>
                    <span>أقر بأنني أرغب في حذف حسابي وبياناتي الشخصية ووثائقي نهائياً من تطبيق ومنصة ثقة، وأدرك أن هذا الإجراء لا يمكن التراجع عنه.</span>
                </label>
                <button type="submit" class="btn-danger">تأكيد حذف الحساب نهائياً</button>
            </form>
        </div>

        <div class="footer">
            © {{ date('Y') }} منصة ثقة (thiqa.me) ·
            <a href="{{ route('privacy') }}">سياسة الخصوصية</a> ·
            <a href="{{ route('terms') }}">الشروط والأحكام</a> ·
            <a href="{{ route('refund-policy') }}">سياسة الاسترداد</a>
        </div>
    </div>
</body>
</html>
