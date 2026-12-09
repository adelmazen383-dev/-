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

export function normalizeSaudiPhoneForWhatsApp(raw: string | null | undefined): string {
  const digits = String(raw || '').replace(/[^0-9]/g, '');
  if (digits.startsWith('00')) return digits.slice(2);
  if (digits.startsWith('05') && digits.length === 10) return `966${digits.slice(1)}`;
  if (digits.startsWith('5') && digits.length === 9) return `966${digits}`;
  if (digits.startsWith('01') && digits.length === 11) return `20${digits.slice(1)}`;
  return digits;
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
