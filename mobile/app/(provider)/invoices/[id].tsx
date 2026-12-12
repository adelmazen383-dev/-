import React, { useState } from 'react';
import {
  Alert,
  Linking,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as Clipboard from 'expo-clipboard';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../../src/api/endpoints';
import { useAuth } from '../../../src/context/AuthContext';
import { AuthDocViewerModal, type AuthDocTarget } from '../../../src/components/AuthDocViewerModal';
import {
  LuxuryInvoiceView,
  buildPrintableInvoiceHtml,
} from '../../../src/components/LuxuryInvoiceView';
import { ListSkeleton } from '../../../src/components/Skeleton';
import { ErrorState, StatusBadge, ThiqaButton, ThiqaCard } from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import type { ProviderAccount } from '../../../src/types/api';
import {
  extractApiError,
  formatDateTime,
  formatSar,
  normalizeAttendanceCodeInput,
  shareLink,
} from '../../../src/utils/format';

export default function ProviderInvoiceDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const provider = user as ProviderAccount;
  const [viewingDoc, setViewingDoc] = useState<AuthDocTarget | null>(null);
  const [attendanceCode, setAttendanceCode] = useState('');

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-invoice', id],
    queryFn: () => providerApi.invoiceShow(id!),
    enabled: Boolean(id),
  });

  const checkStatusMutation = useMutation({
    mutationFn: () => providerApi.invoiceCheckStatus(id!),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['provider-invoice', id] });
      queryClient.invalidateQueries({ queryKey: ['provider-invoices'] });
      queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['provider-wallet'] });
      Alert.alert(res.paid ? 'تم تأكيد السداد!' : 'حالة الدفع', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const verifyAttendanceMutation = useMutation({
    mutationFn: () => {
      const normalized = normalizeAttendanceCodeInput(attendanceCode);
      if (normalized.length !== 6) {
        throw new Error('يرجى إدخال رمز التحقق المكون من 6 أرقام من العميل.');
      }
      return providerApi.invoiceVerifyAttendance(id!, normalized);
    },
    onSuccess: (res) => {
      setAttendanceCode('');
      queryClient.invalidateQueries({ queryKey: ['provider-invoice', id] });
      queryClient.invalidateQueries({ queryKey: ['provider-invoices'] });
      queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
      queryClient.invalidateQueries({ queryKey: ['provider-wallet'] });
      Alert.alert(
        res.released_to_wallet ? 'تم فك التعليق وإيداع المحفظة!' : 'تم تأكيد الحضور!',
        res.message
      );
    },
    onError: (err) => Alert.alert('تعذر التحقق من الرمز', extractApiError(err)),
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

  const { invoice } = data;

  const handleCopy = async () => {
    await Clipboard.setStringAsync(invoice.public_payment_url);
    Alert.alert('تم النسخ', 'تم نسخ رابط الفاتورة والدفع العام لمشاركته مع العميل.');
  };

  const handleShare = async () => {
    await shareLink(
      `فاتورة ${invoice.invoice_number}`,
      `مرحباً ${invoice.customer_name}، إليك رابط سداد فاتورة (${invoice.title}) بقيمة ${formatSar(invoice.amount)}:`,
      invoice.public_payment_url
    );
  };

  const handlePrintPdf = async () => {
    try {
      const html = buildPrintableInvoiceHtml(invoice);
      const { uri } = await Print.printToFileAsync({ html });
      if (await Sharing.isAvailableAsync()) {
        await Sharing.shareAsync(uri, {
          mimeType: 'application/pdf',
          dialogTitle: `فاتورة ${invoice.invoice_number}`,
        });
      } else {
        await Print.printAsync({ html });
      }
    } catch {
      Alert.alert('خطأ', 'تعذر تجهيز ملف الفاتورة للطباعة.');
    }
  };

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl
          refreshing={isRefetching}
          onRefresh={() => { void refetch(); }}
          tintColor={Colors.emerald700}
        />
      }
    >
      {/* Attendance Verification & Held Balance Release Card (Zero Provider Code Visibility) */}
      {invoice.attendance_verification_required ? (
        invoice.is_attendance_verified ? (
          <View style={styles.attVerifiedBox}>
            <Ionicons name="shield-checkmark" size={24} color={Colors.emerald700} />
            <View style={{ flex: 1 }}>
              <Text style={styles.attVerifiedTitle}>تم تأكيد حضورك للعميل بنجاح</Text>
              <Text style={styles.attVerifiedSub}>
                {invoice.attendance_verified_at
                  ? `وقت التأكيد: ${formatDateTime(invoice.attendance_verified_at)}`
                  : 'تم التحقق من رمز الحضور.'}
                {invoice.is_wallet_credited
                  ? ` · تم إيداع ${formatSar(invoice.amount)} في محفظتك`
                  : ' · سيُضاف المبلغ لمحفظتك فور سداد العميل'}
              </Text>
            </View>
          </View>
        ) : (
          <ThiqaCard
            style={{
              ...styles.attCard,
              ...(invoice.is_amount_held ? styles.attCardHeld : styles.attCardPending),
            }}
          >
            <View style={styles.attHeaderRow}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flex: 1 }}>
                <Ionicons
                  name={invoice.is_amount_held ? 'lock-closed' : 'key-outline'}
                  size={20}
                  color={invoice.is_amount_held ? Colors.warningText : Colors.info}
                />
                <Text style={styles.attTitle}>تأكيد حضور مقدم الخدمة للعميل</Text>
              </View>
              <StatusBadge
                label={invoice.is_amount_held ? 'مبلغ معلق' : 'بانتظار الرمز'}
                tone={invoice.is_amount_held ? 'warning' : 'info'}
              />
            </View>

            <Text style={styles.attDesc}>
              {invoice.is_amount_held
                ? `تم سداد الفاتورة بمبلغ ${formatSar(invoice.amount)} وهو محفوظ حالياً كمبلغ معلق. عند حضورك للعميل اطلب منه رمز التحقق المكون من 6 أرقام المرسل على واتسابه وأدخله هنا لفك التعليق وإضافته فوراً لمحفظتك.`
                : 'أرسلت الإدارة رمز تحقق سري من 6 أرقام إلى واتساب العميل مباشرة. عند حضورك للعميل اطلب منه الرمز وأدخله هنا (حتى بعد السداد لن ينزل المبلغ للمحفظة إلا بهذا الرمز).'}
            </Text>

            <View style={styles.attInputRow}>
              <TextInput
                value={attendanceCode}
                onChangeText={(v) => setAttendanceCode(normalizeAttendanceCodeInput(v))}
                placeholder="أدخل 6 أرقام"
                placeholderTextColor={Colors.inkLight}
                keyboardType="number-pad"
                maxLength={6}
                style={styles.attInput}
              />
              <ThiqaButton
                title={invoice.is_amount_held ? 'تأكيد وفك التعليق' : 'تأكيد الحضور'}
                icon="checkmark-circle-outline"
                variant={invoice.is_amount_held ? 'amber' : 'emerald'}
                size="md"
                loading={verifyAttendanceMutation.isPending}
                onPress={() => verifyAttendanceMutation.mutate()}
              />
            </View>
          </ThiqaCard>
        )
      ) : null}

      {/* Quick Action Bar */}
      <ThiqaCard style={{ gap: 10 }}>
        <View style={styles.btnGrid}>
          <ThiqaButton
            title="مشاركة الرابط"
            icon="share-social-outline"
            size="sm"
            onPress={handleShare}
            style={{ flex: 1 }}
          />
          <ThiqaButton
            title="إرسال واتساب"
            icon="logo-whatsapp"
            size="sm"
            variant="emerald"
            onPress={() => Linking.openURL(invoice.whatsapp_share_url)}
            style={{ flex: 1 }}
          />
        </View>
        <View style={styles.btnGrid}>
          <ThiqaButton
            title="نسخ الرابط"
            icon="copy-outline"
            size="sm"
            variant="outline"
            onPress={handleCopy}
            style={{ flex: 1 }}
          />
          <ThiqaButton
            title="تصدير PDF / طباعة"
            icon="print-outline"
            size="sm"
            variant="ghost"
            onPress={handlePrintPdf}
            style={{ flex: 1 }}
          />
        </View>

        {!invoice.is_paid && (
          <ThiqaButton
            title="تحديث حالة الدفع من البوابة"
            icon="sync-outline"
            variant="amber"
            loading={checkStatusMutation.isPending}
            onPress={() => checkStatusMutation.mutate()}
          />
        )}

        <ThiqaButton
          title="معاينة صفحة دفع العميل"
          icon="open-outline"
          variant="outline"
          size="sm"
          onPress={() => router.push(`/public/pay/${invoice.public_token}`)}
        />

        {provider?.is_serviced_suites && provider?.can_operate && (
          <ThiqaButton
            title="إنشاء عقد إلكتروني لهذه الفاتورة"
            icon="document-text-outline"
            variant="obsidian"
            onPress={() =>
              router.push({
                pathname: '/(provider)/contracts/create',
                params: { invoice_id: String(invoice.id) },
              })
            }
          />
        )}
      </ThiqaCard>

      {/* Luxury Obsidian & Gold Invoice Renderer */}
      <LuxuryInvoiceView invoice={invoice} />

      {invoice.has_attachment ? (
        <ThiqaCard style={{ gap: 8 }}>
          <Text style={styles.attachLabel}>مرفق عرض السعر / الفاتورة</Text>
          <ThiqaButton
            title="عرض المرفق داخل التطبيق"
            icon="eye-outline"
            variant="outline"
            size="sm"
            onPress={() =>
              setViewingDoc({
                label: `مرفق الفاتورة ${invoice.invoice_number}`,
                url: `/provider/invoices/${invoice.id}/attachment`,
                isPdf: !invoice.attachment_is_image,
              })
            }
          />
          {invoice.public_attachment_url ? (
            <ThiqaButton
              title="فتح الرابط العام للمرفق"
              icon="open-outline"
              variant="ghost"
              size="sm"
              onPress={() => Linking.openURL(invoice.public_attachment_url!)}
            />
          ) : null}
        </ThiqaCard>
      ) : null}

      <AuthDocViewerModal doc={viewingDoc} onClose={() => setViewingDoc(null)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  btnGrid: { flexDirection: 'row', gap: 10 },
  attachLabel: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink, marginBottom: 10 },
  attVerifiedBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.successBg,
    borderWidth: 1.5,
    borderColor: Colors.emerald400,
    borderRadius: Radii.lg,
    padding: 14,
  },
  attVerifiedTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald900 },
  attVerifiedSub: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.emerald800, marginTop: 2 },
  attCard: { gap: 10, borderWidth: 1.5 },
  attCardHeld: { backgroundColor: Colors.warningBg, borderColor: Colors.warningBorder },
  attCardPending: { backgroundColor: Colors.white, borderColor: Colors.borderStrong },
  attHeaderRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  attTitle: { fontFamily: Fonts.black, fontSize: 14, color: Colors.ink },
  attDesc: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkSecondary, lineHeight: 19 },
  attInputRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 2 },
  attInput: {
    flex: 1,
    minHeight: 46,
    backgroundColor: Colors.white,
    borderWidth: 1.5,
    borderColor: Colors.borderStrong,
    borderRadius: Radii.md,
    paddingHorizontal: 14,
    fontFamily: Fonts.black,
    fontSize: 18,
    letterSpacing: 4,
    color: Colors.ink,
    textAlign: 'center',
  },
});
