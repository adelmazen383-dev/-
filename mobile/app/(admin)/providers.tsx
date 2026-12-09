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
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { adminApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import { extractApiError, formatSar } from '../../src/utils/format';

export default function AdminProvidersScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [approvalFilter, setApprovalFilter] = useState<string>('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-providers', approvalFilter],
    queryFn: () =>
      adminApi.providers({
        approval_status: approvalFilter || undefined,
      }),
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-providers'] });
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
  };

  const approveMut = useMutation({
    mutationFn: adminApi.providerApprove,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم الاعتماد', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const rejectMut = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      adminApi.providerReject(id, reason),
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم الرفض', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const subMut = useMutation({
    mutationFn: (id: number) => adminApi.providerActivateSub(id, 1, 0),
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم التفعيل', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const settleMut = useMutation({
    mutationFn: (id: number) => adminApi.providerSettleWallet(id, 'full'),
    onSuccess: (res) => {
      refresh();
      Alert.alert('تمت التسوية', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  return (
    <View style={{ flex: 1, backgroundColor: Colors.canvas }}>
      <View style={styles.filters}>
        {[
          { k: '', l: 'الكل' },
          { k: 'pending', l: 'بانتظار الاعتماد' },
          { k: 'approved', l: 'معتمد' },
          { k: 'rejected', l: 'مرفوض' },
        ].map((f) => (
          <Pressable
            key={f.k || 'all'}
            onPress={() => setApprovalFilter(f.k)}
            style={[styles.pill, approvalFilter === f.k ? styles.pillActive : null]}
          >
            <Text style={[styles.pillText, approvalFilter === f.k ? { color: Colors.white } : null]}>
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
          keyExtractor={(p) => String(p.id)}
          contentContainerStyle={styles.list}
          refreshControl={
            <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
          }
          ListEmptyComponent={<EmptyState title="لا يوجد مقدمو خدمات مطابقون" />}
          renderItem={({ item }) => (
            <View style={styles.card}>
              <View style={styles.row}>
                <Text style={styles.biz}>{item.business_name}</Text>
                <StatusBadge
                  label={item.approval_status_label}
                  tone={statusTone(item.approval_status)}
                />
              </View>
              <Text style={styles.meta}>
                {item.name} · {item.service_type_label} · {item.phone}
              </Text>
              <Text style={styles.meta}>
                الهوية: {item.national_id_number || '—'} · السجل التجاري: {item.commercial_register || '—'} · الوثائق: {item.documents?.length || 0}
              </Text>
              <View style={styles.statsRow}>
                <Text style={styles.statText}>
                  {item.is_first_month_free_trial ? 'الشهر الأول مجاني' : `الاشتراك: ${item.subscription_status_label}`}
                </Text>
                <Text style={styles.walletText}>المحفظة: {formatSar(item.wallet_balance)}</Text>
              </View>

              <View style={styles.actions}>
                <ThiqaButton
                  title="ملف ووثائق مقدم الخدمة"
                  icon="folder-open-outline"
                  size="sm"
                  variant="obsidian"
                  onPress={() => router.push(`/(admin)/provider/${item.id}`)}
                  style={{ flex: 1 }}
                />
                {item.approval_status !== 'approved' && (
                  <ThiqaButton
                    title="اعتماد (+شهر مجاني)"
                    icon="checkmark-circle-outline"
                    size="sm"
                    onPress={() => approveMut.mutate(item.id)}
                  />
                )}
              </View>
              <View style={styles.actions}>
                {item.approval_status === 'pending' && (
                  <ThiqaButton
                    title="رفض"
                    size="sm"
                    variant="danger"
                    onPress={() =>
                      rejectMut.mutate({
                        id: item.id,
                        reason: 'الوثائق المرفوعة غير مكتملة أو غير واضحة.',
                      })
                    }
                  />
                )}
                <ThiqaButton
                  title="+1 شهر اشتراك"
                  size="sm"
                  variant="outline"
                  onPress={() => subMut.mutate(item.id)}
                />
                {item.wallet_balance > 0 && (
                  <ThiqaButton
                    title="تصفير المحفظة"
                    size="sm"
                    variant="amber"
                    onPress={() =>
                      Alert.alert(
                        'تأكيد تحويل وتصفير المحفظة',
                        `تأكيد تحويل ${formatSar(item.wallet_balance)} إلى ${item.business_name}؟`,
                        [
                          { text: 'إلغاء', style: 'cancel' },
                          { text: 'تأكيد التحويل', onPress: () => settleMut.mutate(item.id) },
                        ]
                      )
                    }
                  />
                )}
              </View>
            </View>
          )}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  filters: { flexDirection: 'row', gap: 8, padding: 14, flexWrap: 'wrap', backgroundColor: Colors.white, borderBottomWidth: 1, borderBottomColor: Colors.border },
  pill: { paddingHorizontal: 12, paddingVertical: 6, borderRadius: Radii.pill, backgroundColor: Colors.canvas, borderWidth: 1, borderColor: Colors.border },
  pillActive: { backgroundColor: Colors.emerald900, borderColor: Colors.emerald900 },
  pillText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  list: { padding: 16, gap: 12, paddingBottom: 32 },
  card: { backgroundColor: Colors.white, borderRadius: Radii.lg, borderWidth: 1, borderColor: Colors.border, padding: 15, gap: 6, ...Shadows.card },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  biz: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, flex: 1 },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkMuted },
  statsRow: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 4 },
  statText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkSecondary },
  walletText: { fontFamily: Fonts.black, fontSize: 13, color: Colors.emerald700 },
  actions: { flexDirection: 'row', gap: 8, flexWrap: 'wrap', marginTop: 8 },
});
