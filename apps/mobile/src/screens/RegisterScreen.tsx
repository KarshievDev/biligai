import React, { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Badge, BrandLogo, Button, Card, COLORS } from '../components/Ui';
import { useAuth } from '../state/AuthContext';

/** Ro'yxatdan o'tish: hech qaysi markazda o'qimaydigan o'quvchi yoki mustaqil o'qituvchi (admin tasdiqlaydi). */
export function RegisterScreen({ onBack }: { onBack: () => void }) {
  const { apiBaseUrl, setApiBaseUrl, register } = useAuth();
  const [role, setRole] = useState<'LEARNER' | 'TEACHER'>('LEARNER');
  const [fullName, setFullName] = useState('');
  const [phone, setPhone] = useState('+998');
  const [password, setPassword] = useState('');
  const [specialty, setSpecialty] = useState('');
  const [about, setAbout] = useState('');
  const [years, setYears] = useState('');
  const [serverUrl, setServerUrl] = useState(apiBaseUrl);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [doneMsg, setDoneMsg] = useState<string | null>(null);

  const submit = async () => {
    setError(null);
    if (!serverUrl.trim()) {
      setError('Server manzili kiritilmagan (pastdagi maydonga yozing).');
      return;
    }
    if (fullName.trim().length < 3) {
      setError('Ism familiyangizni kiriting');
      return;
    }
    if (password.length < 8) {
      setError("Parol kamida 8 belgidan iborat bo'lsin");
      return;
    }
    if (role === 'TEACHER' && !specialty.trim()) {
      setError("Mutaxassisligingizni yozing (masalan: Ingliz tili)");
      return;
    }
    setLoading(true);
    try {
      await setApiBaseUrl(serverUrl);
      const res = await register({
        fullName: fullName.trim(),
        phone,
        password,
        role,
        specialty: role === 'TEACHER' ? specialty.trim() : undefined,
        about: role === 'TEACHER' && about.trim() ? about.trim() : undefined,
        experienceYears: role === 'TEACHER' && years ? Number(years) || 0 : undefined,
      });
      if (res.pending) {
        setDoneMsg(res.message ?? "Arizangiz qabul qilindi. Administrator tasdiqlagach kirishingiz mumkin.");
      }
      // O'quvchi uchun sessiya o'rnatiladi va ilova avtomatik asosiy ekranga o'tadi
    } catch (e) {
      setError(e instanceof Error ? e.message : "Ro'yxatdan o'tishda xatolik");
    } finally {
      setLoading(false);
    }
  };

  if (doneMsg) {
    return (
      <SafeAreaView style={styles.root}>
        <ScrollView contentContainerStyle={styles.scroll}>
          <Card>
            <Badge label="Ariza yuborildi" tone="success" />
            <Text style={styles.title}>Rahmat!</Text>
            <Text style={styles.sub}>{doneMsg}</Text>
            <Text style={styles.sub}>Tasdiqlangach shu telefon va parol bilan kirasiz.</Text>
            <Button title="Kirish sahifasiga qaytish" onPress={onBack} />
          </Card>
        </ScrollView>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.root}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
        <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
          <Pressable onPress={onBack}>
            <Text style={styles.back}>← Kirishga qaytish</Text>
          </Pressable>
          <BrandLogo size={40} withName />
          <Text style={styles.title}>Ro'yxatdan o'tish</Text>
          <Text style={styles.sub}>O'quv markazida o'qimasangiz ham kurslarni tanlab, o'z darajangizda o'rganishingiz mumkin.</Text>

          <View style={styles.roleRow}>
            <Button title="Men o'quvchiman" variant={role === 'LEARNER' ? 'primary' : 'ghost'} onPress={() => setRole('LEARNER')} style={styles.flex} />
            <Button title="Men o'qituvchiman" variant={role === 'TEACHER' ? 'primary' : 'ghost'} onPress={() => setRole('TEACHER')} style={styles.flex} />
          </View>

          <Card>
            <Text style={styles.label}>Ism familiya</Text>
            <TextInput value={fullName} onChangeText={setFullName} placeholder="Ali Valiyev" style={styles.input} />
            <Text style={styles.label}>Telefon raqami</Text>
            <TextInput value={phone} onChangeText={setPhone} keyboardType="phone-pad" autoCapitalize="none" style={styles.input} />
            <Text style={styles.label}>Parol (kamida 8 belgi)</Text>
            <TextInput value={password} onChangeText={setPassword} secureTextEntry style={styles.input} />

            {role === 'TEACHER' ? (
              <View>
                <Text style={styles.label}>Mutaxassislik</Text>
                <TextInput value={specialty} onChangeText={setSpecialty} placeholder="Masalan: IELTS, Matematika" style={styles.input} />
                <Text style={styles.label}>Tajriba (yil)</Text>
                <TextInput value={years} onChangeText={setYears} keyboardType="number-pad" style={styles.input} />
                <Text style={styles.label}>O'zingiz haqingizda</Text>
                <TextInput value={about} onChangeText={setAbout} multiline style={[styles.input, styles.multiline]} />
                <Text style={styles.hint}>
                  O'qituvchi hisobi administrator tasdiqlagandan keyin faollashadi. Tasdiqlangach kurslarni veb-panel orqali yaratasiz.
                </Text>
              </View>
            ) : null}

            <Text style={styles.label}>Server manzili</Text>
            <TextInput value={serverUrl} onChangeText={setServerUrl} placeholder="https://…" autoCapitalize="none" autoCorrect={false} style={styles.input} />

            {error ? <Text style={styles.error}>{error}</Text> : null}
            <Button title={role === 'TEACHER' ? 'Ariza yuborish' : "Ro'yxatdan o'tish"} loading={loading} onPress={() => void submit()} />
          </Card>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.bg },
  flex: { flex: 1 },
  scroll: { padding: 20, paddingBottom: 40, gap: 8 },
  back: { color: COLORS.primary, fontWeight: '600', marginBottom: 8 },
  title: { fontSize: 24, fontWeight: '800', color: COLORS.ink, marginTop: 4 },
  sub: { fontSize: 14, color: COLORS.muted, lineHeight: 20, marginBottom: 10 },
  roleRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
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
  multiline: { minHeight: 80, textAlignVertical: 'top' },
  hint: { fontSize: 12, color: COLORS.muted, marginBottom: 8 },
  error: { color: COLORS.danger, fontSize: 13, fontWeight: '600', marginBottom: 10 },
});
