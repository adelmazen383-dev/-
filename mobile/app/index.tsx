import React from 'react';
import { ActivityIndicator, Image, StyleSheet, Text, View } from 'react-native';
import { Redirect } from 'expo-router';
import { useAuth } from '../src/context/AuthContext';
import { Colors, Fonts } from '../src/theme/tokens';

export default function IndexScreen() {
  const { isHydrating, isAuthenticated, guard } = useAuth();

  if (isHydrating) {
    return (
      <View style={styles.splash}>
        <Image
          source={require('../assets/thiqa-gold-logo.png')}
          style={styles.logo}
        />
        <Text style={styles.title}>منصة ثقة</Text>
        <Text style={styles.sub}>توثيق العقود وبوابة مقدمي الخدمات</Text>
        <ActivityIndicator
          size="large"
          color={Colors.goldChampagne}
          style={{ marginTop: 28 }}
        />
      </View>
    );
  }

  if (isAuthenticated && guard === 'provider') {
    return <Redirect href="/(provider)" />;
  }

  if (isAuthenticated && guard === 'web') {
    return <Redirect href="/(admin)" />;
  }

  return <Redirect href="/(auth)/welcome" />;
}

const styles = StyleSheet.create({
  splash: {
    flex: 1,
    backgroundColor: Colors.emerald900,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 24,
  },
  logo: {
    width: 112,
    height: 112,
    resizeMode: 'contain',
    marginBottom: 16,
  },
  title: {
    fontFamily: Fonts.black,
    fontSize: 28,
    color: Colors.white,
  },
  sub: {
    fontFamily: Fonts.semiBold,
    fontSize: 13.5,
    color: Colors.emerald200,
    marginTop: 4,
  },
});
