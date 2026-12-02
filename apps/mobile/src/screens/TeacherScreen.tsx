import * as Device from 'expo-device';
import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  Platform,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api } from '../api/client';
import { LivePhotoCaptureModal } from '../components/LivePhotoCaptureModal';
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
import { ChatScreen } from './ChatScreen';
import type {
  LessonMonitor,
  NotificationItem,
  QrPayload,
  TeacherGroupDetail,
  TeacherGroupSummary,
  TeacherLesson,
} from '../types/api';

type Tab = 'lessons' | 'live' | 'groups' | 'chat' | 'profile';
type GroupSubTab = 'students' | 'syllabus' | 'grades' | 'homeworks';

export function TeacherScreen() {
  const { user, apiConfig, demoMode } = useAuth();
  const [tab, setTab] = useState<Tab>('lessons');
  const [lessons, setLessons] = useState<TeacherLesson[]>([]);
  const [groups, setGroups] = useState<TeacherGroupSummary[]>([]);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [refreshing, setRefreshing] = useState(false);
  const [loaded, setLoaded] = useState(false);

  // Jonli dars holati
  const [startingLessonId, setStartingLessonId] = useState<number | null>(null);
  const [captureNonce, setCaptureNonce] = useState('');
  const [activeSessionId, setActiveSessionId] = useState<number | null>(null);
  const [monitor, setMonitor] = useState<LessonMonitor | null>(null);
  const [qr, setQr] = useState<QrPayload | null>(null);
  const [qrSecLeft, setQrSecLeft] = useState(20);
  const [offlineCodes, setOfflineCodes] = useState<Record<number, string>>({});

  // Guruh tafsilotlari holati
  const [selectedGroupId, setSelectedGroupId] = useState<number | null>(null);
  const [groupDetail, setGroupDetail] = useState<TeacherGroupDetail | null>(null);
  const [groupSubTab, setGroupSubTab] = useState<GroupSubTab>('students');

  // Ish reja forma
  const [topicTitle, setTopicTitle] = useState('');
  const [topicDesc, setTopicDesc] = useState('');

  // Baho forma
  const [gradeStudentId, setGradeStudentId] = useState<number | null>(null);
  const [gradeKind, setGradeKind] = useState<'ACTIVITY' | 'HOMEWORK' | 'EXAM'>('ACTIVITY');
  const [gradeScore, setGradeScore] = useState('9');
  const [gradeMax, setGradeMax] = useState('10');
  const [gradeComment, setGradeComment] = useState('');

  // Uyga vazifa forma
  const [hwTitle, setHwTitle] = useState('');
  const [hwDesc, setHwDesc] = useState('');
  const [hwMax, setHwMax] = useState('100');
  const [subScores, setSubScores] = useState<Record<number, string>>({});

  const loadBase = useCallback(async () => {
    setRefreshing(true);
    try {
      const [list, grpList, notifs] = await Promise.all([
        api.teacherLessons(apiConfig),
        api.teacherGroups(apiConfig),
        api.notifications(apiConfig),
      ]);
      setLessons(list);
      setGroups(grpList);
      setNotifications(notifs);
      const live = list.find((l) => l.session?.status === 'LIVE');
      if (live?.session && !activeSessionId) {
        setActiveSessionId(live.session.id);
      }
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : "Ma'lumotlar yuklanmadi");
    } finally {
      setRefreshing(false);
      setLoaded(true);
    }
  }, [activeSessionId, apiConfig]);

  useEffect(() => {
    void loadBase();
  }, [loadBase]);

  const loadLiveData = useCallback(
    async (sid: number) => {
      try {
        const [m, q] = await Promise.all([
          api.sessionMonitor(apiConfig, sid),
          api.sessionQr(apiConfig, sid),
        ]);
        setMonitor(m);
        setQr(q);
      } catch {
        // Polling xatosi
      }
    },
    [apiConfig]
  );

  const loadGroupDetail = useCallback(
    async (gid: number) => {
      try {
        const detail = await api.teacherGroupDetail(apiConfig, gid);
        setGroupDetail(detail);
        if (detail.students.length > 0 && !gradeStudentId) {
          setGradeStudentId(detail.students[0].id);
        }
      } catch (err) {
        Alert.alert('Xatolik', err instanceof Error ? err.message : 'Guruh yuklanmadi');
      }
    },
    [apiConfig, gradeStudentId]
  );

  useEffect(() => {
    if (tab !== 'live' || !activeSessionId) return;
    void loadLiveData(activeSessionId);
    const id = setInterval(() => {
      void loadLiveData(activeSessionId);
    }, 3000);
    return () => clearInterval(id);
  }, [activeSessionId, loadLiveData, tab]);

  useEffect(() => {
    if (!qr) return;
    const id = setInterval(() => {
      const sec = Math.max(0, Math.ceil((qr.expiresAt - Date.now()) / 1000));
      setQrSecLeft(sec);
    }, 500);
    return () => clearInterval(id);
  }, [qr]);

  const beginStartFlow = async (lessonId: number) => {
    try {
      const res = await api.captureNonce(apiConfig, lessonId);
      setCaptureNonce(res.nonce);
      setStartingLessonId(lessonId);
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : 'Suratga olishga ruxsat olinmadi');
    }
  };

  const handlePhotoCaptured = async (uri: string) => {
    if (!startingLessonId) return;
    const res = await api.startLesson(apiConfig, startingLessonId, uri, captureNonce, {
      platform: Platform.OS,
      model: Device.modelName,
    });
    setStartingLessonId(null);
    setActiveSessionId(res.sessionId);
    setQr(res.qr);
    setTab('live');
    await loadBase();
  };

  const markAttendance = async (studentId: number, status: 'PRESENT' | 'LATE' | 'ABSENT') => {
    if (!monitor || !activeSessionId) return;
    await api.setAttendance(apiConfig, monitor.session.lessonId, [{ studentId, status }]);
    await loadLiveData(activeSessionId);
  };

  const showOfflineCode = async (lockId: number) => {
    try {
      const res = await api.offlineCode(apiConfig, lockId);
      setOfflineCodes((prev) => ({ ...prev, [lockId]: res.code }));
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : 'Oflayn kod olinmadi');
    }
  };

  const createTopic = async () => {
    if (!selectedGroupId || !topicTitle.trim()) return;
    await api.addSyllabusTopic(apiConfig, selectedGroupId, topicTitle.trim(), topicDesc.trim() || undefined);
    setTopicTitle('');
    setTopicDesc('');
    await loadGroupDetail(selectedGroupId);
  };

  const cycleTopicStatus = async (topicId: number, current: 'PLANNED' | 'DONE' | 'SKIPPED') => {
    if (!selectedGroupId) return;
    const next = current === 'PLANNED' ? 'DONE' : current === 'DONE' ? 'SKIPPED' : 'PLANNED';
    await api.setTopicStatus(apiConfig, selectedGroupId, topicId, next);
    await loadGroupDetail(selectedGroupId);
  };

  const submitGrade = async () => {
    if (!selectedGroupId || !gradeStudentId) return;
    const score = Number(gradeScore);
    const maxScore = Number(gradeMax);
    if (Number.isNaN(score) || Number.isNaN(maxScore) || maxScore <= 0) {
      Alert.alert('Tekshiring', "To'g'ri ball kiriting");
      return;
    }
    try {
      await api.addGrade(apiConfig, {
        groupId: selectedGroupId,
        studentId: gradeStudentId,
        kind: gradeKind,
        score,
        maxScore,
        comment: gradeComment.trim() || undefined,
      });
      setGradeComment('');
      await loadGroupDetail(selectedGroupId);
      Alert.alert('Saqlandi', "Baho qo'yildi");
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : "Baho qo'yilmadi");
    }
  };

  const createHomework = async () => {
    if (!selectedGroupId || !hwTitle.trim()) return;
    const dueAt = new Date(Date.now() + 2 * 86400_000).toISOString().slice(0, 16);
    await api.addHomework(apiConfig, selectedGroupId, {
      title: hwTitle.trim(),
      description: hwDesc.trim() || undefined,
      kind: 'FILE',
      dueAt,
      maxScore: Number(hwMax) || 100,
    });
    setHwTitle('');
    setHwDesc('');
    await loadGroupDetail(selectedGroupId);
    Alert.alert('Saqlandi', 'Uyga vazifa berildi');
  };

  const gradeHwSubmission = async (subId: number, maxScore: number) => {
    if (!selectedGroupId) return;
    const score = Number(subScores[subId] ?? maxScore);
    try {
      await api.gradeSubmission(apiConfig, subId, score);
      await loadGroupDetail(selectedGroupId);
      Alert.alert('Tayyor', 'Topshiriq baholandi');
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : 'Baholanmadi');
    }
  };

  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.greeting}>{user?.fullName}</Text>
          <Text style={styles.subGreeting}>O'qituvchi paneli</Text>
        </View>
        {activeSessionId ? (
          <Button title="Jonli monitor" variant="secondary" onPress={() => setTab('live')} style={styles.topBtn} />
        ) : null}
      </View>

      {tab === 'chat' ? <View style={{ flex: 1 }}><ChatScreen /></View> : null}

      <ScrollView
        style={tab === 'chat' ? { display: 'none' } : undefined}
        contentContainerStyle={styles.scroll}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              void loadBase();
              if (selectedGroupId && tab === 'groups') void loadGroupDetail(selectedGroupId);
            }}
          />
        }
      >
        {!loaded ? <ListSkeleton /> : null}
        {tab === 'lessons' ? (
          <View>
            <SectionTitle title="Bugungi darslar" />
            {lessons.length === 0 ? (
              <Card><Text style={styles.muted}>Bugun rejalashtirilgan dars yo'q.</Text></Card>
            ) : (
              lessons.map((l) => (
                <Card key={l.id}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>{l.group.name}</Text>
                    <Badge
                      label={uz.status(l.status)}
                      tone={l.status === 'LIVE' ? 'success' : l.status === 'ENDED' ? 'neutral' : 'primary'}
                    />
                  </View>
                  <Text style={styles.muted}>
                    {formatTime(l.plannedStartAt)} – {formatTime(l.plannedEndAt)}
                  </Text>
                  <View style={styles.mt12}>
                    {l.status === 'SCHEDULED' ? (
                      <Button title="Darsni boshlash (Jonli rasm)" onPress={() => void beginStartFlow(l.id)} />
                    ) : l.session ? (
                      <Button
                        title={l.session.status === 'LIVE' ? 'Jonli kuzatuv va QR kod' : "Darsni ko'rish"}
                        variant="secondary"
                        onPress={() => {
                          setActiveSessionId(l.session!.id);
                          setTab('live');
                        }}
                      />
                    ) : null}
                  </View>
                </Card>
              ))
            )}
          </View>
        ) : null}

        {tab === 'live' ? (
          <View>
            {!activeSessionId || !monitor ? (
              <Card>
                <Text style={styles.muted}>Faol dars sessiyasi tanlanmagan. "Darslar" bo'limidan darsni boshlang.</Text>
              </Card>
            ) : (
              <>
                <Card>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>Dinamik dars QR kodi</Text>
                    <Badge
                      label={`${uz.status(monitor.session.status)} · ${qrSecLeft} soniya`}
                      tone={monitor.session.status === 'LIVE' ? 'success' : 'neutral'}
                    />
                  </View>
                  {qr && monitor.session.status === 'LIVE' ? (
                    <View style={styles.qrCenter}>
                      <QRCode value={qr.token} size={190} />
                      <Text style={styles.qrToken}>{qr.token}</Text>
                    </View>
                  ) : (
                    <Text style={styles.muted}>Dars yakunlangan.</Text>
                  )}
                  {monitor.session.status === 'LIVE' ? (
                    <View style={styles.actionsRow}>
                      <Button
                        title="Hammasini ochish"
                        variant="secondary"
                        onPress={() =>
                          void api
                            .overrideSession(apiConfig, activeSessionId, "O'qituvchi ruxsat berdi")
                            .then(() => loadLiveData(activeSessionId))
                        }
                        style={styles.flexBtn}
                      />
                      <Button
                        title="Darsni tugatish"
                        variant="danger"
                        onPress={() =>
                          void api
                            .endSession(apiConfig, activeSessionId)
                            .then(() => Promise.all([loadLiveData(activeSessionId), loadBase()]))
                        }
                        style={styles.flexBtn}
                      />
                    </View>
                  ) : null}
                </Card>

                <SectionTitle title={`O'quvchilar (${monitor.students.length})`} />
                {monitor.students.map((st) => (
                  <Card key={st.studentId}>
                    <View style={styles.rowBetween}>
                      <Text style={styles.cardTitle}>{st.fullName}</Text>
                      <Badge
                        label={st.lockStatus ? uz.status(st.lockStatus) : 'Skanerlamagan'}
                        tone={st.lockStatus === 'LOCKED' ? 'success' : st.lockStatus === 'UNLOCKED' ? 'neutral' : 'warning'}
                      />
                    </View>
                    <Text style={styles.muted}>
                      Davomat: {st.attendance ?? '—'} · Rejim: {st.enforcementMode ?? '—'}
                      {st.tamperCount > 0 ? ` · Tamper: ${st.tamperCount}` : ''}
                    </Text>

                    <View style={styles.attRow}>
                      {(['PRESENT', 'LATE', 'ABSENT'] as const).map((status) => (
                        <Pressable
                          key={status}
                          onPress={() => void markAttendance(st.studentId, status)}
                          style={[
                            styles.attPill,
                            st.attendance === status && styles.attPillActive,
                          ]}
                        >
                          <Text style={[styles.attText, st.attendance === status && styles.attTextActive]}>
                            {status === 'PRESENT' ? 'Keldi' : status === 'LATE' ? 'Kech' : 'Kelmadi'}
                          </Text>
                        </Pressable>
                      ))}
                    </View>

                    {st.lockId && st.lockStatus === 'LOCKED' ? (
                      <View style={styles.actionsRow}>
                        <Button
                          title="Telefonni ochish"
                          variant="ghost"
                          onPress={() =>
                            void api
                              .overrideLock(apiConfig, st.lockId!, "O'qituvchi ruxsati")
                              .then(() => loadLiveData(activeSessionId))
                          }
                          style={styles.flexBtn}
                        />
                        <Button
                          title="Oflayn kod"
                          variant="secondary"
                          onPress={() => void showOfflineCode(st.lockId!)}
                          style={styles.flexBtn}
                        />
                      </View>
                    ) : null}
                    {st.lockId && offlineCodes[st.lockId] ? (
                      <Text style={styles.codeBox}>Oflayn kod: {offlineCodes[st.lockId]}</Text>
                    ) : null}
                  </Card>
                ))}
              </>
            )}
          </View>
        ) : null}

        {tab === 'groups' ? (
          <View>
            {!selectedGroupId || !groupDetail ? (
              <View>
                <SectionTitle title="Guruhlarim" />
                {groups.length === 0 ? (
                  <Card><Text style={styles.muted}>Sizga biriktirilgan guruh yo'q.</Text></Card>
                ) : (
                  groups.map((g) => (
                    <Card key={g.id}>
                      <View style={styles.rowBetween}>
                        <Text style={styles.cardTitle}>{g.name}</Text>
                        <Badge label={`${g.studentsCount} o'quvchi`} tone="primary" />
                      </View>
                      <Text style={styles.muted}>{g.subject}</Text>
                      <Button
                        title="Guruhni ochish"
                        variant="secondary"
                        onPress={() => {
                          setSelectedGroupId(g.id);
                          void loadGroupDetail(g.id);
                        }}
                        style={styles.mt10}
                      />
                    </Card>
                  ))
                )}
              </View>
            ) : (
              <View>
                <View style={styles.rowBetween}>
                  <Text style={styles.sectionHeaderText}>
                    {groupDetail.group.name} ({groupDetail.group.subject})
                  </Text>
                  <Button
                    title="← Guruhlar"
                    variant="ghost"
                    onPress={() => {
                      setSelectedGroupId(null);
                      setGroupDetail(null);
                    }}
                    style={styles.topBtn}
                  />
                </View>

                <View style={styles.subTabs}>
                  {(
                    [
                      ['students', "O'quvchi"],
                      ['syllabus', 'Ish reja'],
                      ['grades', 'Baholar'],
                      ['homeworks', 'Vazifa'],
                    ] as const
                  ).map(([k, label]) => (
                    <Pressable
                      key={k}
                      onPress={() => setGroupSubTab(k)}
                      style={[styles.subTab, groupSubTab === k && styles.subTabActive]}
                    >
                      <Text style={[styles.subTabText, groupSubTab === k && styles.subTabTextActive]}>
                        {label}
                      </Text>
                    </Pressable>
                  ))}
                </View>

                {groupSubTab === 'students' ? (
                  <View>
                    <Card>
                      <Text style={styles.muted}>
                        O'rtacha baho: {groupDetail.stats.averagePercent ?? '—'}% · Davomat: {groupDetail.stats.attendancePercent ?? '—'}%
                      </Text>
                    </Card>
                    {groupDetail.students.map((s) => (
                      <Card key={s.id}>
                        <Text style={styles.cardTitle}>{s.fullName}</Text>
                        <Text style={styles.muted}>{s.phone}</Text>
                      </Card>
                    ))}
                  </View>
                ) : null}

                {groupSubTab === 'syllabus' ? (
                  <View>
                    <Card>
                      <Text style={styles.cardTitle}>Yangi mavzu qo'shish</Text>
                      <TextInput value={topicTitle} onChangeText={setTopicTitle} placeholder="Mavzu nomi" style={styles.input} />
                      <TextInput value={topicDesc} onChangeText={setTopicDesc} placeholder="Izoh (ixtiyoriy)" style={styles.input} />
                      <Button title="Mavzu qo'shish" onPress={() => void createTopic()} style={styles.mt10} />
                    </Card>
                    {groupDetail.topics.map((t) => (
                      <Card key={t.id}>
                        <View style={styles.rowBetween}>
                          <Text style={styles.cardTitle}>{t.orderNo}. {t.title}</Text>
                          <Badge
                            label={uz.status(t.status)}
                            tone={t.status === 'DONE' ? 'success' : t.status === 'SKIPPED' ? 'warning' : 'neutral'}
                          />
                        </View>
                        {t.description ? <Text style={styles.muted}>{t.description}</Text> : null}
                        <Button
                          title="Holatni almashtirish"
                          variant="ghost"
                          onPress={() => void cycleTopicStatus(t.id, t.status)}
                          style={styles.mt10}
                        />
                      </Card>
                    ))}
                  </View>
                ) : null}

                {groupSubTab === 'grades' ? (
                  <View>
                    <Card>
                      <Text style={styles.cardTitle}>Yangi baho qo'yish</Text>
                      <View style={styles.chipWrap}>
                        {groupDetail.students.map((s) => (
                          <Pressable
                            key={s.id}
                            onPress={() => setGradeStudentId(s.id)}
                            style={[styles.attPill, gradeStudentId === s.id && styles.attPillActive]}
                          >
                            <Text style={[styles.attText, gradeStudentId === s.id && styles.attTextActive]}>
                              {s.fullName}
                            </Text>
                          </Pressable>
                        ))}
                      </View>
                      <View style={styles.chipWrap}>
                        {(['ACTIVITY', 'HOMEWORK', 'EXAM'] as const).map((k) => (
                          <Pressable
                            key={k}
                            onPress={() => setGradeKind(k)}
                            style={[styles.attPill, gradeKind === k && styles.attPillActive]}
                          >
                            <Text style={[styles.attText, gradeKind === k && styles.attTextActive]}>{uz.gradeKind(k)}</Text>
                          </Pressable>
                        ))}
                      </View>
                      <View style={styles.actionsRow}>
                        <TextInput value={gradeScore} onChangeText={setGradeScore} placeholder="Ball" keyboardType="numeric" style={[styles.input, styles.flexBtn]} />
                        <TextInput value={gradeMax} onChangeText={setGradeMax} placeholder="Maks" keyboardType="numeric" style={[styles.input, styles.flexBtn]} />
                      </View>
                      <TextInput value={gradeComment} onChangeText={setGradeComment} placeholder="Izoh" style={styles.input} />
                      <Button title="Bahoni saqlash" onPress={() => void submitGrade()} style={styles.mt10} />
                    </Card>
                    {groupDetail.grades.map((g) => (
                      <Card key={g.id}>
                        <View style={styles.rowBetween}>
                          <Text style={styles.cardTitle}>{g.studentName} · {g.kind}</Text>
                          <Badge label={`${g.score}/${g.maxScore}`} tone="primary" />
                        </View>
                        {g.comment ? <Text style={styles.muted}>{g.comment}</Text> : null}
                        <Text style={styles.muted}>{formatDateTime(g.gradedAt)}</Text>
                      </Card>
                    ))}
                  </View>
                ) : null}

                {groupSubTab === 'homeworks' ? (
                  <View>
                    <Card>
                      <Text style={styles.cardTitle}>Yangi uyga vazifa</Text>
                      <TextInput value={hwTitle} onChangeText={setHwTitle} placeholder="Sarlavha" style={styles.input} />
                      <TextInput value={hwDesc} onChangeText={setHwDesc} placeholder="Tavsif" style={styles.input} />
                      <TextInput value={hwMax} onChangeText={setHwMax} placeholder="Maksimal ball (100)" keyboardType="numeric" style={styles.input} />
                      <Button title="Vazifa berish (2 kun muddat)" onPress={() => void createHomework()} style={styles.mt10} />
                    </Card>
                    {groupDetail.homeworks.map((h) => (
                      <Card key={h.id}>
                        <View style={styles.rowBetween}>
                          <Text style={styles.cardTitle}>{h.title}</Text>
                          <Badge label={`${h.submissions.length} javob`} tone="primary" />
                        </View>
                        <Text style={styles.muted}>Muddat: {formatDateTime(h.dueAt)} · Maks: {h.maxScore}</Text>
                        {h.submissions.map((sub) => (
                          <View key={sub.id} style={styles.subBox}>
                            <View style={styles.rowBetween}>
                              <Text style={styles.subName}>{sub.studentName}</Text>
                              <Badge label={uz.status(sub.status)} tone={sub.status === 'GRADED' ? 'success' : 'warning'} />
                            </View>
                            {sub.text ? <Text style={styles.muted}>{sub.text}</Text> : null}
                            {sub.status !== 'GRADED' ? (
                              <View style={styles.actionsRow}>
                                <TextInput
                                  value={subScores[sub.id] ?? String(sub.maxScore)}
                                  onChangeText={(v) => setSubScores((p) => ({ ...p, [sub.id]: v }))}
                                  keyboardType="numeric"
                                  style={[styles.input, styles.flexBtn, { marginTop: 0 }]}
                                />
                                <Button
                                  title="Baholash"
                                  variant="secondary"
                                  onPress={() => void gradeHwSubmission(sub.id, sub.maxScore)}
                                  style={styles.flexBtn}
                                />
                              </View>
                            ) : null}
                          </View>
                        ))}
                      </Card>
                    ))}
                  </View>
                ) : null}
              </View>
            )}
          </View>
        ) : null}

        {tab === 'profile' ? (
          <View>
            <NotificationsList items={notifications} onReload={loadBase} />
            <ProfileCard />
          </View>
        ) : null}
      </ScrollView>

      <TabBar
        active={tab}
        onChange={setTab}
        tabs={[
          { key: 'lessons', label: 'Darslar', icon: '📅' },
          { key: 'live', label: 'Jonli', icon: '🔴' },
          { key: 'groups', label: 'Guruhlar', icon: '👥' },
          { key: 'chat', label: 'Suhbat', icon: '💬' },
          { key: 'profile', label: 'Profil', icon: '👤' },
        ]}
      />

      <LivePhotoCaptureModal
        visible={startingLessonId !== null}
        demoMode={demoMode}
        onClose={() => setStartingLessonId(null)}
        onCaptured={handlePhotoCaptured}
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
  topBtn: { paddingVertical: 8, paddingHorizontal: 12 },
  scroll: { padding: 16, paddingBottom: 32 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  muted: { fontSize: 13, color: COLORS.muted, marginTop: 4 },
  mt10: { marginTop: 10 },
  mt12: { marginTop: 12 },
  qrCenter: { alignItems: 'center', paddingVertical: 18, gap: 10 },
  qrToken: { fontSize: 11, color: COLORS.muted, fontFamily: Platform.OS === 'ios' ? 'Menlo' : 'monospace' },
  actionsRow: { flexDirection: 'row', gap: 10, marginTop: 10, alignItems: 'center' },
  flexBtn: { flex: 1 },
  attRow: { flexDirection: 'row', gap: 8, marginTop: 10 },
  attPill: {
    paddingVertical: 6,
    paddingHorizontal: 12,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: COLORS.border,
    backgroundColor: '#FFFFFF',
  },
  attPillActive: { backgroundColor: COLORS.primarySoft, borderColor: COLORS.primary },
  attText: { fontSize: 12, fontWeight: '600', color: COLORS.muted },
  attTextActive: { color: COLORS.primary },
  codeBox: {
    marginTop: 10,
    padding: 8,
    borderRadius: 8,
    backgroundColor: COLORS.primarySoft,
    color: COLORS.primary,
    fontWeight: '700',
  },
  sectionHeaderText: { fontSize: 16, fontWeight: '700', color: COLORS.ink, flex: 1 },
  subTabs: { flexDirection: 'row', gap: 6, marginVertical: 10 },
  subTab: { flex: 1, paddingVertical: 8, borderRadius: 10, backgroundColor: '#E5E7EB', alignItems: 'center' },
  subTabActive: { backgroundColor: COLORS.primary },
  subTabText: { fontSize: 12, fontWeight: '600', color: COLORS.ink },
  subTabTextActive: { color: '#FFFFFF' },
  input: {
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginTop: 8,
    fontSize: 14,
    color: COLORS.ink,
    backgroundColor: '#FFFFFF',
  },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 },
  subBox: { marginTop: 10, paddingTop: 10, borderTopWidth: 1, borderTopColor: COLORS.border },
  subName: { fontSize: 14, fontWeight: '600', color: COLORS.ink },
});
