import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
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
  SectionTitle,
  TabBar,
} from '../components/Ui';
import { uz } from '../i18n/uz';
import { useAuth } from '../state/AuthContext';
import type {
  AdminCatalog,
  AdminDashboard,
  AdminDevice,
  AdminExam,
  AdminGroup,
  AdminUser,
  AuditLogItem,
  NotificationItem,
  Role,
} from '../types/api';

type Tab = 'overview' | 'users' | 'groups' | 'devices' | 'profile';

export function AdminScreen() {
  const { user, apiConfig } = useAuth();
  const [tab, setTab] = useState<Tab>('overview');
  const [refreshing, setRefreshing] = useState(false);
  const [loaded, setLoaded] = useState(false);

  const [dashboard, setDashboard] = useState<AdminDashboard | null>(null);
  const [auditLogs, setAuditLogs] = useState<AuditLogItem[]>([]);
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [roleFilter, setRoleFilter] = useState<Role | undefined>(undefined);
  const [search, setSearch] = useState('');
  const [catalog, setCatalog] = useState<AdminCatalog>({ subjects: [], rooms: [] });
  const [groups, setGroups] = useState<AdminGroup[]>([]);
  const [exams, setExams] = useState<AdminExam[]>([]);
  const [devices, setDevices] = useState<AdminDevice[]>([]);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);

  // Foydalanuvchi yaratish
  const [newRole, setNewRole] = useState<Role>('STUDENT');
  const [newName, setNewName] = useState('');
  const [newPhone, setNewPhone] = useState('+998');
  const [newPass, setNewPass] = useState('12345678');

  // Fan / xona / guruh yaratish
  const [subjectName, setSubjectName] = useState('');
  const [roomName, setRoomName] = useState('');
  const [groupName, setGroupName] = useState('');
  const [examTitle, setExamTitle] = useState('');

  const loadAll = useCallback(async () => {
    setRefreshing(true);
    try {
      const [d, logs, us, cat, grps, exs, devs, notifs] = await Promise.all([
        api.adminDashboard(apiConfig),
        api.adminAuditLogs(apiConfig),
        api.adminUsers(apiConfig, roleFilter, search),
        api.adminCatalog(apiConfig),
        api.adminGroups(apiConfig),
        api.adminExams(apiConfig),
        api.adminDevices(apiConfig),
        api.notifications(apiConfig),
      ]);
      setDashboard(d);
      setAuditLogs(logs);
      setUsers(us);
      setCatalog(cat);
      setGroups(grps);
      setExams(exs);
      setDevices(devs);
      setNotifications(notifs);
    } catch (err) {
      Alert.alert('Xatolik', err instanceof Error ? err.message : "Ma'lumotlar yuklanmadi");
    } finally {
      setRefreshing(false);
      setLoaded(true);
    }
  }, [apiConfig, roleFilter, search]);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const createUser = async () => {
    if (!newName.trim() || newPhone.trim().length < 9 || newPass.length < 8) {
      Alert.alert('Tekshiring', 'Ism, telefon va kamida 8 belgili parol kiriting');
      return;
    }
    try {
      await api.createUser(apiConfig, {
        role: newRole,
        fullName: newName.trim(),
        phone: newPhone.trim(),
        password: newPass,
      });
      setNewName('');
      setNewPhone('+998');
      await loadAll();
      Alert.alert('Tayyor', "Foydalanuvchi qo'shildi");
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : "Qo'shib bo'lmadi");
    }
  };

  const addGroup = async () => {
    const subj = catalog.subjects[0];
    const teacher = users.find((u) => u.role === 'TEACHER');
    if (!groupName.trim() || !subj || !teacher) {
      Alert.alert('Tekshiring', "Guruh nomi, kamida 1 fan va 1 o'qituvchi kerak");
      return;
    }
    await api.createGroup(apiConfig, {
      name: groupName.trim(),
      subjectId: subj.id,
      teacherId: teacher.id,
      roomId: catalog.rooms[0]?.id,
    });
    setGroupName('');
    await loadAll();
  };

  const addExam = async () => {
    const grp = groups[0];
    if (!examTitle.trim() || !grp) {
      Alert.alert('Tekshiring', 'Imtihon nomi va guruh kerak');
      return;
    }
    const scheduledAt = new Date(Date.now() + 3 * 86400_000).toISOString().slice(0, 16);
    await api.createExam(apiConfig, {
      groupId: grp.id,
      title: examTitle.trim(),
      scheduledAt,
      durationMin: 60,
    });
    setExamTitle('');
    await loadAll();
  };

  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.greeting}>{user?.fullName}</Text>
          <Text style={styles.subGreeting}>Boshqaruv paneli</Text>
        </View>
        <Badge label="Administrator" tone="primary" />
      </View>

      <ScrollView
        contentContainerStyle={styles.scroll}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void loadAll()} />}
      >
        {!loaded ? <ListSkeleton /> : null}
        {tab === 'overview' ? (
          <View>
            <View style={styles.kpiGrid}>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>O'quvchilar</Text>
                <Text style={styles.kpiValue}>{dashboard?.counts.STUDENT ?? 0}</Text>
              </Card>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>O'qituvchilar</Text>
                <Text style={styles.kpiValue}>{dashboard?.counts.TEACHER ?? 0}</Text>
              </Card>
            </View>
            <View style={styles.kpiGrid}>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Guruhlar</Text>
                <Text style={styles.kpiValue}>{dashboard?.groupsCount ?? 0}</Text>
              </Card>
              <Card style={styles.kpiCard}>
                <Text style={styles.kpiLabel}>Jonli darslar</Text>
                <Text style={styles.kpiValue}>{dashboard?.liveSessionsCount ?? 0}</Text>
              </Card>
            </View>

            <SectionTitle title="Audit jurnali" />
            {auditLogs.map((l) => (
              <Card key={l.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{l.action}</Text>
                  <Badge label={`${l.entityType} #${l.entityId}`} tone="neutral" />
                </View>
                <Text style={styles.muted}>
                  {l.actorName ?? 'Tizim'} · {formatDateTime(l.createdAt)}
                </Text>
              </Card>
            ))}
          </View>
        ) : null}

        {tab === 'users' ? (
          <View>
            <Card>
              <Text style={styles.cardTitle}>Yangi foydalanuvchi</Text>
              <View style={styles.chipRow}>
                {(['STUDENT', 'TEACHER', 'PARENT', 'ADMIN'] as const).map((r) => (
                  <Pressable
                    key={r}
                    onPress={() => setNewRole(r)}
                    style={[styles.pill, newRole === r && styles.pillActive]}
                  >
                    <Text style={[styles.pillText, newRole === r && styles.pillTextActive]}>{uz.role(r)}</Text>
                  </Pressable>
                ))}
              </View>
              <TextInput value={newName} onChangeText={setNewName} placeholder="F.I.Sh" style={styles.input} />
              <TextInput value={newPhone} onChangeText={setNewPhone} placeholder="+998901234567" keyboardType="phone-pad" style={styles.input} />
              <TextInput value={newPass} onChangeText={setNewPass} placeholder="Parol (min 8)" style={styles.input} />
              <Button title="Foydalanuvchi qo'shish" onPress={() => void createUser()} style={styles.mt10} />
            </Card>

            <SectionTitle title="Qidirish va filtr" />
            <TextInput value={search} onChangeText={setSearch} placeholder="Ism yoki telefon..." style={styles.input} />
            <View style={styles.chipRow}>
              <Pressable onPress={() => setRoleFilter(undefined)} style={[styles.pill, !roleFilter && styles.pillActive]}>
                <Text style={[styles.pillText, !roleFilter && styles.pillTextActive]}>Barchasi</Text>
              </Pressable>
              {(['STUDENT', 'TEACHER', 'PARENT'] as const).map((r) => (
                <Pressable key={r} onPress={() => setRoleFilter(r)} style={[styles.pill, roleFilter === r && styles.pillActive]}>
                  <Text style={[styles.pillText, roleFilter === r && styles.pillTextActive]}>{uz.role(r)}</Text>
                </Pressable>
              ))}
            </View>

            {users.map((u) => (
              <Card key={u.id}>
                <View style={styles.rowBetween}>
                  <View style={styles.flex1}>
                    <Text style={styles.cardTitle}>{u.fullName}</Text>
                    <Text style={styles.muted}>{u.phone} · {u.role}</Text>
                  </View>
                  <Badge label={uz.status(u.status)} tone={u.status === 'ACTIVE' ? 'success' : 'danger'} />
                </View>
                {u.id !== user?.id ? (
                  <Button
                    title={u.status === 'ACTIVE' ? 'Bloklash' : 'Faollashtirish'}
                    variant={u.status === 'ACTIVE' ? 'ghost' : 'secondary'}
                    onPress={() => void api.toggleUser(apiConfig, u.id).then(loadAll)}
                    style={styles.mt10}
                  />
                ) : null}
              </Card>
            ))}
          </View>
        ) : null}

        {tab === 'groups' ? (
          <View>
            <Card>
              <Text style={styles.cardTitle}>Fanlar va xonalar</Text>
              <Text style={styles.muted}>
                Fanlar: {catalog.subjects.map((s) => s.name).join(', ') || '—'}
              </Text>
              <Text style={styles.muted}>
                Xonalar: {catalog.rooms.map((r) => r.name).join(', ') || '—'}
              </Text>
              <View style={styles.rowGap}>
                <TextInput value={subjectName} onChangeText={setSubjectName} placeholder="Yangi fan" style={[styles.input, styles.flex1]} />
                <Button
                  title="Qo'sh"
                  variant="secondary"
                  onPress={() => {
                    if (!subjectName.trim()) return;
                    void api.createSubject(apiConfig, subjectName.trim()).then(() => {
                      setSubjectName('');
                      return loadAll();
                    });
                  }}
                />
              </View>
              <View style={styles.rowGap}>
                <TextInput value={roomName} onChangeText={setRoomName} placeholder="Yangi xona" style={[styles.input, styles.flex1]} />
                <Button
                  title="Qo'sh"
                  variant="secondary"
                  onPress={() => {
                    if (!roomName.trim()) return;
                    void api.createRoom(apiConfig, roomName.trim()).then(() => {
                      setRoomName('');
                      return loadAll();
                    });
                  }}
                />
              </View>
            </Card>

            <Card>
              <Text style={styles.cardTitle}>Yangi guruh yaratish</Text>
              <TextInput value={groupName} onChangeText={setGroupName} placeholder="Guruh nomi (masalan: Fizika-1)" style={styles.input} />
              <Button title="Guruh qo'shish" onPress={() => void addGroup()} style={styles.mt10} />
            </Card>

            <SectionTitle title="Guruhlar" />
            {groups.map((g) => (
              <Card key={g.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{g.name}</Text>
                  <Badge label={`${g.studentsCount} o'quvchi`} tone="primary" />
                </View>
                <Text style={styles.muted}>
                  {g.subject} · {g.teacher} {g.room ? `· ${g.room}` : ''}
                </Text>
              </Card>
            ))}

            <Card>
              <Text style={styles.cardTitle}>Yangi imtihon</Text>
              <TextInput value={examTitle} onChangeText={setExamTitle} placeholder="Imtihon nomi" style={styles.input} />
              <Button title="Imtihon qo'shish" variant="secondary" onPress={() => void addExam()} style={styles.mt10} />
            </Card>

            <SectionTitle title="Imtihonlar" />
            {exams.map((e) => (
              <Card key={e.id}>
                <Text style={styles.cardTitle}>{e.title} ({e.groupName})</Text>
                <Text style={styles.muted}>{formatDateTime(e.scheduledAt)} · {e.durationMin} daqiqa</Text>
              </Card>
            ))}
          </View>
        ) : null}

        {tab === 'devices' ? (
          <View>
            <SectionTitle title={`Ro'yxatdan o'tgan qurilmalar (${devices.length})`} />
            {devices.map((d) => (
              <Card key={d.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{d.userName} ({d.userRole})</Text>
                  <Badge
                    label={uz.lockMode(d.enforcementMode)}
                    tone={d.enforcementMode === 'NONE' ? 'warning' : 'success'}
                  />
                </View>
                <Text style={styles.muted}>
                  {d.platform} {d.model ?? ''} {d.osVersion ?? ''} · So'nggi faollik: {formatDateTime(d.lastSeenAt)}
                </Text>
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
          { key: 'overview', label: 'Umumiy', icon: '📊' },
          { key: 'users', label: 'Odamlar', icon: '👤' },
          { key: 'groups', label: 'Guruh', icon: '👥' },
          { key: 'devices', label: 'Qurilma', icon: '📱' },
          { key: 'profile', label: 'Profil', icon: '⚙️' },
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
  kpiGrid: { flexDirection: 'row', gap: 12 },
  kpiCard: { flex: 1 },
  kpiLabel: { fontSize: 12, color: COLORS.muted, fontWeight: '600' },
  kpiValue: { fontSize: 24, fontWeight: '800', color: COLORS.ink, marginTop: 4 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  rowGap: { flexDirection: 'row', gap: 8, alignItems: 'center', marginTop: 8 },
  flex1: { flex: 1 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink },
  muted: { fontSize: 13, color: COLORS.muted, marginTop: 4 },
  mt10: { marginTop: 10 },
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
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginVertical: 8 },
  pill: { paddingVertical: 6, paddingHorizontal: 12, borderRadius: 999, borderWidth: 1, borderColor: COLORS.border, backgroundColor: '#FFFFFF' },
  pillActive: { backgroundColor: COLORS.primarySoft, borderColor: COLORS.primary },
  pillText: { fontSize: 12, fontWeight: '600', color: COLORS.muted },
  pillTextActive: { color: COLORS.primary },
});
