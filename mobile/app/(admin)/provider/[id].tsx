import React, { useEffect, useState } from 'react';
import {
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { adminApi } from '../../../src/api/endpoints';
import { AuthDocViewerModal, type AuthDocTarget } from '../../../src/components/AuthDocViewerModal';
import { ListSkeleton } from '../../../src/components/Skeleton';
import {
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
  statusTone,
} from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar, formatShortDate } from '../../../src/utils/format';

export default function AdminProviderDossierScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const queryClient = useQueryClient();

  const [viewerDoc, setViewerDoc] = useState<AuthDocTarget | null>(null);
  const [rejectReason, setRejectReason] = useState('');
  const [showReject, setShowReject] = useState(false);

  // Edit provider state
  const [showEdit, setShowEdit] = useState(false);
  const [editName, setEditName] = useState('');
  const [editBiz, setEditBiz] = useState('');
  const [editDesc, setEditDesc] = useState('');
  const [editCity, setEditCity] = useState('');
  const [editNationalId, setEditNationalId] = useState('');
  const [editCr, setEditCr] = useState('');
  const [editBank, setEditBank] = useState('');
  const [editBankAcc, setEditBankAcc] = useState('');
  const [editIban, setEditIban] = useState('');

  // Subscription activate state
  const [subMonths, setSubMonths] = useState('1');
  const [subAmount, setSubAmount] = useState('199');
  const [subRef, setSubRef] = useState('');

  // Wallet settle state
  const [settleAmount, setSettleAmount] = useState('');
  const [settleRef, setSettleRef] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-provider-dossier', id],
    queryFn: () => adminApi.providerShow(id!),
    enabled: Boolean(id),
  });

  useEffect(() => {
    if (!data?.provider) return;
    const p = data.provider;
    setEditName(p.name || '');
    setEditBiz(p.business_name || '');
    setEditDesc(p.service_description || '');
    setEditCity(p.city || '');
    setEditNationalId(p.national_id_number || '');
    setEditCr(p.commercial_register || '');
    setEditBank(p.bank_name || '');
    setEditBankAcc(p.bank_account_name || '');
    setEditIban(p.iban || '');
  }, [data?.provider]);

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-provider-dossier', id] });
    queryClient.invalidateQueries({ queryKey: ['admin-providers'] });
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
    queryClient.invalidateQueries({ queryKey: ['admin-wallets'] });
  };

  const approveMut = useMutation({
    mutationFn: () => adminApi.providerApprove(Number(id)),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('تم اعتماد الحساب', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const rejectMut = useMutation({
    mutationFn: () => adminApi.providerReject(Number(id), rejectReason.trim()),
    onSuccess: (r) => {
      invalidate();
      setShowReject(false);
      setRejectReason('');
      Alert.alert('تم رفض الحساب', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const toggleActiveMut = useMutation({
    mutationFn: () => adminApi.providerToggleActive(Number(id)),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('تحديث الحالة', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const updateMut = useMutation({
    mutationFn: () =>
      adminApi.providerUpdate(Number(id), {
        name: editName.trim(),
        business_name: editBiz.trim(),
        service_type: data?.provider.service_type || 'other',
        service_description: editDesc.trim(),
        city: editCity.trim() || null,
        national_id_number: editNationalId.trim() || null,
        commercial_register: editCr.trim() || null,
        bank_name: editBank.trim() || null,
        bank_account_name: editBankAcc.trim() || null,
        iban: editIban.trim() || null,
      }),
    onSuccess: (r) => {
      invalidate();
      setShowEdit(false);
      Alert.alert('تم الحفظ', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const activateSubMut = useMutation({
    mutationFn: () =>
      adminApi.providerActivateSub(
        Number(id),
        Math.max(1, parseInt(subMonths || '1', 10)),
        parseFloat(subAmount || '0'),
        subRef.trim() || undefined
      ),
    onSuccess: (r) => {
      invalidate();
      setSubRef('');
      Alert.alert('تم تفعيل الاشتراك', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const suspendSubMut = useMutation({
    mutationFn: () => adminApi.providerSuspendSub(Number(id)),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('إيقاف الاشتراك', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const settleMut = useMutation({
    mutationFn: (mode: 'full' | 'partial') =>
      adminApi.providerSettleWallet(
        Number(id),
        mode,
        mode === 'partial' ? parseFloat(settleAmount || '0') : undefined,
        settleRef.trim() || undefined
      ),
    onSuccess: (r) => {
      invalidate();
      setSettleAmount('');
      setSettleRef('');
      Alert.alert('تمت التسوية', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const verifyOrderMut = useMutation({
    mutationFn: (orderId: number) => adminApi.subscriptionOrderVerify(orderId),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('حالة الطلب', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const approveOrderMut = useMutation({
    mutationFn: (orderId: number) => adminApi.subscriptionOrderApprove(orderId),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('تم التفعيل', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  const rejectOrderMut = useMutation({
    mutationFn: (orderId: number) => adminApi.subscriptionOrderReject(orderId),
    onSuccess: (r) => {
      invalidate();
      Alert.alert('تم الرفض', r.message);
    },
    onError: (e) => Alert.alert('خطأ', extractApiError(e)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={5} />
      </ScrollView>
    );
  }

  if (error || !data) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ErrorState message={extractApiError(error)} onRetry={refetch} />
      </ScrollView>
    );
  }

  const { provider: p, subscriptions, subscription_orders, wallet_transactions, recent_invoices } = data;

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      {/* 1. Header & Approval Decision Gate */}
      <ThiqaCard style={{ gap: 10 }}>
        <View style={styles.rowBetween}>
          <Text style={styles.bizTitle}>{p.business_name}</Text>
          <StatusBadge label={p.approval_status_label} tone={statusTone(p.approval_status)} />
        </View>
        <View style={{ flexDirection: 'row', gap: 8, flexWrap: 'wrap' }}>
          <StatusBadge label={p.is_active ? 'دخول مفعّل' : 'دخول موقوف'} tone={p.is_active ? 'success' : 'danger'} />
          <StatusBadge
            label={p.is_first_month_free_trial ? 'الشهر الأول مجاني' : `الاشتراك: ${p.subscription_status_label}`}
            tone={p.has_active_subscription ? 'success' : 'warning'}
          />
        </View>
        {p.rejection_reason ? (
          <Text style={styles.rejectBanner}>سبب الرفض الحالي: {p.rejection_reason}</Text>
        ) : null}

        <View style={{ flexDirection: 'row', gap: 8, flexWrap: 'wrap' }}>
          {p.approval_status !== 'approved' && (
            <ThiqaButton
              title={p.free_trial_eligible ? 'اعتماد الحساب + تفعيل الشهر الأول مجاناً' : 'اعتماد الحساب'}
              icon="checkmark-circle-outline"
              size="sm"
              loading={approveMut.isPending}
              onPress={() => approveMut.mutate()}
              style={{ flex: 1 }}
            />
          )}
          <ThiqaButton
            title={showReject ? 'إلغاء الرفض' : 'رفض الحساب'}
            icon="close-circle-outline"
            size="sm"
            variant="danger"
            onPress={() => setShowReject((v) => !v)}
          />
          <ThiqaButton
            title={p.is_active ? 'إيقاف الدخول' : 'تفعيل الدخول'}
            size="sm"
            variant="outline"
            loading={toggleActiveMut.isPending}
            onPress={() => toggleActiveMut.mutate()}
          />
        </View>

        {showReject && (
          <View style={{ gap: 8, marginTop: 6 }}>
            <ThiqaInput
              label="سبب الرفض (يظهر لمقدم الخدمة)"
              multiline
              numberOfLines={2}
              placeholder="مثال: صورة السجل التجاري غير واضحة..."
              value={rejectReason}
              onChangeText={setRejectReason}
            />
            <ThiqaButton
              title="تأكيد رفض الحساب"
              variant="danger"
              size="sm"
              loading={rejectMut.isPending}
              onPress={() => rejectMut.mutate()}
            />
          </View>
        )}
      </ThiqaCard>

      {/* 2. Complete KYC & Business Registration Data */}
      <ThiqaCard>
        <View style={styles.rowBetween}>
          <Text style={styles.sectionTitle}>جميع بيانات مقدم الخدمة</Text>
          <Pressable onPress={() => setShowEdit((v) => !v)}>
            <Text style={styles.editLink}>{showEdit ? 'إغلاق التعديل' : 'تعديل البيانات'}</Text>
          </Pressable>
        </View>

        {!showEdit ? (
          <View style={{ gap: 6, marginTop: 6 }}>
            {[
              ['اسم المسؤول', p.name],
              ['اسم المنشأة', p.business_name],
              ['البريد الإلكتروني', p.email],
              ['رقم الجوال', p.phone],
              ['نوع الخدمة', p.service_type_label],
              ['نوع العقار / المخصص', p.property_kind || p.custom_service_name || '—'],
              ['المدينة', p.city || '—'],
              ['رقم الهوية الوطنية', p.national_id_number || 'غير مسجل'],
              ['رقم السجل التجاري', p.commercial_register || 'غير مسجل'],
              ['اسم البنك', p.bank_name || '—'],
              ['صاحب الحساب البنكي', p.bank_account_name || '—'],
              ['رقم IBAN', p.iban || '—'],
              ['إقرار ملكية الحساب', p.bank_owner_confirmed ? 'نعم ✓' : 'لا'],
              ['تاريخ التسجيل', formatDateTime(p.created_at)],
            ].map(([k, v]) => (
              <View key={k} style={styles.infoRow}>
                <Text style={styles.infoLbl}>{k}</Text>
                <Text style={styles.infoVal}>{v}</Text>
              </View>
            ))}
            {p.service_description ? (
              <View style={styles.descBox}>
                <Text style={styles.infoLbl}>وصف النشاط والخدمة</Text>
                <Text style={styles.descText}>{p.service_description}</Text>
              </View>
            ) : null}
          </View>
        ) : (
          <View style={{ marginTop: 8 }}>
            <ThiqaInput label="اسم المسؤول" value={editName} onChangeText={setEditName} />
            <ThiqaInput label="اسم المنشأة" value={editBiz} onChangeText={setEditBiz} />
            <ThiqaInput label="المدينة" value={editCity} onChangeText={setEditCity} />
            <ThiqaInput label="رقم الهوية الوطنية" ltr value={editNationalId} onChangeText={setEditNationalId} />
            <ThiqaInput label="رقم السجل التجاري" ltr value={editCr} onChangeText={setEditCr} />
            <ThiqaInput label="وصف الخدمة" multiline value={editDesc} onChangeText={setEditDesc} />
            <ThiqaInput label="اسم البنك" value={editBank} onChangeText={setEditBank} />
            <ThiqaInput label="صاحب الحساب" value={editBankAcc} onChangeText={setEditBankAcc} />
            <ThiqaInput label="IBAN" ltr value={editIban} onChangeText={setEditIban} />
            <ThiqaButton title="حفظ تعديلات البيانات" loading={updateMut.isPending} onPress={() => updateMut.mutate()} />
          </View>
        )}
      </ThiqaCard>

      {/* 3. Uploaded KYC Documents (Tap to inspect full image/PDF securely) */}
      <ThiqaCard style={{ gap: 8 }}>
        <Text style={styles.sectionTitle}>الوثائق المرفوعة (الهوية والسجل والتراخيص)</Text>
        {p.documents.length === 0 ? (
          <Text style={styles.muted}>لا توجد وثائق مرفوعة.</Text>
        ) : (
          p.documents.map((doc) => (
            <Pressable
              key={doc.key}
              style={styles.docBtn}
              onPress={() =>
                setViewerDoc({
                  label: `${p.business_name} — ${doc.label}`,
                  url: `/admin/providers/${p.id}/documents/${doc.key}`,
                  isPdf: doc.is_pdf,
                })
              }
            >
              <Ionicons
                name={doc.is_pdf ? 'document-text' : 'image'}
                size={20}
                color={Colors.emerald700}
              />
              <Text style={styles.docLbl}>{doc.label}</Text>
              <View style={styles.viewPill}>
                <Text style={styles.viewPillTxt}>عرض</Text>
              </View>
            </Pressable>
          ))
        )}
      </ThiqaCard>

      {/* 4. Subscription Control */}
      <ThiqaCard style={{ gap: 10 }}>
        <Text style={styles.sectionTitle}>إدارة الاشتراك (بعد الشهر الأول المجاني)</Text>
        <Text style={styles.muted}>
          الحالة: {p.subscription_status_label}
          {p.subscription_ends_at ? ` · ينتهي في ${formatShortDate(p.subscription_ends_at)}` : ''}
        </Text>
        <View style={{ flexDirection: 'row', gap: 10 }}>
          <View style={{ flex: 1 }}>
            <ThiqaInput label="عدد الأشهر" ltr keyboardType="number-pad" value={subMonths} onChangeText={setSubMonths} />
          </View>
          <View style={{ flex: 1 }}>
            <ThiqaInput label="المبلغ (ر.س)" ltr keyboardType="decimal-pad" value={subAmount} onChangeText={setSubAmount} />
          </View>
        </View>
        <ThiqaInput label="مرجع الدفع (اختياري)" value={subRef} onChangeText={setSubRef} />
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <ThiqaButton
            title="تفعيل / تمديد الاشتراك"
            size="sm"
            loading={activateSubMut.isPending}
            onPress={() => activateSubMut.mutate()}
            style={{ flex: 1 }}
          />
          {p.has_active_subscription && (
            <ThiqaButton
              title="إيقاف الاشتراك"
              size="sm"
              variant="danger"
              loading={suspendSubMut.isPending}
              onPress={() => suspendSubMut.mutate()}
            />
          )}
        </View>

        {subscription_orders.length > 0 && (
          <View style={{ marginTop: 8, gap: 8 }}>
            <Text style={styles.subHeading}>طلبات الاشتراك المباشرة</Text>
            {subscription_orders.map((ord) => (
              <View key={ord.id} style={styles.subItem}>
                <View style={styles.rowBetween}>
                  <Text style={styles.boldTxt}>{ord.order_number} · {ord.plan_name}</Text>
                  <StatusBadge label={ord.status_label} tone={statusTone(ord.status)} />
                </View>
                <Text style={styles.muted}>{formatSar(ord.amount)} · {ord.payment_method_label}</Text>
                <View style={{ flexDirection: 'row', gap: 6, marginTop: 6, flexWrap: 'wrap' }}>
                  {ord.is_pending_payment && (
                    <ThiqaButton title="تحقق" size="sm" variant="outline" onPress={() => verifyOrderMut.mutate(ord.id)} />
                  )}
                  {ord.status === 'paid' && (
                    <>
                      <ThiqaButton title="موافقة وتفعيل" size="sm" onPress={() => approveOrderMut.mutate(ord.id)} />
                      <ThiqaButton title="رفض" size="sm" variant="danger" onPress={() => rejectOrderMut.mutate(ord.id)} />
                    </>
                  )}
                </View>
              </View>
            ))}
          </View>
        )}
      </ThiqaCard>

      {/* 5. Wallet & Settlement */}
      <ThiqaCard style={{ gap: 10 }}>
        <Text style={styles.sectionTitle}>المحفظة والتسويات البنكية</Text>
        <View style={styles.rowBetween}>
          <Text style={styles.boldTxt}>الرصيد الحالي: {formatSar(p.wallet_balance)}</Text>
          <Text style={styles.muted}>المحوّل سابقاً: {formatSar(p.total_settled)}</Text>
        </View>
        {Number(p.held_balance ?? 0) > 0 && (
          <View
            style={{
              backgroundColor: Colors.warningBg,
              borderWidth: 1,
              borderColor: Colors.warningBorder,
              borderRadius: Radii.md,
              padding: 10,
            }}
          >
            <Text style={{ fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.warningText }}>
              مبلغ معلق بانتظار رمز التحقق من الحضور: {formatSar(p.held_balance)}
            </Text>
          </View>
        )}
        {p.wallet_balance > 0 && (
          <>
            <ThiqaInput
              label="مبلغ تسوية جزئية (اتركه فارغاً لتصفير الكامل)"
              ltr
              keyboardType="decimal-pad"
              value={settleAmount}
              onChangeText={setSettleAmount}
            />
            <ThiqaInput label="رقم مرجع الحوالة البنكية" value={settleRef} onChangeText={setSettleRef} />
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <ThiqaButton
                title="تصفير كامل الرصيد"
                size="sm"
                variant="obsidian"
                loading={settleMut.isPending}
                onPress={() => settleMut.mutate('full')}
                style={{ flex: 1 }}
              />
              {parseFloat(settleAmount) > 0 && (
                <ThiqaButton
                  title="تسوية جزئية"
                  size="sm"
                  variant="outline"
                  loading={settleMut.isPending}
                  onPress={() => settleMut.mutate('partial')}
                />
              )}
            </View>
          </>
        )}
      </ThiqaCard>

      {/* 6. History Summary */}
      {subscriptions.length > 0 && (
        <ThiqaCard>
          <Text style={styles.sectionTitle}>سجل الاشتراكات ({subscriptions.length})</Text>
          {subscriptions.map((s) => (
            <View key={s.id} style={styles.infoRow}>
              <Text style={styles.infoVal}>{s.plan_name}</Text>
              <Text style={styles.muted}>{formatShortDate(s.starts_at)} ← {formatShortDate(s.ends_at)} · {formatSar(s.amount)}</Text>
            </View>
          ))}
        </ThiqaCard>
      )}

      {wallet_transactions.length > 0 && (
        <ThiqaCard>
          <Text style={styles.sectionTitle}>آخر حركات المحفظة ({wallet_transactions.length})</Text>
          {wallet_transactions.slice(0, 8).map((tx) => (
            <View key={tx.id} style={styles.infoRow}>
              <Text style={styles.infoLbl}>{tx.type_label} {tx.reference ? `(${tx.reference})` : ''}</Text>
              <Text style={[styles.infoVal, { color: tx.type === 'credit' ? Colors.emerald700 : Colors.danger }]}>
                {tx.type === 'credit' ? '+' : '-'}{formatSar(tx.amount)}
              </Text>
            </View>
          ))}
        </ThiqaCard>
      )}

      {recent_invoices.length > 0 && (
        <ThiqaCard>
          <Text style={styles.sectionTitle}>آخر فواتير مقدم الخدمة ({recent_invoices.length})</Text>
          {recent_invoices.slice(0, 6).map((inv) => (
            <View key={inv.id} style={styles.infoRow}>
              <Text style={styles.infoLbl}>{inv.invoice_number} · {inv.customer_name}</Text>
              <Text style={styles.infoVal}>{formatSar(inv.amount)} ({inv.status_label})</Text>
            </View>
          ))}
        </ThiqaCard>
      )}

      <AuthDocViewerModal doc={viewerDoc} onClose={() => setViewerDoc(null)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 12, paddingBottom: 40 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  bizTitle: { fontFamily: Fonts.black, fontSize: 17, color: Colors.ink, flex: 1 },
  sectionTitle: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink, marginBottom: 4 },
  subHeading: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.inkSecondary },
  editLink: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.emerald700 },
  rejectBanner: {
    fontFamily: Fonts.bold,
    fontSize: 12,
    color: Colors.danger,
    backgroundColor: Colors.dangerBg,
    padding: 8,
    borderRadius: Radii.sm,
  },
  infoRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 7,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
    gap: 10,
  },
  infoLbl: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  infoVal: { fontFamily: Fonts.extraBold, fontSize: 12.5, color: Colors.ink, flexShrink: 1, textAlign: 'left' },
  descBox: { marginTop: 8, padding: 10, backgroundColor: Colors.canvasSoft, borderRadius: Radii.md },
  descText: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.ink, marginTop: 4, lineHeight: 20 },
  docBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    padding: 12,
    borderRadius: Radii.md,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
  },
  docLbl: { flex: 1, fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.emerald900 },
  viewPill: {
    backgroundColor: Colors.emerald700,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: Radii.pill,
  },
  viewPillTxt: { fontFamily: Fonts.bold, fontSize: 11, color: Colors.white },
  muted: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted },
  boldTxt: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.ink },
  subItem: {
    padding: 10,
    borderRadius: Radii.md,
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.border,
  },
});
