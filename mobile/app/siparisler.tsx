import React, { useCallback, useState } from 'react';
import { FlatList, Pressable } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { get, OrderSummary } from '../src/api';
import { colors, money } from '../src/theme';
import { Card, Empty, ErrorBox, Loading, T } from '../src/components/ui';

export default function Orders() {
  const [rows, setRows] = useState<OrderSummary[] | null>(null);
  const [error, setError] = useState('');
  const load = useCallback(() => { get<OrderSummary[]>('/me/orders').then(setRows).catch((e) => setError(e.message)); }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));
  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!rows) return <Loading />;
  return (
    <FlatList data={rows} keyExtractor={(o) => o.number} contentContainerStyle={{ padding: 16, gap: 10 }}
      ListEmptyComponent={<Empty title="Henüz siparişiniz yok" />}
      renderItem={({ item }) => (
        <Pressable onPress={() => router.push({ pathname: '/siparis/[number]', params: { number: item.number } })}>
          <Card style={{ gap: 4 }}>
            <T weight="semibold">{item.number}</T>
            <T size={13} color={item.status === 'cancelled' ? colors.danger : colors.primary}>{item.status_label}</T>
            <T size={12} color={colors.muted}>{item.created_at.slice(0, 10)} · {item.item_count} ürün · {money(item.grand_total)}</T>
          </Card>
        </Pressable>
      )} />
  );
}
