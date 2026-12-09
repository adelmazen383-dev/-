import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Redirect, Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useAuth } from '../../src/context/AuthContext';
import { Colors, Fonts } from '../../src/theme/tokens';
import type { ProviderAccount } from '../../src/types/api';

export default function ProviderTabsLayout() {
  const { isAuthenticated, guard, user } = useAuth();

  if (!isAuthenticated || guard !== 'provider') {
    return <Redirect href="/(auth)/login" />;
  }

  const provider = user as ProviderAccount;
  const canOperate = Boolean(provider?.can_operate);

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
          height: 66,
          paddingTop: 6,
        },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: 'الرئيسية',
          headerTitle: provider?.business_name || 'لوحة مقدم الخدمة',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="home-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="invoices/index"
        options={{
          title: 'فواتيري',
          headerTitle: 'إدارة الفواتير',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="receipt-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="invoices/create"
        options={{
          title: 'جديدة',
          headerTitle: 'إنشاء فاتورة جديدة',
          tabBarIcon: () => (
            <View
              style={[
                styles.fab,
                { backgroundColor: canOperate ? Colors.emerald600 : Colors.inkLight },
              ]}
            >
              <Ionicons
                name={canOperate ? 'add' : 'lock-closed'}
                size={canOperate ? 24 : 18}
                color={Colors.white}
              />
            </View>
          ),
        }}
      />
      <Tabs.Screen
        name="wallet"
        options={{
          title: 'المحفظة',
          headerTitle: 'محفظتي والتحويلات',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="wallet-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: 'حسابي',
          headerTitle: 'حسابي الموثّق',
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="person-circle-outline" size={size} color={typeof color === 'string' ? color : Colors.inkLight} />
          ),
        }}
      />

      {/* Hidden nested routes inside Provider stack */}
      <Tabs.Screen
        name="invoices/[id]"
        options={{ href: null, title: 'تفاصيل الفاتورة' }}
      />
      <Tabs.Screen
        name="appointments"
        options={{ href: null, title: 'مواعيدي والتذكيرات' }}
      />
      <Tabs.Screen
        name="contracts/index"
        options={{ href: null, title: 'العقود الإلكترونية' }}
      />
      <Tabs.Screen
        name="contracts/create"
        options={{ href: null, title: 'إنشاء عقد إلكتروني' }}
      />
      <Tabs.Screen
        name="contracts/[id]"
        options={{ href: null, title: 'تفاصيل العقد' }}
      />
      <Tabs.Screen
        name="subscription"
        options={{ href: null, title: 'الاشتراك والباقات' }}
      />
    </Tabs>
  );
}

const styles = StyleSheet.create({
  fab: {
    width: 44,
    height: 44,
    borderRadius: 22,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
    borderWidth: 3,
    borderColor: Colors.white,
    elevation: 4,
    shadowColor: '#064e3b',
    shadowOpacity: 0.25,
    shadowRadius: 6,
    shadowOffset: { width: 0, height: 3 },
  },
});
