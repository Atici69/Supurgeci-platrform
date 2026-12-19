import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, TextInputProps, View, ViewStyle } from 'react-native';
import { colors, font, money, radius } from '../theme';

export function T({ children, style, weight = 'regular', size = 14, color = colors.text, numberOfLines, onPress }: {
  children: React.ReactNode; style?: object; weight?: keyof typeof font; size?: number; color?: string; numberOfLines?: number; onPress?: () => void;
}) {
  return <Text onPress={onPress} suppressHighlighting numberOfLines={numberOfLines} style={[{ fontFamily: font[weight], fontSize: size, color }, style]}>{children}</Text>;
}

export function Button({ title, onPress, variant = 'primary', disabled, loading, style }: {
  title: string; onPress: () => void; variant?: 'primary' | 'outline' | 'ghost'; disabled?: boolean; loading?: boolean; style?: ViewStyle;
}) {
  const primary = variant === 'primary';
  return (
    <Pressable accessibilityRole="button" onPress={onPress} disabled={disabled || loading}
      style={({ pressed }) => [s.btn, primary ? s.btnPrimary : variant === 'outline' ? s.btnOutline : s.btnGhost,
        (disabled || loading) && { opacity: 0.5 }, pressed && { opacity: 0.85 }, style]}>
      {loading ? <ActivityIndicator color={primary ? '#fff' : colors.primary} />
        : <T weight="semibold" size={15} color={primary ? '#fff' : colors.primary}>{title}</T>}
    </Pressable>
  );
}

export function Input(props: TextInputProps & { label: string; error?: string }) {
  const { label, error, style, ...rest } = props;
  return (
    <View style={{ marginBottom: 12 }}>
      <T weight="medium" size={13} color={colors.muted} style={{ marginBottom: 4 }}>{label}</T>
      <TextInput placeholderTextColor="#9aa6b8" {...rest} style={[s.input, error ? { borderColor: colors.danger } : null, style]} />
      {error ? <T size={12} color={colors.danger}>{error}</T> : null}
    </View>
  );
}

export function Price({ price, compare, size = 16 }: { price: number; compare?: number | null; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'baseline', flexWrap: 'wrap', gap: 6 }}>
      <T weight="bold" size={size} color={compare ? colors.sale : colors.navy}>{money(price)}</T>
      {compare ? <T size={size - 4} color={colors.muted} style={{ textDecorationLine: 'line-through' }}>{money(compare)}</T> : null}
    </View>
  );
}

export function Loading() {
  return <View style={s.center}><ActivityIndicator size="large" color={colors.primary} /></View>;
}

export function Empty({ title, text, action }: { title: string; text?: string; action?: React.ReactNode }) {
  return (
    <View style={[s.center, { padding: 32 }]}>
      <T weight="semibold" size={17} style={{ textAlign: 'center', marginBottom: 6 }}>{title}</T>
      {text ? <T color={colors.muted} style={{ textAlign: 'center', marginBottom: 16 }}>{text}</T> : null}
      {action}
    </View>
  );
}

export function ErrorBox({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return <Empty title="Bir sorun oluştu" text={message} action={onRetry ? <Button title="Tekrar dene" variant="outline" onPress={onRetry} /> : undefined} />;
}

export function Card({ children, style }: { children: React.ReactNode; style?: ViewStyle }) {
  return <View style={[s.card, style]}>{children}</View>;
}

export const s = StyleSheet.create({
  btn: { height: 50, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
  btnPrimary: { backgroundColor: colors.primary },
  btnOutline: { borderWidth: 1.5, borderColor: colors.primary, backgroundColor: '#fff' },
  btnGhost: { backgroundColor: 'transparent' },
  input: { height: 48, borderWidth: 1, borderColor: colors.line, borderRadius: radius.md, paddingHorizontal: 14, backgroundColor: '#fff',
    fontFamily: font.regular, fontSize: 15, color: colors.text },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  card: { backgroundColor: colors.card, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.line, padding: 16 },
});
