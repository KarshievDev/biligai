import React, { useState } from 'react';
import { Alert, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from '../api/client';
import { getLockCapabilities } from '../lock/FocusLockAdapter';
import { uz } from '../i18n/uz';
import { useAuth } from '../state/AuthContext';
import type { NotificationItem } from '../types/api';
import { Badge, Button, Card, COLORS, formatDateTime, SectionTitle } from './Ui';

export function NotificationsList({
  items,
  onReload,
}: {
  items: NotificationItem[];
  onReload: () => Promise<void>;
}) {
  const { apiConfig } = useAuth();
  const [busy, setBusy] = useState(false);

  const markAll = async () => {
    setBusy(true);
    try {
      await api.readAllNotifications(apiConfig);
      await onReload();
    } finally {
      setBusy(false);
    }
  };

  return (
    <View>
      <SectionTitle
        title="Bildirishnomalar"
        right={
          items.some((i) => !i.readAt) ? (
            <Button title="Barchasini o'qilgan" variant="ghost" loading={busy} onPress={() => void markAll()} style={styles.smallBtn} />
          ) : null
        }
      />
      {items.length === 0 ? (
        <Card>
          <Text style={styles.muted}>Hozircha bildirishnoma yo'q.</Text>
        </Card>
      ) : (
        items.map((n) => (
          <Card key={n.id} style={!n.readAt ? styles.unreadCard : undefined}>
            <View style={styles.rowBetween}>
              <Text style={styles.itemTitle}>{n.title}</Text>
              {!n.readAt ? <Badge label="Yangi" tone="primary" /> : null}
            </View>
            <Text style={styles.bodyText}>{n.body}</Text>
            <Text style={styles.metaText}>{formatDateTime(n.createdAt)}</Text>
          </Card>
        ))
      )}
    </View>
  );
}

export function ProfileCard() {
  const { user, demoMode, apiConfig, apiBaseUrl, setApiBaseUrl, signOut } = useAuth();
  const [urlInput, setUrlInput] = useState(apiBaseUrl);
  const [saved, setSaved] = useState(false);
  const [oldPass, setOldPass] = useState('');
  const [newPass, setNewPass] = useState('');
  const [passBusy, setPassBusy] = useState(false);
  const caps = getLockCapabilities();

  const saveUrl = async () => {
    await setApiBaseUrl(urlInput);
    setSaved(true);
    setTimeout(() => setSaved(false), 2000);
  };

  const updatePassword = async () => {
    if (newPass.length < 8) {
      Alert.alert('Tekshiring', "Yangi parol kamida 8 ta belgidan iborat bo'lishi kerak");
      return;
    }
    setPassBusy(true);
    try {
      await api.changePassword(apiConfig, oldPass, newPass);
      setOldPass('');
      setNewPass('');
      Alert.alert('Tayyor', 'Parolingiz yangilandi');
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : "Parol o'zgartirilmadi");
    } finally {
      setPassBusy(false);
    }
  };

  return (
    <View>
      <SectionTitle title="Profil va qurilma" />
      <Card>
        <View style={styles.rowBetween}>
          <View>
            <Text style={styles.profileName}>{user?.fullName}</Text>
            <Text style={styles.muted}>{user?.phone}</Text>
          </View>
          <Badge label={demoMode ? `${uz.role(user?.role)} · sinov rejimi` : uz.role(user?.role)} tone={demoMode ? 'warning' : 'primary'} />
        </View>
      </Card>

      <Card>
        <Text style={styles.itemTitle}>Platforma va bloklash holati</Text>
        <View style={styles.capsRow}>
          <Badge
            label={`${caps.platform === 'IOS' ? 'iOS' : 'Android'} · ${caps.isExpoGo ? 'Sinov muhiti' : "To'liq ilova"}`}
            tone={caps.nativeModuleAvailable ? 'success' : 'warning'}
          />
          <Badge label={`Rejim: ${uz.lockMode(caps.recommendedMode)}`} tone="neutral" />
        </View>
        <Text style={styles.bodyText}>{caps.reason}</Text>
      </Card>

      <Card>
        <Text style={styles.itemTitle}>Server manzili</Text>
        <TextInput
          value={urlInput}
          onChangeText={setUrlInput}
          placeholder="https://sizning-domeningiz.uz"
          autoCapitalize="none"
          autoCorrect={false}
          style={styles.input}
        />
        <Button title={saved ? 'Saqlandi ✓' : 'Manzilni saqlash'} variant="secondary" onPress={() => void saveUrl()} />
      </Card>

      <Card>
        <Text style={styles.itemTitle}>Parolni o'zgartirish</Text>
        <TextInput
          value={oldPass}
          onChangeText={setOldPass}
          placeholder="Eski parol"
          secureTextEntry
          style={styles.input}
        />
        <TextInput
          value={newPass}
          onChangeText={setNewPass}
          placeholder="Yangi parol (kamida 8 belgi)"
          secureTextEntry
          style={styles.input}
        />
        <Button title="Parolni yangilash" variant="secondary" loading={passBusy} onPress={() => void updatePassword()} />
      </Card>

      <Button title="Chiqish" variant="danger" onPress={() => void signOut()} style={styles.logoutBtn} />
    </View>
  );
}

const styles = StyleSheet.create({
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  unreadCard: { borderColor: '#93C5FD', backgroundColor: '#F8FAFF' },
  itemTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  bodyText: { fontSize: 14, color: '#374151', marginTop: 6, lineHeight: 20 },
  metaText: { fontSize: 12, color: COLORS.muted, marginTop: 8 },
  muted: { fontSize: 14, color: COLORS.muted },
  smallBtn: { paddingVertical: 6, paddingHorizontal: 10 },
  profileName: { fontSize: 17, fontWeight: '700', color: COLORS.ink },
  capsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 },
  input: {
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginTop: 10,
    marginBottom: 10,
    fontSize: 14,
    color: COLORS.ink,
  },
  logoutBtn: { marginTop: 8, marginBottom: 24 },
});
