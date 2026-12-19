import React, { useCallback, useState } from 'react';
import { Alert, FlatList, Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router, useFocusEffect } from 'expo-router';
import { Cart, post } from '../../src/api';
import { useStore } from '../../src/store';
import { colors, money, radius } from '../../src/theme';
import { Button, Card, Empty, Input, Loading, T } from '../../src/components/ui';

export default function CartScreen() {
  const { cart, setCart, refreshCart } = useStore();
  const [coupon, setCoupon] = useState('');
  const [busy, setBusy] = useState(false);
  useFocusEffect(useCallback(() => { refreshCart(); }, [refreshCart]));

  const run = async (fn: () => Promise<Cart>) => {
    setBusy(true);
    try { setCart(await fn()); } catch (e) { Alert.alert('Sepet', (e as Error).message); }
    setBusy(false);
  };

  if (!cart) return <Loading />;
  if (!cart.items.length) {
    return <Empty title="Sepetiniz boş" text="Robot süpürge ve yedek parçalara göz atın." action={<Button title="Alışverişe başla" onPress={() => router.push('/')} />} />;
  }
  const t = cart.totals;
  const hasProblem = cart.items.some((i) => i.problem);
  return (
    <View style={{ flex: 1 }}>
      <FlatList data={cart.items} keyExtractor={(i) => String(i.id)} contentContainerStyle={{ padding: 16, gap: 10 }}
        ListHeaderComponent={t.free_shipping_left > 0 ? (
          <View style={st.free}><T size={13} color={colors.primaryDark}>Kargonun ücretsiz olması için {money(t.free_shipping_left)} daha ekleyin.</T></View>
        ) : undefined}
        renderItem={({ item }) => (
          <Card style={{ flexDirection: 'row', gap: 12, padding: 12 }}>
            <Pressable onPress={() => router.push(`/urun/${item.product_id}`)}>
              {item.image ? <Image source={{ uri: item.image }} style={st.img} contentFit="contain" /> : <View style={[st.img, { backgroundColor: colors.bg }]} />}
            </Pressable>
            <View style={{ flex: 1, gap: 4 }}>
              <T size={13} numberOfLines={2}>{item.name}</T>
              {item.variant ? <T size={12} color={colors.muted}>{item.variant}</T> : null}
              {item.problem ? <T size={12} color={colors.danger}>{item.problem}</T> : null}
              <View style={st.qtyRow}>
                <View style={st.qty}>
                  <Pressable style={st.qtyBtn} disabled={busy} onPress={() => run(() => post<Cart>(`/cart/items/${item.id}`, { qty: item.qty - 1 }))} accessibilityLabel="Azalt"><T size={18}>−</T></Pressable>
                  <T weight="semibold">{item.qty}</T>
                  <Pressable style={st.qtyBtn} disabled={busy} onPress={() => run(() => post<Cart>(`/cart/items/${item.id}`, { qty: item.qty + 1 }))} accessibilityLabel="Artır"><T size={18}>+</T></Pressable>
                </View>
                <T weight="bold" color={colors.navy}>{money(item.line_total)}</T>
              </View>
              <Pressable onPress={() => run(() => post<Cart>(`/cart/items/${item.id}/delete`))}><T size={12} color={colors.danger}>Kaldır</T></Pressable>
            </View>
          </Card>
        )}
        ListFooterComponent={
          <View style={{ gap: 10 }}>
            <Card>
              {cart.coupon ? (
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                  <T>Kupon: <T weight="semibold">{cart.coupon}</T></T>
                  <Pressable onPress={() => run(() => post<Cart>('/cart/coupon', { code: '' }))}><T color={colors.danger} size={13}>Kaldır</T></Pressable>
                </View>
              ) : (
                <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                  <View style={{ flex: 1 }}><Input label="İndirim kuponu" value={coupon} onChangeText={setCoupon} autoCapitalize="characters" /></View>
                  <Button title="Uygula" variant="outline" disabled={!coupon.trim()} loading={busy} style={{ marginBottom: 12 }}
                    onPress={() => run(() => post<Cart>('/cart/coupon', { code: coupon.trim() }))} />
                </View>
              )}
            </Card>
            <Card style={{ gap: 6 }}>
              <Line label="Ürünler" value={money(t.subtotal)} />
              {t.discounts.map((d, i) => <Line key={i} label={d.label} value={'−' + money(d.amount)} color={colors.success} />)}
              {t.points > 0 ? <Line label="Süpürgeci puanı" value={'−' + money(t.points)} color={colors.success} /> : null}
              <Line label="Kargo" value={t.shipping > 0 ? money(t.shipping) : 'Ücretsiz'} />
              <View style={{ height: 1, backgroundColor: colors.line, marginVertical: 4 }} />
              <Line label="Toplam" value={money(t.grand_total)} bold />
            </Card>
          </View>
        } />
      <View style={st.bar}>
        <Button title="Siparişi tamamla" onPress={() => router.push('/odeme')} disabled={hasProblem} />
        {hasProblem ? <T size={12} color={colors.danger} style={{ textAlign: 'center', marginTop: 6 }}>Sepetteki sorunlu ürünleri kaldırın.</T> : null}
      </View>
    </View>
  );
}

export function Line({ label, value, bold, color }: { label: string; value: string; bold?: boolean; color?: string }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <T weight={bold ? 'semibold' : 'regular'} size={bold ? 16 : 14} color={color}>{label}</T>
      <T weight={bold ? 'bold' : 'medium'} size={bold ? 17 : 14} color={color ?? colors.navy}>{value}</T>
    </View>
  );
}

const st = StyleSheet.create({
  free: { backgroundColor: '#e8f0ff', borderRadius: radius.md, padding: 12, marginBottom: 2 },
  img: { width: 80, height: 80, borderRadius: radius.sm, backgroundColor: '#fff' },
  qtyRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 4 },
  qty: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: colors.line, borderRadius: radius.sm, paddingHorizontal: 4 },
  qtyBtn: { width: 32, height: 32, alignItems: 'center', justifyContent: 'center' },
  bar: { padding: 16, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: colors.line },
});
