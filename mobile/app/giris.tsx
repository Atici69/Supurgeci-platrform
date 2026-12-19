import React, { useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, ScrollView } from 'react-native';
import { router } from 'expo-router';
import * as Device from 'expo-device';
import { Customer, post } from '../src/api';
import { useStore } from '../src/store';
import { registerForPush } from '../src/push';
import { colors } from '../src/theme';
import { Button, Input, T } from '../src/components/ui';

export default function Login() {
  const { signIn } = useStore();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);

  const submit = async () => {
    setBusy(true);
    try {
      const r = await post<{ token: string; customer: Customer }>('/auth/login', { email, password, device: Device.modelName ?? '' });
      await signIn(r.token, r.customer);
      registerForPush();
      router.back();
    } catch (e) {
      Alert.alert('Giriş yapılamadı', (e as Error).message);
    }
    setBusy(false);
  };

  const forgot = async () => {
    if (!email.includes('@')) return Alert.alert('Şifremi unuttum', 'Önce e-posta adresinizi yazın.');
    try {
      const r = await post<{ message: string }>('/auth/forgot', { email });
      Alert.alert('Şifremi unuttum', r.message);
    } catch (e) {
      Alert.alert('Şifremi unuttum', (e as Error).message);
    }
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ padding: 20 }} keyboardShouldPersistTaps="handled">
        <T weight="bold" size={22} color={colors.navy} style={{ marginBottom: 16 }}>Tekrar hoş geldiniz</T>
        <Input label="E-posta" value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoComplete="email" textContentType="emailAddress" />
        <Input label="Şifre" value={password} onChangeText={setPassword} secureTextEntry autoComplete="password" textContentType="password" />
        <Button title="Giriş yap" onPress={submit} loading={busy} disabled={!email || !password} />
        <Pressable onPress={forgot} style={{ padding: 14, alignItems: 'center' }}><T color={colors.primary}>Şifremi unuttum</T></Pressable>
        <Pressable onPress={() => router.replace('/kayit')} style={{ padding: 8, alignItems: 'center' }}><T color={colors.muted}>Hesabınız yok mu? <T color={colors.primary} weight="medium">Üye olun</T></T></Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
