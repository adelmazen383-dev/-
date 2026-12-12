<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $alertTitle }}</title>
</head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Tahoma,Arial,sans-serif;color:#1e293b;direction:rtl;text-align:right;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #fecaca;border-radius:14px;overflow:hidden;">
        <div style="background:#991b1b;color:#ffffff;padding:18px 22px;">
            <div style="font-size:12px;opacity:0.85;font-weight:bold;">نظام المراقبة التلقائية — منصة ثقة</div>
            <h1 style="margin:6px 0 0;font-size:18px;font-weight:800;">{{ $alertTitle }}</h1>
        </div>
        <div style="padding:22px;">
            <p style="margin:0 0 16px;font-size:14px;line-height:1.7;color:#334155;">
                {{ $alertSummary }}
            </p>

            @if(!empty($details))
                <table style="width:100%;border-collapse:collapse;margin-bottom:18px;font-size:13px;background:#fef2f2;border:1px solid #fee2e2;border-radius:8px;">
                    @foreach($details as $label => $value)
                        @if($value !== null && $value !== '')
                            <tr>
                                <td style="padding:8px 12px;font-weight:bold;color:#7f1d1d;border-bottom:1px solid #fee2e2;width:36%;">{{ $label }}</td>
                                <td style="padding:8px 12px;color:#1e293b;border-bottom:1px solid #fee2e2;">{{ $value }}</td>
                            </tr>
                        @endif
                    @endforeach
                </table>
            @endif

            <div style="text-align:center;margin:22px 0 10px;">
                <a href="{{ $actionUrl }}"
                   style="display:inline-block;background:#064e3b;color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:11px 24px;border-radius:10px;">
                    {{ $actionLabel }}
                </a>
            </div>

            <p style="margin:18px 0 0;font-size:11.5px;color:#64748b;line-height:1.6;">
                ملاحظة أمنية: هذا البريد إشعار إداري فقط ولا يحتوي أبداً على رمز التحقق السري الخاص بالعميل.
            </p>
        </div>
    </div>
</body>
</html>
