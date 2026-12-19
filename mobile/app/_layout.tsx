import React from 'react';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { useFonts } from 'expo-font';
import { Poppins_400Regular } from '@expo-google-fonts/poppins/400Regular';
import { Poppins_500Medium } from '@expo-google-fonts/poppins/500Medium';
import { Poppins_600SemiBold } from '@expo-google-fonts/poppins/600SemiBold';
import { Poppins_700Bold } from '@expo-google-fonts/poppins/700Bold';
import { StoreProvider } from '../src/store';
import { Loading } from '../src/components/ui';
import { colors, font } from '../src/theme';

export default function RootLayout() {
  const [loaded] = useFonts({ Poppins_400Regular, Poppins_500Medium, Poppins_600SemiBold, Poppins_700Bold });
  if (!loaded) return <Loading />;
  return (
    <SafeAreaProvider>
      <StoreProvider>
        <StatusBar style="dark" />
        <Stack screenOptions={{
          headerTintColor: colors.navy, headerTitleStyle: { fontFamily: font.semibold, fontSize: 16 }, headerBackTitle: 'Geri',
          contentStyle: { backgroundColor: colors.bg }, headerShadowVisible: false, headerStyle: { backgroundColor: '#fff' },
        }}>
          <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
          <Stack.Screen name="urun/[id]" options={{ title: '' }} />
          <Stack.Screen name="urunler" options={{ title: 'Ürünler' }} />
          <Stack.Screen name="odeme" options={{ title: 'Siparişi tamamla' }} />
          <Stack.Screen name="siparis/[number]" options={{ title: 'Sipariş' }} />
          <Stack.Screen name="siparisler" options={{ title: 'Siparişlerim' }} />
          <Stack.Screen name="favoriler" options={{ title: 'Favorilerim' }} />
          <Stack.Screen name="giris" options={{ title: 'Giriş yap', presentation: 'modal' }} />
          <Stack.Screen name="kayit" options={{ title: 'Üye ol', presentation: 'modal' }} />
        </Stack>
      </StoreProvider>
    </SafeAreaProvider>
  );
}
