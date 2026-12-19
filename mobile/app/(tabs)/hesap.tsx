import React from 'react';
import { Linking, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import Constants from 'expo-constants';
import { useStore } from '../../src/store';
import { colors } from '../../src/theme';
import { Button, Card, T } from '../../src/components/ui';

export default function Account() {
  const { customer, config, signOut } = useStore();
  return (
    <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
      {customer ? (
        <Card>
          <T weight="semibold" size={17}>Merhaba {customer.first_name}</T>
          <T color={colors.muted} size={13}>{customer.email}</T>
          <View style={st.points}><T size={13} color={colors.primaryDark}>Süpürgeci puanın: <T weight="bold" color={colors.primaryDark}>{customer.points}</T> (1 puan = 1 TL)</T></View>
        </Card>
      ) : (
        <Card style={{ gap: 10 }}>
          <T weight="semibold" size={16}>Hesabına giriş yap</T>
          <T color={colors.muted} size={13}>Siparişlerini takip et, favorilerini kaydet, puan kazan.</T>
          <Button title="Giriş yap" onPress={() => router.push('/giris')} />
          <Button title="Üye ol" variant="outline" onPress={() => router.push('/kayit')} />
        </Card>
      )}
      <Card style={{ padding: 0 }}>
        {customer ? <Row label="Siparişlerim" onPress={() => router.push('/siparisler')} /> : null}
        {customer ? <Row label="Favorilerim" onPress={() => router.push('/favoriler')} /> : null}
        {config?.buyback_url ? <Row label="Robotunu sat" onPress={() => WebBrowser.openBrowserAsync(config.buyback_url)} /> : null}
        {config?.whatsapp ? <Row label="WhatsApp destek" onPress={() => Linking.openURL(config.whatsapp)} /> : null}
        {config?.phone ? <Row label={`Bizi arayın: ${config.phone}`} onPress={() => Linking.openURL('tel:' + config.phone.replace(/\s/g, ''))} /> : null}
      </Card>
      {config?.pages?.length ? (
        <Card style={{ padding: 0 }}>
          {config.pages.map((p) => <Row key={p.url} label={p.title} onPress={() => WebBrowser.openBrowserAsync(p.url)} />)}
        </Card>
      ) : null}
      {customer ? <Button title="Çıkış yap" variant="ghost" onPress={signOut} /> : null}
      <T size={11} color={colors.muted} style={{ textAlign: 'center' }}>Süpürgeci {Constants.expoConfig?.version ?? ''}</T>
    </ScrollView>
  );
}

function Row({ label, onPress }: { label: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [st.row, pressed && { backgroundColor: colors.bg }]}>
      <T size={15}>{label}</T><T color={colors.muted}>›</T>
    </Pressable>
  );
}

const st = StyleSheet.create({
  row: { flexDirection: 'row', justifyContent: 'space-between', padding: 16, borderBottomWidth: 1, borderBottomColor: colors.line },
  points: { marginTop: 10, backgroundColor: '#e8f0ff', borderRadius: 10, padding: 10 },
});
