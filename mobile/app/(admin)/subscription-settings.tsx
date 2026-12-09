import React, { useEffect, useState } from 'react';
import {
  Alert,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import { ErrorState, ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

interface PlanDraft {
  enabled: boolean;
  price: string;
  label: string;
}

export default function AdminSubscriptionSettingsScreen() {
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-sub-settings'],
    queryFn: adminApi.subscriptionSettingsGet,
  });

  const [p1, setP1] = useState<PlanDraft>({ enabled: true, price: '199', label: 'الباقة الشهرية (شهر واحد)' });
  const [p3, setP3] = useState<PlanDraft>({ enabled: true, price: '549', label: 'باقة 3 أشهر' });
  const [p6, setP6] = useState<PlanDraft>({ enabled: false, price: '999', label: 'باقة 6 أشهر' });
  const [p12, setP12] = useState<PlanDraft>({ enabled: false, price: '1799', label: 'الباقة السنوية (12 شهراً)' });

  const [featuresText, setFeaturesText] = useState('');
  const [whatsapp, setWhatsapp] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [bankName, setBankName] = useState('');
  const [bankAccount, setBankAccount] = useState('');
  const [bankIban, setBankIban] = useState('');
  const [contactNote, setContactNote] = useState('');

  useEffect(() => {
    const cfg = data?.config;
    if (!cfg) return;
    const plans = cfg.plans || {};
    if (plans['1']) setP1({ enabled: Boolean(plans['1'].enabled), price: String(plans['1'].price), label: plans['1'].label });
    if (plans['3']) setP3({ enabled: Boolean(plans['3'].enabled), price: String(plans['3'].price), label: plans['3'].label });
    if (plans['6']) setP6({ enabled: Boolean(plans['6'].enabled), price: String(plans['6'].price), label: plans['6'].label });
    if (plans['12']) setP12({ enabled: Boolean(plans['12'].enabled), price: String(plans['12'].price), label: plans['12'].label });
    setFeaturesText(cfg.features_text || '');
    setWhatsapp(cfg.whatsapp || '');
    setPhone(cfg.phone || '');
    setEmail(cfg.email || '');
    setBankName(cfg.bank_name || '');
    setBankAccount(cfg.bank_account || '');
    setBankIban(cfg.bank_iban || '');
    setContactNote(cfg.contact_note || '');
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () =>
      adminApi.subscriptionSettingsSave({
        plan_1m_enabled: p1.enabled,
        plan_1m_price: parseFloat(p1.price) || 0,
        plan_1m_label: p1.label.trim(),
        plan_3m_enabled: p3.enabled,
        plan_3m_price: parseFloat(p3.price) || 0,
        plan_3m_label: p3.label.trim(),
        plan_6m_enabled: p6.enabled,
        plan_6m_price: parseFloat(p6.price) || 0,
        plan_6m_label: p6.label.trim(),
        plan_12m_enabled: p12.enabled,
        plan_12m_price: parseFloat(p12.price) || 0,
        plan_12m_label: p12.label.trim(),
        features_text: featuresText,
        whatsapp: whatsapp.trim(),
        phone: phone.trim(),
        email: email.trim() || null,
        bank_name: bankName.trim(),
        bank_account: bankAccount.trim(),
        bank_iban: bankIban.trim(),
        contact_note: contactNote.trim(),
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-sub-settings'] });
      Alert.alert('تم الحفظ', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={4} />
      </ScrollView>
    );
  }

  if (error) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ErrorState message={extractApiError(error)} onRetry={refetch} />
      </ScrollView>
    );
  }

  const renderPlanCard = (
    title: string,
    plan: PlanDraft,
    setPlan: React.Dispatch<React.SetStateAction<PlanDraft>>
  ) => (
    <ThiqaCard>
      <View style={styles.switchRow}>
        <Text style={styles.cardTitle}>{title}</Text>
        <Switch
          value={plan.enabled}
          onValueChange={(v) => setPlan((prev) => ({ ...prev, enabled: v }))}
          trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
        />
      </View>
      <ThiqaInput
        label="اسم الباقة الظاهر لمقدمي الخدمات"
        value={plan.label}
        onChangeText={(v) => setPlan((prev) => ({ ...prev, label: v }))}
      />
      <ThiqaInput
        label="السعر (ر.س)"
        ltr
        keyboardType="decimal-pad"
        value={plan.price}
        onChangeText={(v) => setPlan((prev) => ({ ...prev, price: v }))}
      />
    </ThiqaCard>
  );

  return (
    <ScrollView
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
    >
      <ThiqaCard style={{ backgroundColor: Colors.emerald50, borderColor: Colors.emerald200 }}>
        <Text style={styles.trialNoteTitle}>الشهر الأول مجاني تلقائياً</Text>
        <Text style={styles.trialNoteSub}>
          يحصل كل مقدم خدمة جديد على الشهر الأول مجاناً عند اعتماد حسابه تلقائياً، ثم يجدد الاشتراك عبر الباقات المحددة أدناه.
        </Text>
      </ThiqaCard>

      {renderPlanCard('باقة شهر واحد (1 شهر)', p1, setP1)}
      {renderPlanCard('باقة 3 أشهر', p3, setP3)}
      {renderPlanCard('باقة 6 أشهر', p6, setP6)}
      {renderPlanCard('الباقة السنوية (12 شهراً)', p12, setP12)}

      <ThiqaCard>
        <Text style={styles.cardTitle}>مميزات الاشتراك (سطر لكل ميزة)</Text>
        <ThiqaInput
          label="قائمة المميزات"
          multiline
          numberOfLines={5}
          style={{ minHeight: 100, textAlignVertical: 'top' }}
          value={featuresText}
          onChangeText={setFeaturesText}
        />
      </ThiqaCard>

      <ThiqaCard>
        <Text style={styles.cardTitle}>بيانات التواصل والتحويل البنكي</Text>
        <ThiqaInput label="رقم الواتساب" ltr keyboardType="phone-pad" value={whatsapp} onChangeText={setWhatsapp} />
        <ThiqaInput label="رقم الجوال" ltr keyboardType="phone-pad" value={phone} onChangeText={setPhone} />
        <ThiqaInput label="البريد الإلكتروني" ltr keyboardType="email-address" value={email} onChangeText={setEmail} />
        <ThiqaInput label="اسم البنك" value={bankName} onChangeText={setBankName} />
        <ThiqaInput label="اسم صاحب الحساب" value={bankAccount} onChangeText={setBankAccount} />
        <ThiqaInput label="رقم الآيبان (IBAN)" ltr value={bankIban} onChangeText={setBankIban} />
        <ThiqaInput
          label="ملاحظة التواصل"
          multiline
          numberOfLines={3}
          value={contactNote}
          onChangeText={setContactNote}
        />
      </ThiqaCard>

      <ThiqaButton
        title="حفظ إعدادات الباقات والاشتراك"
        icon="save-outline"
        loading={saveMut.isPending}
        onPress={() => saveMut.mutate()}
      />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 38 },
  cardTitle: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink, marginBottom: 8 },
  switchRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 },
  trialNoteTitle: { fontFamily: Fonts.black, fontSize: 14, color: Colors.emerald900, marginBottom: 4 },
  trialNoteSub: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.emerald800, lineHeight: 19 },
});
