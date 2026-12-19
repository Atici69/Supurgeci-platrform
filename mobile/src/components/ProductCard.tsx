import React from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { ProductCard as P } from '../api';
import { colors, radius } from '../theme';
import { Price, T } from './ui';

/** Ürün kartı: gerçek ürün fotoğrafı (yoksa sade boş alan, sahte görsel yok), marka, ad, fiyat, stok. */
export function ProductCard({ p, width }: { p: P; width?: number }) {
  return (
    <Pressable onPress={() => router.push(`/urun/${p.id}`)} style={({ pressed }) => [st.card, width ? { width } : { flex: 1 }, pressed && { opacity: 0.9 }]}
      accessibilityLabel={`${p.name}, ${p.price} TL`}>
      <View style={st.imgWrap}>
        {p.image ? <Image source={{ uri: p.image }} style={st.img} contentFit="contain" transition={150} />
          : <View style={[st.img, st.noImg]}><T size={11} color={colors.muted}>Görsel yok</T></View>}
        {p.discount_percent > 0 ? <View style={st.badge}><T weight="bold" size={11} color="#fff">%{p.discount_percent}</T></View> : null}
        {p.condition === 'used' ? <View style={[st.badge, st.used]}><T weight="semibold" size={10} color="#fff">İkinci el</T></View> : null}
      </View>
      <View style={{ padding: 10, gap: 4 }}>
        {p.brand ? <T weight="semibold" size={11} color={colors.primary} numberOfLines={1}>{p.brand.toLocaleUpperCase('tr-TR')}</T> : null}
        <T size={13} numberOfLines={2} style={{ minHeight: 36 }}>{p.name}</T>
        <Price price={p.price} compare={p.compare_price} size={15} />
        {!p.in_stock ? <T size={11} color={colors.danger}>Stokta yok</T> : null}
      </View>
    </Pressable>
  );
}

const st = StyleSheet.create({
  card: { backgroundColor: '#fff', borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, overflow: 'hidden' },
  imgWrap: { aspectRatio: 1, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: colors.line },
  img: { width: '100%', height: '100%' },
  noImg: { alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg },
  badge: { position: 'absolute', top: 8, left: 8, backgroundColor: colors.sale, borderRadius: 6, paddingHorizontal: 6, paddingVertical: 2 },
  used: { left: undefined, right: 8, backgroundColor: colors.navy },
});
