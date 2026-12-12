import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Image,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  TextInputProps,
  TouchableOpacity,
  View,
  ViewStyle,
} from 'react-native';
import NetInfo from '@react-native-community/netinfo';
import { Ionicons } from '@expo/vector-icons';
import * as Haptics from 'expo-haptics';
import { Colors, Fonts, Radii, Shadows, Spacing } from '../theme/tokens';

/* ── Button ── */
interface ThiqaButtonProps {
  title: string;
  onPress: () => void;
  variant?: 'emerald' | 'obsidian' | 'outline' | 'danger' | 'ghost' | 'amber';
  size?: 'sm' | 'md' | 'lg';
  loading?: boolean;
  disabled?: boolean;
  icon?: keyof typeof Ionicons.glyphMap;
  style?: ViewStyle;
}

export function ThiqaButton({
  title,
  onPress,
  variant = 'emerald',
  size = 'md',
  loading = false,
  disabled = false,
  icon,
  style,
}: ThiqaButtonProps) {
  const isDisabled = disabled || loading;

  const palette = {
    emerald: { bg: Colors.emerald900, text: Colors.white, border: Colors.emerald900 },
    obsidian: { bg: Colors.obsidian, text: Colors.goldChampagne, border: Colors.gold },
    outline: { bg: Colors.white, text: Colors.emerald900, border: Colors.borderStrong },
    danger: { bg: Colors.danger, text: Colors.white, border: Colors.danger },
    ghost: { bg: Colors.canvas, text: Colors.inkSecondary, border: Colors.border },
    amber: { bg: Colors.warningBg, text: Colors.warningText, border: Colors.warningBorder },
  }[variant];

  const padY = size === 'sm' ? 8 : size === 'lg' ? 15 : 12;
  const fontSize = size === 'sm' ? 12 : size === 'lg' ? 15 : 14;

  const handlePress = () => {
    Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light).catch(() => {});
    onPress();
  };

  return (
    <TouchableOpacity
      activeOpacity={0.82}
      onPress={handlePress}
      disabled={isDisabled}
      accessibilityRole="button"
      accessibilityLabel={title}
      style={[
        styles.button,
        {
          backgroundColor: palette.bg,
          borderColor: palette.border,
          paddingVertical: padY,
          opacity: isDisabled ? 0.55 : 1,
        },
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator size="small" color={palette.text} />
      ) : (
        <>
          {icon && <Ionicons name={icon} size={size === 'sm' ? 16 : 18} color={palette.text} />}
          <Text style={[styles.buttonText, { color: palette.text, fontSize }]}>{title}</Text>
        </>
      )}
    </TouchableOpacity>
  );
}

/* ── Elevated Card ── */
export function ThiqaCard({
  children,
  style,
}: {
  children: React.ReactNode;
  style?: ViewStyle;
}) {
  return <View style={[styles.card, style]}>{children}</View>;
}

/* ── RTL Form Input ── */
interface ThiqaInputProps extends TextInputProps {
  label: string;
  required?: boolean;
  error?: string;
  hint?: string;
  ltr?: boolean;
  rightIcon?: keyof typeof Ionicons.glyphMap;
}

export function ThiqaInput({
  label,
  required,
  error,
  hint,
  ltr,
  rightIcon,
  style,
  ...rest
}: ThiqaInputProps) {
  return (
    <View style={styles.inputWrap}>
      <Text style={styles.inputLabel}>
        {label}
        {required ? <Text style={{ color: Colors.danger }}> *</Text> : null}
      </Text>
      <View style={[styles.inputBox, error ? styles.inputBoxError : null]}>
        {rightIcon && (
          <Ionicons
            name={rightIcon}
            size={18}
            color={Colors.inkLight}
            style={{ marginEnd: 8 }}
          />
        )}
        <TextInput
          placeholderTextColor={Colors.inkLight}
          {...rest}
          style={[
            styles.inputField,
            ltr ? { textAlign: 'left', writingDirection: 'ltr' } : { textAlign: 'right' },
            style,
          ]}
        />
      </View>
      {error ? (
        <Text style={styles.inputError}>{error}</Text>
      ) : hint ? (
        <Text style={styles.inputHint}>{hint}</Text>
      ) : null}
    </View>
  );
}

/* ── Status Badge ── */
export function StatusBadge({
  label,
  tone = 'neutral',
}: {
  label: string;
  tone?: 'success' | 'warning' | 'danger' | 'info' | 'gold' | 'neutral';
}) {
  const map = {
    success: { bg: Colors.successBg, border: Colors.successBorder, text: Colors.emerald800 },
    warning: { bg: Colors.warningBg, border: Colors.warningBorder, text: Colors.warningText },
    danger: { bg: Colors.dangerBg, border: Colors.dangerBorder, text: Colors.dangerText },
    info: { bg: Colors.infoBg, border: Colors.infoBorder, text: Colors.info },
    gold: { bg: Colors.obsidian, border: Colors.gold, text: Colors.goldChampagne },
    neutral: { bg: Colors.canvas, border: Colors.border, text: Colors.inkMuted },
  }[tone];

  return (
    <View style={[styles.badge, { backgroundColor: map.bg, borderColor: map.border }]}>
      <Text style={[styles.badgeText, { color: map.text }]}>{label}</Text>
    </View>
  );
}

export function statusTone(status: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' {
  switch (status) {
    case 'paid':
    case 'signed':
    case 'active':
    case 'approved':
    case 'completed':
      return 'success';
    case 'pending':
    case 'pending_payment':
    case 'paid_pending_approval':
    case 'viewed':
    case 'signed_by_lessee':
    case 'upcoming':
      return 'warning';
    case 'failed':
    case 'rejected':
    case 'cancelled':
    case 'expired':
    case 'suspended':
      return 'danger';
    case 'sent':
    case 'partial':
      return 'info';
    default:
      return 'neutral';
  }
}

/* ── Section Header ── */
export function SectionHeader({
  title,
  actionLabel,
  onAction,
}: {
  title: string;
  actionLabel?: string;
  onAction?: () => void;
}) {
  return (
    <View style={styles.sectionHeader}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {actionLabel && onAction ? (
        <Pressable onPress={onAction} hitSlop={8}>
          <Text style={styles.sectionAction}>{actionLabel}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/* ── Metric Tile ── */
export function MetricTile({
  label,
  value,
  sub,
  accentColor = Colors.emerald700,
  onPress,
}: {
  label: string;
  value: string;
  sub?: string;
  accentColor?: string;
  onPress?: () => void;
}) {
  const Container = onPress ? TouchableOpacity : View;
  return (
    <Container
      style={styles.metricTile}
      activeOpacity={0.8}
      onPress={onPress}
    >
      <Text style={styles.metricLabel} numberOfLines={1}>
        {label}
      </Text>
      <Text style={[styles.metricValue, { color: accentColor }]} numberOfLines={1}>
        {value}
      </Text>
      {sub ? (
        <Text style={styles.metricSub} numberOfLines={1}>
          {sub}
        </Text>
      ) : null}
    </Container>
  );
}

/* ── Empty State ── */
export function EmptyState({
  icon = 'document-text-outline',
  title,
  subtitle,
  actionTitle,
  onAction,
}: {
  icon?: keyof typeof Ionicons.glyphMap;
  title: string;
  subtitle?: string;
  actionTitle?: string;
  onAction?: () => void;
}) {
  return (
    <View style={styles.emptyWrap}>
      <View style={styles.emptyIconCircle}>
        <Ionicons name={icon} size={28} color={Colors.emerald700} />
      </View>
      <Text style={styles.emptyTitle}>{title}</Text>
      {subtitle ? <Text style={styles.emptySubtitle}>{subtitle}</Text> : null}
      {actionTitle && onAction ? (
        <ThiqaButton
          title={actionTitle}
          onPress={onAction}
          size="sm"
          style={{ marginTop: 14, paddingHorizontal: 20 }}
        />
      ) : null}
    </View>
  );
}

/* ── Error State ── */
export function ErrorState({
  message,
  onRetry,
}: {
  message: string;
  onRetry?: () => void;
}) {
  return (
    <View style={styles.emptyWrap}>
      <View style={[styles.emptyIconCircle, { backgroundColor: Colors.dangerBg, borderColor: Colors.dangerBorder }]}>
        <Ionicons name="alert-circle-outline" size={28} color={Colors.danger} />
      </View>
      <Text style={styles.emptyTitle}>تعذر تحميل البيانات</Text>
      <Text style={styles.emptySubtitle}>{message}</Text>
      {onRetry ? (
        <ThiqaButton
          title="إعادة المحاولة"
          onPress={onRetry}
          variant="outline"
          size="sm"
          icon="refresh"
          style={{ marginTop: 14, paddingHorizontal: 20 }}
        />
      ) : null}
    </View>
  );
}

/* ── Network Connectivity Banner ── */
export function OfflineBanner() {
  const [isOffline, setIsOffline] = useState(false);

  useEffect(() => {
    const unsub = NetInfo.addEventListener((state) => {
      setIsOffline(state.isConnected === false);
    });
    return () => unsub();
  }, []);

  if (!isOffline) return null;

  return (
    <View style={styles.offlineBanner}>
      <Ionicons name="cloud-offline-outline" size={16} color={Colors.white} />
      <Text style={styles.offlineText}>
        لا يوجد اتصال بالإنترنت — يتم عرض آخر البيانات المحفوظة
      </Text>
    </View>
  );
}

/* ── Biometric Lock Screen Overlay ── */
export function BiometricLockOverlay({
  onUnlock,
  onLogout,
}: {
  onUnlock: () => void;
  onLogout: () => void;
}) {
  useEffect(() => {
    onUnlock();
  }, [onUnlock]);

  return (
    <View style={styles.lockOverlay}>
      <View style={styles.lockCard}>
        <Image
          source={require('../../assets/thiqa-gold-logo.png')}
          style={{ width: 72, height: 72, resizeMode: 'contain', marginBottom: 16 }}
        />
        <Text style={styles.lockTitle}>التطبيق مقفل للحماية</Text>
        <Text style={styles.lockSub}>
          أكّد هويتك بالبصمة أو الوجه للمتابعة إلى حسابك في منصة ثقة
        </Text>
        <ThiqaButton
          title="فتح القفل الآن"
          icon="finger-print"
          onPress={onUnlock}
          variant="obsidian"
          style={{ width: '100%', marginTop: 20 }}
        />
        <Pressable onPress={onLogout} style={{ marginTop: 16 }}>
          <Text style={styles.lockLogout}>تسجيل الخروج</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  button: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingHorizontal: 16,
    borderRadius: Radii.md,
    borderWidth: 1,
  },
  buttonText: {
    fontFamily: Fonts.extraBold,
  },
  card: {
    backgroundColor: Colors.surface,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: Spacing.lg,
    ...Shadows.card,
  },
  inputWrap: {
    marginBottom: 14,
  },
  inputLabel: {
    fontFamily: Fonts.bold,
    fontSize: 12.5,
    color: Colors.inkSecondary,
    marginBottom: 6,
    textAlign: 'left',
  },
  inputBox: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: Colors.white,
    borderWidth: 1.2,
    borderColor: Colors.borderStrong,
    borderRadius: Radii.md,
    paddingHorizontal: 12,
    minHeight: 46,
  },
  inputBoxError: {
    borderColor: Colors.danger,
  },
  inputField: {
    flex: 1,
    fontFamily: Fonts.semiBold,
    fontSize: 14,
    color: Colors.ink,
    paddingVertical: 10,
  },
  inputError: {
    fontFamily: Fonts.bold,
    fontSize: 11.5,
    color: Colors.danger,
    marginTop: 4,
    textAlign: 'left',
  },
  inputHint: {
    fontFamily: Fonts.medium,
    fontSize: 11,
    color: Colors.inkMuted,
    marginTop: 4,
    lineHeight: 16,
  },
  badge: {
    paddingHorizontal: 10,
    paddingVertical: 3,
    borderRadius: Radii.pill,
    borderWidth: 1,
    alignSelf: 'flex-start',
  },
  badgeText: {
    fontFamily: Fonts.extraBold,
    fontSize: 11,
  },
  sectionHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 10,
  },
  sectionTitle: {
    fontFamily: Fonts.extraBold,
    fontSize: 15,
    color: Colors.ink,
  },
  sectionAction: {
    fontFamily: Fonts.bold,
    fontSize: 12.5,
    color: Colors.emerald700,
  },
  metricTile: {
    flex: 1,
    backgroundColor: Colors.surface,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 14,
    ...Shadows.card,
  },
  metricLabel: {
    fontFamily: Fonts.bold,
    fontSize: 11.5,
    color: Colors.inkMuted,
  },
  metricValue: {
    fontFamily: Fonts.black,
    fontSize: 18,
    marginTop: 4,
  },
  metricSub: {
    fontFamily: Fonts.medium,
    fontSize: 10.5,
    color: Colors.inkLight,
    marginTop: 2,
  },
  emptyWrap: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 36,
    paddingHorizontal: 20,
    backgroundColor: Colors.surface,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
  },
  emptyIconCircle: {
    width: 56,
    height: 56,
    borderRadius: 18,
    backgroundColor: Colors.emerald50,
    borderWidth: 1,
    borderColor: Colors.emerald200,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  emptyTitle: {
    fontFamily: Fonts.extraBold,
    fontSize: 15,
    color: Colors.ink,
    textAlign: 'center',
  },
  emptySubtitle: {
    fontFamily: Fonts.medium,
    fontSize: 12.5,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 4,
    lineHeight: 20,
  },
  offlineBanner: {
    backgroundColor: Colors.danger,
    paddingVertical: 8,
    paddingHorizontal: 14,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  offlineText: {
    fontFamily: Fonts.bold,
    fontSize: 12,
    color: Colors.white,
  },
  lockOverlay: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
    backgroundColor: Colors.emerald950,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 24,
    zIndex: 999,
  },
  lockCard: {
    width: '100%',
    maxWidth: 360,
    backgroundColor: Colors.surface,
    borderRadius: Radii.xxl,
    padding: 28,
    alignItems: 'center',
    ...Shadows.elevated,
  },
  lockTitle: {
    fontFamily: Fonts.black,
    fontSize: 19,
    color: Colors.ink,
  },
  lockSub: {
    fontFamily: Fonts.medium,
    fontSize: 13,
    color: Colors.inkMuted,
    textAlign: 'center',
    marginTop: 6,
    lineHeight: 21,
  },
  lockLogout: {
    fontFamily: Fonts.bold,
    fontSize: 13,
    color: Colors.danger,
  },
});
