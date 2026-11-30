<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>كارت حجز الوحدة السكنية | توثيق العقود | {{ $invoice->customer_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Cairo', sans-serif; }
        body {
            background: #064e3b;
            background-image: radial-gradient(circle at 50% 20%, #065f46 0%, #022c22 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 20px 12px;
            color: #1e293b;
        }

        /* ===== Admin Toolbar ===== */
        .admin-bar {
            width: 100%;
            max-width: 720px;
            background: rgba(6, 78, 59, 0.9);
            border: 1px solid rgba(16, 185, 129, 0.3);
            backdrop-filter: blur(12px);
            border-radius: 12px;
            padding: 10px 16px;
            margin-bottom: 16px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
        }
        .admin-bar .brand-group {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #ffffff;
        }
        .admin-bar .brand-logo-mini {
            height: 28px;
            object-fit: contain;
        }
        .admin-bar .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .btn-act {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s ease;
        }
        .btn-act.download {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
        }
        .btn-act.download:hover { transform: translateY(-1px); }
        .btn-act.print { background: rgba(255,255,255,0.12); color: #ffffff; border: 1px solid rgba(255,255,255,0.2); }
        .btn-act.print:hover { background: rgba(255,255,255,0.2); }
        .btn-act.whatsapp { background: #25d366; color: #ffffff; }
        .btn-act.whatsapp:hover { transform: translateY(-1px); }
        .btn-act.copy { background: #d4af37; color: #1a202c; font-weight: 800; }
        .btn-act.copy:hover { background: #c59b63; }
        .btn-act.back { background: transparent; color: #a7f3d0; border: 1px solid rgba(16, 185, 129, 0.4); }
        .btn-act.back:hover { color: #ffffff; border-color: #10b981; }

        /* ===== Card Container ===== */
        .card-container {
            width: 100%;
            max-width: 720px;
            display: flex;
            justify-content: center;
        }

        /* ===== The Card ===== */
        .smart-card {
            width: 100%;
            background: #ffffff;
            border: 2px solid #c59b63;
            border-radius: 16px;
            padding: 0;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        /* Top Gold/Green Accent Bar */
        .card-top-accent {
            height: 6px;
            background: linear-gradient(90deg, #064e3b 0%, #c59b63 50%, #064e3b 100%);
        }

        /* Card Inner Content */
        .card-inner {
            padding: 20px 24px 16px;
            position: relative;
        }

        /* Watermark */
        .watermark-bg {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            opacity: 0.04;
            pointer-events: none;
            z-index: 0;
            width: 280px;
            height: 280px;
        }
        .watermark-bg img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        /* Header: Small logo + Title */
        .header-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 2;
            margin-bottom: 16px;
            text-align: center;
        }
        .header-logo {
            height: 44px;
            object-fit: contain;
            margin-bottom: 6px;
        }
        .header-title {
            font-size: 22px;
            font-weight: 900;
            color: #064e3b;
            line-height: 1.3;
        }
        .header-subtitle {
            font-size: 11px;
            font-weight: 700;
            color: #b4852e;
            letter-spacing: 1px;
            margin-top: 1px;
        }

        /* ===== Data Table Rows ===== */
        .data-rows-container {
            display: flex;
            flex-direction: column;
            gap: 8px;
            position: relative;
            z-index: 2;
            margin-bottom: 12px;
        }

        .data-row {
            background: #fafcfb;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            overflow: hidden;
        }

        .data-cell {
            padding: 8px 12px;
            display: flex;
            align-items: center;
            gap: 5px;
            min-height: 38px;
        }
        .data-cell:not(:last-child) {
            border-left: 1px solid #d1d5db;
        }
        .data-cell .cell-label {
            font-size: 12px;
            font-weight: 800;
            color: #065f46;
            white-space: nowrap;
        }
        .data-cell .cell-val {
            font-size: 12.5px;
            font-weight: 700;
            color: #1e293b;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .data-cell .cell-val.ltr {
            direction: ltr;
            text-align: left;
        }

        /* ===== Info Boxes ===== */
        .info-boxes-container {
            display: flex;
            flex-direction: column;
            gap: 8px;
            position: relative;
            z-index: 2;
            margin-bottom: 12px;
        }

        .info-box {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 10px 14px;
            position: relative;
            overflow: hidden;
        }
        .info-box.deposit-box {
            background: #fffbeb;
            border-color: #fde68a;
        }
        .info-box-watermark {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);
            opacity: 0.05;
            pointer-events: none;
            white-space: nowrap;
            font-size: 28px;
            font-weight: 900;
            color: #064e3b;
        }
        .info-box-title {
            font-size: 13px;
            font-weight: 800;
            color: #064e3b;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .info-box.deposit-box .info-box-title {
            color: #92400e;
        }
        .info-box-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .info-box-list li {
            font-size: 12px;
            font-weight: 600;
            color: #374151;
            line-height: 1.7;
        }
        .info-box.deposit-box .info-box-list li {
            color: #78350f;
        }

        /* ===== Payment Logos Bar ===== */
        .payment-bar {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 0 4px;
            border-top: 1px dashed #e5e7eb;
            flex-wrap: wrap;
        }

        .pay-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 30px;
            padding: 0 12px;
            border-radius: 6px;
            font-weight: 800;
            font-size: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            border: 1px solid rgba(0,0,0,0.08);
            background: #ffffff;
        }
        .pay-pill.apple {
            color: #000000;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-weight: 700;
            font-size: 13px;
            gap: 3px;
        }
        .pay-pill.apple svg { width: 13px; height: 13px; fill: #000000; }
        .pay-pill.mada {
            color: #00843d;
            font-weight: 900;
            font-size: 12px;
            gap: 4px;
        }
        .pay-pill.mada .circle {
            width: 6px; height: 6px; border-radius: 50%; background: #00843d;
        }
        .pay-pill.stc {
            color: #4f008c;
            font-weight: 900;
            font-size: 13px;
        }
        .pay-pill.stc span { color: #00c48c; margin-left: 2px; }
        .pay-pill.tabby {
            background: #3bffc0;
            color: #111827;
            font-weight: 900;
            font-size: 13px;
        }
        .pay-pill.tamara {
            background: linear-gradient(135deg, #ffd3b6 0%, #ffaaa5 100%);
            color: #2d1810;
            font-weight: 900;
            font-size: 13px;
        }

        /* Card Footer */
        .card-meta-footer {
            margin-top: 10px;
            padding-top: 8px;
            border-top: 1px dashed #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 10px;
            color: #9ca3af;
            font-weight: 600;
            position: relative;
            z-index: 2;
        }

        /* Responsive */
        @media (max-width: 640px) {
            .card-inner { padding: 14px 14px 12px; }
            .header-title { font-size: 18px; }
            .header-logo { height: 36px; }
            .data-row { grid-template-columns: 1fr; }
            .data-cell:not(:last-child) {
                border-left: none;
                border-bottom: 1px solid #d1d5db;
            }
            .payment-bar { gap: 6px; }
            .card-meta-footer { flex-direction: column; gap: 4px; text-align: center; }
        }

        @media print {
            body { background: #ffffff; padding: 0; }
            .admin-bar { display: none !important; }
            .smart-card {
                box-shadow: none;
                border: 2px solid #c59b63;
                width: 100%;
                max-width: 100%;
            }
        /* Payment Portal Wrapper */
        .pay-portal-wrapper {
            max-width: 650px;
            margin: 20px auto 40px;
            background: #ffffff;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            border: 1.5px solid #10b981;
            direction: rtl;
            text-align: right;
        }
        .pay-portal-header {
            margin-bottom: 16px;
            border-bottom: 1px dashed #e5e7eb;
            padding-bottom: 12px;
        }
        .pay-portal-header h3 {
            font-size: 16px;
            font-weight: 800;
            color: #065f46;
            margin: 0 0 4px 0;
        }
        .pay-portal-header p {
            font-size: 12px;
            color: #6b7280;
            margin: 0;
        }
        .pay-portal-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 18px;
        }
        @media (max-width: 680px) {
            .pay-portal-grid { grid-template-columns: 1fr; }
        }
        .pay-option-card {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 12px;
            text-align: right;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
            background: #fafafa;
        }
        .pay-option-card:hover {
            border-color: #10b981;
            transform: translateY(-2px);
        }
        .pay-option-card.selected {
            border-color: #059669;
            background: #f0fdf4;
            box-shadow: 0 4px 14px rgba(5, 150, 105, 0.15);
        }
        .pay-option-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        .pay-option-badge {
            font-size: 9.5px;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 20px;
        }
        .badge-free { background: #dcfce7; color: #15803d; }
        .badge-tabby { background: #3effbf; color: #064e3b; }
        .badge-tamara { background: #ffe4d6; color: #9a3412; }
        .pay-option-radio {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid #d1d5db;
            position: relative;
        }
        .pay-option-card.selected .pay-option-radio {
            border-color: #059669;
            background: #059669;
        }
        .pay-option-card.selected .pay-option-radio::after {
            content: '';
            position: absolute;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #ffffff;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        .pay-option-title {
            font-size: 13px;
            color: #1f2937;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .brand-tabby {
            background: #3effbf;
            color: #111827;
            font-size: 10px;
            font-weight: 900;
            padding: 1px 6px;
            border-radius: 4px;
        }
        .brand-tamara {
            background: #fed7aa;
            color: #7c2d12;
            font-size: 10px;
            font-weight: 900;
            padding: 1px 6px;
            border-radius: 4px;
        }
        .pay-option-price {
            font-size: 18px;
            font-weight: 900;
            color: #065f46;
            margin-bottom: 4px;
            font-family: monospace, sans-serif;
        }
        .pay-option-price small {
            font-size: 12px;
            font-weight: 700;
        }
        .pay-option-sub {
            font-size: 11px;
            color: #4b5563;
            line-height: 1.4;
        }
        .pay-action-btn {
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            color: #ffffff;
            border: none;
            border-radius: 12px;
            padding: 14px 32px;
            font-size: 15px;
            font-weight: 900;
            width: 100%;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(16, 185, 129, 0.35);
            transition: all 0.2s ease;
        }
        .pay-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(16, 185, 129, 0.45);
        }

        /* BNPL Modal Overlay & Content */
        .bnpl-modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(4px);
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .bnpl-modal-box {
            background: #ffffff;
            border-radius: 16px;
            max-width: 440px;
            width: 100%;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            overflow: hidden;
            animation: bnplFadeIn 0.25s ease;
            text-align: right;
            direction: rtl;
        }
        @keyframes bnplFadeIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }
        .bnpl-modal-header {
            padding: 14px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .tabby-hdr { background: #3effbf; color: #064e3b; }
        .tamara-hdr { background: #fed7aa; color: #7c2d12; }
        .bnpl-close-btn {
            background: transparent;
            border: none;
            font-size: 24px;
            line-height: 1;
            cursor: pointer;
            color: inherit;
        }
        .bnpl-modal-body {
            padding: 18px 20px;
        }
        .bnpl-summary-box {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 14px;
        }
        .bnpl-summary-box.tamara-summary {
            background: #fff7ed;
            border-color: #fed7aa;
        }
        .bnpl-schedule {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px;
            margin-top: 10px;
        }
        .bnpl-step {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 8px 4px;
            text-align: center;
        }
        .bnpl-dot {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #e5e7eb;
            color: #4b5563;
            font-size: 11px;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 6px;
        }
        .bnpl-dot.active {
            background: #10b981;
            color: #ffffff;
        }
        .bnpl-dot.tamara-dot.active {
            background: #ea580c;
            color: #ffffff;
        }
        .step-title {
            font-size: 9.5px;
            color: #6b7280;
            display: block;
            margin-bottom: 2px;
        }
        .step-amount {
            font-size: 11px;
            font-weight: 800;
            color: #111827;
            font-family: monospace;
        }
    </style>
</head>
<body>

    <!-- ===== Admin Toolbar ===== -->
    <div class="admin-bar">
        <div class="brand-group">
            <img src="{{ asset('images/image.webp') }}" alt="توثيق العقود" class="brand-logo-mini" loading="lazy" decoding="async">
            <div>
                <strong style="font-size:13px; color:#ffffff;">كارت حجز الوحدة السكنية</strong>
                <span style="font-size:11px; color:#a7f3d0; margin-right:6px;">#{{ $invoice->invoice_number }}</span>
            </div>
            <span class="badge {{ $invoice->statusBadgeClass() }}" style="font-size:11px; padding:2px 8px; border-radius:6px;">
                {{ $invoice->statusLabel() }}
            </span>
        </div>

        <div class="actions">
            <button onclick="downloadCardImage()" class="btn-act download" id="btn-download">
                <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                تحميل PNG
            </button>

            <button onclick="window.print()" class="btn-act print">
                <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                طباعة
            </button>

            @php
                $cleanPhone = preg_replace('/[^0-9]/', '', $invoice->phone);
                if (str_starts_with($cleanPhone, '05')) $cleanPhone = '966' . substr($cleanPhone, 1);
                elseif (str_starts_with($cleanPhone, '01')) $cleanPhone = '20' . substr($cleanPhone, 1);
                elseif (str_starts_with($cleanPhone, '5')) $cleanPhone = '966' . $cleanPhone;

                $invoiceLink = route('invoices.public', $invoice->booking_card_token);
                $payLink  = route('booking-card.show', $invoice->booking_card_token);

                $brandTitle = $invoice->isSindi() ? 'Sindi Residence - برج داماك الجوهرة 🏢' : 'منصة توثيق العقود 📑';
                $msg = "مرحباً أستاذ/ة " . $invoice->customer_name . "،\n"
                     . "يسعدنا تأكيد حجزكم في *" . $brandTitle . "*\n\n"
                     . "🧾 *فاتورة وتفاصيل الحجز:*\n" . $invoiceLink . "\n\n";

                if ($invoice->isPending()) {
                    $msg .= "💳 *رابط اختيار وسيلة السداد (Apple Pay / تابي / تمارا):*\n" . $payLink . "\n\n";
                }
                $msg .= "شكراً لاختياركم سكننا.";
                $waUrl = "https://wa.me/" . $cleanPhone . "?text=" . urlencode($msg);
            @endphp
            <a href="{{ $waUrl }}" target="_blank" class="btn-act whatsapp">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/><path d="M12 0C5.373 0 0 5.373 0 12c0 2.625.846 5.059 2.284 7.034L.789 23.492a.5.5 0 00.613.613l4.458-1.495A11.952 11.952 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 22c-2.352 0-4.55-.758-6.336-2.065l-.442-.332-3.262 1.093 1.093-3.262-.332-.442A9.96 9.96 0 012 12C2 6.477 6.477 2 12 2s10 4.477 10 10-4.477 10-10 10z"/></svg>
                واتساب
            </a>

            <button onclick="navigator.clipboard.writeText('{{ $invoiceLink }}').then(() => alert('✅ تم نسخ رابط الفاتورة!'))" class="btn-act copy">
                نسخ رابط الفاتورة
            </button>

            <a href="{{ route('invoices.show', $invoice) }}" class="btn-act back">
                ← الرجوع
            </a>
        </div>
    </div>

    <!-- ===== The Smart Card ===== -->
    <div class="card-container">
        <div class="smart-card" id="hotel-smart-card">

            <!-- Top Accent Bar -->
            <div class="card-top-accent"></div>

            <div class="card-inner">

                <!-- Watermark -->
                <div class="watermark-bg">
                    <img src="{{ asset('images/image.webp') }}" alt="توثيق العقود" loading="lazy" decoding="async">
                </div>

                <!-- Header: Small Logo + Title -->
                <div class="header-section">
                    <img src="{{ asset('images/image.webp') }}" alt="توثيق العقود" class="header-logo" loading="lazy" decoding="async">
                    <h1 class="header-title">تفاصيل حجز الوحدة السكنية</h1>
                    <p class="header-subtitle">TAOTHEEQ AL-OQOOD PLATFORM</p>
                </div>

                <!-- ===== 3 Data Rows ===== -->
                <div class="data-rows-container">

                    <!-- Row 1 -->
                    <div class="data-row">
                        <div class="data-cell">
                            <span class="cell-label">اسم العميل:</span>
                            <span class="cell-val">{{ $invoice->customer_name }}</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">رقم هوية العميل:</span>
                            <span class="cell-val">{{ $invoice->national_id ?: '—' }}</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">رقم جوال العميل:</span>
                            <span class="cell-val ltr">{{ $invoice->phone ?: '—' }}</span>
                        </div>
                    </div>

                    <!-- Row 2 -->
                    <div class="data-row">
                        <div class="data-cell">
                            <span class="cell-label">رقم الوحدة:</span>
                            <span class="cell-val" style="color:#065f46; font-weight:800;">{{ $invoice->suite_number ?: $invoice->apartment_number }}</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">تاريخ الدخول:</span>
                            <span class="cell-val">{{ $invoice->check_in_date ? $invoice->check_in_date->format('Y-m-d') : '—' }}</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">تاريخ الخروج:</span>
                            <span class="cell-val">{{ $invoice->check_out_date ? $invoice->check_out_date->format('Y-m-d') : '—' }}</span>
                        </div>
                    </div>

                    <!-- Row 3 -->
                    <div class="data-row">
                        <div class="data-cell">
                            <span class="cell-label">المبلغ المتفق عليه:</span>
                            <span class="cell-val">{{ number_format($invoice->agreed_amount ?? $invoice->amount, 0) }} ريال</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">المبلغ المطلوب دفعه:</span>
                            <span class="cell-val" style="color:#059669; font-weight:800;">{{ number_format($invoice->amount, 0) }} ريال</span>
                        </div>
                        <div class="data-cell">
                            <span class="cell-label">المبلغ المتبقي:</span>
                            <span class="cell-val" style="color:#b91c1c; font-weight:800;">{{ number_format($invoice->remaining_amount, 0) }} ريال</span>
                        </div>
                    </div>

                </div>

                <!-- ===== Info Boxes ===== -->
                <div class="info-boxes-container">
                    <div class="info-box">
                        <div class="info-box-watermark">توثيق العقود</div>
                        <div class="info-box-title">
                            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            مواعيد الدخول والخروج:
                        </div>
                        <ul class="info-box-list">
                            <li>• وقت الدخول: الساعة ٤:٠٠ مساءً.</li>
                            <li>• وقت الخروج: الساعة ١:٠٠ ظهرًا.</li>
                        </ul>
                    </div>

                    <div class="info-box deposit-box">
                        <div class="info-box-title">
                            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            ملاحظة بخصوص التأمين:
                        </div>
                        <ul class="info-box-list">
                            @if(($invoice->deposit_amount ?? 0) > 0)
                                <li>يوجد تأمين مسترد بقيمة {{ number_format($invoice->deposit_amount, 0) }} ريال، مسترد عند المغادرة.</li>
                            @else
                                <li>لا يوجد تأمين إضافي مطلوب.</li>
                            @endif
                            <li>• في حال دفع التأمين نقدًا، يتم استرجاعه نقدًا عند تسليم الوحدة.</li>
                            <li>• في حال دفع التأمين إلكترونيًا، يتم استرجاعه خلال ٢٤ ساعة من فحص وتسليم الوحدة.</li>
                        </ul>
                    </div>
                </div>



                <!-- Footer -->
                <div class="card-meta-footer">
                    <div>رقم الفاتورة: <strong style="color:#064e3b;">{{ $invoice->invoice_number }}</strong></div>
                    <div>تم التوثيق عبر: <strong style="color:#064e3b;">منصة توثيق العقود</strong></div>
                    <div>تاريخ الإصدار: {{ $invoice->created_at->format('Y-m-d') }}</div>
                </div>

            </div>
        </div>
    </div>

    <!-- ===== Download Script ===== -->
    <script>
        function downloadCardImage() {
            const btn = document.getElementById('btn-download');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ جارٍ التوليد...';
            btn.disabled = true;

            const card = document.getElementById('hotel-smart-card');

            html2canvas(card, {
                scale: 2.5,
                useCORS: true,
                backgroundColor: '#ffffff',
                logging: false,
            }).then(canvas => {
                const link = document.createElement('a');
                link.download = 'كارت_حجز_{{ $invoice->customer_name }}_{{ $invoice->invoice_number }}.png';
                link.href = canvas.toDataURL('image/png');
                link.click();

                btn.innerHTML = originalText;
                btn.disabled = false;
            }).catch(err => {
                console.error(err);
                alert('حدث خطأ أثناء تحميل الصورة. يمكنك استخدام زر الطباعة.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            });
        }
    </script>
</body>
</html>
