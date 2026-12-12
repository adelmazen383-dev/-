<x-app-layout>
    <x-slot name="header">بوابة الواتساب التلقائية — رموز التحقق من الحضور</x-slot>

    <div class="max-w-5xl mx-auto space-y-5">
        <!-- Live Built-in Self-Hosted WhatsApp QR Connection Panel -->
        <div id="wa-local-bridge-panel" class="card border-2 border-emerald-300 bg-emerald-50/30">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 mb-4 border-b border-emerald-200/80">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-sm sm:text-base font-black text-emerald-950">ربط واتساب الإدارة بالمسح الضوئي (QR Code)</h2>
                        <span id="wa-bridge-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-slate-200 text-slate-700">
                            جارٍ فحص حالة البوابة...
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        امسح رمز QR مرة واحدة فقط من جوال الإدارة، وبعدها يُرسل النظام تلقائياً رمز التحقق المكون من 6 أرقام لواتساب العميل فور إصدار أي فاتورة بدون تدخل بشري.
                    </p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="pollLocalBridgeStatus()" class="btn btn-ghost btn-sm">تحديث الحالة</button>
                    <button type="button" id="wa-bridge-connect-btn" onclick="triggerBridgeConnect()" class="btn btn-emerald btn-sm hidden">
                        توليد رمز QR جديد
                    </button>
                    <button type="button" id="wa-bridge-logout-btn" onclick="triggerBridgeLogout()" class="btn btn-rose btn-sm hidden">
                        فصل الرقم / تغيير الرقم
                    </button>
                </div>
            </div>

            <!-- State: Connected -->
            <div id="wa-state-connected" class="hidden rounded-xl bg-white border border-emerald-300 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="w-11 h-11 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <div>
                        <div class="text-sm font-black text-emerald-950">واتساب الإدارة متصل بنجاح وجاهز للإرسال التلقائي الفوري!</div>
                        <div class="text-xs text-slate-600 mt-0.5">
                            الرقم المرتبط: <strong id="wa-connected-phone" class="font-mono text-emerald-800" dir="ltr">—</strong>
                            <span id="wa-connected-name" class="text-slate-500"></span>
                        </div>
                    </div>
                </div>
                <span class="text-xs font-extrabold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-1.5 text-center">
                    الإرسال التلقائي يعمل الآن
                </span>
            </div>

            <!-- State: QR Ready -->
            <div id="wa-state-qr" class="hidden rounded-xl bg-white border border-emerald-200 p-5 flex flex-col md:flex-row items-center gap-6">
                <div class="p-3 rounded-2xl bg-white border-2 border-emerald-600 shadow-sm shrink-0">
                    <img id="wa-qr-img" src="" alt="WhatsApp QR Code" class="w-56 h-56 object-contain">
                </div>
                <div class="space-y-2.5 text-xs sm:text-sm text-slate-700">
                    <div class="text-base font-black text-slate-900">امسح رمز QR من تطبيق واتساب الآن:</div>
                    <ol class="list-decimal list-inside space-y-1.5 font-semibold text-slate-700 leading-relaxed">
                        <li>افتح تطبيق <strong>واتساب</strong> على جوال الإدارة.</li>
                        <li>اضغط على القائمة (⋮) أو <strong>الإعدادات</strong> ← <strong>الأجهزة المرتبطة (Linked Devices)</strong>.</li>
                        <li>اضغط <strong>ربط جهاز (Link a Device)</strong> ووجّه الكاميرا نحو الرمز الظاهر.</li>
                    </ol>
                    <p class="text-[11.5px] text-emerald-800 font-bold pt-1">
                        بمجرد المسح سيتحدث المؤشر تلقائياً خلال ثوانٍ إلى «متصل» دون الحاجة لإعادة تحميل الصفحة.
                    </p>
                </div>
            </div>

            <!-- State: Connecting / Starting -->
            <div id="wa-state-connecting" class="hidden rounded-xl bg-white border border-slate-200 p-5 text-center space-y-2">
                <div class="text-sm font-black text-slate-800">جارٍ الاتصال بخادم واتساب وتوليد رمز QR...</div>
                <div id="wa-connecting-msg" class="text-xs text-slate-500">يرجى الانتظار بضع ثوانٍ، يتم التحديث تلقائياً.</div>
            </div>

            <!-- State: Offline / Error -->
            <div id="wa-state-offline" class="hidden rounded-xl bg-amber-50 border border-amber-300 p-4 space-y-2 text-xs text-amber-950">
                <div class="font-black text-sm">بوابة الواتساب غير مشغّلة حالياً</div>
                <div id="wa-offline-msg" class="font-semibold text-amber-900"></div>
                <div class="pt-1 space-y-1 text-slate-700">
                    <div class="font-bold">لتشغيل البوابة على جهازك محلياً:</div>
                    <pre class="p-2.5 rounded-lg bg-slate-900 text-emerald-300 font-mono text-[11.5px] overflow-x-auto" dir="ltr">cd whatsapp-gateway && npm start</pre>
                    <div class="font-bold pt-1">وعلى السيرفر (VPS) تعمل دائماً في الخلفية عبر PM2:</div>
                    <pre class="p-2.5 rounded-lg bg-slate-900 text-emerald-300 font-mono text-[11.5px] overflow-x-auto" dir="ltr">cd whatsapp-gateway && pm2 start ecosystem.config.cjs && pm2 save</pre>
                </div>
            </div>
        </div>

        <!-- Test Send Card -->
        <div class="card">
            <h3 class="text-sm font-black text-slate-900 mb-1.5">اختبار إرسال رسالة واتساب الآن</h3>
            <p class="text-xs text-slate-500 mb-3">
                أدخل رقم جوال سعودي للتجربة (مثال: <code>05xxxxxxxx</code> أو <code>9665xxxxxxxx</code>) للتأكد من وصول الرسالة مباشرة.
            </p>
            <form method="POST" action="{{ route('admin.providers.whatsapp.test') }}" class="flex flex-col sm:flex-row gap-2.5">
                @csrf
                <input type="tel" name="test_phone" required class="form-input flex-1 font-mono" placeholder="05xxxxxxxx" dir="ltr">
                <button type="submit" class="btn btn-indigo shrink-0">إرسال رسالة اختبار الآن</button>
            </form>
        </div>

        <!-- Message Template & Gateway Settings -->
        <div class="card">
            <h3 class="text-sm font-black text-slate-900 mb-4">نص رسالة رمز التحقق وإعدادات البوابة</h3>

            <form method="POST" action="{{ route('admin.providers.whatsapp.save') }}" class="space-y-4">
                @csrf

                <div class="rounded-lg bg-emerald-50/70 border border-emerald-200 px-3.5 py-2.5 text-xs text-emerald-950 font-semibold">
                    النظام مضبوط حصرياً لأرقام الجوال السعودية (<strong>+966 / 05xxxxxxxx</strong>) مع تحويل تلقائي للأرقام العربية والإنجليزية.
                </div>

                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5 flex-wrap">
                        <label class="form-label mb-0">نص رسالة رمز التحقق التلقائية للعميل</label>
                        <button type="button" onclick="resetWaTemplate()" class="text-xs font-bold text-indigo-700 hover:underline cursor-pointer">
                            استعادة النص الافتراضي
                        </button>
                    </div>
                    <textarea name="message_template" id="wa_message_template" rows="6" class="form-input leading-relaxed">{{ old('message_template', $wa['message_template']) }}</textarea>
                    <div class="flex flex-wrap items-center gap-1.5 mt-2 text-[11px] text-slate-600">
                        <span class="font-bold">المتغيرات المتاحة:</span>
                        <code class="px-1.5 py-0.5 rounded bg-slate-100 font-mono">{customer_name}</code>
                        <code class="px-1.5 py-0.5 rounded bg-slate-100 font-mono">{provider_name}</code>
                        <code class="px-1.5 py-0.5 rounded bg-slate-100 font-mono">{invoice_number}</code>
                        <code class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 font-mono font-bold">{code}</code>
                        <code class="px-1.5 py-0.5 rounded bg-slate-100 font-mono">{amount}</code>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 pt-1">
                    <div>
                        <label class="form-label">بريد تنبيهات الإدارة الفورية (اختياري)</label>
                        <input type="email" name="alert_email" value="{{ old('alert_email', $wa['alert_email'] ?? '') }}"
                               class="form-input font-mono" placeholder="admin@thiqa.me (الافتراضي: بريد كل المدراء النشطين)" dir="ltr">
                        <p class="text-[11px] text-slate-500 mt-1">يُرسل إليه تنبيه تلقائي فور انقطاع البوابة أو فشل إرسال أي رمز بعد المحاولات التلقائية.</p>
                        @error('alert_email') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="form-label">مهلة تنبيه المبالغ المعلقة المتأخرة (بالساعات)</label>
                        <input type="number" name="overdue_held_hours" min="1" max="720"
                               value="{{ old('overdue_held_hours', $wa['overdue_held_hours'] ?? 48) }}"
                               class="form-input font-mono" dir="ltr">
                        <p class="text-[11px] text-slate-500 mt-1">أي فاتورة مدفوعة يظل مبلغها معلقاً أكثر من هذه المدة تظهر في «المبالغ المعلقة المتأخرة» لحسمها (الافتراضي: 48 ساعة).</p>
                        @error('overdue_held_hours') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <details class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                    <summary class="text-xs font-extrabold text-slate-700 cursor-pointer select-none">
                        إعدادات الربط المتقدمة للبوابة (تعمل تلقائياً بالقيم الافتراضية)
                    </summary>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3 pt-3 border-t border-slate-200/80">
                        <div>
                            <label class="form-label">عنوان البوابة المحلي (Gateway URL)</label>
                            <input type="url" name="local_bridge_url" value="{{ old('local_bridge_url', $wa['local_bridge_url']) }}"
                                   class="form-input font-mono bg-white" placeholder="http://127.0.0.1:3001" dir="ltr">
                            @error('local_bridge_url') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="form-label">المفتاح السري (اختياري — يُقرأ تلقائياً)</label>
                            <input type="password" name="local_bridge_secret" class="form-input font-mono bg-white"
                                   placeholder="{{ $wa['has_local_bridge_secret'] ? 'مضبوط تلقائياً (اتركه فارغاً للإبقاء)' : 'يُقرأ تلقائياً عند تشغيل البوابة' }}" dir="ltr">
                        </div>
                    </div>
                </details>

                <div class="flex items-center gap-3 pt-1">
                    <button type="submit" class="btn btn-emerald">حفظ الإعدادات</button>
                </div>
            </form>
        </div>

        <!-- Automated WhatsApp Delivery Log -->
        <div class="card p-0 overflow-hidden">
            <div class="p-4 border-b border-slate-100">
                <h3 class="text-sm font-black text-slate-900">سجل إرسال رسائل الواتساب التلقائية</h3>
                <p class="text-[11.5px] text-slate-500 mt-0.5">
                    يتابع حالة كل رسالة تحقق تم إرسالها تلقائياً للعملاء فور إصدار الفواتير (مع إخفاء الرمز السري حفاظاً على الخصوصية والأمان).
                </p>
            </div>

            @if($logs->isEmpty())
                <div class="p-8 text-center text-xs text-slate-400">
                    لا توجد رسائل واتساب مسجلة حتى الآن.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الوقت</th>
                                <th>الفاتورة / مقدم الخدمة</th>
                                <th>رقم واتساب العميل</th>
                                <th>الحالة</th>
                                <th>المرجع / التفاصيل</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($logs as $log)
                                <tr>
                                    <td class="text-xs text-slate-500 whitespace-nowrap" dir="ltr">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                                    <td class="text-xs">
                                        @if($log->invoice)
                                            <a href="{{ route('admin.providers.invoices.show', $log->invoice) }}" class="font-mono font-extrabold text-indigo-700 hover:underline">
                                                {{ $log->invoice->invoice_number }}
                                            </a>
                                            <div class="text-[11px] text-slate-500">{{ $log->provider?->business_name }}</div>
                                        @else
                                            <span class="font-bold text-slate-700">رسالة اختبار إدارية</span>
                                        @endif
                                        <div class="text-[10.5px] text-slate-400">{{ $log->triggeredByLabel() }}</div>
                                    </td>
                                    <td class="font-mono text-xs font-bold text-slate-800 whitespace-nowrap" dir="ltr">{{ $log->recipient_phone }}</td>
                                    <td class="whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $log->status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                            {{ $log->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="text-xs max-w-md">
                                        @if($log->error_message)
                                            <div class="text-rose-700 font-bold break-words">{{ $log->error_message }}</div>
                                        @elseif($log->provider_message_id)
                                            <span class="font-mono text-[11px] text-slate-500" dir="ltr">ID: {{ $log->provider_message_id }}</span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if(method_exists($logs, 'links'))
                    <div class="p-4 border-t border-slate-100">{{ $logs->links() }}</div>
                @endif
            @endif
        </div>
    </div>

    @push('scripts')
    <script>
        const defaultWaTemplate = @json($defaultTemplate);
        const waBridgeStatusUrl = @json(route('admin.providers.whatsapp.bridge-status'));
        const waBridgeConnectUrl = @json(route('admin.providers.whatsapp.bridge-connect'));
        const waBridgeLogoutUrl = @json(route('admin.providers.whatsapp.bridge-logout'));
        const waCsrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        let waPollTimer = null;

        function resetWaTemplate() {
            const el = document.getElementById('wa_message_template');
            if (el) el.value = defaultWaTemplate;
        }

        function setBridgeView(data) {
            const badge = document.getElementById('wa-bridge-badge');
            const stConnected = document.getElementById('wa-state-connected');
            const stQr = document.getElementById('wa-state-qr');
            const stConnecting = document.getElementById('wa-state-connecting');
            const stOffline = document.getElementById('wa-state-offline');
            const btnConnect = document.getElementById('wa-bridge-connect-btn');
            const btnLogout = document.getElementById('wa-bridge-logout-btn');
            const globalBanner = document.getElementById('global-wa-gateway-alert');
            const globalMsg = document.getElementById('global-wa-gateway-alert-msg');

            [stConnected, stQr, stConnecting, stOffline].forEach((el) => el?.classList.add('hidden'));
            btnConnect?.classList.add('hidden');
            btnLogout?.classList.add('hidden');

            if (globalBanner) {
                if (data && data.online && data.state === 'connected') {
                    globalBanner.classList.add('hidden');
                } else {
                    if (globalMsg && data && data.last_error) globalMsg.textContent = data.last_error;
                    globalBanner.classList.remove('hidden');
                }
            }

            if (!data || !data.online) {
                if (badge) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-rose-100 text-rose-800';
                    badge.textContent = 'متوقفة (Offline)';
                }
                const msgEl = document.getElementById('wa-offline-msg');
                if (msgEl) msgEl.textContent = (data && data.last_error) ? data.last_error : 'تعذر الاتصال بخدمة بوابة الواتساب.';
                stOffline?.classList.remove('hidden');
                return;
            }

            if (data.state === 'connected') {
                if (badge) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-100 text-emerald-800';
                    badge.textContent = 'متصل وجاهز ✓';
                }
                const phoneEl = document.getElementById('wa-connected-phone');
                const nameEl = document.getElementById('wa-connected-name');
                if (phoneEl) phoneEl.textContent = data.connected_phone ? ('+' + data.connected_phone) : 'رقم الإدارة المرتبط';
                if (nameEl) nameEl.textContent = data.connected_name ? (' (' + data.connected_name + ')') : '';
                stConnected?.classList.remove('hidden');
                btnLogout?.classList.remove('hidden');
                return;
            }

            if (data.state === 'qr_ready' && data.qr_data_url) {
                if (badge) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-950';
                    badge.textContent = 'بانتظار مسح رمز QR';
                }
                const imgEl = document.getElementById('wa-qr-img');
                if (imgEl && imgEl.src !== data.qr_data_url) {
                    imgEl.src = data.qr_data_url;
                }
                stQr?.classList.remove('hidden');
                btnConnect?.classList.remove('hidden');
                return;
            }

            if (data.state === 'connecting') {
                if (badge) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-sky-100 text-sky-900';
                    badge.textContent = 'جارٍ الاتصال...';
                }
                const connMsg = document.getElementById('wa-connecting-msg');
                if (connMsg) connMsg.textContent = data.last_error || 'يرجى الانتظار بضع ثوانٍ، يتم توليد رمز QR تلقائياً.';
                stConnecting?.classList.remove('hidden');
                return;
            }

            if (badge) {
                badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-900';
                badge.textContent = data.state === 'unauthorized' ? 'خطأ مفتاح الأمان' : 'غير متصل';
            }
            const msgEl = document.getElementById('wa-offline-msg');
            if (msgEl) msgEl.textContent = data.last_error || 'البوابة تعمل لكنها غير مرتبطة برقم واتساب. اضغط «توليد رمز QR جديد».';
            stOffline?.classList.remove('hidden');
            if (data.state !== 'unauthorized') {
                btnConnect?.classList.remove('hidden');
            }
        }

        async function pollLocalBridgeStatus() {
            if (waPollTimer) {
                clearTimeout(waPollTimer);
                waPollTimer = null;
            }

            let nextDelay = 3000;
            try {
                const resp = await fetch(waBridgeStatusUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (resp.ok) {
                    const data = await resp.json();
                    setBridgeView(data);
                    nextDelay = (data.online && data.state === 'connected') ? 15000 : 2500;
                }
            } catch (_) {
                setBridgeView({ online: false, state: 'offline' });
                nextDelay = 5000;
            }

            waPollTimer = setTimeout(pollLocalBridgeStatus, nextDelay);
        }

        async function triggerBridgeConnect() {
            try {
                const resp = await fetch(waBridgeConnectUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': waCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                if (resp.ok) {
                    const data = await resp.json();
                    setBridgeView(data);
                }
            } finally {
                pollLocalBridgeStatus();
            }
        }

        async function triggerBridgeLogout() {
            if (!confirm('هل تريد فصل رقم واتساب الإدارة الحالي وربط رقم جديد؟')) return;
            try {
                await fetch(waBridgeLogoutUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': waCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
            } finally {
                pollLocalBridgeStatus();
            }
        }

        document.addEventListener('DOMContentLoaded', pollLocalBridgeStatus);
    </script>
    @endpush
</x-app-layout>
