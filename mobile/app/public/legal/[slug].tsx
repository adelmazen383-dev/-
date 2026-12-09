import React from 'react';
import { Linking, ScrollView, StyleSheet, Text } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { API_BASE_URL } from '../../../src/api/client';
import { ThiqaButton, ThiqaCard } from '../../../src/components/UI';
import { Colors, Fonts } from '../../../src/theme/tokens';

const LEGAL_COPY: Record<string, { title: string; path: string; body: string }> = {
  terms: {
    title: 'الشروط والأحكام',
    path: '/terms',
    body: 'باستخدامك لمنصة وتطبيق ثقة (مؤسسة موقع أمر التجارية) فإنك توافق على أن جميع الفواتير والعقود الإلكترونية تخضع لأنظمة المملكة العربية السعودية، ويلتزم مقدمو الخدمات بصحة وثائقهم المرفوعة وبياناتهم البنكية.',
  },
  privacy: {
    title: 'سياسة الخصوصية',
    path: '/privacy',
    body: 'نلتزم بحماية بيانات المستخدمين ووثائق التوثيق (KYC) بتشفير كامل وتخزين خاص غير عام، ولا تتم مشاركة بيانات الدفع مع أي جهة خارج بوابات الدفع المعتمدة (Telr و Tamara).',
  },
  'refund-policy': {
    title: 'سياسة الاسترجاع والإلغاء',
    path: '/refund-policy',
    body: 'تخضع عمليات الاسترجاع والإلغاء لشروط العقد أو الخدمة المتفق عليها بين مقدم الخدمة والعميل، وللوائح بوابات الدفع الإلكترونية والأنظمة المعمول بها في المملكة العربية السعودية.',
  },
};

export default function LegalScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const doc = LEGAL_COPY[slug || 'terms'] || LEGAL_COPY.terms;

  return (
    <ScrollView contentContainerStyle={styles.container}>
      <ThiqaCard style={{ gap: 12 }}>
        <Text style={styles.title}>{doc.title}</Text>
        <Text style={styles.body}>{doc.body}</Text>
        <ThiqaButton
          title="قراءة النسخة الكاملة على thiqa.me"
          icon="open-outline"
          variant="outline"
          size="sm"
          onPress={() => Linking.openURL(`${API_BASE_URL}${doc.path}`)}
        />
      </ThiqaCard>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16 },
  title: { fontFamily: Fonts.black, fontSize: 18, color: Colors.ink },
  body: { fontFamily: Fonts.medium, fontSize: 13.5, color: Colors.inkSecondary, lineHeight: 24 },
});
