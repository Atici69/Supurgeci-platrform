import React, { useEffect, useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Switch, View } from 'react-native';
import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { Address, CheckoutOptions, get, post } from '../src/api';
import { useStore } from '../src/store';
import { colors, money, radius } from '../src/theme';
import { Button, Card, ErrorBox, Input, Loading, T } from '../src/components/ui';
import { Line } from './(tabs)/sepet';

type Placed = { number: string; track_token: string; grand_total: number; pay_url: string | null; order_url: string };

export default function Checkout() {
  const { customer, refreshCart } = useStore();
  const [opt, setOpt] = useState<CheckoutOptions | null>(null);
  const [error, setError] = useState('');
  const [email, setEmail] = useState('');
  const [addressId, setAddressId] = useState<number | null>(null);
  const [ship, setShip] = useState<Partial<Address>>({});
  const [payment, setPayment] = useState('');
  const [terms, setTerms] = useState(false);
  const [save, setSave] = useState(true);
  const [note, setNote] = useState('');
  const [cityOpen, setCityOpen] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = () => get<CheckoutOptions>('/checkout').then((o) => {
    setOpt(o);
    setEmail(o.email);
    setPayment(o.payment_methods[0]?.code ?? '');
    if (o.addresses[0]) setAddressId(o.addresses[0].id);
  }).catch((e) => setError(e.message));
  useEffect(() => { load(); }, []);

  if (error) return <ErrorBox message={error} onRetry={load} />;
  if (!opt) return <Loading />;
  if (!opt.cart.items.length) return <ErrorBox message="Sepetiniz boş." />;
  const t = opt.cart.totals;
  const set = (k: keyof Address) => (v: string) => setShip({ ...ship, [k]: v });

  const place = async () => {
    setBusy(true);
    try {
      const o = await post<Placed>('/checkout', {
        email, payment, accept_terms: terms, note, save_address: !!customer && save && !addressId,
        ...(addressId ? { address_id: addressId } : { ship }),
      });
      await refreshCart();
      if (o.pay_url) {
        // ödeme sitenin güvenli ödeme sayfasında (3D Secure); kart bilgisi uygulamaya girmez
        await WebBrowser.openBrowserAsync(o.pay_url, { dismissButtonStyle: 'close' });
      }
      router.replace({ pathname: '/siparis/[number]', params: { number: o.number, token: o.track_token } });
    } catch (e) {
      Alert.alert('Sipariş oluşturulamadı', (e as Error).message);
    }
    setBusy(false);
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }} keyboardShouldPersistTaps="handled">
        {!customer && (
          <Card style={{ gap: 8 }}>
            <T size={13} color={colors.muted}>Üye olmadan sipariş verebilirsiniz.</T>
            <Pressable onPress={() => router.push('/giris')}><T color={colors.primary} weight="medium">Zaten üye misiniz? Giriş yapın</T></Pressable>
            <Input label="E-posta" value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoComplete="email" />
          </Card>
        )}

        <Card>
          <T weight="semibold" size={16} style={{ marginBottom: 10 }}>Teslimat adresi</T>
          {opt.addresses.map((a) => (
            <Pressable key={a.id} onPress={() => setAddressId(a.id)} style={[st.choice, addressId === a.id && st.choiceOn]}>
              <T weight="medium">{a.title || a.full_name}</T>
              <T size={13} color={colors.muted}>{a.address} {a.district}/{a.city}</T>
            </Pressable>
          ))}
          {opt.addresses.length > 0 && (
            <Pressable onPress={() => setAddressId(null)} style={[st.choice, addressId === null && st.choiceOn]}><T weight="medium">Yeni adres gir</T></Pressable>
          )}
          {addressId === null && (
            <View style={{ marginTop: 8 }}>
              <Input label="Ad soyad" value={ship.full_name ?? ''} onChangeText={set('full_name')} autoComplete="name" />
              <Input label="Telefon" value={ship.phone ?? ''} onChangeText={set('phone')} keyboardType="phone-pad" autoComplete="tel" />
              <T weight="medium" size={13} color={colors.muted} style={{ marginBottom: 4 }}>İl</T>
              <Pressable onPress={() => setCityOpen(!cityOpen)} style={[st.select]}><T color={ship.city ? colors.text : '#9aa6b8'}>{ship.city || 'İl seçin'}</T></Pressable>
              {cityOpen && (
                <ScrollView style={st.cityList} nestedScrollEnabled>
                  {opt.cities.map((c) => <Pressable key={c} onPress={() => { set('city')(c); setCityOpen(false); }} style={st.city}><T>{c}</T></Pressable>)}
                </ScrollView>
              )}
              <View style={{ height: 12 }} />
              <Input label="İlçe" value={ship.district ?? ''} onChangeText={set('district')} />
              <Input label="Açık adres" value={ship.address ?? ''} onChangeText={set('address')} multiline style={{ height: 80, paddingTop: 12, textAlignVertical: 'top' }} />
              {customer ? <Toggle label="Bu adresi kaydet" value={save} onChange={setSave} /> : null}
            </View>
          )}
        </Card>

        <Card>
          <T weight="semibold" size={16} style={{ marginBottom: 10 }}>Ödeme</T>
          {opt.payment_methods.length === 0 ? <T color={colors.danger}>Şu an çevrim içi ödeme kapalı. Lütfen daha sonra tekrar deneyin.</T> : null}
          {opt.payment_methods.map((m) => (
            <Pressable key={m.code} onPress={() => setPayment(m.code)} style={[st.choice, payment === m.code && st.choiceOn]}>
              <T weight="medium">{m.label}</T>
              <T size={12} color={colors.muted}>{m.description}</T>
            </Pressable>
          ))}
          <T size={12} color={colors.muted} style={{ marginTop: 6 }}>Kart bilgilerinizi bir sonraki adımda güvenli ödeme sayfasında gireceksiniz.</T>
        </Card>

        <Card style={{ gap: 6 }}>
          <Line label="Ürünler" value={money(t.subtotal)} />
          {t.discount > 0 ? <Line label="İndirim" value={'−' + money(t.discount)} color={colors.success} /> : null}
          <Line label="Kargo" value={t.shipping > 0 ? money(t.shipping) : 'Ücretsiz'} />
          <Line label="Toplam" value={money(t.grand_total)} bold />
        </Card>

        <Input label="Sipariş notu (isteğe bağlı)" value={note} onChangeText={setNote} />
        <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}>
          <Switch value={terms} onValueChange={setTerms} trackColor={{ true: colors.primary }} />
          <T size={13} style={{ flex: 1 }}>
            <T size={13} color={colors.primary} onPress={() => WebBrowser.openBrowserAsync(opt.info_url)}>Ön bilgilendirme formunu</T> ve{' '}
            <T size={13} color={colors.primary} onPress={() => WebBrowser.openBrowserAsync(opt.terms_url)}>mesafeli satış sözleşmesini</T> okudum, onaylıyorum.
          </T>
        </View>
        <Button title={`Ödemeye geç · ${money(t.grand_total)}`} onPress={place} loading={busy} disabled={!terms || !payment} style={{ marginBottom: 24 }} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

function Toggle({ label, value, onChange }: { label: string; value: boolean; onChange: (v: boolean) => void }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
      <T size={14}>{label}</T><Switch value={value} onValueChange={onChange} trackColor={{ true: colors.primary }} />
    </View>
  );
}

const st = StyleSheet.create({
  choice: { borderWidth: 1, borderColor: colors.line, borderRadius: radius.md, padding: 12, marginBottom: 8, gap: 2 },
  choiceOn: { borderColor: colors.primary, backgroundColor: '#eef4ff' },
  select: { height: 48, borderWidth: 1, borderColor: colors.line, borderRadius: radius.md, paddingHorizontal: 14, justifyContent: 'center', backgroundColor: '#fff' },
  cityList: { maxHeight: 220, borderWidth: 1, borderColor: colors.line, borderRadius: radius.md, marginTop: 4, backgroundColor: '#fff' },
  city: { paddingVertical: 10, paddingHorizontal: 14, borderBottomWidth: 1, borderBottomColor: colors.line },
});
