import flatpickr from 'flatpickr';
import { Arabic } from 'flatpickr/dist/l10n/ar';

const CALENDAR_SVG = `
<svg class="thiqa-dt-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
    <line x1="16" y1="2" x2="16" y2="6"></line>
    <line x1="8" y1="2" x2="8" y2="6"></line>
    <line x1="3" y1="10" x2="21" y2="10"></line>
</svg>`;

const CLOCK_SVG = `
<svg class="thiqa-dt-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="10"></circle>
    <polyline points="12 6 12 12 16 14"></polyline>
</svg>`;

function getDefaultPlaceholder(origType) {
    if (origType === 'time') return 'اختر الوقت (مثال: 04:00 م)';
    if (origType === 'datetime-local') return 'اختر التاريخ والوقت';
    return 'اختر التاريخ (مثال: 2026/11/29)';
}

function attachRequiredValidation(form) {
    if (!form || form.dataset.thiqaDtValidated === '1') return;
    form.dataset.thiqaDtValidated = '1';

    form.addEventListener('submit', function (e) {
        const requiredFields = form.querySelectorAll('input[data-fp-required="1"]');
        for (const field of requiredFields) {
            if (!field.value || !field.value.trim()) {
                e.preventDefault();
                const fp = field._flatpickr;
                const visibleInput = fp?.altInput || field;
                visibleInput.classList.add('thiqa-dt-invalid');
                visibleInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (fp) {
                    setTimeout(() => fp.open(), 180);
                }
                return;
            }
        }
    });
}

function enhanceInput(el) {
    if (el.dataset.fpInitialized === '1' || el.hasAttribute('data-native-date')) {
        return;
    }

    const origType = (el.getAttribute('type') || '').toLowerCase();
    if (!['date', 'time', 'datetime-local'].includes(origType)) {
        return;
    }

    el.dataset.fpInitialized = '1';
    el.dataset.fpOrigType = origType;

    const wasRequired = el.hasAttribute('required');
    const initialVal = el.value || '';
    const placeholder = el.getAttribute('data-placeholder') || el.getAttribute('placeholder') || getDefaultPlaceholder(origType);

    if (wasRequired) {
        el.dataset.fpRequired = '1';
        el.removeAttribute('required');
        attachRequiredValidation(el.closest('form'));
    }

    // Switch input type to text so Android Chrome NEVER renders broken RTL placeholders ("موي/رهش/ةنس")
    el.setAttribute('type', 'text');

    // Wrap input to place crisp calendar/clock icon and optional clear button cleanly
    const wrap = document.createElement('div');
    wrap.className = 'thiqa-dt-wrap';
    el.parentNode.insertBefore(wrap, el);
    wrap.appendChild(el);

    const iconBtn = document.createElement('button');
    iconBtn.type = 'button';
    iconBtn.tabIndex = -1;
    iconBtn.className = 'thiqa-dt-icon-btn';
    iconBtn.setAttribute('aria-label', origType === 'time' ? 'اختيار الوقت' : 'اختيار التاريخ');
    iconBtn.innerHTML = origType === 'time' ? CLOCK_SVG : CALENDAR_SVG;
    wrap.appendChild(iconBtn);

    let clearBtn = null;
    if (!wasRequired) {
        clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.tabIndex = -1;
        clearBtn.className = 'thiqa-dt-clear-btn' + (initialVal ? '' : ' hidden');
        clearBtn.setAttribute('aria-label', 'مسح');
        clearBtn.innerHTML = '&times;';
        wrap.appendChild(clearBtn);
    }

    const baseClasses = (el.className || 'p-input')
        .split(/\s+/)
        .filter((c) => c && c !== 'flatpickr-input')
        .join(' ');

    const config = {
        locale: Arabic,
        disableMobile: true,
        allowInput: false,
        clickOpens: true,
        altInput: true,
        altInputClass: `${baseClasses} thiqa-dt-input`,
        defaultDate: initialVal || null,
        onReady(_selectedDates, _dateStr, instance) {
            if (instance.altInput) {
                instance.altInput.setAttribute('placeholder', placeholder);
                instance.altInput.setAttribute('dir', 'rtl');
                instance.altInput.setAttribute('autocomplete', 'off');
                if (el.id) {
                    instance.altInput.setAttribute('data-for-id', el.id);
                }
            }
        },
        onChange(selectedDates, dateStr, instance) {
            if (instance.altInput) {
                instance.altInput.classList.remove('thiqa-dt-invalid');
            }
            if (clearBtn) {
                clearBtn.classList.toggle('hidden', !dateStr);
            }

            // Trigger standard change event for inline onchange="..." listeners (e.g., calcNights())
            el.dispatchEvent(new Event('change', { bubbles: true }));

            // Smart pairing: check_in_date -> check_out_date
            if (el.id === 'check_in_date' && selectedDates.length > 0) {
                const coEl = document.getElementById('check_out_date');
                if (coEl && coEl._flatpickr) {
                    const checkIn = selectedDates[0];
                    coEl._flatpickr.set('minDate', checkIn);
                    const coSelected = coEl._flatpickr.selectedDates[0];
                    if (coSelected && coSelected <= checkIn) {
                        const nextDay = new Date(checkIn.getTime() + 86400000);
                        coEl._flatpickr.setDate(nextDay, true);
                    }
                }
            }

            // Smart pairing: start_date -> end_date (contracts)
            if (el.id === 'start_date' && selectedDates.length > 0) {
                const endEl = document.getElementById('end_date');
                if (endEl && endEl._flatpickr) {
                    endEl._flatpickr.set('minDate', selectedDates[0]);
                }
            }

            if ((el.id === 'check_in_date' || el.id === 'check_out_date') && typeof window.calcNights === 'function') {
                window.calcNights();
            }
        },
    };

    if (origType === 'date') {
        config.dateFormat = 'Y-m-d';
        config.altFormat = 'Y/m/d';
    } else if (origType === 'time') {
        config.enableTime = true;
        config.noCalendar = true;
        config.time_24hr = false;
        config.minuteIncrement = 5;
        config.dateFormat = 'H:i';
        config.altFormat = 'h:i K';
    } else if (origType === 'datetime-local') {
        config.enableTime = true;
        config.time_24hr = false;
        config.minuteIncrement = 15;
        config.dateFormat = 'Y-m-d\\TH:i';
        config.altFormat = 'Y/m/d  —  h:i K';
    }

    const instance = flatpickr(el, config);

    iconBtn.addEventListener('click', () => instance.open());

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            instance.clear();
            clearBtn.classList.add('hidden');
            el.dispatchEvent(new Event('change', { bubbles: true }));
            if ((el.id === 'check_in_date' || el.id === 'check_out_date') && typeof window.calcNights === 'function') {
                const nEl = document.getElementById('nights_input');
                if (nEl) nEl.value = '';
            }
        });
    }
}

export function initThiqaDatePickers(root = document) {
    const inputs = root.querySelectorAll(
        'input[type="date"], input[type="time"], input[type="datetime-local"]'
    );
    inputs.forEach(enhanceInput);

    // Sync initial minDate if check_in_date or start_date is already populated
    const ciEl = document.getElementById('check_in_date');
    const coEl = document.getElementById('check_out_date');
    if (ciEl?._flatpickr?.selectedDates?.[0] && coEl?._flatpickr) {
        coEl._flatpickr.set('minDate', ciEl._flatpickr.selectedDates[0]);
    }
}

window.initThiqaDatePickers = initThiqaDatePickers;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initThiqaDatePickers());
} else {
    initThiqaDatePickers();
}
