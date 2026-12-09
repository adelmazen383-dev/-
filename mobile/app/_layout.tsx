import React, { useEffect } from 'react';
import { I18nManager, StyleSheet, View } from 'react-native';
import { Stack, useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import * as SplashScreen from 'expo-splash-screen';
import * as Linking from 'expo-linking';
import * as Notifications from 'expo-notifications';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import {
  useFonts,
  Cairo_400Regular,
  Cairo_500Medium,
  Cairo_600SemiBold,
  Cairo_700Bold,
  Cairo_800ExtraBold,
  Cairo_900Black,
} from '@expo-google-fonts/cairo';
import { AuthProvider, useAuth } from '../src/context/AuthContext';
import { BiometricLockOverlay, OfflineBanner } from '../src/components/UI';
import { Colors, Fonts } from '../src/theme/tokens';

SplashScreen.preventAutoHideAsync().catch(() => {});

if (!I18nManager.isRTL) {
  I18nManager.allowRTL(true);
  I18nManager.forceRTL(true);
}

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      staleTime: 25_000,
      refetchOnReconnect: true,
    },
  },
});

function parseThiqaDeepLink(rawUrl: string): string | null {
  try {
    const parsed = Linking.parse(rawUrl);
    const path = (parsed.path || '').replace(/^\/+/, '');
    if (!path) return null;

    if (path.startsWith('p-pay/')) {
      const token = path.replace('p-pay/', '').split('/')[0];
      if (token) return `/public/pay/${token}`;
    }
    if (path.startsWith('card/')) {
      const token = path.replace('card/', '').split('/')[0];
      if (token) return `/public/card/${token}`;
    }
    if (path === 'verify' || path.startsWith('verify')) {
      const num = parsed.queryParams?.contract_number;
      return num ? `/public/verify?contract_number=${encodeURIComponent(String(num))}` : '/public/verify';
    }
    if (path.startsWith('p-sign/')) {
      const token = path.replace('p-sign/', '').split('/')[0];
      if (token) return `/public/sign/provider/${token}`;
    }
    if (path.startsWith('sign/')) {
      const token = path.replace('sign/', '').split('/')[0];
      if (token) return `/public/sign/core/${token}`;
    }
    if (path.startsWith('provider/reset-password/')) {
      const token = path.replace('provider/reset-password/', '').split('/')[0];
      if (token) return `/(auth)/reset-password?token=${encodeURIComponent(token)}&guard=provider`;
    }
    if (path.startsWith('reset-password/')) {
      const token = path.replace('reset-password/', '').split('/')[0];
      if (token) return `/(auth)/reset-password?token=${encodeURIComponent(token)}&guard=web`;
    }
    return null;
  } catch {
    return null;
  }
}

function RootNavigator() {
  const router = useRouter();
  const { isHydrating, isBiometricLocked, unlockWithBiometrics, signOut } = useAuth();

  // Handle Universal Links / App Links (`https://thiqa.me/...` and `thiqa://...`)
  useEffect(() => {
    const handleUrl = (url: string | null) => {
      if (!url) return;
      const target = parseThiqaDeepLink(url);
      if (target) {
        router.push(target as never);
      }
    };

    Linking.getInitialURL().then(handleUrl).catch(() => {});
    const sub = Linking.addEventListener('url', ({ url }) => handleUrl(url));
    return () => sub.remove();
  }, [router]);

  // Handle Push Notification taps
  useEffect(() => {
    const sub = Notifications.addNotificationResponseReceivedListener((response) => {
      const route = response.notification.request.content.data?.route;
      if (typeof route === 'string' && route.startsWith('/')) {
        router.push(route as never);
      }
    });
    return () => sub.remove();
  }, [router]);

  useEffect(() => {
    if (!isHydrating) {
      SplashScreen.hideAsync().catch(() => {});
    }
  }, [isHydrating]);

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <OfflineBanner />
      <Stack
        screenOptions={{
          headerShown: false,
          contentStyle: { backgroundColor: Colors.canvas },
          headerStyle: { backgroundColor: Colors.emerald900 },
          headerTintColor: Colors.white,
          headerTitleStyle: { fontFamily: Fonts.extraBold, fontSize: 16 },
          animation: 'slide_from_left',
        }}
      >
        <Stack.Screen name="index" />
        <Stack.Screen name="(auth)" />
        <Stack.Screen name="(provider)" />
        <Stack.Screen name="(admin)" />
        <Stack.Screen
          name="public/verify"
          options={{ headerShown: true, title: 'التحقق من صحة العقد' }}
        />
        <Stack.Screen
          name="public/pay/[token]"
          options={{ headerShown: true, title: 'سداد فاتورة إلكترونية' }}
        />
        <Stack.Screen
          name="public/card/[token]"
          options={{ headerShown: true, title: 'كارت الحجز والدفع' }}
        />
        <Stack.Screen
          name="public/sign/[type]/[token]"
          options={{ headerShown: true, title: 'التوقيع الإلكتروني على العقد' }}
        />
        <Stack.Screen
          name="public/legal/[slug]"
          options={{ headerShown: true, title: 'السياسات والشروط' }}
        />
      </Stack>

      {isBiometricLocked ? (
        <BiometricLockOverlay
          onUnlock={unlockWithBiometrics}
          onLogout={() => signOut(false)}
        />
      ) : null}
    </View>
  );
}

export default function RootLayout() {
  const [fontsLoaded] = useFonts({
    Cairo_400Regular,
    Cairo_500Medium,
    Cairo_600SemiBold,
    Cairo_700Bold,
    Cairo_800ExtraBold,
    Cairo_900Black,
  });

  if (!fontsLoaded) {
    return null;
  }

  return (
    <SafeAreaProvider>
      <QueryClientProvider client={queryClient}>
        <AuthProvider>
          <RootNavigator />
        </AuthProvider>
      </QueryClientProvider>
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: Colors.canvas,
  },
});
