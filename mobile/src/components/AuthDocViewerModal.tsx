import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Image,
  Modal,
  Pressable,
  SafeAreaView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import * as Print from 'expo-print';
import { apiClient } from '../api/client';
import { Colors, Fonts, Radii } from '../theme/tokens';

const B64_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

function arrayBufferToBase64(buffer: ArrayBuffer): string {
  const bytes = new Uint8Array(buffer);
  let out = '';
  for (let i = 0; i < bytes.length; i += 3) {
    const b0 = bytes[i];
    const b1 = i + 1 < bytes.length ? bytes[i + 1] : 0;
    const b2 = i + 2 < bytes.length ? bytes[i + 2] : 0;
    const triplet = (b0 << 16) | (b1 << 8) | b2;
    out += B64_CHARS[(triplet >>> 18) & 0x3f];
    out += B64_CHARS[(triplet >>> 12) & 0x3f];
    out += i + 1 < bytes.length ? B64_CHARS[(triplet >>> 6) & 0x3f] : '=';
    out += i + 2 < bytes.length ? B64_CHARS[triplet & 0x3f] : '=';
  }
  return out;
}

export interface AuthDocTarget {
  label: string;
  url: string;
  isPdf?: boolean;
}

/**
 * Fetches private Laravel KYC documents & quote attachments using the Bearer token
 * and displays images inline inside a secure native modal (or prints/previews PDFs).
 */
export function AuthDocViewerModal({
  doc,
  onClose,
}: {
  doc: AuthDocTarget | null;
  onClose: () => void;
}) {
  const [loading, setLoading] = useState(false);
  const [dataUri, setDataUri] = useState<string | null>(null);
  const [mime, setMime] = useState<string>('');
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!doc) {
      setDataUri(null);
      setError(null);
      return;
    }
    let active = true;
    setLoading(true);
    setError(null);
    setDataUri(null);

    (async () => {
      try {
        const res = await apiClient.get<ArrayBuffer>(doc.url, {
          responseType: 'arraybuffer',
          timeout: 30000,
        });
        const ct = String(res.headers['content-type'] || (doc.isPdf ? 'application/pdf' : 'image/webp')).split(';')[0];
        const b64 = arrayBufferToBase64(res.data);
        if (!active) return;
        setMime(ct);
        setDataUri(`data:${ct};base64,${b64}`);
      } catch {
        if (active) setError('تعذر تحميل المستند من الخادم. يرجى المحاولة مجدداً.');
      } finally {
        if (active) setLoading(false);
      }
    })();

    return () => {
      active = false;
    };
  }, [doc]);

  return (
    <Modal visible={Boolean(doc)} animationType="slide" transparent={false} onRequestClose={onClose}>
      <SafeAreaView style={styles.root}>
        <View style={styles.header}>
          <Pressable onPress={onClose} style={styles.closeBtn}>
            <Ionicons name="close" size={24} color={Colors.white} />
          </Pressable>
          <Text style={styles.title} numberOfLines={1}>
            {doc?.label || 'معاينة المستند'}
          </Text>
          <View style={{ width: 36 }} />
        </View>

        <View style={styles.body}>
          {loading ? (
            <View style={styles.center}>
              <ActivityIndicator size="large" color={Colors.emerald400} />
              <Text style={styles.msg}>جاري تحميل المستند بشكل آمن...</Text>
            </View>
          ) : error ? (
            <View style={styles.center}>
              <Ionicons name="alert-circle-outline" size={44} color={Colors.danger} />
              <Text style={styles.msg}>{error}</Text>
            </View>
          ) : dataUri && mime.startsWith('image/') ? (
            <Image source={{ uri: dataUri }} style={styles.img} resizeMode="contain" />
          ) : dataUri ? (
            <View style={styles.center}>
              <Ionicons name="document-text-outline" size={56} color={Colors.goldChampagne} />
              <Text style={styles.msg}>تم تحميل ملف PDF الموثّق بنجاح.</Text>
              <Pressable
                style={styles.pdfBtn}
                onPress={async () => {
                  await Print.printAsync({
                    html: `<html><body style="margin:0"><embed src="${dataUri}" type="application/pdf" width="100%" height="100%"/></body></html>`,
                  }).catch(() => {});
                }}
              >
                <Text style={styles.pdfBtnTxt}>طباعة / معاينة ملف PDF</Text>
              </Pressable>
            </View>
          ) : null}
        </View>
      </SafeAreaView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: Colors.obsidian },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 14,
    paddingVertical: 12,
    backgroundColor: Colors.emerald900,
  },
  closeBtn: {
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.12)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: {
    flex: 1,
    textAlign: 'center',
    fontFamily: Fonts.black,
    fontSize: 14.5,
    color: Colors.white,
    paddingHorizontal: 8,
  },
  body: { flex: 1, padding: 14, justifyContent: 'center' },
  center: { alignItems: 'center', gap: 12, padding: 24 },
  msg: { fontFamily: Fonts.bold, fontSize: 13.5, color: Colors.white, textAlign: 'center' },
  img: { width: '100%', height: '100%', borderRadius: Radii.md },
  pdfBtn: {
    backgroundColor: Colors.emerald600,
    paddingHorizontal: 20,
    paddingVertical: 12,
    borderRadius: Radii.md,
    marginTop: 8,
  },
  pdfBtnTxt: { fontFamily: Fonts.extraBold, fontSize: 13.5, color: Colors.white },
});
