import React, { useState } from 'react';
import {
  Alert,
  Image,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import * as Device from 'expo-device';
import { Ionicons } from '@expo/vector-icons';
import { authApi } from '../../src/api/endpoints';
import { useAuth } from '../../src/context/AuthContext';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

export default function LoginScreen() {
  const router = useRouter();
  const { signInWithResponse } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const handleLogin = async () => {
    setErrorMsg(null);
    const trimmedEmail = email.trim().toLowerCase();
    if (!trimmedEmail || !password) {
      setErrorMsg('يرجى إدخال البريد الإلكتروني وكلمة المرور.');
      return;
    }

    setLoading(true);
    try {
      const res = await authApi.login({
        email: trimmedEmail,
        password,
        device_name: Device.modelName || Device.deviceName || 'Thiqa Mobile',
        platform: Platform.OS === 'ios' ? 'ios' : 'android',
      });
      await signInWithResponse(res);
      if (res.guard === 'provider') {
        router.replace('/(provider)');
      } else {
        router.replace('/(admin)');
      }
    } catch (err) {
      const msg = extractApiError(err, 'بيانات تسجيل الدخول غير صحيحة.');
      setErrorMsg(msg);
      Alert.alert('تعذر تسجيل الدخول', msg);
    } finally {
      setLoading(false);
    }
  };

  return (
    <KeyboardAvoidingView
      style={{ flex: 1, backgroundColor: Colors.canvas }}
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
    >
      <ScrollView
        contentContainerStyle={styles.container}
        keyboardShouldPersistTaps="handled"
      >
        <View style={styles.brandBox}>
          <View style={styles.logoWrap}>
            <Image
              source={require('../../assets/thiqa-logo.png')}
              style={styles.logo}
            />
          </View>
          <Text style={styles.heading}>مرحباً بك في منصة ثقة</Text>
          <Text style={styles.subheading}>
            بوابة موحدة لمقدمي الخدمات والإدارة عبر البريد الإلكتروني
          </Text>
        </View>

        <ThiqaCard>
          {errorMsg ? (
            <View style={styles.errorBox}>
              <Ionicons name="alert-circle" size={18} color={Colors.danger} />
              <Text style={styles.errorText}>{errorMsg}</Text>
            </View>
          ) : null}

          <ThiqaInput
            label="البريد الإلكتروني"
            required
            ltr
            keyboardType="email-address"
            autoCapitalize="none"
            autoCorrect={false}
            placeholder="example@domain.com"
            rightIcon="mail-outline"
            value={email}
            onChangeText={setEmail}
          />

          <View>
            <ThiqaInput
              label="كلمة المرور"
              required
              secureTextEntry={!showPassword}
              placeholder="••••••••"
              rightIcon="lock-closed-outline"
              value={password}
              onChangeText={setPassword}
            />
            <Pressable
              onPress={() => setShowPassword((v) => !v)}
              style={styles.eyeToggle}
            >
              <Text style={styles.eyeText}>{showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'}</Text>
            </Pressable>
          </View>

          <Pressable
            onPress={() => router.push('/(auth)/forgot-password')}
            style={{ alignSelf: 'flex-end', marginBottom: 18 }}
          >
            <Text style={styles.forgotText}>نسيت كلمة المرور؟</Text>
          </Pressable>

          <ThiqaButton
            title="دخول إلى النظام"
            icon="log-in-outline"
            size="lg"
            loading={loading}
            onPress={handleLogin}
          />
        </ThiqaCard>

        <View style={styles.footer}>
          <Text style={styles.footerPrompt}>ليس لديك حساب مقدم خدمة بعد؟</Text>
          <ThiqaButton
            title="إنشاء حساب مقدم خدمة جديد"
            variant="outline"
            icon="person-add-outline"
            onPress={() => router.push('/(auth)/register')}
            style={{ width: '100%' }}
          />
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  container: {
    padding: 20,
    paddingBottom: 36,
  },
  brandBox: {
    alignItems: 'center',
    marginBottom: 20,
    marginTop: 8,
  },
  logoWrap: {
    width: 76,
    height: 76,
    borderRadius: 20,
    backgroundColor: Colors.white,
    borderWidth: 1.5,
    borderColor: Colors.emerald200,
    padding: 8,
    marginBottom: 10,
  },
  logo: {
    width: '100%',
    height: '100%',
    resizeMode: 'contain',
  },
  heading: {
    fontFamily: Fonts.black,
    fontSize: 21,
    color: Colors.ink,
  },
  subheading: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 4,
  },
  errorBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: Colors.dangerBg,
    borderWidth: 1,
    borderColor: Colors.dangerBorder,
    borderRadius: Radii.md,
    padding: 12,
    marginBottom: 14,
  },
  errorText: {
    flex: 1,
    fontFamily: Fonts.bold,
    fontSize: 12.5,
    color: Colors.dangerText,
  },
  eyeToggle: {
    alignSelf: 'flex-start',
    marginTop: -6,
    marginBottom: 8,
  },
  eyeText: {
    fontFamily: Fonts.bold,
    fontSize: 12,
    color: Colors.emerald700,
  },
  forgotText: {
    fontFamily: Fonts.bold,
    fontSize: 13,
    color: Colors.emerald700,
  },
  footer: {
    marginTop: 22,
    alignItems: 'center',
    gap: 10,
  },
  footerPrompt: {
    fontFamily: Fonts.semiBold,
    fontSize: 13,
    color: Colors.inkMuted,
  },
});
