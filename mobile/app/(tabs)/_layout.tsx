import React from 'react';
import { Tabs } from 'expo-router';
import { Text } from 'react-native';
import { useStore } from '../../src/store';
import { colors, font } from '../../src/theme';

/** Sekme simgeleri: harici simge paketi olmadan sade karakterler */
const icon = (ch: string) => ({ color }: { color: unknown }) => <Text style={{ color: String(color), fontSize: 20 }}>{ch}</Text>;

export default function TabsLayout() {
  const { cart } = useStore();
  const count = cart?.totals.count ?? 0;
  return (
    <Tabs screenOptions={{
      tabBarActiveTintColor: colors.primary, tabBarInactiveTintColor: colors.muted,
      tabBarLabelStyle: { fontFamily: font.medium, fontSize: 11 }, headerTitleStyle: { fontFamily: font.semibold, fontSize: 16, color: colors.navy },
      headerShadowVisible: false,
    }}>
      <Tabs.Screen name="index" options={{ title: 'Ana sayfa', headerShown: false, tabBarIcon: icon('⌂') }} />
      <Tabs.Screen name="kategoriler" options={{ title: 'Kategoriler', tabBarIcon: icon('☰') }} />
      <Tabs.Screen name="parca-bul" options={{ title: 'Parça bul', tabBarIcon: icon('⚙') }} />
      <Tabs.Screen name="sepet" options={{ title: 'Sepetim', tabBarIcon: icon('🛒'), tabBarBadge: count > 0 ? count : undefined, tabBarBadgeStyle: { backgroundColor: colors.primary } }} />
      <Tabs.Screen name="hesap" options={{ title: 'Hesabım', tabBarIcon: icon('👤') }} />
    </Tabs>
  );
}
