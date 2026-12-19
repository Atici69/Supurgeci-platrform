import React, { useCallback, useState } from 'react';
import { FlatList } from 'react-native';
import { useFocusEffect } from 'expo-router';
import { get, ProductCard as P } from '../src/api';
import { Empty, ErrorBox, Loading } from '../src/components/ui';
import { GridRow, pairs } from '../src/components/ProductGrid';

export default function Favorites() {
  const [rows, setRows] = useState<P[] | null>(null);
  const [error, setError] = useState('');
  const load = useCallback(() => { get<P[]>('/me/favorites').then(setRows).catch((e) => setError(e.message)); }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));
  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!rows) return <Loading />;
  return (
    <FlatList data={pairs(rows)} keyExtractor={(r) => String(r[0].id)} renderItem={({ item }) => <GridRow row={item} />}
      contentContainerStyle={{ paddingTop: 16 }} ListEmptyComponent={<Empty title="Favori ürününüz yok" text="Beğendiğiniz ürünleri ♡ ile kaydedin." />} />
  );
}
