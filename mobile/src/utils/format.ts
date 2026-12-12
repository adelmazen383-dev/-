import { Linking, Share } from 'react-native';

export function formatSar(amount: number | string | null | undefined): string {
  const num = typeof amount === 'string' ? parseFloat(amount) : Number(amount ?? 0);
  const safe = Number.isFinite(num) ? num : 0;
  return `${safe.toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })} ر.س`;
}

export function formatShortDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}/${m}/${day}`;
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const datePart = formatShortDate(iso);
  let hours = d.getHours();
  const mins = String(d.getMinutes()).padStart(2, '0');
  const period = hours >= 12 ? 'م' : 'ص';
  hours = hours % 12 || 12;
  return `${datePart} · ${String(hours).padStart(2, '0')}:${mins} ${period}`;
}

const ARABIC_DIGIT_MAP: Record<string, string> = {
  '٠': '0',
  '١': '1',
  '٢': '2',
  '٣': '3',
  '٤': '4',
  '٥': '5',
  '٦': '6',
  '٧': '7',
  '٨': '8',
  '٩': '9',
  '۰': '0',
  '۱': '1',
  '۲': '2',
  '۳': '3',
  '۴': '4',
  '۵': '5',
  '۶': '6',
  '۷': '7',
  '۸': '8',
  '۹': '9',
};

export function toWesternDigits(raw: string | null | undefined): string {
  return String(raw || '').replace(/[٠-٩۰-۹]/g, (ch) => ARABIC_DIGIT_MAP[ch] ?? ch);
}

/**
 * Normalize a Saudi mobile number to canonical local format `05xxxxxxxx`.
 */
export function normalizeSaudiPhone(raw: string | null | undefined): string {
  let digits = toWesternDigits(raw).replace(/[^0-9]/g, '');
  if (digits.startsWith('00966')) digits = digits.slice(5);
  else if (digits.startsWith('966')) digits = digits.slice(3);
  if (digits.startsWith('5') && digits.length === 9) return `0${digits}`;
  return digits;
}

/**
 * Strict Saudi mobile number validation (`05xxxxxxxx`).
 */
export function isValidSaudiPhone(raw: string | null | undefined): boolean {
  return /^05[0-9]{8}$/.test(normalizeSaudiPhone(raw));
}

/**
 * Format a Saudi mobile number strictly to international WhatsApp digits (`9665xxxxxxxx`).
 * Returns empty string for non-Saudi numbers.
 */
export function normalizeSaudiPhoneForWhatsApp(raw: string | null | undefined): string {
  const normalized = normalizeSaudiPhone(raw);
  if (!/^05[0-9]{8}$/.test(normalized)) return '';
  return `966${normalized.slice(1)}`;
}

/**
 * Convert Arabic/Persian numerals and strip non-digits for 6-digit attendance codes.
 */
export function normalizeAttendanceCodeInput(raw: string | null | undefined): string {
  return toWesternDigits(raw).replace(/[^0-9]/g, '').slice(0, 6);
}

export async function openWhatsAppMessage(phone: string, text: string): Promise<void> {
  const waPhone = normalizeSaudiPhoneForWhatsApp(phone);
  const url = `https://wa.me/${waPhone}?text=${encodeURIComponent(text)}`;
  await Linking.openURL(url);
}

export async function shareLink(title: string, message: string, url?: string): Promise<void> {
  await Share.share({
    title,
    message: url ? `${message}\n${url}` : message,
    url,
  });
}

export function extractApiError(err: unknown, fallback = 'حدث خطأ غير متوقع. يرجى المحاولة مجدداً.'): string {
  if (!err || typeof err !== 'object') return fallback;
  const e = err as {
    response?: {
      data?: {
        message?: string;
        error?: string;
        errors?: Record<string, string[]>;
      };
    };
    message?: string;
  };
  const data = e.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const firstKey = Object.keys(data.errors)[0];
    const firstErr = firstKey ? data.errors[firstKey]?.[0] : undefined;
    if (firstErr) return firstErr;
  }
  if (data?.message) return data.message;
  if (data?.error) return data.error;
  if (e.message && e.message.toLowerCase().includes('network')) {
    return 'تعذر الاتصال بالخادم. تأكد من اتصالك بالإنترنت وحاول مجدداً.';
  }
  return fallback;
}
