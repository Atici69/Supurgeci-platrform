import React, { useEffect, useState } from 'react';
import { FlatList, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { get, ProductCard as P } from '../../src/api';
import { colors, radius } from '../../src/theme';
import { Button, Empty, ErrorBox, Loading, T } from '../../src/components/ui';
import { GridRow, pairs } from '../../src/components/ProductGrid';

type Item = { id: number; name: string };

/** Robotunuza uygun parçaları bulun: marka > model > uyumlu ürünler */
export default function Finder() {
  const [brands, setBrands] = useState<Item[] | null>(null);
  const [models, setModels] = useState<Item[]>([]);
  const [brand, setBrand] = useState<Item | null>(null);
  const [model, setModel] = useState<Item | null>(null);
  const [products, setProducts] = useState<P[] | null>(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const loadBrands = () => get<Item[]>('/finder/brands').then(setBrands).catch((e) => setError(e.message));
  useEffect(() => { loadBrands(); }, []);

  const pickBrand = async (b: Item) => {
    setBrand(b); setModel(null); setProducts(null); setModels([]);
    try { setModels(await get<Item[]>(`/finder/brands/${b.id}/models`)); } catch (e) { setError((e as Error).message); }
  };
  const find = async () => {
    if (!model) return;
    setBusy(true);
    try { setProducts(await get<P[]>(`/finder/models/${model.id}/products`)); } catch (e) { setError((e as Error).message); }
    setBusy(false);
  };

  if (error && !brands) return <ErrorBox message={error} onRetry={loadBrands} />;
  if (!brands) return <Loading />;

  const header = (
    <View style={{ padding: 16 }}>
      <T weight="bold" size={18} color={colors.navy}>Robotunuza uygun parçaları bulun</T>
      <T color={colors.muted} style={{ marginTop: 4, marginBottom: 14 }}>Markanızı ve modelinizi seçin, o modele uyan tüm parçaları listeleyelim.</T>
      <T weight="medium" size={13} color={colors.muted}>1. Marka</T>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingVertical: 8 }}>
        {brands.map((b) => <Chip key={b.id} label={b.name} on={brand?.id === b.id} onPress={() => pickBrand(b)} />)}
      </ScrollView>
      {brand && (
        <>
          <T weight="medium" size={13} color={colors.muted} style={{ marginTop: 6 }}>2. Model</T>
          {models.length ? (
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, paddingVertical: 8 }}>
              {models.map((m) => <Chip key={m.id} label={m.name} on={model?.id === m.id} onPress={() => { setModel(m); setProducts(null); }} />)}
            </View>
          ) : <T color={colors.muted} style={{ paddingVertical: 8 }}>Bu marka için kayıtlı model yok.</T>}
        </>
      )}
      <Button title={model ? `${brand?.name} ${model.name} için bul` : 'Bul'} onPress={find} disabled={!model} loading={busy} style={{ marginTop: 8 }} />
      {products && <T weight="semibold" size={15} style={{ marginTop: 18 }}>{products.length} uyumlu ürün</T>}
    </View>
  );

  return (
    <FlatList data={products ? pairs(products) : []} keyExtractor={(r) => String(r[0].id)} ListHeaderComponent={header}
      renderItem={({ item }) => <GridRow row={item} />}
      ListEmptyComponent={products ? <Empty title="Bu model için henüz ürün yok" text="WhatsApp'tan yazın, sizin için bulalım." /> : undefined}
      contentContainerStyle={{ paddingBottom: 24 }} />
  );
}

function Chip({ label, on, onPress }: { label: string; on: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={[st.chip, on && st.chipOn]} accessibilityState={{ selected: on }}>
      <T weight="medium" size={13} color={on ? '#fff' : colors.text}>{label}</T>
    </Pressable>
  );
}

const st = StyleSheet.create({
  chip: { paddingHorizontal: 14, paddingVertical: 9, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.line, backgroundColor: '#fff' },
  chipOn: { backgroundColor: colors.primary, borderColor: colors.primary },
});
