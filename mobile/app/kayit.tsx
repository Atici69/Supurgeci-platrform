import React, { useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, ScrollView, Switch, View } from 'react-native';
import { router } from 'expo-router';
import * as Device from 'expo-device';
import * as WebBrowser from 'expo-web-browser';
import { Customer, post } from '../src/api';
import { useStore } from '../src/store';
import { registerForPush } from '../src/push';
import { colors } from '../src/theme';
import { Button, Input, T } from '../src/components/ui';

export default function Register() {
  const { signIn, config } = useStore();
  const [f, setF] = useState({ first_name: '', last_name: '', email: '', phone: '', password: '' });
  const [terms, setTerms] = useState(false);
  const [emailOk, setEmailOk] = useState(false);
  const [smsOk, setSmsOk] = useState(false);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const kvkk = config?.pages.find((p) => /kvkk|kişisel/i.test(p.title));
  const uyelik = config?.pages.find((p) => /üyelik/i.test(p.title));

  const submit = async () => {
    setBusy(true);
    try {
      const r = await post<{ token: string; customer: Customer }>('/auth/register', {
        ...f, accept_terms: terms, consent_email: emailOk, consent_sms: smsOk, device: Device.modelName ?? '',
      });
      await signIn(r.token, r.customer);
      registerForPush();
      router.back();
    } catch (e) {
      Alert.alert('Üyelik oluşturulamadı', (e as Error).message);
    }
    setBusy(false);
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ padding: 20 }} keyboardShouldPersistTaps="handled">
        <View style={{ flexDirection: 'row', gap: 10 }}>
          <View style={{ flex: 1 }}><Input label="Ad" value={f.first_name} onChangeText={set('first_name')} autoComplete="given-name" /></View>
          <View style={{ flex: 1 }}><Input label="Soyad" value={f.last_name} onChangeText={set('last_name')} autoComplete="family-name" /></View>
        </View>
        <Input label="E-posta" value={f.email} onChangeText={set('email')} keyboardType="email-address" autoCapitalize="none" autoComplete="email" />
        <Input label="Telefon (isteğe bağlı)" value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" autoComplete="tel" />
        <Input label="Şifre (en az 8 karakter)" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="new-password" textContentType="newPassword" />
        <Check value={terms} onChange={setTerms}>
          <T size={13}>
            {uyelik ? <T size={13} color={colors.primary} onPress={() => WebBrowser.openBrowserAsync(uyelik.url)}>Üyelik sözleşmesini</T> : 'Üyelik sözleşmesini'} ve{' '}
            {kvkk ? <T size={13} color={colors.primary} onPress={() => WebBrowser.openBrowserAsync(kvkk.url)}>KVKK aydınlatma metnini</T> : 'KVKK aydınlatma metnini'} okudum.
          </T>
        </Check>
        <Check value={emailOk} onChange={setEmailOk}><T size={13}>Kampanyalardan e-postayla haberdar olmak istiyorum.</T></Check>
        <Check value={smsOk} onChange={setSmsOk}><T size={13}>Kampanyalardan SMS ile haberdar olmak istiyorum.</T></Check>
        <Button title="Üye ol" onPress={submit} loading={busy} disabled={!terms || !f.email || !f.password} style={{ marginTop: 8 }} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

function Check({ value, onChange, children }: { value: boolean; onChange: (v: boolean) => void; children: React.ReactNode }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 10 }}>
      <Switch value={value} onValueChange={onChange} trackColor={{ true: colors.primary }} />
      <View style={{ flex: 1 }}>{children}</View>
    </View>
  );
}
