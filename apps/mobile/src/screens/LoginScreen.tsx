import React, { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { ChooseAccountError, useAuth } from '../state/AuthContext';
import { BrandLogo, Button, Card, COLORS } from '../components/Ui';

export function LoginScreen({ onRegister }: { onRegister: () => void }) {
  const { apiBaseUrl, setApiBaseUrl, signIn, signInDemo } = useAuth();
  const [phone, setPhone] = useState('+998');
  const [password, setPassword] = useState('');
  const [serverUrl, setServerUrl] = useState(apiBaseUrl);
  const [showServerBox, setShowServerBox] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [choices, setChoices] = useState<ChooseAccountError['accounts'] | null>(null);
  
  const handleLogin = async (userId?: number) => {
    setError(null);
    if (!serverUrl.trim()) {
      setShowServerBox(true);
      setError("Server manzili kiritilmagan. Manzilni kiriting yoki pastdagi sinov rejimidan foydalaning.");
      return;
    }
    setLoading(true);
    try {
      await setApiBaseUrl(serverUrl);
      setChoices(null);
      await signIn(phone, password, userId);
    } catch (e) {
      if (e instanceof ChooseAccountError) {
        setChoices(e.accounts);
        return;
      }
      setError(e instanceof Error ? e.message : 'Kirishda xatolik');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.root}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
        <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
          <View style={styles.hero}>
            <BrandLogo size={52} withName />
            <Text style={styles.title}>O'qish va dars tizimi</Text>
            <Text style={styles.subtitle}>
              O'quvchi, o'qituvchi va ota-ona uchun yagona mobil ilova
            </Text>
          </View>

          <Card>
            <Text style={styles.label}>Telefon raqami</Text>
            <TextInput
              value={phone}
              onChangeText={setPhone}
              placeholder="+998901234567"
              keyboardType="phone-pad"
              autoCapitalize="none"
              style={styles.input}
            />

            <Text style={styles.label}>Parol</Text>
            <TextInput
              value={password}
              onChangeText={setPassword}
              placeholder="Parolingiz"
              secureTextEntry
              style={styles.input}
            />

            <Pressable onPress={() => setShowServerBox((v) => !v)} style={styles.serverToggle}>
              <Text style={styles.serverToggleText}>
                {showServerBox ? '▲ Server manzilini yashirish' : '▼ Server manzilini sozlash'}
              </Text>
            </Pressable>

            {showServerBox ? (
              <View style={styles.serverBox}>
                <TextInput
                  value={serverUrl}
                  onChangeText={setServerUrl}
                  placeholder="https://sizning-domeningiz.uz"
                  autoCapitalize="none"
                  autoCorrect={false}
                  style={styles.input}
                />
                <Text style={styles.hint}>
                  O'quv platformasi joylashgan sayt manzili.
                </Text>
              </View>
            ) : null}

            {error ? <Text style={styles.error}>{error}</Text> : null}

            {choices ? (
              <View style={styles.serverBox}>
                <Text style={styles.label}>Qaysi hisobga kirasiz?</Text>
                {choices.map((a) => (
                  <Button
                    key={a.id}
                    title={`${a.centerName} · ${a.roleLabel}`}
                    variant="secondary"
                    onPress={() => void handleLogin(a.id)}
                    style={styles.registerBtn}
                  />
                ))}
              </View>
            ) : null}

            <Button title="Kirish" loading={loading} onPress={() => void handleLogin()} />
            <Button title="Ro'yxatdan o'tish (o'quvchi / o'qituvchi)" variant="ghost" onPress={onRegister} style={styles.registerBtn} />
          </Card>

          <Card style={styles.demoCard}>
            <Text style={styles.demoTitle}>Tez sinov (serversiz)</Text>
            <Text style={styles.demoSub}>
              Serversiz ham barcha ekranlar, QR skaner, jonli dars va fokus taymerini sinab ko'rishingiz mumkin:
            </Text>
            <View style={styles.demoButtons}>
              <Button title="O'quvchi sifatida sinash" variant="secondary" onPress={() => void signInDemo('STUDENT')} />
              <Button title="O'qituvchi sifatida sinash" variant="secondary" onPress={() => void signInDemo('TEACHER')} />
              <Button title="Ota-ona sifatida sinash" variant="secondary" onPress={() => void signInDemo('PARENT')} />
              <Button title="Administrator sifatida sinash" variant="secondary" onPress={() => void signInDemo('ADMIN')} />
            </View>
          </Card>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.bg },
  flex: { flex: 1 },
  scroll: { padding: 20, paddingBottom: 40 },
  hero: { marginTop: 12, marginBottom: 20, gap: 8 },
  title: { fontSize: 26, fontWeight: '800', color: COLORS.ink },
  subtitle: { fontSize: 14, color: COLORS.muted, lineHeight: 20 },
  label: { fontSize: 13, fontWeight: '600', color: COLORS.ink, marginBottom: 6, marginTop: 8 },
  input: {
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 11,
    fontSize: 15,
    color: COLORS.ink,
    backgroundColor: '#FFFFFF',
    marginBottom: 8,
  },
  serverToggle: { paddingVertical: 8 },
  serverToggleText: { fontSize: 13, fontWeight: '600', color: COLORS.primary },
  serverBox: { marginBottom: 8 },
  hint: { fontSize: 12, color: COLORS.muted },
  error: { color: COLORS.danger, fontSize: 13, fontWeight: '600', marginBottom: 10 },
  registerBtn: { marginTop: 10 },
  demoCard: { backgroundColor: '#F8FAFC' },
  demoTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink },
  demoSub: { fontSize: 13, color: COLORS.muted, marginTop: 4, marginBottom: 12, lineHeight: 18 },
  demoButtons: { gap: 8 },
});
