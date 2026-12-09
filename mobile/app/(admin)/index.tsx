import React from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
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

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-dashboard'],
    queryFn: adminApi.dashboard,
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

  const { core, providers_overview, recent_invoices, recent_contracts } = data;

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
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
              accentColor={Colors.warning}
            />
          </View>
          <ThiqaButton
            title="إدارة مقدمي الخدمات واعتماد KYC والمحافظ"
            icon="storefront-outline"
            size="sm"
            onPress={() => router.push('/(admin)/providers')}
          />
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
});
