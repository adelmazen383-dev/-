import React, { useEffect, useRef } from 'react';
import { Animated, DimensionValue, StyleSheet, View, ViewStyle } from 'react-native';
import { Colors, Radii } from '../theme/tokens';

export function SkeletonBox({
  width = '100%',
  height = 16,
  radius = 8,
  style,
}: {
  width?: DimensionValue;
  height?: number;
  radius?: number;
  style?: ViewStyle;
}) {
  const opacity = useRef(new Animated.Value(0.45)).current;

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, {
          toValue: 0.95,
          duration: 700,
          useNativeDriver: true,
        }),
        Animated.timing(opacity, {
          toValue: 0.45,
          duration: 700,
          useNativeDriver: true,
        }),
      ])
    );
    loop.start();
    return () => loop.stop();
  }, [opacity]);

  return (
    <Animated.View
      style={[
        {
          width,
          height,
          borderRadius: radius,
          backgroundColor: '#e2e8f0',
          opacity,
        },
        style,
      ]}
    />
  );
}

export function DashboardSkeleton() {
  return (
    <View style={styles.wrap}>
      <SkeletonBox height={110} radius={Radii.xl} />
      <View style={styles.grid}>
        <SkeletonBox width="48%" height={86} radius={Radii.lg} />
        <SkeletonBox width="48%" height={86} radius={Radii.lg} />
        <SkeletonBox width="48%" height={86} radius={Radii.lg} />
        <SkeletonBox width="48%" height={86} radius={Radii.lg} />
      </View>
      <SkeletonBox height={180} radius={Radii.lg} />
      <SkeletonBox height={140} radius={Radii.lg} />
    </View>
  );
}

export function ListSkeleton({ count = 5 }: { count?: number }) {
  return (
    <View style={styles.wrap}>
      {Array.from({ length: count }).map((_, i) => (
        <View key={i} style={styles.listRow}>
          <View style={{ flex: 1, gap: 8 }}>
            <SkeletonBox width="45%" height={14} />
            <SkeletonBox width="75%" height={16} />
            <SkeletonBox width="35%" height={11} />
          </View>
          <SkeletonBox width={78} height={24} radius={Radii.pill} />
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    gap: 14,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    gap: 12,
  },
  listRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: Colors.surface,
    borderRadius: Radii.lg,
    borderWidth: 1,
    borderColor: Colors.border,
    padding: 16,
    gap: 12,
  },
});
