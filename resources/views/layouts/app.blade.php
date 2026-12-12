<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>منصة توثيق العقود | {{ $title ?? 'لوحة التحكم' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        * { font-family: 'Cairo', sans-serif; box-sizing: border-box; }
        :root {
            --sidebar-width: 250px;
        }
        html {
            max-width: 100%;
            overflow-x: clip;
        }
        body {
            background: #f8fafc;
            color: #1e293b;
            max-width: 100%;
            overflow-x: clip;
            font-size: 13.5px;
            line-height: 1.5;
        }

        /* ===== Sidebar ===== */
        .sidebar {
            width: var(--sidebar-width);
            background: #064e3b; /* Dark emerald */
            border-left: 1px solid rgba(16, 185, 129, 0.15);
            position: fixed;
            top: 0;
            right: 0;
            height: 100vh;
            z-index: 40;
            transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }
        .sidebar::-webkit-scrollbar { width: 3px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.15); border-radius: 3px; }

        .sidebar-brand {
            padding: 16px 14px;
            border-bottom: 1px solid rgba(16, 185, 129, 0.2);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sidebar-brand-logo {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #ffffff;
            padding: 3px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
            flex-shrink: 0;
        }
        .sidebar-brand-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .sidebar-brand-text {
            overflow: hidden;
        }
        .sidebar-brand-title {
            color: #ffffff;
            font-size: 13.5px;
            font-weight: 800;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-brand-sub {
            color: #a7f3d0;
            font-size: 11px;
            font-weight: 600;
            display: block;
        }

        .sidebar-nav {
            padding: 12px 6px;
            flex: 1;
            overflow-y: auto;
        }
        .sidebar-nav-title {
            padding: 0 10px;
            font-size: 11px;
            font-weight: 800;
            color: #6ee7b7;
            opacity: 0.8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 12px 0 6px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            border-radius: 8px;
            margin: 2px 4px;
            color: #d1fae5;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.15s ease;
            text-decoration: none;
        }
        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }
        .sidebar-link.active {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.3) 0%, rgba(16, 185, 129, 0.15) 100%);
            color: #ffffff;
            font-weight: 700;
            border: 1px solid rgba(16, 185, 129, 0.35);
        }
        .sidebar-link svg {
            width: 17px;
            height: 17px;
            flex-shrink: 0;
            opacity: 0.9;
        }

        .sidebar-user {
            padding: 12px;
            border-top: 1px solid rgba(16, 185, 129, 0.2);
            background: rgba(2, 44, 34, 0.45);
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 10px;
        }

        /* ===== Main Content ===== */
        .main-content {
            margin-right: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            max-width: calc(100% - var(--sidebar-width));
            min-width: 0;
            min-height: 100vh;
            transition: margin 0.25s ease;
            display: flex;
            flex-direction: column;
        }
        .main-content > main {
            min-width: 0;
            width: 100%;
            max-width: 100%;
        }
        .overflow-x-auto {
            max-width: 100%;
            -webkit-overflow-scrolling: touch;
        }

        /* ===== Top Bar ===== */
        .topbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 30;
            box-shadow: 0 1px 2px rgba(0,0,0,0.03);
        }
        .topbar-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 20px;
        }

        /* ===== Cards (Clean, sleek, balanced - NO oversized borders) ===== */
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 18px 20px;
            min-width: 0;
            max-width: 100%;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.03);
        }
        .card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 3px 8px -1px rgba(0, 0, 0, 0.05);
        }

        /* ===== Stats Cards ===== */
        .stat-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px 18px;
            position: relative;
            overflow: hidden;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(0,0,0,0.03);
        }
        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        /* ===== Table ===== */
        .data-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .data-table thead th {
            background: #f8fafc;
            padding: 9px 12px;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            text-align: right;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .data-table thead th:first-child { border-radius: 0 8px 0 0; }
        .data-table thead th:last-child { border-radius: 8px 0 0 0; }
        .data-table tbody tr {
            transition: background 0.15s ease;
        }
        .data-table tbody tr:hover { background: #f8fafc; }
        .data-table tbody td {
            padding: 10px 12px;
            font-size: 13px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            vertical-align: middle;
        }

        /* ===== Buttons ===== */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 13px;
            transition: all 0.15s ease;
            cursor: pointer;
            border: none;
            text-decoration: none;
            line-height: 1.4;
        }
        .btn-indigo {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
        }
        .btn-indigo:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.35);
            color: #ffffff;
        }
        .btn-emerald {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
        }
        .btn-emerald:hover { transform: translateY(-1px); color: #ffffff; }
        .btn-rose {
            background: #ef4444;
            color: #ffffff;
        }
        .btn-rose:hover { background: #dc2626; color: #ffffff; }
        .btn-ghost {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }
        .btn-ghost:hover { background: #e2e8f0; color: #1e293b; }
        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
            border-radius: 6px;
            gap: 4px;
        }

        /* ===== Badges ===== */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.3;
        }
        .badge-draft { background: rgba(148,163,184,0.15); color: #64748b; }
        .badge-sent { background: rgba(99,102,241,0.12); color: #6366f1; }
        .badge-viewed { background: rgba(245,158,11,0.12); color: #d97706; }
        .badge-lessee-signed { background: rgba(6,182,212,0.12); color: #0891b2; }
        .badge-signed { background: rgba(16,185,129,0.12); color: #059669; }
        .badge-rejected { background: rgba(244,63,94,0.12); color: #e11d48; }
        .badge-cancelled { background: rgba(107,114,128,0.12); color: #6b7280; }

        /* ===== Forms ===== */
        .form-input {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            color: #1e293b;
            padding: 8px 12px;
            width: 100%;
            font-size: 13px;
            transition: all 0.15s ease;
        }
        .form-input:focus {
            outline: none;
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16,185,129,0.12);
        }
        .form-input::placeholder { color: #94a3b8; }
        .form-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            margin-bottom: 4px;
        }
        select.form-input { appearance: none; cursor: pointer; }
        textarea.form-input { resize: vertical; min-height: 70px; }

        /* ===== Alerts ===== */
        .alert {
            padding: 10px 16px;
            border-radius: 10px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 600;
        }
        .alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

        /* ===== Mobile ===== */
        .mobile-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 35; }
        @media (max-width: 1024px) {
            .sidebar { transform: translateX(100%); }
            .sidebar.open { transform: translateX(0); }
            .main-content {
                margin-right: 0;
                width: 100%;
                max-width: 100%;
            }
            .topbar-content { padding: 10px 14px; gap: 10px; }
            .card { padding: 14px; }
            .mobile-overlay.open { display: block; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <!-- Mobile Overlay -->
    <div id="mobile-overlay" class="mobile-overlay" onclick="toggleSidebar()"></div>

    <!-- Sidebar -->
    <aside id="sidebar" class="sidebar">
        <!-- Logo & Brand Header: Compact, Small Logo, Clean -->
        <div class="sidebar-brand">
            <div class="sidebar-brand-logo">
                <img src="{{ asset('images/image.webp') }}" alt="توثيق العقود" decoding="async">
            </div>
            <div class="sidebar-brand-text">
                <h2 class="sidebar-brand-title">توثيق العقود</h2>
                <span class="sidebar-brand-sub">لوحة التحكم</span>
            </div>
        </div>

        <!-- Nav Links / Sections (وتحته الأجزاء) -->
        <nav class="sidebar-nav">
            <p class="sidebar-nav-title">القائمة الرئيسية</p>

            @if(Auth::check() && Auth::user()->hasRole('admin'))
            <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                لوحة التحكم
            </a>
            @endif

            <a href="{{ route('clients.index') }}" class="sidebar-link {{ request()->routeIs('clients.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                العملاء
            </a>

            <a href="{{ route('contracts.index') }}" class="sidebar-link {{ request()->routeIs('contracts.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                العقود
            </a>

            <a href="{{ route('invoices.index') }}" class="sidebar-link {{ request()->routeIs('invoices.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                الفواتير (Telr)
            </a>

            @can('manageUsers', App\Models\Contract::class)
            <a href="{{ route('users.index') }}" class="sidebar-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                المديرين والموظفين
            </a>

            <a href="{{ route('settings.payment') }}" class="sidebar-link {{ request()->routeIs('settings.payment*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                إعدادات رسوم الدفع
            </a>

            <div class="my-3 mx-3 border-t border-emerald-400/20"></div>
            <p class="sidebar-nav-title" style="color:#a5b4fc;">بوابة مقدمي الخدمات (مستقل)</p>

            @php
                $pendingAccountsCount = \Illuminate\Support\Facades\Cache::remember('admin.pending_accounts_count', 120, function () {
                    try {
                        return \App\Models\ServiceProvider::where('approval_status', 'pending')->count();
                    } catch (\Throwable $e) {
                        return 0;
                    }
                });
                $waAlerts = app(\App\Services\WhatsAppHealthMonitorService::class)->getAdminAlertSummary();
                $invoiceAlertBadge = (int) ($waAlerts['failed_delivery_count'] ?? 0) + (int) ($waAlerts['overdue_held_count'] ?? 0);
            @endphp
            <a href="{{ route('admin.providers.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.providers.dashboard') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                <span class="flex-1">لوحة مقدمي الخدمات</span>
                @if($pendingAccountsCount > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black leading-none">{{ $pendingAccountsCount }}</span>
                @endif
            </a>

            <a href="{{ route('admin.providers.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.index', 'admin.providers.show') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                إدارة مقدمي الخدمات
            </a>

            <a href="{{ route('admin.providers.invoices.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.invoices.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
                <span class="flex-1">فواتير مقدمي الخدمات</span>
                @if($invoiceAlertBadge > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black leading-none">{{ $invoiceAlertBadge }}</span>
                @endif
            </a>

            <a href="{{ route('admin.providers.wallets.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.wallets.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                المحافظ والتحويلات
            </a>

            <a href="{{ route('admin.providers.subscription-settings.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.subscription-settings.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                الاشتراك والأسعار والتواصل
            </a>

            <a href="{{ route('admin.providers.mail.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.mail.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                إعدادات البريد و OTP
            </a>

            <a href="{{ route('admin.providers.whatsapp.index') }}" class="sidebar-link {{ request()->routeIs('admin.providers.whatsapp.*') ? 'active' : '' }}">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                <span class="flex-1">إعدادات الواتساب والتحقق</span>
                @if(!empty($waAlerts['gateway_disconnected']))
                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse shrink-0" title="بوابة الواتساب غير متصلة"></span>
                @elseif(($waAlerts['failed_delivery_count'] ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black leading-none">{{ $waAlerts['failed_delivery_count'] }}</span>
                @endif
            </a>
            @endcan

            <p class="sidebar-nav-title">روابط سريعة</p>

            <a href="{{ route('verify.index') }}" target="_blank" class="sidebar-link">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                صفحة التحقق العامة
            </a>
        </nav>

        <!-- User Info & Clear Full-Width Logout -->
        <div class="sidebar-user">
            <div class="flex items-center gap-2.5 overflow-hidden">
                <div class="w-8 h-8 rounded-full bg-emerald-400 flex items-center justify-center text-emerald-950 font-bold text-xs shrink-0">
                    {{ mb_substr(Auth::user()?->name ?? 'م', 0, 1) }}
                </div>
                <div class="overflow-hidden min-w-0 flex-1">
                    <p class="text-white text-xs font-bold leading-tight truncate">{{ Auth::user()?->name ?? 'مستخدم' }}</p>
                    <p class="text-emerald-300/75 text-[11px] truncate" dir="ltr">{{ Auth::user()?->email ?? '' }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-rose-500/20 text-rose-100 hover:bg-rose-600 hover:text-white border border-rose-400/25 text-xs font-extrabold transition cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    <span>تسجيل الخروج</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <header class="topbar">
            <div class="topbar-content">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <button onclick="toggleSidebar()" class="lg:hidden text-slate-600 hover:text-slate-800 transition shrink-0 p-1 -mr-1">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div class="min-w-0 flex-1">
                        <h1 class="text-sm sm:text-lg font-bold text-slate-800 truncate">{{ $header ?? 'لوحة التحكم' }}</h1>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 shrink-0">
                    <span class="text-xs text-slate-500 font-medium hidden md:inline">{{ now()->locale('ar')->translatedFormat('l j F Y') }}</span>
                    <span class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold max-w-[140px] truncate">
                        {{ Auth::user()?->name ?? 'مستخدم' }}
                    </span>
                    <form method="POST" action="{{ route('logout') }}" class="inline-flex">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs font-extrabold transition cursor-pointer"
                                title="تسجيل الخروج">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            <span class="hidden sm:inline">تسجيل الخروج</span>
                            <span class="sm:hidden">خروج</span>
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-3 sm:p-6 flex-1 min-w-0 w-full max-w-full">
            @if(session('success'))
                <div class="alert alert-success">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-error">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if(session('warning'))
                <div class="alert" style="background:#fffbeb; border:1px solid #fde68a; color:#92400e;">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>{{ session('warning') }}</span>
                </div>
            @endif

            @can('manageUsers', App\Models\Contract::class)
                @php
                    $waAlerts = $waAlerts ?? app(\App\Services\WhatsAppHealthMonitorService::class)->getAdminAlertSummary();
                @endphp

                <!-- Live Red Alert Banner: WhatsApp Gateway Disconnected / Offline -->
                <div id="global-wa-gateway-alert"
                     class="{{ !empty($waAlerts['gateway_disconnected']) ? '' : 'hidden' }} mb-3 rounded-xl border-2 border-rose-400 bg-rose-50 px-4 py-3 text-rose-950 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                        <span class="w-3 h-3 rounded-full bg-rose-600 animate-pulse shrink-0 mt-1 sm:mt-0"></span>
                        <div class="text-xs sm:text-[13px] leading-snug">
                            <strong class="font-black text-rose-900">تنبيه عاجل: بوابة الواتساب التلقائية غير متصلة حالياً!</strong>
                            <span id="global-wa-gateway-alert-msg" class="text-rose-800 font-semibold block sm:inline sm:mr-1">
                                {{ $waAlerts['gateway_error'] ?: 'لن تصل رموز التحقق من الحضور للعملاء حتى إعادة ربط رقم واتساب الإدارة.' }}
                            </span>
                        </div>
                    </div>
                    <a href="{{ route('admin.providers.whatsapp.index') }}" class="btn btn-rose btn-sm shrink-0 whitespace-nowrap">
                        إعادة الربط / مسح QR ←
                    </a>
                </div>

                @if(($waAlerts['failed_delivery_count'] ?? 0) > 0)
                    <div class="mb-3 rounded-xl border border-rose-300 bg-rose-50/90 px-4 py-2.5 text-rose-950 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs sm:text-[13px]">
                            <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>
                                <strong class="font-black">فشل إرسال رمز واتساب لـ {{ $waAlerts['failed_delivery_count'] }} فاتورة</strong>
                                @if(($waAlerts['pending_retry_count'] ?? 0) > 0)
                                    <span class="text-rose-800 font-semibold">({{ $waAlerts['pending_retry_count'] }} مجدولة لإعادة المحاولة التلقائية)</span>
                                @endif
                            </span>
                        </div>
                        <a href="{{ route('admin.providers.invoices.index', ['attendance_status' => 'failed_delivery']) }}" class="btn btn-rose btn-sm shrink-0 whitespace-nowrap">
                            مراجعة وإعادة الإرسال ←
                        </a>
                    </div>
                @endif

                @if(($waAlerts['overdue_held_count'] ?? 0) > 0)
                    <div class="mb-3 rounded-xl border border-amber-400 bg-amber-50 px-4 py-2.5 text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs sm:text-[13px]">
                            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>
                                <strong class="font-black">مبالغ معلقة متأخرة (+{{ $waAlerts['overdue_held_hours'] }} ساعة):</strong>
                                <span class="font-bold">{{ $waAlerts['overdue_held_count'] }} فاتورة بإجمالي {{ number_format((float) $waAlerts['overdue_held_amount'], 2) }} ر.س بانتظار الحسم</span>
                            </span>
                        </div>
                        <a href="{{ route('admin.providers.invoices.index', ['attendance_status' => 'overdue_held']) }}" class="btn btn-ghost btn-sm border-amber-300 bg-white text-amber-950 shrink-0 whitespace-nowrap">
                            متابعة وحسم المتأخرة ←
                        </a>
                    </div>
                @endif
            @endcan

            <div id="thiqa-page-skeleton" class="hidden" aria-hidden="true">
                <x-skeleton variant="page" :rows="5" />
            </div>
            <div id="thiqa-page-content">
                {{ $slot }}
            </div>
        </main>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('mobile-overlay').classList.toggle('open');
        }
    </script>
    @can('manageUsers', App\Models\Contract::class)
        @if(!request()->routeIs('admin.providers.whatsapp.*'))
            <script>
                (function () {
                    const STORAGE_KEY = 'thiqa_wa_health_last_check';
                    const now = Date.now();
                    const lastCheck = parseInt(sessionStorage.getItem(STORAGE_KEY) || '0', 10);
                    if (lastCheck && (now - lastCheck) < 45000) return;
                    sessionStorage.setItem(STORAGE_KEY, String(now));

                    fetch(@json(route('admin.providers.whatsapp.bridge-status')), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    })
                        .then((r) => r.ok ? r.json() : null)
                        .then((data) => {
                            const banner = document.getElementById('global-wa-gateway-alert');
                            const msgEl = document.getElementById('global-wa-gateway-alert-msg');
                            if (!banner || !data) return;
                            if (!data.online || data.state !== 'connected') {
                                if (msgEl && data.last_error) msgEl.textContent = data.last_error;
                                banner.classList.remove('hidden');
                            } else {
                                banner.classList.add('hidden');
                            }
                        })
                        .catch(() => {});
                })();
            </script>
        @endif
    @endcan
    @stack('scripts')
</body>
</html>
