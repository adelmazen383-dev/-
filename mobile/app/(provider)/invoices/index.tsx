import React, { useState } from 'react';
import {
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../../src/api/endpoints';
import { ListSkeleton } from '../../../src/components/Skeleton';
import { EmptyState, ErrorState, StatusBadge, statusTone } from '../../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar } from '../../../src/utils/format';

const FILTERS = [
  { key: '', label: 'الكل' },
  { key: 'held', label: 'مبالغ معلقة' },
  { key: 'paid', label: 'مدفوعة' },
  { key: 'pending', label: 'بانتظار الدفع' },
  { key: 'failed', label: 'فشلت' },
];

export default function ProviderInvoicesListScreen() {
  const router = useRouter();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-invoices', search, status, page],
    queryFn: () =>
      providerApi.invoices({
        search: search.trim() || undefined,
        status: status || undefined,
        page,
      }),
  });

  return (
    <View style={styles.screen}>
      {/* Search & Status Filters */}
      <View style={styles.controls}>
        <View style={styles.searchBox}>
          <Ionicons name="search-outline" size={18} color={Colors.inkLight} />
          <TextInput
            value={search}
            onChangeText={(v) => {
              setSearch(v);
              setPage(1);
            }}
            placeholder="بحث برقم الفاتورة، العميل، الجوال..."
            placeholderTextColor={Colors.inkLight}
            style={styles.searchInput}
          />
          {search ? (
            <Pressable onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={18} color={Colors.inkLight} />
            </Pressable>
          ) : null}
        </View>

        <View style={styles.filterRow}>
          {FILTERS.map((f) => {
            const active = status === f.key;
            return (
              <Pressable
                key={f.key || 'all'}
                onPress={() => {
                  setStatus(f.key);
                  setPage(1);
                }}
                style={[styles.filterPill, active ? styles.filterPillActive : null]}
              >
                <Text style={[styles.filterText, active ? styles.filterTextActive : null]}>
                  {f.label}
                </Text>
              </Pressable>
            );
          })}
        </View>
      </View>

      {isLoading ? (
        <View style={{ padding: 16 }}>
          <ListSkeleton count={6} />
        </View>
      ) : error ? (
        <View style={{ padding: 16 }}>
          <ErrorState message={extractApiError(error)} onRetry={refetch} />
        </View>
      ) : (
        <FlatList
          data={data?.data || []}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.listContent}
          refreshControl={
            <RefreshControl
              refreshing={isRefetching}
              onRefresh={() => { void refetch(); }}
              tintColor={Colors.emerald700}
            />
          }
          ListEmptyComponent={
            <EmptyState
              icon="receipt-outline"
              title="لا توجد فواتير مطابقة"
              subtitle="يمكنك إنشاء فاتورة جديدة ومشاركة رابط الدفع مع العميل فوراً."
              actionTitle="إنشاء فاتورة جديدة"
              onAction={() => router.push('/(provider)/invoices/create')}
            />
          }
          renderItem={({ item }) => (
            <TouchableOpacity
              activeOpacity={0.82}
              style={styles.card}
              onPress={() => router.push(`/(provider)/invoices/${item.id}`)}
            >
              <View style={styles.cardTop}>
                <Text style={styles.invNum}>{item.invoice_number}</Text>
                <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                  <StatusBadge label={item.status_label} tone={statusTone(item.status)} />
                  {item.is_amount_held ? (
                    <StatusBadge label="مبلغ معلق — أدخل الرمز" tone="warning" />
                  ) : item.attendance_verification_required && item.is_attendance_verified ? (
                    <StatusBadge label="تم تأكيد الحضور" tone="success" />
                  ) : null}
                </View>
              </View>
              <Text style={styles.customerName}>{item.customer_name}</Text>
              <Text style={styles.invTitle} numberOfLines={1}>
                {item.title}
              </Text>
              <View style={styles.cardBottom}>
                <Text style={styles.date}>{formatDateTime(item.created_at)}</Text>
                <Text style={styles.amount}>{formatSar(item.amount)}</Text>
              </View>
            </TouchableOpacity>
          )}
          ListFooterComponent={
            data && data.meta.last_page > 1 ? (
              <View style={styles.pagination}>
                <Pressable
                  disabled={page <= 1}
                  onPress={() => setPage((p) => Math.max(1, p - 1))}
                  style={[styles.pageBtn, page <= 1 ? { opacity: 0.4 } : null]}
                >
                  <Text style={styles.pageBtnText}>السابق</Text>
                </Pressable>
                <Text style={styles.pageInfo}>
                  صفحة {data.meta.current_page} من {data.meta.last_page}
                </Text>
                <Pressable
                  disabled={page >= data.meta.last_page}
                  onPress={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
                  style={[styles.pageBtn, page >= data.meta.last_page ? { opacity: 0.4 } : null]}
                >
                  <Text style={styles.pageBtnText}>التالي</Text>
                </Pressable>
              </View>
            ) : undefined
          }
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Colors.canvas },
  controls: {
    backgroundColor: Colors.white,
    paddingHorizontal: 16,
    paddingVertical: 12,
    borderBottomWidth: 1,
    borderBottomColor: Colors.border,
    gap: 10,
  },
  searchBox: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.border,
    borderRadius: Radii.md,
    paddingHorizontal: 12,
    gap: 8,
  },
  searchInput: {
    flex: 1,
    fontFamily: Fonts.semiBold,
    fontSize: 13.5,
    color: Colors.ink,
    paddingVertical: 9,
    textAlign: 'right',
  },
  filterRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  filterPill: {
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: Radii.pill,
    backgroundColor: Colors.canvas,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  filterPillActive: { backgroundColor: Colors.emerald900, borderColor: Colors.emerald900 },
  filterText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  filterTextActive: { color: Colors.white },
  listContent: { padding: 16, gap: 12, paddingBottom: 32 },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    ...Shadows.card,
  },
  cardTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  invNum: { fontFamily: Fonts.black, fontSize: 13, color: Colors.emerald800 },
  customerName: { fontFamily: Fonts.extraBold, fontSize: 15, color: Colors.ink, marginTop: 6 },
  invTitle: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.inkMuted, marginTop: 2 },
  cardBottom: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 10,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: '#f1f5f9',
  },
  date: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkLight },
  amount: { fontFamily: Fonts.black, fontSize: 16, color: Colors.emerald700 },
  pagination: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 8,
  },
  pageBtn: {
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: Radii.md,
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.borderStrong,
  },
  pageBtnText: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.ink },
  pageInfo: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
});
