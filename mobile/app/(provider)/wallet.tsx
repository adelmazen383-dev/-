import React, { useState } from 'react';
import {
  Alert,
  FlatList,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  MetricTile,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import {
  extractApiError,
  formatDateTime,
  formatSar,
  normalizeAttendanceCodeInput,
} from '../../src/utils/format';

export default function ProviderWalletScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [codes, setCodes] = useState<Record<number, string>>({});

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-wallet', page],
    queryFn: () => providerApi.wallet(page),
  });

  const verifyHeldMut = useMutation({
    mutationFn: ({ invoiceId, rawCode }: { invoiceId: number; rawCode: string }) => {
      const normalized = normalizeAttendanceCodeInput(rawCode);
      if (normalized.length !== 6) {
        throw new Error('يرجى إدخال رمز التحقق المكون من 6 أرقام من العميل.');
      }
      return providerApi.invoiceVerifyAttendance(invoiceId, normalized);
    },
    onSuccess: (res, vars) => {
      setCodes((prev) => ({ ...prev, [vars.invoiceId]: '' }));
      queryClient.invalidateQueries({ queryKey: ['provider-wallet'] });
      queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['provider-invoices'] });
      Alert.alert('تم فك التعليق وإيداع المحفظة!', res.message);
    },
    onError: (err) => Alert.alert('تعذر التحقق', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <View style={{ padding: 16 }}>
        <ListSkeleton count={5} />
      </View>
    );
  }

  if (error || !data) {
    return (
      <View style={{ padding: 16 }}>
        <ErrorState message={extractApiError(error)} onRetry={refetch} />
      </View>
    );
  }

  const { summary, transactions } = data;
  const heldInvoices = data.held_invoices || [];
  const heldBalance = Number(summary.held_balance ?? 0);
  const heldCount = Number(summary.held_invoices_count ?? heldInvoices.length);

  return (
    <FlatList
      data={transactions}
      keyExtractor={(tx) => String(tx.id)}
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl
          refreshing={isRefetching}
          onRefresh={() => { void refetch(); }}
          tintColor={Colors.emerald700}
        />
      }
      ListHeaderComponent={
        <View style={{ gap: 12, marginBottom: 14 }}>
          <LinearGradient
            colors={[Colors.emerald900, Colors.obsidian]}
            style={styles.hero}
          >
            <Text style={styles.heroLabel}>الرصيد الحالي القابل للتحويل</Text>
            <Text style={styles.heroBalance}>{formatSar(summary.wallet_balance)}</Text>
            <Text style={styles.heroHint}>
              تُضاف مبالغ الفواتير المؤكدة تلقائياً ويتم تحويل الرصيد إلى حسابك البنكي عند التسوية مع الإدارة.
            </Text>
          </LinearGradient>

          <View style={{ flexDirection: 'row', gap: 12 }}>
            <MetricTile
              label="المبالغ المعلقة (بانتظار الرمز)"
              value={formatSar(heldBalance)}
              sub={`${heldCount} فاتورة مدفوعة`}
              accentColor={Colors.warning}
            />
            <MetricTile
              label="إجمالي الأرباح المحصّلة"
              value={formatSar(summary.total_earned)}
              sub={`محوّل: ${formatSar(summary.total_settled)}`}
              accentColor={Colors.emerald700}
            />
          </View>

          {heldInvoices.length > 0 && (
            <ThiqaCard style={styles.heldSection}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                <Ionicons name="lock-closed" size={18} color={Colors.warningText} />
                <Text style={styles.heldSectionTitle}>
                  مبالغ معلقة بانتظار إدخال رمز الحضور ({heldInvoices.length})
                </Text>
              </View>
              <Text style={styles.heldSectionSub}>
                أدخل رمز التحقق المكون من 6 أرقام من العميل عند الحضور لإضافة المبلغ فوراً إلى رصيد محفظتك.
              </Text>
              {heldInvoices.map((hInv) => (
                <View key={hInv.id} style={styles.heldItem}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                    <Text style={styles.heldInvNum}>{hInv.invoice_number}</Text>
                    <Text style={styles.heldInvAmt}>{formatSar(hInv.amount)}</Text>
                  </View>
                  <Text style={styles.heldInvMeta}>
                    {hInv.customer_name} · {hInv.title}
                  </Text>
                  <View style={styles.heldInputRow}>
                    <TextInput
                      value={codes[hInv.id] || ''}
                      onChangeText={(v) =>
                        setCodes((prev) => ({ ...prev, [hInv.id]: normalizeAttendanceCodeInput(v) }))
                      }
                      placeholder="6 أرقام"
                      placeholderTextColor={Colors.inkLight}
                      keyboardType="number-pad"
                      maxLength={6}
                      style={styles.heldCodeInput}
                    />
                    <ThiqaButton
                      title="فك التعليق"
                      size="sm"
                      variant="amber"
                      loading={verifyHeldMut.isPending}
                      onPress={() =>
                        verifyHeldMut.mutate({ invoiceId: hInv.id, rawCode: codes[hInv.id] || '' })
                      }
                    />
                  </View>
                </View>
              ))}
            </ThiqaCard>
          )}

          <ThiqaCard>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 8 }}>
              <Ionicons name="business-outline" size={18} color={Colors.emerald700} />
              <Text style={styles.cardTitle}>بيانات الحساب البنكي المسجلة</Text>
            </View>
            <Text style={styles.bankLine}>البنك: {summary.bank_name || 'غير محدد'}</Text>
            <Text style={styles.bankLine}>صاحب الحساب: {summary.bank_account_name || 'غير محدد'}</Text>
            <Text style={styles.iban}>{summary.iban || 'لم يتم تسجيل IBAN'}</Text>
            <ThiqaButton
              title="عرض الحساب الموثّق"
              variant="ghost"
              size="sm"
              onPress={() => router.push('/(provider)/profile')}
              style={{ marginTop: 10 }}
            />
          </ThiqaCard>

          <Text style={styles.ledgerHeading}>سجل حركات المحفظة</Text>
        </View>
      }
      ListEmptyComponent={
        <EmptyState
          icon="wallet-outline"
          title="لا توجد حركات مالية بعد"
          subtitle="ستظهر هنا كل إيداعات الفواتير المدفوعة والتحويلات البنكية لحسابك."
        />
      }
      renderItem={({ item }) => (
        <View style={styles.txCard}>
          <View style={{ flex: 1 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <StatusBadge
                label={item.type_label}
                tone={item.type === 'credit' ? 'success' : 'info'}
              />
              {item.reference ? <Text style={styles.ref}>{item.reference}</Text> : null}
            </View>
            {item.notes ? <Text style={styles.txNotes}>{item.notes}</Text> : null}
            <Text style={styles.txDate}>
              {formatDateTime(item.created_at)} · الرصيد بعد العملية: {formatSar(item.balance_after)}
            </Text>
          </View>
          <Text
            style={[
              styles.txAmt,
              { color: item.type === 'credit' ? Colors.emerald700 : Colors.danger },
            ]}
          >
            {item.type === 'credit' ? '+' : '-'}
            {formatSar(item.amount)}
          </Text>
        </View>
      )}
    />
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 32 },
  hero: { borderRadius: Radii.xl, padding: 20, ...Shadows.elevated },
  heroLabel: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.goldChampagne },
  heroBalance: { fontFamily: Fonts.black, fontSize: 30, color: Colors.white, marginTop: 6 },
  heroHint: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.emerald100, marginTop: 6, lineHeight: 19 },
  cardTitle: { fontFamily: Fonts.black, fontSize: 14, color: Colors.ink },
  bankLine: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary, marginTop: 3 },
  iban: { fontFamily: Fonts.black, fontSize: 13, color: Colors.info, marginTop: 6, textAlign: 'left' },
  ledgerHeading: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginTop: 4 },
  txCard: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 14,
    marginBottom: 10,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    ...Shadows.card,
  },
  ref: { fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.inkMuted },
  txNotes: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary, marginTop: 5 },
  txDate: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight, marginTop: 4 },
  txAmt: { fontFamily: Fonts.black, fontSize: 15 },
  heldSection: {
    backgroundColor: Colors.warningBg,
    borderWidth: 1.5,
    borderColor: Colors.warningBorder,
    gap: 10,
  },
  heldSectionTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.warningText, flex: 1 },
  heldSectionSub: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkSecondary, lineHeight: 18 },
  heldItem: {
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.warningBorder,
    borderRadius: Radii.md,
    padding: 12,
    gap: 6,
  },
  heldInvNum: { fontFamily: Fonts.black, fontSize: 12.5, color: Colors.emerald800 },
  heldInvAmt: { fontFamily: Fonts.black, fontSize: 14, color: Colors.warningText },
  heldInvMeta: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkMuted },
  heldInputRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 2 },
  heldCodeInput: {
    flex: 1,
    minHeight: 40,
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.borderStrong,
    borderRadius: Radii.md,
    paddingHorizontal: 10,
    fontFamily: Fonts.black,
    fontSize: 16,
    letterSpacing: 3,
    color: Colors.ink,
    textAlign: 'center',
  },
});
