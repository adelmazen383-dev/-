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
import { adminApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import type { CoreClient } from '../../src/types/api';
import { extractApiError } from '../../src/utils/format';

export default function AdminClientsScreen() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<'all' | 'lessee' | 'lessor'>('all');

  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [name, setName] = useState('');
  const [nationalId, setNationalId] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');
  const [clientType, setClientType] = useState<'lessee' | 'lessor'>('lessee');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-clients', search, typeFilter],
    queryFn: () =>
      adminApi.clients({
        search: search.trim() || undefined,
        type: typeFilter === 'all' ? undefined : typeFilter,
        page: 1,
      }),
  });

  const resetForm = () => {
    setEditingId(null);
    setName('');
    setNationalId('');
    setPhone('');
    setEmail('');
    setAddress('');
    setClientType('lessee');
    setShowForm(false);
  };

  const openEdit = (c: CoreClient) => {
    setEditingId(c.id);
    setName(c.name);
    setNationalId(c.national_id);
    setPhone(c.phone);
    setEmail(c.email || '');
    setAddress(c.address || '');
    setClientType(c.type);
    setShowForm(true);
  };

  const saveMut = useMutation({
    mutationFn: () => {
      if (!name.trim() || !nationalId.trim() || !phone.trim()) {
        throw new Error('يرجى إدخال الاسم ورقم الهوية ورقم الجوال.');
      }
      const payload = {
        name: name.trim(),
        national_id: nationalId.trim(),
        phone: phone.trim(),
        email: email.trim() || null,
        address: address.trim() || null,
        type: clientType,
      };
      return editingId ? adminApi.clientUpdate(editingId, payload) : adminApi.clientCreate(payload);
    },
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-clients'] });
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      resetForm();
      Alert.alert(editingId ? 'تم التحديث' : 'تمت الإضافة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const deleteMut = useMutation({
    mutationFn: adminApi.clientDelete,
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-clients'] });
      Alert.alert('تم الحذف', res.message);
    },
    onError: (err) => Alert.alert('تنبيه', extractApiError(err)),
  });

  return (
    <FlatList
      data={data?.data || []}
      keyExtractor={(c) => String(c.id)}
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
          <ThiqaButton
            title={showForm ? 'إخفاء النموذج' : 'إضافة عميل جديد (مؤجر / مستأجر)'}
            icon={showForm ? 'close' : 'person-add-outline'}
            onPress={() => {
              if (showForm) resetForm();
              else setShowForm(true);
            }}
          />

          {showForm && (
            <ThiqaCard>
              <Text style={styles.formTitle}>
                {editingId ? 'تعديل بيانات العميل' : 'إضافة عميل جديد'}
              </Text>
              <View style={styles.filterRow}>
                {(['lessee', 'lessor'] as const).map((t) => (
                  <Pressable
                    key={t}
                    onPress={() => setClientType(t)}
                    style={[styles.chip, clientType === t && styles.chipActive, { flex: 1, alignItems: 'center' }]}
                  >
                    <Text style={[styles.chipTxt, clientType === t && styles.chipTxtActive]}>
                      {t === 'lessee' ? 'مستأجر (عميل)' : 'مؤجر (مالك)'}
                    </Text>
                  </Pressable>
                ))}
              </View>
              <ThiqaInput label="الاسم الكامل" required value={name} onChangeText={setName} />
              <ThiqaInput label="رقم الهوية / الإقامة" required ltr keyboardType="number-pad" value={nationalId} onChangeText={setNationalId} />
              <ThiqaInput label="رقم الجوال" required ltr keyboardType="phone-pad" value={phone} onChangeText={setPhone} />
              <ThiqaInput label="البريد الإلكتروني (اختياري)" ltr keyboardType="email-address" value={email} onChangeText={setEmail} />
              <ThiqaInput label="العنوان (اختياري)" value={address} onChangeText={setAddress} />
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <ThiqaButton
                  title={editingId ? 'حفظ التعديلات' : 'حفظ العميل'}
                  loading={saveMut.isPending}
                  onPress={() => saveMut.mutate()}
                  style={{ flex: 1 }}
                />
                {editingId && (
                  <ThiqaButton title="إلغاء" variant="ghost" onPress={resetForm} />
                )}
              </View>
            </ThiqaCard>
          )}

          <ThiqaInput
            label="بحث في العملاء"
            placeholder="بحث بالاسم أو رقم الهوية أو الجوال..."
            value={search}
            onChangeText={setSearch}
          />
          <View style={styles.filterRow}>
            {[
              { value: 'all', label: 'الكل' },
              { value: 'lessee', label: 'المستأجرون' },
              { value: 'lessor', label: 'المؤجرون' },
            ].map((f) => {
              const active = typeFilter === f.value;
              return (
                <Pressable
                  key={f.value}
                  onPress={() => setTypeFilter(f.value as 'all' | 'lessee' | 'lessor')}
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
        !isLoading && !error ? <EmptyState title="لا يوجد عملاء مسجلون" /> : undefined
      }
      renderItem={({ item }) => (
        <View style={styles.card}>
          <View style={styles.topRow}>
            <Text style={styles.name}>{item.name}</Text>
            <StatusBadge
              label={item.type === 'lessor' ? 'مؤجر' : 'مستأجر'}
              tone={item.type === 'lessor' ? 'warning' : 'success'}
            />
          </View>
          <Text style={styles.meta}>الهوية: {item.national_id} · الجوال: {item.phone}</Text>
          {item.email ? <Text style={styles.meta}>البريد: {item.email}</Text> : null}
          {item.address ? <Text style={styles.meta}>العنوان: {item.address}</Text> : null}

          <View style={styles.btnRow}>
            <ThiqaButton
              title="تعديل"
              icon="create-outline"
              size="sm"
              variant="outline"
              onPress={() => openEdit(item)}
              style={{ flex: 1 }}
            />
            <ThiqaButton
              title="حذف"
              icon="trash-outline"
              size="sm"
              variant="danger"
              onPress={() =>
                Alert.alert('حذف العميل', `هل تريد حذف العميل "${item.name}"؟`, [
                  { text: 'إلغاء', style: 'cancel' },
                  { text: 'حذف', style: 'destructive', onPress: () => deleteMut.mutate(item.id) },
                ])
              }
            />
          </View>
        </View>
      )}
    />
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 34 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 10 },
  filterRow: { flexDirection: 'row', gap: 8, marginBottom: 10, flexWrap: 'wrap' },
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
    gap: 4,
    ...Shadows.card,
  },
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  name: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkMuted },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 10 },
});
