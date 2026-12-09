import React, { useState } from 'react';
import {
  Alert,
  Linking,
  Pressable,
  RefreshControl,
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
import { authApi, providerApi } from '../../src/api/endpoints';
import { useAuth } from '../../src/context/AuthContext';
import { AuthDocViewerModal, type AuthDocTarget } from '../../src/components/AuthDocViewerModal';
import { ListSkeleton } from '../../src/components/Skeleton';
import {
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  ThiqaInput,
} from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import { extractApiError } from '../../src/utils/format';

export default function ProviderProfileScreen() {
  const router = useRouter();
  const {
    biometricAvailable,
    biometricEnabled,
    toggleBiometricLock,
    signOut,
    deleteAccount,
  } = useAuth();

  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [savingPw, setSavingPw] = useState(false);

  // Apple App Store Guideline 5.1.1(v) — In-App Permanent Account Deletion state
  const [showDeleteBox, setShowDeleteBox] = useState(false);
  const [deletePassword, setDeletePassword] = useState('');
  const [deletingAccount, setDeletingAccount] = useState(false);
  const [viewerDoc, setViewerDoc] = useState<AuthDocTarget | null>(null);

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-profile'],
    queryFn: providerApi.profile,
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

  const { provider, whatsapp_edit_url, read_only_notice } = data;

  const handlePasswordChange = async () => {
    if (!currentPassword || newPassword.length < 8 || newPassword !== confirmPassword) {
      Alert.alert('تحقق من كلمة المرور', 'يجب إدخال كلمة المرور الحالية وكلمة مرور جديدة متطابقة (8 أحرف فأكثر).');
      return;
    }
    setSavingPw(true);
    try {
      const res = await authApi.updatePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });
      setCurrentPassword('');
      setNewPassword('');
      setConfirmPassword('');
      Alert.alert('تم تحديث كلمة المرور', res.message);
    } catch (err) {
      Alert.alert('تعذر التحديث', extractApiError(err));
    } finally {
      setSavingPw(false);
    }
  };

  const confirmPermanentDeletion = () => {
    if (!deletePassword.trim()) {
      Alert.alert('تأكيد الهوية', 'يرجى إدخال كلمة المرور الحالية لتأكيد حذف الحساب نهائياً.');
      return;
    }

    Alert.alert(
      'تأكيد الحذف النهائي للحساب',
      'هل أنت متأكد تماماً من رغبتك في حذف حسابك نهائياً؟ سيتم حذف بياناتك الشخصية ووثائقك وإنهاء جميع جلساتك ولا يمكن التراجع عن هذا الإجراء.',
      [
        { text: 'إلغاء', style: 'cancel' },
        {
          text: 'نعم، احذف حسابي نهائياً',
          style: 'destructive',
          onPress: async () => {
            setDeletingAccount(true);
            try {
              const res = await deleteAccount(deletePassword);
              Alert.alert('تم حذف الحساب', res.message, [
                {
                  text: 'حسناً',
                  onPress: () => router.replace('/(auth)/welcome'),
                },
              ]);
            } catch (err) {
              Alert.alert('تعذر حذف الحساب', extractApiError(err));
            } finally {
              setDeletingAccount(false);
            }
          },
        },
      ]
    );
  };

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      {/* Verified Read-Only Business Profile */}
      <ThiqaCard>
        <View style={styles.rowBetween}>
          <Text style={styles.sectionTitle}>بيانات النشاط الموثّقة</Text>
          <StatusBadge label="للعرض فقط" tone="neutral" />
        </View>
        <Text style={styles.notice}>{read_only_notice}</Text>

        <View style={styles.infoGrid}>
          {[
            ['صاحب النشاط', provider.name],
            ['اسم المنشأة', provider.business_name],
            ['البريد الإلكتروني', provider.email],
            ['رقم الجوال', provider.phone],
            ['نوع الخدمة', provider.service_type_label],
            ['رقم الهوية الوطنية', provider.national_id_number || 'غير محدد'],
            ['رقم السجل التجاري', provider.commercial_register || 'غير محدد'],
            ['المدينة', provider.city || 'غير محدد'],
            ['البنك', provider.bank_name || 'غير محدد'],
            ['صاحب الحساب', provider.bank_account_name || 'غير محدد'],
            ['IBAN', provider.iban || 'غير محدد'],
          ].map(([lbl, val]) => (
            <View key={lbl} style={styles.infoRow}>
              <Text style={styles.infoLbl}>{lbl}</Text>
              <Text style={styles.infoVal}>{val}</Text>
            </View>
          ))}
        </View>

        {provider.documents.length > 0 && (
          <View style={{ marginTop: 14 }}>
            <Text style={styles.subHeading}>الوثائق المرفوعة (اضغط للمعاينة)</Text>
            <View style={{ gap: 8, marginTop: 8 }}>
              {provider.documents.map((doc) => (
                <Pressable
                  key={doc.key}
                  style={styles.docChip}
                  onPress={() =>
                    setViewerDoc({
                      label: doc.label,
                      url: `/provider/profile/documents/${doc.key}`,
                      isPdf: doc.is_pdf,
                    })
                  }
                >
                  <Ionicons name="shield-checkmark" size={16} color={Colors.emerald700} />
                  <Text style={[styles.docLabel, { flex: 1 }]}>{doc.label}</Text>
                  <Ionicons name="eye-outline" size={16} color={Colors.emerald700} />
                </Pressable>
              ))}
            </View>
          </View>
        )}

        {whatsapp_edit_url ? (
          <ThiqaButton
            title="طلب تعديل البيانات من الإدارة"
            icon="logo-whatsapp"
            variant="outline"
            size="sm"
            onPress={() => Linking.openURL(whatsapp_edit_url)}
            style={{ marginTop: 14 }}
          />
        ) : null}
      </ThiqaCard>

      {/* Shortcuts & Biometric Security */}
      <ThiqaCard style={{ gap: 12 }}>
        <Text style={styles.sectionTitle}>الأمان والوصول السريع</Text>

        {biometricAvailable && (
          <View style={styles.switchRow}>
            <View style={{ flex: 1 }}>
              <Text style={styles.switchTitle}>القفل بالبصمة / Face ID</Text>
              <Text style={styles.switchSub}>حماية سريعة عند العودة للتطبيق</Text>
            </View>
            <Switch
              value={biometricEnabled}
              onValueChange={(val) => { void toggleBiometricLock(val); }}
              trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
            />
          </View>
        )}

        <ThiqaButton
          title="الاشتراك والباقات"
          icon="ribbon-outline"
          variant="ghost"
          size="sm"
          onPress={() => router.push('/(provider)/subscription')}
        />
        <ThiqaButton
          title="مواعيدي والتذكيرات"
          icon="calendar-outline"
          variant="ghost"
          size="sm"
          onPress={() => router.push('/(provider)/appointments')}
        />
        {provider.is_serviced_suites && (
          <ThiqaButton
            title="العقود الإلكترونية"
            icon="document-text-outline"
            variant="ghost"
            size="sm"
            onPress={() => router.push('/(provider)/contracts')}
          />
        )}
      </ThiqaCard>

      {/* Change Password */}
      <ThiqaCard>
        <Text style={styles.sectionTitle}>تغيير كلمة المرور</Text>
        <Text style={styles.notice}>
          تغيير كلمة المرور ينهي جميع الجلسات على الأجهزة الأخرى فوراً.
        </Text>
        <ThiqaInput label="كلمة المرور الحالية" required secureTextEntry value={currentPassword} onChangeText={setCurrentPassword} />
        <ThiqaInput label="كلمة المرور الجديدة (8 أحرف فأكثر)" required secureTextEntry value={newPassword} onChangeText={setNewPassword} />
        <ThiqaInput label="تأكيد كلمة المرور الجديدة" required secureTextEntry value={confirmPassword} onChangeText={setConfirmPassword} />
        <ThiqaButton
          title="تحديث كلمة المرور"
          icon="lock-closed-outline"
          loading={savingPw}
          onPress={handlePasswordChange}
        />
      </ThiqaCard>

      {/* Legal Policies & Support (Apple App Store Guidelines 5.1.1 & 1.5 + Google Play) */}
      <ThiqaCard style={{ gap: 8 }}>
        <Text style={styles.sectionTitle}>الدعم الفني والسياسات القانونية</Text>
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
        <ThiqaButton
          title="سياسة الاسترداد والإلغاء"
          icon="receipt-outline"
          variant="ghost"
          size="sm"
          onPress={() => router.push('/public/legal/refund-policy')}
        />
        <Text style={[styles.notice, { marginTop: 4, marginBottom: 0, textAlign: 'center' }]}>
          تطبيق ثقة · الإصدار 1.0.0
        </Text>
      </ThiqaCard>

      {/* Logout */}
      <ThiqaCard style={{ gap: 10 }}>
        <ThiqaButton
          title="تسجيل الخروج"
          icon="log-out-outline"
          variant="danger"
          onPress={() =>
            Alert.alert('تسجيل الخروج', 'هل تريد تسجيل الخروج من هذا الجهاز؟', [
              { text: 'إلغاء', style: 'cancel' },
              {
                text: 'خروج',
                style: 'destructive',
                onPress: async () => {
                  await signOut(false);
                  router.replace('/(auth)/login');
                },
              },
            ])
          }
        />
        <ThiqaButton
          title="تسجيل الخروج من جميع الأجهزة"
          icon="shield-outline"
          variant="ghost"
          size="sm"
          onPress={() =>
            Alert.alert('إنهاء جميع الجلسات', 'سيتم تسجيل خروجك من الموقع وكافة الجوالات فوراً.', [
              { text: 'إلغاء', style: 'cancel' },
              {
                text: 'تأكيد',
                style: 'destructive',
                onPress: async () => {
                  await signOut(true);
                  router.replace('/(auth)/login');
                },
              },
            ])
          }
        />
      </ThiqaCard>

      {/* Permanent Account Deletion (Apple App Store Guideline 5.1.1(v)) */}
      <ThiqaCard style={{ borderColor: Colors.dangerBorder, backgroundColor: Colors.dangerBg, gap: 10 }}>
        <Text style={[styles.sectionTitle, { color: Colors.danger }]}>حذف الحساب نهائياً</Text>
        <Text style={[styles.notice, { marginBottom: 2, color: Colors.inkSecondary }]}>
          يمكنك حذف حسابك وجميع بياناتك الشخصية ووثائقك المرفوعة نهائياً من داخل التطبيق في أي وقت (بعد تسوية أي رصيد حالي في المحفظة).
        </Text>
        {!showDeleteBox ? (
          <ThiqaButton
            title="طلب حذف الحساب نهائياً"
            icon="trash-outline"
            variant="outline"
            size="sm"
            onPress={() => setShowDeleteBox(true)}
          />
        ) : (
          <View style={{ gap: 8 }}>
            <ThiqaInput
              label="أدخل كلمة المرور الحالية للتأكيد"
              required
              secureTextEntry
              value={deletePassword}
              onChangeText={setDeletePassword}
            />
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <ThiqaButton
                title="إلغاء"
                variant="ghost"
                size="sm"
                onPress={() => {
                  setShowDeleteBox(false);
                  setDeletePassword('');
                }}
                style={{ flex: 1 }}
              />
              <ThiqaButton
                title="تأكيد الحذف النهائي"
                icon="trash-outline"
                variant="danger"
                size="sm"
                loading={deletingAccount}
                onPress={confirmPermanentDeletion}
                style={{ flex: 2 }}
              />
            </View>
          </View>
        )}
      </ThiqaCard>

      <AuthDocViewerModal doc={viewerDoc} onClose={() => setViewerDoc(null)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 },
  sectionTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink },
  subHeading: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.inkSecondary },
  notice: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, marginBottom: 12, lineHeight: 19 },
  infoGrid: { gap: 8 },
  infoRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 8,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
    gap: 10,
  },
  infoLbl: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  infoVal: { fontFamily: Fonts.extraBold, fontSize: 12.5, color: Colors.ink, flexShrink: 1, textAlign: 'left' },
  docChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    padding: 10,
    borderRadius: Radii.md,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
  },
  docLabel: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.emerald900 },
  switchRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12 },
  switchTitle: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink },
  switchSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted },
});
