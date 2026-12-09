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
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import type { CoreContract, StaffAccount } from '../../src/types/api';
import {
  extractApiError,
  formatSar,
  formatShortDate,
  openWhatsAppMessage,
} from '../../src/utils/format';

export default function AdminContractsScreen() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const isAdmin = (user as StaffAccount)?.is_admin;

  const [search, setSearch] = useState('');
  const [showForm, setShowForm] = useState(false);
  const [editingContract, setEditingContract] = useState<CoreContract | null>(null);

  const [customerId, setCustomerId] = useState<number | null>(null);
  const [lessorId, setLessorId] = useState<number | null>(null);
  const [propertyDetails, setPropertyDetails] = useState('');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [rentAmount, setRentAmount] = useState('');
  const [depositAmount, setDepositAmount] = useState('0');
  const [tourismLicense, setTourismLicense] = useState('');
  const [additionalTerms, setAdditionalTerms] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-contracts', search],
    queryFn: () => adminApi.contracts({ search: search.trim() || undefined, page: 1 }),
  });

  const { data: clientsData } = useQuery({
    queryKey: ['admin-clients-for-contracts'],
    queryFn: () => adminApi.clients({ page: 1 }),
    enabled: showForm,
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-contracts'] });
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
  };

  const resetForm = () => {
    setEditingContract(null);
    setCustomerId(null);
    setLessorId(null);
    setPropertyDetails('');
    setStartDate('');
    setEndDate('');
    setRentAmount('');
    setDepositAmount('0');
    setTourismLicense('');
    setAdditionalTerms('');
    setShowForm(false);
  };

  const openEdit = (c: CoreContract) => {
    setEditingContract(c);
    setCustomerId(c.customer_id);
    setLessorId(c.lessor_id);
    setPropertyDetails(c.property_details || '');
    setStartDate((c.start_date || '').slice(0, 10));
    setEndDate((c.end_date || '').slice(0, 10));
    setRentAmount(String(c.rent_amount || ''));
    setDepositAmount(String(c.deposit_amount || 0));
    setTourismLicense(c.tourism_license_number || '');
    setAdditionalTerms(c.additional_terms || '');
    setShowForm(true);
  };

  const saveMut = useMutation({
    mutationFn: () => {
      if (!propertyDetails.trim() || !startDate.trim() || !endDate.trim() || !rentAmount.trim()) {
        throw new Error('يرجى تعبئة تفاصيل العقار وتواريخ البداية والنهاية وقيمة الإيجار.');
      }
      if (editingContract) {
        return adminApi.contractUpdate(editingContract.id, {
          property_details: propertyDetails.trim(),
          start_date: startDate.trim(),
          end_date: endDate.trim(),
          rent_amount: parseFloat(rentAmount),
          deposit_amount: parseFloat(depositAmount || '0'),
          tourism_license_number: tourismLicense.trim() || null,
          additional_terms: additionalTerms.trim() || null,
        });
      }
      if (!customerId) {
        throw new Error('يرجى اختيار المستأجر أولاً (يمكنك إضافة العملاء من قسم إدارة العملاء).');
      }
      return adminApi.contractCreate({
        customer_id: customerId,
        lessor_id: lessorId || undefined,
        property_details: propertyDetails.trim(),
        start_date: startDate.trim(),
        end_date: endDate.trim(),
        rent_amount: parseFloat(rentAmount),
        deposit_amount: parseFloat(depositAmount || '0'),
        tourism_license_number: tourismLicense.trim() || undefined,
        additional_terms: additionalTerms.trim() || undefined,
      });
    },
    onSuccess: (res) => {
      refresh();
      resetForm();
      Alert.alert(editingContract ? 'تم تحديث العقد' : 'تم إنشاء العقد', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const sendMut = useMutation({
    mutationFn: adminApi.contractSend,
    onSuccess: refresh,
  });

  const regenMut = useMutation({
    mutationFn: adminApi.contractRegeneratePdf,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم التحديث', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const cancelMut = useMutation({
    mutationFn: adminApi.contractCancel,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم الإلغاء', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const deleteMut = useMutation({
    mutationFn: adminApi.contractDelete,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم الحذف', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const lessees = (clientsData?.data || []).filter((c) => c.type === 'lessee');
  const lessors = (clientsData?.data || []).filter((c) => c.type === 'lessor');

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
            title={showForm ? 'إخفاء النموذج' : 'إنشاء عقد إلكتروني جديد'}
            icon={showForm ? 'close' : 'add-circle-outline'}
            onPress={() => {
              if (showForm) resetForm();
              else setShowForm(true);
            }}
          />

          {showForm && (
            <ThiqaCard>
              <Text style={styles.formTitle}>
                {editingContract ? `تعديل العقد ${editingContract.contract_number}` : 'إنشاء عقد إلكتروني جديد'}
              </Text>

              {!editingContract && (
                <>
                  <Text style={styles.lbl}>اختر المستأجر *</Text>
                  <View style={styles.chipWrap}>
                    {lessees.length === 0 ? (
                      <Text style={styles.hint}>لا يوجد مستأجرون بعد — أضف عميلاً من قسم المزيد → إدارة العملاء.</Text>
                    ) : (
                      lessees.slice(0, 12).map((c) => (
                        <Pressable
                          key={c.id}
                          onPress={() => setCustomerId(c.id)}
                          style={[styles.chip, customerId === c.id && styles.chipActive]}
                        >
                          <Text style={[styles.chipTxt, customerId === c.id && styles.chipTxtActive]}>
                            {c.name}
                          </Text>
                        </Pressable>
                      ))
                    )}
                  </View>

                  {lessors.length > 0 && (
                    <>
                      <Text style={styles.lbl}>اختر المؤجر (اختياري)</Text>
                      <View style={styles.chipWrap}>
                        {lessors.slice(0, 10).map((c) => (
                          <Pressable
                            key={c.id}
                            onPress={() => setLessorId(lessorId === c.id ? null : c.id)}
                            style={[styles.chip, lessorId === c.id && styles.chipActive]}
                          >
                            <Text style={[styles.chipTxt, lessorId === c.id && styles.chipTxtActive]}>
                              {c.name}
                            </Text>
                          </Pressable>
                        ))}
                      </View>
                    </>
                  )}
                </>
              )}

              <ThiqaInput
                label="تفاصيل العقار / الوحدة"
                required
                multiline
                numberOfLines={3}
                value={propertyDetails}
                onChangeText={setPropertyDetails}
              />
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}>
                  <ThiqaInput
                    label="تاريخ البداية (YYYY-MM-DD)"
                    required
                    ltr
                    placeholder="2026-05-01"
                    value={startDate}
                    onChangeText={setStartDate}
                  />
                </View>
                <View style={{ flex: 1 }}>
                  <ThiqaInput
                    label="تاريخ النهاية (YYYY-MM-DD)"
                    required
                    ltr
                    placeholder="2026-05-05"
                    value={endDate}
                    onChangeText={setEndDate}
                  />
                </View>
              </View>
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}>
                  <ThiqaInput
                    label="قيمة الإيجار (ر.س)"
                    required
                    ltr
                    keyboardType="decimal-pad"
                    value={rentAmount}
                    onChangeText={setRentAmount}
                  />
                </View>
                <View style={{ flex: 1 }}>
                  <ThiqaInput
                    label="مبلغ التأمين (ر.س)"
                    ltr
                    keyboardType="decimal-pad"
                    value={depositAmount}
                    onChangeText={setDepositAmount}
                  />
                </View>
              </View>
              <ThiqaInput
                label="رقم ترخيص السياحة (اختياري)"
                ltr
                value={tourismLicense}
                onChangeText={setTourismLicense}
              />
              <ThiqaInput
                label="شروط إضافية (اختياري)"
                multiline
                numberOfLines={2}
                value={additionalTerms}
                onChangeText={setAdditionalTerms}
              />
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <ThiqaButton
                  title={editingContract ? 'حفظ تعديلات العقد' : 'إنشاء العقد وتوليد PDF'}
                  loading={saveMut.isPending}
                  onPress={() => saveMut.mutate()}
                  style={{ flex: 1 }}
                />
                {editingContract && (
                  <ThiqaButton title="إلغاء" variant="ghost" onPress={resetForm} />
                )}
              </View>
            </ThiqaCard>
          )}

          <ThiqaInput
            label="بحث في العقود"
            placeholder="بحث برقم العقد أو اسم المستأجر أو الهوية..."
            value={search}
            onChangeText={setSearch}
          />

          {isLoading && <ListSkeleton count={4} />}
          {error && <ErrorState message={extractApiError(error)} onRetry={refetch} />}
        </View>
      }
      ListEmptyComponent={
        !isLoading && !error ? <EmptyState title="لا توجد عقود مسجلة" /> : undefined
      }
      renderItem={({ item }) => (
        <View style={styles.card}>
          <View style={styles.row}>
            <Text style={styles.num}>{item.contract_number}</Text>
            <StatusBadge label={item.status_label} tone={statusTone(item.status)} />
          </View>
          <Text style={styles.title}>المستأجر: {item.customer_name || '—'}</Text>
          <Text style={styles.sub} numberOfLines={2}>
            {item.property_details}
          </Text>
          <Text style={styles.meta}>
            {formatShortDate(item.start_date)} → {formatShortDate(item.end_date)} · {formatSar(item.rent_amount)}
          </Text>

          <View style={styles.btnRow}>
            {!item.is_terminal && item.customer_phone && (
              <ThiqaButton
                title="إرسال رابط التوقيع"
                icon="logo-whatsapp"
                size="sm"
                onPress={() => {
                  sendMut.mutate(item.id);
                  openWhatsAppMessage(
                    item.customer_phone!,
                    `مرحباً ${item.customer_name || ''}، يرجى مراجعة وتوقيع العقد رقم ${item.contract_number}:\n${item.sign_url}`
                  );
                }}
                style={{ flex: 1 }}
              />
            )}
            {(item.signed_pdf_url || item.pdf_url) && (
              <ThiqaButton
                title="PDF"
                icon="document-outline"
                size="sm"
                variant="outline"
                onPress={() => Linking.openURL((item.signed_pdf_url || item.pdf_url)!)}
              />
            )}
            <ThiqaButton
              title="تحديث PDF"
              icon="refresh-outline"
              size="sm"
              variant="ghost"
              loading={regenMut.isPending}
              onPress={() => regenMut.mutate(item.id)}
            />
          </View>

          {!item.is_terminal && (
            <View style={styles.secondaryRow}>
              <ThiqaButton
                title="تعديل"
                icon="create-outline"
                size="sm"
                variant="outline"
                onPress={() => openEdit(item)}
              />
              {isAdmin && (
                <ThiqaButton
                  title="إلغاء العقد"
                  size="sm"
                  variant="amber"
                  onPress={() =>
                    Alert.alert('إلغاء العقد', `إلغاء العقد ${item.contract_number}؟`, [
                      { text: 'تراجع', style: 'cancel' },
                      { text: 'إلغاء', style: 'destructive', onPress: () => cancelMut.mutate(item.id) },
                    ])
                  }
                />
              )}
              {isAdmin && (
                <ThiqaButton
                  title="حذف"
                  icon="trash-outline"
                  size="sm"
                  variant="danger"
                  onPress={() =>
                    Alert.alert('حذف العقد', `حذف العقد ${item.contract_number} نهائياً؟`, [
                      { text: 'تراجع', style: 'cancel' },
                      { text: 'حذف', style: 'destructive', onPress: () => deleteMut.mutate(item.id) },
                    ])
                  }
                />
              )}
            </View>
          )}
        </View>
      )}
    />
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 32 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 10 },
  lbl: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.ink, marginBottom: 6, marginTop: 4 },
  hint: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, marginBottom: 8 },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 10 },
  chip: {
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: Radii.pill,
    backgroundColor: Colors.canvasSoft,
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
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  num: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald800 },
  title: { fontFamily: Fonts.extraBold, fontSize: 14.5, color: Colors.ink, marginTop: 4 },
  sub: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.inkMuted },
  meta: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.emerald700, marginTop: 4 },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  secondaryRow: {
    flexDirection: 'row',
    gap: 8,
    marginTop: 8,
    paddingTop: 8,
    borderTopWidth: 1,
    borderTopColor: Colors.border,
    flexWrap: 'wrap',
  },
});
