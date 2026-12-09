import React, { useEffect, useState } from 'react';
import { Alert, Modal, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { Ionicons } from '@expo/vector-icons';
import { publicApi } from '../../src/api/endpoints';
import { StatusBadge, ThiqaButton, ThiqaCard, ThiqaInput, statusTone } from '../../src/components/UI';
import { Colors, Fonts, Radii } from '../../src/theme/tokens';
import type { VerifiedContractResult } from '../../src/types/api';
import { extractApiError } from '../../src/utils/format';

export default function VerifyContractScreen() {
  const params = useLocalSearchParams<{ contract_number?: string }>();
  const [contractNumber, setContractNumber] = useState(params.contract_number || '');
  const [loading, setLoading] = useState(false);
  const [result, setResult] = useState<VerifiedContractResult | null>(null);
  const [scannerOpen, setScannerOpen] = useState(false);
  const [permission, requestPermission] = useCameraPermissions();

  const handleVerify = async (numOverride?: string) => {
    const target = (numOverride ?? contractNumber).trim();
    if (!target) {
      Alert.alert('تنبيه', 'يرجى إدخال رقم العقد للتحقق.');
      return;
    }
    setLoading(true);
    try {
      const res = await publicApi.verifyContract(target);
      setResult(res);
    } catch (err) {
      Alert.alert('خطأ', extractApiError(err));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (params.contract_number) {
      handleVerify(params.contract_number);
    }
  }, [params.contract_number]);

  const openQrScanner = async () => {
    if (!permission?.granted) {
      const res = await requestPermission();
      if (!res.granted) {
        Alert.alert('إذن الكاميرا', 'يرجى السماح بالوصول إلى الكاميرا لمسح رمز QR.');
        return;
      }
    }
    setScannerOpen(true);
  };

  const handleBarcodeScanned = ({ data }: { data: string }) => {
    setScannerOpen(false);
    let extracted = data.trim();
    const match = extracted.match(/contract_number=([^&]+)/i);
    if (match?.[1]) {
      extracted = decodeURIComponent(match[1]);
    }
    setContractNumber(extracted);
    handleVerify(extracted);
  };

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <ThiqaCard>
        <View style={styles.iconCircle}>
          <Ionicons name="shield-checkmark" size={28} color={Colors.emerald700} />
        </View>
        <Text style={styles.title}>التحقق الفوري من صحة العقد</Text>
        <Text style={styles.sub}>
          أدخل رقم العقد (مثل RENT-2026-000001 أو PRENT-2026-000001) أو امسح رمز الـ QR المطبوع على العقد.
        </Text>

        <ThiqaInput
          label="رقم العقد"
          ltr
          placeholder="RENT-2026-000001"
          value={contractNumber}
          onChangeText={setContractNumber}
        />

        <View style={{ flexDirection: 'row', gap: 10 }}>
          <ThiqaButton
            title="تحقق الآن"
            icon="search"
            loading={loading}
            onPress={() => handleVerify()}
            style={{ flex: 2 }}
          />
          <ThiqaButton
            title="مسح QR"
            icon="qr-code-outline"
            variant="obsidian"
            onPress={openQrScanner}
            style={{ flex: 1 }}
          />
        </View>
      </ThiqaCard>

      {result && (
        <ThiqaCard>
          {result.found && result.contract ? (
            <View style={{ gap: 10 }}>
              <View
                style={[
                  styles.validityBanner,
                  {
                    backgroundColor: result.contract.is_expired ? Colors.dangerBg : Colors.successBg,
                    borderColor: result.contract.is_expired ? Colors.dangerBorder : Colors.successBorder,
                  },
                ]}
              >
                <Ionicons
                  name={result.contract.is_expired ? 'warning' : 'checkmark-circle'}
                  size={20}
                  color={result.contract.is_expired ? Colors.danger : Colors.emerald700}
                />
                <Text
                  style={[
                    styles.validityText,
                    { color: result.contract.is_expired ? Colors.dangerText : Colors.emerald800 },
                  ]}
                >
                  {result.contract.validity_label}
                </Text>
              </View>

              <View style={{ alignItems: 'center', marginVertical: 4 }}>
                <StatusBadge
                  label={result.contract.status_label}
                  tone={statusTone(result.contract.status)}
                />
              </View>

              {[
                ['رقم العقد', result.contract.contract_number],
                ['اسم المستأجر', result.contract.lessee_masked],
                ['تاريخ الإنشاء', result.contract.created_at || '—'],
                ['تاريخ البداية', result.contract.start_date || '—'],
                ['تاريخ النهاية', result.contract.end_date || '—'],
                ['تاريخ التوقيع', result.contract.signed_at || 'لم يوقّع نهائياً بعد'],
              ].map(([k, v]) => (
                <View key={k} style={styles.infoRow}>
                  <Text style={styles.infoLbl}>{k}</Text>
                  <Text style={styles.infoVal}>{v}</Text>
                </View>
              ))}
            </View>
          ) : (
            <View style={{ alignItems: 'center', paddingVertical: 14 }}>
              <Ionicons name="close-circle" size={40} color={Colors.danger} />
              <Text style={[styles.title, { color: Colors.dangerText, marginTop: 8 }]}>
                لم يتم العثور على عقد بهذا الرقم
              </Text>
              <Text style={styles.sub}>تأكد من رقم العقد أو أعد مسح رمز الـ QR.</Text>
            </View>
          )}
        </ThiqaCard>
      )}

      {/* Native Camera QR Scanner Modal */}
      <Modal visible={scannerOpen} animationType="slide">
        <View style={{ flex: 1, backgroundColor: Colors.black }}>
          <CameraView
            style={{ flex: 1 }}
            barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
            onBarcodeScanned={handleBarcodeScanned}
          />
          <View style={styles.scannerFooter}>
            <Text style={styles.scannerHint}>وجّه الكاميرا نحو رمز QR الموجود أسفل العقد</Text>
            <ThiqaButton
              title="إغلاق الكاميرا"
              variant="danger"
              onPress={() => setScannerOpen(false)}
            />
          </View>
        </View>
      </Modal>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  iconCircle: {
    width: 56,
    height: 56,
    borderRadius: 18,
    backgroundColor: Colors.emerald50,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'center',
    marginBottom: 10,
  },
  title: { fontFamily: Fonts.black, fontSize: 18, color: Colors.ink, textAlign: 'center' },
  sub: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 4,
    marginBottom: 16,
    lineHeight: 20,
  },
  validityBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    padding: 12,
    borderRadius: Radii.md,
    borderWidth: 1,
  },
  validityText: { fontFamily: Fonts.black, fontSize: 14.5 },
  infoRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingVertical: 8,
    borderBottomWidth: 1,
    borderBottomColor: '#f1f5f9',
  },
  infoLbl: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.inkMuted },
  infoVal: { fontFamily: Fonts.extraBold, fontSize: 13, color: Colors.ink },
  scannerFooter: {
    position: 'absolute',
    bottom: 0,
    left: 0,
    right: 0,
    backgroundColor: 'rgba(6,78,59,0.92)',
    padding: 20,
    gap: 12,
  },
  scannerHint: { fontFamily: Fonts.bold, fontSize: 13.5, color: Colors.white, textAlign: 'center' },
});
