import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Dimensions, FlatList, Pressable, ScrollView, Share, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { Cart, get, post, ProductDetail } from '../../src/api';
import { useStore } from '../../src/store';
import { colors, money, radius } from '../../src/theme';
import { Button, Card, ErrorBox, Loading, Price, T } from '../../src/components/ui';
import { ProductRow } from '../../src/components/ProductGrid';

const W = Dimensions.get('window').width;

export default function ProductScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { customer, setCart } = useStore();
  const [p, setP] = useState<ProductDetail | null>(null);
  const [error, setError] = useState('');
  const [img, setImg] = useState(0);
  const [sel, setSel] = useState<Record<string, string>>({});
  const [qty, setQty] = useState(1);
  const [busy, setBusy] = useState(false);
  const [fav, setFav] = useState(false);

  const load = () => get<ProductDetail>(/^\d+$/.test(String(id)) ? `/products/${id}` : `/products/slug/${encodeURIComponent(String(id))}`)
    .then((d) => { setP(d); setFav(d.is_favorite); }).catch((e) => setError(e.message));
  useEffect(() => { load(); }, [id]);

  const variant = useMemo(() => {
    if (!p || !p.variants.length) return null;
    return p.variants.find((v) => v.active && p.options.every((o) => v.options[o.name] === sel[o.name])) ?? null;
  }, [p, sel]);

  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!p) return <Loading />;

  const needsVariant = p.variants.length > 0;
  const price = variant ? variant.price : p.price;
  const inStock = variant ? variant.in_stock : p.in_stock;

  const add = async () => {
    if (needsVariant && !variant) return Alert.alert('Seçenek', 'Lütfen bir seçenek belirleyin.');
    setBusy(true);
    try {
      setCart(await post<Cart>('/cart/items', { product_id: p.id, variant_id: variant?.id ?? 0, qty }));
      Alert.alert('Sepete eklendi', p.name, [{ text: 'Alışverişe devam' }, { text: 'Sepete git', onPress: () => router.push('/sepet') }]);
    } catch (e) {
      Alert.alert('Sepete eklenemedi', (e as Error).message);
    }
    setBusy(false);
  };

  const toggleFav = async () => {
    if (!customer) return router.push('/giris');
    try { setFav((await post<{ is_favorite: boolean }>(`/me/favorites/${p.id}`)).is_favorite); } catch (e) { Alert.alert('Favori', (e as Error).message); }
  };

  return (
    <View style={{ flex: 1 }}>
      <Stack.Screen options={{ title: p.brand || 'Ürün' }} />
      <ScrollView>
        <View style={{ backgroundColor: '#fff' }}>
          {p.images.length ? (
            <FlatList data={p.images} horizontal pagingEnabled showsHorizontalScrollIndicator={false} keyExtractor={(_, i) => String(i)}
              onMomentumScrollEnd={(e) => setImg(Math.round(e.nativeEvent.contentOffset.x / W))}
              renderItem={({ item }) => <Image source={{ uri: item.large }} style={{ width: W, height: W }} contentFit="contain" transition={150} />} />
          ) : <View style={[{ width: W, height: W * 0.7 }, st.noImg]}><T color={colors.muted}>Bu ürünün fotoğrafı yakında eklenecek.</T></View>}
          {p.images.length > 1 && <View style={st.dots}>{p.images.map((_, i) => <View key={i} style={[st.dot, i === img && st.dotOn]} />)}</View>}
          {p.discount_percent > 0 ? <View style={st.badge}><T weight="bold" size={13} color="#fff">%{p.discount_percent} indirim</T></View> : null}
        </View>

        <View style={{ padding: 16, gap: 10 }}>
          {p.brand ? <T weight="semibold" size={12} color={colors.primary}>{p.brand.toLocaleUpperCase('tr-TR')}</T> : null}
          <T weight="semibold" size={18} color={colors.navy}>{p.name}</T>
          {p.review_count > 0 ? <T size={13} color={colors.muted}>★ {p.rating.toFixed(1)} · {p.review_count} değerlendirme</T> : null}
          <Price price={price} compare={variant ? null : p.compare_price} size={22} />
          <T size={13} color={inStock ? colors.success : colors.danger} weight="medium">
            {inStock ? (p.stock != null && p.stock <= 5 && !variant ? `Stokta son ${p.stock} ürün` : 'Stokta') : 'Stokta yok'}
          </T>

          {p.options.map((o) => (
            <View key={o.id}>
              <T weight="medium" size={13} color={colors.muted} style={{ marginBottom: 6 }}>{o.name}</T>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                {o.values.map((v) => {
                  const on = sel[o.name] === v;
                  return (
                    <Pressable key={v} onPress={() => setSel({ ...sel, [o.name]: v })} style={[st.opt, on && st.optOn]}>
                      <T size={13} weight="medium" color={on ? '#fff' : colors.text}>{v}</T>
                    </Pressable>
                  );
                })}
              </View>
            </View>
          ))}

          <View style={st.qtyRow}>
            <T weight="medium">Adet</T>
            <View style={st.qty}>
              <Pressable style={st.qtyBtn} onPress={() => setQty(Math.max(1, qty - 1))} accessibilityLabel="Azalt"><T size={18}>−</T></Pressable>
              <T weight="semibold">{qty}</T>
              <Pressable style={st.qtyBtn} onPress={() => setQty(Math.min(99, qty + 1))} accessibilityLabel="Artır"><T size={18}>+</T></Pressable>
            </View>
          </View>

          <Card style={{ gap: 6 }}>
            {p.shipping_note ? <T size={13}>🚚  {p.shipping_note}</T> : null}
            <T size={13}>↺  {p.exchange_days} gün içinde uymazsa ücretsiz değişim</T>
            <T size={13}>✓  {p.warranty}</T>
          </Card>

          {p.description ? <><T weight="semibold" size={16} style={{ marginTop: 8 }}>Ürün açıklaması</T><T size={14} style={{ lineHeight: 22 }}>{p.description}</T></> : null}

          {p.specs.length > 0 && (
            <>
              <T weight="semibold" size={16} style={{ marginTop: 8 }}>Teknik özellikler</T>
              <Card style={{ padding: 0 }}>
                {p.specs.map((s, i) => (
                  <View key={i} style={[st.spec, i % 2 === 1 && { backgroundColor: colors.bg }]}>
                    <T size={13} color={colors.muted} style={{ flex: 1 }}>{s.name}</T>
                    <T size={13} weight="medium" style={{ flex: 1.3 }}>{s.value}</T>
                  </View>
                ))}
              </Card>
            </>
          )}

          <T weight="semibold" size={16} style={{ marginTop: 8 }}>Değerlendirmeler</T>
          {p.reviews.length ? p.reviews.map((r, i) => (
            <Card key={i} style={{ gap: 4 }}>
              <T weight="semibold" size={13}>{'★'.repeat(r.rating)}{'☆'.repeat(5 - r.rating)}  {r.name}</T>
              {r.title ? <T weight="medium" size={13}>{r.title}</T> : null}
              <T size={13} color={colors.muted}>{r.body}</T>
            </Card>
          )) : <T size={13} color={colors.muted}>Bu ürün için henüz değerlendirme yok.</T>}

          <View style={{ flexDirection: 'row', gap: 10 }}>
            <Button title={fav ? '♥ Favorilerde' : '♡ Favorilere ekle'} variant="outline" onPress={toggleFav} style={{ flex: 1 }} />
            <Button title="Paylaş" variant="outline" onPress={() => Share.share({ message: `${p.name} ${p.url}` })} style={{ flex: 1 }} />
          </View>
        </View>

        {p.related.length > 0 && (
          <View style={{ marginBottom: 24 }}>
            <T weight="semibold" size={16} style={{ paddingHorizontal: 16, marginBottom: 10 }}>Benzer ürünler</T>
            <ProductRow items={p.related} />
          </View>
        )}
      </ScrollView>
      <View style={st.bar}>
        <View style={{ flex: 1 }}><T size={12} color={colors.muted}>Toplam</T><T weight="bold" size={18} color={colors.navy}>{money(price * qty)}</T></View>
        <Button title={inStock ? 'Sepete ekle' : 'Stokta yok'} onPress={add} disabled={!inStock} loading={busy} style={{ flex: 1.4 }} />
      </View>
    </View>
  );
}

const st = StyleSheet.create({
  noImg: { alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg },
  dots: { flexDirection: 'row', justifyContent: 'center', gap: 6, paddingVertical: 8 },
  dot: { width: 6, height: 6, borderRadius: 3, backgroundColor: '#c5d2e6' },
  dotOn: { width: 18, backgroundColor: colors.primary },
  badge: { position: 'absolute', top: 12, left: 12, backgroundColor: colors.sale, borderRadius: 8, paddingHorizontal: 8, paddingVertical: 3 },
  opt: { paddingHorizontal: 14, paddingVertical: 9, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, backgroundColor: '#fff' },
  optOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  qtyRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  qty: { flexDirection: 'row', alignItems: 'center', gap: 14, borderWidth: 1, borderColor: colors.line, borderRadius: radius.sm, backgroundColor: '#fff', paddingHorizontal: 4 },
  qtyBtn: { width: 36, height: 36, alignItems: 'center', justifyContent: 'center' },
  spec: { flexDirection: 'row', paddingHorizontal: 14, paddingVertical: 10, gap: 10 },
  bar: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: colors.line },
});
