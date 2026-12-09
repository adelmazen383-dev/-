<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'لوحة مقدم الخدمة' }} | بوابة مقدمي الخدمات</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        * { font-family: 'Cairo', sans-serif; box-sizing: border-box; }
        html {
            max-width: 100%;
            overflow-x: clip;
        }
        body {
            background: #f1f5f9;
            color: #0f172a;
            max-width: 100%;
            overflow-x: clip;
            font-size: 13.5px;
        }
        .p-sidebar {
            width: 256px;
            background: linear-gradient(180deg, #064e3b 0%, #022c22 100%);
            border-left: 1px solid rgba(16, 185, 129, 0.2);
            position: fixed;
            top: 0;
            right: 0;
            height: 100vh;
            z-index: 40;
            display: flex;
            flex-direction: column;
            transition: transform 0.25s ease;
        }
        .p-nav-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            margin: 3px 10px;
            border-radius: 10px;
            color: #d1fae5;
            font-weight: 700;
            font-size: 13.5px;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .p-nav-link:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff;
        }
        .p-nav-link.active {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
        }
        .p-main {
            margin-right: 256px;
            width: calc(100% - 256px);
            max-width: calc(100% - 256px);
            min-width: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .p-main > main {
            min-width: 0;
            max-width: 100%;
        }
        .p-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 18px;
            min-width: 0;
            max-width: 100%;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .overflow-x-auto {
            max-width: 100%;
            -webkit-overflow-scrolling: touch;
        }
        .p-input {
            width: 100%;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 9px 12px;
            font-size: 13.5px;
            color: #0f172a;
        }
        .p-input:focus {
            outline: none;
            border-color: #059669;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.16);
        }
        .p-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 35;
        }
        .p-bottom-nav {
            display: none;
        }
        @media (max-width: 1024px) {
            .p-sidebar { transform: translateX(100%); }
            .p-sidebar.open { transform: translateX(0); }
            .p-overlay.open { display: block; }
            .p-main {
                margin-right: 0;
                width: 100%;
                max-width: 100%;
                padding-bottom: 76px;
            }
            .p-card { padding: 14px; }
            .p-bottom-nav {
                display: grid;
                grid-template-columns: repeat(5, 1fr);
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                background: #ffffff;
                border-top: 1px solid #e2e8f0;
                z-index: 30;
                padding: 6px 4px calc(6px + env(safe-area-inset-bottom));
                box-shadow: 0 -4px 16px rgba(15, 23, 42, 0.06);
            }
        }
    </style>
    @stack('styles')
</head>
<body>
    @php
        $authProvider = Auth::guard('provider')->user();
        $isSubscribed = $authProvider && $authProvider->hasActiveSubscription();
        $isApproved   = $authProvider && $authProvider->isAccountApproved();
        $canOperate   = $authProvider && $authProvider->canOperate();
        $upcoming48hAppointments = $authProvider ? $authProvider->upcomingRemindersWithin48Hours() : collect();
        $upcoming48hCount = $upcoming48hAppointments->count();
    @endphp

    <div id="p-overlay" class="p-overlay" onclick="toggleProviderSidebar()"></div>

    <aside id="p-sidebar" class="p-sidebar">
        <div class="p-4 border-b border-emerald-400/20 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-white border border-emerald-400/30 flex items-center justify-center p-1 shrink-0 shadow">
                <img src="{{ asset('images/image.webp') }}" alt="منصة ثقة" decoding="async" class="w-full h-full object-contain">
            </div>
            <div class="overflow-hidden">
                <div class="text-white font-extrabold text-sm truncate">{{ $authProvider?->business_name ?? 'مقدم خدمة' }}</div>
                <div class="text-emerald-300 text-[11px] font-semibold truncate">منصة ثقة · {{ $authProvider?->service_type_label }}</div>
            </div>
        </div>

        <nav class="flex-1 py-3 overflow-y-auto">
            <div class="px-4 text-[10.5px] font-bold text-emerald-300/80 mb-2">لوحة مقدم الخدمة</div>

            <a href="{{ route('provider.dashboard') }}" class="p-nav-link {{ request()->routeIs('provider.dashboard') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                الرئيسية
            </a>

            <a href="{{ route('provider.invoices.index') }}" class="p-nav-link {{ request()->routeIs('provider.invoices.index', 'provider.invoices.show') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                فواتيري
            </a>

            @if($canOperate)
                <a href="{{ route('provider.invoices.create') }}" class="p-nav-link {{ request()->routeIs('provider.invoices.create') ? 'active' : '' }}">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    إنشاء فاتورة جديدة
                </a>
            @else
                <a href="{{ $isApproved ? route('provider.subscription') : route('provider.dashboard') }}" class="p-nav-link opacity-75" title="{{ $isApproved ? 'يتطلب اشتراكاً نشطاً' : 'بانتظار اعتماد الحساب من الإدارة' }}">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    {{ ! $isApproved ? 'إنشاء فاتورة (بانتظار الاعتماد)' : 'إنشاء فاتورة (يتطلب اشتراك)' }}
                </a>
            @endif

            @if($authProvider?->isServicedSuites())
                <a href="{{ route('provider.contracts.index') }}" class="p-nav-link {{ request()->routeIs('provider.contracts.*') ? 'active' : '' }}">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    العقود الإلكترونية
                </a>
            @endif

            <a href="{{ route('provider.appointments.index') }}" class="p-nav-link {{ request()->routeIs('provider.appointments.*') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="flex-1">مواعيدي</span>
                @if($upcoming48hCount > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black leading-none">{{ $upcoming48hCount }}</span>
                @endif
            </a>

            <a href="{{ route('provider.subscription') }}" class="p-nav-link {{ request()->routeIs('provider.subscription') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                باقات الاشتراك
            </a>

            <a href="{{ route('provider.wallet') }}" class="p-nav-link {{ request()->routeIs('provider.wallet') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                محفظتي والتحويلات
            </a>

            <a href="{{ route('provider.profile') }}" class="p-nav-link {{ request()->routeIs('provider.profile') ? 'active' : '' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                حسابي والاشتراك
            </a>
        </nav>

        <div class="p-3 border-t border-white/10 bg-black/20 space-y-2.5">
            <div class="overflow-hidden">
                <div class="text-white text-xs font-bold truncate">{{ $authProvider?->name }}</div>
                <div class="text-slate-400 text-[10.5px] truncate" dir="ltr">{{ $authProvider?->email }}</div>
            </div>
            <form method="POST" action="{{ route('provider.logout') }}">
                @csrf
                <button type="submit" class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-rose-500/20 text-rose-200 hover:bg-rose-600 hover:text-white text-xs font-extrabold transition">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    تسجيل الخروج
                </button>
            </form>
        </div>
    </aside>

    <div class="p-main">
        <header class="sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-slate-200 px-4 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" onclick="toggleProviderSidebar()" aria-label="القائمة" class="lg:hidden p-2 rounded-lg bg-slate-100 text-slate-700">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-base sm:text-lg font-black text-slate-900 truncate">{{ $header ?? 'لوحة مقدم الخدمة' }}</h1>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @if(! $isApproved)
                    <span class="hidden sm:inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold">
                        {{ $authProvider?->approvalStatusLabel() }}
                    </span>
                @elseif($authProvider?->isOnFreeTrial())
                    <a href="{{ route('provider.subscription') }}" class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-50 hover:bg-sky-100 border border-sky-200 text-sky-800 text-xs font-bold transition">
                        فترة تجريبية مجانية ({{ $authProvider->subscriptionDaysRemaining() }} يوم)
                    </a>
                @elseif($isSubscribed)
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                        اشتراك نشط ({{ $authProvider->subscriptionDaysRemaining() }} يوم)
                    </span>
                @else
                    <a href="{{ route('provider.subscription') }}" class="hidden sm:inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 hover:bg-amber-100 text-[11px] font-bold">
                        {{ $authProvider?->subscriptionStatusLabel() }}
                    </a>
                @endif
                @if($upcoming48hCount > 0)
                    <button type="button"
                            onclick="openAppointmentsReminderModal()"
                            class="relative inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-900 text-xs font-extrabold transition"
                            title="لديك {{ $upcoming48hCount }} موعد قريب خلال 48 ساعة">
                        <svg class="w-4 h-4 shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <span class="hidden sm:inline">مواعيدي</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-[10px] font-black leading-none">{{ $upcoming48hCount }}</span>
                    </button>
                @else
                    <a href="{{ route('provider.appointments.index') }}"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-slate-50 hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-800 text-xs font-bold transition"
                       title="مواعيدي">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="hidden sm:inline">مواعيدي</span>
                    </a>
                @endif
                <a href="{{ route('provider.wallet') }}" class="inline-flex items-center gap-1 px-2.5 sm:px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-800 text-xs font-extrabold">
                    {{ number_format((float) ($authProvider?->wallet_balance ?? 0), 2) }} ر.س
                </a>
                <form method="POST" action="{{ route('provider.logout') }}" class="inline-flex">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs font-extrabold transition"
                            title="تسجيل الخروج">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        <span class="hidden sm:inline">تسجيل الخروج</span>
                        <span class="sm:hidden">خروج</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="p-3 sm:p-6 flex-1 min-w-0 max-w-6xl w-full mx-auto">
            @if(session('success'))
                <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm font-bold">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="mb-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm font-bold">
                    {{ session('error') }}
                </div>
            @endif
            @if(session('warning'))
                <div class="mb-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm font-bold">
                    {{ session('warning') }}
                </div>
            @endif

            @if($upcoming48hCount > 0)
                <div id="appointments-48h-banner" class="mb-4 rounded-xl bg-amber-50 border border-amber-300 border-r-4 border-r-amber-500 p-3.5 shadow-xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-amber-200/80">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-7 h-7 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                            </span>
                            <div class="min-w-0">
                                <div class="text-xs sm:text-sm font-black text-amber-950">
                                    تذكير: لديك {{ $upcoming48hCount === 1 ? 'موعد قريب' : $upcoming48hCount . ' مواعيد قريبة' }} خلال الـ 48 ساعة القادمة
                                </div>
                            </div>
                        </div>
                        <a href="{{ route('provider.appointments.index') }}" class="text-xs font-extrabold text-amber-900 hover:text-amber-950 underline shrink-0">
                            إدارة مواعيدي
                        </a>
                    </div>

                    <div class="space-y-2">
                        @foreach($upcoming48hAppointments as $rem)
                            <div class="rounded-lg bg-white/90 border {{ $rem->isUrgent() ? 'border-rose-300' : 'border-amber-200' }} px-3 py-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-xs sm:text-sm font-black text-slate-900">{{ $rem->title }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10.5px] font-black {{ $rem->isUrgent() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900' }}">
                                            {{ $rem->remainingLabel() }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11.5px] text-slate-600 mt-0.5">
                                        <strong class="text-emerald-900">{{ $rem->formattedDateTime() }}</strong>
                                        @if($rem->customer_name) <span>العميل: {{ $rem->customer_name }}</span> @endif
                                        @if($rem->customer_phone) <a href="tel:{{ $rem->customer_phone }}" class="text-emerald-700 font-bold hover:underline" dir="ltr">{{ $rem->customer_phone }}</a> @endif
                                        @if($rem->location) <span>{{ $rem->location }}</span> @endif
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('provider.appointments.complete', $rem) }}" class="shrink-0">
                                    @csrf
                                    <button type="submit" class="w-full sm:w-auto px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-extrabold transition">
                                        تم الموعد
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div id="thiqa-page-skeleton" class="hidden" aria-hidden="true">
                <x-skeleton variant="page" :rows="4" />
            </div>
            <div id="thiqa-page-content">
                @yield('content')
            </div>
        </main>
    </div>

    <!-- Mobile Bottom Tab Bar -->
    <nav class="p-bottom-nav">
        <a href="{{ route('provider.dashboard') }}" class="flex flex-col items-center justify-center py-1 text-[10.5px] font-bold {{ request()->routeIs('provider.dashboard') ? 'text-emerald-700' : 'text-slate-500' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            الرئيسية
        </a>
        <a href="{{ route('provider.invoices.index') }}" class="flex flex-col items-center justify-center py-1 text-[10.5px] font-bold {{ request()->routeIs('provider.invoices.index', 'provider.invoices.show') ? 'text-emerald-700' : 'text-slate-500' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            فواتيري
        </a>
        <a href="{{ $canOperate ? route('provider.invoices.create') : ($isApproved ? route('provider.subscription') : route('provider.dashboard')) }}" class="flex flex-col items-center justify-center py-1 text-[10.5px] font-extrabold {{ $canOperate ? 'text-emerald-700' : 'text-amber-700' }}">
            <span class="w-9 h-9 -mt-4 rounded-full {{ $canOperate ? 'bg-emerald-600 text-white shadow-lg' : 'bg-slate-300 text-slate-600' }} flex items-center justify-center">
                @if($canOperate)
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                @else
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                @endif
            </span>
            جديدة
        </a>
        <a href="{{ route('provider.wallet') }}" class="flex flex-col items-center justify-center py-1 text-[10.5px] font-bold {{ request()->routeIs('provider.wallet') ? 'text-emerald-700' : 'text-slate-500' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            المحفظة
        </a>
        <a href="{{ route('provider.profile') }}" class="flex flex-col items-center justify-center py-1 text-[10.5px] font-bold {{ request()->routeIs('provider.profile') ? 'text-emerald-700' : 'text-slate-500' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            حسابي
        </a>
    </nav>

    @if($upcoming48hCount > 0)
        <!-- Automatic In-App Reminder Popup Modal (Shows on every fresh website visit within 48h of an appointment) -->
        <div id="appointments-reminder-modal"
             class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4"
             role="dialog" aria-modal="true" aria-labelledby="appt-modal-title">
            <div class="bg-white rounded-2xl border border-amber-200 shadow-2xl max-w-lg w-full overflow-hidden">
                <div class="bg-[#064e3b] text-white px-5 py-4 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-9 h-9 rounded-xl bg-amber-400 text-slate-950 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        </span>
                        <div class="min-w-0">
                            <h3 id="appt-modal-title" class="text-sm sm:text-base font-black">تذكير بمواعيدك خلال 48 ساعة</h3>
                            <p class="text-[11px] text-emerald-200">لا تنسَ المواعيد القريبة المسجّلة في جدولك</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeAppointmentsReminderModal()" aria-label="إغلاق"
                            class="text-emerald-200 hover:text-white text-xl leading-none px-2 py-1">
                        &times;
                    </button>
                </div>

                <div class="p-4 sm:p-5 space-y-2.5 max-h-[60vh] overflow-y-auto">
                    @foreach($upcoming48hAppointments as $rem)
                        <div class="rounded-xl border {{ $rem->isUrgent() ? 'border-rose-300 bg-rose-50/50' : 'border-amber-200 bg-amber-50/40' }} p-3.5 space-y-1">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-sm font-black text-slate-900">{{ $rem->title }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black {{ $rem->isUrgent() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900' }}">
                                    {{ $rem->remainingLabel() }}
                                </span>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-900">{{ $rem->formattedDateTime() }}</div>
                            @if($rem->customer_name || $rem->customer_phone || $rem->location)
                                <div class="text-xs text-slate-600 flex flex-wrap gap-x-3 gap-y-0.5 pt-0.5">
                                    @if($rem->customer_name) <span>العميل: <strong>{{ $rem->customer_name }}</strong></span> @endif
                                    @if($rem->customer_phone) <a href="tel:{{ $rem->customer_phone }}" class="text-emerald-700 font-bold" dir="ltr">{{ $rem->customer_phone }}</a> @endif
                                    @if($rem->location) <span>الموقع: {{ $rem->location }}</span> @endif
                                </div>
                            @endif
                            @if($rem->notes)
                                <p class="text-[11.5px] text-slate-600 pt-1">{{ $rem->notes }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('provider.appointments.index') }}"
                       class="px-4 py-2 rounded-xl bg-[#064e3b] hover:bg-emerald-900 text-white text-xs font-extrabold transition">
                        فتح صفحة مواعيدي
                    </a>
                    <button type="button" onclick="closeAppointmentsReminderModal()"
                            class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-extrabold transition">
                        فهمت، إغلاق التنبيه
                    </button>
                </div>
            </div>
        </div>
    @endif

    <script>
        function toggleProviderSidebar() {
            document.getElementById('p-sidebar').classList.toggle('open');
            document.getElementById('p-overlay').classList.toggle('open');
        }
    </script>
    @if($upcoming48hCount > 0)
        <script>
            function openAppointmentsReminderModal() {
                const modal = document.getElementById('appointments-reminder-modal');
                if (modal) modal.classList.remove('hidden');
            }

            function closeAppointmentsReminderModal() {
                const modal = document.getElementById('appointments-reminder-modal');
                if (modal) modal.classList.add('hidden');
                try {
                    const key = modal?.dataset?.sessionKey;
                    if (key) sessionStorage.setItem(key, '1');
                } catch (e) {}
            }

            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('appointments-reminder-modal');
                if (!modal) return;
                const sessionKey = 'thiqa_appt_rem_{{ $upcoming48hAppointments->pluck("id")->implode("_") }}';
                modal.dataset.sessionKey = sessionKey;
                try {
                    if (!sessionStorage.getItem(sessionKey)) {
                        modal.classList.remove('hidden');
                    }
                } catch (e) {
                    modal.classList.remove('hidden');
                }
            });
        </script>
    @endif
    @stack('scripts')
</body>
</html>
