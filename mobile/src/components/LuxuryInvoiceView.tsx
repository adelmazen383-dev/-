import React from 'react';
import { Image, StyleSheet, Text, View } from 'react-native';
import { Colors, Fonts, Radii, Shadows } from '../theme/tokens';
import type { ProviderInvoice } from '../types/api';
import { formatSar, formatShortDate } from '../utils/format';

export function buildProviderInvoiceRows(invoice: ProviderInvoice): Array<[string, string]> {
  const d = invoice.service_details || {};
  const rows: Array<[string, string | null | undefined]> = [
    [invoice.service_type === 'serviced_suites' ? 'اسم المستأجر' : 'اسم العميل', invoice.customer_name],
    ['رقم الجوال', invoice.customer_phone],
    ['رقم الهوية', invoice.customer_national_id],
    ['الخدمة / الباقة', invoice.title],
  ];

  if (invoice.service_type === 'photography') {
    rows.push(
      ['نوع التصوير', d.session_type],
      ['موقع التصوير', d.location],
      ['تاريخ التصوير', d.session_date],
      ['وقت الحضور', d.arrival_time],
      ['مدة التصوير', d.duration_hours],
      ['المصور المسؤول', d.responsible_name]
    );
  } else if (invoice.service_type === 'coordination') {
    rows.push(
      ['المنطقة', d.region],
      ['مكان الموقع', d.venue],
      ['تاريخ المناسبة', d.event_date],
      ['وقت المناسبة', d.event_time],
      ['المنسق المسؤول', d.responsible_name]
    );
  } else if (invoice.service_type === 'serviced_suites') {
    rows.push(
      ['رقم الدور', d.floor_number],
      ['رقم الشقة / الجناح', d.suite_number],
      ['تاريخ الدخول', d.check_in_date],
      ['تاريخ الخروج', d.check_out_date],
      ['عدد الليالي', d.nights],
      ['عدد الأشخاص', d.guests_count]
    );
  } else {
    rows.push(
      ['تاريخ الخدمة', d.execution_date],
      ['الموقع / المنطقة', d.location],
      ['المسؤول', d.responsible_name]
    );
  }

  return rows.filter((r): r is [string, string] => Boolean(r[1] && String(r[1]).trim() !== ''));
}

function escapeHtml(raw: string | null | undefined): string {
  return String(raw ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function buildPrintableInvoiceHtml(invoice: ProviderInvoice): string {
  const rows = buildProviderInvoiceRows(invoice)
    .map(
      ([k, v]) =>
        `<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #f1f5f9;">${escapeHtml(k)}</td><td style="padding:8px 0;text-align:left;font-weight:700;color:#0f172a;border-bottom:1px solid #f1f5f9;">${escapeHtml(v)}</td></tr>`
    )
    .join('');

  return `<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><style>
    body{font-family:sans-serif;direction:rtl;background:#f8fafc;padding:24px;color:#0f172a}
    .card{max-width:600px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e2e8f0}
    .hdr{background:#141311;color:#fff;padding:24px;text-align:center}
    .gold{color:#c8a464;letter-spacing:2px;font-size:11px;font-weight:700}
    .body{padding:24px}
    .hero{background:#141311;color:#fff;border-radius:14px;padding:18px;margin-top:18px;border:1px solid #c8a464}
  </style></head><body><div class="card">
    <div class="hdr"><div style="font-size:22px;font-weight:900">فاتورة إلكترونية</div><div class="gold">ELECTRONIC INVOICE · THIQA</div><div style="color:#e5cfa0;font-size:12px;margin-top:6px">${escapeHtml(invoice.provider?.business_name || 'منصة ثقة')} · ${escapeHtml(invoice.service_type_label)}</div></div>
    <div class="body">
      <div style="display:flex;justify-content:space-between;margin-bottom:16px">
        <div><small style="color:#64748b">رقم الفاتورة</small><div style="font-weight:900">${escapeHtml(invoice.invoice_number)}</div></div>
        <div><small style="color:#64748b">تاريخ الإصدار</small><div style="font-weight:900">${escapeHtml(formatShortDate(invoice.created_at))}</div></div>
      </div>
      <table style="width:100%;border-collapse:collapse;font-size:13px">${rows}</table>
      <div style="margin-top:18px;font-size:13px">
        <div style="display:flex;justify-content:space-between;padding:5px 0"><span>المبلغ المتفق عليه</span><strong>${escapeHtml(formatSar(invoice.agreed_amount))}</strong></div>
        ${invoice.deposit_amount > 0 ? `<div style="display:flex;justify-content:space-between;padding:5px 0"><span>مبلغ التأمين</span><strong>${escapeHtml(formatSar(invoice.deposit_amount))}</strong></div>` : ''}
        <div style="display:flex;justify-content:space-between;padding:5px 0"><span>المدفوع سابقاً</span><strong>${escapeHtml(formatSar(invoice.paid_previously))}</strong></div>
        <div style="display:flex;justify-content:space-between;padding:5px 0"><span>المتبقي</span><strong>${escapeHtml(formatSar(invoice.remaining_amount))}</strong></div>
      </div>
      <div class="hero">
        <div style="color:#c8a464;font-size:12px;font-weight:700">المبلغ المطلوب دفعه الآن</div>
        <div style="font-size:28px;font-weight:900;margin-top:6px">${escapeHtml(formatSar(invoice.amount))}</div>
        <div style="color:#e5cfa0;font-size:12px;margin-top:6px">الحالة: ${escapeHtml(invoice.status_label)}</div>
      </div>
    </div>
  </div></body></html>`;
}

export function LuxuryInvoiceView({ invoice }: { invoice: ProviderInvoice }) {
  const rows = buildProviderInvoiceRows(invoice);

  return (
    <View style={styles.container}>
      {/* Obsidian & Gold Top Crest Header */}
      <View style={styles.header}>
        <Image
          source={require('../../assets/thiqa-gold-logo.png')}
          style={styles.logo}
        />
        <Text style={styles.title}>فاتورة إلكترونية</Text>
        <Text style={styles.subtitleEn}>ELECTRONIC INVOICE</Text>
        <View style={styles.sectionPill}>
          <Text style={styles.sectionPillText}>
            {invoice.provider?.business_name ? `${invoice.provider.business_name} · ` : 'منصة ثقة · '}
            {invoice.service_type_label}
          </Text>
        </View>
      </View>

      <View style={styles.body}>
        {/* Invoice Number & Date */}
        <View style={styles.metaRow}>
          <View>
            <Text style={styles.metaLabel}>رقم الفاتورة</Text>
            <Text style={styles.metaValue}>{invoice.invoice_number}</Text>
          </View>
          <View style={{ alignItems: 'flex-end' }}>
            <Text style={styles.metaLabel}>تاريخ الإصدار</Text>
            <Text style={styles.metaValue}>{formatShortDate(invoice.created_at)}</Text>
          </View>
        </View>

        {/* Details Table */}
        <Text style={styles.blockTitle}>بيانات العميل والخدمة</Text>
        <View style={styles.table}>
          {rows.map(([label, val], idx) => (
            <View
              key={`${label}-${idx}`}
              style={[styles.tableRow, idx === rows.length - 1 ? { borderBottomWidth: 0 } : null]}
            >
              <Text style={styles.rowLabel}>{label}</Text>
              <Text style={styles.rowValue}>{val}</Text>
            </View>
          ))}
        </View>

        {/* Financial Breakdown */}
        <Text style={[styles.blockTitle, { marginTop: 18 }]}>تفاصيل المبالغ</Text>
        <View style={styles.financeBox}>
          <View style={styles.finRow}>
            <Text style={styles.rowLabel}>المبلغ المتفق عليه</Text>
            <Text style={styles.finVal}>{formatSar(invoice.agreed_amount)}</Text>
          </View>
          {invoice.deposit_amount > 0 && (
            <View style={styles.finRow}>
              <Text style={styles.rowLabel}>مبلغ التأمين</Text>
              <Text style={styles.finVal}>{formatSar(invoice.deposit_amount)}</Text>
            </View>
          )}
          <View style={styles.finRow}>
            <Text style={styles.rowLabel}>المدفوع سابقاً</Text>
            <Text style={styles.finVal}>{formatSar(invoice.paid_previously)}</Text>
          </View>
          <View style={styles.finRow}>
            <Text style={styles.rowLabel}>المتبقي</Text>
            <Text style={styles.finVal}>{formatSar(invoice.remaining_amount)}</Text>
          </View>
          {invoice.payment_type_label ? (
            <View style={styles.finRow}>
              <Text style={styles.rowLabel}>حالة سداد الحجز</Text>
              <Text style={styles.finVal}>{invoice.payment_type_label}</Text>
            </View>
          ) : null}
        </View>

        {/* Obsidian & Gold Hero Due Amount Box */}
        <View style={styles.heroBox}>
          <Text style={styles.heroLabel}>المبلغ المطلوب دفعه الآن</Text>
          <Text style={styles.heroAmount}>{formatSar(invoice.amount)}</Text>
          <View
            style={[
              styles.heroStatusPill,
              invoice.is_paid
                ? { backgroundColor: 'rgba(16,185,129,0.2)', borderColor: '#34d399' }
                : invoice.status === 'failed'
                ? { backgroundColor: 'rgba(244,63,94,0.2)', borderColor: '#fb7185' }
                : { backgroundColor: 'rgba(217,119,6,0.22)', borderColor: '#fbbf24' },
            ]}
          >
            <Text
              style={[
                styles.heroStatusText,
                {
                  color: invoice.is_paid
                    ? '#6ee7b7'
                    : invoice.status === 'failed'
                    ? '#fda4af'
                    : '#fcd34d',
                },
              ]}
            >
              {invoice.status_label}
            </Text>
          </View>
        </View>

        {invoice.notes ? (
          <View style={styles.notesBox}>
            <Text style={styles.notesTitle}>ملاحظات إضافية</Text>
            <Text style={styles.notesText}>{invoice.notes}</Text>
          </View>
        ) : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    backgroundColor: Colors.surface,
    borderRadius: Radii.xxl,
    borderWidth: 1,
    borderColor: Colors.border,
    overflow: 'hidden',
    ...Shadows.card,
  },
  header: {
    backgroundColor: Colors.obsidian,
    paddingVertical: 22,
    paddingHorizontal: 18,
    alignItems: 'center',
  },
  logo: {
    width: 60,
    height: 60,
    resizeMode: 'contain',
    marginBottom: 8,
  },
  title: {
    fontFamily: Fonts.black,
    fontSize: 20,
    color: Colors.white,
  },
  subtitleEn: {
    fontFamily: Fonts.bold,
    fontSize: 10.5,
    letterSpacing: 2.5,
    color: Colors.gold,
    marginTop: 2,
  },
  sectionPill: {
    marginTop: 10,
    paddingHorizontal: 12,
    paddingVertical: 4,
    borderRadius: Radii.pill,
    backgroundColor: 'rgba(255,255,255,0.06)',
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.35)',
  },
  sectionPillText: {
    fontFamily: Fonts.bold,
    fontSize: 11.5,
    color: Colors.goldChampagne,
  },
  body: {
    padding: 18,
  },
  metaRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingBottom: 14,
    marginBottom: 14,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
  },
  metaLabel: {
    fontFamily: Fonts.semiBold,
    fontSize: 11,
    color: Colors.inkLight,
  },
  metaValue: {
    fontFamily: Fonts.black,
    fontSize: 14,
    color: Colors.ink,
    marginTop: 2,
  },
  blockTitle: {
    fontFamily: Fonts.black,
    fontSize: 14.5,
    color: Colors.ink,
    marginBottom: 8,
  },
  table: {
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: '#f1f5f9',
    paddingHorizontal: 12,
  },
  tableRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 9,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
    gap: 12,
  },
  rowLabel: {
    fontFamily: Fonts.semiBold,
    fontSize: 12.5,
    color: Colors.inkMuted,
  },
  rowValue: {
    fontFamily: Fonts.bold,
    fontSize: 13,
    color: Colors.ink,
    flexShrink: 1,
    textAlign: 'right',
  },
  financeBox: {
    gap: 8,
  },
  finRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  finVal: {
    fontFamily: Fonts.extraBold,
    fontSize: 13.5,
    color: Colors.ink,
  },
  heroBox: {
    marginTop: 18,
    backgroundColor: Colors.obsidian,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.4)',
    padding: 18,
    alignItems: 'center',
  },
  heroLabel: {
    fontFamily: Fonts.bold,
    fontSize: 12,
    color: Colors.gold,
  },
  heroAmount: {
    fontFamily: Fonts.black,
    fontSize: 28,
    color: Colors.white,
    marginTop: 4,
  },
  heroStatusPill: {
    marginTop: 10,
    paddingHorizontal: 14,
    paddingVertical: 4,
    borderRadius: Radii.pill,
    borderWidth: 1,
  },
  heroStatusText: {
    fontFamily: Fonts.extraBold,
    fontSize: 11.5,
  },
  notesBox: {
    marginTop: 14,
    backgroundColor: Colors.canvasSoft,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 12,
  },
  notesTitle: {
    fontFamily: Fonts.extraBold,
    fontSize: 12,
    color: Colors.inkSecondary,
    marginBottom: 4,
  },
  notesText: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.inkMuted,
    lineHeight: 20,
  },
});
