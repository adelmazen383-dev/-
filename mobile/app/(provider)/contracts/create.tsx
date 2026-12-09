import React, { useEffect, useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useQueryClient } from '@tanstack/react-query';
import { providerApi } from '../../../src/api/endpoints';
import { useAuth } from '../../../src/context/AuthContext';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../../src/components/UI';
import { Colors, Fonts } from '../../../src/theme/tokens';
import type { ProviderAccount } from '../../../src/types/api';
import { extractApiError } from '../../../src/utils/format';

export default function CreateProviderContractScreen() {
  const { invoice_id, editId } = useLocalSearchParams<{ invoice_id?: string; editId?: string }>();
  const isEditing = Boolean(editId);
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const provider = user as ProviderAccount;

  const [lessorName, setLessorName] = useState(provider?.name || '');
  const [lessorId, setLessorId] = useState(provider?.national_id_number || '');
  const [lessorPhone, setLessorPhone] = useState(provider?.phone || '');
  const [lesseeName, setLesseeName] = useState('');
  const [lesseeId, setLesseeId] = useState('');
  const [lesseePhone, setLesseePhone] = useState('');
  const [propertyDetails, setPropertyDetails] = useState('');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [rentAmount, setRentAmount] = useState('');
  const [depositAmount, setDepositAmount] = useState('0');
  const [tourismLicense, setTourismLicense] = useState('');
  const [additionalTerms, setAdditionalTerms] = useState('');
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (editId) {
      providerApi
        .contractShow(editId)
        .then(({ contract: c }) => {
          setLessorName(c.lessor_name || '');
          setLessorId(c.lessor_national_id || '');
          setLessorPhone(c.lessor_phone || '');
          setLesseeName(c.lessee_name || '');
          setLesseeId(c.lessee_national_id || '');
          setLesseePhone(c.lessee_phone || '');
          setPropertyDetails(c.property_details || '');
          setStartDate(c.start_date ? String(c.start_date).slice(0, 16).replace('T', ' ') : '');
          setEndDate(c.end_date ? String(c.end_date).slice(0, 16).replace('T', ' ') : '');
          setRentAmount(String(c.rent_amount ?? ''));
          setDepositAmount(String(c.deposit_amount ?? '0'));
          setTourismLicense(c.tourism_license_number || '');
          setAdditionalTerms(c.additional_terms || '');
        })
        .catch(() => {});
      return;
    }
    if (!invoice_id) return;
    providerApi
      .contractPrefill(invoice_id)
      .then(({ prefill }) => {
        if (prefill.lessor_name) setLessorName(String(prefill.lessor_name));
        if (prefill.lessor_national_id) setLessorId(String(prefill.lessor_national_id));
        if (prefill.lessor_phone) setLessorPhone(String(prefill.lessor_phone));
        if (prefill.lessee_name) setLesseeName(String(prefill.lessee_name));
        if (prefill.lessee_national_id) setLesseeId(String(prefill.lessee_national_id));
        if (prefill.lessee_phone) setLesseePhone(String(prefill.lessee_phone));
        if (prefill.property_details) setPropertyDetails(String(prefill.property_details));
        if (prefill.start_date) setStartDate(String(prefill.start_date).replace('T', ' '));
        if (prefill.end_date) setEndDate(String(prefill.end_date).replace('T', ' '));
        if (prefill.rent_amount) setRentAmount(String(prefill.rent_amount));
        if (prefill.deposit_amount !== undefined && prefill.deposit_amount !== null) {
          setDepositAmount(String(prefill.deposit_amount));
        }
        if (prefill.additional_terms) setAdditionalTerms(String(prefill.additional_terms));
      })
      .catch(() => {});
  }, [invoice_id, editId]);

  const handleSubmit = async () => {
    if (!lessorName.trim() || !lessorId.trim() || !lesseeName.trim() || !lesseeId.trim() || !propertyDetails.trim() || !startDate.trim() || !endDate.trim() || !rentAmount) {
      Alert.alert('بيانات مطلوبة', 'يرجى إكمال جميع بيانات المؤجر والمستأجر والعقار والتواريخ وقيمة الإيجار.');
      return;
    }

    setLoading(true);
    try {
      const payload = {
        provider_invoice_id: invoice_id ? Number(invoice_id) : undefined,
        lessor_name: lessorName.trim(),
        lessor_national_id: lessorId.trim(),
        lessor_phone: lessorPhone.trim(),
        lessee_name: lesseeName.trim(),
        lessee_national_id: lesseeId.trim(),
        lessee_phone: lesseePhone.trim(),
        property_details: propertyDetails.trim(),
        start_date: startDate.trim(),
        end_date: endDate.trim(),
        rent_amount: parseFloat(rentAmount),
        deposit_amount: parseFloat(depositAmount || '0'),
        tourism_license_number: tourismLicense.trim() || undefined,
        additional_terms: additionalTerms.trim() || undefined,
      };

      const res = isEditing && editId
        ? await providerApi.contractUpdate(Number(editId), payload)
        : await providerApi.contractCreate(payload);

      queryClient.invalidateQueries({ queryKey: ['provider-contracts'] });
      if (editId) queryClient.invalidateQueries({ queryKey: ['provider-contract', editId] });
      Alert.alert(isEditing ? 'تم تحديث العقد' : 'تم إنشاء العقد', res.message, [
        {
          text: 'عرض العقد',
          onPress: () => router.replace(`/(provider)/contracts/${res.contract.id}`),
        },
      ]);
    } catch (err) {
      Alert.alert(isEditing ? 'تعذر تحديث العقد' : 'تعذر إنشاء العقد', extractApiError(err));
    } finally {
      setLoading(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <ThiqaCard>
        <Text style={styles.title}>الطرف الأول (المؤجر)</Text>
        <ThiqaInput label="اسم المؤجر" required value={lessorName} onChangeText={setLessorName} />
        <ThiqaInput label="رقم هوية المؤجر" required ltr keyboardType="number-pad" value={lessorId} onChangeText={setLessorId} />
        <ThiqaInput label="جوال المؤجر" required ltr keyboardType="phone-pad" value={lessorPhone} onChangeText={setLessorPhone} />
      </ThiqaCard>

      <ThiqaCard>
        <Text style={styles.title}>الطرف الثاني (المستأجر)</Text>
        <ThiqaInput label="اسم المستأجر" required value={lesseeName} onChangeText={setLesseeName} />
        <ThiqaInput label="رقم هوية المستأجر" required ltr keyboardType="number-pad" value={lesseeId} onChangeText={setLesseeId} />
        <ThiqaInput label="جوال المستأجر" required ltr keyboardType="phone-pad" value={lesseePhone} onChangeText={setLesseePhone} />
      </ThiqaCard>

      <ThiqaCard>
        <Text style={styles.title}>تفاصيل الوحدة والإيجار</Text>
        <ThiqaInput label="وصف العقار / رقم الشقة أو الجناح" required value={propertyDetails} onChangeText={setPropertyDetails} />
        <ThiqaInput label="تاريخ ووقت البداية (YYYY-MM-DD HH:MM)" required ltr placeholder="2026-12-10 15:00" value={startDate} onChangeText={setStartDate} />
        <ThiqaInput label="تاريخ ووقت النهاية (YYYY-MM-DD HH:MM)" required ltr placeholder="2026-12-13 12:00" value={endDate} onChangeText={setEndDate} />
        <ThiqaInput label="قيمة الإيجار (ر.س)" required ltr keyboardType="decimal-pad" value={rentAmount} onChangeText={setRentAmount} />
        <ThiqaInput label="مبلغ التأمين (ر.س)" required ltr keyboardType="decimal-pad" value={depositAmount} onChangeText={setDepositAmount} />
        <ThiqaInput label="رقم ترخيص السياحة (اختياري)" ltr value={tourismLicense} onChangeText={setTourismLicense} />
        <ThiqaInput label="شروط إضافية (اختياري)" multiline numberOfLines={3} value={additionalTerms} onChangeText={setAdditionalTerms} />

        <ThiqaButton
          title="إنشاء العقد وتوليد مسودة PDF"
          icon="document-text-outline"
          size="lg"
          loading={loading}
          onPress={handleSubmit}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  title: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 12 },
});
