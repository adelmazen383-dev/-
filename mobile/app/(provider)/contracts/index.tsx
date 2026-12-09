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
import { useAuth } from '../../../src/context/AuthContext';
import { ListSkeleton } from '../../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  statusTone,
} from '../../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../../src/theme/tokens';
import type { ProviderAccount } from '../../../src/types/api';
import { extractApiError, formatSar, formatShortDate } from '../../../src/utils/format';

export default function ProviderContractsListScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const provider = user as ProviderAccount;

  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-contracts', search, status],
    queryFn: () =>
      providerApi.contracts({
        search: search.trim() || undefined,
        status: status || undefined,
      }),
    enabled: Boolean(provider?.is_serviced_suites),
  });

  if (!provider?.is_serviced_suites) {
    return (
      <View style={{ flex: 1, padding: 16 }}>
        <EmptyState
          icon="shield-outline"
          title="حصرياً للأجنحة الفندقية والشقق المخدومة"
          subtitle="خاصية العقود الإلكترونية متاحة لمقدمي خدمة الأجنحة الفندقية والعقارات المخدومة."
        />
      </View>
    );
  }

  return (
    <View style={styles.screen}>
      <View style={styles.topBar}>
        <View style={styles.searchBox}>
          <Ionicons name="search-outline" size={18} color={Colors.inkLight} />
          <TextInput
            value={search}
            onChangeText={setSearch}
            placeholder="بحث برقم العقد أو اسم المستأجر..."
            placeholderTextColor={Colors.inkLight}
            style={styles.searchInput}
          />
        </View>
        {provider.can_operate && (
          <ThiqaButton
            title="عقد جديد"
            icon="add"
            size="sm"
            onPress={() => router.push('/(provider)/contracts/create')}
          />
        )}
      </View>

      <View style={styles.filters}>
        {[
          { k: '', l: 'الكل' },
          { k: 'pending', l: 'قيد التوقيع' },
          { k: 'signed', l: 'موقّع نهائياً' },
          { k: 'cancelled', l: 'ملغى' },
        ].map((f) => (
          <Pressable
            key={f.k || 'all'}
            onPress={() => setStatus(f.k)}
            style={[styles.pill, status === f.k ? styles.pillActive : null]}
          >
            <Text style={[styles.pillText, status === f.k ? { color: Colors.white } : null]}>
              {f.l}
            </Text>
          </Pressable>
        ))}
      </View>

      {isLoading ? (
        <View style={{ padding: 16 }}>
          <ListSkeleton count={4} />
        </View>
      ) : error ? (
        <View style={{ padding: 16 }}>
          <ErrorState message={extractApiError(error)} onRetry={refetch} />
        </View>
      ) : (
        <FlatList
          data={data?.data || []}
          keyExtractor={(c) => String(c.id)}
          contentContainerStyle={styles.list}
          refreshControl={
            <RefreshControl
              refreshing={isRefetching}
              onRefresh={() => { void refetch(); }}
              tintColor={Colors.emerald700}
            />
          }
          ListEmptyComponent={
            <EmptyState
              icon="document-text-outline"
              title="لا توجد عقود إلكترونية بعد"
              subtitle="أنشئ عقد إيجار إلكتروني موثّق بملف PDF ورابط توقيع رقمي فوري."
              actionTitle={provider.can_operate ? 'إنشاء عقد جديد' : undefined}
              onAction={provider.can_operate ? () => router.push('/(provider)/contracts/create') : undefined}
            />
          }
          renderItem={({ item }) => (
            <TouchableOpacity
              style={styles.card}
              activeOpacity={0.82}
              onPress={() => router.push(`/(provider)/contracts/${item.id}`)}
            >
              <View style={styles.row}>
                <Text style={styles.num}>{item.contract_number}</Text>
                <StatusBadge label={item.status_label} tone={statusTone(item.status)} />
              </View>
              <Text style={styles.lessee}>المستأجر: {item.lessee_name}</Text>
              <Text style={styles.prop} numberOfLines={1}>
                {item.property_details}
              </Text>
              <View style={styles.bottom}>
                <Text style={styles.dates}>
                  {formatShortDate(item.start_date)} → {formatShortDate(item.end_date)}
                </Text>
                <Text style={styles.rent}>{formatSar(item.rent_amount)}</Text>
              </View>
            </TouchableOpacity>
          )}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Colors.canvas },
  topBar: {
    backgroundColor: Colors.white,
    padding: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    borderBottomWidth: 1,
    borderBottomColor: Colors.border,
  },
  searchBox: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: Colors.canvasSoft,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    paddingHorizontal: 10,
    gap: 6,
  },
  searchInput: { flex: 1, fontFamily: Fonts.semiBold, fontSize: 13, paddingVertical: 8, textAlign: 'right', color: Colors.ink },
  filters: {
    flexDirection: 'row',
    gap: 8,
    paddingHorizontal: 16,
    paddingTop: 12,
    flexWrap: 'wrap',
  },
  pill: {
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: Radii.pill,
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  pillActive: { backgroundColor: Colors.emerald900, borderColor: Colors.emerald900 },
  pillText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  list: { padding: 16, gap: 12, paddingBottom: 32 },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    ...Shadows.card,
  },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  num: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald800 },
  lessee: { fontFamily: Fonts.extraBold, fontSize: 14.5, color: Colors.ink, marginTop: 6 },
  prop: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.inkMuted, marginTop: 2 },
  bottom: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 10,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: '#f1f5f9',
  },
  dates: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkLight },
  rent: { fontFamily: Fonts.black, fontSize: 15, color: Colors.emerald700 },
});
