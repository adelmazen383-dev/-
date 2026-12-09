import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { AppState, Platform } from 'react-native';
import * as Device from 'expo-device';
import * as LocalAuthentication from 'expo-local-authentication';
import * as Notifications from 'expo-notifications';
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';
import {
  BIOMETRIC_ENABLED_KEY,
  PUSH_TOKEN_STORAGE_KEY,
  clearAuthToken,
  getAuthToken,
  saveAuthToken,
  setUnauthorizedListener,
} from '../api/client';
import { authApi } from '../api/endpoints';
import type { AuthUser, GuardType, LoginResponse } from '../types/api';

interface AuthContextValue {
  isHydrating: boolean;
  isAuthenticated: boolean;
  guard: GuardType | null;
  user: AuthUser | null;
  biometricAvailable: boolean;
  biometricEnabled: boolean;
  isBiometricLocked: boolean;
  signInWithResponse: (res: LoginResponse) => Promise<void>;
  refreshUser: () => Promise<void>;
  signOut: (allDevices?: boolean) => Promise<void>;
  deleteAccount: (currentPassword: string) => Promise<{ deleted: boolean; mode: 'purged' | 'anonymized'; message: string }>;
  toggleBiometricLock: (enable: boolean) => Promise<boolean>;
  unlockWithBiometrics: () => Promise<boolean>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowAlert: true,
    shouldPlaySound: true,
    shouldSetBadge: true,
    shouldShowBanner: true,
    shouldShowList: true,
  }),
});

async function registerForPushNotificationsAsync(): Promise<string | null> {
  if (!Device.isDevice || Platform.OS === 'web') return null;

  try {
    const { status: existing } = await Notifications.getPermissionsAsync();
    let finalStatus = existing;
    if (existing !== 'granted') {
      const { status } = await Notifications.requestPermissionsAsync();
      finalStatus = status;
    }
    if (finalStatus !== 'granted') return null;

    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', {
        name: 'تنبيهات ثقة',
        importance: Notifications.AndroidImportance.MAX,
        vibrationPattern: [0, 250, 250, 250],
        lightColor: '#064e3b',
      });
    }

    const projectId =
      (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas
        ?.projectId || Constants.easConfig?.projectId;
    if (!projectId) return null;

    const tokenObj = await Notifications.getExpoPushTokenAsync({ projectId });
    return tokenObj.data;
  } catch {
    return null;
  }
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [isHydrating, setIsHydrating] = useState(true);
  const [guard, setGuard] = useState<GuardType | null>(null);
  const [user, setUser] = useState<AuthUser | null>(null);
  const [biometricAvailable, setBiometricAvailable] = useState(false);
  const [biometricEnabled, setBiometricEnabled] = useState(false);
  const [isBiometricLocked, setIsBiometricLocked] = useState(false);

  const syncPushToken = useCallback(async () => {
    if (Platform.OS !== 'ios' && Platform.OS !== 'android') return;
    const token = await registerForPushNotificationsAsync();
    if (!token) return;
    try {
      await SecureStore.setItemAsync(PUSH_TOKEN_STORAGE_KEY, token);
      await authApi.registerPushToken({
        token,
        platform: Platform.OS,
        device_name: Device.modelName || Device.deviceName || 'Thiqa Device',
      });
    } catch {
      // Non-fatal
    }
  }, []);

  const clearSessionState = useCallback(() => {
    setGuard(null);
    setUser(null);
    setIsBiometricLocked(false);
  }, []);

  useEffect(() => {
    setUnauthorizedListener(() => {
      clearSessionState();
    });
    return () => setUnauthorizedListener(null);
  }, [clearSessionState]);

  useEffect(() => {
    let mounted = true;
    (async () => {
      try {
        const hasHardware = await LocalAuthentication.hasHardwareAsync();
        const isEnrolled = hasHardware && (await LocalAuthentication.isEnrolledAsync());
        if (mounted) setBiometricAvailable(isEnrolled);

        const bioSetting = await SecureStore.getItemAsync(BIOMETRIC_ENABLED_KEY);
        const shouldLock = isEnrolled && bioSetting === '1';
        if (mounted) setBiometricEnabled(shouldLock);

        const token = await getAuthToken();
        if (token) {
          const meRes = await authApi.me();
          if (mounted) {
            setGuard(meRes.guard);
            setUser(meRes.user);
            if (shouldLock) setIsBiometricLocked(true);
            syncPushToken();
          }
        }
      } catch {
        await clearAuthToken();
        if (mounted) clearSessionState();
      } finally {
        if (mounted) setIsHydrating(false);
      }
    })();

    return () => {
      mounted = false;
    };
  }, [clearSessionState, syncPushToken]);

  // Re-lock on background resume if biometric lock enabled
  useEffect(() => {
    if (!biometricEnabled || !user) return;
    let lastBg = 0;
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'background') {
        lastBg = Date.now();
      } else if (state === 'active' && lastBg > 0 && Date.now() - lastBg > 60_000) {
        setIsBiometricLocked(true);
      }
    });
    return () => sub.remove();
  }, [biometricEnabled, user]);

  const signInWithResponse = useCallback(
    async (res: LoginResponse) => {
      await saveAuthToken(res.token);
      setGuard(res.guard);
      setUser(res.user);
      setIsBiometricLocked(false);
      syncPushToken();
    },
    [syncPushToken]
  );

  const refreshUser = useCallback(async () => {
    const meRes = await authApi.me();
    setGuard(meRes.guard);
    setUser(meRes.user);
  }, []);

  const signOut = useCallback(
    async (allDevices = false) => {
      try {
        const pushToken = await SecureStore.getItemAsync(PUSH_TOKEN_STORAGE_KEY);
        if (allDevices) {
          await authApi.logoutAll();
        } else {
          await authApi.logout(pushToken);
        }
      } catch {
        // Proceed with local token cleanup even if offline
      } finally {
        await clearAuthToken();
        clearSessionState();
      }
    },
    [clearSessionState]
  );

  const deleteAccount = useCallback(
    async (currentPassword: string) => {
      const res = await authApi.deleteAccount(currentPassword);
      await clearAuthToken();
      await SecureStore.deleteItemAsync(BIOMETRIC_ENABLED_KEY).catch(() => {});
      await SecureStore.deleteItemAsync(PUSH_TOKEN_STORAGE_KEY).catch(() => {});
      clearSessionState();
      return res;
    },
    [clearSessionState]
  );

  const unlockWithBiometrics = useCallback(async (): Promise<boolean> => {
    const res = await LocalAuthentication.authenticateAsync({
      promptMessage: 'تأكيد الهوية للدخول إلى منصة ثقة',
      cancelLabel: 'إلغاء',
      fallbackLabel: 'استخدام رمز الجهاز',
    });
    if (res.success) {
      setIsBiometricLocked(false);
      return true;
    }
    return false;
  }, []);

  const toggleBiometricLock = useCallback(
    async (enable: boolean): Promise<boolean> => {
      if (!biometricAvailable) return false;
      if (enable) {
        const authRes = await LocalAuthentication.authenticateAsync({
          promptMessage: 'تفعيل القفل بالبصمة لتطبيق ثقة',
          cancelLabel: 'إلغاء',
        });
        if (!authRes.success) return false;
        await SecureStore.setItemAsync(BIOMETRIC_ENABLED_KEY, '1');
        setBiometricEnabled(true);
        return true;
      }
      await SecureStore.deleteItemAsync(BIOMETRIC_ENABLED_KEY);
      setBiometricEnabled(false);
      setIsBiometricLocked(false);
      return true;
    },
    [biometricAvailable]
  );

  return (
    <AuthContext.Provider
      value={{
        isHydrating,
        isAuthenticated: Boolean(user && guard),
        guard,
        user,
        biometricAvailable,
        biometricEnabled,
        isBiometricLocked,
        signInWithResponse,
        refreshUser,
        signOut,
        deleteAccount,
        toggleBiometricLock,
        unlockWithBiometrics,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
