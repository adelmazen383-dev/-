import * as fs from 'fs';
import * as path from 'path';
import {
  extractApiError,
  formatSar,
  formatShortDate,
  isValidSaudiPhone,
  normalizeAttendanceCodeInput,
  normalizeSaudiPhone,
  normalizeSaudiPhoneForWhatsApp,
} from '../src/utils/format';
import { renderStrokesToPngDataUri } from '../src/utils/signaturePng';
import {
  buildPrintableInvoiceHtml,
  buildProviderInvoiceRows,
} from '../src/components/LuxuryInvoiceView';
import type { ProviderInvoice } from '../src/types/api';

function makeInvoice(overrides: Partial<ProviderInvoice> = {}): ProviderInvoice {
  return {
    id: 42,
    invoice_number: 'PRV-2026-0042',
    public_token: 'tok-abc-123',
    public_payment_url: 'https://thiqa.me/p-pay/tok-abc-123',
    whatsapp_share_url: 'https://wa.me/966551234567',
    service_type: 'serviced_suites',
    service_type_label: 'أجنحة فندقية',
    title: 'جناح ملكي مطل',
    description: null,
    customer_name: 'أحمد العتيبي',
    customer_phone: '0551234567',
    customer_email: 'ahmed@example.com',
    customer_national_id: '1098765432',
    agreed_amount: 1500,
    deposit_amount: 300,
    paid_previously: 200,
    remaining_amount: 1000,
    amount: 1000,
    gateway_fee_percentage: 0,
    gateway_fee_amount: 0,
    total_payable: 1000,
    payment_method: 'standard',
    payment_method_label: 'مدى / بطاقة بنكية',
    payment_type: 'partial',
    payment_type_label: 'دفعة جزئية',
    status: 'pending',
    status_label: 'بانتظار الدفع',
    is_paid: false,
    is_wallet_credited: false,
    paid_at: null,
    wallet_credited_at: null,
    notes: 'تسجيل الدخول الساعة 3 عصراً',
    has_attachment: false,
    attachment_is_image: false,
    attachment_url: null,
    public_attachment_url: null,
    has_gateway_session: false,
    tamara_status: null,
    service_details: {
      floor_number: '4',
      suite_number: '402',
      check_in_date: '2026-12-10',
      check_out_date: '2026-12-12',
      nights: '2',
      guests_count: '2',
    },
    created_at: '2026-12-07T10:00:00Z',
    provider: {
      id: 1,
      name: 'إدارة أجنحة ثقة',
      business_name: 'أجنحة ثقة الفندقية',
      phone: '0500000000',
      city: 'الرياض',
      service_type: 'serviced_suites',
      service_type_label: 'أجنحة فندقية',
    },
    ...overrides,
  };
}

describe('Thiqa Formatting & API Error Helpers', () => {
  test('formatSar formats numeric, string, null, and invalid inputs reliably', () => {
    expect(formatSar(1500)).toBe('1,500.00 ر.س');
    expect(formatSar('99.5')).toBe('99.50 ر.س');
    expect(formatSar(null)).toBe('0.00 ر.س');
    expect(formatSar('not-a-number')).toBe('0.00 ر.س');
  });

  test('formatShortDate formats ISO strings and safely handles missing values', () => {
    expect(formatShortDate('2026-12-07T10:00:00Z')).toMatch(/^2026\/12\/0[678]$/);
    expect(formatShortDate(null)).toBe('—');
    expect(formatShortDate('invalid-date')).toBe('invalid-date');
  });

  test('Saudi-only phone validators and WhatsApp normalizer accept KSA Arabic/Western formats and reject non-Saudi numbers', () => {
    expect(isValidSaudiPhone('0551234567')).toBe(true);
    expect(isValidSaudiPhone('٠٥٥١٢٣٤٥٦٧')).toBe(true);
    expect(isValidSaudiPhone('+966 55 123 4567')).toBe(true);
    expect(isValidSaudiPhone('00966551234567')).toBe(true);
    expect(isValidSaudiPhone('01012345678')).toBe(false);
    expect(isValidSaudiPhone('+201220735077')).toBe(false);

    expect(normalizeSaudiPhone('٠٥٥١٢٣٤٥٦٧')).toBe('0551234567');
    expect(normalizeSaudiPhone('+966 55 123 4567')).toBe('0551234567');

    expect(normalizeSaudiPhoneForWhatsApp('0551234567')).toBe('966551234567');
    expect(normalizeSaudiPhoneForWhatsApp('551234567')).toBe('966551234567');
    expect(normalizeSaudiPhoneForWhatsApp('+966 55 123 4567')).toBe('966551234567');
    expect(normalizeSaudiPhoneForWhatsApp('00966551234567')).toBe('966551234567');
    expect(normalizeSaudiPhoneForWhatsApp('٠٥٠٩٨٧٦٥٤٣')).toBe('966509876543');
    expect(normalizeSaudiPhoneForWhatsApp('01012345678')).toBe('');

    expect(normalizeAttendanceCodeInput('١٢٣-٤٥٦٧٨')).toBe('123456');
    expect(normalizeAttendanceCodeInput(' 09 87 65 ')).toBe('098765');
  });

  test('extractApiError prioritizes Laravel validation field error, then message, then network fallback', () => {
    expect(
      extractApiError({
        response: {
          data: {
            message: 'Validation failed',
            errors: { customer_phone: ['رقم الجوال غير صحيح'] },
          },
        },
      })
    ).toBe('رقم الجوال غير صحيح');

    expect(
      extractApiError({
        response: { data: { message: 'انتهت صلاحية الجلسة' } },
      })
    ).toBe('انتهت صلاحية الجلسة');

    expect(extractApiError({ message: 'Network Error' })).toContain('تعذر الاتصال بالخادم');
  });
});

describe('Pure-TS PNG Signature Encoder (Zero-WebView)', () => {
  test('renders valid PNG binary with standard PNG header, IHDR, IDAT, IEND chunks and <= 512KB payload', () => {
    const strokes = [
      [
        { x: 20, y: 40 },
        { x: 80, y: 60 },
        { x: 160, y: 35 },
        { x: 240, y: 95 },
      ],
      [
        { x: 50, y: 120 },
        { x: 200, y: 115 },
      ],
    ];

    const dataUri = renderStrokesToPngDataUri(strokes, 320, 180, 420, 180);
    expect(dataUri.startsWith('data:image/png;base64,')).toBe(true);

    const b64 = dataUri.slice('data:image/png;base64,'.length);
    const buf = Buffer.from(b64, 'base64');

    // PNG 8-byte signature: 89 50 4E 47 0D 0A 1A 0A
    expect(Array.from(buf.subarray(0, 8))).toEqual([137, 80, 78, 71, 13, 10, 26, 10]);
    // IHDR chunk at offset 12..16
    expect(buf.subarray(12, 16).toString('ascii')).toBe('IHDR');
    expect(buf.readUInt32BE(16)).toBe(420);
    expect(buf.readUInt32BE(20)).toBe(180);
    // Contains IDAT and terminates with IEND
    expect(buf.includes(Buffer.from('IDAT', 'ascii'))).toBe(true);
    expect(buf.subarray(buf.length - 8, buf.length - 4).toString('ascii')).toBe('IEND');
    // Must stay below Laravel ContractService 512KB validation threshold
    expect(buf.length).toBeLessThanOrEqual(512 * 1024);
  });
});

describe('Luxury Invoice Service Templates (All 4 Provider Service Types)', () => {
  test('serviced_suites uses tenant label and suite details', () => {
    const rows = buildProviderInvoiceRows(makeInvoice());
    const map = Object.fromEntries(rows);
    expect(map['اسم المستأجر']).toBe('أحمد العتيبي');
    expect(map['رقم الدور']).toBe('4');
    expect(map['رقم الشقة / الجناح']).toBe('402');
    expect(map['عدد الليالي']).toBe('2');
  });

  test('photography template renders session fields', () => {
    const rows = buildProviderInvoiceRows(
      makeInvoice({
        service_type: 'photography',
        service_type_label: 'تصوير فوتوغرافي',
        service_details: {
          session_type: 'زفاف',
          location: 'قاعة النخيل',
          session_date: '2026-12-20',
          arrival_time: '19:00',
          duration_hours: '5 ساعات',
          responsible_name: 'خالد المصور',
        },
      })
    );
    const map = Object.fromEntries(rows);
    expect(map['اسم العميل']).toBe('أحمد العتيبي');
    expect(map['نوع التصوير']).toBe('زفاف');
    expect(map['المصور المسؤول']).toBe('خالد المصور');
  });

  test('coordination template renders event fields', () => {
    const rows = buildProviderInvoiceRows(
      makeInvoice({
        service_type: 'coordination',
        service_type_label: 'تنسيق حفلات ومناسبات',
        service_details: {
          region: 'الرياض',
          venue: 'فندق الفيصلية',
          event_date: '2026-12-25',
          event_time: '20:00',
          responsible_name: 'سارة المنسقة',
        },
      })
    );
    const map = Object.fromEntries(rows);
    expect(map['المنطقة']).toBe('الرياض');
    expect(map['مكان الموقع']).toBe('فندق الفيصلية');
    expect(map['المنسق المسؤول']).toBe('سارة المنسقة');
  });

  test('other service template renders generic execution fields and printable HTML escapes unsafe chars', () => {
    const inv = makeInvoice({
      service_type: 'other',
      service_type_label: 'خدمات أخرى',
      customer_name: 'عميل <script>alert(1)</script>',
      service_details: {
        execution_date: '2026-12-28',
        location: 'جدة',
        responsible_name: 'فهد',
      },
    });
    const rows = buildProviderInvoiceRows(inv);
    const map = Object.fromEntries(rows);
    expect(map['تاريخ الخدمة']).toBe('2026-12-28');
    expect(map['الموقع / المنطقة']).toBe('جدة');

    const html = buildPrintableInvoiceHtml(inv);
    expect(html).toContain('PRV-2026-0042');
    expect(html).not.toContain('<script>');
  });
});

describe('Mobile Client Secret Leak Guard', () => {
  function walk(dir: string): string[] {
    if (!fs.existsSync(dir)) return [];
    const results: string[] = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) {
        results.push(...walk(full));
      } else if (/\.(ts|tsx|js|jsx|json)$/.test(entry.name)) {
        results.push(full);
      }
    }
    return results;
  }

  test('no payment gateway private keys, DB credentials, or push secrets exist in mobile source', () => {
    const mobileRoot = path.resolve(__dirname, '..');
    const files = [
      ...walk(path.join(mobileRoot, 'src')),
      ...walk(path.join(mobileRoot, 'app')),
      path.join(mobileRoot, 'app.config.ts'),
      path.join(mobileRoot, 'eas.json'),
      path.join(mobileRoot, '.env.example'),
    ].filter((f) => fs.existsSync(f));

    const forbiddenPatterns: RegExp[] = [
      /TELR_AUTH_KEY/i,
      /TAMARA_API_TOKEN/i,
      /TAMARA_NOTIFICATION_TOKEN/i,
      /TABBY_SECRET_KEY/i,
      /DB_PASSWORD\s*=\s*\S+/i,
      /APP_KEY\s*=\s*base64:/i,
      /EXPO_PUSH_ACCESS_TOKEN/i,
      /WHATSAPP_BRIDGE_SECRET\s*=\s*\S+/i,
      /\bsk_live_[A-Za-z0-9]+/,
      /\bsk_test_[A-Za-z0-9]+/,
      /-----BEGIN (RSA |EC )?PRIVATE KEY-----/,
    ];

    const violations: string[] = [];
    for (const file of files) {
      const content = fs.readFileSync(file, 'utf8');
      for (const rx of forbiddenPatterns) {
        if (rx.test(content)) {
          violations.push(`${path.relative(mobileRoot, file)} matched ${rx}`);
        }
      }
    }

    expect(violations).toEqual([]);
    expect(files.length).toBeGreaterThanOrEqual(20);
  });
});

describe('Apple App Store Submission Readiness Guards', () => {
  const mobileRoot = path.resolve(__dirname, '..');

  test('iOS App Store icon is strictly 1024x1024 RGB with ZERO alpha channel (prevents ITMS-90717)', () => {
    const iconBuf = fs.readFileSync(path.join(mobileRoot, 'assets', 'icon.png'));
    expect(Array.from(iconBuf.subarray(0, 8))).toEqual([137, 80, 78, 71, 13, 10, 26, 10]);
    expect(iconBuf.readUInt32BE(16)).toBe(1024);
    expect(iconBuf.readUInt32BE(20)).toBe(1024);
    // Color type 2 = Truecolour RGB (no alpha channel)
    expect(iconBuf[25]).toBe(2);
  });

  test('app.config.ts includes iOS Privacy Manifest, HTTPS ATS, encryption declaration, and usage descriptions', () => {
    const cfg = fs.readFileSync(path.join(mobileRoot, 'app.config.ts'), 'utf8');
    expect(cfg).toContain('privacyManifests');
    expect(cfg).toContain('NSPrivacyTracking: false');
    expect(cfg).toContain('NSPrivacyAccessedAPICategoryUserDefaults');
    expect(cfg).toContain('CA92.1');
    expect(cfg).toContain('NSPrivacyAccessedAPICategoryFileTimestamp');
    expect(cfg).toContain('NSPrivacyCollectedDataTypes');
    expect(cfg).toContain('ITSAppUsesNonExemptEncryption: false');
    expect(cfg).toContain('NSAllowsArbitraryLoads: false');
    expect(cfg).toContain('NSFaceIDUsageDescription');
    expect(cfg).toContain('NSCameraUsageDescription');
    expect(cfg).toContain('NSPhotoLibraryUsageDescription');
  });

  test('eas.json enforces Guideline 3.1.1 safe mode (no external subscription checkout) across all store profiles', () => {
    const eas = JSON.parse(fs.readFileSync(path.join(mobileRoot, 'eas.json'), 'utf8'));
    expect(eas.build.production.env.EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT).toBe('false');
    expect(eas.build['preview-apk'].env.EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT).toBe('false');
    expect(eas.build.development.env.EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT).toBe('false');
  });
});

describe('Google Play Store Submission Readiness Guards', () => {
  const mobileRoot = path.resolve(__dirname, '..');

  test('Android manifest strips all Google Play restricted storage, overlay, audio, and AD_ID permissions', () => {
    const manifest = fs.readFileSync(
      path.join(mobileRoot, 'android', 'app', 'src', 'main', 'AndroidManifest.xml'),
      'utf8'
    );
    const blocked = [
      'android.permission.RECORD_AUDIO',
      'android.permission.READ_EXTERNAL_STORAGE',
      'android.permission.WRITE_EXTERNAL_STORAGE',
      'android.permission.READ_MEDIA_IMAGES',
      'android.permission.READ_MEDIA_VIDEO',
      'android.permission.SYSTEM_ALERT_WINDOW',
      'com.google.android.gms.permission.AD_ID',
    ];
    for (const perm of blocked) {
      expect(manifest).toContain(`android:name="${perm}" tools:node="remove"`);
    }
    expect(manifest).toContain('android:supportsRtl="true"');
    expect(manifest).toContain('android:allowBackup="false"');
    expect(manifest).toContain('android:usesCleartextTraffic="false"');
  });

  test('Android Gradle config satisfies 16 KB page size, R8 minification, and Edge-to-Edge requirements', () => {
    const props = fs.readFileSync(path.join(mobileRoot, 'android', 'gradle.properties'), 'utf8');
    expect(props).toContain('expo.useLegacyPackaging=false');
    expect(props).toContain('android.enableMinifyInReleaseBuilds=true');
    expect(props).toContain('edgeToEdgeEnabled=true');
    expect(props).toContain('arm64-v8a');
  });

  test('Google Play Store required 512x512 icon and 1024x500 feature graphic exist with exact dimensions', () => {
    const iconBuf = fs.readFileSync(
      path.join(mobileRoot, 'store-assets', 'google-play', 'play-icon-512x512.png')
    );
    expect(iconBuf.readUInt32BE(16)).toBe(512);
    expect(iconBuf.readUInt32BE(20)).toBe(512);

    const featBuf = fs.readFileSync(
      path.join(mobileRoot, 'store-assets', 'google-play', 'feature-graphic-1024x500.png')
    );
    expect(featBuf.readUInt32BE(16)).toBe(1024);
    expect(featBuf.readUInt32BE(20)).toBe(500);
  });
});
