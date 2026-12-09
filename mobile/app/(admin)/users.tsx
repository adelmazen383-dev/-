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
import { useAuth } from '../../src/context/AuthContext';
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
import type { StaffAccount } from '../../src/types/api';
import { extractApiError, formatDateTime } from '../../src/utils/format';

export default function AdminUsersScreen() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const currentStaff = user as StaffAccount;

  const [showForm, setShowForm] = useState(false);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPw, setConfirmPw] = useState('');
  const [role, setRole] = useState<'employee' | 'admin'>('employee');
  const [template, setTemplate] = useState<'taotheeq' | 'sindi'>('taotheeq');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-users'],
    queryFn: adminApi.users,
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-users'] });
  };

  const createMut = useMutation({
    mutationFn: () => {
      if (!name.trim() || !email.trim() || password.length < 8 || password !== confirmPw) {
        throw new Error('يرجى إدخال الاسم والبريد وكلمة مرور من 8 أحرف فأكثر متطابقة.');
      }
      return adminApi.userCreate({
        name: name.trim(),
        email: email.trim(),
        password,
        password_confirmation: confirmPw,
        role,
        invoice_template: template,
      });
    },
    onSuccess: (res) => {
      refresh();
      setShowForm(false);
      setName('');
      setEmail('');
      setPassword('');
      setConfirmPw('');
      Alert.alert('تم الإنشاء', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const toggleActiveMut = useMutation({
    mutationFn: adminApi.userToggleActive,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم التحديث', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const toggleTemplateMut = useMutation({
    mutationFn: adminApi.userToggleTemplate,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم التبديل', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const deleteMut = useMutation({
    mutationFn: adminApi.userDelete,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم الحذف', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  return (
    <FlatList
      data={data?.data || []}
      keyExtractor={(u) => String(u.id)}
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
        <View style={{ gap: 12, marginBottom: 14 }}>
          <ThiqaButton
            title={showForm ? 'إخفاء نموذج الإضافة' : 'إضافة موظف / مدير جديد'}
            icon={showForm ? 'close' : 'person-add-outline'}
            onPress={() => setShowForm((v) => !v)}
          />

          {showForm && (
            <ThiqaCard>
              <Text style={styles.formTitle}>حساب إداري / موظف جديد</Text>
              <ThiqaInput label="الاسم" required value={name} onChangeText={setName} />
              <ThiqaInput label="البريد الإلكتروني" required ltr keyboardType="email-address" autoCapitalize="none" value={email} onChangeText={setEmail} />
              <ThiqaInput label="كلمة المرور (8 أحرف فأكثر)" required secureTextEntry value={password} onChangeText={setPassword} />
              <ThiqaInput label="تأكيد كلمة المرور" required secureTextEntry value={confirmPw} onChangeText={setConfirmPw} />

              <Text style={styles.lbl}>الصلاحية</Text>
              <View style={styles.chipRow}>
                {(['employee', 'admin'] as const).map((r) => (
                  <Pressable
                    key={r}
                    onPress={() => setRole(r)}
                    style={[styles.chip, role === r && styles.chipActive]}
                  >
                    <Text style={[styles.chipTxt, role === r && styles.chipTxtActive]}>
                      {r === 'admin' ? 'مدير نظام' : 'موظف'}
                    </Text>
                  </Pressable>
                ))}
              </View>

              <Text style={styles.lbl}>قالب الفاتورة</Text>
              <View style={styles.chipRow}>
                {(['taotheeq', 'sindi'] as const).map((tpl) => (
                  <Pressable
                    key={tpl}
                    onPress={() => setTemplate(tpl)}
                    style={[styles.chip, template === tpl && styles.chipActive]}
                  >
                    <Text style={[styles.chipTxt, template === tpl && styles.chipTxtActive]}>
                      {tpl === 'sindi' ? 'Sindi Residence' : 'توثيق العقود'}
                    </Text>
                  </Pressable>
                ))}
              </View>

              <ThiqaButton
                title="إنشاء الحساب"
                loading={createMut.isPending}
                onPress={() => createMut.mutate()}
                style={{ marginTop: 8 }}
              />
            </ThiqaCard>
          )}

          {isLoading && <ListSkeleton count={4} />}
          {error && <ErrorState message={extractApiError(error)} onRetry={refetch} />}
        </View>
      }
      ListEmptyComponent={
        !isLoading && !error ? <EmptyState title="لا يوجد مستخدمون" /> : undefined
      }
      renderItem={({ item }) => {
        const isSelf = item.id === currentStaff?.id;
        return (
          <View style={styles.card}>
            <View style={styles.topRow}>
              <Text style={styles.name}>
                {item.name} {isSelf ? '(أنت)' : ''}
              </Text>
              <StatusBadge
                label={item.is_active ? 'نشط' : 'معطّل'}
                tone={item.is_active ? 'success' : 'danger'}
              />
            </View>
            <Text style={styles.meta}>{item.email}</Text>
            <View style={styles.badgesRow}>
              <StatusBadge
                label={item.is_admin ? 'مدير نظام' : 'موظف'}
                tone={item.is_admin ? 'warning' : 'neutral'}
              />
              <StatusBadge
                label={item.invoice_template === 'sindi' ? 'قالب Sindi' : 'قالب توثيق'}
                tone="info"
              />
            </View>
            {item.created_at && (
              <Text style={styles.date}>أُضيف في: {formatDateTime(item.created_at)}</Text>
            )}

            <View style={styles.btnRow}>
              <ThiqaButton
                title="تبديل القالب"
                icon="swap-horizontal-outline"
                size="sm"
                variant="outline"
                onPress={() => toggleTemplateMut.mutate(item.id)}
              />
              {!isSelf && (
                <>
                  <ThiqaButton
                    title={item.is_active ? 'تعطيل' : 'تفعيل'}
                    size="sm"
                    variant={item.is_active ? 'amber' : 'emerald'}
                    onPress={() => toggleActiveMut.mutate(item.id)}
                  />
                  <ThiqaButton
                    title="حذف"
                    icon="trash-outline"
                    size="sm"
                    variant="danger"
                    onPress={() =>
                      Alert.alert('حذف المستخدم', `هل تريد حذف حساب "${item.name}" نهائياً؟`, [
                        { text: 'إلغاء', style: 'cancel' },
                        { text: 'حذف', style: 'destructive', onPress: () => deleteMut.mutate(item.id) },
                      ])
                    }
                  />
                </>
              )}
            </View>
          </View>
        );
      }}
    />
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 34 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 10 },
  lbl: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.ink, marginBottom: 6, marginTop: 4 },
  chipRow: { flexDirection: 'row', gap: 8, marginBottom: 10 },
  chip: {
    flex: 1,
    paddingVertical: 9,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    alignItems: 'center',
  },
  chipActive: { backgroundColor: Colors.emerald800, borderColor: Colors.emerald800 },
  chipTxt: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.inkMuted },
  chipTxtActive: { color: Colors.white },
  card: {
    backgroundColor: Colors.white,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 15,
    marginBottom: 12,
    gap: 6,
    ...Shadows.card,
  },
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  name: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkMuted },
  badgesRow: { flexDirection: 'row', gap: 6, marginTop: 2 },
  date: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 8, flexWrap: 'wrap' },
});
