import React, { useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { authApi } from '../../src/api/endpoints';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts } from '../../src/theme/tokens';
import type { GuardType } from '../../src/types/api';
import { extractApiError } from '../../src/utils/format';

export default function ResetPasswordScreen() {
  const params = useLocalSearchParams<{ token?: string; guard?: GuardType }>();
  const router = useRouter();
  const [token, setToken] = useState(params.token || '');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [loading, setLoading] = useState(false);

  const handleReset = async () => {
    if (token.trim().length !== 64) {
      Alert.alert('رمز غير صالح', 'يجب أن يتكون رمز إعادة التعيين من 64 حرفاً.');
      return;
    }
    if (password.length < 8 || password !== confirm) {
      Alert.alert('كلمة المرور', 'يجب أن تكون كلمة المرور 8 أحرف فأكثر ومتطابقة.');
      return;
    }

    setLoading(true);
    try {
      const res = await authApi.resetPassword({
        token: token.trim(),
        guard: params.guard === 'web' ? 'web' : 'provider',
        password,
        password_confirmation: confirm,
      });
      Alert.alert('تم التحديث بنجاح', res.message, [
        { text: 'تسجيل الدخول', onPress: () => router.replace('/(auth)/login') },
      ]);
    } catch (err) {
      Alert.alert('تعذر إعادة التعيين', extractApiError(err));
    } finally {
      setLoading(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <ThiqaCard>
        <Text style={styles.title}>تعيين كلمة مرور جديدة</Text>
        <Text style={styles.sub}>
          عند الحفظ سيتم تشفير كلمة المرور بـ Argon2id وإنهاء جميع الجلسات النشطة تلقائياً لحماية حسابك.
        </Text>

        <ThiqaInput
          label="رمز التحقق من البريد (64 حرفاً)"
          required
          ltr
          value={token}
          onChangeText={setToken}
          placeholder="الصق رمز إعادة التعيين هنا"
        />
        <ThiqaInput
          label="كلمة المرور الجديدة"
          required
          secureTextEntry
          value={password}
          onChangeText={setPassword}
        />
        <ThiqaInput
          label="تأكيد كلمة المرور الجديدة"
          required
          secureTextEntry
          value={confirm}
          onChangeText={setConfirm}
        />
        <ThiqaButton
          title="تحديث كلمة المرور"
          icon="shield-checkmark"
          loading={loading}
          onPress={handleReset}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 20 },
  title: { fontFamily: Fonts.black, fontSize: 19, color: Colors.ink, marginBottom: 4 },
  sub: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.inkMuted, marginBottom: 16, lineHeight: 20 },
});
