import React, { useEffect, useState } from 'react';
import {
  Alert,
  Image,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useRouter } from 'expo-router';
import { useQueryClient } from '@tanstack/react-query';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../../src/api/endpoints';
import { useAuth } from '../../../src/context/AuthContext';
import { ThiqaButton, ThiqaCard, ThiqaInput } from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import type { ProviderAccount } from '../../../src/types/api';
import {
  extractApiError,
  formatSar,
  isValidSaudiPhone,
  normalizeSaudiPhone,
} from '../../../src/utils/format';

const PAYMENT_METHODS = [
  { key: 'all', label: 'جميع الوسائل' },
  { key: 'apple_pay', label: 'Apple Pay' },
  { key: 'standard', label: 'مدى / فيزا' },
  { key: 'tabby', label: 'تابي' },
  { key: 'tamara', label: 'تمارا' },
  { key: 'cash', label: 'كاش' },
];

export default function CreateProviderInvoiceScreen() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const provider = user as ProviderAccount;
  const type = provider?.service_type || 'other';

  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [customerNationalId, setCustomerNationalId] = useState('');
  const [title, setTitle] = useState(
    type === 'serviced_suites'
      ? `حجز ${provider?.property_kind || 'جناح فندقي مخدوم'}`
      : type === 'coordination'
      ? 'تنسيق مناسبة'
      : provider?.custom_service_name || ''
  );
  const [details, setDetails] = useState<Record<string, string>>({
    responsible_name: provider?.name || '',
    region: provider?.city || '',
    location: provider?.city || '',
  });
  const [agreedAmount, setAgreedAmount] = useState('');
  const [depositAmount, setDepositAmount] = useState('0');
  const [paidPreviously, setPaidPreviously] = useState('0');
  const [amount, setAmount] = useState('');
  const [amountTouched, setAmountTouched] = useState(false);
  const [paymentMethod, setPaymentMethod] = useState('all');
  const [paymentType, setPaymentType] = useState<'full' | 'partial'>('partial');
  const [notes, setNotes] = useState('');
  const [attachment, setAttachment] = useState<{ uri: string; name: string; type: string } | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const setDetail = (k: string, v: string) => setDetails((prev) => ({ ...prev, [k]: v }));

  const agreedNum = parseFloat(agreedAmount) || 0;
  const depositNum = parseFloat(depositAmount) || 0;
  const paidPrevNum = parseFloat(paidPreviously) || 0;
  const remaining = Math.max(0, agreedNum + depositNum - paidPrevNum);

  useEffect(() => {
    if (!amountTouched && remaining > 0) {
      setAmount(remaining.toFixed(2));
    }
  }, [remaining, amountTouched]);

  useEffect(() => {
    if (type === 'serviced_suites' && details.check_in_date && details.check_out_date) {
      const d1 = new Date(details.check_in_date);
      const d2 = new Date(details.check_out_date);
      const diff = Math.round((d2.getTime() - d1.getTime()) / (1000 * 60 * 60 * 24));
      if (diff > 0) setDetail('nights', String(diff));
    }
  }, [type, details.check_in_date, details.check_out_date]);

  if (!provider?.can_operate) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ThiqaCard style={{ alignItems: 'center', paddingVertical: 28 }}>
          <Ionicons name="lock-closed" size={38} color={Colors.warning} />
          <Text style={[styles.sectionTitle, { textAlign: 'center', marginTop: 12 }]}>
            إصدار الفواتير غير مفعل حالياً
          </Text>
          <Text style={styles.lockDesc}>
            {!provider?.is_account_approved
              ? 'حسابك بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق المرفوعة.'
              : 'يتطلب إصدار الفواتير وجود اشتراك شهري نشط على حسابك.'}
          </Text>
          <ThiqaButton
            title="عرض حالة الاشتراك"
            onPress={() => router.push('/(provider)/subscription')}
            style={{ marginTop: 16 }}
          />
        </ThiqaCard>
      </ScrollView>
    );
  }

  const pickAttachment = async (mode: 'image' | 'pdf') => {
    try {
      if (mode === 'pdf') {
        const res = await DocumentPicker.getDocumentAsync({
          type: ['application/pdf', 'image/*'],
          copyToCacheDirectory: true,
        });
        if (!res.canceled && res.assets[0]) {
          const a = res.assets[0];
          setAttachment({
            uri: a.uri,
            name: a.name || 'quote.pdf',
            type: a.mimeType || 'application/pdf',
          });
        }
        return;
      }
      const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!perm.granted) return;
      const res = await ImagePicker.launchImageLibraryAsync({ quality: 0.85 });
      if (!res.canceled && res.assets[0]) {
        const a = res.assets[0];
        setAttachment({
          uri: a.uri,
          name: a.fileName || 'quote.jpg',
          type: a.mimeType || 'image/jpeg',
        });
      }
    } catch {
      Alert.alert('خطأ', 'تعذر اختيار المرفق.');
    }
  };

  const handleSubmit = async () => {
    const dueNow = parseFloat(amount) || 0;
    if (!customerName.trim() || !customerPhone.trim() || !title.trim() || dueNow < 1) {
      Alert.alert('تحقق من الحقول', 'يرجى تعبئة اسم العميل ورقم الجوال وعنوان الخدمة والمبلغ المطلوب (1 ريال فأكثر).');
      return;
    }

    if (!isValidSaudiPhone(customerPhone)) {
      Alert.alert(
        'رقم الجوال السعودي مطلوب',
        'يرجى إدخال رقم جوال سعودي صحيح للعميل (يبدأ بـ 05 ويتكون من 10 أرقام، مثال: 05xxxxxxxx) لإرسال رمز التحقق عبر واتساب.'
      );
      return;
    }

    setSubmitting(true);
    try {
      const fd = new FormData();
      fd.append('customer_name', customerName.trim());
      fd.append('customer_phone', normalizeSaudiPhone(customerPhone));
      if (customerNationalId.trim()) fd.append('customer_national_id', customerNationalId.trim());
      fd.append('title', title.trim());
      fd.append('amount', dueNow.toFixed(2));
      if (agreedNum > 0) fd.append('agreed_amount', agreedNum.toFixed(2));
      if (depositNum > 0) fd.append('deposit_amount', depositNum.toFixed(2));
      if (paidPrevNum > 0) fd.append('paid_previously', paidPrevNum.toFixed(2));
      fd.append('payment_method', paymentMethod);
      if (type === 'serviced_suites') fd.append('payment_type', paymentType);
      if (notes.trim()) fd.append('notes', notes.trim());
      fd.append('service_details', JSON.stringify(details));

      if (attachment) {
        fd.append('quote_attachment', {
          uri: attachment.uri,
          name: attachment.name,
          type: attachment.type,
        } as unknown as Blob);
      }

      const res = await providerApi.invoiceCreate(fd);
      queryClient.invalidateQueries({ queryKey: ['provider-invoices'] });
      queryClient.invalidateQueries({ queryKey: ['provider-dashboard'] });
      Alert.alert('تم إصدار الفاتورة بنجاح', res.message, [
        {
          text: 'عرض ومشاركة الفاتورة',
          onPress: () => router.replace(`/(provider)/invoices/${res.invoice.id}`),
        },
      ]);
    } catch (err) {
      Alert.alert('تعذر إصدار الفاتورة', extractApiError(err));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      {/* Obsidian & Gold Template Banner */}
      <View style={styles.obsidianHeader}>
        <Image
          source={require('../../../assets/thiqa-gold-logo.png')}
          style={{ width: 42, height: 42, resizeMode: 'contain' }}
        />
        <View style={{ flex: 1 }}>
          <Text style={styles.obsidianTitle}>
            نموذج فاتورة · {provider.service_type_label}
          </Text>
          <Text style={styles.obsidianSub}>
            فور الإصدار يُرسل النظام رمز تحقق سري لواتساب العميل السعودي، ويبقى المبلغ معلقاً بعد السداد حتى إدخال الرمز عند حضورك
          </Text>
        </View>
      </View>

      {/* Section 1: Customer & Service Type Fields */}
      <ThiqaCard>
        <Text style={styles.sectionTitle}>1. بيانات العميل والخدمة</Text>
        <ThiqaInput
          label={type === 'serviced_suites' ? 'اسم المستأجر' : 'اسم العميل'}
          required
          value={customerName}
          onChangeText={setCustomerName}
        />
        <ThiqaInput
          label="رقم واتساب العميل السعودي"
          required
          ltr
          keyboardType="phone-pad"
          placeholder="05xxxxxxxx"
          hint="أرقام الجوال السعودية فقط (05xxxxxxxx) — يُرسل إليه رمز التحقق من الحضور تلقائياً فور الإصدار"
          value={customerPhone}
          onChangeText={setCustomerPhone}
        />
        {(type === 'serviced_suites' || type === 'coordination') && (
          <ThiqaInput
            label="رقم الهوية (اختياري)"
            ltr
            keyboardType="number-pad"
            value={customerNationalId}
            onChangeText={setCustomerNationalId}
          />
        )}
        <ThiqaInput
          label={type === 'photography' ? 'الباقة المطلوبة' : 'عنوان الخدمة / الحجز'}
          required
          value={title}
          onChangeText={setTitle}
        />

        {type === 'serviced_suites' && (
          <>
            <View style={styles.twoCol}>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="رقم الدور" value={details.floor_number || ''} onChangeText={(v) => setDetail('floor_number', v)} />
              </View>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="رقم الشقة / الجناح" value={details.suite_number || ''} onChangeText={(v) => setDetail('suite_number', v)} />
              </View>
            </View>
            <View style={styles.twoCol}>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="تاريخ الدخول (YYYY-MM-DD)" ltr placeholder="2026-12-10" value={details.check_in_date || ''} onChangeText={(v) => setDetail('check_in_date', v)} />
              </View>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="تاريخ الخروج (YYYY-MM-DD)" ltr placeholder="2026-12-12" value={details.check_out_date || ''} onChangeText={(v) => setDetail('check_out_date', v)} />
              </View>
            </View>
            <View style={styles.twoCol}>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="عدد الليالي" ltr keyboardType="number-pad" value={details.nights || ''} onChangeText={(v) => setDetail('nights', v)} />
              </View>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="عدد الأشخاص" ltr keyboardType="number-pad" value={details.guests_count || ''} onChangeText={(v) => setDetail('guests_count', v)} />
              </View>
            </View>
          </>
        )}

        {type === 'photography' && (
          <>
            <ThiqaInput label="نوع التصوير" placeholder="فوتوغرافي، فيديو، مناسبة..." value={details.session_type || ''} onChangeText={(v) => setDetail('session_type', v)} />
            <ThiqaInput label="موقع التصوير" value={details.location || ''} onChangeText={(v) => setDetail('location', v)} />
            <View style={styles.twoCol}>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="تاريخ التصوير" ltr placeholder="2026-12-10" value={details.session_date || ''} onChangeText={(v) => setDetail('session_date', v)} />
              </View>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="وقت الحضور" ltr placeholder="18:00" value={details.arrival_time || ''} onChangeText={(v) => setDetail('arrival_time', v)} />
              </View>
            </View>
            <ThiqaInput label="مدة التصوير" placeholder="مثال: 3 ساعات" value={details.duration_hours || ''} onChangeText={(v) => setDetail('duration_hours', v)} />
          </>
        )}

        {type === 'coordination' && (
          <>
            <ThiqaInput label="المنطقة" value={details.region || ''} onChangeText={(v) => setDetail('region', v)} />
            <ThiqaInput label="مكان الموقع (القاعة / الفندق)" value={details.venue || ''} onChangeText={(v) => setDetail('venue', v)} />
            <View style={styles.twoCol}>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="تاريخ المناسبة" ltr placeholder="2026-12-10" value={details.event_date || ''} onChangeText={(v) => setDetail('event_date', v)} />
              </View>
              <View style={{ flex: 1 }}>
                <ThiqaInput label="وقت المناسبة" ltr placeholder="20:00" value={details.event_time || ''} onChangeText={(v) => setDetail('event_time', v)} />
              </View>
            </View>
          </>
        )}

        {type === 'other' && (
          <>
            <ThiqaInput label="تاريخ تنفيذ الخدمة" ltr placeholder="2026-12-10" value={details.execution_date || ''} onChangeText={(v) => setDetail('execution_date', v)} />
            <ThiqaInput label="الموقع / المنطقة" value={details.location || ''} onChangeText={(v) => setDetail('location', v)} />
          </>
        )}
      </ThiqaCard>

      {/* Section 2: Financial Details */}
      <ThiqaCard>
        <Text style={styles.sectionTitle}>2. التفاصيل المالية</Text>
        <View style={styles.twoCol}>
          <View style={{ flex: 1 }}>
            <ThiqaInput
              label="المبلغ المتفق عليه (ر.س)"
              required
              ltr
              keyboardType="decimal-pad"
              value={agreedAmount}
              onChangeText={(v) => {
                setAgreedAmount(v);
                setAmountTouched(false);
              }}
            />
          </View>
          {type === 'serviced_suites' ? (
            <View style={{ flex: 1 }}>
              <ThiqaInput
                label="مبلغ التأمين (ر.س)"
                ltr
                keyboardType="decimal-pad"
                value={depositAmount}
                onChangeText={setDepositAmount}
              />
            </View>
          ) : null}
        </View>

        <View style={styles.twoCol}>
          <View style={{ flex: 1 }}>
            <ThiqaInput
              label="المدفوع سابقاً (ر.س)"
              ltr
              keyboardType="decimal-pad"
              value={paidPreviously}
              onChangeText={setPaidPreviously}
            />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.miniLabel}>المتبقي (تلقائي)</Text>
            <View style={styles.readonlyBox}>
              <Text style={styles.readonlyText}>{formatSar(remaining)}</Text>
            </View>
          </View>
        </View>

        {/* Obsidian & Gold Hero Input: Due Now */}
        <View style={styles.dueBox}>
          <Text style={styles.dueLabel}>المبلغ المطلوب دفعه الآن في هذه الفاتورة (ر.س) *</Text>
          <TextInput
            value={amount}
            onChangeText={(v) => {
              setAmountTouched(true);
              setAmount(v);
            }}
            keyboardType="decimal-pad"
            placeholder="0.00"
            placeholderTextColor="#94a3b8"
            style={styles.dueInput}
          />
          <Text style={styles.dueHint}>
            بعد سداد العميل يُحفظ المبلغ كمبلغ معلق لحماية الطرفين، ويُضاف فوراً لرصيد محفظتك بمجرد إدخال رمز التحقق من الحضور الذي استلمه العميل على واتساب.
          </Text>
        </View>

        {type === 'serviced_suites' && (
          <View style={{ marginTop: 14 }}>
            <Text style={styles.miniLabel}>حالة سداد الحجز</Text>
            <View style={styles.chipRow}>
              {[
                { k: 'full' as const, l: 'مدفوع بالكامل' },
                { k: 'partial' as const, l: 'دفع جزئي / عربون' },
              ].map((opt) => (
                <Pressable
                  key={opt.k}
                  onPress={() => setPaymentType(opt.k)}
                  style={[styles.chip, paymentType === opt.k ? styles.chipActive : null]}
                >
                  <Text style={[styles.chipText, paymentType === opt.k ? styles.chipTextActive : null]}>
                    {opt.l}
                  </Text>
                </Pressable>
              ))}
            </View>
          </View>
        )}

        <View style={{ marginTop: 14 }}>
          <Text style={styles.miniLabel}>وسيلة الدفع المتاحة للعميل</Text>
          <View style={styles.chipRow}>
            {PAYMENT_METHODS.map((m) => (
              <Pressable
                key={m.key}
                onPress={() => setPaymentMethod(m.key)}
                style={[styles.chip, paymentMethod === m.key ? styles.chipActive : null]}
              >
                <Text style={[styles.chipText, paymentMethod === m.key ? styles.chipTextActive : null]}>
                  {m.label}
                </Text>
              </Pressable>
            ))}
          </View>
        </View>
      </ThiqaCard>

      {/* Section 3: Attachment & Notes */}
      <ThiqaCard>
        <Text style={styles.sectionTitle}>3. مرفق عرض السعر وملاحظات</Text>
        <View style={{ flexDirection: 'row', gap: 10, marginBottom: 12 }}>
          <ThiqaButton
            title="إرفاق صورة"
            icon="image-outline"
            variant="ghost"
            size="sm"
            onPress={() => pickAttachment('image')}
            style={{ flex: 1 }}
          />
          <ThiqaButton
            title="إرفاق PDF"
            icon="document-attach-outline"
            variant="ghost"
            size="sm"
            onPress={() => pickAttachment('pdf')}
            style={{ flex: 1 }}
          />
        </View>
        {attachment ? (
          <View style={styles.attachBadge}>
            <Text style={styles.attachName} numberOfLines={1}>
              {attachment.name}
            </Text>
            <Pressable onPress={() => setAttachment(null)}>
              <Ionicons name="close-circle" size={18} color={Colors.danger} />
            </Pressable>
          </View>
        ) : null}

        <ThiqaInput
          label="ملاحظات إضافية (اختياري)"
          multiline
          numberOfLines={3}
          value={notes}
          onChangeText={setNotes}
        />

        <ThiqaButton
          title="إصدار الفاتورة وتوليد رابط الدفع"
          icon="checkmark-circle-outline"
          variant="obsidian"
          size="lg"
          loading={submitting}
          onPress={handleSubmit}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  obsidianHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: Colors.obsidian,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.4)',
    padding: 14,
  },
  obsidianTitle: { fontFamily: Fonts.black, fontSize: 13.5, color: Colors.goldChampagne },
  obsidianSub: { fontFamily: Fonts.medium, fontSize: 11.5, color: '#cbd5e1', marginTop: 2 },
  sectionTitle: { fontFamily: Fonts.black, fontSize: 15, color: Colors.ink, marginBottom: 12 },
  lockDesc: {
    fontFamily: Fonts.medium,
    fontSize: 13,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 6,
    lineHeight: 20,
  },
  twoCol: { flexDirection: 'row', gap: 10 },
  miniLabel: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkSecondary, marginBottom: 6 },
  readonlyBox: {
    minHeight: 46,
    borderRadius: Radii.md,
    borderWidth: 1,
    borderColor: Colors.border,
    backgroundColor: Colors.canvasSoft,
    justifyContent: 'center',
    paddingHorizontal: 12,
  },
  readonlyText: { fontFamily: Fonts.black, fontSize: 14, color: Colors.inkSecondary },
  dueBox: {
    backgroundColor: Colors.obsidian,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.5)',
    padding: 14,
  },
  dueLabel: { fontFamily: Fonts.extraBold, fontSize: 12, color: Colors.goldChampagne, marginBottom: 8 },
  dueInput: {
    backgroundColor: 'rgba(255,255,255,0.1)',
    borderWidth: 1,
    borderColor: 'rgba(200,164,100,0.5)',
    borderRadius: Radii.md,
    color: Colors.white,
    fontFamily: Fonts.black,
    fontSize: 22,
    paddingHorizontal: 14,
    paddingVertical: 10,
    textAlign: 'left',
  },
  dueHint: { fontFamily: Fonts.medium, fontSize: 11, color: '#cbd5e1', marginTop: 8 },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: Radii.pill,
    backgroundColor: Colors.canvas,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  chipActive: { backgroundColor: Colors.emerald900, borderColor: Colors.emerald900 },
  chipText: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.inkSecondary },
  chipTextActive: { color: Colors.white },
  attachBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 10,
    borderRadius: Radii.md,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
    marginBottom: 12,
  },
  attachName: { fontFamily: Fonts.bold, fontSize: 12, color: Colors.emerald900, flex: 1 },
});
