import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  FlatList,
  Linking,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { learningApi } from '../api/learning';
import { Badge, Button, Card, COLORS, EmptyState, ListSkeleton, SectionTitle, TabBar } from '../components/Ui';
import { ProfileCard } from '../components/ProfileAndNotifications';
import { useAuth } from '../state/AuthContext';
import {
  formatPrice,
  type CatalogHome,
  type Category,
  type CourseCard,
  type CourseDetail,
  type CourseSearchParams,
  type Darsxona,
  type LearnState,
  type LessonContent,
  type LessonSubmitResult,
  type PlacementQuestion,
  type PlacementResult,
  type UserLevel,
} from '../types/learning';

type Tab = 'home' | 'courses' | 'darsxona' | 'profile';
type Route =
  | { t: 'course'; id: number }
  | { t: 'placement'; id: number }
  | { t: 'learn'; id: number }
  | { t: 'lesson'; id: number; courseId: number };

const LEVELS: Array<{ key: UserLevel; label: string }> = [
  { key: 'BEGINNER', label: "Boshlang'ich" },
  { key: 'INTERMEDIATE', label: "O'rta" },
  { key: 'ADVANCED', label: 'Yuqori' },
];

function errMsg(e: unknown, fallback = 'Xatolik'): string {
  return e instanceof Error ? e.message : fallback;
}

/** Yuklash yordamchisi: fn natijasini data'ga, xatoni error'ga yozadi. */
function useLoad<T>(fn: () => Promise<T>, deps: React.DependencyList) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  // eslint-disable-next-line react-hooks/exhaustive-deps
  const run = useCallback(async () => {
    setLoading(true);
    try {
      setData(await fn());
      setError(null);
    } catch (e) {
      setError(errMsg(e));
    } finally {
      setLoading(false);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => {
    void run();
  }, [run]);
  return { data, error, loading, reload: run };
}

function Loading({ error, onRetry }: { error?: string | null; onRetry?: () => void }) {
  if (error) {
    return (
      <Card>
        <Text style={styles.error}>{error}</Text>
        {onRetry ? <Button title="Qayta urinish" variant="secondary" onPress={onRetry} /> : null}
      </Card>
    );
  }
  return <ListSkeleton />;
}

function Chip({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={[styles.chip, active && styles.chipActive]}>
      <Text style={[styles.chipText, active && styles.chipTextActive]}>{label}</Text>
    </Pressable>
  );
}

const CourseRow = React.memo(function CourseRow({ c, onOpen }: { c: CourseCard; onOpen: (id: number) => void }) {
  return (
    <Pressable onPress={() => onOpen(c.id)} accessibilityRole="button">
      <Card>
        <View style={styles.rowBetween}>
          <Text style={styles.cardTitle}>{c.title}</Text>
          <Badge label={formatPrice(c.price)} tone={c.isFree ? 'success' : 'primary'} />
        </View>
        {c.summary ? <Text style={styles.body} numberOfLines={2}>{c.summary}</Text> : null}
        <View style={styles.badgeRow}>
          {c.category ? <Badge label={c.category.name} /> : null}
          <Badge label={c.levelLabel} />
          <Badge label={`${c.lessonsCount} dars`} />
        </View>
        <Text style={styles.meta}>
          {c.provider.type === 'CENTER' ? "O'quv markazi: " : "O'qituvchi: "}
          {c.provider.name}
        </Text>
        {c.enrollment ? (
          <View style={styles.progressWrap}>
            <View style={[styles.progressBar, { width: `${c.enrollment.progress}%` }]} />
          </View>
        ) : null}
      </Card>
    </Pressable>
  );
});

// ───────────────────────── Bosh sahifa ─────────────────────────

function HomeTab({
  onSearch,
  onPickCategory,
  onPickCenter,
  openCourse,
}: {
  onSearch: (q: string) => void;
  onPickCategory: (id: number) => void;
  onPickCenter: (id: number) => void;
  openCourse: (id: number) => void;
}) {
  const { apiConfig } = useAuth();
  const [q, setQ] = useState('');
  const { data, error, loading, reload } = useLoad<CatalogHome>(() => learningApi.home(apiConfig), [apiConfig]);

  return (
    <ScrollView
      contentContainerStyle={styles.scroll}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={loading && !!data} onRefresh={() => void reload()} />}
    >
      <View style={styles.searchRow}>
        <TextInput
          value={q}
          onChangeText={setQ}
          placeholder="Kurs, markaz yoki o'qituvchi qidirish…"
          style={[styles.input, styles.flex]}
          returnKeyType="search"
          onSubmitEditing={() => onSearch(q)}
        />
        <Button title="Qidirish" onPress={() => onSearch(q)} />
      </View>

      {!data ? (
        <Loading error={error} onRetry={() => void reload()} />
      ) : (
        <View>
          <SectionTitle title="Yo'nalishlar" />
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chipRow}>
            {data.categories.map((c: Category) => (
              <Chip key={c.id} label={c.name} active={false} onPress={() => onPickCategory(c.id)} />
            ))}
          </ScrollView>

          {data.free.length > 0 ? (
            <View>
              <SectionTitle title="Bepul kurslar" />
              {data.free.slice(0, 5).map((c) => (
                <CourseRow key={c.id} c={c} onOpen={openCourse} />
              ))}
            </View>
          ) : null}

          <SectionTitle title="Ommabop kurslar" />
          {data.popular.length === 0 ? (
            <EmptyState icon="📚" title="Hozircha kurslar yo'q" />
          ) : (
            data.popular.slice(0, 6).map((c) => <CourseRow key={c.id} c={c} onOpen={openCourse} />)
          )}

          <SectionTitle title="Yangi kurslar" />
          {data.newest.slice(0, 6).map((c) => (
            <CourseRow key={c.id} c={c} onOpen={openCourse} />
          ))}

          {data.centers.length > 0 ? (
            <View>
              <SectionTitle title="O'quv markazlari va narxlar" />
              {data.centers.map((ce) => (
                <Pressable key={ce.id} onPress={() => onPickCenter(ce.id)}>
                  <Card>
                    <View style={styles.rowBetween}>
                      <Text style={styles.cardTitle}>{ce.name}</Text>
                      <Badge label={`${ce.coursesCount} kurs`} tone="primary" />
                    </View>
                    {ce.address ? <Text style={styles.meta}>{ce.address}</Text> : null}
                    <Text style={styles.body}>
                      {ce.minPrice > 0 ? `Narxi ${formatPrice(ce.minPrice)} dan` : 'Bepul kurslar mavjud'}
                    </Text>
                  </Card>
                </Pressable>
              ))}
            </View>
          ) : null}
        </View>
      )}
    </ScrollView>
  );
}

// ───────────────────────── Kurslar (qidiruv va filtr) ─────────────────────────

function CoursesTab({
  filters,
  setFilters,
  openCourse,
}: {
  filters: CourseSearchParams;
  setFilters: (f: CourseSearchParams) => void;
  openCourse: (id: number) => void;
}) {
  const { apiConfig } = useAuth();
  const [qInput, setQInput] = useState(filters.q ?? '');
  const [cats, setCats] = useState<Category[]>([]);
  const [items, setItems] = useState<CourseCard[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    setQInput(filters.q ?? '');
  }, [filters.q]);

  useEffect(() => {
    learningApi.categories(apiConfig).then(setCats).catch(() => undefined);
  }, [apiConfig]);

  const filterKey = JSON.stringify(filters);
  useEffect(() => {
    let alive = true;
    setLoading(true);
    learningApi
      .search(apiConfig, { ...filters, page: 1 })
      .then((r) => {
        if (!alive) return;
        setItems(r.items);
        setTotal(r.total);
        setPage(1);
        setError(null);
      })
      .catch((e) => alive && setError(errMsg(e)))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [apiConfig, filterKey]);

  const more = async () => {
    try {
      const r = await learningApi.search(apiConfig, { ...filters, page: page + 1 });
      setItems((prev) => [...prev, ...r.items]);
      setPage(page + 1);
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    }
  };

  const set = (patch: Partial<CourseSearchParams>) => setFilters({ ...filters, ...patch });

  const header = (
    <View>
      <View style={styles.searchRow}>
        <TextInput
          value={qInput}
          onChangeText={setQInput}
          placeholder="Qidirish…"
          style={[styles.input, styles.flex]}
          returnKeyType="search"
          onSubmitEditing={() => set({ q: qInput })}
        />
        <Button title="Qidirish" onPress={() => set({ q: qInput })} />
      </View>

      <Text style={styles.filterLabel}>Yo'nalish</Text>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chipRow}>
        <Chip label="Hammasi" active={!filters.categoryId} onPress={() => set({ categoryId: null })} />
        {cats.map((c) => (
          <Chip key={c.id} label={c.name} active={filters.categoryId === c.id} onPress={() => set({ categoryId: c.id })} />
        ))}
      </ScrollView>

      <Text style={styles.filterLabel}>Narx</Text>
      <View style={styles.chipRow}>
        <Chip label="Barchasi" active={!filters.price} onPress={() => set({ price: null })} />
        <Chip label="Bepul" active={filters.price === 'free'} onPress={() => set({ price: 'free' })} />
        <Chip label="Pullik" active={filters.price === 'paid'} onPress={() => set({ price: 'paid' })} />
      </View>

      <Text style={styles.filterLabel}>Daraja</Text>
      <View style={styles.chipRow}>
        <Chip label="Barchasi" active={!filters.level} onPress={() => set({ level: null })} />
        {LEVELS.map((l) => (
          <Chip key={l.key} label={l.label} active={filters.level === l.key} onPress={() => set({ level: l.key })} />
        ))}
      </View>

      <Text style={styles.filterLabel}>Saralash</Text>
      <View style={styles.chipRow}>
        {(
          [
            ['new', 'Yangi'],
            ['popular', 'Ommabop'],
            ['price_asc', 'Arzon'],
            ['price_desc', 'Qimmat'],
          ] as const
        ).map(([k, label]) => (
          <Chip key={k} label={label} active={(filters.sort ?? 'new') === k} onPress={() => set({ sort: k })} />
        ))}
      </View>

      {filters.centerId ? (
        <Button title="✕ Markaz bo'yicha filtrni olib tashlash" variant="ghost" onPress={() => set({ centerId: null })} />
      ) : null}

      <SectionTitle title={`Kurslar (${total})`} />
    </View>
  );

  return (
    <FlatList
      data={loading || error ? [] : items}
      keyExtractor={(c) => String(c.id)}
      renderItem={({ item }) => <CourseRow c={item} onOpen={openCourse} />}
      ListHeaderComponent={header}
      ListEmptyComponent={
        loading ? (
          <ListSkeleton />
        ) : error ? (
          <Loading error={error} />
        ) : (
          <EmptyState icon="🔍" title="Hech narsa topilmadi" text="Qidiruv so'zi yoki filtrlarni o'zgartirib ko'ring." />
        )
      }
      ListFooterComponent={
        !loading && items.length < total ? <Button title="Yana ko'rsatish" variant="secondary" onPress={() => void more()} /> : undefined
      }
      contentContainerStyle={styles.scroll}
      keyboardShouldPersistTaps="handled"
      initialNumToRender={6}
      windowSize={7}
    />
  );
}

// ───────────────────────── Kurs sahifasi ─────────────────────────

function CourseView({ id, go, back }: { id: number; go: (r: Route) => void; back: () => void }) {
  const { apiConfig, demoMode } = useAuth();
  const { data: c, error, reload } = useLoad<CourseDetail>(() => learningApi.course(apiConfig, id), [apiConfig, id]);
  const [busy, setBusy] = useState(false);

  const afterEnroll = (needsLevel: boolean, hasPlacement: boolean) => {
    if (needsLevel) {
      go(hasPlacement ? { t: 'placement', id } : { t: 'placement', id });
    } else {
      go({ t: 'learn', id });
    }
  };

  const start = async () => {
    if (!c) return;
    setBusy(true);
    try {
      if (c.enrollment) {
        afterEnroll(c.enrollment.needsLevel, c.hasPlacement);
        return;
      }
      if (c.isFree) {
        const r = await learningApi.enroll(apiConfig, id);
        afterEnroll(r.enrollment.needsLevel, c.hasPlacement);
        return;
      }
      const order = await learningApi.checkout(apiConfig, id);
      if (!order.demo) {
        Alert.alert("To'lov", "Onlayn to'lov tez orada ulanadi. Hozircha to'lov tizimi sozlanmagan.");
        return;
      }
      Alert.alert(
        "To'lov (sinov rejimi)",
        `${formatPrice(order.amount)} to'lovni tasdiqlaysizmi?\nBu sinov rejimi — haqiqiy pul yechilmaydi.`,
        [
          { text: 'Bekor qilish', style: 'cancel' },
          {
            text: "To'lash",
            onPress: () => {
              void (async () => {
                try {
                  const r = await learningApi.confirmDemoOrder(apiConfig, order.orderId);
                  afterEnroll(r.enrollment.needsLevel, c.hasPlacement);
                } catch (e) {
                  Alert.alert('Xatolik', errMsg(e));
                }
              })();
            },
          },
        ]
      );
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    } finally {
      setBusy(false);
    }
  };

  if (demoMode) {
    return (
      <Shell title="Kurs" onBack={back}>
        <Card><Text style={styles.body}>Sinov rejimida kurslar mavjud emas. Haqiqiy server bilan kiring.</Text></Card>
      </Shell>
    );
  }

  return (
    <Shell title="Kurs" onBack={back}>
      {!c ? (
        <Loading error={error} onRetry={() => void reload()} />
      ) : (
        <View>
          <Card>
            <Text style={styles.h1}>{c.title}</Text>
            <View style={styles.badgeRow}>
              <Badge label={formatPrice(c.price)} tone={c.isFree ? 'success' : 'primary'} />
              <Badge label={c.levelLabel} />
              {c.category ? <Badge label={c.category.name} /> : null}
            </View>
            <Text style={styles.meta}>
              {c.provider.type === 'CENTER' ? "O'quv markazi: " : "O'qituvchi: "}
              {c.provider.name} · {c.studentsCount} o'quvchi
            </Text>
            {c.description || c.summary ? <Text style={styles.body}>{c.description ?? c.summary}</Text> : null}
            {c.enrollment ? (
              <Text style={styles.meta}>
                Sizning darajangiz: {c.enrollment.levelLabel ?? 'aniqlanmagan'} · Progress: {c.enrollment.progress}%
              </Text>
            ) : null}
            <Button
              title={
                c.enrollment
                  ? c.enrollment.needsLevel
                    ? 'Darajamni aniqlash'
                    : "O'qishni davom ettirish"
                  : c.isFree
                    ? 'Bepul boshlash'
                    : `Sotib olish — ${formatPrice(c.price)}`
              }
              loading={busy}
              onPress={() => void start()}
            />
          </Card>

          <SectionTitle title={`Darslar (${c.lessons.length})`} />
          {c.lessons.map((l, i) => (
            <Card key={l.id}>
              <View style={styles.rowBetween}>
                <Text style={styles.cardTitle}>
                  {i + 1}. {l.title}
                </Text>
                {l.isPreview ? <Badge label="Namuna" tone="success" /> : null}
              </View>
              <Text style={styles.meta}>
                {l.level === 'ALL' ? 'Barcha daraja' : LEVELS.find((x) => x.key === l.level)?.label} · {l.tasks} topshiriq
              </Text>
              {l.isPreview && !c.enrollment ? (
                <Button title="Namunani ko'rish" variant="ghost" onPress={() => go({ t: 'lesson', id: l.id, courseId: id })} />
              ) : null}
            </Card>
          ))}
        </View>
      )}
    </Shell>
  );
}

// ───────────────────────── Daraja aniqlash ─────────────────────────

function PlacementView({ id, go, back }: { id: number; go: (r: Route) => void; back: () => void }) {
  const { apiConfig } = useAuth();
  const { data, error, reload } = useLoad<{ questions: PlacementQuestion[] }>(
    () => learningApi.placement(apiConfig, id),
    [apiConfig, id]
  );
  const [answers, setAnswers] = useState<Record<number, number>>({});
  const [result, setResult] = useState<PlacementResult | null>(null);
  const [busy, setBusy] = useState(false);

  const pickLevel = async (level: UserLevel) => {
    setBusy(true);
    try {
      await learningApi.setLevel(apiConfig, id, level);
      go({ t: 'learn', id });
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    } finally {
      setBusy(false);
    }
  };

  const submit = async () => {
    if (!data) return;
    if (Object.keys(answers).length < data.questions.length) {
      Alert.alert('Diqqat', "Barcha savollarga javob bering");
      return;
    }
    setBusy(true);
    try {
      setResult(await learningApi.submitPlacement(apiConfig, id, answers));
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    } finally {
      setBusy(false);
    }
  };

  const hasTest = !!data && data.questions.length > 0;

  return (
    <Shell title="Darajani aniqlash" onBack={back}>
      {result ? (
        <Card>
          <Badge label="Natija" tone="success" />
          <Text style={styles.h1}>{result.levelLabel}</Text>
          <Text style={styles.body}>
            {result.correct} / {result.total} to'g'ri ({result.percent}%). Darslar shu darajangizga moslab ochiladi.
          </Text>
          <Button title="O'qishni boshlash" onPress={() => go({ t: 'learn', id })} />
        </Card>
      ) : !data && !error ? (
        <Loading />
      ) : (
        <View>
          {hasTest && data ? (
            <View>
              <Card>
                <Text style={styles.body}>
                  Quyidagi savollarga javob bering — natijaga qarab darslik darajangiz aniqlanadi. Bilmasangiz taxmin qilmang, shu darajangizni to'g'ri belgilaydi.
                </Text>
              </Card>
              {data.questions.map((q, qi) => (
                <Card key={q.id}>
                  <Text style={styles.cardTitle}>
                    {qi + 1}. {q.question}
                  </Text>
                  {q.options.map((o, oi) => (
                    <Chip
                      key={oi}
                      label={`${'ABCDEF'[oi]}) ${o}`}
                      active={answers[q.id] === oi}
                      onPress={() => setAnswers({ ...answers, [q.id]: oi })}
                    />
                  ))}
                </Card>
              ))}
              <Button title="Natijani ko'rish" loading={busy} onPress={() => void submit()} />
            </View>
          ) : (
            <Card>
              {error ? <Text style={styles.error}>{error}</Text> : null}
              <Text style={styles.body}>Bu kursda daraja testi yo'q. Darajangizni o'zingiz tanlang:</Text>
              {error ? <Button title="Qayta urinish" variant="secondary" onPress={() => void reload()} /> : null}
            </Card>
          )}
          <SectionTitle title={hasTest ? 'Yoki testsiz tanlang' : 'Daraja'} />
          {LEVELS.map((l) => (
            <Button key={l.key} title={l.label} variant="secondary" loading={busy} onPress={() => void pickLevel(l.key)} style={styles.gap} />
          ))}
        </View>
      )}
    </Shell>
  );
}

// ───────────────────────── Darsliklar ro'yxati ─────────────────────────

function LearnView({ id, go, back }: { id: number; go: (r: Route) => void; back: () => void }) {
  const { apiConfig } = useAuth();
  const { data, error, reload } = useLoad<LearnState>(() => learningApi.learn(apiConfig, id), [apiConfig, id]);

  useEffect(() => {
    if (data?.enrollment.needsLevel) go({ t: 'placement', id });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data?.enrollment.needsLevel]);

  return (
    <Shell title={data?.course.title ?? 'Darsliklar'} onBack={back}>
      {!data ? (
        <Loading error={error} onRetry={() => void reload()} />
      ) : (
        <View>
          <Card>
            <View style={styles.rowBetween}>
              <Text style={styles.cardTitle}>Progress: {data.enrollment.progress}%</Text>
              <Badge label={data.enrollment.levelLabel ?? '—'} tone="primary" />
            </View>
            <View style={styles.progressWrap}>
              <View style={[styles.progressBar, { width: `${data.enrollment.progress}%` }]} />
            </View>
            <Text style={styles.meta}>
              {data.enrollment.lessonsDone} / {data.enrollment.lessonsTotal} dars tugatildi
              {data.enrollment.status === 'COMPLETED' ? ' · Kurs tugatildi 🎉' : ''}
            </Text>
            {data.hasPlacement ? (
              <Button title="Darajani qayta aniqlash" variant="ghost" onPress={() => go({ t: 'placement', id })} />
            ) : null}
          </Card>

          {data.lessons.length === 0 ? (
            <Card><Text style={styles.body}>Sizning darajangiz uchun darslar hali qo'shilmagan.</Text></Card>
          ) : (
            data.lessons.map((l, i) => (
              <Pressable
                key={l.id}
                disabled={l.state === 'LOCKED'}
                onPress={() => go({ t: 'lesson', id: l.id, courseId: id })}
              >
                <Card style={l.state === 'LOCKED' ? styles.locked : undefined}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>
                      {i + 1}. {l.title}
                    </Text>
                    <Badge
                      label={l.state === 'DONE' ? '✓ Bajarildi' : l.state === 'OPEN' ? 'Ochiq' : '🔒 Yopiq'}
                      tone={l.state === 'DONE' ? 'success' : l.state === 'OPEN' ? 'primary' : 'neutral'}
                    />
                  </View>
                  {l.state === 'LOCKED' ? <Text style={styles.meta}>Oldingi darsning topshiriqlarini bajaring</Text> : null}
                </Card>
              </Pressable>
            ))
          )}
        </View>
      )}
    </Shell>
  );
}

// ───────────────────────── Dars + topshiriqlar ─────────────────────────

function LessonView({ id, courseId, go, back }: { id: number; courseId: number; go: (r: Route) => void; back: () => void }) {
  const { apiConfig } = useAuth();
  const { data: l, error, reload } = useLoad<LessonContent>(() => learningApi.lesson(apiConfig, id), [apiConfig, id]);
  const [answers, setAnswers] = useState<Record<number, number | string>>({});
  const [res, setRes] = useState<LessonSubmitResult | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    setAnswers({});
    setRes(null);
  }, [id]);

  const submit = async () => {
    setBusy(true);
    try {
      setRes(await learningApi.submitLesson(apiConfig, id, answers));
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    } finally {
      setBusy(false);
    }
  };

  const resultFor = (taskId: number) => res?.results.find((r) => r.taskId === taskId);

  return (
    <Shell title={l?.title ?? 'Dars'} onBack={back}>
      {!l ? (
        <Loading error={error} onRetry={() => void reload()} />
      ) : (
        <View>
          <Card>
            {l.content ? <Text style={styles.lessonText}>{l.content}</Text> : <Text style={styles.body}>Bu dars uchun matn kiritilmagan.</Text>}
            {l.videoUrl ? <Button title="▶ Videoni ochish" variant="secondary" onPress={() => void Linking.openURL(l.videoUrl as string)} /> : null}
          </Card>

          {l.readOnly ? (
            <Card><Text style={styles.body}>Bu — ochiq namuna. Topshiriqlarni bajarish uchun kursga yoziling.</Text></Card>
          ) : (
            <View>
              <SectionTitle
                title={l.tasks.length ? `Topshiriqlar (o'tish bali ${l.passPercent}%)` : 'Topshiriq yo\'q'}
                right={l.completed ? <Badge label="✓ Bajarilgan" tone="success" /> : undefined}
              />
              {l.tasks.map((t, ti) => {
                const r = resultFor(t.id);
                return (
                  <Card key={t.id} style={r ? (r.correct ? styles.okCard : styles.badCard) : undefined}>
                    <Text style={styles.cardTitle}>
                      {ti + 1}. {t.prompt}
                    </Text>
                    {t.kind === 'QUIZ' ? (
                      (t.options ?? []).map((o, oi) => (
                        <Chip
                          key={oi}
                          label={`${'ABCDEF'[oi]}) ${o}${r?.correctIndex === oi ? '  ✓' : ''}`}
                          active={answers[t.id] === oi}
                          onPress={() => setAnswers({ ...answers, [t.id]: oi })}
                        />
                      ))
                    ) : (
                      <TextInput
                        value={String(answers[t.id] ?? '')}
                        onChangeText={(v) => setAnswers({ ...answers, [t.id]: v })}
                        placeholder="Javobingizni yozing…"
                        multiline
                        style={[styles.input, styles.multiline]}
                      />
                    )}
                    {r?.explanation ? <Text style={styles.meta}>💡 {r.explanation}</Text> : null}
                  </Card>
                );
              })}

              {res ? (
                <Card style={res.passed ? styles.okCard : styles.badCard}>
                  <Text style={styles.h1}>{res.passed ? '✅ Topshiriq bajarildi' : '❌ Hali yetarli emas'}</Text>
                  <Text style={styles.body}>
                    Natija: {res.score}% (kerak: {res.passPercent}%)
                    {res.passed ? '' : '. Javoblarni qayta ko\'rib chiqib, yana urinib ko\'ring.'}
                  </Text>
                  {res.courseCompleted ? <Text style={styles.body}>🎉 Tabriklaymiz, kursni tugatdingiz!</Text> : null}
                  {res.passed && res.nextLessonId ? (
                    <Button title="Keyingi dars →" onPress={() => go({ t: 'lesson', id: res.nextLessonId as number, courseId })} />
                  ) : null}
                  {res.passed && !res.nextLessonId ? <Button title="Darslar ro'yxati" variant="secondary" onPress={() => go({ t: 'learn', id: courseId })} /> : null}
                </Card>
              ) : null}

              {!res?.passed ? (
                <Button
                  title={l.tasks.length ? 'Javoblarni topshirish' : "Darsni o'qib bo'ldim"}
                  loading={busy}
                  onPress={() => void submit()}
                />
              ) : null}
            </View>
          )}
        </View>
      )}
    </Shell>
  );
}

// ───────────────────────── Darsxonam ─────────────────────────

function DarsxonaTab({ openLearn }: { openLearn: (id: number) => void }) {
  const { apiConfig, enterLinked } = useAuth();
  const { data, error, loading, reload } = useLoad<Darsxona>(() => learningApi.darsxona(apiConfig), [apiConfig]);
  const [phone, setPhone] = useState('+998');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [showLink, setShowLink] = useState(false);

  const link = async () => {
    setBusy(true);
    try {
      await learningApi.linkCenter(apiConfig, phone, password);
      setPassword('');
      setShowLink(false);
      await reload();
    } catch (e) {
      Alert.alert('Xatolik', errMsg(e));
    } finally {
      setBusy(false);
    }
  };

  const unlink = (id: number, name: string) => {
    Alert.alert('Ajratish', `${name} hisobini Darsxonamdan ajratasizmi?`, [
      { text: 'Yo\'q', style: 'cancel' },
      {
        text: 'Ajratish',
        style: 'destructive',
        onPress: () => {
          void learningApi.unlinkCenter(apiConfig, id).then(() => reload()).catch((e) => Alert.alert('Xatolik', errMsg(e)));
        },
      },
    ]);
  };

  return (
    <ScrollView
      contentContainerStyle={styles.scroll}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={loading && !!data} onRefresh={() => void reload()} />}
    >
      {!data ? (
        <Loading error={error} onRetry={() => void reload()} />
      ) : (
        <View>
          <SectionTitle title="Mening kurslarim" />
          {data.courses.length === 0 ? (
            <EmptyState icon="🎯" title="Siz hali kursga yozilmagansiz" text="Kurslar bo'limidan o'zingizga mosini tanlang." />
          ) : (
            data.courses.map((c) => <CourseRow key={c.id} c={c} onOpen={openLearn} />)
          )}

          {data.canLink ? (
            <View>
              <SectionTitle title="O'quv markazlarim" />
              {data.centers.map((c) => (
                <Card key={c.id}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.cardTitle}>{c.centerName}</Text>
                    <Badge label={c.roleLabel} />
                  </View>
                  <Text style={styles.meta}>Jadval, davomat, uyga vazifa va baholar shu yerda.</Text>
                  <Button
                    title="Markaz darslariga kirish"
                    onPress={() => {
                      void enterLinked(c.id).catch((e) => Alert.alert('Xatolik', errMsg(e)));
                    }}
                  />
                  <Button title="Ajratish" variant="ghost" onPress={() => unlink(c.id, c.centerName)} style={styles.gap} />
                </Card>
              ))}
              {data.centers.length === 0 ? (
                <Card><Text style={styles.body}>O'quv markazida o'qisangiz, hisobingizni ulang — barcha markaz darslari shu yerda bo'ladi.</Text></Card>
              ) : null}
              {showLink ? (
                <Card>
                  <Text style={styles.filterLabel}>Markazdagi o'quvchi hisobi: telefon</Text>
                  <TextInput value={phone} onChangeText={setPhone} keyboardType="phone-pad" style={styles.input} />
                  <Text style={styles.filterLabel}>Markazda berilgan parol</Text>
                  <TextInput value={password} onChangeText={setPassword} secureTextEntry style={styles.input} />
                  <Button title="Ulash" loading={busy} onPress={() => void link()} />
                </Card>
              ) : (
                <Button title="+ O'quv markazi hisobini ulash" variant="secondary" onPress={() => setShowLink(true)} />
              )}
            </View>
          ) : null}
        </View>
      )}
    </ScrollView>
  );
}

// ───────────────────────── Umumiy qobiq ─────────────────────────

function Shell({ title, onBack, children }: { title: string; onBack: () => void; children: React.ReactNode }) {
  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <Pressable onPress={onBack} hitSlop={10}>
          <Text style={styles.backText}>← Orqaga</Text>
        </Pressable>
        <Text style={[styles.topTitle, styles.flex]} numberOfLines={1}>
          {title}
        </Text>
      </View>
      <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
        {children}
      </ScrollView>
    </SafeAreaView>
  );
}

export function LearnerScreen() {
  const { user } = useAuth();
  const [tab, setTab] = useState<Tab>('home');
  const [stack, setStack] = useState<Route[]>([]);
  const [filters, setFilters] = useState<CourseSearchParams>({ sort: 'new' });

  const back = () => setStack((s) => s.slice(0, -1));
  // learn/placement/lesson o'rtasida o'tganda tarixni to'plamaymiz: kurs ro'yxatiga qaytish oson bo'lsin
  const go = (r: Route) =>
    setStack((s) => (r.t === 'learn' || r.t === 'placement' ? [...s.filter((x) => x.t === 'course'), r] : [...s, r]));

  const openCourse = useCallback((id: number) => setStack((s) => [...s, { t: 'course', id }]), []);
  const openLearn = useCallback((id: number) => setStack([{ t: 'learn', id }]), []);

  const top = stack[stack.length - 1];
  if (top) {
    switch (top.t) {
      case 'course':
        return <CourseView id={top.id} go={go} back={back} />;
      case 'placement':
        return <PlacementView id={top.id} go={go} back={back} />;
      case 'learn':
        return <LearnView id={top.id} go={go} back={back} />;
      case 'lesson':
        return <LessonView id={top.id} courseId={top.courseId} go={go} back={back} />;
    }
  }

  return (
    <SafeAreaView style={styles.root} edges={['top', 'bottom']}>
      <View style={styles.topBar}>
        <View>
          <Text style={styles.greeting}>{user?.fullName}</Text>
          <Text style={styles.subGreeting}>O'quv platformasi</Text>
        </View>
      </View>

      <View style={styles.flex}>
        {tab === 'home' ? (
          <HomeTab
            openCourse={openCourse}
            onSearch={(q) => {
              setFilters({ sort: 'new', q });
              setTab('courses');
            }}
            onPickCategory={(id) => {
              setFilters({ sort: 'new', categoryId: id });
              setTab('courses');
            }}
            onPickCenter={(id) => {
              setFilters({ sort: 'new', centerId: id });
              setTab('courses');
            }}
          />
        ) : null}
        {tab === 'courses' ? <CoursesTab filters={filters} setFilters={setFilters} openCourse={openCourse} /> : null}
        {tab === 'darsxona' ? <DarsxonaTab openLearn={openLearn} /> : null}
        {tab === 'profile' ? (
          <ScrollView contentContainerStyle={styles.scroll}>
            <ProfileCard />
          </ScrollView>
        ) : null}
      </View>

      <TabBar
        active={tab}
        onChange={setTab}
        tabs={[
          { key: 'home', label: 'Bosh sahifa', icon: '🏠' },
          { key: 'courses', label: 'Kurslar', icon: '📚' },
          { key: 'darsxona', label: 'Darsxonam', icon: '🎓' },
          { key: 'profile', label: 'Profil', icon: '👤' },
        ]}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.bg },
  flex: { flex: 1 },
  scroll: { padding: 16, paddingBottom: 32 },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingHorizontal: 16,
    paddingVertical: 12,
    backgroundColor: '#FFFFFF',
    borderBottomWidth: 1,
    borderBottomColor: COLORS.border,
  },
  greeting: { fontSize: 18, fontWeight: '700', color: COLORS.ink },
  subGreeting: { fontSize: 12, color: COLORS.muted },
  backText: { color: COLORS.primary, fontWeight: '600', fontSize: 14 },
  topTitle: { fontSize: 16, fontWeight: '700', color: COLORS.ink },
  searchRow: { flexDirection: 'row', gap: 8, alignItems: 'center', marginBottom: 8 },
  input: {
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    fontSize: 15,
    color: COLORS.ink,
    backgroundColor: '#FFFFFF',
    marginBottom: 8,
  },
  multiline: { minHeight: 80, textAlignVertical: 'top' },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, paddingVertical: 4 },
  chip: {
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: COLORS.border,
    backgroundColor: '#FFFFFF',
    marginBottom: 6,
  },
  chipActive: { backgroundColor: COLORS.primarySoft, borderColor: COLORS.primary },
  chipText: { fontSize: 13, color: COLORS.ink },
  chipTextActive: { color: COLORS.primary, fontWeight: '700' },
  filterLabel: { fontSize: 12, fontWeight: '700', color: COLORS.muted, marginTop: 8, marginBottom: 2 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  badgeRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginVertical: 8 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: COLORS.ink, flex: 1 },
  h1: { fontSize: 20, fontWeight: '800', color: COLORS.ink, marginTop: 4 },
  body: { fontSize: 14, color: COLORS.ink, lineHeight: 20, marginTop: 6, marginBottom: 8 },
  lessonText: { fontSize: 15, color: COLORS.ink, lineHeight: 23 },
  meta: { fontSize: 12, color: COLORS.muted, marginTop: 4, marginBottom: 6 },
  error: { color: COLORS.danger, fontSize: 13, fontWeight: '600', marginBottom: 8 },
  progressWrap: { height: 6, borderRadius: 3, backgroundColor: '#E5E7EB', overflow: 'hidden', marginTop: 8 },
  progressBar: { height: 6, backgroundColor: COLORS.success },
  locked: { opacity: 0.55 },
  okCard: { borderColor: COLORS.success, backgroundColor: COLORS.successSoft },
  badCard: { borderColor: COLORS.danger, backgroundColor: COLORS.dangerSoft },
  gap: { marginTop: 8 },
});
