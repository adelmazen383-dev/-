import React from 'react';
import { Stack } from 'expo-router';
import { Colors, Fonts } from '../../src/theme/tokens';

export default function AuthLayout() {
  return (
    <Stack
      screenOptions={{
        headerStyle: { backgroundColor: Colors.emerald900 },
        headerTintColor: Colors.white,
        headerTitleStyle: { fontFamily: Fonts.extraBold, fontSize: 16 },
        contentStyle: { backgroundColor: Colors.canvas },
      }}
    >
      <Stack.Screen name="welcome" options={{ headerShown: false }} />
      <Stack.Screen name="login" options={{ title: 'تسجيل الدخول' }} />
      <Stack.Screen name="register" options={{ title: 'تسجيل مقدم خدمة جديد' }} />
      <Stack.Screen name="forgot-password" options={{ title: 'استعادة كلمة المرور' }} />
      <Stack.Screen name="reset-password" options={{ title: 'تعيين كلمة مرور جديدة' }} />
    </Stack>
  );
}
