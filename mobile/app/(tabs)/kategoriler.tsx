import React, { useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { get } from '../../src/api';
import { colors } from '../../src/theme';
import { ErrorBox, Loading, T } from '../../src/components/ui';

type Cat = { id: number; parent_id: number; name: string };

export default function Categories() {
  const [cats, setCats] = useState<Cat[] | null>(null);
  const [error, setError] = useState('');
  const [open, setOpen] = useState<number | null>(null);
  const load = () => get<Cat[]>('/categories').then(setCats).catch((e) => setError(e.message));
  useEffect(() => { load(); }, []);
  const roots = useMemo(() => (cats ?? []).filter((c) => !c.parent_id), [cats]);
  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!cats) return <Loading />;
  const go = (c: Cat) => router.push({ pathname: '/urunler', params: { category: String(c.id), title: c.name } });
  return (
    <FlatList data={roots} keyExtractor={(c) => String(c.id)} contentContainerStyle={{ padding: 16, gap: 8 }}
      renderItem={({ item }) => {
        const kids = cats.filter((c) => c.parent_id === item.id);
        return (
          <View style={st.box}>
            <Pressable style={st.row} onPress={() => (kids.length ? setOpen(open === item.id ? null : item.id) : go(item))}>
              <T weight="semibold" size={15}>{item.name}</T>
              <T color={colors.muted}>{kids.length ? (open === item.id ? '−' : '+') : '›'}</T>
            </Pressable>
            {open === item.id && (
              <View style={{ paddingBottom: 6 }}>
                <Pressable style={st.sub} onPress={() => go(item)}><T color={colors.primary} weight="medium">Tümünü gör</T></Pressable>
                {kids.map((k) => <Pressable key={k.id} style={st.sub} onPress={() => go(k)}><T>{k.name}</T></Pressable>)}
              </View>
            )}
          </View>
        );
      }} />
  );
}

const st = StyleSheet.create({
  box: { backgroundColor: '#fff', borderRadius: 12, borderWidth: 1, borderColor: colors.line },
  row: { flexDirection: 'row', justifyContent: 'space-between', padding: 16 },
  sub: { paddingVertical: 10, paddingHorizontal: 24, borderTopWidth: 1, borderTopColor: colors.line },
});
