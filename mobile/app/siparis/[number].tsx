import React, { useCallback, useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';
import { Image } from 'expo-image';
import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { get, OrderDetail } from '../../src/api';
import { useStore } from '../../src/store';
import { colors, money } from '../../src/theme';
import { Button, Card, ErrorBox, Loading, T } from '../../src/components/ui';
import { Line } from '../(tabs)/sepet';

export default function OrderScreen() {
  const { number, token } = useLocalSearchParams<{ number: string; token?: string }>();
  const { customer } = useStore();
  const [o, setO] = useState<OrderDetail | null>(null);
  const [error, setError] = useState('');
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      setError('');
      // üye kendi siparişini numarasıyla, misafir sipariş anahtarıyla görür
      setO(await get<OrderDetail>(customer ? `/me/orders/${number}` : `/orders/${token}`));
    } catch (e) {
      if (token) {
        try { setO(await get<OrderDetail>(`/orders/${token}`)); return; } catch { /* aşağıda gösterilir */ }
      }
      setError((e as Error).message);
    }
  }, [customer, number, token]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!o) return <Loading />;
  const paid = o.payment_status === 'paid';
  return (
    <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}>
      <Stack.Screen options={{ title: o.number }} />
      <Card style={{ gap: 6, borderLeftWidth: 4, borderLeftColor: paid ? colors.success : o.status === 'cancelled' ? colors.danger : colors.warning }}>
        <T weight="semibold" size={17}>{o.status_label}</T>
        {o.payment_status === 'failed' ? <T size={13} color={colors.danger}>Ödeme tamamlanamadı. Tekrar deneyebilirsiniz.</T> : null}
        {o.tracking_number ? <T size={13}>{o.carrier}: {o.tracking_number}</T> : null}
        {o.pay_url ? <Button title="Ödemeyi tamamla" onPress={async () => { await WebBrowser.openBrowserAsync(o.pay_url as string); load(); }} style={{ marginTop: 6 }} /> : null}
      </Card>
      <Card style={{ gap: 10 }}>
        {o.items.map((i, k) => (
          <View key={k} style={{ flexDirection: 'row', gap: 10 }}>
            {i.image ? <Image source={{ uri: i.image }} style={{ width: 56, height: 56, borderRadius: 8 }} contentFit="contain" /> : null}
            <View style={{ flex: 1 }}>
              <T size={13} numberOfLines={2}>{i.name}</T>
              {i.variant ? <T size={12} color={colors.muted}>{i.variant}</T> : null}
              <T size={12} color={colors.muted}>{i.qty} × {money(i.price)}</T>
            </View>
            <T weight="semibold" size={13}>{money(i.line_total)}</T>
          </View>
        ))}
      </Card>
      <Card style={{ gap: 6 }}>
        <Line label="Ürünler" value={money(o.subtotal)} />
        {o.discount > 0 ? <Line label="İndirim" value={'−' + money(o.discount)} color={colors.success} /> : null}
        <Line label="Kargo" value={o.shipping > 0 ? money(o.shipping) : 'Ücretsiz'} />
        <Line label="Toplam" value={money(o.grand_total)} bold />
        <T size={12} color={colors.muted}>{o.payment_method}{o.installments > 1 ? ` · ${o.installments} taksit` : ''}</T>
      </Card>
      {o.shipping_address.full_name ? (
        <Card style={{ gap: 2 }}>
          <T weight="semibold">Teslimat adresi</T>
          <T size={13}>{o.shipping_address.full_name} · {o.shipping_address.phone}</T>
          <T size={13} color={colors.muted}>{o.shipping_address.address} {o.shipping_address.district}/{o.shipping_address.city}</T>
        </Card>
      ) : null}
      {o.history.length > 0 && (
        <Card style={{ gap: 8 }}>
          <T weight="semibold">Sipariş geçmişi</T>
          {o.history.map((h, k) => (
            <View key={k}><T size={13} weight="medium">{h.status}</T><T size={12} color={colors.muted}>{h.date.slice(0, 16).replace('T', ' ')}{h.note ? ' · ' + h.note : ''}</T></View>
          ))}
        </Card>
      )}
      <Button title="Alışverişe devam et" variant="outline" onPress={() => router.replace('/')} style={{ marginBottom: 24 }} />
    </ScrollView>
  );
}
