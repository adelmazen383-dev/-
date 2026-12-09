import axios, { AxiosError, InternalAxiosRequestConfig } from 'axios';
import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';

export const TOKEN_STORAGE_KEY = 'thiqa_bearer_token';
export const BIOMETRIC_ENABLED_KEY = 'thiqa_biometric_lock_enabled';
export const PUSH_TOKEN_STORAGE_KEY = 'thiqa_push_token';

const extra = Constants.expoConfig?.extra as
  | { apiBaseUrl?: string; allowExternalSubCheckout?: boolean }
  | undefined;

export const API_BASE_URL = (
  extra?.apiBaseUrl ||
  process.env.EXPO_PUBLIC_API_BASE_URL ||
  'https://thiqa.me'
).replace(/\/+$/, '');

export const ALLOW_EXTERNAL_SUB_CHECKOUT = Boolean(
  extra?.allowExternalSubCheckout ??
    process.env.EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT === 'true'
);

type UnauthorizedListener = () => void;
let unauthorizedListener: UnauthorizedListener | null = null;
let cachedToken: string | null = null;

export function setUnauthorizedListener(fn: UnauthorizedListener | null): void {
  unauthorizedListener = fn;
}

export async function saveAuthToken(token: string): Promise<void> {
  cachedToken = token;
  await SecureStore.setItemAsync(TOKEN_STORAGE_KEY, token, {
    keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
  });
}

export async function getAuthToken(): Promise<string | null> {
  if (cachedToken) return cachedToken;
  const stored = await SecureStore.getItemAsync(TOKEN_STORAGE_KEY);
  cachedToken = stored;
  return stored;
}

export async function clearAuthToken(): Promise<void> {
  cachedToken = null;
  try {
    await SecureStore.deleteItemAsync(TOKEN_STORAGE_KEY);
  } catch {
    // Safe ignore if key absent
  }
}

export const apiClient = axios.create({
  baseURL: `${API_BASE_URL}/api/v1`,
  timeout: 25000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

apiClient.interceptors.request.use(async (config: InternalAxiosRequestConfig) => {
  const token = await getAuthToken();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

apiClient.interceptors.response.use(
  (response) => response,
  async (error: AxiosError) => {
    const status = error.response?.status;
    const url = error.config?.url || '';
    const isAuthEndpoint =
      url.includes('/auth/login') ||
      url.includes('/auth/register') ||
      url.includes('/auth/forgot-password') ||
      url.includes('/auth/reset-password');

    if (status === 401 && !isAuthEndpoint) {
      await clearAuthToken();
      unauthorizedListener?.();
    }

    return Promise.reject(error);
  }
);
