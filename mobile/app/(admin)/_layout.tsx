import React from 'react';
import { Redirect, Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useAuth } from '../../src/context/AuthContext';
import { Colors, Fonts } from '../../src/theme/tokens';
import type { StaffAccount } from '../../src/types/api';

export default function AdminTabsLayout() {
  const { isAuthenticated, guard, user } = useAuth();

  if (!isAuthenticated || guard !== 'web') {
    return <Redirect href="/(auth)/login" />;
  }

  const staff = user as StaffAccount;

  return (
    <Tabs
      screenOptions={{
        headerStyle: { backgroundColor: Colors.emerald900 },
        headerTintColor: Colors.white,
        headerTitleStyle: { fontFamily: Fonts.extraBold, fontSize: 16 },
        tabBarActiveTintColor: Colors.emerald700,
        tabBarInactiveTintColor: Colors.inkLight,
        tabBarLabelStyle: { fontFamily: Fonts.bold, fontSize: 11, marginBottom: 4 },
        tabBarStyle: {
          backgroundColor: Colors.white,
          borderTopColor: Colors.border,
          height: 64,
          paddingTop: 6,
        },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: 'الرئيسية',
          headerTitle: 'لوحة إدارة ثقة',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="grid-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="invoices"
        options={{
          title: 'الفواتير',
          headerTitle: 'فواتير الحجوزات (Core)',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="card-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="contracts"
        options={{
          title: 'العقود',
          headerTitle: 'العقود الإلكترونية',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="document-text-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="providers"
        options={{
          title: 'المزودون',
          headerTitle: 'إدارة مقدمي الخدمات',
          href: staff?.is_admin ? undefined : null,
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="storefront-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="more"
        options={{
          title: 'المزيد',
          headerTitle: 'الإعدادات والخدمات الإدارية',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="settings-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />

      {/* Full Website-Parity Hidden Admin Sub-Screens */}
      <Tabs.Screen name="provider/[id]" options={{ href: null, title: 'ملف مقدم الخدمة (KYC)' }} />
      <Tabs.Screen name="provider-invoices" options={{ href: null, title: 'فواتير مقدمي الخدمات' }} />
      <Tabs.Screen name="wallets" options={{ href: null, title: 'المحافظ والتسويات' }} />
      <Tabs.Screen name="clients" options={{ href: null, title: 'إدارة العملاء' }} />
      <Tabs.Screen name="users" options={{ href: null, title: 'إدارة الموظفين والمستخدمين' }} />
      <Tabs.Screen name="subscription-settings" options={{ href: null, title: 'إعدادات باقات الاشتراك' }} />
      <Tabs.Screen name="mail-settings" options={{ href: null, title: 'إعدادات البريد (SMTP)' }} />
      <Tabs.Screen name="whatsapp-settings" options={{ href: null, title: 'بوابة الواتساب والتحقق' }} />
    </Tabs>
  );
}
