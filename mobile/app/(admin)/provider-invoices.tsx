import React, { useState } from 'react';
import {
  Alert,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { adminApi } from '../../src/api/endpoints';
import { AuthDocViewerModal, type AuthDocTarget } from '../../src/components/AuthDocViewerModal';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaInput,
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import type { ProviderInvoice } from '../../src/types/api';
import { extractApiError, formatDateTime, formatSar, shareLink } from '../../src/utils/format';

const STATUS_FILTERS: Array<{ value: string; label: string }> = [
  { value: '', label: 'الكل' },
  { value: 'pending', label: 'قيد الانتظار' },
  { value: 'paid', label: 'مدفوعة' },
  { value: 'failed', label: 'فاشلة' },
];

export default function AdminProviderInvoicesScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [viewingDoc, setViewingDoc] = useState<AuthDocTarget | null>(null);

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-provider-invoices', search, status],
    queryFn: () =>
      adminApi.providerInvoices({
        search: search.trim() || undefined,
        status: status || undefined,
        page: 1,
      }),
  });

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-provider-invoices'] });
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
    queryClient.invalidateQueries({ queryKey: ['admin-wallets'] });
  };

  const checkMut = useMutation({
    mutationFn: adminApi.providerInvoiceCheckStatus,
    onSuccess: (res) => {
      refreshAll();
      Alert.alert(res.paid ? 'تم تأكيد السداد' : 'حالة البوابة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const confirmMut = useMutation({
    mutationFn: ({ id, method }: { id: number; method: string }) =>
      adminApi.providerInvoiceConfirmPaid(id, method),
    onSuccess: (res) => {
      refreshAll();
      Alert.alert('تم السداد وإيداع المحفظة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const renderItem = ({ item }: { item: ProviderInvoice }) => (
    <View style={styles.card}>
      <View style={styles.topRow}>
        <Text style={styles.num}>{item.invoice_number}</Text>
        <StatusBadge label={item.status_label} tone={statusTone(item.status)} />
      </View>

      {item.provider && (
        <Pressable
          style={styles.providerPill}
          onPress={() => router.push(`/(admin)/provider/${item.provider!.id}`)}
        >
          <Ionicons name="storefront-outline" size={14} color={Colors.emerald800} />
          <Text style={styles.providerTxt}>
            {item.provider.business_name} · {item.provider.service_type_label}
          </Text>
          <Ionicons name="chevron-back" size={14} color={Colors.emerald700} />
        </Pressable>
      )}

      <Text style={styles.title}>{item.title}</Text>
      <Text style={styles.meta}>
        العميل: {item.customer_name} · {item.customer_phone}
      </Text>
      <View style={styles.amountRow}>
        <Text style={styles.amt}>{formatSar(item.amount)}</Text>
        <Text style={styles.subAmt}>
          الإجمالي مع الرسوم: {formatSar(item.total_payable)} ({item.payment_method_label})
        </Text>
      </View>
      <Text style={styles.date}>
        {formatDateTime(item.created_at)}
        {item.is_wallet_credited ? ' · ✓ مضافة للمحفظة' : ''}
      </Text>

      <View style={styles.btnRow}>
        <ThiqaButton
          title="مشاركة الرابط"
          icon="share-social-outline"
          size="sm"
          variant="outline"
          onPress={() =>
            shareLink(
              `فاتورة ${item.invoice_number}`,
              `رابط سداد الفاتورة (${item.title}):`,
              item.public_payment_url
            )
          }
        />

        {item.has_attachment && (
          <ThiqaButton
            title="عرض المرفق"
            icon="attach-outline"
            size="sm"
            variant="ghost"
            onPress={() =>
              setViewingDoc({
                label: `مرفق الفاتورة ${item.invoice_number}`,
                url: `/admin/provider-invoices/${item.id}/attachment`,
                isPdf: !item.attachment_is_image,
              })
            }
          />
        )}

        {!item.is_paid && (
          <>
            <ThiqaButton
              title="فحص البوابة"
              icon="sync-outline"
              size="sm"
              variant="amber"
              loading={checkMut.isPending}
              onPress={() => checkMut.mutate(item.id)}
            />
            <ThiqaButton
              title="تأكيد سداد وإيداع"
              icon="checkmark-done-outline"
              size="sm"
              loading={confirmMut.isPending}
              onPress={() =>
                Alert.alert(
                  'تأكيد السداد وإيداع المحفظة',
                  `تأكيد سداد الفاتورة ${item.invoice_number} بمبلغ ${formatSar(item.amount)} وإضافتها لمحفظة مقدم الخدمة؟`,
                  [
                    { text: 'إلغاء', style: 'cancel' },
                    {
                      text: 'تأكيد',
                      onPress: () =>
                        confirmMut.mutate({
                          id: item.id,
                          method: item.payment_method || 'standard',
                        }),
                    },
                  ]
                )
              }
            />
          </>
        )}
      </View>
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: Colors.canvas }}>
      <FlatList
        data={data?.data || []}
        keyExtractor={(i) => String(i.id)}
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
        ListHeaderComponent={
          <View style={{ gap: 10, marginBottom: 14 }}>
            <ThiqaInput
              label="بحث في فواتير المزودين"
              placeholder="بحث برقم الفاتورة، العميل، الجوال أو المنشأة..."
              value={search}
              onChangeText={setSearch}
            />
            <View style={styles.filterRow}>
              {STATUS_FILTERS.map((f) => {
                const active = status === f.value;
                return (
                  <Pressable
                    key={f.value || 'all'}
                    onPress={() => setStatus(f.value)}
                    style={[styles.chip, active && styles.chipActive]}
                  >
                    <Text style={[styles.chipTxt, active && styles.chipTxtActive]}>{f.label}</Text>
                  </Pressable>
                );
              })}
            </View>
            {isLoading && <ListSkeleton count={4} />}
            {error && <ErrorState message={extractApiError(error)} onRetry={refetch} />}
          </View>
        }
        ListEmptyComponent={
          !isLoading && !error ? (
            <EmptyState
              title="لا توجد فواتير لمقدمي الخدمات"
              subtitle="ستظهر هنا جميع الفواتير الصادرة من مقدمي الخدمات لمتابعتها وتأكيد سدادها."
            />
          ) : undefined
        }
        renderItem={renderItem}
      />

      <AuthDocViewerModal doc={viewingDoc} onClose={() => setViewingDoc(null)} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 34 },
  filterRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  chip: {
    paddingHorizontal: 14,
    paddingVertical: 7,
    borderRadius: Radii.pill,
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  chipActive: { backgroundColor: Colors.emerald800, borderColor: Colors.emerald800 },
  chipTxt: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  chipTxtActive: { color: Colors.white },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    marginBottom: 12,
    gap: 5,
    ...Shadows.card,
  },
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  num: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald800 },
  providerPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    backgroundColor: Colors.emerald50,
    borderRadius: Radii.md,
    paddingHorizontal: 10,
    paddingVertical: 6,
    alignSelf: 'flex-start',
    marginTop: 2,
  },
  providerTxt: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.emerald900 },
  title: { fontFamily: Fonts.extraBold, fontSize: 14.5, color: Colors.ink, marginTop: 2 },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkMuted },
  amountRow: { marginTop: 2, gap: 2 },
  amt: { fontFamily: Fonts.black, fontSize: 16, color: Colors.emerald700 },
  subAmt: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkLight },
  date: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
});
