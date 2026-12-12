import React, { useState } from 'react';
import {
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { adminApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  SectionHeader,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import type { ProviderAccount } from '../../src/types/api';
import { extractApiError, formatDateTime, formatSar } from '../../src/utils/format';

export default function AdminWalletsScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();

  const [settlingProvider, setSettlingProvider] = useState<ProviderAccount | null>(null);
  const [settleMode, setSettleMode] = useState<'full' | 'partial'>('full');
  const [settleAmount, setSettleAmount] = useState('');
  const [settleRef, setSettleRef] = useState('');
  const [settleNotes, setSettleNotes] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-wallets'],
    queryFn: adminApi.wallets,
  });

  const settleMut = useMutation({
    mutationFn: () => {
      if (!settlingProvider) throw new Error('يرجى اختيار مقدم الخدمة');
      const amt = settleMode === 'partial' ? parseFloat(settleAmount) : undefined;
      if (settleMode === 'partial' && (!amt || amt <= 0)) {
        throw new Error('يرجى إدخال مبلغ تسوية جزئية صحيح.');
      }
      return adminApi.providerSettleWallet(
        settlingProvider.id,
        settleMode,
        amt,
        settleRef.trim() || undefined,
        settleNotes.trim() || undefined
      );
    },
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-wallets'] });
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['admin-providers'] });
      setSettlingProvider(null);
      setSettleAmount('');
      setSettleRef('');
      setSettleNotes('');
      Alert.alert('تمت التسوية البنكية', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const confirmAttendanceMut = useMutation({
    mutationFn: (invoiceId: number) => adminApi.providerInvoiceConfirmAttendance(invoiceId),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-wallets'] });
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['admin-provider-invoices'] });
      Alert.alert('تم فك التعليق', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={4} />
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

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl
          refreshing={isRefetching}
          onRefresh={() => {
            void refetch();
          }}
          tintColor={Colors.emerald700}
        />
      }
    >
      {/* Totals Hero */}
      <LinearGradient
        colors={[Colors.obsidian, Colors.emerald950, Colors.emerald800]}
        start={{ x: 0, y: 0 }}
        end={{ x: 1, y: 1 }}
        style={styles.hero}
      >
        <Text style={styles.heroLabel}>إجمالي المستحقات القائمة للمزودين</Text>
        <Text style={styles.heroVal}>{formatSar(data.totals.total_owed)}</Text>

        <View style={styles.heroGrid}>
          <View style={styles.heroStat}>
            <Text style={styles.heroStatLabel}>مبالغ معلقة (بانتظار الرمز)</Text>
            <Text style={[styles.heroStatVal, { color: Colors.goldChampagne }]}>
              {formatSar(data.totals.total_held ?? 0)}
            </Text>
            <Text style={styles.heroStatSub}>
              {data.totals.held_count ?? 0} فاتورة
              {(data.totals.overdue_held_count ?? 0) > 0
                ? ` · منها ${data.totals.overdue_held_count} متأخرة`
                : ''}
            </Text>
          </View>
          <View style={styles.heroStat}>
            <Text style={styles.heroStatLabel}>إجمالي التحويلات المسوّاة</Text>
            <Text style={[styles.heroStatVal, { color: Colors.emerald400 }]}>
              {formatSar(data.totals.total_settled)}
            </Text>
            <Text style={styles.heroStatSub}>الأرباح: {formatSar(data.totals.total_earned)}</Text>
          </View>
        </View>
      </LinearGradient>

      {/* Held Paid Invoices Awaiting Attendance Code */}
      {(data.held_invoices || []).length > 0 && (
        <View style={{ gap: 10 }}>
          <SectionHeader
            title={`مبالغ معلقة بانتظار رمز الحضور (${data.totals.held_count ?? data.held_invoices!.length})`}
            actionLabel="تصفية المتأخرة"
            onAction={() =>
              router.push({
                pathname: '/(admin)/provider-invoices',
                params: { attendance_status: 'overdue_held' },
              })
            }
          />
          {data.held_invoices!.map((hInv) => (
            <View
              key={hInv.id}
              style={[
                styles.card,
                hInv.is_held_overdue
                  ? { borderColor: Colors.danger, backgroundColor: Colors.dangerBg }
                  : { borderColor: Colors.warningBorder, backgroundColor: Colors.warningBg },
              ]}
            >
              <View style={styles.rowBetween}>
                <Text style={styles.cardTitle}>{hInv.invoice_number}</Text>
                <StatusBadge
                  label={
                    hInv.is_held_overdue
                      ? `متأخر (${hInv.held_duration_label || '+48 س'})`
                      : hInv.held_duration_label || 'مبلغ معلق'
                  }
                  tone={hInv.is_held_overdue ? 'danger' : 'warning'}
                />
              </View>
              <Text style={styles.cardSub}>
                {hInv.provider?.business_name || '—'} · العميل: {hInv.customer_name} ({hInv.customer_phone})
              </Text>
              <View style={styles.rowBetween}>
                <Text
                  style={[
                    styles.balanceVal,
                    { color: hInv.is_held_overdue ? Colors.danger : Colors.warningText },
                  ]}
                >
                  {formatSar(hInv.amount)}
                </Text>
                <ThiqaButton
                  title="حسم وفك التعليق"
                  size="sm"
                  variant={hInv.is_held_overdue ? 'danger' : 'emerald'}
                  loading={confirmAttendanceMut.isPending}
                  onPress={() =>
                    Alert.alert(
                      'تأكيد الحضور وفك التعليق',
                      `تأكيد الحضور إدارياً وفك تعليق ${formatSar(hInv.amount)} وإضافته لمحفظة مقدم الخدمة؟`,
                      [
                        { text: 'إلغاء', style: 'cancel' },
                        {
                          text: 'تأكيد وفك التعليق',
                          onPress: () => confirmAttendanceMut.mutate(hInv.id),
                        },
                      ]
                    )
                  }
                />
              </View>
            </View>
          ))}
        </View>
      )}

      {/* Active Settlement Form */}
      {settlingProvider && (
        <ThiqaCard style={{ borderColor: Colors.emerald600, borderWidth: 1.5 }}>
          <View style={styles.formHeader}>
            <Text style={styles.formTitle}>تسوية محفظة: {settlingProvider.business_name}</Text>
            <Pressable onPress={() => setSettlingProvider(null)}>
              <Ionicons name="close-circle" size={24} color={Colors.inkMuted} />
            </Pressable>
          </View>
          <Text style={styles.bankInfo}>
            الرصيد المستحق: {formatSar(settlingProvider.wallet_balance)}
            {'\n'}البنك: {settlingProvider.bank_name || '—'} · الآيبان: {settlingProvider.iban || '—'}
          </Text>

          <View style={styles.modeRow}>
            <Pressable
              style={[styles.modeBtn, settleMode === 'full' && styles.modeBtnActive]}
              onPress={() => setSettleMode('full')}
            >
              <Text style={[styles.modeTxt, settleMode === 'full' && styles.modeTxtActive]}>
                تسوية كاملة ({formatSar(settlingProvider.wallet_balance)})
              </Text>
            </Pressable>
            <Pressable
              style={[styles.modeBtn, settleMode === 'partial' && styles.modeBtnActive]}
              onPress={() => setSettleMode('partial')}
            >
              <Text style={[styles.modeTxt, settleMode === 'partial' && styles.modeTxtActive]}>
                تسوية جزئية
              </Text>
            </Pressable>
          </View>

          {settleMode === 'partial' && (
            <ThiqaInput
              label="مبلغ التسوية الجزئية (ر.س)"
              required
              ltr
              keyboardType="decimal-pad"
              value={settleAmount}
              onChangeText={setSettleAmount}
            />
          )}
          <ThiqaInput
            label="رقم مرجع الحوالة البنكية (اختياري)"
            ltr
            value={settleRef}
            onChangeText={setSettleRef}
          />
          <ThiqaInput
            label="ملاحظات إدارية (اختياري)"
            value={settleNotes}
            onChangeText={setSettleNotes}
          />
          <ThiqaButton
            title="اعتماد وتسجيل الحوالة البنكية"
            icon="cash-outline"
            loading={settleMut.isPending}
            onPress={() => settleMut.mutate()}
          />
        </ThiqaCard>
      )}

      {/* Providers with Balance */}
      <SectionHeader
        title={`مقدمو الخدمات ذوو الأرصدة (${data.providers_with_balance.length})`}
      />
      {data.providers_with_balance.length === 0 ? (
        <EmptyState title="لا توجد مستحقات معلقة" subtitle="جميع محافظ مقدمي الخدمات مسوّاة بالكامل." />
      ) : (
        data.providers_with_balance.map((p) => (
          <View key={p.id} style={styles.card}>
            <View style={styles.rowBetween}>
              <View style={{ flex: 1 }}>
                <Text style={styles.cardTitle}>{p.business_name}</Text>
                <Text style={styles.cardSub}>
                  {p.name} · {p.phone}
                </Text>
              </View>
              <Text style={styles.balanceVal}>{formatSar(p.wallet_balance)}</Text>
            </View>
            <Text style={styles.bankSmall}>
              البنك: {p.bank_name || 'غير محدد'} · IBAN: {p.iban || '—'}
            </Text>
            <View style={styles.btnRow}>
              <ThiqaButton
                title="تسوية المحفظة"
                icon="wallet-outline"
                size="sm"
                onPress={() => {
                  setSettlingProvider(p);
                  setSettleMode('full');
                  setSettleAmount('');
                }}
                style={{ flex: 1 }}
              />
              <ThiqaButton
                title="ملف المزود"
                icon="person-outline"
                size="sm"
                variant="outline"
                onPress={() => router.push(`/(admin)/provider/${p.id}`)}
              />
            </View>
          </View>
        ))
      )}

      {/* Global Wallet Ledger */}
      <SectionHeader
        title="سجل حركات المحافظ العام (أحدث 30 حركة)"
      />
      {data.recent_transactions.length === 0 ? (
        <EmptyState title="لا توجد حركات مالية بعد" />
      ) : (
        data.recent_transactions.map((tx) => {
          const isPayout = tx.type === 'payout';
          return (
            <View key={tx.id} style={styles.txCard}>
              <View style={styles.rowBetween}>
                <StatusBadge
                  label={tx.type_label}
                  tone={isPayout ? 'warning' : tx.type === 'credit' ? 'success' : 'neutral'}
                />
                <Text style={[styles.txAmt, { color: isPayout ? Colors.danger : Colors.emerald700 }]}>
                  {isPayout ? '-' : '+'} {formatSar(tx.amount)}
                </Text>
              </View>
              {tx.provider_name && <Text style={styles.txProvider}>{tx.provider_name}</Text>}
              <Text style={styles.txMeta}>
                الرصيد بعد العملية: {formatSar(tx.balance_after)}
                {tx.invoice_number ? ` · فاتورة ${tx.invoice_number}` : ''}
                {tx.reference ? ` · مرجع: ${tx.reference}` : ''}
              </Text>
              {tx.notes ? <Text style={styles.txNotes}>{tx.notes}</Text> : null}
              <Text style={styles.txDate}>{formatDateTime(tx.created_at)}</Text>
            </View>
          );
        })
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  hero: { borderRadius: Radii.xl, padding: 20, gap: 6, ...Shadows.elevated },
  heroLabel: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.goldChampagne },
  heroVal: { fontFamily: Fonts.black, fontSize: 28, color: Colors.white },
  heroGrid: { flexDirection: 'row', gap: 12, marginTop: 12 },
  heroStat: {
    flex: 1,
    backgroundColor: 'rgba(255,255,255,0.08)',
    borderRadius: Radii.md,
    padding: 12,
    gap: 3,
  },
  heroStatLabel: { fontFamily: Fonts.semiBold, fontSize: 11, color: '#cbd5e1' },
  heroStatVal: { fontFamily: Fonts.black, fontSize: 15, color: Colors.white },
  heroStatSub: { fontFamily: Fonts.medium, fontSize: 10.5, color: '#cbd5e1' },
  formHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.emerald900, flex: 1 },
  bankInfo: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkMuted, marginBottom: 12, lineHeight: 20 },
  modeRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
  modeBtn: {
    flex: 1,
    paddingVertical: 10,
    paddingHorizontal: 10,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    alignItems: 'center',
  },
  modeBtnActive: { backgroundColor: Colors.emerald800, borderColor: Colors.emerald800 },
  modeTxt: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted, textAlign: 'center' },
  modeTxtActive: { color: Colors.white },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    gap: 6,
    ...Shadows.card,
  },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  cardTitle: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink },
  cardSub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted },
  balanceVal: { fontFamily: Fonts.black, fontSize: 17, color: Colors.emerald700 },
  bankSmall: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkLight },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 6 },
  txCard: {
    backgroundColor: Colors.white,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 13,
    gap: 4,
  },
  txAmt: { fontFamily: Fonts.black, fontSize: 15 },
  txProvider: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink, marginTop: 2 },
  txMeta: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkMuted },
  txNotes: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkLight },
  txDate: { fontFamily: Fonts.medium, fontSize: 10.5, color: Colors.inkLight },
});
