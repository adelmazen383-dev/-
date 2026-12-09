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
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar, shareLink } from '../../src/utils/format';

export default function AdminInvoicesScreen() {
  const queryClient = useQueryClient();
  const [showCreate, setShowCreate] = useState(false);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');

  const [customerName, setCustomerName] = useState('');
  const [phone, setPhone] = useState('');
  const [nationalId, setNationalId] = useState('');
  const [apartment, setApartment] = useState('');
  const [amount, setAmount] = useState('');
  const [deposit, setDeposit] = useState('0');
  const [propertyName, setPropertyName] = useState('');

  // Custom payment link editor
  const [editingLinkId, setEditingLinkId] = useState<number | null>(null);
  const [customPayUrl, setCustomPayUrl] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-invoices', search, statusFilter],
    queryFn: () =>
      adminApi.invoices({
        search: search.trim() || undefined,
        status: statusFilter || undefined,
        page: 1,
      }),
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-invoices'] });
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
  };

  const createMut = useMutation({
    mutationFn: () =>
      adminApi.invoiceCreate({
        customer_name: customerName.trim(),
        phone: phone.trim(),
        national_id: nationalId.trim(),
        apartment_number: apartment.trim(),
        amount: parseFloat(amount),
        deposit_amount: parseFloat(deposit || '0'),
        property_name: propertyName.trim() || undefined,
        payment_method: 'all',
      }),
    onSuccess: (res) => {
      refresh();
      setShowCreate(false);
      setCustomerName('');
      setPhone('');
      setNationalId('');
      setApartment('');
      setAmount('');
      setPropertyName('');
      Alert.alert('تم إنشاء الفاتورة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const checkMut = useMutation({
    mutationFn: adminApi.invoiceCheckStatus,
    onSuccess: (res) => {
      refresh();
      Alert.alert(res.paid ? 'مدفوعة' : 'حالة البوابة', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const markPaidMut = useMutation({
    mutationFn: adminApi.invoiceMarkPaid,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم السداد', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const retryTelrMut = useMutation({
    mutationFn: adminApi.invoiceRetryTelr,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم تحديث رابط Telr', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const retryTamaraMut = useMutation({
    mutationFn: adminApi.invoiceRetryTamara,
    onSuccess: (res) => {
      refresh();
      Alert.alert('تم تحديث رابط تمارا', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const updateLinkMut = useMutation({
    mutationFn: ({ id, url }: { id: number; url: string }) =>
      adminApi.invoiceUpdatePaymentLink(id, url),
    onSuccess: (res) => {
      refresh();
      setEditingLinkId(null);
      setCustomPayUrl('');
      Alert.alert('تم تحديث رابط الدفع', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  return (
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
          <ThiqaButton
            title={showCreate ? 'إخفاء النموذج' : 'إنشاء فاتورة حجز جديدة'}
            icon={showCreate ? 'close' : 'add-circle-outline'}
            onPress={() => setShowCreate((v) => !v)}
          />

          {showCreate && (
            <ThiqaCard>
              <Text style={styles.formTitle}>فاتورة حجز جديدة (Telr / Tamara)</Text>
              <ThiqaInput label="اسم العميل" required value={customerName} onChangeText={setCustomerName} />
              <ThiqaInput label="رقم الجوال" required ltr keyboardType="phone-pad" value={phone} onChangeText={setPhone} />
              <ThiqaInput label="رقم الهوية (10-14 رقم)" required ltr keyboardType="number-pad" value={nationalId} onChangeText={setNationalId} />
              <ThiqaInput label="رقم الشقة / الجناح" required value={apartment} onChangeText={setApartment} />
              <ThiqaInput label="اسم العقار (اختياري)" value={propertyName} onChangeText={setPropertyName} />
              <ThiqaInput label="مبلغ الحجز (ر.س)" required ltr keyboardType="decimal-pad" value={amount} onChangeText={setAmount} />
              <ThiqaInput label="التأمين (ر.س)" ltr keyboardType="decimal-pad" value={deposit} onChangeText={setDeposit} />
              <ThiqaButton
                title="إنشاء وتوليد كارت الحجز"
                loading={createMut.isPending}
                onPress={() => createMut.mutate()}
              />
            </ThiqaCard>
          )}

          <ThiqaInput
            label="بحث في الفواتير"
            placeholder="بحث برقم الفاتورة، العميل، الجوال أو الهوية..."
            value={search}
            onChangeText={setSearch}
          />
          <View style={styles.filterRow}>
            {[
              { value: '', label: 'الكل' },
              { value: 'pending', label: 'قيد الانتظار' },
              { value: 'paid', label: 'مدفوعة' },
              { value: 'failed', label: 'فاشلة' },
            ].map((f) => {
              const active = statusFilter === f.value;
              return (
                <Pressable
                  key={f.value || 'all'}
                  onPress={() => setStatusFilter(f.value)}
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
        !isLoading && !error ? <EmptyState title="لا توجد فواتير حجوزات" /> : undefined
      }
      renderItem={({ item }) => (
        <View style={styles.card}>
          <View style={styles.topRow}>
            <Text style={styles.num}>{item.invoice_number}</Text>
            <StatusBadge label={item.status_label} tone={statusTone(item.status)} />
          </View>
          <Text style={styles.name}>{item.customer_name}</Text>
          <Text style={styles.meta}>
            وحدة: {item.suite_number || item.apartment_number} · {item.phone}
          </Text>
          <Text style={styles.amt}>{formatSar(item.amount)}</Text>
          <Text style={styles.date}>{formatDateTime(item.created_at)}</Text>

          <View style={styles.btnRow}>
            <ThiqaButton
              title="مشاركة الكارت"
              icon="share-social-outline"
              size="sm"
              variant="outline"
              onPress={() =>
                shareLink(`كارت الحجز ${item.invoice_number}`, `رابط كارت الحجز والدفع:`, item.booking_card_url)
              }
              style={{ flex: 1 }}
            />
            {!item.is_paid && (
              <>
                <ThiqaButton
                  title="فحص البوابة"
                  size="sm"
                  variant="amber"
                  onPress={() => checkMut.mutate(item.id)}
                />
                <ThiqaButton
                  title="تأكيد سداد"
                  size="sm"
                  onPress={() =>
                    Alert.alert('تأكيد السداد اليدوي', `تسجيل الفاتورة ${item.invoice_number} كمدفوعة؟`, [
                      { text: 'إلغاء', style: 'cancel' },
                      { text: 'تأكيد', onPress: () => markPaidMut.mutate(item.id) },
                    ])
                  }
                />
              </>
            )}
          </View>

          {!item.is_paid && (
            <View style={styles.secondaryBtnRow}>
              <ThiqaButton
                title="تجديد Telr"
                icon="refresh-outline"
                size="sm"
                variant="ghost"
                loading={retryTelrMut.isPending}
                onPress={() => retryTelrMut.mutate(item.id)}
              />
              <ThiqaButton
                title="تجديد تمارا"
                icon="card-outline"
                size="sm"
                variant="ghost"
                loading={retryTamaraMut.isPending}
                onPress={() => retryTamaraMut.mutate(item.id)}
              />
              <ThiqaButton
                title="رابط مخصص"
                icon="link-outline"
                size="sm"
                variant="ghost"
                onPress={() => {
                  setEditingLinkId(editingLinkId === item.id ? null : item.id);
                  setCustomPayUrl(item.telr_transaction_url || '');
                }}
              />
            </View>
          )}

          {editingLinkId === item.id && (
            <View style={styles.linkEditBox}>
              <ThiqaInput
                label="رابط الدفع المخصص (https://...)"
                ltr
                autoCapitalize="none"
                placeholder="https://secure.telr.com/..."
                value={customPayUrl}
                onChangeText={setCustomPayUrl}
              />
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <ThiqaButton
                  title="حفظ الرابط"
                  size="sm"
                  loading={updateLinkMut.isPending}
                  onPress={() =>
                    updateLinkMut.mutate({ id: item.id, url: customPayUrl.trim() })
                  }
                  style={{ flex: 1 }}
                />
                <ThiqaButton
                  title="إلغاء"
                  size="sm"
                  variant="ghost"
                  onPress={() => setEditingLinkId(null)}
                />
              </View>
            </View>
          )}
        </View>
      )}
    />
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 32 },
  formTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 12 },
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
    gap: 4,
    ...Shadows.card,
  },
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  num: { fontFamily: Fonts.black, fontSize: 13, color: Colors.emerald800 },
  name: { fontFamily: Fonts.extraBold, fontSize: 15, color: Colors.ink, marginTop: 4 },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkMuted },
  amt: { fontFamily: Fonts.black, fontSize: 16, color: Colors.emerald700, marginTop: 4 },
  date: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight },
  btnRow: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  secondaryBtnRow: {
    flexDirection: 'row',
    gap: 6,
    marginTop: 6,
    flexWrap: 'wrap',
    borderTopWidth: 1,
    borderTopColor: Colors.border,
    paddingTop: 8,
  },
  linkEditBox: {
    marginTop: 10,
    padding: 10,
    borderRadius: Radii.md,
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.border,
  },
});
