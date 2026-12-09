import React, { useMemo, useRef, useState } from 'react';
import { LayoutChangeEvent, PanResponder, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { Ionicons } from '@expo/vector-icons';
import { Colors, Fonts, Radii } from '../theme/tokens';
import { renderStrokesToPngDataUri, StrokePoint } from '../utils/signaturePng';

interface SignaturePadProps {
  onChange: (dataUri: string | null) => void;
}

export function SignaturePad({ onChange }: SignaturePadProps) {
  const [strokes, setStrokes] = useState<StrokePoint[][]>([]);
  const strokesRef = useRef<StrokePoint[][]>([]);
  const sizeRef = useRef({ width: 320, height: 180 });

  const emitPng = (nextStrokes: StrokePoint[][]) => {
    if (nextStrokes.length === 0) {
      onChange(null);
      return;
    }
    const uri = renderStrokesToPngDataUri(
      nextStrokes,
      sizeRef.current.width,
      sizeRef.current.height
    );
    onChange(uri);
  };

  const panResponder = useMemo(
    () =>
      PanResponder.create({
        onStartShouldSetPanResponder: () => true,
        onMoveShouldSetPanResponder: () => true,
        onPanResponderGrant: (evt) => {
          const { locationX, locationY } = evt.nativeEvent;
          const next = [...strokesRef.current, [{ x: locationX, y: locationY }]];
          strokesRef.current = next;
          setStrokes(next);
        },
        onPanResponderMove: (evt) => {
          const { locationX, locationY } = evt.nativeEvent;
          const current = strokesRef.current;
          if (current.length === 0) return;
          const last = current[current.length - 1];
          const updated = [...current.slice(0, -1), [...last, { x: locationX, y: locationY }]];
          strokesRef.current = updated;
          setStrokes(updated);
        },
        onPanResponderRelease: () => {
          emitPng(strokesRef.current);
        },
      }),
    []
  );

  const handleLayout = (e: LayoutChangeEvent) => {
    const { width, height } = e.nativeEvent.layout;
    if (width > 0 && height > 0) {
      sizeRef.current = { width, height };
    }
  };

  const clear = () => {
    strokesRef.current = [];
    setStrokes([]);
    onChange(null);
  };

  const toSvgPath = (pts: StrokePoint[]) => {
    if (pts.length === 0) return '';
    if (pts.length === 1) return `M ${pts[0].x} ${pts[0].y} L ${pts[0].x + 0.5} ${pts[0].y + 0.5}`;
    return pts.map((pt, i) => `${i === 0 ? 'M' : 'L'} ${pt.x.toFixed(1)} ${pt.y.toFixed(1)}`).join(' ');
  };

  return (
    <View>
      <View style={styles.header}>
        <Text style={styles.label}>ارسم توقيعك الإلكتروني داخل الإطار</Text>
        {strokes.length > 0 ? (
          <Pressable onPress={clear} style={styles.clearBtn}>
            <Ionicons name="trash-outline" size={14} color={Colors.danger} />
            <Text style={styles.clearText}>مسح التوقيع</Text>
          </Pressable>
        ) : null}
      </View>

      <View
        style={styles.canvas}
        onLayout={handleLayout}
        {...panResponder.panHandlers}
      >
        {strokes.length === 0 ? (
          <Text style={styles.placeholder}>وقّع هنا بإصبعك</Text>
        ) : null}
        <Svg style={StyleSheet.absoluteFill}>
          {strokes.map((stroke, i) => (
            <Path
              key={i}
              d={toSvgPath(stroke)}
              stroke={Colors.ink}
              strokeWidth={3}
              strokeLinecap="round"
              strokeLinejoin="round"
              fill="none"
            />
          ))}
        </Svg>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 8,
  },
  label: {
    fontFamily: Fonts.bold,
    fontSize: 12.5,
    color: Colors.inkSecondary,
  },
  clearBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: Radii.pill,
    backgroundColor: Colors.dangerBg,
  },
  clearText: {
    fontFamily: Fonts.bold,
    fontSize: 11.5,
    color: Colors.danger,
  },
  canvas: {
    height: 190,
    backgroundColor: Colors.white,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    borderColor: Colors.emerald600,
    borderRadius: Radii.lg,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  placeholder: {
    fontFamily: Fonts.semiBold,
    fontSize: 14,
    color: Colors.inkLight,
  },
});
