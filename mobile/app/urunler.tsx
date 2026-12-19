import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { Stack, useLocalSearchParams } from 'expo-router';
import { ProductCard as P, requestRaw } from '../src/api';
import { useStore } from '../src/store';
import { colors, font, radius } from '../src/theme';
import { Empty, ErrorBox, Loading, T } from '../src/components/ui';
import { GridRow, pairs } from '../src/components/ProductGrid';

type Res = P[];
export default function Products() {
  const params = useLocalSearchParams<{ q?: string; category?: string; brand?: string; sort?: string; discounted?: string; condition?: string; title?: string; category_slug?: string; brand_slug?: string }>();
  const { config } = useStore();
  const [q, setQ] = useState(params.q ?? '');
  const [sort, setSort] = useState(params.sort && params.sort !== 'used' ? params.sort : 'onerilen');
  const [inStock, setInStock] = useState(false);
  const [items, setItems] = useState<Res | null>(null);
  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);
  const [total, setTotal] = useState(0);
  const [error, setError] = useState('');
  const [more, setMore] = useState(false);

  const query = useCallback((pg: number) => {
    const qs = new URLSearchParams();
    const add = (k: string, v?: string) => { if (v) qs.set(k, v); };
    add('q', q.trim()); add('category', params.category); add('brand', params.brand); add('discounted', params.discounted);
    add('condition', params.condition); add('category_slug', params.category_slug); add('brand_slug', params.brand_slug);
    qs.set('sort', sort); qs.set('page', String(pg));
    if (inStock) qs.set('in_stock', '1');
    return `/products?${qs.toString()}`;
  }, [q, sort, inStock, params.category, params.brand, params.discounted, params.condition, params.category_slug, params.brand_slug]);

  const load = useCallback(async () => {
    setError(''); setItems(null);
    try {
      const res = await fetchPage(query(1));
      setItems(res.data); setPage(1); setPages(res.meta.pages); setTotal(res.meta.total);
    } catch (e) { setError((e as Error).message); }
  }, [query]);
  useEffect(() => { load(); }, [sort, inStock]);

  const next = async () => {
    if (more || page >= pages || !items) return;
    setMore(true);
    try {
      const res = await fetchPage(query(page + 1));
      setItems([...items, ...res.data]); setPage(page + 1);
    } catch { /* bir sonraki kaydırmada yeniden denenir */ }
    setMore(false);
  };

  const sorts = config?.sorts ?? { onerilen: 'Önerilen', 'cok-satan': 'Çok satanlar', yeni: 'En yeniler', ucuz: 'Fiyat: artan', pahali: 'Fiyat: azalan' };
  return (
    <View style={{ flex: 1 }}>
      <Stack.Screen options={{ title: params.title || (params.q ? `"${params.q}"` : 'Ürünler') }} />
      <View style={st.top}>
        <TextInput value={q} onChangeText={setQ} placeholder="Ürün ara" placeholderTextColor="#8a97aa" returnKeyType="search" onSubmitEditing={load} style={st.search} />
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingTop: 10 }}>
          {Object.entries(sorts).map(([k, label]) => <Chip key={k} label={label} on={sort === k} onPress={() => setSort(k)} />)}
          <Chip label="Stokta olanlar" on={inStock} onPress={() => setInStock(!inStock)} />
        </ScrollView>
      </View>
      {error ? <ErrorBox message={error} onRetry={load} /> : !items ? <Loading /> : (
        <FlatList data={pairs(items)} keyExtractor={(r) => String(r[0].id)} renderItem={({ item }) => <GridRow row={item} />}
          ListHeaderComponent={<T size={12} color={colors.muted} style={{ padding: 16, paddingBottom: 8 }}>{total} ürün</T>}
          ListEmptyComponent={<Empty title="Ürün bulunamadı" text="Farklı bir arama deneyin ya da WhatsApp'tan bize yazın." />}
          onEndReached={next} onEndReachedThreshold={0.5}
          ListFooterComponent={more ? <ActivityIndicator style={{ margin: 16 }} color={colors.primary} /> : <View style={{ height: 24 }} />} />
      )}
    </View>
  );
}

function fetchPage(path: string) {
  return requestRaw<{ data: P[]; meta: { page: number; pages: number; total: number } }>(path);
}

function Chip({ label, on, onPress }: { label: string; on: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={[st.chip, on && st.chipOn]}>
      <T size={12} weight="medium" color={on ? '#fff' : colors.text}>{label}</T>
    </Pressable>
  );
}

const st = StyleSheet.create({
  top: { backgroundColor: '#fff', padding: 16, paddingTop: 10, borderBottomWidth: 1, borderBottomColor: colors.line },
  search: { height: 44, borderRadius: radius.md, backgroundColor: colors.bg, paddingHorizontal: 14, fontFamily: font.regular, fontSize: 14, borderWidth: 1, borderColor: colors.line },
  chip: { paddingHorizontal: 12, paddingVertical: 7, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.line, backgroundColor: '#fff' },
  chipOn: { backgroundColor: colors.navy, borderColor: colors.navy },
});
