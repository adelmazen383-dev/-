import React, { useState } from 'react';
import {
  Alert,
  Linking,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as Clipboard from 'expo-clipboard';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { providerApi } from '../../../src/api/endpoints';
import { useAuth } from '../../../src/context/AuthContext';
import { AuthDocViewerModal, type AuthDocTarget } from '../../../src/components/AuthDocViewerModal';
import {
  LuxuryInvoiceView,
  buildPrintableInvoiceHtml,
} from '../../../src/components/LuxuryInvoiceView';
import { ListSkeleton } from '../../../src/components/Skeleton';
import { ErrorState, ThiqaButton, ThiqaCard } from '../../../src/components/UI';
import { Colors, Fonts } from '../../../src/theme/tokens';
import type { ProviderAccount } from '../../../src/types/api';
import { extractApiError, formatSar, shareLink } from '../../../src/utils/format';

export default function ProviderInvoiceDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const provider = user as ProviderAccount;
  const [viewingDoc, setViewingDoc] = useState<AuthDocTarget | null>(null);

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
});
