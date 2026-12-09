import React, { useState } from 'react';
import {
  Alert,
  FlatList,
  Linking,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

type ApptFilter = 'upcoming' | 'completed' | 'cancelled' | 'all';

export default function ProviderAppointmentsScreen() {
  const queryClient = useQueryClient();
  const [filter, setFilter] = useState<ApptFilter>('upcoming');
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);

  const [title, setTitle] = useState('');
  const [appointmentAt, setAppointmentAt] = useState('');
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [location, setLocation] = useState('');
  const [notes, setNotes] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-appointments', filter],
    queryFn: () => providerApi.appointments(filter, 1),
  });

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['provider-appointments'] });
    queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
  };

  const createMutation = useMutation({
    mutationFn: () => {
      const payload = {
        title: title.trim(),
        appointment_at: appointmentAt.trim(),
        customer_name: customerName.trim() || undefined,
        customer_phone: customerPhone.trim() || undefined,
        location: location.trim() || undefined,
        notes: notes.trim() || undefined,
      };
      return editingId
        ? providerApi.appointmentUpdate(editingId, payload)
        : providerApi.appointmentCreate(payload);
    },
    onSuccess: (res) => {
      invalidate();
      setEditingId(null);
      setTitle('');
      setAppointmentAt('');
      setCustomerName('');
      setCustomerPhone('');
      setLocation('');
      setNotes('');
      setShowForm(false);
      Alert.alert('تم الحفظ', res.message);
    },
    onError: (err) => Alert.alert('تنبيه', extractApiError(err)),
  });

  const completeMutation = useMutation({
    mutationFn: providerApi.appointmentComplete,
    onSuccess: invalidate,
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const cancelMutation = useMutation({
    mutationFn: providerApi.appointmentCancel,
    onSuccess: invalidate,
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const deleteMutation = useMutation({
    mutationFn: providerApi.appointmentDelete,
    onSuccess: invalidate,
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const tabs: Array<{ k: ApptFilter; l: string; count?: number }> = [
    { k: 'upcoming', l: 'القادمة', count: data?.counts.upcoming },
    { k: 'completed', l: 'المكتملة', count: data?.counts.completed },
    { k: 'cancelled', l: 'الملغاة', count: data?.counts.cancelled },
    { k: 'all', l: 'الكل' },
  ];

  return (
    <View style={{ flex: 1, backgroundColor: Colors.canvas }}>
      <FlatList
        data={data?.data || []}
        keyExtractor={(a) => String(a.id)}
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
            <View style={styles.banner}>
              <View style={{ flex: 1 }}>
                <Text style={styles.bannerTitle}>منظّم المواعيد الذكي</Text>
                <Text style={styles.bannerSub}>
                  تنبيه تلقائي قبل كل موعد بـ 48 ساعة وتنبيه عاجل قبل 6 ساعات
                </Text>
              </View>
              <ThiqaButton
                title={showForm ? 'إخفاء' : 'موعد جديد'}
                icon={showForm ? 'close' : 'add'}
                size="sm"
                variant="obsidian"
                onPress={() => setShowForm((v) => !v)}
              />
            </View>

            {showForm && (
              <ThiqaCard>
                <Text style={styles.formTitle}>{editingId ? 'تعديل الموعد' : 'إضافة موعد جديد'}</Text>
                <ThiqaInput
                  label="عنوان الموعد"
                  required
                  placeholder="مثال: تسليم شاليه 150، جلسة تصوير..."
                  value={title}
                  onChangeText={setTitle}
                />
                <ThiqaInput
                  label="التاريخ والوقت (YYYY-MM-DD HH:MM)"
                  required
                  ltr
                  placeholder="2026-12-15 16:00"
                  value={appointmentAt}
                  onChangeText={setAppointmentAt}
                />
                <ThiqaInput label="اسم العميل (اختياري)" value={customerName} onChangeText={setCustomerName} />
                <ThiqaInput label="جوال العميل (اختياري)" ltr keyboardType="phone-pad" placeholder="05xxxxxxxx" value={customerPhone} onChangeText={setCustomerPhone} />
                <ThiqaInput label="الموقع / رقم الوحدة (اختياري)" value={location} onChangeText={setLocation} />
                <ThiqaInput label="ملاحظات (اختياري)" multiline numberOfLines={2} value={notes} onChangeText={setNotes} />
                <ThiqaButton
                  title="حفظ الموعد"
                  icon="checkmark-circle-outline"
                  loading={createMutation.isPending}
                  onPress={() => {
                    if (!title.trim() || !appointmentAt.trim()) {
                      Alert.alert('تنبيه', 'يرجى إدخال عنوان الموعد وتاريخه ووقته.');
                      return;
                    }
                    createMutation.mutate();
                  }}
                />
              </ThiqaCard>
            )}

            <View style={styles.tabsRow}>
              {tabs.map((t) => {
                const active = filter === t.k;
                return (
                  <Pressable
                    key={t.k}
                    onPress={() => setFilter(t.k)}
                    style={[styles.tab, active ? styles.tabActive : null]}
                  >
                    <Text style={[styles.tabText, active ? styles.tabTextActive : null]}>
                      {t.l}
                      {t.count !== undefined ? ` (${t.count})` : ''}
                    </Text>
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
              icon="calendar-outline"
              title="لا توجد مواعيد في هذا القسم"
              subtitle="أضف مواعيدك القادمة وسيتم تذكيرك بها تلقائياً قبل 48 ساعة."
              actionTitle="إضافة موعد"
              onAction={() => setShowForm(true)}
            />
          ) : undefined
        }
        renderItem={({ item }) => (
          <View
            style={[
              styles.card,
              item.is_urgent
                ? { borderColor: Colors.dangerBorder, backgroundColor: Colors.dangerBg }
                : item.is_within_48h
                ? { borderColor: Colors.warningBorder, backgroundColor: Colors.warningBg }
                : null,
            ]}
          >
            <View style={styles.cardTop}>
              <Text style={styles.apptTitle}>{item.title}</Text>
              <StatusBadge
                label={
                  item.is_urgent
                    ? `عاجل · ${item.remaining_label}`
                    : item.is_within_48h
                    ? item.remaining_label
                    : item.status_label
                }
                tone={
                  item.is_urgent
                    ? 'danger'
                    : item.is_within_48h
                    ? 'warning'
                    : statusTone(item.status)
                }
              />
            </View>
            <Text style={styles.timeText}>{item.formatted_time}</Text>
            {item.customer_name ? <Text style={styles.metaLine}>العميل: {item.customer_name}</Text> : null}
            {item.location ? <Text style={styles.metaLine}>الموقع: {item.location}</Text> : null}
            {item.notes ? <Text style={styles.notesLine}>{item.notes}</Text> : null}

            <View style={styles.actionsRow}>
              {item.customer_phone ? (
                <ThiqaButton
                  title="اتصال"
                  icon="call-outline"
                  size="sm"
                  variant="outline"
                  onPress={() => Linking.openURL(`tel:${item.customer_phone}`)}
                />
              ) : null}
              {item.status === 'upcoming' && (
                <>
                  <ThiqaButton
                    title="تعديل"
                    icon="create-outline"
                    size="sm"
                    variant="outline"
                    onPress={() => {
                      setEditingId(item.id);
                      setTitle(item.title);
                      setAppointmentAt(String(item.appointment_at || '').slice(0, 16).replace('T', ' '));
                      setCustomerName(item.customer_name || '');
                      setCustomerPhone(item.customer_phone || '');
                      setLocation(item.location || '');
                      setNotes(item.notes || '');
                      setShowForm(true);
                    }}
                  />
                  <ThiqaButton
                    title="تم الموعد"
                    icon="checkmark"
                    size="sm"
                    onPress={() => completeMutation.mutate(item.id)}
                  />
                  <ThiqaButton
                    title="إلغاء"
                    size="sm"
                    variant="ghost"
                    onPress={() => cancelMutation.mutate(item.id)}
                  />
                </>
              )}
              <Pressable
                onPress={() =>
                  Alert.alert('حذف الموعد', 'هل تريد حذف هذا الموعد نهائياً؟', [
                    { text: 'تراجع', style: 'cancel' },
                    { text: 'حذف', style: 'destructive', onPress: () => deleteMutation.mutate(item.id) },
                  ])
                }
                style={styles.delBtn}
              >
                <Ionicons name="trash-outline" size={16} color={Colors.danger} />
              </Pressable>
            </View>
          </View>
        )}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 32 },
  banner: {
    backgroundColor: Colors.emerald900,
    borderRadius: Radii.xl,
    padding: 16,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  bannerTitle: { fontFamily: Fonts.black, fontSize: 15.5, color: Colors.white },
  bannerSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.emerald200, marginTop: 2 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 12 },
  tabsRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  tab: {
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: Radii.pill,
    backgroundColor: Colors.white,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  tabActive: { backgroundColor: Colors.emerald900, borderColor: Colors.emerald900 },
  tabText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  tabTextActive: { color: Colors.white },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    marginBottom: 10,
    gap: 4,
    ...Shadows.card,
  },
  cardTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  apptTitle: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink, flex: 1 },
  timeText: { fontFamily: Fonts.extraBold, fontSize: 12.5, color: Colors.emerald800 },
  metaLine: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkSecondary },
  notesLine: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, marginTop: 2 },
  actionsRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  delBtn: {
    padding: 8,
    borderRadius: Radii.sm,
    backgroundColor: Colors.dangerBg,
    marginStart: 'auto',
  },
});
