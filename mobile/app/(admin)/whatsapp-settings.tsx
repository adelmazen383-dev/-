import React, { useEffect, useState } from 'react';
import {
  Alert,
  Image,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { adminApi } from '../../src/api/endpoints';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  EmptyState,
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
} from '../../src/components/UI';
import { Colors, Fonts, Radii, Shadows } from '../../src/theme/tokens';
import {
  extractApiError,
  formatDateTime,
  isValidSaudiPhone,
  normalizeSaudiPhone,
} from '../../src/utils/format';

export default function AdminWhatsappSettingsScreen() {
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-whatsapp-settings'],
    queryFn: adminApi.whatsappSettingsGet,
  });

  const bridgeQuery = useQuery({
    queryKey: ['admin-whatsapp-bridge-status'],
    queryFn: adminApi.whatsappBridgeStatus,
    refetchInterval: (q) => {
      const st = q.state.data;
      return st?.online && st?.state === 'connected' ? 15000 : 3500;
    },
  });

  const [messageTemplate, setMessageTemplate] = useState('');
  const [alertEmail, setAlertEmail] = useState('');
  const [overdueHours, setOverdueHours] = useState('48');
  const [bridgeUrl, setBridgeUrl] = useState('http://127.0.0.1:3001');
  const [bridgeSecret, setBridgeSecret] = useState('');
  const [showAdvanced, setShowAdvanced] = useState(false);
  const [testPhone, setTestPhone] = useState('');

  useEffect(() => {
    const wa = data?.whatsapp;
    if (!wa) return;
    setMessageTemplate(wa.message_template || '');
    setAlertEmail(wa.alert_email || '');
    setOverdueHours(String(wa.overdue_held_hours || 48));
    setBridgeUrl(wa.local_bridge_url || 'http://127.0.0.1:3001');
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () =>
      adminApi.whatsappSettingsSave({
        message_template: messageTemplate.trim(),
        local_bridge_url: bridgeUrl.trim() || 'http://127.0.0.1:3001',
        local_bridge_secret: bridgeSecret.trim() || undefined,
        alert_email: alertEmail.trim(),
        overdue_held_hours: Math.max(1, Math.min(720, parseInt(overdueHours || '48', 10) || 48)),
      }),
    onSuccess: (res) => {
      setBridgeSecret('');
      queryClient.invalidateQueries({ queryKey: ['admin-whatsapp-settings'] });
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      Alert.alert('تم الحفظ', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const testMut = useMutation({
    mutationFn: () => {
      if (!isValidSaudiPhone(testPhone)) {
        throw new Error('يرجى إدخال رقم جوال سعودي صحيح (يبدأ بـ 05 ويتكون من 10 أرقام).');
      }
      return adminApi.whatsappSettingsTest(normalizeSaudiPhone(testPhone));
    },
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-whatsapp-settings'] });
      Alert.alert('تم الإرسال بنجاح', res.message);
    },
    onError: (err) => Alert.alert('فشل الاختبار', extractApiError(err)),
  });

  const connectMut = useMutation({
    mutationFn: adminApi.whatsappBridgeConnect,
    onSuccess: () => {
      void bridgeQuery.refetch();
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
    },
    onError: (err) => Alert.alert('تعذر الاتصال', extractApiError(err)),
  });

  const logoutMut = useMutation({
    mutationFn: adminApi.whatsappBridgeLogout,
    onSuccess: () => {
      void bridgeQuery.refetch();
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
      Alert.alert('تم الفصل', 'تم فصل رقم واتساب الإدارة بنجاح. يمكنك مسح رمز QR جديد لربط رقم آخر.');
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

  const bridge = bridgeQuery.data;
  const isConnected = Boolean(bridge?.online && bridge?.state === 'connected');
  const isQrReady = Boolean(bridge?.online && bridge?.state === 'qr_ready' && bridge?.qr_data_url);
  const isConnecting = Boolean(bridge?.online && bridge?.state === 'connecting');

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl
          refreshing={isRefetching || bridgeQuery.isRefetching}
          onRefresh={() => {
            void refetch();
            void bridgeQuery.refetch();
          }}
          tintColor={Colors.emerald700}
        />
      }
    >
      {/* 1. Live Built-in Self-Hosted WhatsApp QR Panel */}
      <ThiqaCard
        style={{
          ...styles.bridgeCard,
          ...(isConnected ? styles.bridgeConnected : styles.bridgeAttention),
        }}
      >
        <View style={styles.rowBetween}>
          <Text style={styles.title}>ربط واتساب الإدارة بالمسح الضوئي (QR)</Text>
          <StatusBadge
            label={
              isConnected
                ? 'متصل وجاهز ✓'
                : isQrReady
                ? 'بانتظار مسح QR'
                : isConnecting
                ? 'جارٍ الاتصال...'
                : 'غير متصل'
            }
            tone={isConnected ? 'success' : isQrReady ? 'warning' : 'danger'}
          />
        </View>
        <Text style={styles.sub}>
          امسح رمز QR مرة واحدة من جوال الإدارة (WhatsApp → الأجهزة المرتبطة)، وبعدها يُرسل النظام رمز التحقق من 6 أرقام تلقائياً لكل عميل فور إصدار أي فاتورة.
        </Text>

        {isConnected ? (
          <View style={styles.connectedBox}>
            <Ionicons name="checkmark-circle" size={28} color={Colors.emerald700} />
            <View style={{ flex: 1 }}>
              <Text style={styles.connectedTitle}>الإرسال التلقائي يعمل الآن</Text>
              <Text style={styles.connectedPhone}>
                {bridge?.connected_phone ? `+${bridge.connected_phone}` : 'رقم الإدارة المرتبط'}
                {bridge?.connected_name ? ` (${bridge.connected_name})` : ''}
              </Text>
            </View>
          </View>
        ) : isQrReady && bridge?.qr_data_url ? (
          <View style={styles.qrBox}>
            <Image
              source={{ uri: bridge.qr_data_url }}
              style={styles.qrImage}
              resizeMode="contain"
            />
            <Text style={styles.qrHint}>
              افتح واتساب على جوال الإدارة ← الأجهزة المرتبطة ← ربط جهاز وامسح الرمز الظاهر أعلاه.
            </Text>
          </View>
        ) : (
          <View style={styles.offlineBox}>
            <Ionicons name="alert-circle" size={22} color={Colors.danger} />
            <Text style={styles.offlineTxt}>
              {bridge?.last_error || 'بوابة الواتساب غير متصلة حالياً. اضغط تحديث أو توليد QR جديد.'}
            </Text>
          </View>
        )}

        <View style={styles.btnRow}>
          <ThiqaButton
            title="تحديث الحالة"
            icon="refresh-outline"
            variant="ghost"
            size="sm"
            loading={bridgeQuery.isFetching}
            onPress={() => {
              void bridgeQuery.refetch();
            }}
            style={{ flex: 1 }}
          />
          {isConnected ? (
            <ThiqaButton
              title="فصل الرقم"
              icon="log-out-outline"
              variant="danger"
              size="sm"
              loading={logoutMut.isPending}
              onPress={() =>
                Alert.alert('فصل رقم واتساب الإدارة', 'هل تريد فصل الرقم الحالي لربط رقم آخر؟', [
                  { text: 'إلغاء', style: 'cancel' },
                  { text: 'فصل الرقم', style: 'destructive', onPress: () => logoutMut.mutate() },
                ])
              }
              style={{ flex: 1 }}
            />
          ) : (
            <ThiqaButton
              title="توليد رمز QR جديد"
              icon="qr-code-outline"
              variant="emerald"
              size="sm"
              loading={connectMut.isPending}
              onPress={() => connectMut.mutate()}
              style={{ flex: 1 }}
            />
          )}
        </View>
      </ThiqaCard>

      {/* 2. Saudi-only Test Message Card */}
      <ThiqaCard style={{ gap: 8 }}>
        <Text style={styles.title}>اختبار إرسال رسالة واتساب الآن</Text>
        <Text style={styles.sub}>أدخل رقم جوال سعودي (05xxxxxxxx) للتأكد من وصول الرسالة فوراً.</Text>
        <ThiqaInput
          label="رقم الجوال السعودي للاختبار"
          ltr
          keyboardType="phone-pad"
          placeholder="05xxxxxxxx"
          value={testPhone}
          onChangeText={setTestPhone}
        />
        <ThiqaButton
          title="إرسال رسالة اختبار الآن"
          icon="paper-plane-outline"
          variant="outline"
          loading={testMut.isPending}
          onPress={() => testMut.mutate()}
        />
      </ThiqaCard>

      {/* 3. Message Template, Alert Email & Overdue Held Threshold */}
      <ThiqaCard style={{ gap: 10 }}>
        <View style={styles.rowBetween}>
          <Text style={styles.title}>نص رسالة التحقق وإعدادات التنبيه</Text>
          <Pressable onPress={() => setMessageTemplate(data.default_template)}>
            <Text style={styles.resetLink}>استعادة الافتراضي</Text>
          </Pressable>
        </View>

        <View style={styles.saudiPill}>
          <Ionicons name="shield-checkmark-outline" size={16} color={Colors.emerald800} />
          <Text style={styles.saudiPillTxt}>
            النظام مضبوط حصرياً لأرقام الجوال السعودية (+966 / 05xxxxxxxx)
          </Text>
        </View>

        <ThiqaInput
          label="نص رسالة رمز التحقق للعميل"
          multiline
          numberOfLines={6}
          hint="المتغيرات: {customer_name} · {provider_name} · {invoice_number} · {code} · {amount}"
          value={messageTemplate}
          onChangeText={setMessageTemplate}
        />

        <ThiqaInput
          label="بريد تنبيهات الإدارة الفورية (اختياري)"
          ltr
          keyboardType="email-address"
          autoCapitalize="none"
          placeholder="admin@thiqa.me"
          hint="يُرسل إليه تنبيه فوري عند انقطاع البوابة أو فشل إرسال رمز بعد استنفاد المحاولات التلقائية"
          value={alertEmail}
          onChangeText={setAlertEmail}
        />

        <ThiqaInput
          label="مهلة تنبيه المبالغ المعلقة المتأخرة (بالساعات)"
          ltr
          keyboardType="number-pad"
          placeholder="48"
          hint="تظهر الفواتير المدفوعة المعلقة لأكثر من هذه المدة في قسم المبالغ المعلقة المتأخرة"
          value={overdueHours}
          onChangeText={setOverdueHours}
        />

        <Pressable
          onPress={() => setShowAdvanced((v) => !v)}
          style={styles.advancedToggle}
        >
          <Text style={styles.advancedToggleTxt}>
            إعدادات الربط المتقدمة للبوابة (تعمل تلقائياً بالقيم الافتراضية)
          </Text>
          <Ionicons
            name={showAdvanced ? 'chevron-up' : 'chevron-down'}
            size={16}
            color={Colors.inkMuted}
          />
        </Pressable>

        {showAdvanced && (
          <View style={{ gap: 8 }}>
            <ThiqaInput
              label="عنوان البوابة المحلي (Gateway URL)"
              ltr
              autoCapitalize="none"
              placeholder="http://127.0.0.1:3001"
              value={bridgeUrl}
              onChangeText={setBridgeUrl}
            />
            <ThiqaInput
              label="المفتاح السري (اختياري — يُقرأ تلقائياً)"
              ltr
              secureTextEntry
              placeholder={data.whatsapp.has_local_bridge_secret ? 'محفوظ تلقائياً (اتركه فارغاً)' : 'يُقرأ تلقائياً'}
              value={bridgeSecret}
              onChangeText={setBridgeSecret}
            />
          </View>
        )}

        <ThiqaButton
          title="حفظ الإعدادات"
          icon="save-outline"
          loading={saveMut.isPending}
          onPress={() => saveMut.mutate()}
        />
      </ThiqaCard>

      {/* 4. Automated Delivery Log */}
      <ThiqaCard style={{ gap: 10 }}>
        <Text style={styles.title}>سجل إرسال رسائل الواتساب التلقائية ({data.logs.length})</Text>
        <Text style={styles.sub}>
          سجل متابعة الإرسال التلقائي وإعادة المحاولة (لا يتم حفظ أو عرض الرمز السري أبداً).
        </Text>
        {data.logs.length === 0 ? (
          <EmptyState
            icon="chatbubble-ellipses-outline"
            title="لا توجد رسائل مسجلة بعد"
            subtitle="ستظهر هنا كل رسالة تحقق تُرسل تلقائياً فور إصدار الفواتير."
          />
        ) : (
          data.logs.map((log) => (
            <View key={log.id} style={styles.logItem}>
              <View style={styles.rowBetween}>
                <Text style={styles.logInvoice}>
                  {log.invoice_number || 'رسالة اختبار إدارية'}
                </Text>
                <StatusBadge
                  label={log.status_label}
                  tone={log.status === 'sent' ? 'success' : 'danger'}
                />
              </View>
              <Text style={styles.logMeta}>
                {log.recipient_phone} · {log.triggered_by_label}
                {log.provider_name ? ` · ${log.provider_name}` : ''}
              </Text>
              {log.error_message ? (
                <Text style={styles.logErr}>{log.error_message}</Text>
              ) : null}
              <Text style={styles.logDate}>{formatDateTime(log.created_at)}</Text>
            </View>
          ))
        )}
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 38 },
  bridgeCard: { gap: 10, borderWidth: 1.5 },
  bridgeConnected: { borderColor: Colors.emerald400, backgroundColor: Colors.white },
  bridgeAttention: { borderColor: Colors.warningBorder, backgroundColor: Colors.white },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink, flexShrink: 1 },
  sub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, lineHeight: 18 },
  connectedBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.successBg,
    borderWidth: 1,
    borderColor: Colors.emerald200,
    borderRadius: Radii.md,
    padding: 12,
  },
  connectedTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.emerald900 },
  connectedPhone: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.emerald800, marginTop: 2 },
  qrBox: {
    alignItems: 'center',
    backgroundColor: Colors.white,
    borderWidth: 1.5,
    borderColor: Colors.emerald600,
    borderRadius: Radii.lg,
    padding: 16,
    gap: 10,
  },
  qrImage: { width: 220, height: 220 },
  qrHint: { fontFamily: Fonts.semiBold, fontSize: 12, color: Colors.inkSecondary, textAlign: 'center', lineHeight: 19 },
  offlineBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: Colors.dangerBg,
    borderWidth: 1,
    borderColor: Colors.dangerBorder,
    borderRadius: Radii.md,
    padding: 12,
  },
  offlineTxt: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.danger, flex: 1, lineHeight: 18 },
  btnRow: { flexDirection: 'row', gap: 8 },
  resetLink: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.emerald700 },
  saudiPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
    borderRadius: Radii.md,
    paddingHorizontal: 10,
    paddingVertical: 8,
  },
  saudiPillTxt: { fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.emerald900, flex: 1 },
  advancedToggle: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 8,
    paddingHorizontal: 10,
    borderRadius: Radii.md,
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  advancedToggleTxt: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkSecondary, flex: 1 },
  logItem: {
    backgroundColor: Colors.canvasSoft,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 11,
    gap: 3,
    ...Shadows.card,
  },
  logInvoice: { fontFamily: Fonts.black, fontSize: 12.5, color: Colors.emerald800 },
  logMeta: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkSecondary },
  logErr: { fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.danger, marginTop: 2 },
  logDate: { fontFamily: Fonts.medium, fontSize: 10.5, color: Colors.inkLight },
});
