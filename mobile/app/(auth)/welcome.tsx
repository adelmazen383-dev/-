import React from 'react';
import { Image, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { ThiqaButton } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';

const HIGHLIGHTS = [
  {
    icon: 'receipt-outline' as const,
    title: 'فواتير إلكترونية فاخرة',
    desc: 'إصدار فواتير احترافية لخدمات الأجنحة الفندقية، التنسيق، التصوير والخدمات الحرة.',
  },
  {
    icon: 'card-outline' as const,
    title: 'تحصيل فوري وآمن',
    desc: 'دعم Apple Pay ومدى وفيزا وماستركارد والتقسيط عبر تابي وتمارا بربط مباشر مع محفظتك.',
  },
  {
    icon: 'shield-checkmark-outline' as const,
    title: 'عقود إلكترونية موثّقة',
    desc: 'توقيع رقمي ثنائي للطرفين مع ملف PDF موثّق ورمز تحقق QR فوري.',
  },
];

export default function WelcomeScreen() {
  const router = useRouter();

  return (
    <LinearGradient
      colors={[Colors.emerald900, Colors.emerald950]}
      style={styles.bg}
    >
      <SafeAreaView style={{ flex: 1 }}>
        <ScrollView
          contentContainerStyle={styles.container}
          showsVerticalScrollIndicator={false}
        >
          {/* Hero Logo & Brand */}
          <View style={styles.hero}>
            <View style={styles.logoFrame}>
              <Image
                source={require('../../assets/thiqa-logo.png')}
                style={styles.logo}
              />
            </View>
            <Text style={styles.brandTitle}>منصة ثقة</Text>
            <Text style={styles.brandSub}>
              توثيق العقود وإدارة الفواتير وبوابة مقدمي الخدمات في المملكة العربية السعودية
            </Text>
          </View>

          {/* Feature Cards */}
          <View style={styles.featuresWrap}>
            {HIGHLIGHTS.map((item) => (
              <View key={item.title} style={styles.featureRow}>
                <View style={styles.featureIcon}>
                  <Ionicons name={item.icon} size={22} color={Colors.goldChampagne} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={styles.featureTitle}>{item.title}</Text>
                  <Text style={styles.featureDesc}>{item.desc}</Text>
                </View>
              </View>
            ))}
          </View>

          {/* Primary Actions */}
          <View style={styles.actions}>
            <ThiqaButton
              title="تسجيل الدخول"
              icon="log-in-outline"
              size="lg"
              variant="obsidian"
              onPress={() => router.push('/(auth)/login')}
            />
            <ThiqaButton
              title="إنشاء حساب مقدم خدمة جديد"
              icon="person-add-outline"
              size="lg"
              variant="outline"
              onPress={() => router.push('/(auth)/register')}
            />
            <Pressable
              style={styles.verifyBtn}
              onPress={() => router.push('/public/verify')}
            >
              <Ionicons name="qr-code-outline" size={18} color={Colors.emerald200} />
              <Text style={styles.verifyText}>التحقق الفوري من صحة عقد (أو مسح QR)</Text>
            </Pressable>
          </View>

          {/* Legal Links */}
          <View style={styles.legalRow}>
            <Pressable onPress={() => router.push('/public/legal/terms')}>
              <Text style={styles.legalLink}>الشروط والأحكام</Text>
            </Pressable>
            <Text style={styles.legalSep}>•</Text>
            <Pressable onPress={() => router.push('/public/legal/privacy')}>
              <Text style={styles.legalLink}>الخصوصية</Text>
            </Pressable>
            <Text style={styles.legalSep}>•</Text>
            <Pressable onPress={() => router.push('/public/legal/refund-policy')}>
              <Text style={styles.legalLink}>الاسترجاع</Text>
            </Pressable>
          </View>
        </ScrollView>
      </SafeAreaView>
    </LinearGradient>
  );
}

const styles = StyleSheet.create({
  bg: { flex: 1 },
  container: {
    flexGrow: 1,
    paddingHorizontal: 22,
    paddingTop: 28,
    paddingBottom: 24,
    justifyContent: 'space-between',
  },
  hero: {
    alignItems: 'center',
    marginBottom: 24,
  },
  logoFrame: {
    width: 92,
    height: 92,
    borderRadius: 24,
    backgroundColor: Colors.white,
    padding: 8,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 2,
    borderColor: Colors.gold,
    marginBottom: 14,
  },
  logo: {
    width: '100%',
    height: '100%',
    resizeMode: 'contain',
  },
  brandTitle: {
    fontFamily: Fonts.black,
    fontSize: 28,
    color: Colors.white,
  },
  brandSub: {
    fontFamily: Fonts.medium,
    fontSize: 13.5,
    color: Colors.emerald200,
    textAlign: 'center',
    marginTop: 6,
    lineHeight: 22,
  },
  featuresWrap: {
    gap: 12,
    marginBottom: 26,
  },
  featureRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: 'rgba(255,255,255,0.07)',
    borderWidth: 1,
    borderColor: 'rgba(167,243,208,0.18)',
    borderRadius: Radii.lg,
    padding: 14,
  },
  featureIcon: {
    width: 44,
    height: 44,
    borderRadius: 12,
    backgroundColor: Colors.obsidian,
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.45)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  featureTitle: {
    fontFamily: Fonts.extraBold,
    fontSize: 14,
    color: Colors.white,
  },
  featureDesc: {
    fontFamily: Fonts.regular,
    fontSize: 12,
    color: Colors.emerald100,
    marginTop: 2,
    lineHeight: 19,
  },
  actions: {
    gap: 12,
  },
  verifyBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 12,
    borderRadius: Radii.md,
    backgroundColor: 'rgba(255,255,255,0.08)',
    borderWidth: 1,
    borderColor: 'rgba(52,211,153,0.3)',
  },
  verifyText: {
    fontFamily: Fonts.bold,
    fontSize: 13,
    color: Colors.emerald200,
  },
  legalRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
    marginTop: 24,
  },
  legalLink: {
    fontFamily: Fonts.semiBold,
    fontSize: 12,
    color: Colors.emerald200,
    textDecorationLine: 'underline',
  },
  legalSep: {
    color: Colors.emerald400,
  },
});
