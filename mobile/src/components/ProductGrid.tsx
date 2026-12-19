import React from 'react';
import { FlatList, View } from 'react-native';
import { ProductCard as P } from '../api';
import { ProductCard } from './ProductCard';

export function ProductRow({ items }: { items: P[] }) {
  return (
    <FlatList horizontal data={items} keyExtractor={(i) => String(i.id)} showsHorizontalScrollIndicator={false}
      contentContainerStyle={{ paddingHorizontal: 16, gap: 10 }} renderItem={({ item }) => <ProductCard p={item} width={160} />} />
  );
}

/** İki sütunlu ızgara (liste ekranlarında FlatList ile) */
export function pairs<T>(items: T[]): [T, T | undefined][] {
  const out: [T, T | undefined][] = [];
  for (let i = 0; i < items.length; i += 2) out.push([items[i], items[i + 1]]);
  return out;
}

export function GridRow({ row }: { row: [P, P | undefined] }) {
  return (
    <View style={{ flexDirection: 'row', gap: 10, paddingHorizontal: 16, marginBottom: 10 }}>
      <ProductCard p={row[0]} />
      {row[1] ? <ProductCard p={row[1]} /> : <View style={{ flex: 1 }} />}
    </View>
  );
}
