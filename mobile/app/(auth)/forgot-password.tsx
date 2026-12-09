import React, { useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { authApi } from '../../src/api/endpoints';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

export default function ForgotPasswordScreen() {
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [loading, setLoading] = useState(false);
  const [sentMessage, setSentMessage] = useState<string | null>(null);

  const handleSubmit = async () => {
    if (!email.trim()) {
      Alert.alert('تنبيه', 'يرجى إدخال البريد الإلكتروني المسجل.');
      return;
    }
    setLoading(true);
    try {
      const res = await authApi.forgotPassword(email.trim().toLowerCase(), 'auto');
      setSentMessage(res.message);
    } catch (err) {
      Alert.alert('تنبيه', extractApiError(err));
    } finally {
      setLoading(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <ThiqaCard>
        <View style={styles.iconCircle}>
          <Ionicons name="key-outline" size={28} color={Colors.emerald700} />
        </View>
        <Text style={styles.title}>استعادة كلمة المرور</Text>
        <Text style={styles.sub}>
          أدخل بريدك الإلكتروني وسنرسل لك رابطاً آمناً صالحاً لمدة 15 دقيقة لإعادة تعيين كلمة المرور.
        </Text>

        {sentMessage ? (
          <View style={styles.successBox}>
            <Ionicons name="checkmark-circle" size={20} color={Colors.emerald700} />
            <Text style={styles.successText}>{sentMessage}</Text>
          </View>
        ) : null}

        <ThiqaInput
          label="البريد الإلكتروني"
          required
          ltr
          keyboardType="email-address"
          autoCapitalize="none"
          placeholder="example@domain.com"
          value={email}
          onChangeText={setEmail}
        />

        <ThiqaButton
          title="إرسال رابط إعادة التعيين"
          icon="send-outline"
          loading={loading}
          onPress={handleSubmit}
        />

        <ThiqaButton
          title="لدي رمز إعادة تعيين بالفعل"
          variant="ghost"
          onPress={() => router.push('/(auth)/reset-password')}
          style={{ marginTop: 10 }}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 20 },
  iconCircle: {
    width: 56,
    height: 56,
    borderRadius: 16,
    backgroundColor: Colors.emerald50,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'center',
    marginBottom: 12,
  },
  title: { fontFamily: Fonts.black, fontSize: 19, color: Colors.ink, textAlign: 'center' },
  sub: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 6,
    marginBottom: 18,
    lineHeight: 20,
  },
  successBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    padding: 12,
    borderRadius: Radii.md,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
    marginBottom: 14,
  },
  successText: { flex: 1, fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.emerald900 },
});
