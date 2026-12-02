import React from 'react';
import { Linking, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Badge, Button, Card, COLORS } from '../components/Ui';
import { useAuth } from '../state/AuthContext';

/** Mustaqil (markazsiz) o'qituvchi: kurslar, darslar va topshiriqlar veb-panelda yaratiladi. */
export function TeacherWebNoticeScreen() {
  const { user, apiBaseUrl, signOut } = useAuth();
  const panelUrl = `${apiBaseUrl.replace(/\/+$/, '')}/manage/courses`;

  return (
    <SafeAreaView style={styles.root}>
      <View style={styles.wrap}>
        <Card>
          <Badge label="O'qituvchi hisobi faol" tone="success" />
          <Text style={styles.title}>Salom, {user?.fullName}!</Text>
          <Text style={styles.body}>
            Kurslar, darslar, topshiriqlar va daraja testlarini veb-panelda yaratasiz. Narxni belgilab kursni pullik yoki bepul qilib nashr eting.
          </Text>
          <Button title="Veb-panelni ochish" onPress={() => void Linking.openURL(panelUrl)} />
          <Button title="Chiqish" variant="ghost" onPress={() => void signOut()} style={styles.gap} />
        </Card>
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.bg },
  wrap: { padding: 20, justifyContent: 'center', flex: 1 },
  title: { fontSize: 22, fontWeight: '800', color: COLORS.ink, marginTop: 10 },
  body: { fontSize: 14, color: COLORS.muted, lineHeight: 20, marginVertical: 12 },
  gap: { marginTop: 8 },
});
