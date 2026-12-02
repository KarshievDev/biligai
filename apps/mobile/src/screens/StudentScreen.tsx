import * as DocumentPicker from 'expo-document-picker';
import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  Modal,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api } from '../api/client';
import { FocusLockOverlay } from '../components/FocusLockOverlay';
import { NotificationsList, ProfileCard } from '../components/ProfileAndNotifications';
import { QrScannerModal } from '../components/QrScannerModal';
import { ChatScreen } from './ChatScreen';
import {
  ListSkeleton,
  Badge,
  Button,
  Card,
  COLORS,
  formatDateTime,
  formatTime,
  SectionTitle,
  TabBar,
} from '../components/Ui';
import { uz } from '../i18n/uz';
import { useAuth } from '../state/AuthContext';
import type {
  ExamItem,
  HomeworkItem,
  MaterialItem,
  NotificationItem,
  ScheduleItem,
  StudentDashboard,
  WhitelistContact,
} from '../types/api';

type Tab = 'home' | 'study' | 'chat' | 'contacts' | 'profile';

interface PickedFile {
  uri: string;
  name: string;
  mimeType?: string;
}

export function StudentScreen() {
  const { user, apiConfig, demoMode, deviceId, activeLock, activateLock } = useAuth();
  const [tab, setTab] = useState<Tab>('home');
  const [refreshing, setRefreshing] = useState(false);
  const [loaded, setLoaded] = useState(false);
  const [scannerOpen, setScannerOpen] = useState(false);

  const [dashboard, setDashboard] = useState<StudentDashboard | null>(null);
  const [schedule, setSchedule] = useState<ScheduleItem[]>([]);
  const [homeworks, setHomeworks] = useState<HomeworkItem[]>([]);
  const [materials, setMaterials] = useState<MaterialItem[]>([]);
  const [exams, setExams] = useState<ExamItem[]>([]);
  const [contacts, setContacts] = useState<WhitelistContact[]>([]);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);

  const [newLabel, setNewLabel] = useState('');
  const [newPhone, setNewPhone] = useState('+998');
  const [contactBusy, setContactBusy] = useState(false);

  // Uyga vazifa topshirish modali
  const [submitHw, setSubmitHw] = useState<HomeworkItem | null>(null);
  const [hwText, setHwText] = useState('');
  const [hwFiles, setHwFiles] = useState<PickedFile[]>([]);
  const [hwBusy, setHwBusy] = useState(false);

  const loadAll = useCallback(async () => {
    setRefreshing(true);
    try {
      const [d, s, h, m, e, c, n] = await Promise.all([
        api.studentDashboard(apiConfig),
        api.studentSchedule(apiConfig),
        api.studentHomeworks(apiConfig),
        api.studentMaterials(apiConfig),
        api.studentExams(apiConfig),
        api.studentContacts(apiConfig),
        api.notifications(apiConfig),
      ]);
      setDashboard(d);
      setSchedule(s);
      setHomeworks(h);
      setMaterials(m);
      setExams(e);
      setContacts(c);
      setNotifications(n);
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : "Ma'lumotlarni yuklab bo'lmadi");
    } finally {
      setRefreshing(false);
      setLoaded(true);
    }
  }, [apiConfig]);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const handleScanned = async (token: string) => {
    const parts = token.split('.');
    const sessionId = Number(parts[1]);
    if (parts[0] !== 'v1' || !Number.isInteger(sessionId) || sessionId <= 0) {
      throw new Error("QR kod formati noto'g'ri");
    }
    const res = await api.scanQr(apiConfig, sessionId, token, deviceId);
    await activateLock(res.policy, res.signature);
    setScannerOpen(false);
    await loadAll();
  };

  const addContact = async () => {
    if (!newLabel.trim() || newPhone.trim().length < 9) {
      Alert.alert('Tekshiring', 'Ism va telefon raqamini kiriting');
      return;
    }
    setContactBusy(true);
    try {
      await api.addContact(apiConfig, newLabel.trim(), newPhone.trim());
      setNewLabel('');
      setNewPhone('+998');
      await loadAll();
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : "Kontakt qo'shilmadi");
    } finally {
      setContactBusy(false);
    }
  };

  const pickFiles = async () => {
    const res = await DocumentPicker.getDocumentAsync({ multiple: true, copyToCacheDirectory: true });
    if (res.canceled) return;
    const picked = res.assets.map((a) => ({
      uri: a.uri,
      name: a.name,
      mimeType: a.mimeType,
    }));
    setHwFiles((prev) => [...prev, ...picked].slice(0, 10));
  };

  const sendHomework = async () => {
    if (!submitHw) return;
    if (!hwText.trim() && hwFiles.length === 0) {
      Alert.alert('Tekshiring', 'Javob matnini yozing yoki fayl biriktiring');
      return;
    }
    setHwBusy(true);
    try {
      const fileIds: number[] = [];
      for (const f of hwFiles) {
        const uploaded = await api.uploadFile(apiConfig, f, 'SUBMISSION');
        fileIds.push(uploaded.id);
      }
      await api.submitHomework(apiConfig, submitHw.id, hwText.trim(), fileIds);
      setSubmitHw(null);
      setHwText('');
      setHwFiles([]);
      await loadAll();
      Alert.alert('Yuborildi', 'Uyga vazifangiz muvaffaqiyatli topshirildi');
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : 'Vazifa yuborilmadi');
    } finally {
      setHwBusy(false);
    }
  };

  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.greeting}>Salom, {user?.fullName}</Text>
          <Text style={styles.subGreeting}>O'quvchi paneli</Text>
        </View>
        <Button title="QR skanerlash" onPress={() => setScannerOpen(true)} style={styles.scanTopBtn} />
      </View>

      {tab === 'chat' ? <View style={{ flex: 1 }}><ChatScreen /></View> : null}

      <ScrollView
        style={tab === 'chat' ? { display: 'none' } : undefined}
        contentContainerStyle={styles.scroll}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void loadAll()} />}
      >
        {!loaded ? <ListSkeleton /> : null}
        {tab === 'home' ? (
          <View>
            <View style={styles.kpiRow}>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>O'rtacha baho</Text>
                <Text style={styles.kpiValue}>
                  {dashboard?.averageGradePercent !== null && dashboard?.averageGradePercent !== undefined
                    ? `${dashboard.averageGradePercent}%`
                    : '—'}
                </Text>
              </Card>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Davomat</Text>
                <Text style={styles.kpiValue}>
                  {dashboard?.attendance.percent !== null && dashboard?.attendance.percent !== undefined
                    ? `${dashboard.attendance.percent}%`
                    : '—'}
                </Text>
              </Card>
            </View>

            <Card style={styles.ctaCard}>
              <Text style={styles.ctaTitle}>Jonli darsga kirish</Text>
              <Text style={styles.ctaDesc}>
                O'qituvchi ko'rsatgan dinamik QR kodni skanerlang va dars fokus rejimini yoqing.
              </Text>
              <Button title="QR kodni skanerlash" onPress={() => setScannerOpen(true)} />
            </Card>

            <SectionTitle title="Bugungi darslar" />
            {(dashboard?.todayLessons ?? []).length === 0 ? (
              <Card><Text style={styles.muted}>Bugun darslar yo'q.</Text></Card>
            ) : (
              dashboard?.todayLessons.map((l) => (
                <Card key={l.id}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>{l.group}</Text>
                    <Badge
                      label={uz.status(l.status)}
                      tone={l.status === 'LIVE' ? 'success' : l.status === 'ENDED' ? 'neutral' : 'primary'}
                    />
                  </View>
                  <Text style={styles.muted}>
                    {formatTime(l.plannedStartAt)} – {formatTime(l.plannedEndAt)}
                  </Text>
                </Card>
              ))
            )}

            <SectionTitle title="Bajarilmagan vazifalar" />
            {(dashboard?.pendingHomeworks ?? []).length === 0 ? (
              <Card><Text style={styles.muted}>Qarz vazifalar yo'q.</Text></Card>
            ) : (
              dashboard?.pendingHomeworks.map((h) => (
                <Card key={h.id}>
                  <Text style={styles.cardTitle}>{h.title}</Text>
                  <Text style={styles.muted}>Muddat: {formatDateTime(h.dueAt)}</Text>
                  <Button
                    title="Topshirish"
                    variant="secondary"
                    onPress={() => {
                      setSubmitHw(h);
                      setHwText('');
                      setHwFiles([]);
                    }}
                    style={styles.mt10}
                  />
                </Card>
              ))
            )}
          </View>
        ) : null}

        {tab === 'study' ? (
          <View>
            <SectionTitle title="Haftalik jadval" />
            {schedule.map((s) => (
              <Card key={s.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{s.subject} · {s.group}</Text>
                  <Badge label={uz.status(s.status)} tone={s.status === 'LIVE' ? 'success' : 'neutral'} />
                </View>
                <Text style={styles.muted}>
                  {formatDateTime(s.plannedStartAt)} · {s.teacher} {s.room ? `(${s.room})` : ''}
                </Text>
              </Card>
            ))}

            <SectionTitle title="Uyga vazifalar" />
            {homeworks.map((h) => (
              <Card key={h.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{h.title}</Text>
                  <Badge
                    label={h.submission ? uz.status(h.submission.status) : 'Kutilmoqda'}
                    tone={h.submission ? 'success' : 'warning'}
                  />
                </View>
                {h.description ? <Text style={styles.body}>{h.description}</Text> : null}
                <Text style={styles.muted}>Muddat: {formatDateTime(h.dueAt)} · Maks: {h.maxScore}</Text>
                <Button
                  title={h.submission ? 'Qayta topshirish' : 'Vazifani topshirish'}
                  variant={h.submission ? 'ghost' : 'secondary'}
                  onPress={() => {
                    setSubmitHw(h);
                    setHwText('');
                    setHwFiles([]);
                  }}
                  style={styles.mt10}
                />
              </Card>
            ))}

            <SectionTitle title="Imtihonlar" />
            {exams.map((e) => (
              <Card key={e.id}>
                <Text style={styles.cardTitle}>{e.title}</Text>
                {e.topics ? <Text style={styles.body}>{e.topics}</Text> : null}
                <Text style={styles.muted}>
                  {formatDateTime(e.scheduledAt)} ({e.durationMin} daqiqa)
                  {e.result ? ` · Natija: ${e.result.score}/${e.result.maxScore}` : ''}
                </Text>
              </Card>
            ))}

            <SectionTitle title="Materiallar" />
            {materials.map((m) => (
              <Card key={m.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{m.title}</Text>
                  {m.visibleDuringLock ? <Badge label="Bloklash paytida ochiq" tone="primary" /> : null}
                </View>
                {m.body ? <Text style={styles.body}>{m.body}</Text> : null}
              </Card>
            ))}
          </View>
        ) : null}

        {tab === 'contacts' ? (
          <View>
            <SectionTitle title="Yangi ruxsat etilgan kontakt" />
            <Card>
              <Text style={styles.muted}>
                Dars paytida qo'ng'iroq qabul qilish uchun qo'shilgan raqamni ota-onangiz tasdiqlashi kerak.
              </Text>
              <TextInput
                value={newLabel}
                onChangeText={setNewLabel}
                placeholder="Masalan: Onam"
                style={styles.input}
              />
              <TextInput
                value={newPhone}
                onChangeText={setNewPhone}
                placeholder="+998901234567"
                keyboardType="phone-pad"
                style={styles.input}
              />
              <Button title="So'rov yuborish" loading={contactBusy} onPress={() => void addContact()} />
            </Card>

            <SectionTitle title="Kontaktlar ro'yxati" />
            {contacts.map((c) => (
              <Card key={c.id}>
                <View style={styles.rowBetween}>
                  <View>
                    <Text style={styles.cardTitle}>{c.label}</Text>
                    <Text style={styles.muted}>{c.phone}</Text>
                  </View>
                  <Badge
                    label={uz.status(c.status)}
                    tone={c.status === 'APPROVED' ? 'success' : c.status === 'REJECTED' ? 'danger' : 'warning'}
                  />
                </View>
                <Button
                  title="O'chirish"
                  variant="ghost"
                  onPress={() => void api.removeContact(apiConfig, c.id).then(loadAll)}
                  style={styles.mt10}
                />
              </Card>
            ))}
          </View>
        ) : null}

        {tab === 'profile' ? (
          <View>
            <NotificationsList items={notifications} onReload={loadAll} />
            <ProfileCard />
          </View>
        ) : null}
      </ScrollView>

      <TabBar
        active={tab}
        onChange={setTab}
        tabs={[
          { key: 'home', label: 'Asosiy', icon: '🏠' },
          { key: 'study', label: 'Jadval', icon: '📅' },
          { key: 'chat', label: 'Suhbat', icon: '💬' },
          { key: 'contacts', label: 'Kontaktlar', icon: '📞' },
          { key: 'profile', label: 'Profil', icon: '👤' },
        ]}
      />

      <QrScannerModal
        visible={scannerOpen}
        demoMode={demoMode}
        onClose={() => setScannerOpen(false)}
        onScanned={handleScanned}
      />

      <Modal visible={submitHw !== null} animationType="slide" onRequestClose={() => setSubmitHw(null)}>
        <SafeAreaView style={styles.root}>
          <View style={styles.topBar}>
            <Text style={styles.greeting}>Vazifa topshirish</Text>
            <Button title="Yopish" variant="ghost" onPress={() => setSubmitHw(null)} style={styles.scanTopBtn} />
          </View>
          <ScrollView contentContainerStyle={styles.scroll}>
            <Card>
              <Text style={styles.cardTitle}>{submitHw?.title}</Text>
              {submitHw?.description ? <Text style={styles.body}>{submitHw.description}</Text> : null}
            </Card>
            <Card>
              <Text style={styles.cardTitle}>Javob matni</Text>
              <TextInput
                value={hwText}
                onChangeText={setHwText}
                placeholder="Yechim yoki izohingizni yozing..."
                multiline
                numberOfLines={4}
                style={[styles.input, styles.textarea]}
              />
              <Button title="Fayl / rasm biriktirish" variant="secondary" onPress={() => void pickFiles()} style={styles.mt10} />
              {hwFiles.map((f, idx) => (
                <Text key={`${f.name}-${idx}`} style={styles.muted}>📎 {f.name}</Text>
              ))}
              <Button title="Yuborish" loading={hwBusy} onPress={() => void sendHomework()} style={styles.mt10} />
            </Card>
          </ScrollView>
        </SafeAreaView>
      </Modal>

      {activeLock ? <FocusLockOverlay lockState={activeLock} materials={materials} /> : null}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.bg },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 16,
    paddingVertical: 12,
    backgroundColor: '#FFFFFF',
    borderBottomWidth: 1,
    borderBottomColor: COLORS.border,
  },
  greeting: { fontSize: 18, fontWeight: '700', color: COLORS.ink },
  subGreeting: { fontSize: 12, color: COLORS.muted },
  scanTopBtn: { paddingVertical: 8, paddingHorizontal: 14 },
  scroll: { padding: 16, paddingBottom: 32 },
  kpiRow: { flexDirection: 'row', gap: 12 },
  kpiCard: { flex: 1 },
  kpiLabel: { fontSize: 12, color: COLORS.muted, fontWeight: '600' },
  kpiValue: { fontSize: 24, fontWeight: '800', color: COLORS.ink, marginTop: 4 },
  ctaCard: { backgroundColor: '#EFF6FF', borderColor: '#BFDBFE' },
  ctaTitle: { fontSize: 16, fontWeight: '700', color: COLORS.ink },
  ctaDesc: { fontSize: 13, color: '#374151', marginTop: 4, marginBottom: 12, lineHeight: 19 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  body: { fontSize: 13, color: '#374151', marginTop: 6, lineHeight: 19 },
  muted: { fontSize: 13, color: COLORS.muted, marginTop: 4 },
  input: {
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginTop: 10,
    fontSize: 14,
    color: COLORS.ink,
    backgroundColor: '#FFFFFF',
  },
  textarea: { minHeight: 100, textAlignVertical: 'top' },
  mt10: { marginTop: 10 },
});
