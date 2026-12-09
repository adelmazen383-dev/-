import { ExpoConfig, ConfigContext } from 'expo/config';

const API_BASE_URL = process.env.EXPO_PUBLIC_API_BASE_URL || 'https://thiqa.me';
const ALLOW_EXTERNAL_SUB_CHECKOUT =
  process.env.EXPO_PUBLIC_ALLOW_EXTERNAL_SUB_CHECKOUT === 'true';

export default ({ config }: ConfigContext): ExpoConfig => ({
  ...config,
  name: 'ثقة | Thiqa',
  slug: 'thiqa-mobile',
  owner: 'mazen_adel123',
  version: '1.0.0',
  orientation: 'portrait',
  icon: './assets/icon.png',
  scheme: 'thiqa',
  userInterfaceStyle: 'light',
  ios: {
    supportsTablet: false,
    bundleIdentifier: 'me.thiqa.app',
    buildNumber: '2',
    associatedDomains: ['applinks:thiqa.me', 'applinks:www.thiqa.me'],
    config: {
      usesNonExemptEncryption: false,
    },
    infoPlist: {
      CFBundleDisplayName: 'ثقة',
      CFBundleDevelopmentRegion: 'ar',
      CFBundleLocalizations: ['ar', 'en'],
      NSFaceIDUsageDescription:
        'يستخدم تطبيق ثقة بصمة الوجه لتأمين وصولك السريع إلى حسابك وفواتيرك ومحفظتك.',
      NSCameraUsageDescription:
        'يحتاج تطبيق ثقة إلى الكاميرا لمسح رموز QR للتحقق من العقود وتصوير وثائق التوثيق والفواتير.',
      NSPhotoLibraryUsageDescription:
        'يحتاج تطبيق ثقة إلى مكتبة الصور لإرفاق وثائق التوثيق أو صور عروض الأسعار والفواتير.',
      NSPhotoLibraryAddUsageDescription:
        'يحتاج تطبيق ثقة إلى إذن حفظ الصور والمستندات المصدرة على جهازك.',
      NSAppTransportSecurity: {
        NSAllowsArbitraryLoads: false,
      },
      ITSAppUsesNonExemptEncryption: false,
    },
    privacyManifests: {
      NSPrivacyTracking: false,
      NSPrivacyTrackingDomains: [],
      NSPrivacyAccessedAPITypes: [
        {
          NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategoryUserDefaults',
          NSPrivacyAccessedAPITypeReasons: ['CA92.1'],
        },
        {
          NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategoryFileTimestamp',
          NSPrivacyAccessedAPITypeReasons: ['C617.1'],
        },
        {
          NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategorySystemBootTime',
          NSPrivacyAccessedAPITypeReasons: ['35F9.1'],
        },
        {
          NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategoryDiskSpace',
          NSPrivacyAccessedAPITypeReasons: ['E174.1'],
        },
      ],
      NSPrivacyCollectedDataTypes: [
        {
          NSPrivacyCollectedDataType: 'NSPrivacyCollectedDataTypeName',
          NSPrivacyCollectedDataTypeLinked: true,
          NSPrivacyCollectedDataTypeTracking: false,
          NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'],
        },
        {
          NSPrivacyCollectedDataType: 'NSPrivacyCollectedDataTypeEmailAddress',
          NSPrivacyCollectedDataTypeLinked: true,
          NSPrivacyCollectedDataTypeTracking: false,
          NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'],
        },
        {
          NSPrivacyCollectedDataType: 'NSPrivacyCollectedDataTypePhoneNumber',
          NSPrivacyCollectedDataTypeLinked: true,
          NSPrivacyCollectedDataTypeTracking: false,
          NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'],
        },
        {
          NSPrivacyCollectedDataType: 'NSPrivacyCollectedDataTypeUserID',
          NSPrivacyCollectedDataTypeLinked: true,
          NSPrivacyCollectedDataTypeTracking: false,
          NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'],
        },
        {
          NSPrivacyCollectedDataType: 'NSPrivacyCollectedDataTypeOtherUserContent',
          NSPrivacyCollectedDataTypeLinked: true,
          NSPrivacyCollectedDataTypeTracking: false,
          NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'],
        },
      ],
    },
  },
  android: {
    package: 'me.thiqa.app',
    versionCode: 2,
    allowBackup: false,
    softwareKeyboardLayoutMode: 'resize',
    adaptiveIcon: {
      foregroundImage: './assets/adaptive-icon.png',
      backgroundColor: '#064e3b',
    },
    permissions: [
      'CAMERA',
      'USE_BIOMETRIC',
      'USE_FINGERPRINT',
      'POST_NOTIFICATIONS',
    ],
    blockedPermissions: [
      'android.permission.RECORD_AUDIO',
      'android.permission.READ_EXTERNAL_STORAGE',
      'android.permission.WRITE_EXTERNAL_STORAGE',
      'android.permission.READ_MEDIA_IMAGES',
      'android.permission.READ_MEDIA_VIDEO',
      'android.permission.SYSTEM_ALERT_WINDOW',
      'com.google.android.gms.permission.AD_ID',
    ],
    intentFilters: [
      {
        action: 'VIEW',
        autoVerify: true,
        data: [
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/p-pay' },
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/card' },
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/verify' },
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/p-sign' },
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/sign' },
          { scheme: 'https', host: 'thiqa.me', pathPrefix: '/provider/reset-password' },
        ],
        category: ['BROWSABLE', 'DEFAULT'],
      },
    ],
  },
  web: {
    bundler: 'metro',
    favicon: './assets/favicon.png',
  },
  plugins: [
    './plugins/withThiqaAndroidSecurity',
    'expo-router',
    'expo-secure-store',
    'expo-font',
    'expo-web-browser',
    'expo-sharing',
    [
      'expo-local-authentication',
      {
        faceIDPermission:
          'يستخدم تطبيق ثقة بصمة الوجه لتأمين وصولك السريع إلى حسابك وفواتيرك.',
      },
    ],
    [
      'expo-camera',
      {
        cameraPermission:
          'يحتاج تطبيق ثقة إلى الكاميرا لمسح رمز QR للتحقق من العقود وتصوير المستندات.',
        recordAudioAndroid: false,
      },
    ],
    [
      'expo-image-picker',
      {
        photosPermission:
          'يحتاج تطبيق ثقة للوصول إلى الصور لرفع الوثائق ومرفقات الفواتير.',
        cameraPermission:
          'يحتاج تطبيق ثقة للكاميرا لالتقاط صور الوثائق ومرفقات الفواتير.',
      },
    ],
    [
      'expo-notifications',
      {
        icon: './assets/notification-icon.png',
        color: '#064e3b',
      },
    ],
    [
      'expo-splash-screen',
      {
        image: './assets/splash-icon.png',
        imageWidth: 190,
        resizeMode: 'contain',
        backgroundColor: '#064e3b',
      },
    ],
  ],
  extra: {
    apiBaseUrl: API_BASE_URL,
    allowExternalSubCheckout: ALLOW_EXTERNAL_SUB_CHECKOUT,
    supportsRTL: true,
    forcesRTL: true,
    eas: {
      projectId:
        process.env.EXPO_PUBLIC_EAS_PROJECT_ID ||
        'cbace780-de6f-4561-beec-3a86b1876b74',
    },
  },
  experiments: {
    typedRoutes: true,
  },
});
