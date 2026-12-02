import React, { useCallback, useEffect, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api } from '../api/client';
import { NotificationsList, ProfileCard } from '../components/ProfileAndNotifications';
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
  ChildAttendance,
  ChildGrade,
  ChildStatus,
  ExamItem,
  HomeworkItem,
  NotificationItem,
  ParentChild,
  WhitelistRequest,
} from '../types/api';

type Tab = 'children' | 'requests' | 'profile';

export function ParentScreen() {
  const { user, apiConfig } = useAuth();
  const [tab, setTab] = useState<Tab>('children');
  const [refreshing, setRefreshing] = useState(false);
  const [loaded, setLoaded] = useState(false);

  const [children, setChildren] = useState<ParentChild[]>([]);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [status, setStatus] = useState<ChildStatus | null>(null);
  const [attendance, setAttendance] = useState<ChildAttendance | null>(null);
  const [grades, setGrades] = useState<ChildGrade[]>([]);
  const [homeworks, setHomeworks] = useState<HomeworkItem[]>([]);
  const [exams, setExams] = useState<ExamItem[]>([]);
  const [requests, setRequests] = useState<WhitelistRequest[]>([]);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [offlineCodeText, setOfflineCodeText] = useState<string | null>(null);

  const loadChildDetails = useCallback(
    async (cid: number) => {
      const [st, att, gr, hw, ex] = await Promise.all([
        api.childStatus(apiConfig, cid),
        api.childAttendance(apiConfig, cid),
        api.childGrades(apiConfig, cid),
        api.childHomeworks(apiConfig, cid),
        api.childExams(apiConfig, cid),
      ]);
      setStatus(st);
      setAttendance(att);
      setGrades(gr);
      setHomeworks(hw);
      setExams(ex);
      setOfflineCodeText(null);
    },
    [apiConfig]
  );

  const loadAll = useCallback(async () => {
    setRefreshing(true);
    try {
      const [kids, reqs, notifs] = await Promise.all([
        api.parentChildren(apiConfig),
        api.whitelistRequests(apiConfig),
        api.notifications(apiConfig),
      ]);
      setChildren(kids);
      setRequests(reqs);
      setNotifications(notifs);
      const cid = selectedId ?? kids[0]?.id ?? null;
      if (cid) {
        setSelectedId(cid);
        await loadChildDetails(cid);
      }
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : "Ma'lumotlar yuklanmadi");
    } finally {
      setRefreshing(false);
      setLoaded(true);
    }
  }, [apiConfig, loadChildDetails, selectedId]);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const decide = async (id: number, approve: boolean) => {
    await api.decideWhitelistRequest(apiConfig, id, approve);
    await loadAll();
  };

  const fetchOfflineCode = async (lockId: number) => {
    try {
      const res = await api.offlineCode(apiConfig, lockId);
      setOfflineCodeText(res.code);
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : 'Kod olinmadi');
    }
  };

  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.greeting}>{user?.fullName}</Text>
          <Text style={styles.subGreeting}>Ota-ona nazorat paneli</Text>
        </View>
        {requests.length > 0 ? <Badge label={`${requests.length} so'rov`} tone="warning" /> : null}
      </View>

      <ScrollView
        contentContainerStyle={styles.scroll}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void loadAll()} />}
      >
        {!loaded ? <ListSkeleton /> : null}
        {tab === 'children' ? (
          <View>
            {children.length > 1 ? (
              <View style={styles.kidChips}>
                {children.map((c) => (
                  <Button
                    key={c.id}
                    title={c.fullName}
                    variant={c.id === selectedId ? 'primary' : 'ghost'}
                    onPress={() => {
                      setSelectedId(c.id);
                      void loadChildDetails(c.id);
                    }}
                    style={styles.kidChip}
                  />
                ))}
              </View>
            ) : null}

            {status ? (
              <Card>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>
                    {children.find((c) => c.id === selectedId)?.fullName ?? 'Farzand'}
                  </Text>
                  <Badge
                    label={status.online ? 'Onlayn' : 'Oflayn'}
                    tone={status.online ? 'success' : 'neutral'}
                  />
                </View>

                <View style={styles.statusRow}>
                  <Badge
                    label={status.inLesson ? `Darsda: ${status.lessonGroup ?? ''}` : 'Hozir darsda emas'}
                    tone={status.inLesson ? 'primary' : 'neutral'}
                  />
                  {status.lock ? (
                    <Badge
                      label={`Telefon: ${uz.status(status.lock.status)} (${uz.lockMode(status.lock.enforcementMode)})`}
                      tone={status.lock.enforcementMode === 'NONE' ? 'warning' : 'success'}
                    />
                  ) : null}
                </View>

                {status.lessonPlannedEndAt ? (
                  <Text style={styles.muted}>
                    Dars tugashi: {formatTime(status.lessonPlannedEndAt)}
                  </Text>
                ) : null}

                {status.lock?.id ? (
                  <View style={styles.mt10}>
                    <Button
                      title="Oflayn ochish kodini ko'rish"
                      variant="secondary"
                      onPress={() => void fetchOfflineCode(status.lock!.id!)}
                    />
                    {offlineCodeText ? (
                      <Text style={styles.codeBox}>Oflayn kod (10 daqiqa amal qiladi): {offlineCodeText}</Text>
                    ) : null}
                  </View>
                ) : null}
              </Card>
            ) : null}

            <SectionTitle title="Davomat" />
            <Card>
              <Text style={styles.kpi}>
                Umumiy davomat: {attendance?.summary.percent !== null && attendance?.summary.percent !== undefined ? `${attendance.summary.percent}%` : '—'}
              </Text>
              {(attendance?.rows ?? []).slice(0, 5).map((r) => (
                <View key={r.id} style={styles.listRow}>
                  <Text style={styles.listTitle}>{r.group}</Text>
                  <Badge label={uz.status(r.status)} tone={r.status === 'PRESENT' ? 'success' : r.status === 'LATE' ? 'warning' : 'danger'} />
                </View>
              ))}
            </Card>

            <SectionTitle title="So'nggi baholar" />
            {grades.length === 0 ? (
              <Card><Text style={styles.muted}>Baholar hali yo'q.</Text></Card>
            ) : (
              grades.map((g) => (
                <Card key={g.id}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>{g.kind}</Text>
                    <Badge label={`${g.score} / ${g.maxScore}`} tone="primary" />
                  </View>
                  {g.comment ? <Text style={styles.body}>{g.comment}</Text> : null}
                  <Text style={styles.muted}>{formatDateTime(g.gradedAt)}</Text>
                </Card>
              ))
            )}

            <SectionTitle title="Uyga vazifalar" />
            {homeworks.length === 0 ? (
              <Card><Text style={styles.muted}>Vazifalar yo'q.</Text></Card>
            ) : (
              homeworks.map((h) => (
                <Card key={h.id}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>{h.title}</Text>
                    <Badge
                      label={h.submission ? uz.status(h.submission.status) : 'Kutilmoqda'}
                      tone={h.submission ? 'success' : 'warning'}
                    />
                  </View>
                  <Text style={styles.muted}>Muddat: {formatDateTime(h.dueAt)}</Text>
                </Card>
              ))
            )}

            <SectionTitle title="Imtihonlar" />
            {exams.length === 0 ? (
              <Card><Text style={styles.muted}>Rejalashtirilgan imtihonlar yo'q.</Text></Card>
            ) : (
              exams.map((e) => (
                <Card key={e.id}>
                  <Text style={styles.cardTitle}>{e.title}</Text>
                  <Text style={styles.muted}>
                    {formatDateTime(e.scheduledAt)} ({e.durationMin} daqiqa)
                    {e.result ? ` · Natija: ${e.result.score}/${e.result.maxScore}` : ''}
                  </Text>
                </Card>
              ))
            )}
          </View>
        ) : null}

        {tab === 'requests' ? (
          <View>
            <SectionTitle title="Ruxsat etiladigan kontakt so'rovlari" />
            {requests.length === 0 ? (
              <Card><Text style={styles.muted}>Tasdiqlanadigan kontakt so'rovlari yo'q.</Text></Card>
            ) : (
              requests.map((r) => (
                <Card key={r.id}>
                  <Text style={styles.cardTitle}>{r.label}</Text>
                  <Text style={styles.muted}>{r.phone}</Text>
                  <View style={styles.actionsRow}>
                    <Button title="Tasdiqlash" onPress={() => void decide(r.id, true)} style={styles.flexBtn} />
                    <Button title="Rad etish" variant="danger" onPress={() => void decide(r.id, false)} style={styles.flexBtn} />
                  </View>
                </Card>
              ))
            )}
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
          { key: 'children', label: 'Farzandlar', icon: '👨‍👩‍👧' },
          { key: 'requests', label: "So'rovlar" },
          { key: 'profile', label: 'Profil', icon: '👤' },
        ]}
      />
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
  scroll: { padding: 16, paddingBottom: 32 },
  kidChips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 },
  kidChip: { paddingVertical: 8, paddingHorizontal: 14 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  statusRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  kpi: { fontSize: 16, fontWeight: '700', color: COLORS.ink, marginBottom: 8 },
  listRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingTop: 8,
    marginTop: 8,
    borderTopWidth: 1,
    borderTopColor: COLORS.border,
  },
  listTitle: { fontSize: 14, color: COLORS.ink, fontWeight: '500' },
  body: { fontSize: 13, color: '#374151', marginTop: 6 },
  muted: { fontSize: 13, color: COLORS.muted, marginTop: 4 },
  actionsRow: { flexDirection: 'row', gap: 10, marginTop: 12 },
  flexBtn: { flex: 1 },
  mt10: { marginTop: 10 },
  codeBox: {
    marginTop: 10,
    padding: 10,
    borderRadius: 10,
    backgroundColor: COLORS.primarySoft,
    color: COLORS.primary,
    fontWeight: '700',
    fontSize: 14,
  },
});
