import React, { useEffect, useState } from 'react';
import {
  Alert,
  Linking,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { Ionicons } from '@expo/vector-icons';
import { API_BASE_URL } from '../../src/api/client';
import { adminApi, authApi } from '../../src/api/endpoints';
import { useAuth } from '../../src/context/AuthContext';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import type { StaffAccount } from '../../src/types/api';
import { extractApiError } from '../../src/utils/format';

interface NavMenuItem {
  title: string;
  subtitle: string;
  icon: keyof typeof Ionicons.glyphMap;
  route:
    | '/(admin)/clients'
    | '/(admin)/provider-invoices'
    | '/(admin)/wallets'
    | '/(admin)/users'
    | '/(admin)/subscription-settings'
    | '/(admin)/mail-settings'
    | '/(admin)/whatsapp-settings';
  adminOnly?: boolean;
}

const ADMIN_HUB_ITEMS: NavMenuItem[] = [
  {
    title: 'إدارة العملاء (مؤجرين ومستأجرين)',
    subtitle: 'إضافة وتعديل وحذف عملاء العقود الأساسية',
    icon: 'people-outline',
    route: '/(admin)/clients',
  },
  {
    title: 'فواتير مقدمي الخدمات',
    subtitle: 'متابعة جميع الفواتير وفحص البوابة وتأكيد السداد والمرفقات',
    icon: 'receipt-outline',
    route: '/(admin)/provider-invoices',
    adminOnly: true,
  },
  {
    title: 'المحافظ والتسويات البنكية',
    subtitle: 'أرصدة المزودين وتحويل المستحقات وسجل الحركات العام',
    icon: 'wallet-outline',
    route: '/(admin)/wallets',
    adminOnly: true,
  },
  {
    title: 'إدارة الموظفين والمستخدمين',
    subtitle: 'إنشاء حسابات الإدارة والموظفين وتبديل قالب الفاتورة والتفعيل',
    icon: 'shield-outline',
    route: '/(admin)/users',
    adminOnly: true,
  },
  {
    title: 'إعدادات باقات الاشتراك والأسعار',
    subtitle: 'تحديد أسعار باقات 1 / 3 / 6 / 12 شهراً والمميزات والبنك',
    icon: 'pricetag-outline',
    route: '/(admin)/subscription-settings',
    adminOnly: true,
  },
  {
    title: 'إعدادات البريد الإلكتروني (SMTP)',
    subtitle: 'تهيئة خادم البريد وإرسال رسالة اختبار مباشرة',
    icon: 'mail-outline',
    route: '/(admin)/mail-settings',
    adminOnly: true,
  },
  {
    title: 'بوابة الواتساب التلقائية والتحقق',
    subtitle: 'مسح رمز QR، تنبيهات الانقطاع، مهلة المبالغ المعلقة وسجل الإرسال',
    icon: 'logo-whatsapp',
    route: '/(admin)/whatsapp-settings',
    adminOnly: true,
  },
];

export default function AdminMoreScreen() {
  const router = useRouter();
  const { user, biometricAvailable, biometricEnabled, toggleBiometricLock, signOut } = useAuth();
  const staff = user as StaffAccount;

  const { data: feesData } = useQuery({
    queryKey: ['admin-payment-fees'],
    queryFn: adminApi.paymentSettingsGet,
    enabled: Boolean(staff?.is_admin),
  });

  const [visaFee, setVisaFee] = useState('5');
  const [appleFee, setAppleFee] = useState('5');
  const [tabbyFee, setTabbyFee] = useState('15');
  const [tamaraFee, setTamaraFee] = useState('15');
  const [savingFees, setSavingFees] = useState(false);

  const [currPw, setCurrPw] = useState('');
  const [newPw, setNewPw] = useState('');
  const [confPw, setConfPw] = useState('');
  const [savingPw, setSavingPw] = useState(false);

  useEffect(() => {
    if (feesData) {
      setVisaFee(String(feesData.fee_visa_percent));
      setAppleFee(String(feesData.fee_apple_pay_percent));
      setTabbyFee(String(feesData.fee_tabby_percent));
      setTamaraFee(String(feesData.fee_tamara_percent));
    }
  }, [feesData]);

  const handleSaveFees = async () => {
    setSavingFees(true);
    try {
      const res = await adminApi.paymentSettingsUpdate({
        fee_visa_percent: parseFloat(visaFee) || 0,
        fee_apple_pay_percent: parseFloat(appleFee) || 0,
        fee_tabby_percent: parseFloat(tabbyFee) || 0,
        fee_tamara_percent: parseFloat(tamaraFee) || 0,
      });
      Alert.alert('تم الحفظ', res.message);
    } catch (err) {
      Alert.alert('خطأ', extractApiError(err));
    } finally {
      setSavingFees(false);
    }
  };

  const handlePw = async () => {
    if (!currPw || newPw.length < 8 || newPw !== confPw) {
      Alert.alert('تنبيه', 'يرجى التأكد من كلمة المرور الجديدة وتطابقها (8 أحرف فأكثر).');
      return;
    }
    setSavingPw(true);
    try {
      const res = await authApi.updatePassword({
        current_password: currPw,
        password: newPw,
        password_confirmation: confPw,
      });
      setCurrPw('');
      setNewPw('');
      setConfPw('');
      Alert.alert('تم التحديث', res.message);
    } catch (err) {
      Alert.alert('خطأ', extractApiError(err));
    } finally {
      setSavingPw(false);
    }
  };

  const visibleMenu = ADMIN_HUB_ITEMS.filter((item) => !item.adminOnly || staff?.is_admin);

  return (
    <ScrollView contentContainerStyle={styles.container}>
      {/* Staff Profile Summary */}
      <ThiqaCard>
        <Text style={styles.title}>{staff?.name}</Text>
        <Text style={styles.sub}>
          {staff?.email} · {staff?.is_admin ? 'مدير النظام' : 'موظف'}
        </Text>

        {biometricAvailable && (
          <View style={styles.switchRow}>
            <Text style={styles.switchTxt}>القفل بالبصمة / Face ID</Text>
            <Switch
              value={biometricEnabled}
              onValueChange={(v) => {
                void toggleBiometricLock(v);
              }}
              trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
            />
          </View>
        )}
      </ThiqaCard>

      {/* Complete Native Admin Modules Hub (100% Website Parity) */}
      <ThiqaCard style={{ gap: 10 }}>
        <Text style={styles.title}>أقسام الإدارة الشاملة</Text>
        {visibleMenu.map((item) => (
          <Pressable
            key={item.route}
            style={({ pressed }) => [styles.menuRow, pressed && { opacity: 0.78 }]}
            onPress={() => router.push(item.route)}
          >
            <View style={styles.menuIconWrap}>
              <Ionicons name={item.icon} size={20} color={Colors.emerald800} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.menuTitle}>{item.title}</Text>
              <Text style={styles.menuSub}>{item.subtitle}</Text>
            </View>
            <Ionicons name="chevron-back" size={18} color={Colors.inkLight} />
          </Pressable>
        ))}

        <ThiqaButton
          title="فتح لوحة التحكم على الويب (اختياري)"
          icon="open-outline"
          variant="outline"
          size="sm"
          onPress={() => Linking.openURL(`${API_BASE_URL}/dashboard`)}
          style={{ marginTop: 4 }}
        />
      </ThiqaCard>

      {staff?.is_admin && (
        <ThiqaCard>
          <Text style={styles.title}>إعدادات نسب رسوم الدفع (%)</Text>
          <View style={{ flexDirection: 'row', gap: 10, marginTop: 10 }}>
            <View style={{ flex: 1 }}>
              <ThiqaInput label="مدى / فيزا %" ltr keyboardType="decimal-pad" value={visaFee} onChangeText={setVisaFee} />
            </View>
            <View style={{ flex: 1 }}>
              <ThiqaInput label="Apple Pay %" ltr keyboardType="decimal-pad" value={appleFee} onChangeText={setAppleFee} />
            </View>
          </View>
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <View style={{ flex: 1 }}>
              <ThiqaInput label="تابي %" ltr keyboardType="decimal-pad" value={tabbyFee} onChangeText={setTabbyFee} />
            </View>
            <View style={{ flex: 1 }}>
              <ThiqaInput label="تمارا %" ltr keyboardType="decimal-pad" value={tamaraFee} onChangeText={setTamaraFee} />
            </View>
          </View>
          <ThiqaButton title="حفظ نسب الرسوم" loading={savingFees} onPress={handleSaveFees} />
        </ThiqaCard>
      )}

      <ThiqaCard>
        <Text style={styles.title}>تغيير كلمة المرور</Text>
        <ThiqaInput label="كلمة المرور الحالية" secureTextEntry value={currPw} onChangeText={setCurrPw} />
        <ThiqaInput label="كلمة المرور الجديدة" secureTextEntry value={newPw} onChangeText={setNewPw} />
        <ThiqaInput label="تأكيد كلمة المرور" secureTextEntry value={confPw} onChangeText={setConfPw} />
        <ThiqaButton title="تحديث كلمة المرور" loading={savingPw} onPress={handlePw} />
      </ThiqaCard>

      <ThiqaCard style={{ gap: 8 }}>
        <Text style={styles.title}>الدعم الفني والسياسات القانونية</Text>
        <ThiqaButton
          title="مركز الدعم والمساعدة (info@thiqa.me)"
          icon="help-buoy-outline"
          variant="outline"
          size="sm"
          onPress={() => Linking.openURL(`${API_BASE_URL}/support`)}
        />
        <ThiqaButton
          title="سياسة الخصوصية"
          icon="shield-checkmark-outline"
          variant="ghost"
          size="sm"
          onPress={() => router.push('/public/legal/privacy')}
        />
        <ThiqaButton
          title="الشروط والأحكام"
          icon="document-text-outline"
          variant="ghost"
          size="sm"
          onPress={() => router.push('/public/legal/terms')}
        />
        <Text style={[styles.sub, { marginTop: 4 }]}>
          حسابات الموظفين والإدارة تُدار عبر إدارة المنشأة · تطبيق ثقة v1.0.0
        </Text>
      </ThiqaCard>

      <ThiqaButton
        title="تسجيل الخروج"
        icon="log-out-outline"
        variant="danger"
        onPress={async () => {
          await signOut(false);
          router.replace('/(auth)/login');
        }}
      />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  title: { fontFamily: Fonts.black, fontSize: 15.5, color: Colors.ink, marginBottom: 4 },
  sub: { fontFamily: Fonts.medium, fontSize: 12.5, color: Colors.inkMuted },
  switchRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 14 },
  switchTxt: { fontFamily: Fonts.bold, fontSize: 13.5, color: Colors.ink },
  menuRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    padding: 12,
    borderRadius: Radii.md,
    backgroundColor: Colors.canvasSoft,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  menuIconWrap: {
    width: 38,
    height: 38,
    borderRadius: 12,
    backgroundColor: Colors.emerald50,
    alignItems: 'center',
    justifyContent: 'center',
  },
  menuTitle: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink },
  menuSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted, marginTop: 1 },
});
