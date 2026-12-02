import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Animated,
  Image,
  Platform,
  Pressable,
  StyleSheet,
  Text,
  View,
  type StyleProp,
  type ViewStyle,
} from 'react-native';

export const COLORS = {
  bg: '#F5F7FB',
  card: '#FFFFFF',
  ink: '#111827',
  muted: '#6B7280',
  border: '#E5E7EB',
  primary: '#4338CA',
  primarySoft: '#EEEDFD',
  success: '#059669',
  successSoft: '#ECFDF5',
  warning: '#D97706',
  warningSoft: '#FFFBEB',
  danger: '#DC2626',
  dangerSoft: '#FEF2F2',
  dark: '#0F172A',
  skeleton: '#E7EBF3',
};

/** Yengil soya: iOS va Android uchun bir xil ko'rinish. */
export const SHADOW = Platform.select({
  ios: { shadowColor: '#0F172A', shadowOpacity: 0.06, shadowRadius: 10, shadowOffset: { width: 0, height: 4 } },
  default: { elevation: 2 },
});

export const APP_NAME = 'BiligAI';

/** Logo va ixtiyoriy nom. */
export function BrandLogo({ size = 64, withName = false }: { size?: number; withName?: boolean }) {
  return (
    <View style={styles.brand}>
      <Image source={require('../../assets/splash-icon.png')} style={{ width: size, height: size }} accessibilityLabel={APP_NAME} />
      {withName ? (
        <Text style={[styles.brandName, { fontSize: size * 0.5 }]}>
          Bilig<Text style={styles.brandAi}>AI</Text>
        </Text>
      ) : null}
    </View>
  );
}

/** To'liq ekranli yuklanish ko'rsatkichi. */
export function Loader({ text = 'Yuklanmoqda…', brand = false }: { text?: string; brand?: boolean }) {
  return (
    <View style={styles.loader} accessibilityRole="progressbar" accessibilityLabel={text}>
      {brand ? (
        <BrandLogo size={84} />
      ) : null}
      <ActivityIndicator size="large" color={COLORS.primary} />
      <Text style={styles.loaderText}>{text}</Text>
    </View>
  );
}

/** Pulslanuvchi kulrang blok — mazmun kelguncha o'rnini egallaydi. */
export function Skeleton({ width = '100%', height = 14 }: { width?: ViewStyle['width']; height?: number }) {
  const [opacity] = useState(() => new Animated.Value(0.5));
  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 1, duration: 650, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.5, duration: 650, useNativeDriver: true }),
      ])
    );
    loop.start();
    return () => loop.stop();
  }, [opacity]);
  return <Animated.View style={[styles.skeleton, { width, height, opacity }]} />;
}

export function ListSkeleton({ count = 3 }: { count?: number }) {
  return (
    <View accessibilityRole="progressbar" accessibilityLabel="Yuklanmoqda">
      {Array.from({ length: count }, (_, i) => (
        <View key={i} style={styles.card}>
          <Skeleton width="65%" height={18} />
          <Skeleton />
          <Skeleton width="40%" />
        </View>
      ))}
    </View>
  );
}

/** Bo'sh holat: belgi, sarlavha va tushuntirish. */
export function EmptyState({ icon = '📭', title, text }: { icon?: string; title: string; text?: string }) {
  return (
    <View style={[styles.card, styles.empty]}>
      <Text style={styles.emptyIcon}>{icon}</Text>
      <Text style={styles.emptyTitle}>{title}</Text>
      {text ? <Text style={styles.emptyText}>{text}</Text> : null}
    </View>
  );
}

export function Card({
  children,
  style,
}: {
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}) {
  return <View style={[styles.card, style]}>{children}</View>;
}

export function Badge({
  label,
  tone = 'neutral',
}: {
  label: string;
  tone?: 'neutral' | 'primary' | 'success' | 'warning' | 'danger';
}) {
  const palette = {
    neutral: { bg: '#F3F4F6', fg: '#374151' },
    primary: { bg: COLORS.primarySoft, fg: COLORS.primary },
    success: { bg: COLORS.successSoft, fg: COLORS.success },
    warning: { bg: COLORS.warningSoft, fg: COLORS.warning },
    danger: { bg: COLORS.dangerSoft, fg: COLORS.danger },
  }[tone];

  return (
    <View style={[styles.badge, { backgroundColor: palette.bg }]}>
      <Text style={[styles.badgeText, { color: palette.fg }]}>{label}</Text>
    </View>
  );
}

export function Button({
  title,
  onPress,
  variant = 'primary',
  loading = false,
  disabled = false,
  style,
}: {
  title: string;
  onPress: () => void;
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost';
  loading?: boolean;
  disabled?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  const bg = {
    primary: COLORS.primary,
    secondary: COLORS.primarySoft,
    danger: COLORS.danger,
    ghost: 'transparent',
  }[variant];

  const fg = {
    primary: '#FFFFFF',
    secondary: COLORS.primary,
    danger: '#FFFFFF',
    ghost: COLORS.primary,
  }[variant];

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      style={({ pressed }) => [
        styles.button,
        { backgroundColor: bg, opacity: disabled ? 0.5 : pressed ? 0.82 : 1 },
        variant === 'ghost' && styles.buttonGhost,
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator color={fg} size="small" />
      ) : (
        <Text style={[styles.buttonText, { color: fg }]}>{title}</Text>
      )}
    </Pressable>
  );
}

export function SectionTitle({ title, right }: { title: string; right?: React.ReactNode }) {
  return (
    <View style={styles.sectionHeader}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {right}
    </View>
  );
}

export function TabBar<T extends string>({
  tabs,
  active,
  onChange,
}: {
  tabs: Array<{ key: T; label: string; icon?: string }>;
  active: T;
  onChange: (key: T) => void;
}) {
  return (
    <View style={styles.tabBar}>
      {tabs.map((t) => {
        const isActive = t.key === active;
        return (
          <Pressable
            key={t.key}
            onPress={() => onChange(t.key)}
            style={[styles.tabItem, isActive && styles.tabItemActive]}
            accessibilityRole="tab"
            accessibilityState={{ selected: isActive }}
          >
            {t.icon ? <Text style={styles.tabIcon}>{t.icon}</Text> : null}
            <Text style={[styles.tabText, isActive && styles.tabTextActive]} numberOfLines={1}>
              {t.label}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

export function formatTime(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function formatCountdown(ms: number): string {
  const totalSec = Math.max(0, Math.floor(ms / 1000));
  const h = Math.floor(totalSec / 3600);
  const m = Math.floor((totalSec % 3600) / 60);
  const s = totalSec % 60;
  const pad = (n: number) => n.toString().padStart(2, '0');
  return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: COLORS.card,
    borderRadius: 18,
    padding: 16,
    borderWidth: 1,
    borderColor: COLORS.border,
    marginBottom: 12,
    ...SHADOW,
  },
  badge: {
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 999,
    alignSelf: 'flex-start',
  },
  badgeText: {
    fontSize: 12,
    fontWeight: '600',
  },
  button: {
    borderRadius: 12,
    minHeight: 48,
    paddingVertical: 13,
    paddingHorizontal: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonGhost: {
    borderWidth: 1,
    borderColor: COLORS.border,
  },
  buttonText: {
    fontSize: 15,
    fontWeight: '600',
  },
  loader: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 14, backgroundColor: COLORS.bg, padding: 24 },
  loaderText: { fontSize: 14, color: COLORS.muted, fontWeight: '600' },
  brand: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 6 },
  brandName: { fontWeight: '800', color: COLORS.ink, letterSpacing: -0.5 },
  brandAi: { color: COLORS.primary },
  skeleton: { backgroundColor: COLORS.skeleton, borderRadius: 8, marginVertical: 5 },
  empty: { alignItems: 'center', paddingVertical: 28 },
  emptyIcon: { fontSize: 34, marginBottom: 8 },
  emptyTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, textAlign: 'center' },
  emptyText: { fontSize: 13, color: COLORS.muted, textAlign: 'center', marginTop: 6, lineHeight: 19 },
  tabIcon: { fontSize: 18, marginBottom: 2 },
  sectionHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 8,
    marginBottom: 8,
  },
  sectionTitle: {
    fontSize: 16,
    fontWeight: '700',
    color: COLORS.ink,
  },
  tabBar: {
    flexDirection: 'row',
    backgroundColor: '#FFFFFF',
    borderTopWidth: 1,
    borderTopColor: COLORS.border,
    paddingVertical: 8,
    paddingHorizontal: 8,
    gap: 6,
  },
  tabItem: {
    flex: 1,
    paddingVertical: 10,
    borderRadius: 10,
    alignItems: 'center',
  },
  tabItemActive: {
    backgroundColor: COLORS.primarySoft,
  },
  tabText: {
    fontSize: 12,
    fontWeight: '600',
    color: COLORS.muted,
  },
  tabTextActive: {
    color: COLORS.primary,
  },
});
