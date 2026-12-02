import React, { useEffect, useState } from 'react';
import { Linking, Modal, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api } from '../api/client';
import {
  computeRemainingMs,
  verifyOfflineCodeLocal,
  type PersistedLockState,
} from '../lock/FocusLockAdapter';
import { useAuth } from '../state/AuthContext';
import type { MaterialItem } from '../types/api';
import { Badge, Button, Card, COLORS, formatCountdown } from './Ui';

interface Props {
  lockState: PersistedLockState;
  materials: MaterialItem[];
}

export function FocusLockOverlay({ lockState, materials }: Props) {
  const { apiConfig, demoMode, releaseLock } = useAuth();
  const [remainingMs, setRemainingMs] = useState(() => computeRemainingMs(lockState));
  const [offlineCode, setOfflineCode] = useState('');
  const [codeError, setCodeError] = useState<string | null>(null);
  const [showOfflineBox, setShowOfflineBox] = useState(false);

  // Har 1 soniyada lokal fail-safe taymerini yangilash
  useEffect(() => {
    const id = setInterval(() => {
      const rem = computeRemainingMs(lockState);
      setRemainingMs(rem);
      if (rem <= 0) {
        void releaseLock('TIMER_FAILSAFE');
      }
    }, 1000);
    return () => clearInterval(id);
  }, [lockState, releaseLock]);

  // Har 10 soniyada serverga heartbeat yuborish (override / dars tugashini tekshirish)
  useEffect(() => {
    const id = setInterval(async () => {
      try {
        const res = await api.lockHeartbeat(apiConfig, lockState.lockSessionId, Date.now());
        if (res.unlockNow) {
          await releaseLock('SERVER_UNLOCK');
        }
      } catch {
        // Oflayn rejimda lokal fail-safe taymeri ishlayveradi
      }
    }, 10_000);
    return () => clearInterval(id);
  }, [apiConfig, lockState.lockSessionId, releaseLock]);

  const dial = (phone: string) => {
    void Linking.openURL(`tel:${phone}`);
  };

  const tryOfflineCode = async () => {
    setCodeError(null);
    try {
      await api.verifyOfflineCode(apiConfig, lockState.lockSessionId, offlineCode);
      await releaseLock('SERVER_UNLOCK');
      return;
    } catch {
      // Oflayn bo'lsa lokal HMAC-SHA256 tekshiruvini ishlatamiz
    }
    if (verifyOfflineCodeLocal(lockState, offlineCode)) {
      await releaseLock('OFFLINE_CODE');
    } else {
      setCodeError("Oflayn kod noto'g'ri yoki muddati o'tgan");
    }
  };

  const lockMaterials = lockState.policy.allow.materials
    ? materials.filter((m) => m.visibleDuringLock)
    : [];

  return (
    <Modal visible animationType="fade" presentationStyle="fullScreen">
      <SafeAreaView style={styles.root}>
        <ScrollView contentContainerStyle={styles.content}>
          <Badge
            label={lockState.simulatedInExpoGo ? 'SINOV: FOKUS REJIMI (IMITATSIYA)' : 'FOKUS REJIMI FAOL'}
            tone={lockState.simulatedInExpoGo ? 'warning' : 'success'}
          />

          <Text style={styles.title}>Dars davom etmoqda</Text>
          <Text style={styles.timer}>{formatCountdown(remainingMs)}</Text>
          <Text style={styles.sub}>
            Dars tugagach yoki o'qituvchi ruxsat berganda telefon avtomatik ochiladi.
          </Text>

          {lockState.simulatedInExpoGo ? (
            <Card style={styles.noticeCard}>
              <Text style={styles.noticeTitle}>Sinov muhiti eslatmasi</Text>
              <Text style={styles.noticeText}>
                Sinov muhitida telefondagi boshqa ilovalar (TikTok, Instagram va boshqalar) bloklanmaydi.
                Buning uchun ilovaning to'liq o'rnatiladigan nusxasi kerak.
                Aloqa tekshiruvi, vaqt tugaganda avtomatik ochilish va o'qituvchi ruxsati ishlayapti.
              </Text>
            </Card>
          ) : null}

          <Card style={styles.darkCard}>
            <Text style={styles.cardTitle}>Ruxsat etilgan qo'ng'iroqlar</Text>
            <View style={styles.chips}>
              {lockState.policy.allow.emergency_numbers.map((num) => (
                <Button
                  key={num}
                  title={`Favqulodda ${num}`}
                  variant="danger"
                  onPress={() => dial(num)}
                  style={styles.callBtn}
                />
              ))}
              {lockState.policy.allow.whitelist.map((c) => (
                <Button
                  key={c.e164}
                  title={`${c.label} (${c.e164})`}
                  variant="secondary"
                  onPress={() => dial(c.e164)}
                  style={styles.callBtn}
                />
              ))}
            </View>
          </Card>

          {lockMaterials.length > 0 ? (
            <Card style={styles.darkCard}>
              <Text style={styles.cardTitle}>Dars materiallari</Text>
              {lockMaterials.map((m) => (
                <View key={m.id} style={styles.matItem}>
                  <Text style={styles.matTitle}>{m.title}</Text>
                  {m.body ? <Text style={styles.matBody}>{m.body}</Text> : null}
                </View>
              ))}
            </Card>
          ) : null}

          <Card style={styles.darkCard}>
            <Button
              title={showOfflineBox ? "Oflayn kod oynasini yopish" : "Oflayn kod bilan ochish"}
              variant="ghost"
              onPress={() => setShowOfflineBox((v) => !v)}
              style={styles.ghostDark}
            />
            {showOfflineBox ? (
              <View style={styles.offlineBox}>
                <Text style={styles.matBody}>
                  {demoMode
                    ? "O'qituvchi yoki ota-ona panelidan olingan 8 xonali oflayn kodni kiriting:"
                    : "O'qituvchi yoki ota-onadan olingan 8 xonali oflayn kodni kiriting:"}
                </Text>
                <TextInput
                  value={offlineCode}
                  onChangeText={setOfflineCode}
                  placeholder="8 xonali kod"
                  placeholderTextColor="#64748B"
                  keyboardType="number-pad"
                  maxLength={8}
                  style={styles.codeInput}
                />
                {codeError ? <Text style={styles.err}>{codeError}</Text> : null}
                <Button title="Tasdiqlash va ochish" onPress={() => void tryOfflineCode()} />
              </View>
            ) : null}
          </Card>
        </ScrollView>
      </SafeAreaView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.dark },
  content: { padding: 20, paddingBottom: 40 },
  title: { color: '#F8FAFC', fontSize: 22, fontWeight: '700', marginTop: 16 },
  timer: {
    color: '#60A5FA',
    fontSize: 52,
    fontWeight: '800',
    letterSpacing: 1,
    marginVertical: 10,
  },
  sub: { color: '#94A3B8', fontSize: 14, lineHeight: 20, marginBottom: 18 },
  noticeCard: { backgroundColor: '#1E293B', borderColor: '#F59E0B' },
  noticeTitle: { color: '#FCD34D', fontSize: 14, fontWeight: '700', marginBottom: 4 },
  noticeText: { color: '#E2E8F0', fontSize: 13, lineHeight: 19 },
  darkCard: { backgroundColor: '#1E293B', borderColor: '#334155' },
  cardTitle: { color: '#F8FAFC', fontSize: 15, fontWeight: '700', marginBottom: 10 },
  chips: { gap: 8 },
  callBtn: { paddingVertical: 10 },
  matItem: { paddingTop: 8, borderTopWidth: 1, borderTopColor: '#334155', marginTop: 8 },
  matTitle: { color: '#F8FAFC', fontSize: 14, fontWeight: '600' },
  matBody: { color: '#CBD5E1', fontSize: 13, marginTop: 4, lineHeight: 18 },
  ghostDark: { borderColor: '#475569' },
  offlineBox: { marginTop: 12, gap: 10 },
  codeInput: {
    backgroundColor: '#0F172A',
    borderWidth: 1,
    borderColor: '#475569',
    borderRadius: 10,
    padding: 12,
    color: '#FFFFFF',
    fontSize: 16,
  },
  err: { color: '#FCA5A5', fontSize: 13 },
});
