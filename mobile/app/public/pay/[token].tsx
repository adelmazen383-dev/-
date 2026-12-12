import React, { useState } from 'react';
import {
  Alert,
  Platform,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import * as WebBrowser from 'expo-web-browser';
import { Ionicons } from '@expo/vector-icons';
import { publicApi } from '../../../src/api/endpoints';
import { LuxuryInvoiceView } from '../../../src/components/LuxuryInvoiceView';
import { ListSkeleton } from '../../../src/components/Skeleton';
import { ErrorState, ThiqaButton, ThiqaCard } from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar } from '../../../src/utils/format';

type PayMethodKey = 'apple_pay' | 'standard' | 'tabby' | 'tamara';

export default function PublicProviderInvoicePayScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const [selected, setSelected] = useState<PayMethodKey>(
    Platform.OS === 'ios' ? 'apple_pay' : 'standard'
  );
  const [paying, setPaying] = useState(false);

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['public-provider-invoice', token],
    queryFn: () => publicApi.showProviderInvoice(token!),
    enabled: Boolean(token),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={4} />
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

  const { invoice, methods } = data;

  const handlePay = async () => {
    setPaying(true);
    try {
      const res = await publicApi.payProviderInvoice(token!, selected);
      if (res.checkout_url) {
        await WebBrowser.openBrowserAsync(res.checkout_url);
        // Always re-fetch authoritative server payment status after checkout returns
        await refetch();
      }
    } catch (err) {
      Alert.alert('تعذر بدء الدفع', extractApiError(err));
    } finally {
      setPaying(false);
    }
  };

  const methodCards: Array<{ key: PayMethodKey; title: string; badge: string; sub: string }> = [
    {
      key: 'apple_pay',
      title: 'Apple Pay',
      badge: Platform.OS === 'ios' ? 'موصى به' : 'دفع فوري',
      sub: 'محفظة Apple Wallet · سداد فوري',
    },
    {
      key: 'standard',
      title: 'بطاقة مدى / فيزا / ماستركارد',
      badge: 'دفع مباشر',
      sub: 'مدى · Visa · Mastercard (3DS2)',
    },
    {
      key: 'tabby',
      title: 'تابي (Tabby)',
      badge: '4 دفعات',
      sub: `${formatSar(methods.tabby.installment_4)} / شهرياً · 4 دفعات بدون فوائد`,
    },
    {
      key: 'tamara',
      title: 'تمارا (Tamara)',
      badge: '4 دفعات',
      sub: `${formatSar(methods.tamara.installment_4)} / شهرياً · 4 دفعات بدون فوائد`,
    },
  ];

  const chosenQuote = methods[selected];

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      <LuxuryInvoiceView invoice={invoice} />

      {/* Customer Attendance Code Protection Notice (Zero Code Exposure) */}
      {invoice.attendance_verification_required && !invoice.is_attendance_verified && (
        <View style={styles.protectionNotice}>
          <Ionicons name="shield-checkmark" size={22} color={Colors.emerald800} />
          <View style={{ flex: 1 }}>
            <Text style={styles.protectionTitle}>حماية العميل — ضمان حضور مقدم الخدمة</Text>
            <Text style={styles.protectionText}>
              أرسلت إدارة منصة ثقة رمز تحقق سري مكون من 6 أرقام إلى رقم الواتساب الخاص بك. يُرجى الاحتفاظ بالرمز وعدم مشاركته مع مقدم الخدمة إلا عند حضوره الفعلي وتقديم الخدمة — حتى بعد السداد يبقى المبلغ محفوظاً لدى الإدارة حتى تأكيد الحضور.
            </Text>
          </View>
        </View>
      )}

      {invoice.is_paid ? (
        <View style={styles.paidBanner}>
          <Ionicons name="checkmark-circle" size={36} color={Colors.emerald700} />
          <Text style={styles.paidTitle}>تم سداد الفاتورة بنجاح!</Text>
          <Text style={styles.paidSub}>
            تم تأكيد الدفع عبر {invoice.payment_method_label} · {formatDateTime(invoice.paid_at)}
          </Text>
        </View>
      ) : invoice.status !== 'cancelled' ? (
        <ThiqaCard style={{ gap: 12 }}>
          <Text style={styles.payHeading}>اختر وسيلة الدفع لإتمام السداد</Text>
          <Text style={styles.paySub}>دفع إلكتروني آمن ومشفّر بأعلى معايير الحماية البنكية</Text>

          <View style={{ gap: 10 }}>
            {methodCards.map((card) => {
              const active = selected === card.key;
              const quote = methods[card.key];
              return (
                <Pressable
                  key={card.key}
                  onPress={() => setSelected(card.key)}
                  style={[styles.methodCard, active ? styles.methodCardActive : null]}
                >
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                    <Text style={styles.methodTitle}>{card.title}</Text>
                    <View style={styles.methodBadge}>
                      <Text style={styles.methodBadgeText}>{card.badge}</Text>
                    </View>
                  </View>
                  <Text style={styles.methodPrice}>{formatSar(quote.total)}</Text>
                  <Text style={styles.methodSub}>{card.sub}</Text>
                </Pressable>
              );
            })}
          </View>

          <ThiqaButton
            title={`متابعة الدفع الآن (${formatSar(chosenQuote.total)})`}
            icon="lock-closed"
            variant="obsidian"
            size="lg"
            loading={paying}
            onPress={handlePay}
          />
        </ThiqaCard>
      ) : null}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 16, paddingBottom: 36 },
  paidBanner: {
    backgroundColor: Colors.successBg,
    borderWidth: 1.5,
    borderColor: Colors.emerald500,
    borderRadius: Radii.xl,
    padding: 20,
    alignItems: 'center',
    gap: 6,
  },
  paidTitle: { fontFamily: Fonts.black, fontSize: 18, color: Colors.emerald900 },
  paidSub: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.emerald800, textAlign: 'center' },
  payHeading: { fontFamily: Fonts.black, fontSize: 16, color: Colors.ink, textAlign: 'center' },
  paySub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, textAlign: 'center', marginTop: -6 },
  methodCard: {
    borderWidth: 1.5,
    borderColor: Colors.border,
    borderRadius: Radii.lg,
    padding: 14,
    backgroundColor: Colors.white,
    gap: 3,
  },
  methodCardActive: {
    borderColor: Colors.emerald700,
    backgroundColor: Colors.emerald50,
  },
  methodTitle: { fontFamily: Fonts.black, fontSize: 14, color: Colors.ink },
  methodBadge: {
    paddingHorizontal: 9,
    paddingVertical: 2,
    borderRadius: Radii.pill,
    backgroundColor: Colors.obsidian,
  },
  methodBadgeText: { fontFamily: Fonts.bold, fontSize: 10.5, color: Colors.goldChampagne },
  methodPrice: { fontFamily: Fonts.black, fontSize: 19, color: Colors.emerald700, marginTop: 4 },
  methodSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted },
  protectionNotice: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    backgroundColor: Colors.emerald50,
    borderWidth: 1.5,
    borderColor: Colors.emerald200,
    borderRadius: Radii.lg,
    padding: 14,
  },
  protectionTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald900 },
  protectionText: {
    fontFamily: Fonts.semiBold,
    fontSize: 12,
    color: Colors.emerald800,
    marginTop: 4,
    lineHeight: 19,
  },
});
