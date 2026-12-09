import React, { useState } from 'react';
import { Alert, Linking, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { publicApi } from '../../../../src/api/endpoints';
import { SignaturePad } from '../../../../src/components/SignaturePad';
import { ListSkeleton } from '../../../../src/components/Skeleton';
import { ErrorState, StatusBadge, ThiqaButton, ThiqaCard, statusTone } from '../../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar } from '../../../../src/utils/format';

export default function PublicContractSignScreen() {
  const { type, token } = useLocalSearchParams<{ type: 'core' | 'provider'; token: string }>();
  const router = useRouter();
  const [signatureUri, setSignatureUri] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [completedPdf, setCompletedPdf] = useState<string | null>(null);
  const [doneMsg, setDoneMsg] = useState<string | null>(null);

  const safeType: 'core' | 'provider' = type === 'provider' ? 'provider' : 'core';

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['public-sign', safeType, token],
    queryFn: () => publicApi.showContractForSigning(safeType, token!),
    enabled: Boolean(token),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={3} />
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

  const contract = data.contract;
  const roleLabel = data.role === 'lessor' ? 'المؤجر (الطرف الأول)' : 'المستأجر (الطرف الثاني)';

  const handleSign = async () => {
    if (!signatureUri) {
      Alert.alert('التوقيع مطلوب', 'يرجى رسم توقيعك داخل الإطار قبل الإرسال.');
      return;
    }
    setSubmitting(true);
    try {
      const res = await publicApi.submitSignature(safeType, token!, signatureUri);
      setDoneMsg(res.message);
      if (res.download_url) setCompletedPdf(res.download_url);
      await refetch();
    } catch (err) {
      Alert.alert('تعذر حفظ التوقيع', extractApiError(err));
    } finally {
      setSubmitting(false);
    }
  };

  const handleReject = () => {
    Alert.alert('رفض العقد', 'هل أنت متأكد من رفض هذا العقد؟ لا يمكن التراجع عن هذا الإجراء.', [
      { text: 'إلغاء', style: 'cancel' },
      {
        text: 'تأكيد الرفض',
        style: 'destructive',
        onPress: async () => {
          try {
            const res = await publicApi.rejectSignature(safeType, token!);
            setDoneMsg(res.message);
            await refetch();
          } catch (err) {
            Alert.alert('خطأ', extractApiError(err));
          }
        },
      },
    ]);
  };

  return (
    <ScrollView contentContainerStyle={styles.container}>
      <ThiqaCard style={{ gap: 8 }}>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={styles.num}>{contract.contract_number}</Text>
          <StatusBadge label={contract.status_label} tone={statusTone(contract.status)} />
        </View>
        <Text style={styles.roleBanner}>دور التوقيع الحالي: {roleLabel}</Text>
        <Text style={styles.meta}>تفاصيل العقار: {contract.property_details}</Text>
        <Text style={styles.meta}>
          المدة: {formatDateTime(contract.start_date)} → {formatDateTime(contract.end_date)}
        </Text>
        <Text style={styles.rent}>
          الإيجار: {formatSar(contract.rent_amount)} · التأمين: {formatSar(contract.deposit_amount)}
        </Text>
        {contract.pdf_url ? (
          <ThiqaButton
            title="معاينة مسودة العقد الكاملة PDF"
            icon="document-outline"
            variant="outline"
            size="sm"
            onPress={() => Linking.openURL(contract.pdf_url!)}
            style={{ marginTop: 6 }}
          />
        ) : null}
      </ThiqaCard>

      {doneMsg ? (
        <ThiqaCard style={{ alignItems: 'center', gap: 10 }}>
          <Ionicons name="checkmark-circle" size={44} color={Colors.emerald700} />
          <Text style={styles.doneTitle}>{doneMsg}</Text>
          {completedPdf ? (
            <ThiqaButton
              title="تحميل العقد الموقّع PDF"
              icon="download-outline"
              onPress={() => Linking.openURL(completedPdf)}
            />
          ) : null}
          <ThiqaButton
            title="التحقق من العقد"
            variant="outline"
            size="sm"
            onPress={() =>
              router.push(`/public/verify?contract_number=${encodeURIComponent(contract.contract_number)}`)
            }
          />
        </ThiqaCard>
      ) : contract.is_terminal ? (
        <ThiqaCard style={{ alignItems: 'center', gap: 10 }}>
          <Text style={styles.doneTitle}>هذا العقد في حالة نهائية ({contract.status_label})</Text>
          {contract.signed_pdf_url ? (
            <ThiqaButton
              title="تحميل العقد الموقّع PDF"
              icon="download-outline"
              onPress={() => Linking.openURL(contract.signed_pdf_url!)}
            />
          ) : null}
        </ThiqaCard>
      ) : (
        <ThiqaCard style={{ gap: 14 }}>
          <SignaturePad onChange={setSignatureUri} />
          <ThiqaButton
            title="اعتماد وإرسال التوقيع الإلكتروني"
            icon="checkmark-done"
            size="lg"
            loading={submitting}
            onPress={handleSign}
          />
          <ThiqaButton
            title="رفض العقد"
            variant="danger"
            size="sm"
            onPress={handleReject}
          />
        </ThiqaCard>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  num: { fontFamily: Fonts.black, fontSize: 16, color: Colors.emerald800 },
  roleBanner: {
    fontFamily: Fonts.extraBold,
    fontSize: 13,
    color: Colors.emerald900,
    backgroundColor: Colors.emerald50,
    padding: 8,
    borderRadius: Radii.sm,
  },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary },
  rent: { fontFamily: Fonts.black, fontSize: 14, color: Colors.emerald700 },
  doneTitle: { fontFamily: Fonts.black, fontSize: 16, color: Colors.ink, textAlign: 'center' },
});
