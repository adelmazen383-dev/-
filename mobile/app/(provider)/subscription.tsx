import React from 'react';
import {
  Alert,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import * as WebBrowser from 'expo-web-browser';
import { Ionicons } from '@expo/vector-icons';
import { ALLOW_EXTERNAL_SUB_CHECKOUT } from '../../src/api/client';
import { providerApi } from '../../src/api/endpoints';
import { useAuth } from '../../src/context/AuthContext';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  statusTone,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import { extractApiError, formatDateTime, formatSar, formatShortDate } from '../../src/utils/format';

export default function ProviderSubscriptionScreen() {
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-subscription'],
    queryFn: providerApi.subscription,
  });

  const syncAll = async () => {
    await refetch();
    await refreshUser();
    queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
  };

  const checkOrderMutation = useMutation({
    mutationFn: (orderId: number) => providerApi.subscriptionOrderCheckStatus(orderId),
    onSuccess: async (res) => {
      await syncAll();
      Alert.alert(res.paid ? 'تم تفعيل الاشتراك!' : 'حالة الطلب', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const checkoutMutation = useMutation({
    mutationFn: ({ months, method }: { months: number; method: 'telr' | 'tamara' }) =>
      providerApi.subscriptionCheckout(months, method),
    onSuccess: async (res) => {
      await WebBrowser.openBrowserAsync(res.checkout_url);
      await syncAll();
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

  if (error || !data) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ErrorState message={extractApiError(error)} onRetry={refetch} />
      </ScrollView>
    );
  }

  const { provider, plans, features, orders, subscriptions, telr_ready, tamara_ready } = data;

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={syncAll} tintColor={Colors.emerald700} />
      }
    >
      {/* Current Subscription Status Hero */}
      <LinearGradient colors={[Colors.emerald900, Colors.emerald950]} style={styles.hero}>
        <View style={{ flexDirection: 'row', gap: 8, flexWrap: 'wrap', marginBottom: 8 }}>
          <StatusBadge
            label={`الحساب: ${provider.approval_status_label}`}
            tone={provider.is_account_approved ? 'success' : 'warning'}
          />
          <StatusBadge
            label={`الاشتراك: ${provider.subscription_status_label}`}
            tone={provider.has_active_subscription ? 'success' : 'warning'}
          />
        </View>

        <Text style={styles.heroTitle}>
          {provider.is_first_month_free_trial
            ? `الشهر الأول المجاني نشط حتى ${formatShortDate(provider.subscription_ends_at)}`
            : provider.has_active_subscription
            ? `اشتراكك نشط حتى ${formatShortDate(provider.subscription_ends_at)}`
            : !provider.is_account_approved && provider.free_trial_eligible
            ? 'الشهر الأول مجاني فور اعتماد الإدارة'
            : 'الاشتراك الشهري غير نشط حالياً'}
        </Text>
        <Text style={styles.heroSub}>
          {provider.is_first_month_free_trial
            ? `متبقي ${provider.subscription_days_remaining} يوماً في الشهر الأول المجاني، وبعده يتم التجديد بالاشتراك الشهري.`
            : provider.has_active_subscription
            ? `متبقي ${provider.subscription_days_remaining} يوماً على انتهاء الباقة الحالية.`
            : !provider.is_account_approved && provider.free_trial_eligible
            ? 'بمجرد مراجعة واعتماد وثائقك من الإدارة سيُفعّل لك الشهر الأول مجاناً تلقائياً.'
            : 'يلزم اشتراك نشط لإصدار الفواتير الإلكترونية وتوثيق العقود.'}
        </Text>

        <ThiqaButton
          title="تحديث حالة الاشتراك الآن"
          icon="sync-outline"
          variant="obsidian"
          size="sm"
          onPress={syncAll}
          style={{ marginTop: 14 }}
        />
      </LinearGradient>

      {/* Store-Policy-Compliant Companion Notice (Default in App Store & Google Play builds) */}
      {!ALLOW_EXTERNAL_SUB_CHECKOUT && (
        <ThiqaCard style={{ backgroundColor: Colors.emerald50, borderColor: Colors.emerald200, gap: 8 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <Ionicons name="shield-checkmark" size={20} color={Colors.emerald800} />
            <Text style={styles.infoTitle}>حالة اشتراك منشأتك</Text>
          </View>
          <Text style={styles.infoBody}>
            يعرض هذا القسم حالة اشتراك منشأتك المعتمد وسجل اشتراكاتك ومزايا الحساب. يتم تحديث الصلاحية تلقائياً داخل التطبيق فور أي تحديث على حساب المنشأة.
          </Text>
          <View style={{ gap: 6, marginTop: 4 }}>
            {features.map((f, i) => (
              <View key={i} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                <Ionicons name="checkmark-circle" size={16} color={Colors.emerald600} />
                <Text style={styles.featureLine}>{f}</Text>
              </View>
            ))}
          </View>
        </ThiqaCard>
      )}

      {/* Plans & Checkout (Rendered ONLY when ALLOW_EXTERNAL_SUB_CHECKOUT=true; hidden in Store builds) */}
      {ALLOW_EXTERNAL_SUB_CHECKOUT && (
        <>
          <Text style={styles.sectionTitle}>مزايا وباقات بوابة مقدمي الخدمات</Text>
          {plans.map((plan) => (
            <ThiqaCard key={plan.months} style={{ gap: 10 }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text style={styles.planLabel}>{plan.label}</Text>
                <StatusBadge
                  label={plan.months === 1 ? 'شهر واحد' : `${plan.months} أشهر`}
                  tone="success"
                />
              </View>
              <Text style={styles.planPrice}>{formatSar(plan.price)}</Text>
              <View style={{ gap: 6 }}>
                {features.map((f, i) => (
                  <View key={i} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Ionicons name="checkmark-circle" size={16} color={Colors.emerald600} />
                    <Text style={styles.featureLine}>{f}</Text>
                  </View>
                ))}
              </View>

              <View style={{ gap: 8, marginTop: 6 }}>
                {telr_ready && (
                  <ThiqaButton
                    title={`اشترك الآن — ${formatSar(plan.price)}`}
                    loading={checkoutMutation.isPending}
                    onPress={() => checkoutMutation.mutate({ months: plan.months, method: 'telr' })}
                  />
                )}
                {tamara_ready && plan.price >= 100 && (
                  <ThiqaButton
                    title={`تقسيط عبر تمارا (4 × ${formatSar(plan.price / 4)})`}
                    variant="amber"
                    size="sm"
                    loading={checkoutMutation.isPending}
                    onPress={() => checkoutMutation.mutate({ months: plan.months, method: 'tamara' })}
                  />
                )}
              </View>
            </ThiqaCard>
          ))}
        </>
      )}

      {/* Payment Orders Log */}
      {orders.length > 0 && (
        <ThiqaCard>
          <Text style={styles.sectionTitle}>سجل طلبات ومدفوعات الاشتراك</Text>
          {orders.map((ord) => (
            <View key={ord.id} style={styles.orderRow}>
              <View style={{ flex: 1 }}>
                <Text style={styles.orderNum}>{ord.order_number} · {ord.plan_name}</Text>
                <Text style={styles.orderMeta}>
                  {formatSar(ord.amount)} · {ord.payment_method_label} · {formatDateTime(ord.paid_at || ord.created_at)}
                </Text>
              </View>
              <View style={{ alignItems: 'flex-end', gap: 6 }}>
                <StatusBadge label={ord.status_label} tone={statusTone(ord.status)} />
                {ord.is_pending_payment && (
                  <ThiqaButton
                    title="تحقق"
                    size="sm"
                    variant="outline"
                    loading={checkOrderMutation.isPending}
                    onPress={() => checkOrderMutation.mutate(ord.id)}
                  />
                )}
              </View>
            </View>
          ))}
        </ThiqaCard>
      )}

      {/* Activated Subscriptions History */}
      {subscriptions.length > 0 && (
        <ThiqaCard>
          <Text style={styles.sectionTitle}>سجل اشتراكاتي المفعّلة</Text>
          {subscriptions.map((sub) => (
            <View key={sub.id} style={styles.orderRow}>
              <View style={{ flex: 1 }}>
                <Text style={styles.orderNum}>{sub.plan_name}</Text>
                <Text style={styles.orderMeta}>
                  من {formatShortDate(sub.starts_at)} إلى {formatShortDate(sub.ends_at)} · {formatSar(sub.amount)}
                </Text>
              </View>
              <StatusBadge label={sub.status === 'active' ? 'نشط' : 'منتهي'} tone={statusTone(sub.status)} />
            </View>
          ))}
        </ThiqaCard>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  hero: { borderRadius: Radii.xl, padding: 18, ...Shadows.elevated },
  heroTitle: { fontFamily: Fonts.black, fontSize: 17, color: Colors.white },
  heroSub: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.emerald100, marginTop: 4 },
  infoTitle: { fontFamily: Fonts.black, fontSize: 14, color: Colors.emerald900 },
  infoBody: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.emerald900, lineHeight: 20 },
  sectionTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  planLabel: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  planPrice: { fontFamily: Fonts.black, fontSize: 26, color: Colors.emerald700 },
  featureLine: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary, flex: 1 },
  orderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
    gap: 8,
  },
  orderNum: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.ink },
  orderMeta: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted, marginTop: 2 },
});
