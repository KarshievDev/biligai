import { AudioModule, RecordingPresets, setAudioModeAsync, useAudioPlayer, useAudioPlayerStatus, useAudioRecorder, useAudioRecorderState } from 'expo-audio';
import * as DocumentPicker from 'expo-document-picker';
import { File, Paths } from 'expo-file-system';
import * as ImagePicker from 'expo-image-picker';
import * as Sharing from 'expo-sharing';
import { useVideoPlayer, VideoView } from 'expo-video';
import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActionSheetIOS,
  Alert,
  FlatList,
  Image,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { chatApi, type ChatAttachment, type ChatGroup, type ChatMessage } from '../api/chat';
import { COLORS, formatTime } from '../components/Ui';
import { useAuth } from '../state/AuthContext';

const MAX_BYTES = 50 * 1024 * 1024;
const POLL_MS = 3000;

/** Guruhlar ro'yxati → tanlangan guruh chati. */
export function ChatScreen() {
  const { apiConfig } = useAuth();
  const [groups, setGroups] = useState<ChatGroup[]>([]);
  const [open, setOpen] = useState<ChatGroup | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      setGroups(await chatApi.groups(apiConfig));
    } catch (e) {
      Alert.alert('Xatolik', e instanceof Error ? e.message : "Suhbatlarni yuklab bo'lmadi");
    } finally {
      setRefreshing(false);
    }
  }, [apiConfig]);

  useEffect(() => { void load(); }, [load]);

  if (open) {
    return <ChatRoom group={open} onBack={() => { setOpen(null); void load(); }} />;
  }

  return (
    <FlatList
      data={groups}
      keyExtractor={(g) => String(g.id)}
      style={{ backgroundColor: '#fff' }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void load()} />}
      ListEmptyComponent={<Text style={[styles.muted, { textAlign: 'center', marginTop: 40 }]}>Hali guruh suhbatlari yo'q.</Text>}
      renderItem={({ item }) => (
        <Pressable onPress={() => setOpen(item)} android_ripple={{ color: '#E5E7EB' }} style={styles.dialog}>
          <Avatar id={item.id} name={item.name} size={54} />
          <View style={styles.dialogBody}>
            <View style={styles.rowBetween}>
              <Text style={styles.dialogTitle} numberOfLines={1}>{item.name}</Text>
            </View>
            <View style={styles.rowBetween}>
              <Text style={[styles.dialogLast, { flex: 1 }]} numberOfLines={1}>{item.last ?? `${item.subject} · ${item.members} a'zo`}</Text>
              {item.unread > 0 ? <View style={styles.unread}><Text style={styles.unreadText}>{item.unread}</Text></View> : null}
            </View>
          </View>
        </Pressable>
      )}
    />
  );
}

function ChatRoom({ group, onBack }: { group: ChatGroup; onBack: () => void }) {
  const { user, apiConfig } = useAuth();
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const lastId = useRef(0);
  const listRef = useRef<FlatList<ChatMessage>>(null);

  const recorder = useAudioRecorder(RecordingPresets.HIGH_QUALITY);
  const recState = useAudioRecorderState(recorder);
  const [recording, setRecording] = useState(false);

  const merge = useCallback((incoming: ChatMessage[]) => {
    if (!incoming.length) return;
    setMessages((prev) => {
      const map = new Map(prev.map((m) => [m.id, m]));
      incoming.forEach((m) => map.set(m.id, m));
      return [...map.values()].sort((a, b) => a.id - b.id);
    });
    lastId.current = Math.max(lastId.current, ...incoming.map((m) => m.id));
    setTimeout(() => listRef.current?.scrollToEnd({ animated: true }), 50);
  }, []);

  const poll = useCallback(async () => {
    try {
      const r = await chatApi.messages(apiConfig, group.id, lastId.current ? { afterId: lastId.current, limit: 100 } : { limit: 50 });
      if (r.messages.length) {
        merge(r.messages);
        void chatApi.markRead(apiConfig, group.id).catch(() => {});
      }
    } catch {
      // keyingi urinishda
    }
  }, [apiConfig, group.id, merge]);

  useEffect(() => {
    void poll();
    const t = setInterval(() => void poll(), POLL_MS);
    return () => clearInterval(t);
  }, [poll]);

  const sendMessage = async (payload: { body?: string; attachment?: ChatAttachment }) => {
    if (!user) return;
    setSending(true);
    try {
      const m = await chatApi.send(apiConfig, group.id, user, payload);
      merge([m]);
    } catch (e) {
      Alert.alert('Yuborilmadi', e instanceof Error ? e.message : 'Xatolik');
    } finally {
      setSending(false);
    }
  };

  const sendText = async () => {
    const body = text.trim();
    if (!body || sending) return;
    setText('');
    await sendMessage({ body });
  };

  /* ---------- biriktirish ---------- */
  const pickMedia = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images', 'videos'], quality: 0.8 });
    if (res.canceled) return;
    const a = res.assets[0];
    if ((a.fileSize ?? 0) > MAX_BYTES) { Alert.alert('Katta fayl', 'Fayl 50 MB dan oshmasligi kerak'); return; }
    const isVideo = a.type === 'video';
    await sendMessage({
      attachment: {
        uri: a.uri,
        name: a.fileName ?? (isVideo ? 'video.mp4' : 'rasm.jpg'),
        mimeType: a.mimeType ?? (isVideo ? 'video/mp4' : 'image/jpeg'),
        kind: isVideo ? 'VIDEO' : undefined,
        durationSec: isVideo && a.duration ? Math.round(a.duration / 1000) : undefined,
      },
    });
  };

  const captureCamera = async (video: boolean) => {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) { Alert.alert('Ruxsat kerak', 'Kameraga ruxsat bering'); return; }
    const res = await ImagePicker.launchCameraAsync({ mediaTypes: video ? ['videos'] : ['images'], videoMaxDuration: 180, quality: 0.7 });
    if (res.canceled) return;
    const a = res.assets[0];
    if ((a.fileSize ?? 0) > MAX_BYTES) { Alert.alert('Katta fayl', 'Video 50 MB dan oshmasligi kerak'); return; }
    await sendMessage({
      attachment: {
        uri: a.uri,
        name: a.fileName ?? (video ? 'video-xabar.mp4' : 'rasm.jpg'),
        mimeType: a.mimeType ?? (video ? 'video/mp4' : 'image/jpeg'),
        kind: video ? 'VIDEO' : undefined,
        durationSec: video && a.duration ? Math.round(a.duration / 1000) : undefined,
      },
    });
  };

  const pickDocument = async () => {
    const res = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true });
    if (res.canceled) return;
    const a = res.assets[0];
    if ((a.size ?? 0) > MAX_BYTES) { Alert.alert('Katta fayl', 'Fayl 50 MB dan oshmasligi kerak'); return; }
    await sendMessage({ attachment: { uri: a.uri, name: a.name, mimeType: a.mimeType ?? 'application/octet-stream' } });
  };

  const attachMenu = () => {
    const items: Array<[string, () => void]> = [
      ['Galereya (rasm / video)', () => void pickMedia()],
      ['Rasmga olish', () => void captureCamera(false)],
      ['Video xabar yozish', () => void captureCamera(true)],
      ['Fayl', () => void pickDocument()],
    ];
    if (Platform.OS === 'ios') {
      ActionSheetIOS.showActionSheetWithOptions(
        { options: [...items.map((i) => i[0]), 'Bekor qilish'], cancelButtonIndex: items.length },
        (i) => { if (i < items.length) items[i][1](); }
      );
    } else {
      Alert.alert('Biriktirish', undefined, [...items.map(([label, fn]) => ({ text: label, onPress: fn })), { text: 'Bekor qilish', style: 'cancel' as const }]);
    }
  };

  /* ---------- ovoz yozish ---------- */
  const startRecording = async () => {
    try {
      const perm = await AudioModule.requestRecordingPermissionsAsync();
      if (!perm.granted) { Alert.alert('Ruxsat kerak', 'Mikrofonga ruxsat bering'); return; }
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await recorder.prepareToRecordAsync();
      recorder.record();
      setRecording(true);
    } catch (e) {
      Alert.alert('Yozib bo\'lmadi', e instanceof Error ? e.message : 'Xatolik');
    }
  };

  const stopRecording = async (send: boolean) => {
    const durationSec = Math.round((recState.durationMillis ?? 0) / 1000);
    setRecording(false);
    try {
      await recorder.stop();
      await setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true });
    } catch { /* yozuv to'xtatilgan */ }
    const uri = recorder.uri;
    if (send && uri && durationSec >= 1) {
      await sendMessage({ attachment: { uri, name: 'ovozli-xabar.m4a', mimeType: 'audio/mp4', kind: 'AUDIO', durationSec } });
    }
  };

  const remove = (m: ChatMessage) => {
    Alert.alert("Xabarni o'chirish", "Xabar hamma uchun o'chiriladi.", [
      { text: 'Bekor qilish', style: 'cancel' },
      {
        text: "O'chirish", style: 'destructive',
        onPress: () => void chatApi.remove(apiConfig, group.id, m.id).then(() =>
          setMessages((prev) => prev.map((x) => (x.id === m.id ? { ...x, deleted: true, body: null, file: null } : x)))
        ).catch((e) => Alert.alert('Xatolik', e instanceof Error ? e.message : '')),
      },
    ]);
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={Platform.OS === 'ios' ? 90 : 0}>
      <View style={styles.roomHead}>
        <Pressable onPress={onBack} hitSlop={10}><Text style={styles.back}>‹</Text></Pressable>
        <Avatar id={group.id} name={group.name} size={40} />
        <View style={{ flex: 1, marginLeft: 12 }}>
          <Text style={styles.title} numberOfLines={1}>{group.name}</Text>
          <Text style={[styles.muted, { marginTop: 0 }]}>{group.members} a'zo</Text>
        </View>
      </View>

      <FlatList
        ref={listRef}
        data={messages}
        keyExtractor={(m) => String(m.id)}
        style={{ backgroundColor: TG.bg }}
        contentContainerStyle={{ padding: 8, flexGrow: 1 }}
        ListEmptyComponent={<Text style={styles.emptyPill}>Hali xabarlar yo'q. Birinchi bo'lib yozing!</Text>}
        renderItem={({ item, index }) => {
          const prev = messages[index - 1];
          const next = messages[index + 1];
          const newDay = !prev || dayKey(prev.createdAt) !== dayKey(item.createdAt);
          const first = newDay || prev.sender.id !== item.sender.id;
          const last = !next || dayKey(next.createdAt) !== dayKey(item.createdAt) || next.sender.id !== item.sender.id;
          return (
            <>
              {newDay ? <View style={styles.dayWrap}><Text style={styles.dayPill}>{dayLabel(item.createdAt)}</Text></View> : null}
              <MessageBubble
                m={item}
                mine={item.sender.id === user?.id}
                first={first}
                last={last}
                canDelete={!item.deleted && (item.sender.id === user?.id || user?.role === 'TEACHER')}
                onDelete={() => remove(item)}
              />
            </>
          );
        }}
      />

      {recording ? (
        <View style={styles.recBar}>
          <View style={styles.recDot} />
          <Text style={styles.recText}>{fmtDur(Math.round((recState.durationMillis ?? 0) / 1000))}</Text>
          <Text style={[styles.muted, { flex: 1, marginTop: 0 }]}>Yozilmoqda…</Text>
          <Pressable onPress={() => void stopRecording(false)} style={styles.recBtn}><Text style={styles.recBtnText}>Bekor</Text></Pressable>
          <Pressable onPress={() => void stopRecording(true)} style={[styles.recBtn, styles.recSend]}><Text style={[styles.recBtnText, { color: '#fff' }]}>Yuborish</Text></Pressable>
        </View>
      ) : (
        <View style={styles.composer}>
          <View style={styles.field}>
            <TextInput
              value={text}
              onChangeText={setText}
              placeholder="Xabar"
              placeholderTextColor="#8A97A3"
              style={styles.input}
              multiline
              maxLength={4000}
            />
            <Pressable onPress={attachMenu} style={styles.iconBtn} disabled={sending}><Text style={[styles.icon, { color: '#8A97A3' }]}>📎</Text></Pressable>
          </View>
          {text.trim() ? (
            <Pressable onPress={() => void sendText()} style={[styles.roundBtn, styles.sendBtn]} disabled={sending}><Text style={[styles.icon, { color: '#fff' }]}>➤</Text></Pressable>
          ) : (
            <Pressable onPress={() => void startRecording()} style={[styles.roundBtn, styles.sendBtn]} disabled={sending}><Text style={[styles.icon, { color: '#fff' }]}>🎤</Text></Pressable>
          )}
        </View>
      )}
    </KeyboardAvoidingView>
  );
}

function fmtDur(s: number): string {
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/* ---------- Telegram uslubi yordamchilari ---------- */
const TG = { bg: '#C9D8BD', out: '#EFFDDE', inn: '#FFFFFF', meta: '#7F8A95', outMeta: '#5AA14F', blue: '#3390EC' };
const AVA: Array<[string, string]> = [['#FF885E', '#FF516A'], ['#FFCD6A', '#FFA85C'], ['#82B1FF', '#665FFF'], ['#A0DE7E', '#54CB68'], ['#53EDD6', '#28C9B7'], ['#6CCDFA', '#2A9EF1'], ['#E57AD0', '#D669ED']];
const NAMEC = ['#E17076', '#D9822B', '#8E6FD8', '#3D9C4B', '#2A9FA1', '#3390EC', '#CC4F9D'];
const pal = (id: number) => Math.abs(id) % AVA.length;
const MONTHS = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
const dayKey = (iso: string) => new Date(iso).toDateString();
const dayLabel = (iso: string) => { const d = new Date(iso); return `${d.getDate()} ${MONTHS[d.getMonth()]}`; };

function Avatar({ id, name, size }: { id: number; name: string; size: number }) {
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: AVA[pal(id)][1], alignItems: 'center', justifyContent: 'center' }}>
      <Text style={{ color: '#fff', fontWeight: '700', fontSize: size * 0.4 }}>{(name.trim()[0] ?? '?').toUpperCase()}</Text>
    </View>
  );
}

function MessageBubble({ m, mine, first, last, canDelete, onDelete }: { m: ChatMessage; mine: boolean; first: boolean; last: boolean; canDelete: boolean; onDelete: () => void }) {
  return (
    <View style={[styles.msgRow, mine && { justifyContent: 'flex-end' }, first && { marginTop: 6 }]}>
      {!mine ? (
        <View style={{ width: 34, marginRight: 6, justifyContent: 'flex-end' }}>
          {last ? <Avatar id={m.sender.id} name={m.sender.name} size={34} /> : null}
        </View>
      ) : null}
      <Pressable
        onLongPress={canDelete ? onDelete : undefined}
        style={[
          styles.bubble,
          mine ? styles.bubbleMine : styles.bubbleOther,
          last && (mine ? { borderBottomRightRadius: 4 } : { borderBottomLeftRadius: 4 }),
        ]}
      >
        {!mine && first ? (
          <Text style={[styles.sender, { color: NAMEC[pal(m.sender.id)] }]}>
            {m.sender.name}{m.sender.role === 'TEACHER' ? <Text style={styles.role}>  ustoz</Text> : null}
          </Text>
        ) : null}
        {m.deleted ? (
          <Text style={styles.deleted}>Xabar o'chirildi</Text>
        ) : (
          <>
            <Media m={m} mine={mine} />
            {m.body ? <Text style={styles.msgText}>{m.body}</Text> : null}
          </>
        )}
        <Text style={[styles.time, mine && { color: TG.outMeta }]}>{formatTime(m.createdAt)}{mine ? ' ✓✓' : ''}</Text>
      </Pressable>
    </View>
  );
}

function Media({ m, mine }: { m: ChatMessage; mine: boolean }) {
  const { apiConfig } = useAuth();
  const f = m.file;
  const src = useMemo(() => (f && f.id > 0 ? chatApi.fileSource(apiConfig, f.id) : null), [apiConfig, f]);
  if (!f) return null;
  if (!src) return <Text style={styles.msgText}>📎 {f.name} (demo)</Text>;
  if (m.kind === 'IMAGE') return <Image source={src} style={styles.image} resizeMode="cover" />;
  if (m.kind === 'VIDEO') return <VideoBubble source={src} />;
  if (m.kind === 'AUDIO') return <AudioBubble source={src} durationSec={m.durationSec} mine={mine} />;
  return <FileBubble source={src} name={f.name} mime={f.mime} mine={mine} />;
}

function VideoBubble({ source }: { source: { uri: string; headers: Record<string, string> } }) {
  const player = useVideoPlayer(source);
  return <VideoView player={player} style={styles.video} nativeControls contentFit="contain" />;
}

function AudioBubble({ source, durationSec, mine }: { source: { uri: string; headers: Record<string, string> }; durationSec: number | null; mine: boolean }) {
  const player = useAudioPlayer(source);
  const status = useAudioPlayerStatus(player);
  const color = mine ? '#2B5D1E' : COLORS.ink;
  return (
    <Pressable
      onPress={() => {
        if (status.playing) { player.pause(); return; }
        if (status.duration > 0 && status.currentTime >= status.duration - 0.1) void player.seekTo(0);
        player.play();
      }}
      style={styles.audioRow}
    >
      <Text style={[styles.icon, { color }]}>{status.playing ? '⏸' : '▶️'}</Text>
      <Text style={{ color, fontWeight: '600' }}>
        🎤 {fmtDur(Math.round(status.playing || status.currentTime > 0 ? status.currentTime : (durationSec ?? status.duration ?? 0)))}
      </Text>
    </Pressable>
  );
}

function FileBubble({ source, name, mime, mine }: { source: { uri: string; headers: Record<string, string> }; name: string; mime: string; mine: boolean }) {
  const [busy, setBusy] = useState(false);
  const open = async () => {
    setBusy(true);
    try {
      const safe = name.replace(/[^\w.\-]+/g, '_');
      const dest = new File(Paths.cache, safe);
      if (dest.exists) dest.delete();
      const task = File.createDownloadTask(source.uri, dest, { headers: source.headers });
      const file = await task.downloadAsync();
      if (!file) return;
      try {
        await file.preview({ title: name });
      } catch {
        if (await Sharing.isAvailableAsync()) await Sharing.shareAsync(file.uri, { mimeType: mime, dialogTitle: name });
      }
    } catch (e) {
      Alert.alert('Ochib bo\'lmadi', e instanceof Error ? e.message : 'Xatolik');
    } finally {
      setBusy(false);
    }
  };
  return (
    <Pressable onPress={() => void open()} style={styles.fileRow}>
      <View style={styles.fileIcon}><Text style={{ color: '#fff', fontSize: 18 }}>{busy ? '⏳' : '⬇'}</Text></View>
      <Text style={[styles.msgText, { fontWeight: '500', flex: 1 }]} numberOfLines={2}>{name}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  muted: { fontSize: 13, color: COLORS.muted, marginTop: 4 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  dialog: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 14, paddingVertical: 9, gap: 12 },
  dialogBody: { flex: 1, gap: 3, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: '#E4E8EC', paddingVertical: 6 },
  dialogTitle: { fontSize: 16, fontWeight: '600', color: COLORS.ink, flex: 1 },
  dialogLast: { fontSize: 14.5, color: '#7F8A95' },
  unread: { minWidth: 22, height: 22, borderRadius: 11, backgroundColor: '#3390EC', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6, marginLeft: 8 },
  unreadText: { color: '#fff', fontSize: 12.5, fontWeight: '700' },
  roomHead: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 12, paddingVertical: 8, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: '#E4E8EC' },
  back: { color: '#3390EC', fontSize: 34, lineHeight: 34, fontWeight: '300', paddingHorizontal: 4 },
  emptyPill: { alignSelf: 'center', marginTop: 40, backgroundColor: 'rgba(60,80,50,0.42)', color: '#fff', paddingHorizontal: 14, paddingVertical: 5, borderRadius: 14, overflow: 'hidden', fontSize: 13 },
  dayWrap: { alignItems: 'center', marginVertical: 8 },
  dayPill: { backgroundColor: 'rgba(60,80,50,0.42)', color: '#fff', fontSize: 13, fontWeight: '500', paddingHorizontal: 12, paddingVertical: 3, borderRadius: 12, overflow: 'hidden' },
  msgRow: { flexDirection: 'row', marginVertical: 1 },
  bubble: { maxWidth: '80%', borderRadius: 12, paddingHorizontal: 9, paddingTop: 6, paddingBottom: 4 },
  bubbleMine: { backgroundColor: TG.out },
  bubbleOther: { backgroundColor: TG.inn },
  role: { fontSize: 11, fontWeight: '400', color: TG.meta },
  fileIcon: { width: 42, height: 42, borderRadius: 21, backgroundColor: TG.blue, alignItems: 'center', justifyContent: 'center', marginRight: 10 },
  field: { flex: 1, flexDirection: 'row', alignItems: 'flex-end', backgroundColor: '#fff', borderRadius: 22, borderWidth: 1, borderColor: '#E4E8EC', paddingLeft: 6 },
  roundBtn: { width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center' },
  sender: { fontSize: 13.5, fontWeight: '600', marginBottom: 1 },
  msgText: { fontSize: 15, color: COLORS.ink, lineHeight: 20 },
  deleted: { fontSize: 14, fontStyle: 'italic', color: COLORS.muted },
  time: { fontSize: 11.5, color: TG.meta, alignSelf: 'flex-end', marginTop: 1 },
  image: { width: 220, height: 220, borderRadius: 10, backgroundColor: '#E5E7EB', marginBottom: 4 },
  video: { width: 240, height: 180, borderRadius: 10, backgroundColor: '#000', marginBottom: 4 },
  audioRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6, minWidth: 150 },
  fileRow: { flexDirection: 'row', alignItems: 'center', paddingVertical: 4, width: 220 },
  composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 8, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E4E8EC' },
  input: { flex: 1, maxHeight: 120, minHeight: 42, paddingHorizontal: 8, paddingVertical: 10, fontSize: 15.5, color: COLORS.ink },
  iconBtn: { width: 40, height: 42, alignItems: 'center', justifyContent: 'center' },
  sendBtn: { backgroundColor: '#3390EC' },
  icon: { fontSize: 20 },
  recBar: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, backgroundColor: COLORS.dangerSoft, borderTopWidth: 1, borderTopColor: COLORS.border },
  recDot: { width: 10, height: 10, borderRadius: 5, backgroundColor: COLORS.danger },
  recText: { fontWeight: '700', color: COLORS.ink },
  recBtn: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 10, borderWidth: 1, borderColor: COLORS.border, backgroundColor: '#fff' },
  recSend: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  recBtnText: { fontWeight: '600', color: COLORS.ink },
});
