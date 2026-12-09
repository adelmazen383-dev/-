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
import { ListSkeleton } from '../../../src/components/Skeleton';
import { ErrorState, StatusBadge, ThiqaButton, ThiqaCard, statusTone } from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import { extractApiError, formatSar } from '../../../src/utils/format';

type PayMethodKey = 'apple_pay' | 'standard' | 'tabby' | 'tamara';

export default function PublicBookingCardScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const [selected, setSelected] = useState<PayMethodKey>(
    Platform.OS === 'ios' ? 'apple_pay' : 'standard'
  );
  const [paying, setPaying] = useState(false);

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['public-booking-card', token],
    queryFn: () => publicApi.showBookingCard(token!),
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
      const res = await publicApi.payBookingCard(token!, selected);
      if (res.checkout_url) {
        await WebBrowser.openBrowserAsync(res.checkout_url);
        await refetch();
      }
    } catch (err) {
      Alert.alert('تعذر بدء الدفع', extractApiError(err));
    } finally {
      setPaying(false);
    }
  };

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      <ThiqaCard style={{ gap: 8 }}>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={styles.invNum}>{invoice.invoice_number}</Text>
          <StatusBadge label={invoice.status_label} tone={statusTone(invoice.status)} />
        </View>
        <Text style={styles.name}>{invoice.customer_name}</Text>
        {invoice.property_name ? <Text style={styles.meta}>المنشأة: {invoice.property_name}</Text> : null}
        <Text style={styles.meta}>وحدة / جناح: {invoice.suite_number || invoice.apartment_number}</Text>
        {invoice.check_in_date && invoice.check_out_date ? (
          <Text style={styles.meta}>
            الإقامة: {invoice.check_in_date} → {invoice.check_out_date} ({invoice.nights_count} ليالي)
          </Text>
        ) : null}
        <View style={styles.totalHero}>
          <Text style={styles.totalLabel}>المبلغ الأساسي (شامل التأمين)</Text>
          <Text style={styles.totalValue}>{formatSar(invoice.base_amount)}</Text>
        </View>
      </ThiqaCard>

      {invoice.is_paid ? (
        <View style={styles.paidBox}>
          <Ionicons name="checkmark-circle" size={34} color={Colors.emerald700} />
          <Text style={styles.paidTitle}>تم سداد كارت الحجز وتأكيده بنجاح</Text>
        </View>
      ) : (
        <ThiqaCard style={{ gap: 10 }}>
          <Text style={styles.heading}>اختر وسيلة الدفع</Text>
          {(
            [
              ['apple_pay', 'Apple Pay'],
              ['standard', 'بطاقة مدى / فيزا / ماستركارد'],
              ['tabby', 'تابي (4 دفعات)'],
              ['tamara', 'تمارا (4 دفعات)'],
            ] as Array<[PayMethodKey, string]>
          ).map(([k, lbl]) => {
            const active = selected === k;
            return (
              <Pressable
                key={k}
                onPress={() => setSelected(k)}
                style={[styles.cardOpt, active ? styles.cardOptActive : null]}
              >
                <Text style={styles.optTitle}>{lbl}</Text>
                <Text style={styles.optPrice}>{formatSar(methods[k].total)}</Text>
              </Pressable>
            );
          })}

          <ThiqaButton
            title={`ادفع الآن (${formatSar(methods[selected].total)})`}
            icon="lock-closed"
            variant="obsidian"
            size="lg"
            loading={paying}
            onPress={handlePay}
          />
        </ThiqaCard>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  invNum: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald800 },
  name: { fontFamily: Fonts.black, fontSize: 17, color: Colors.ink },
  meta: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary },
  totalHero: {
    marginTop: 8,
    backgroundColor: Colors.obsidian,
    borderRadius: Radii.lg,
    padding: 16,
    alignItems: 'center',
  },
  totalLabel: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.gold },
  totalValue: { fontFamily: Fonts.black, fontSize: 24, color: Colors.white, marginTop: 4 },
  paidBox: {
    backgroundColor: Colors.successBg,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.emerald500,
    padding: 20,
    alignItems: 'center',
    gap: 8,
  },
  paidTitle: { fontFamily: Fonts.black, fontSize: 16, color: Colors.emerald900 },
  heading: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  cardOpt: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 14,
    borderRadius: Radii.md,
    borderWidth: 1.5,
    borderColor: Colors.border,
  },
  cardOptActive: { borderColor: Colors.emerald700, backgroundColor: Colors.emerald50 },
  optTitle: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink },
  optPrice: { fontFamily: Fonts.black, fontSize: 15, color: Colors.emerald700 },
});
