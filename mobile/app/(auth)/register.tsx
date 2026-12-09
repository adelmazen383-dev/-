import React, { useState } from 'react';
import {
  Alert,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import * as Device from 'expo-device';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { authApi } from '../../src/api/endpoints';
import { useAuth } from '../../src/context/AuthContext';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import type { ProviderServiceTypeKey } from '../../src/types/api';
import { extractApiError } from '../../src/utils/format';

interface PickedFile {
  uri: string;
  name: string;
  type: string;
}

const SERVICE_TYPES: Array<{ key: ProviderServiceTypeKey; label: string; desc: string }> = [
  { key: 'serviced_suites', label: 'أجنحة فندقية مخدومة', desc: 'شقق، فلل، شاليهات + عقود إلكترونية' },
  { key: 'coordination', label: 'تنسيق', desc: 'تنسيق حفلات ومناسبات وتجهيز غرف' },
  { key: 'photography', label: 'تصوير', desc: 'تصوير فوتوغرافي وفيديو وجلسات احترافية' },
  { key: 'other', label: 'أخرى', desc: 'خدمات متنوعة أخرى مع كتابة التفاصيل' },
];

export default function RegisterProviderScreen() {
  const router = useRouter();
  const { signInWithResponse } = useAuth();
  const [step, setStep] = useState<1 | 2 | 3>(1);
  const [loading, setLoading] = useState(false);

  // Step 1
  const [serviceType, setServiceType] = useState<ProviderServiceTypeKey>('serviced_suites');
  const [name, setName] = useState('');
  const [businessName, setBusinessName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [city, setCity] = useState('الرياض');
  const [propertyKind, setPropertyKind] = useState('جناح فندقي');
  const [customServiceName, setCustomServiceName] = useState('');
  const [serviceDescription, setServiceDescription] = useState('');
  const [nationalIdNumber, setNationalIdNumber] = useState('');
  const [commercialRegister, setCommercialRegister] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirm, setPasswordConfirm] = useState('');

  // Step 2: Bank
  const [bankName, setBankName] = useState('');
  const [bankAccountName, setBankAccountName] = useState('');
  const [iban, setIban] = useState('');
  const [bankOwnerConfirmed, setBankOwnerConfirmed] = useState(true);
  const [legalAccepted, setLegalAccepted] = useState(false);

  // Step 3: KYC Documents
  const [docs, setDocs] = useState<Record<string, PickedFile | null>>({
    national_id_front: null,
    national_id_back: null,
    tourism_license: null,
    commercial_doc: null,
    photography_license: null,
  });

  const pickFile = async (docKey: string, mode: 'camera' | 'gallery' | 'pdf') => {
    try {
      if (mode === 'pdf') {
        const res = await DocumentPicker.getDocumentAsync({
          type: ['application/pdf', 'image/*'],
          copyToCacheDirectory: true,
        });
        if (!res.canceled && res.assets[0]) {
          const a = res.assets[0];
          setDocs((prev) => ({
            ...prev,
            [docKey]: {
              uri: a.uri,
              name: a.name || `${docKey}.pdf`,
              type: a.mimeType || 'application/pdf',
            },
          }));
        }
        return;
      }

      if (mode === 'camera') {
        const perm = await ImagePicker.requestCameraPermissionsAsync();
        if (!perm.granted) {
          Alert.alert('إذن الكاميرا', 'يرجى السماح بالوصول إلى الكاميرا لتصوير الوثيقة.');
          return;
        }
        const res = await ImagePicker.launchCameraAsync({ quality: 0.85 });
        if (!res.canceled && res.assets[0]) {
          const a = res.assets[0];
          setDocs((prev) => ({
            ...prev,
            [docKey]: {
              uri: a.uri,
              name: a.fileName || `${docKey}.jpg`,
              type: a.mimeType || 'image/jpeg',
            },
          }));
        }
        return;
      }

      const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!perm.granted) {
        Alert.alert('إذن الصور', 'يرجى السماح بالوصول إلى الصور لاختيار الوثيقة.');
        return;
      }
      const res = await ImagePicker.launchImageLibraryAsync({ quality: 0.85 });
      if (!res.canceled && res.assets[0]) {
        const a = res.assets[0];
        setDocs((prev) => ({
          ...prev,
          [docKey]: {
            uri: a.uri,
            name: a.fileName || `${docKey}.jpg`,
            type: a.mimeType || 'image/jpeg',
          },
        }));
      }
    } catch {
      Alert.alert('خطأ', 'تعذر اختيار الملف. يرجى المحاولة مجدداً.');
    }
  };

  const requiredDocsForType = (): Array<{ key: string; label: string; required: boolean }> => {
    const list = [
      { key: 'national_id_front', label: 'صورة الهوية الوطنية (الوجه الأمامي)', required: true },
      { key: 'commercial_doc', label: 'صورة السجل التجاري / وثيقة العمل الحر', required: true },
    ];
    if (serviceType === 'serviced_suites') {
      list.push(
        { key: 'national_id_back', label: 'صورة الهوية الوطنية (الوجه الخلفي)', required: true },
        { key: 'tourism_license', label: 'رخصة السياحة / التصريح', required: true }
      );
    } else if (serviceType === 'photography') {
      list.push({ key: 'photography_license', label: 'ترخيص التصوير', required: true });
    }
    return list;
  };

  const handleSubmit = async () => {
    if (!legalAccepted) {
      Alert.alert('الموافقة القانونية', 'يرجى قراءة والموافقة على سياسة الخصوصية والشروط والأحكام قبل إنشاء الحساب.');
      return;
    }
    const reqDocs = requiredDocsForType().filter((d) => d.required);
    for (const d of reqDocs) {
      if (!docs[d.key]) {
        Alert.alert('وثائق مطلوبة', `يرجى إرفاق: ${d.label}`);
        return;
      }
    }

    setLoading(true);
    try {
      const fd = new FormData();
      fd.append('name', name.trim());
      fd.append('business_name', businessName.trim());
      fd.append('email', email.trim().toLowerCase());
      fd.append('phone', phone.trim());
      fd.append('service_type', serviceType);
      if (serviceType === 'serviced_suites') fd.append('property_kind', propertyKind.trim());
      if (serviceType === 'other') fd.append('custom_service_name', customServiceName.trim());
      fd.append('service_description', serviceDescription.trim());
      fd.append('city', city.trim());
      if (nationalIdNumber.trim()) fd.append('national_id_number', nationalIdNumber.trim());
      if (commercialRegister.trim()) fd.append('commercial_register', commercialRegister.trim());
      fd.append('bank_name', bankName.trim());
      fd.append('bank_account_name', bankAccountName.trim());
      fd.append('iban', iban.trim().toUpperCase());
      if (bankOwnerConfirmed) fd.append('bank_owner_confirmed', '1');
      fd.append('password', password);
      fd.append('password_confirmation', passwordConfirm);
      fd.append('device_name', Device.modelName || 'Thiqa Mobile');
      fd.append('platform', Platform.OS === 'ios' ? 'ios' : 'android');

      Object.entries(docs).forEach(([key, file]) => {
        if (file) {
          fd.append(key, {
            uri: file.uri,
            name: file.name,
            type: file.type,
          } as unknown as Blob);
        }
      });

      const res = await authApi.registerProvider(fd);
      await signInWithResponse(res);
      Alert.alert('تم التسجيل بنجاح', res.message, [
        { text: 'دخول للوحة التحكم', onPress: () => router.replace('/(provider)') },
      ]);
    } catch (err) {
      Alert.alert('تعذر إكمال التسجيل', extractApiError(err));
    } finally {
      setLoading(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      {/* First Month Free Trial Notice */}
      <View style={styles.trialBanner}>
        <Ionicons name="sparkles" size={18} color={Colors.goldChampagne} />
        <Text style={styles.trialText}>
          الشهر الأول مجاني تلقائياً لمقدم الخدمة الجديد فور اعتماد الإدارة لحسابك، ثم يتجدد باشتراك شهري.
        </Text>
      </View>

      {/* Progress Steps */}
      <View style={styles.stepsBar}>
        {[
          { num: 1, title: 'النشاط' },
          { num: 2, title: 'البنك' },
          { num: 3, title: 'الوثائق' },
        ].map((s) => (
          <View key={s.num} style={styles.stepItem}>
            <View
              style={[
                styles.stepDot,
                step >= s.num ? styles.stepDotActive : null,
              ]}
            >
              <Text style={[styles.stepNum, step >= s.num ? { color: Colors.white } : null]}>
                {s.num}
              </Text>
            </View>
            <Text style={[styles.stepTitle, step === s.num ? { color: Colors.emerald900 } : null]}>
              {s.title}
            </Text>
          </View>
        ))}
      </View>

      {step === 1 && (
        <ThiqaCard>
          <Text style={styles.cardTitle}>1. اختر نوع الخدمة وبيانات الحساب</Text>
          <View style={styles.typeGrid}>
            {SERVICE_TYPES.map((t) => {
              const active = serviceType === t.key;
              return (
                <Pressable
                  key={t.key}
                  onPress={() => setServiceType(t.key)}
                  style={[styles.typeChip, active ? styles.typeChipActive : null]}
                >
                  <Text style={[styles.typeLabel, active ? { color: Colors.emerald900 } : null]}>
                    {t.label}
                  </Text>
                  <Text style={styles.typeDesc}>{t.desc}</Text>
                </Pressable>
              );
            })}
          </View>

          <ThiqaInput label="اسم صاحب النشاط / المسؤول" required value={name} onChangeText={setName} />
          <ThiqaInput label="اسم المنشأة / العلامة التجارية" required value={businessName} onChangeText={setBusinessName} />
          <ThiqaInput label="البريد الإلكتروني" required ltr keyboardType="email-address" autoCapitalize="none" value={email} onChangeText={setEmail} />
          <ThiqaInput label="رقم الجوال" required ltr keyboardType="phone-pad" placeholder="05xxxxxxxx" value={phone} onChangeText={setPhone} />
          <ThiqaInput label="المدينة" value={city} onChangeText={setCity} />
          {serviceType === 'serviced_suites' && (
            <ThiqaInput label="نوع العقار (شقة، جناح، شاليه، فيلا)" value={propertyKind} onChangeText={setPropertyKind} />
          )}
          {serviceType === 'other' && (
            <ThiqaInput label="اسم الخدمة المخصصة" required value={customServiceName} onChangeText={setCustomServiceName} />
          )}
          <ThiqaInput
            label="وصف الخدمة (10 أحرف على الأقل)"
            required
            multiline
            numberOfLines={3}
            value={serviceDescription}
            onChangeText={setServiceDescription}
          />
          <ThiqaInput
            label="رقم الهوية الوطنية / الإقامة (10-14 رقم)"
            required
            ltr
            keyboardType="number-pad"
            placeholder="10xxxxxxxx"
            value={nationalIdNumber}
            onChangeText={setNationalIdNumber}
          />
          <ThiqaInput
            label="رقم السجل التجاري / وثيقة العمل الحر"
            required
            ltr
            placeholder="1010xxxxxx"
            value={commercialRegister}
            onChangeText={setCommercialRegister}
          />
          <ThiqaInput label="كلمة المرور (8 أحرف فأكثر)" required secureTextEntry value={password} onChangeText={setPassword} />
          <ThiqaInput label="تأكيد كلمة المرور" required secureTextEntry value={passwordConfirm} onChangeText={setPasswordConfirm} />

          <ThiqaButton
            title="التالي: البيانات البنكية"
            onPress={() => {
              if (!/^[0-9]{10,14}$/.test(nationalIdNumber.trim())) {
                Alert.alert('رقم الهوية إجباري', 'يرجى إدخال رقم هوية وطنية / إقامة صحيح (من 10 إلى 14 رقماً).');
                return;
              }
              if (commercialRegister.trim().length < 5) {
                Alert.alert('السجل التجاري إجباري', 'يرجى إدخال رقم السجل التجاري أو وثيقة العمل الحر.');
                return;
              }
              if (!name.trim() || !businessName.trim() || !email.trim() || !phone.trim() || serviceDescription.trim().length < 10 || password.length < 8 || password !== passwordConfirm) {
                Alert.alert('تحقق من البيانات', 'يرجى إكمال الحقول المطلوبة والتأكد من تطابق كلمة المرور (8 أحرف فأكثر).');
                return;
              }
              setStep(2);
            }}
          />
        </ThiqaCard>
      )}

      {step === 2 && (
        <ThiqaCard>
          <Text style={styles.cardTitle}>2. الحساب البنكي لتحويل مستحقات المحفظة</Text>
          <ThiqaInput label="اسم البنك" required placeholder="مثال: مصرف الراجحي" value={bankName} onChangeText={setBankName} />
          <ThiqaInput label="اسم صاحب الحساب البنكي" required value={bankAccountName} onChangeText={setBankAccountName} />
          <ThiqaInput label="رقم الآيبان (IBAN)" required ltr autoCapitalize="characters" placeholder="SA0000000000000000000000" value={iban} onChangeText={setIban} />

          <View style={styles.switchRow}>
            <Switch
              value={bankOwnerConfirmed}
              onValueChange={setBankOwnerConfirmed}
              trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
            />
            <Text style={styles.switchLabel}>
              أقر بأن الحساب البنكي يعود لصاحب النشاط المسجل أعلاه.
            </Text>
          </View>

          <View style={styles.navBtns}>
            <ThiqaButton title="السابق" variant="ghost" onPress={() => setStep(1)} style={{ flex: 1 }} />
            <ThiqaButton
              title="التالي: رفع الوثائق"
              onPress={() => {
                if (!bankName.trim() || !bankAccountName.trim() || iban.trim().length < 15) {
                  Alert.alert('بيانات ناقصة', 'يرجى إدخال اسم البنك واسم صاحب الحساب ورقم IBAN صحيح.');
                  return;
                }
                if (serviceType === 'serviced_suites' && !bankOwnerConfirmed) {
                  Alert.alert('إقرار مطلوب', 'يجب تأكيد ملكية الحساب البنكي لأصحاب العقارات والأجنحة.');
                  return;
                }
                setStep(3);
              }}
              style={{ flex: 2 }}
            />
          </View>
        </ThiqaCard>
      )}

      {step === 3 && (
        <ThiqaCard>
          <Text style={styles.cardTitle}>3. وثائق التوثيق (KYC)</Text>
          <Text style={styles.cardSub}>
            تُحفظ وثائقك بشكل مشفّر وخاص لمراجعة واعتماد الإدارة فقط (صور JPG/PNG أو PDF بحد أقصى 5MB).
          </Text>

          <View style={{ gap: 12, marginVertical: 12 }}>
            {requiredDocsForType().map((doc) => {
              const picked = docs[doc.key];
              return (
                <View key={doc.key} style={styles.docBox}>
                  <View style={styles.docHeader}>
                    <Text style={styles.docTitle}>
                      {doc.label}
                      {doc.required ? <Text style={{ color: Colors.danger }}> *</Text> : null}
                    </Text>
                    {picked ? (
                      <Ionicons name="checkmark-circle" size={20} color={Colors.emerald600} />
                    ) : null}
                  </View>
                  {picked ? (
                    <Text style={styles.docFileName} numberOfLines={1}>
                      تم اختيار: {picked.name}
                    </Text>
                  ) : null}
                  <View style={styles.docBtns}>
                    <ThiqaButton title="كاميرا" icon="camera-outline" size="sm" variant="ghost" onPress={() => pickFile(doc.key, 'camera')} style={{ flex: 1 }} />
                    <ThiqaButton title="صورة" icon="image-outline" size="sm" variant="ghost" onPress={() => pickFile(doc.key, 'gallery')} style={{ flex: 1 }} />
                    <ThiqaButton title="PDF" icon="document-outline" size="sm" variant="ghost" onPress={() => pickFile(doc.key, 'pdf')} style={{ flex: 1 }} />
                  </View>
                </View>
              );
            })}
          </View>

          <View style={styles.switchRow}>
            <Switch
              value={legalAccepted}
              onValueChange={setLegalAccepted}
              trackColor={{ false: Colors.borderStrong, true: Colors.emerald600 }}
            />
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={styles.switchLabel}>
                أوافق على سياسة الخصوصية والشروط والأحكام الخاصة بمنصة ثقة
              </Text>
              <View style={{ flexDirection: 'row', gap: 12 }}>
                <Pressable onPress={() => router.push('/public/legal/privacy')}>
                  <Text style={{ fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.emerald700, textDecorationLine: 'underline' }}>
                    سياسة الخصوصية
                  </Text>
                </Pressable>
                <Pressable onPress={() => router.push('/public/legal/terms')}>
                  <Text style={{ fontFamily: Fonts.bold, fontSize: 11.5, color: Colors.emerald700, textDecorationLine: 'underline' }}>
                    الشروط والأحكام
                  </Text>
                </Pressable>
              </View>
            </View>
          </View>

          <View style={styles.navBtns}>
            <ThiqaButton title="السابق" variant="ghost" onPress={() => setStep(2)} style={{ flex: 1 }} />
            <ThiqaButton
              title="إرسال التسجيل والوثائق"
              icon="checkmark-done"
              loading={loading}
              onPress={handleSubmit}
              style={{ flex: 2 }}
            />
          </View>
        </ThiqaCard>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, paddingBottom: 36 },
  trialBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: Colors.obsidian,
    borderWidth: 1,
    borderColor: Colors.gold,
    borderRadius: Radii.lg,
    padding: 12,
    marginBottom: 12,
  },
  trialText: {
    flex: 1,
    fontFamily: Fonts.bold,
    fontSize: 12,
    color: Colors.goldChampagne,
    lineHeight: 19,
  },
  stepsBar: {
    flexDirection: 'row',
    justifyContent: 'space-around',
    marginBottom: 16,
    backgroundColor: Colors.white,
    padding: 12,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  stepItem: { alignItems: 'center', gap: 4 },
  stepDot: {
    width: 30,
    height: 30,
    borderRadius: 15,
    backgroundColor: Colors.canvas,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepDotActive: { backgroundColor: Colors.emerald700 },
  stepNum: { fontFamily: Fonts.black, fontSize: 13, color: Colors.inkMuted },
  stepTitle: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkMuted },
  cardTitle: { fontFamily: Fonts.black, fontSize: 15.5, color: Colors.ink, marginBottom: 10 },
  cardSub: { fontFamily: Fonts.medium, fontSize: 12, color: Colors.inkMuted, lineHeight: 19 },
  typeGrid: { gap: 8, marginBottom: 14 },
  typeChip: {
    padding: 12,
    borderRadius: Radii.md,
    borderWidth: 1.5,
    borderColor: Colors.border,
    backgroundColor: Colors.canvasSoft,
  },
  typeChipActive: {
    borderColor: Colors.emerald600,
    backgroundColor: Colors.emerald50,
  },
  typeLabel: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.ink },
  typeDesc: { fontFamily: Fonts.medium, fontSize: 11.5, color: Colors.inkMuted, marginTop: 2 },
  switchRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    marginVertical: 12,
    padding: 10,
    backgroundColor: Colors.emerald50,
    borderRadius: Radii.md,
  },
  switchLabel: { flex: 1, fontFamily: Fonts.bold, fontSize: 12, color: Colors.emerald900 },
  navBtns: { flexDirection: 'row', gap: 10, marginTop: 10 },
  docBox: {
    padding: 12,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    backgroundColor: Colors.canvasSoft,
    gap: 8,
  },
  docHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  docTitle: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.ink, flex: 1 },
  docFileName: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.emerald700 },
  docBtns: { flexDirection: 'row', gap: 8 },
});
