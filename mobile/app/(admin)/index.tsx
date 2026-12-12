import React from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { adminApi } from '../../src/api/endpoints';
import { DashboardSkeleton } from '../../src/components/Skeleton';
import {
  ErrorState,
  MetricTile,
  SectionHeader,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar } from '../../src/utils/format';

export default function AdminDashboardScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-dashboard'],
    queryFn: adminApi.dashboard,
  });

  const resendMut = useMutation({
    mutationFn: (invoiceId: number) => adminApi.providerInvoiceResendAttendanceCode(invoiceId),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['admin-provider-invoices'] });
      Alert.alert('إعادة إرسال الرمز', res.message);
    },
    onError: (err) => Alert.alert('فشل الإرسال', extractApiError(err)),
  });

  const confirmAttendanceMut = useMutation({
    mutationFn: (invoiceId: number) => adminApi.providerInvoiceConfirmAttendance(invoiceId),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['admin-provider-invoices'] });
      queryClient.invalidateQueries({ queryKey: ['admin-wallets'] });
      Alert.alert('تم حسم الفاتورة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <DashboardSkeleton />
      </ScrollView>
    );
  }

  if (error || !data) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ErrorState message={extractApiError(error)} onRetry={refetch} />
      </ScrollView>
    );
  }

  const {
    core,
    providers_overview,
    whatsapp_alerts,
    overdue_held_invoices,
    recent_invoices,
    recent_contracts,
  } = data;
  const overdueList = overdue_held_invoices || [];

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      {/* Operational Alerts: Gateway Disconnect, Failed Delivery & Overdue Held Balances */}
      {whatsapp_alerts?.gateway_disconnected && (
        <TouchableOpacity
          activeOpacity={0.85}
          style={styles.alertRed}
          onPress={() => router.push('/(admin)/whatsapp-settings')}
        >
          <Ionicons name="warning" size={22} color={Colors.danger} />
          <View style={{ flex: 1 }}>
            <Text style={styles.alertRedTitle}>تنبيه عاجل: بوابة الواتساب غير متصلة!</Text>
            <Text style={styles.alertRedSub}>
              {whatsapp_alerts.gateway_error || 'اضغط هنا لمسح رمز QR وإعادة ربط واتساب الإدارة فوراً.'}
            </Text>
          </View>
          <Ionicons name="chevron-back" size={18} color={Colors.danger} />
        </TouchableOpacity>
      )}

      {(whatsapp_alerts?.failed_delivery_count ?? 0) > 0 && (
        <TouchableOpacity
          activeOpacity={0.85}
          style={styles.alertRose}
          onPress={() =>
            router.push({
              pathname: '/(admin)/provider-invoices',
              params: { attendance_status: 'failed_delivery' },
            })
          }
        >
          <Ionicons name="alert-circle-outline" size={20} color={Colors.danger} />
          <View style={{ flex: 1 }}>
            <Text style={styles.alertRedTitle}>
              فشل إرسال رمز واتساب لـ {whatsapp_alerts!.failed_delivery_count} فاتورة
            </Text>
            {(whatsapp_alerts?.pending_retry_count ?? 0) > 0 && (
              <Text style={styles.alertRedSub}>
                ({whatsapp_alerts!.pending_retry_count} مجدولة لإعادة المحاولة التلقائية)
              </Text>
            )}
          </View>
          <Ionicons name="chevron-back" size={18} color={Colors.danger} />
        </TouchableOpacity>
      )}

      <LinearGradient colors={[Colors.emerald900, Colors.obsidian]} style={styles.hero}>
        <Text style={styles.heroTag}>منصة ثقة · لوحة الإدارة التنفيذية</Text>
        <Text style={styles.heroAmount}>{formatSar(core.paid_invoice_volume)}</Text>
        <Text style={styles.heroSub}>
          إجمالي فواتير الحجوزات المدفوعة · {core.signed_contracts} عقد موقّع · {core.total_customers} عميل
        </Text>
      </LinearGradient>

      <View style={styles.row}>
        <MetricTile
          label="إجمالي العقود"
          value={String(core.total_contracts)}
          sub={`موقّع: ${core.signed_contracts} · معلق: ${core.pending_contracts}`}
          onPress={() => router.push('/(admin)/contracts')}
        />
        <MetricTile
          label="فواتير الحجوزات"
          value={String(core.total_invoices)}
          sub={`مدفوع: ${core.paid_invoices} · معلق: ${core.pending_invoices}`}
          accentColor={Colors.info}
          onPress={() => router.push('/(admin)/invoices')}
        />
      </View>

      {providers_overview && (
        <ThiqaCard style={{ gap: 10 }}>
          <View style={styles.rowBetween}>
            <Text style={styles.cardTitle}>بوابة مقدمي الخدمات (المستقلة)</Text>
            {providers_overview.pending_approval > 0 && (
              <StatusBadge
                label={`${providers_overview.pending_approval} بانتظار الاعتماد`}
                tone="warning"
              />
            )}
          </View>
          <View style={styles.row}>
            <MetricTile
              label="مقدمو الخدمات"
              value={String(providers_overview.total_providers)}
              sub={`مشترك نشط: ${providers_overview.active_subscribers}`}
            />
            <MetricTile
              label="رصيد المحافظ المستحق"
              value={formatSar(providers_overview.total_wallet_owed)}
              sub={`محوّل: ${formatSar(providers_overview.total_settled)}`}
              accentColor={Colors.emerald700}
              onPress={() => router.push('/(admin)/wallets')}
            />
          </View>
          {Number(providers_overview.total_held_balance ?? 0) > 0 && (
            <View style={styles.heldSummaryRow}>
              <Text style={styles.heldSummaryTxt}>
                مبالغ معلقة برمز الحضور: {formatSar(providers_overview.total_held_balance)} (
                {providers_overview.held_invoices_count ?? 0} فاتورة)
                {(providers_overview.overdue_held_count ?? 0) > 0
                  ? ` · متأخرة: ${providers_overview.overdue_held_count}`
                  : ''}
              </Text>
            </View>
          )}
          <View style={styles.row}>
            <ThiqaButton
              title="المزودون والمحافظ"
              icon="storefront-outline"
              size="sm"
              onPress={() => router.push('/(admin)/providers')}
              style={{ flex: 1 }}
            />
            <ThiqaButton
              title="بوابة الواتساب"
              icon="logo-whatsapp"
              size="sm"
              variant="outline"
              onPress={() => router.push('/(admin)/whatsapp-settings')}
              style={{ flex: 1 }}
            />
          </View>
        </ThiqaCard>
      )}

      {/* Overdue Held Balances Dispute / Aging Monitor */}
      {overdueList.length > 0 && (
        <ThiqaCard style={styles.overdueCard}>
          <View style={styles.rowBetween}>
            <Text style={styles.overdueTitle}>
              مبالغ معلقة متأخرة (+{providers_overview?.overdue_held_hours ?? 48} س)
            </Text>
            <TouchableOpacity
              onPress={() =>
                router.push({
                  pathname: '/(admin)/provider-invoices',
                  params: { attendance_status: 'overdue_held' },
                })
              }
            >
              <Text style={styles.overdueLink}>عرض الكل ←</Text>
            </TouchableOpacity>
          </View>
          {overdueList.map((ovInv) => (
            <View key={ovInv.id} style={styles.overdueItem}>
              <View style={styles.rowBetween}>
                <Text style={styles.itemTitle}>{ovInv.invoice_number}</Text>
                <StatusBadge
                  label={ovInv.held_duration_label || 'متأخرة'}
                  tone="danger"
                />
              </View>
              <Text style={styles.itemSub}>
                {ovInv.provider?.business_name || '—'} · العميل: {ovInv.customer_name} ({ovInv.customer_phone})
              </Text>
              <Text style={styles.overdueAmt}>{formatSar(ovInv.amount)}</Text>
              <View style={styles.row}>
                <ThiqaButton
                  title="إعادة إرسال الرمز"
                  size="sm"
                  variant="outline"
                  loading={resendMut.isPending}
                  onPress={() => resendMut.mutate(ovInv.id)}
                  style={{ flex: 1 }}
                />
                <ThiqaButton
                  title="حسم وفك التعليق"
                  size="sm"
                  variant="emerald"
                  loading={confirmAttendanceMut.isPending}
                  onPress={() =>
                    Alert.alert(
                      'تأكيد الحضور وفك التعليق',
                      `تأكيد حضور مقدم الخدمة إدارياً وفك تعليق ${formatSar(ovInv.amount)} لإضافته إلى المحفظة؟`,
                      [
                        { text: 'إلغاء', style: 'cancel' },
                        {
                          text: 'تأكيد وفك التعليق',
                          onPress: () => confirmAttendanceMut.mutate(ovInv.id),
                        },
                      ]
                    )
                  }
                  style={{ flex: 1 }}
                />
              </View>
            </View>
          ))}
        </ThiqaCard>
      )}

      <SectionHeader
        title="أحدث فواتير الحجوزات"
        actionLabel="الكل"
        onAction={() => router.push('/(admin)/invoices')}
      />
      <ThiqaCard style={{ padding: 0, overflow: 'hidden' }}>
        {recent_invoices.map((inv, idx) => (
          <View
            key={inv.id}
            style={[styles.listRow, idx < recent_invoices.length - 1 ? styles.divider : null]}
          >
            <View style={{ flex: 1 }}>
              <Text style={styles.itemTitle}>{inv.customer_name}</Text>
              <Text style={styles.itemSub}>
                {inv.invoice_number} · {formatDateTime(inv.created_at)}
              </Text>
            </View>
            <View style={{ alignItems: 'flex-end', gap: 4 }}>
              <Text style={styles.itemAmt}>{formatSar(inv.amount)}</Text>
              <StatusBadge label={inv.status_label} tone={statusTone(inv.status)} />
            </View>
          </View>
        ))}
      </ThiqaCard>

      <SectionHeader
        title="أحدث العقود"
        actionLabel="الكل"
        onAction={() => router.push('/(admin)/contracts')}
      />
      <ThiqaCard style={{ padding: 0, overflow: 'hidden' }}>
        {recent_contracts.map((c, idx) => (
          <View
            key={c.id}
            style={[styles.listRow, idx < recent_contracts.length - 1 ? styles.divider : null]}
          >
            <View style={{ flex: 1 }}>
              <Text style={styles.itemTitle}>{c.contract_number}</Text>
              <Text style={styles.itemSub}>
                {c.customer_name || '—'} · {formatSar(c.rent_amount)}
              </Text>
            </View>
            <StatusBadge label={c.status_label} tone={statusTone(c.status)} />
          </View>
        ))}
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 12, paddingBottom: 32 },
  hero: { borderRadius: Radii.xl, padding: 20, ...Shadows.elevated },
  heroTag: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.goldChampagne },
  heroAmount: { fontFamily: Fonts.black, fontSize: 28, color: Colors.white, marginTop: 4 },
  heroSub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.emerald100, marginTop: 4 },
  row: { flexDirection: 'row', gap: 10 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  cardTitle: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink },
  listRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', padding: 14, gap: 8 },
  divider: { borderBottomWidth: 1, borderBottomColor: '#f1f5f9' },
  itemTitle: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink },
  itemSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted, marginTop: 2 },
  itemAmt: { fontFamily: Fonts.black, fontSize: 14, color: Colors.emerald700 },
  alertRed: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.dangerBg,
    borderWidth: 1.5,
    borderColor: Colors.danger,
    borderRadius: Radii.lg,
    padding: 13,
  },
  alertRose: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.dangerBg,
    borderWidth: 1,
    borderColor: Colors.dangerBorder,
    borderRadius: Radii.lg,
    padding: 12,
  },
  alertRedTitle: { fontFamily: Fonts.black, fontSize: 13, color: Colors.danger },
  alertRedSub: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkSecondary, marginTop: 2 },
  heldSummaryRow: {
    backgroundColor: Colors.warningBg,
    borderWidth: 1,
    borderColor: Colors.warningBorder,
    borderRadius: Radii.md,
    paddingHorizontal: 10,
    paddingVertical: 8,
  },
  heldSummaryTxt: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.warningText },
  overdueCard: {
    backgroundColor: Colors.dangerBg,
    borderWidth: 1.5,
    borderColor: Colors.dangerBorder,
    gap: 10,
  },
  overdueTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.danger, flex: 1 },
  overdueLink: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.danger },
  overdueItem: {
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.dangerBorder,
    borderRadius: Radii.md,
    padding: 12,
    gap: 6,
  },
  overdueAmt: { fontFamily: Fonts.black, fontSize: 15, color: Colors.danger },
});
