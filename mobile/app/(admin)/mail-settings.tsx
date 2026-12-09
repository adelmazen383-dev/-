import React, { useEffect, useState } from 'react';
import {
  Alert,
  Pressable,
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
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

export default function AdminMailSettingsScreen() {
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['admin-mail-settings'],
    queryFn: adminApi.mailSettingsGet,
  });

  const [enabled, setEnabled] = useState(false);
  const [host, setHost] = useState('');
  const [port, setPort] = useState('587');
  const [encryption, setEncryption] = useState<'tls' | 'ssl' | 'none'>('tls');
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [hasPassword, setHasPassword] = useState(false);
  const [fromAddress, setFromAddress] = useState('');
  const [fromName, setFromName] = useState('');
  const [testEmail, setTestEmail] = useState('');

  useEffect(() => {
    const m = data?.mail;
    if (!m) return;
    setEnabled(Boolean(m.smtp_enabled));
    setHost(m.smtp_host || '');
    setPort(String(m.smtp_port || 587));
    const enc = m.smtp_encryption;
    setEncryption(enc === 'ssl' || enc === 'none' ? enc : 'tls');
    setUsername(m.smtp_username || '');
    setHasPassword(Boolean(m.has_password));
    setFromAddress(m.smtp_from_address || '');
    setFromName(m.smtp_from_name || '');
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () =>
      adminApi.mailSettingsSave({
        smtp_enabled: enabled,
        smtp_host: host.trim(),
        smtp_port: parseInt(port, 10) || 587,
        smtp_encryption: encryption,
        smtp_username: username.trim(),
        smtp_password: password,
        smtp_from_address: fromAddress.trim(),
        smtp_from_name: fromName.trim(),
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['admin-mail-settings'] });
      setPassword('');
      Alert.alert('تم الحفظ', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const testMut = useMutation({
    mutationFn: () => {
      if (!testEmail.trim()) throw new Error('يرجى إدخال البريد الإلكتروني للاختبار.');
      return adminApi.mailSettingsTest(testEmail.trim());
    },
    onSuccess: (res) => Alert.alert('نجح الاختبار', res.message),
    onError: (err) => Alert.alert('فشل الاختبار', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={3} />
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
      <ThiqaCard>
        <View style={styles.switchRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.title}>تفعيل خادم البريد (SMTP)</Text>
            <Text style={styles.sub}>يُستخدم لإرسال رسائل استعادة كلمة المرور وإشعارات النظام</Text>
          </View>
          <Switch
            value={enabled}
            onValueChange={setEnabled}
            trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
          />
        </View>

        <ThiqaInput label="خادم البريد (SMTP Host)" ltr placeholder="smtp.hostinger.com" value={host} onChangeText={setHost} />
        <ThiqaInput label="المنفذ (Port)" ltr keyboardType="number-pad" placeholder="587" value={port} onChangeText={setPort} />

        <Text style={styles.lbl}>التشفير (Encryption)</Text>
        <View style={styles.chipRow}>
          {(['tls', 'ssl', 'none'] as const).map((enc) => (
            <Pressable
              key={enc}
              onPress={() => setEncryption(enc)}
              style={[styles.chip, encryption === enc && styles.chipActive]}
            >
              <Text style={[styles.chipTxt, encryption === enc && styles.chipTxtActive]}>
                {enc.toUpperCase()}
              </Text>
            </Pressable>
          ))}
        </View>

        <ThiqaInput label="اسم المستخدم (SMTP Username)" ltr autoCapitalize="none" value={username} onChangeText={setUsername} />
        <ThiqaInput
          label={hasPassword ? 'كلمة المرور (محفوظة — اتركها فارغة للإبقاء)' : 'كلمة المرور (SMTP Password)'}
          ltr
          secureTextEntry
          value={password}
          onChangeText={setPassword}
        />
        <ThiqaInput label="البريد المُرسِل (From Address)" ltr keyboardType="email-address" autoCapitalize="none" value={fromAddress} onChangeText={setFromAddress} />
        <ThiqaInput label="اسم المُرسِل (From Name)" value={fromName} onChangeText={setFromName} />

        <ThiqaButton
          title="حفظ إعدادات البريد"
          icon="save-outline"
          loading={saveMut.isPending}
          onPress={() => saveMut.mutate()}
        />
      </ThiqaCard>

      <ThiqaCard>
        <Text style={styles.title}>إرسال رسالة اختبار (Test Email)</Text>
        <ThiqaInput
          label="البريد المستقبِل للاختبار"
          ltr
          keyboardType="email-address"
          autoCapitalize="none"
          placeholder="admin@thiqa.me"
          value={testEmail}
          onChangeText={setTestEmail}
        />
        <ThiqaButton
          title="إرسال رسالة اختبار الآن"
          icon="paper-plane-outline"
          variant="outline"
          loading={testMut.isPending}
          onPress={() => testMut.mutate()}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 38 },
  title: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 4 },
  sub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted },
  switchRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 14, gap: 10 },
  lbl: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.ink, marginBottom: 6 },
  chipRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
  chip: {
    flex: 1,
    paddingVertical: 9,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    alignItems: 'center',
  },
  chipActive: { backgroundColor: Colors.emerald800, borderColor: Colors.emerald800 },
  chipTxt: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.inkMuted },
  chipTxtActive: { color: Colors.white },
});
