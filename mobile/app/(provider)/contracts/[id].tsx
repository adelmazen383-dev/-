import React from 'react';
import {
  Alert,
  Linking,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as Clipboard from 'expo-clipboard';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../../src/api/endpoints';
import { ListSkeleton } from '../../../src/components/Skeleton';
import {
  ErrorState,
  StatusBadge,
  ThiqaButton,
  ThiqaCard,
  statusTone,
} from '../../../src/components/UI';
import { Colors, Fonts, Radii } from '../../../src/theme/tokens';
import {
  extractApiError,
  formatDateTime,
  formatSar,
  openWhatsAppMessage,
  shareLink,
} from '../../../src/utils/format';

const STEPS = ['المسودة', 'أُرسل', 'توقيع المستأجر', 'توقيع المالك', 'مكتمل'];
const STEP_ORDER: Record<string, number> = {
  draft: 0,
  sent: 1,
  viewed: 1,
  signed_by_lessee: 2,
  signed: 5,
  rejected: -1,
  cancelled: -1,
};

export default function ProviderContractDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const queryClient = useQueryClient();

  const { data, isLoading, isRefetching, error, refetch } = useQuery({
    queryKey: ['provider-contract', id],
    queryFn: () => providerApi.contractShow(id!),
    enabled: Boolean(id),
  });

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['provider-contract', id] });
    queryClient.invalidateQueries({ queryKey: ['provider-contracts'] });
  };

  const sendMutation = useMutation({
    mutationFn: () => providerApi.contractSend(Number(id)),
    onSuccess: (res) => {
      refreshAll();
      Alert.alert('تم التحديث', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const regenMutation = useMutation({
    mutationFn: () => providerApi.contractRegeneratePdf(Number(id)),
    onSuccess: (res) => {
      refreshAll();
      Alert.alert('تم تحديث PDF', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  const cancelMutation = useMutation({
    mutationFn: () => providerApi.contractCancel(Number(id)),
    onSuccess: (res) => {
      refreshAll();
      Alert.alert('تم الإلغاء', res.message);
    },
    onError: (err) => Alert.alert('خطأ', extractApiError(err)),
  });

  if (isLoading) {
    return (
      <ScrollView contentContainerStyle={styles.container}>
        <ListSkeleton count={3} />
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

  const c = data.contract;
  const currentStep = STEP_ORDER[c.status] ?? 0;
  const isLessorTurn = c.next_signer_role === 'lessor';
  const targetPhone = isLessorTurn ? c.lessor_phone : c.lessee_phone;
  const targetName = isLessorTurn ? c.lessor_name : c.lessee_name;

  return (
    <ScrollView
      contentContainerStyle={styles.container}
      refreshControl={
        <RefreshControl refreshing={isRefetching} onRefresh={() => { void refetch(); }} tintColor={Colors.emerald700} />
      }
    >
      {/* Header Summary */}
      <ThiqaCard>
        <View style={styles.topRow}>
          <View>
            <Text style={styles.label}>رقم العقد</Text>
            <Text style={styles.contractNum}>{c.contract_number}</Text>
          </View>
          <StatusBadge label={c.status_label} tone={statusTone(c.status)} />
        </View>

        <View style={styles.partyBox}>
          <Text style={styles.partyRole}>الطرف الأول (المؤجر)</Text>
          <Text style={styles.partyName}>{c.lessor_name}</Text>
          <Text style={styles.partySub}>هوية: {c.lessor_national_id} · {c.lessor_phone}</Text>
        </View>

        <View style={styles.partyBox}>
          <Text style={styles.partyRole}>الطرف الثاني (المستأجر)</Text>
          <Text style={styles.partyName}>{c.lessee_name}</Text>
          <Text style={styles.partySub}>هوية: {c.lessee_national_id} · {c.lessee_phone}</Text>
        </View>

        <View style={styles.twoCol}>
          <View style={[styles.finTile, { backgroundColor: Colors.emerald50 }]}>
            <Text style={styles.label}>الإيجار</Text>
            <Text style={[styles.finVal, { color: Colors.emerald800 }]}>{formatSar(c.rent_amount)}</Text>
          </View>
          <View style={styles.finTile}>
            <Text style={styles.label}>التأمين</Text>
            <Text style={styles.finVal}>{formatSar(c.deposit_amount)}</Text>
          </View>
        </View>

        <Text style={styles.metaLine}>من: {formatDateTime(c.start_date)}</Text>
        <Text style={styles.metaLine}>إلى: {formatDateTime(c.end_date)}</Text>
        <Text style={[styles.metaLine, { marginTop: 6 }]}>العقار: {c.property_details}</Text>
      </ThiqaCard>

      {/* 5-Step Progress Tracker */}
      {currentStep >= 0 && (
        <ThiqaCard>
          <Text style={styles.cardHeading}>مراحل توثيق العقد</Text>
          <View style={styles.stepsRow}>
            {STEPS.map((lbl, idx) => {
              const done = currentStep > idx;
              const active = currentStep === idx;
              return (
                <View key={lbl} style={styles.stepCol}>
                  <View
                    style={[
                      styles.stepCircle,
                      done
                        ? { backgroundColor: Colors.emerald600 }
                        : active
                        ? { backgroundColor: Colors.emerald100, borderWidth: 2, borderColor: Colors.emerald600 }
                        : { backgroundColor: Colors.canvas },
                    ]}
                  >
                    {done ? (
                      <Ionicons name="checkmark" size={14} color={Colors.white} />
                    ) : (
                      <Text style={styles.stepIdx}>{idx + 1}</Text>
                    )}
                  </View>
                  <Text style={styles.stepLbl} numberOfLines={2}>
                    {lbl}
                  </Text>
                </View>
              );
            })}
          </View>
        </ThiqaCard>
      )}

      {/* Actions */}
      <ThiqaCard style={{ gap: 10 }}>
        <Text style={styles.cardHeading}>إجراءات العقد والتوقيع</Text>

        {!c.is_terminal && (
          <>
            {c.status === 'draft' && (
              <ThiqaButton
                title="تعديل بيانات مسودة العقد"
                icon="create-outline"
                variant="outline"
                size="sm"
                onPress={() =>
                  router.push({
                    pathname: '/(provider)/contracts/create',
                    params: { editId: String(c.id) },
                  })
                }
              />
            )}
            <ThiqaButton
              title={`إرسال رابط التوقيع لـ ${isLessorTurn ? 'المالك' : 'المستأجر'} عبر واتساب`}
              icon="logo-whatsapp"
              onPress={() => {
                if (c.status === 'draft') sendMutation.mutate();
                openWhatsAppMessage(
                  targetPhone,
                  `مرحباً ${targetName}، يرجى مراجعة وتوقيع العقد الإلكتروني رقم ${c.contract_number} عبر منصة ثقة:\n${c.sign_url}`
                );
              }}
            />
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <ThiqaButton
                title="نسخ الرابط"
                icon="copy-outline"
                variant="outline"
                size="sm"
                onPress={async () => {
                  await Clipboard.setStringAsync(c.sign_url);
                  Alert.alert('تم النسخ', 'تم نسخ رابط التوقيع الإلكتروني.');
                }}
                style={{ flex: 1 }}
              />
              <ThiqaButton
                title="توقيع مباشر الآن"
                icon="pencil-outline"
                variant="obsidian"
                size="sm"
                onPress={() => router.push(`/public/sign/provider/${c.verification_token}`)}
                style={{ flex: 1 }}
              />
            </View>
          </>
        )}

        <View style={{ flexDirection: 'row', gap: 10 }}>
          {c.signed_pdf_url ? (
            <ThiqaButton
              title="العقد الموقّع PDF"
              icon="document-text-outline"
              size="sm"
              onPress={() => Linking.openURL(c.signed_pdf_url!)}
              style={{ flex: 1 }}
            />
          ) : c.pdf_url ? (
            <ThiqaButton
              title="مسودة العقد PDF"
              icon="document-outline"
              size="sm"
              variant="outline"
              onPress={() => Linking.openURL(c.pdf_url!)}
              style={{ flex: 1 }}
            />
          ) : null}

          <ThiqaButton
            title="تحديث PDF"
            icon="refresh-outline"
            size="sm"
            variant="ghost"
            loading={regenMutation.isPending}
            onPress={() => regenMutation.mutate()}
            style={{ flex: 1 }}
          />
        </View>

        <ThiqaButton
          title="مشاركة رابط التحقق"
          icon="share-social-outline"
          variant="ghost"
          size="sm"
          onPress={() => shareLink(`عقد ${c.contract_number}`, `رابط التحقق من العقد ${c.contract_number}:`, c.verify_url)}
        />

        {!c.is_terminal && (
          <ThiqaButton
            title="إلغاء العقد"
            icon="close-circle-outline"
            variant="danger"
            size="sm"
            loading={cancelMutation.isPending}
            onPress={() =>
              Alert.alert('إلغاء العقد', 'هل أنت متأكد من إلغاء هذا العقد؟', [
                { text: 'تراجع', style: 'cancel' },
                { text: 'إلغاء العقد', style: 'destructive', onPress: () => cancelMutation.mutate() },
              ])
            }
          />
        )}
      </ThiqaCard>

      {/* Audit Logs */}
      {c.logs.length > 0 && (
        <ThiqaCard>
          <Text style={styles.cardHeading}>سجل الأحداث</Text>
          {c.logs.map((log) => (
            <View key={log.id} style={styles.logRow}>
              <Text style={styles.logEvent}>{log.event}</Text>
              <Text style={styles.logDate}>{formatDateTime(log.created_at)}</Text>
            </View>
          ))}
        </ThiqaCard>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 14, paddingBottom: 36 },
  topRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  label: { fontFamily: Fonts.bold, fontSize: 11, color: Colors.inkLight },
  contractNum: { fontFamily: Fonts.black, fontSize: 18, color: Colors.emerald800 },
  partyBox: {
    backgroundColor: Colors.canvasSoft,
    borderRadius: Radii.md,
    padding: 12,
    marginBottom: 8,
  },
  partyRole: { fontFamily: Fonts.bold, fontSize: 11, color: Colors.inkMuted },
  partyName: { fontFamily: Fonts.black, fontSize: 14, color: Colors.ink, marginTop: 2 },
  partySub: { fontFamily: Fonts.semiBold, fontSize: 11.5, color: Colors.inkMuted, marginTop: 2 },
  twoCol: { flexDirection: 'row', gap: 10, marginVertical: 10 },
  finTile: { flex: 1, backgroundColor: Colors.canvasSoft, borderRadius: Radii.md, padding: 12 },
  finVal: { fontFamily: Fonts.black, fontSize: 15.5, color: Colors.ink, marginTop: 3 },
  metaLine: { fontFamily: Fonts.semiBold, fontSize: 12.5, color: Colors.inkSecondary, marginTop: 3 },
  cardHeading: { fontFamily: Fonts.black, fontSize: 14.5, color: Colors.ink, marginBottom: 8 },
  stepsRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 4 },
  stepCol: { flex: 1, alignItems: 'center' },
  stepCircle: { width: 28, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  stepIdx: { fontFamily: Fonts.black, fontSize: 12, color: Colors.emerald900 },
  stepLbl: { fontFamily: Fonts.bold, fontSize: 10, color: Colors.inkSecondary, textAlign: 'center', marginTop: 5 },
  logRow: { paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: '#f1f5f9' },
  logEvent: { fontFamily: Fonts.bold, fontSize: 12.5, color: Colors.ink },
  logDate: { fontFamily: Fonts.medium, fontSize: 11, color: Colors.inkLight, marginTop: 2 },
});
