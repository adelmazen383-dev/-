import React from 'react';
import {
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../src/api/endpoints';
import { DashboardSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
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

export default function ProviderDashboardScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-dashboard'],
    queryFn: providerApi.dashboard,
  });

  const completeAppt = useMutation({
    mutationFn: (id: number) => providerApi.appointmentComplete(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['provider-appointments'] });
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

  const { provider, metrics, reminders_48h, recent_invoices, recent_transactions } = data;

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl
          refreshing={isRefetching}
          onRefresh={() => { void refetch(); }}
          tintColor={Colors.emerald700}
        />
      }
    >
      {/* Executive Dual-Gate Status Banner */}
      <LinearGradient
        colors={[Colors.emerald900, Colors.emerald950]}
        style={styles.heroCard}
      >
        <View style={styles.heroPills}>
          <View
            style={[
              styles.heroPill,
              {
                backgroundColor: provider.is_account_approved
                  ? 'rgba(52,211,153,0.2)'
                  : 'rgba(251,191,36,0.22)',
              },
            ]}
          >
            <Text style={styles.heroPillText}>{provider.approval_status_label}</Text>
          </View>
          <View style={[styles.heroPill, { backgroundColor: 'rgba(255,255,255,0.14)' }]}>
            <Text style={styles.heroPillText}>
              {provider.is_first_month_free_trial
                ? `الشهر الأول مجاني (${provider.subscription_days_remaining} يوم)`
                : provider.has_active_subscription
                ? `اشتراك نشط (${provider.subscription_days_remaining} يوم)`
                : provider.subscription_status_label}
            </Text>
          </View>
        </View>

        <Text style={styles.heroTitle}>مرحباً {provider.business_name}</Text>
        <Text style={styles.heroSub}>
          {provider.can_operate
            ? provider.is_first_month_free_trial
              ? `حسابك معتمد وتستمتع بالشهر الأول المجاني (متبقي ${provider.subscription_days_remaining} يوماً) — يمكنك إصدار الفواتير والعقود فوراً.`
              : 'حسابك معتمد واشتراكك نشط — يمكنك إصدار الفواتير الإلكترونية وتحصيل المدفوعات فوراً.'
            : !provider.is_account_approved
            ? provider.rejection_reason
              ? `ملاحظة الإدارة: ${provider.rejection_reason}`
              : 'حسابك بانتظار مراجعة واعتماد الإدارة للوثائق المرفوعة، وفور الاعتماد يتفعّل لك الشهر الأول مجاناً تلقائياً.'
            : 'حسابك معتمد — انتهت فترة الشهر الأول المجاني، يرجى تجديد الاشتراك لمتابعة إصدار الفواتير والعقود.'}
        </Text>

        <View style={styles.heroActions}>
          {provider.can_operate ? (
            <ThiqaButton
              title="إنشاء فاتورة جديدة"
              icon="add-circle-outline"
              variant="obsidian"
              size="sm"
              onPress={() => router.push('/(provider)/invoices/create')}
              style={{ flex: 1 }}
            />
          ) : (
            <ThiqaButton
              title="حالة الاشتراك والباقات"
              icon="card-outline"
              variant="obsidian"
              size="sm"
              onPress={() => router.push('/(provider)/subscription')}
              style={{ flex: 1 }}
            />
          )}
          <ThiqaButton
            title="مواعيدي"
            icon="alarm-outline"
            variant="outline"
            size="sm"
            onPress={() => router.push('/(provider)/appointments')}
          />
        </View>
      </LinearGradient>

      {/* 48-Hour Upcoming Appointment Reminders */}
      {reminders_48h.length > 0 && (
        <View style={styles.reminderBox}>
          <View style={styles.reminderHeader}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flex: 1 }}>
              <Ionicons name="notifications" size={18} color={Colors.warning} />
              <Text style={styles.reminderTitle}>
                تذكير: لديك {reminders_48h.length} موعد خلال 48 ساعة
              </Text>
            </View>
            <Pressable onPress={() => router.push('/(provider)/appointments')}>
              <Text style={styles.reminderLink}>الكل</Text>
            </Pressable>
          </View>
          {reminders_48h.map((rem) => (
            <View
              key={rem.id}
              style={[
                styles.reminderItem,
                rem.is_urgent ? { borderColor: Colors.dangerBorder, backgroundColor: Colors.dangerBg } : null,
              ]}
            >
              <View style={{ flex: 1 }}>
                <Text style={styles.remItemTitle}>{rem.title}</Text>
                <Text style={styles.remItemMeta}>
                  {rem.formatted_time} · {rem.remaining_label}
                </Text>
                {rem.customer_name ? (
                  <Text style={styles.remItemSub}>العميل: {rem.customer_name}</Text>
                ) : null}
              </View>
              <ThiqaButton
                title="تم"
                size="sm"
                onPress={() => completeAppt.mutate(rem.id)}
                loading={completeAppt.isPending}
              />
            </View>
          ))}
        </View>
      )}

      {/* 4 Financial & Invoice Metrics */}
      {Number(metrics.held_balance ?? 0) > 0 && (
        <TouchableOpacity
          activeOpacity={0.85}
          style={styles.heldBanner}
          onPress={() => router.push('/(provider)/wallet')}
        >
          <Ionicons name="lock-closed" size={20} color={Colors.warningText} />
          <View style={{ flex: 1 }}>
            <Text style={styles.heldBannerTitle}>
              مبالغ معلقة بانتظار رمز الحضور: {formatSar(metrics.held_balance)}
            </Text>
            <Text style={styles.heldBannerSub}>
              لديك {metrics.held_invoices ?? 0} فاتورة مدفوعة — اضغط هنا لإدخال رمز التحقق من العميل وفك التعليق فوراً
            </Text>
          </View>
          <Ionicons name="chevron-back" size={18} color={Colors.warningText} />
        </TouchableOpacity>
      )}

      <View style={styles.metricsRow}>
        <MetricTile
          label="رصيد المحفظة الحالي"
          value={formatSar(metrics.wallet_balance)}
          sub="جاهز للتحويل لحسابك"
          accentColor={Colors.emerald700}
          onPress={() => router.push('/(provider)/wallet')}
        />
        <MetricTile
          label="إجمالي التحويلات"
          value={formatSar(metrics.total_settled)}
          sub="تم تحويله لبنكك"
          accentColor={Colors.ink}
          onPress={() => router.push('/(provider)/wallet')}
        />
      </View>
      <View style={styles.metricsRow}>
        <MetricTile
          label="الفواتير المدفوعة"
          value={String(metrics.paid_invoices)}
          sub={`من أصل ${metrics.total_invoices} فاتورة`}
          accentColor={Colors.emerald700}
          onPress={() => router.push('/(provider)/invoices')}
        />
        <MetricTile
          label="بانتظار الدفع"
          value={String(metrics.pending_invoices)}
          sub="معلقة لحين السداد"
          accentColor={Colors.warning}
          onPress={() => router.push('/(provider)/invoices')}
        />
      </View>

      {/* Quick Navigation Shortcuts */}
      <View style={styles.quickGrid}>
        {provider.is_serviced_suites && (
          <TouchableOpacity
            style={styles.quickTile}
            onPress={() => router.push('/(provider)/contracts')}
          >
            <Ionicons name="document-text-outline" size={22} color={Colors.emerald700} />
            <Text style={styles.quickText}>العقود الإلكترونية</Text>
          </TouchableOpacity>
        )}
        <TouchableOpacity
          style={styles.quickTile}
          onPress={() => router.push('/(provider)/appointments')}
        >
          <Ionicons name="calendar-outline" size={22} color={Colors.emerald700} />
          <Text style={styles.quickText}>مواعيدي</Text>
        </TouchableOpacity>
        <TouchableOpacity
          style={styles.quickTile}
          onPress={() => router.push('/(provider)/subscription')}
        >
          <Ionicons name="ribbon-outline" size={22} color={Colors.gold} />
          <Text style={styles.quickText}>الاشتراك</Text>
        </TouchableOpacity>
        <TouchableOpacity
          style={styles.quickTile}
          onPress={() => router.push('/public/verify')}
        >
          <Ionicons name="qr-code-outline" size={22} color={Colors.info} />
          <Text style={styles.quickText}>التحقق من عقد</Text>
        </TouchableOpacity>
      </View>

      {/* Recent Invoices */}
      <View style={{ marginTop: 6 }}>
        <SectionHeader
          title="أحدث الفواتير"
          actionLabel="عرض الكل"
          onAction={() => router.push('/(provider)/invoices')}
        />
        {recent_invoices.length === 0 ? (
          <EmptyState
            icon="receipt-outline"
            title="لا توجد فواتير بعد"
            subtitle="أصدر أول فاتورة إلكترونية وشارك رابط الدفع مع عميلك مباشرة."
            actionTitle={provider.can_operate ? 'إنشاء فاتورة جديدة' : undefined}
            onAction={provider.can_operate ? () => router.push('/(provider)/invoices/create') : undefined}
          />
        ) : (
          <ThiqaCard style={{ padding: 0, overflow: 'hidden' }}>
            {recent_invoices.map((inv, idx) => (
              <TouchableOpacity
                key={inv.id}
                onPress={() => router.push(`/(provider)/invoices/${inv.id}`)}
                style={[
                  styles.invRow,
                  idx < recent_invoices.length - 1 ? styles.rowDivider : null,
                ]}
              >
                <View style={{ flex: 1 }}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Text style={styles.invNumber}>{inv.invoice_number}</Text>
                    <StatusBadge label={inv.status_label} tone={statusTone(inv.status)} />
                  </View>
                  <Text style={styles.invCustomer} numberOfLines={1}>
                    {inv.customer_name} — {inv.title}
                  </Text>
                  <Text style={styles.invDate}>{formatDateTime(inv.created_at)}</Text>
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  <Text style={styles.invAmount}>{formatSar(inv.amount)}</Text>
                  {inv.is_wallet_credited ? (
                    <Text style={styles.creditedTag}>أُضيفت للمحفظة</Text>
                  ) : inv.is_amount_held ? (
                    <Text style={styles.heldTag}>مبلغ معلق — أدخل الرمز</Text>
                  ) : null}
                </View>
              </TouchableOpacity>
            ))}
          </ThiqaCard>
        )}
      </View>

      {/* Recent Wallet Transactions */}
      {recent_transactions.length > 0 && (
        <View style={{ marginTop: 8 }}>
          <SectionHeader
            title="آخر حركات المحفظة"
            actionLabel="سجل المحفظة"
            onAction={() => router.push('/(provider)/wallet')}
          />
          <ThiqaCard style={{ padding: 0, overflow: 'hidden' }}>
            {recent_transactions.map((tx, idx) => (
              <View
                key={tx.id}
                style={[
                  styles.invRow,
                  idx < recent_transactions.length - 1 ? styles.rowDivider : null,
                ]}
              >
                <View style={{ flex: 1 }}>
                  <Text style={styles.invCustomer}>{tx.type_label}</Text>
                  <Text style={styles.invDate} numberOfLines={1}>
                    {tx.reference ? `${tx.reference} · ` : ''}
                    {formatDateTime(tx.created_at)}
                  </Text>
                </View>
                <Text
                  style={[
                    styles.invAmount,
                    { color: tx.type === 'credit' ? Colors.emerald700 : Colors.danger },
                  ]}
                >
                  {tx.type === 'credit' ? '+' : '-'}
                  {formatSar(tx.amount)}
                </Text>
              </View>
            ))}
          </ThiqaCard>
        </View>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 12, paddingBottom: 32 },
  heroCard: {
    borderRadius: Radii.xl,
    padding: 18,
    ...Shadows.elevated,
  },
  heroPills: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 },
  heroPill: { paddingHorizontal: 10, paddingVertical: 3, borderRadius: Radii.pill },
  heroPillText: { fontFamily: Fonts.bold, fontSize: 11, color: Colors.white },
  heroTitle: { fontFamily: Fonts.black, fontSize: 18, color: Colors.white },
  heroSub: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.emerald100,
    marginTop: 4,
    lineHeight: 20,
  },
  heroActions: { flexDirection: 'row', gap: 10, marginTop: 14 },
  reminderBox: {
    backgroundColor: Colors.warningBg,
    borderWidth: 1,
    borderColor: Colors.warningBorder,
    borderRadius: Radii.lg,
    padding: 14,
    gap: 10,
  },
  reminderHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  reminderTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.warningText },
  reminderLink: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.warningText, textDecorationLine: 'underline' },
  reminderItem: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.warningBorder,
    borderRadius: Radii.md,
    padding: 10,
  },
  remItemTitle: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.ink },
  remItemMeta: { fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.emerald800, marginTop: 2 },
  remItemSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted },
  metricsRow: { flexDirection: 'row', gap: 12 },
  quickGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  quickTile: {
    flex: 1,
    minWidth: '45%',
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.border,
    borderRadius: Radii.md,
    padding: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    ...Shadows.card,
  },
  quickText: { fontFamily: Fonts.extraBold, fontSize: 12.5, color: Colors.ink },
  invRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 14,
    gap: 10,
  },
  rowDivider: { borderBottomWidth: 1, borderBottomColor: '#f1f5f9' },
  invNumber: { fontFamily: Fonts.black, fontSize: 12.5, color: Colors.emerald800 },
  invCustomer: { fontFamily: Fonts.bold, fontSize: 13.5, color: Colors.ink, marginTop: 3 },
  invDate: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight, marginTop: 2 },
  invAmount: { fontFamily: Fonts.black, fontSize: 14, color: Colors.ink },
  creditedTag: { fontFamily: Fonts.bold, fontSize: 10.5, color: Colors.emerald700, marginTop: 2 },
  heldTag: { fontFamily: Fonts.extraBold, fontSize: 10.5, color: Colors.warningText, marginTop: 2 },
  heldBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.warningBg,
    borderWidth: 1.5,
    borderColor: Colors.warningBorder,
    borderRadius: Radii.lg,
    padding: 13,
  },
  heldBannerTitle: { fontFamily: Fonts.black, fontSize: 13, color: Colors.warningText },
  heldBannerSub: { fontFamily: Fonts.semiBold, fontSize: 11, color: Colors.inkSecondary, marginTop: 2 },
});
