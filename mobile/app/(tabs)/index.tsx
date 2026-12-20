import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Dimensions, FlatList, Linking, Pressable, RefreshControl, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import * as WebBrowser from 'expo-web-browser';
import { get, Home } from '../../src/api';
import { useStore } from '../../src/store';
import { colors, font, money, radius } from '../../src/theme';
import { ErrorBox, Loading, T } from '../../src/components/ui';
import { ProductRow } from '../../src/components/ProductGrid';

const W = Dimensions.get('window').width;

/** Kampanya bağlantısı: sitenin ürün, kategori ve marka adresleri uygulama içinde açılır, diğerleri tarayıcıda. */
function openLink(link: string) {
  const path = link.replace(/^https?:\/\/[^/]+/, '');
  const m = path.match(/^\/(urun|kategori|marka)\/([a-z0-9-]+)/);
  if (m && m[1] === 'urun') return router.push(`/urun/${m[2]}`);
  if (m && m[1] === 'kategori') return router.push({ pathname: '/urunler', params: { category_slug: m[2] } });
  if (m && m[1] === 'marka') return router.push({ pathname: '/urunler', params: { brand_slug: m[2] } });
  if (/^https:\/\//.test(link)) return WebBrowser.openBrowserAsync(link);
}

function Countdown({ endsAt }: { endsAt: string }) {
  const [left, setLeft] = useState(() => Math.max(0, new Date(endsAt).getTime() - Date.now()));
  useEffect(() => {
    const t = setInterval(() => setLeft(Math.max(0, new Date(endsAt).getTime() - Date.now())), 1000);
    return () => clearInterval(t);
  }, [endsAt]);
  const h = Math.floor(left / 3600000), m = Math.floor((left % 3600000) / 60000), sec = Math.floor((left % 60000) / 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return <T weight="bold" size={18} color="#fff">{left > 0 ? `${pad(h)}:${pad(m)}:${pad(sec)}` : 'Fırsat bitti'}</T>;
}

export default function HomeScreen() {
  const { config } = useStore();
  const [data, setData] = useState<Home | null>(null);
  const [error, setError] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [q, setQ] = useState('');
  const [slide, setSlide] = useState(0);
  const slider = useRef<FlatList>(null);

  const load = useCallback(async () => {
    try {
      setError('');
      setData(await get<Home>('/home'));
    } catch (e) {
      setError((e as Error).message);
    }
  }, []);
  useEffect(() => { load(); }, [load]);

  // slider kendiliğinden döner
  useEffect(() => {
    const n = data?.sliders.length ?? 0;
    if (n < 2) return;
    const t = setInterval(() => setSlide((i) => {
      const next = (i + 1) % n;
      slider.current?.scrollToIndex({ index: next, animated: true });
      return next;
    }), 5000);
    return () => clearInterval(t);
  }, [data?.sliders.length]);

  // telefonda kare mobil görseller (panelde yüklenen ya da kendiliğinden hazırlanan); yoksa yatay görsel 7:3
  const square = !!data && data.sliders.length > 0 && data.sliders.every((x) => !!x.mobile_image);
  const slideH = square ? W : Math.round((W * 3) / 7);

  if (error && !data) return <SafeAreaView style={{ flex: 1 }}><ErrorBox message={error} onRetry={load} /></SafeAreaView>;
  if (!data) return <Loading />;

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: '#fff' }} edges={['top']}>
      <View style={st.top}>
        <T weight="bold" size={22} color={colors.navy}>Süpürgeci</T>
        <Pressable onPress={() => config?.whatsapp && Linking.openURL(config.whatsapp)} accessibilityLabel="WhatsApp destek">
          <T weight="semibold" size={13} color={colors.success}>WhatsApp destek</T>
        </Pressable>
      </View>
      <View style={st.searchWrap}>
        <TextInput value={q} onChangeText={setQ} placeholder="Robot süpürge, fırça, filtre ara" placeholderTextColor="#8a97aa"
          returnKeyType="search" onSubmitEditing={() => q.trim() && router.push({ pathname: '/urunler', params: { q: q.trim() } })} style={st.search} />
      </View>
      <ScrollView style={{ backgroundColor: colors.bg }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}>
        {config?.announcements?.length ? (
          <View style={st.announce}><T size={12} weight="medium" color={colors.primaryDark} numberOfLines={1}>{config.announcements.join('  •  ')}</T></View>
        ) : null}

        {data.sliders.length > 0 && (
          <View>
            <FlatList ref={slider} data={data.sliders} horizontal pagingEnabled showsHorizontalScrollIndicator={false} keyExtractor={(_, i) => String(i)}
              onMomentumScrollEnd={(e) => setSlide(Math.round(e.nativeEvent.contentOffset.x / W))}
              getItemLayout={(_, index) => ({ length: W, offset: W * index, index })}
              renderItem={({ item }) => (
                <Pressable onPress={() => item.link && openLink(item.link)} style={{ width: W }}>
                  <Image source={{ uri: square ? (item.mobile_image as string) : item.image }} style={{ width: W, height: slideH }} contentFit="cover" transition={200} accessibilityLabel={item.title || 'Kampanya'} />
                </Pressable>
              )} />
            <View style={st.dots}>{data.sliders.map((_, i) => <View key={i} style={[st.dot, i === slide && st.dotOn]} />)}</View>
          </View>
        )}

        <View style={st.trust}>
          {['Güvenli ödeme', config?.free_shipping_limit ? `${money(config.free_shipping_limit)} üzeri kargo bedava` : 'Hızlı kargo', 'Uymazsa ücretsiz değişim'].map((t) => (
            <View key={t} style={st.trustItem}><T size={11} weight="medium" color={colors.navy} style={{ textAlign: 'center' }}>{t}</T></View>
          ))}
        </View>

        {data.categories.length > 0 && (
          <>
            <T weight="semibold" size={17} style={st.h}>Kategoriler</T>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: 16, gap: 10 }}>
              {data.categories.map((c) => (
                <Pressable key={c.id} onPress={() => router.push({ pathname: '/urunler', params: { category: String(c.id), title: c.name } })} style={st.cat}>
                  {c.image ? <Image source={{ uri: c.image }} style={st.catImg} contentFit="cover" /> : <View style={[st.catImg, { backgroundColor: colors.bg }]} />}
                  <T size={12} weight="medium" numberOfLines={2} style={{ textAlign: 'center', marginTop: 6 }}>{c.name}</T>
                </Pressable>
              ))}
            </ScrollView>
          </>
        )}

        {data.deals.map((d) => (
          <Pressable key={d.product.id} onPress={() => router.push(`/urun/${d.product.id}`)} style={st.deal}>
            <View style={{ flex: 1 }}>
              <T weight="semibold" size={12} color="#cfe0ff">SAATLİK FIRSAT</T>
              <T weight="semibold" size={15} color="#fff" numberOfLines={2} style={{ marginVertical: 4 }}>{d.product.name}</T>
              <T weight="bold" size={20} color="#fff">{money(d.deal_price)}</T>
              <T size={12} color="#cfe0ff" style={{ textDecorationLine: 'line-through' }}>{money(d.original_price)}</T>
              <View style={{ marginTop: 8 }}><Countdown endsAt={d.ends_at} /></View>
              {d.stock_left != null ? <T size={12} color="#cfe0ff">Son {d.stock_left} ürün</T> : null}
            </View>
            {d.product.image ? <Image source={{ uri: d.product.image }} style={st.dealImg} contentFit="contain" /> : null}
          </Pressable>
        ))}

        {data.sections.filter((x) => x.products.length > 0).map((sec) => (
          <View key={sec.key}>
            <View style={st.hRow}>
              <T weight="semibold" size={17}>{sec.title}</T>
              <Pressable onPress={() => router.push({ pathname: '/urunler', params: sec.key === 'firsat' ? { discounted: '1', title: sec.title }
                : sec.key === 'used' ? { condition: 'used', title: sec.title } : { sort: sec.key, title: sec.title } })}>
                <T size={13} weight="medium" color={colors.primary}>Tümü</T>
              </Pressable>
            </View>
            <ProductRow items={sec.products} />
          </View>
        ))}

        {config?.buyback_url ? (
          <Pressable onPress={() => WebBrowser.openBrowserAsync(config.buyback_url)} style={st.buyback}>
            <T weight="bold" size={17} color={colors.navy}>Robotunu sat</T>
            <T size={13} color={colors.muted} style={{ marginTop: 4 }}>Kullanmadığın robot süpürgenin tahmini alım fiyatını hemen öğren.</T>
          </Pressable>
        ) : null}

        {data.brands.length > 0 && (
          <>
            <T weight="semibold" size={17} style={st.h}>Markalar</T>
            <View style={st.brands}>
              {data.brands.map((b) => (
                <Pressable key={b.id} style={st.brand} onPress={() => router.push({ pathname: '/urunler', params: { brand: String(b.id), title: b.name } })}>
                  {b.logo ? <Image source={{ uri: b.logo }} style={{ width: '80%', height: 32 }} contentFit="contain" /> : <T weight="semibold" size={13}>{b.name}</T>}
                </Pressable>
              ))}
            </View>
          </>
        )}
        <View style={{ height: 24 }} />
      </ScrollView>
    </SafeAreaView>
  );
}

const st = StyleSheet.create({
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 16, paddingTop: 6 },
  searchWrap: { paddingHorizontal: 16, paddingVertical: 10, backgroundColor: '#fff' },
  search: { height: 46, borderRadius: radius.md, backgroundColor: colors.bg, paddingHorizontal: 14, fontFamily: font.regular, fontSize: 14, borderWidth: 1, borderColor: colors.line },
  announce: { backgroundColor: '#e8f0ff', paddingVertical: 8, paddingHorizontal: 16 },
  dots: { flexDirection: 'row', justifyContent: 'center', gap: 6, marginTop: 8 },
  dot: { width: 6, height: 6, borderRadius: 3, backgroundColor: '#c5d2e6' },
  dotOn: { width: 18, backgroundColor: colors.primary },
  trust: { flexDirection: 'row', gap: 8, paddingHorizontal: 16, marginTop: 14 },
  trustItem: { flex: 1, backgroundColor: '#fff', borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, paddingVertical: 10, paddingHorizontal: 6 },
  h: { paddingHorizontal: 16, marginTop: 22, marginBottom: 10 },
  hRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 16, marginTop: 22, marginBottom: 10 },
  cat: { width: 92, alignItems: 'center' },
  catImg: { width: 92, height: 92, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.line },
  deal: { marginHorizontal: 16, marginTop: 22, borderRadius: radius.lg, padding: 16, flexDirection: 'row', gap: 12, backgroundColor: colors.primary },
  dealImg: { width: 120, height: 120, backgroundColor: '#fff', borderRadius: radius.md },
  buyback: { marginHorizontal: 16, marginTop: 22, padding: 16, borderRadius: radius.lg, backgroundColor: '#fff', borderWidth: 1, borderColor: colors.line, borderLeftWidth: 4, borderLeftColor: colors.primary },
  brands: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, paddingHorizontal: 16 },
  brand: { width: (W - 52) / 3, height: 60, backgroundColor: '#fff', borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, alignItems: 'center', justifyContent: 'center' },
});
