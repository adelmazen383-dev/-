<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>إعادة تعيين كلمة المرور — منصة ثقة</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Tahoma,Arial,sans-serif;color:#0f172a;direction:rtl;text-align:right;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
        <div style="background:#064e3b;padding:22px 24px;color:#ffffff;">
            <div style="font-size:18px;font-weight:bold;">منصة ثقة — إعادة تعيين كلمة المرور</div>
            <div style="font-size:12px;color:#a7f3d0;margin-top:4px;">رابط آمن لمرة واحدة</div>
        </div>
        <div style="padding:24px;line-height:1.8;font-size:14px;">
            <p style="margin:0 0 12px;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
            <p style="margin:0 0 18px;color:#334155;">
                تلقينا طلباً لإعادة تعيين كلمة المرور الخاصة بحسابك في منصة ثقة. اضغط على الزر أدناه لتعيين كلمة مرور جديدة:
            </p>
            <div style="text-align:center;margin:24px 0;">
                <a href="{{ $resetUrl }}"
                   style="display:inline-block;padding:13px 28px;background:#059669;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;font-size:14px;">
                    إعادة تعيين كلمة المرور الآن
                </a>
            </div>
            <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:10px;padding:12px 14px;font-size:12.5px;color:#78350f;margin-bottom:16px;">
                <strong>تنبيه أمني:</strong> هذا الرابط صالح لمدة <strong>{{ $ttlMinutes }} دقيقة فقط</strong> ويُستخدم لمرة واحدة فقط. عند تغيير كلمة المرور سيتم تسجيل الخروج تلقائياً من جميع الأجهزة الأخرى لحماية حسابك.
            </div>
            <p style="margin:0;font-size:12px;color:#64748b;">
                إذا لم تطلب إعادة تعيين كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان ولن يتم إجراء أي تغيير على حسابك.
            </p>
        </div>
    </div>
</body>
</html>
