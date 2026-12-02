<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;

/**
 * Ta'lim ekotizimi: kurslar katalogi, daraja aniqlash testi, ketma-ket ochiladigan darsliklar.
 *
 * Invariantlar:
 *  - to'g'ri javob (correct_index) o'quvchiga faqat topshiriqdan o'tgandan keyin (yoki hech qachon — daraja testida) beriladi;
 *  - pullik kursga yozilish faqat PAID buyurtma bilan (confirmOrder); darslar ketma-ket: oldingisi tugamaguncha keyingisi yopiq;
 *  - tenant: markaz kursini faqat shu markaz ADMIN/DIRECTOR i, mustaqil kursni faqat muallif boshqaradi.
 *
 * TODO(payments): confirmOrder() ni Click/Payme callback'iga ulang (hozir demo, config focus.billing_demo).
 */
final class CourseService
{
    public const LEVELS = ['BEGINNER', 'INTERMEDIATE', 'ADVANCED'];
    public const LEVEL_LABELS = ['ALL' => 'Barcha daraja', 'BEGINNER' => 'Boshlang\'ich', 'INTERMEDIATE' => "O'rta", 'ADVANCED' => 'Yuqori'];

    // ───────────────────────── Katalog (ommaviy) ─────────────────────────

    public static function categories(): array
    {
        return DB::table('course_categories')->orderBy('sort')->get(['id', 'name', 'slug'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'slug' => $c->slug])->all();
    }

    private static function publishedQuery()
    {
        return DB::table('courses as c')
            ->leftJoin('course_categories as cat', 'cat.id', '=', 'c.category_id')
            ->leftJoin('centers as ce', 'ce.id', '=', 'c.center_id')
            ->join('users as au', 'au.id', '=', 'c.author_id')
            ->where('c.status', 'PUBLISHED')->whereNull('c.deleted_at')
            // To'xtatilgan markaz kurslari katalogda ko'rinmaydi
            ->where(fn ($w) => $w->whereNull('c.center_id')->orWhere('ce.status', 'ACTIVE'))
            ->select('c.*', 'cat.name as category_name', 'ce.name as center_name', 'au.full_name as author_name');
    }

    public static function card(object $c): array
    {
        return [
            'id' => (int) $c->id,
            'title' => $c->title,
            'summary' => $c->summary,
            'category' => $c->category_id ? ['id' => (int) $c->category_id, 'name' => $c->category_name] : null,
            'level' => $c->level,
            'levelLabel' => self::LEVEL_LABELS[$c->level] ?? $c->level,
            'price' => (int) $c->price,
            'isFree' => (int) $c->price === 0,
            'lessonsCount' => (int) $c->lessons_count,
            'studentsCount' => (int) $c->students_count,
            'provider' => $c->center_id
                ? ['type' => 'CENTER', 'id' => (int) $c->center_id, 'name' => $c->center_name]
                : ['type' => 'TEACHER', 'id' => (int) $c->author_id, 'name' => $c->author_name],
        ];
    }

    /** @param array{q?:?string,categoryId?:?int,price?:?string,level?:?string,centerId?:?int,sort?:?string,page?:?int,limit?:?int} $f */
    public static function search(array $f): array
    {
        $q = self::publishedQuery();
        if (($s = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%'.addcslashes(mb_substr($s, 0, 100), '%_\\').'%';
            $q->where(fn ($w) => $w->where('c.title', 'like', $like)->orWhere('c.summary', 'like', $like)
                ->orWhere('ce.name', 'like', $like)->orWhere('au.full_name', 'like', $like)->orWhere('cat.name', 'like', $like));
        }
        if (!empty($f['categoryId'])) {
            $q->where('c.category_id', (int) $f['categoryId']);
        }
        if (($f['price'] ?? null) === 'free') {
            $q->where('c.price', 0);
        } elseif (($f['price'] ?? null) === 'paid') {
            $q->where('c.price', '>', 0);
        }
        if (!empty($f['level']) && in_array($f['level'], self::LEVELS, true)) {
            $q->whereIn('c.level', ['ALL', $f['level']]);
        }
        if (!empty($f['centerId'])) {
            $q->where('c.center_id', (int) $f['centerId']);
        }
        match ($f['sort'] ?? 'new') {
            'popular' => $q->orderByDesc('c.students_count')->orderByDesc('c.id'),
            'price_asc' => $q->orderBy('c.price')->orderByDesc('c.id'),
            'price_desc' => $q->orderByDesc('c.price')->orderByDesc('c.id'),
            default => $q->orderByDesc('c.published_at')->orderByDesc('c.id'),
        };
        $limit = max(1, min(50, (int) ($f['limit'] ?? 20)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $total = (clone $q)->count('c.id');
        $rows = $q->offset(($page - 1) * $limit)->limit($limit)->get();
        return ['items' => $rows->map(fn ($c) => self::card($c))->all(), 'page' => $page, 'limit' => $limit, 'total' => $total];
    }

    /** Bosh sahifa: kategoriyalar, yangi/ommabop/bepul kurslar va markazlar. */
    public static function home(): array
    {
        $top = fn (string $sort, ?string $price = null) => self::search(['sort' => $sort, 'price' => $price, 'limit' => 10])['items'];
        $centers = DB::table('courses as c')->join('centers as ce', 'ce.id', '=', 'c.center_id')
            ->where('c.status', 'PUBLISHED')->whereNull('c.deleted_at')->where('ce.status', 'ACTIVE')
            ->groupBy('ce.id', 'ce.name', 'ce.address')->orderByRaw('COUNT(*) DESC')->limit(12)
            ->get(['ce.id', 'ce.name', 'ce.address', DB::raw('COUNT(*) as courses_count'), DB::raw('MIN(c.price) as min_price')]);
        return [
            'categories' => self::categories(),
            'newest' => $top('new'),
            'popular' => $top('popular'),
            'free' => $top('new', 'free'),
            'centers' => $centers->map(fn ($c) => [
                'id' => (int) $c->id, 'name' => $c->name, 'address' => $c->address,
                'coursesCount' => (int) $c->courses_count, 'minPrice' => (int) $c->min_price,
            ])->all(),
        ];
    }

    /** Kurs sahifasi (mehmon ham ko'ra oladi); viewer berilsa — yozilish holati. */
    public static function detail(int $id, ?object $viewer): array
    {
        $c = self::publishedQuery()->where('c.id', $id)->first();
        if (!$c) {
            Err::fail('NOT_FOUND', 'Kurs topilmadi', 404);
        }
        $lessons = DB::table('course_lessons as l')->where('l.course_id', $id)->orderBy('l.position')->orderBy('l.id')
            ->selectRaw('l.id, l.title, l.level, l.is_preview, (SELECT COUNT(*) FROM lesson_tasks t WHERE t.lesson_id = l.id) AS tasks')->get();
        $out = self::card($c) + [
            'description' => $c->description,
            'passPercent' => (int) $c->pass_percent,
            'hasPlacement' => DB::table('course_placement_questions')->where('course_id', $id)->exists(),
            'lessons' => $lessons->map(fn ($l) => [
                'id' => (int) $l->id, 'title' => $l->title, 'level' => $l->level, 'isPreview' => (bool) $l->is_preview, 'tasks' => (int) $l->tasks,
            ])->all(),
            'enrollment' => null,
        ];
        if ($viewer && ($e = self::enrollment((int) $viewer->id, $id))) {
            $out['enrollment'] = self::enrollmentSummary($e);
        }
        return $out;
    }

    // ───────────────────────── Yozilish va to'lov ─────────────────────────

    public static function course(int $id, bool $mustBePublished = true): object
    {
        $c = DB::table('courses')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$c || ($mustBePublished && $c->status !== 'PUBLISHED')) {
            Err::fail('NOT_FOUND', 'Kurs topilmadi', 404);
        }
        if ($mustBePublished && $c->center_id && !SuperService::centerUsable((int) $c->center_id)) {
            Err::fail('NOT_FOUND', 'Kurs topilmadi', 404);
        }
        return $c;
    }

    public static function enrollment(int $userId, int $courseId): ?object
    {
        return DB::table('course_enrollments')->where('user_id', $userId)->where('course_id', $courseId)->first() ?: null;
    }

    public static function enroll(object $user, int $courseId): array
    {
        $c = self::course($courseId);
        if ($e = self::enrollment((int) $user->id, $courseId)) {
            return self::enrollmentSummary($e);
        }
        if ((int) $c->price > 0) {
            Err::fail('PAYMENT_REQUIRED', "Bu pullik kurs. Avval to'lov qiling", 402);
        }
        return self::enrollmentSummary(self::createEnrollment((int) $user->id, $c, null, 0));
    }

    private static function createEnrollment(int $userId, object $course, ?int $orderId, int $paid): object
    {
        DB::transaction(function () use ($userId, $course, $orderId, $paid) {
            $ins = DB::table('course_enrollments')->insertOrIgnore([
                'course_id' => $course->id, 'user_id' => $userId, 'order_id' => $orderId, 'paid_amount' => $paid,
                'status' => 'ACTIVE', 'created_at' => DbUtil::nowStr(),
            ]);
            if ($ins) {
                DB::table('courses')->where('id', $course->id)->increment('students_count');
            }
        });
        return self::enrollment($userId, (int) $course->id);
    }

    /** Pullik kurs uchun buyurtma. */
    public static function checkout(object $user, int $courseId, string $provider = 'DEMO'): array
    {
        $c = self::course($courseId);
        if (self::enrollment((int) $user->id, $courseId)) {
            Err::fail('ALREADY_ENROLLED', 'Siz bu kursga allaqachon yozilgansiz', 409);
        }
        if ((int) $c->price === 0) {
            Err::fail('FREE_COURSE', "Bu kurs bepul — to'lov shart emas");
        }
        if (!in_array($provider, ['CLICK', 'PAYME', 'DEMO'], true)) {
            Err::fail('BAD_PROVIDER', "To'lov usuli noto'g'ri");
        }
        $id = DbUtil::insert('course_orders', [
            'user_id' => $user->id, 'course_id' => $courseId, 'amount' => (int) $c->price, 'provider' => $provider, 'status' => 'PENDING',
        ]);
        return ['orderId' => $id, 'amount' => (int) $c->price, 'provider' => $provider, 'demo' => BillingService::demoEnabled()];
    }

    /** Demo to'lovni tasdiqlash (faqat BILLING_DEMO=true). */
    public static function confirmDemo(object $user, int $orderId): array
    {
        if (!BillingService::demoEnabled()) {
            Err::fail('DEMO_DISABLED', "Demo to'lov o'chirilgan", 403);
        }
        $o = DB::table('course_orders')->where('id', $orderId)->where('user_id', $user->id)->first();
        if (!$o) {
            Err::fail('NOT_FOUND', 'Buyurtma topilmadi', 404);
        }
        return self::confirmOrder($orderId);
    }

    /** TODO(payments): Click/Payme "complete" callback'i shu yerni chaqiradi. Idempotent. */
    public static function confirmOrder(int $orderId): array
    {
        return DB::transaction(function () use ($orderId) {
            $o = DB::table('course_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (!$o || $o->status === 'CANCELED') {
                Err::fail('NOT_FOUND', 'Buyurtma topilmadi yoki bekor qilingan', 404);
            }
            if ($o->status === 'PENDING') {
                DB::table('course_orders')->where('id', $orderId)->update(['status' => 'PAID', 'paid_at' => DbUtil::nowStr()]);
            }
            $c = self::course((int) $o->course_id);
            $e = self::enrollment((int) $o->user_id, (int) $c->id) ?? self::createEnrollment((int) $o->user_id, $c, $orderId, (int) $o->amount);
            return self::enrollmentSummary($e);
        });
    }

    // ───────────────────────── Daraja aniqlash ─────────────────────────

    private static function requireEnrollment(object $user, int $courseId): object
    {
        $e = self::enrollment((int) $user->id, $courseId);
        if (!$e) {
            Err::fail('NOT_ENROLLED', 'Avval kursga yoziling', 403);
        }
        return $e;
    }

    /** Savollar (to'g'ri javobsiz). */
    public static function placementQuestions(object $user, int $courseId): array
    {
        self::requireEnrollment($user, $courseId);
        return DB::table('course_placement_questions')->where('course_id', $courseId)->orderBy('position')->orderBy('id')->get()
            ->map(fn ($q) => ['id' => (int) $q->id, 'question' => $q->question, 'options' => json_decode($q->options, true) ?: []])->all();
    }

    /** @param array<int|string,int> $answers savol id => variant indeksi */
    public static function submitPlacement(object $user, int $courseId, array $answers): array
    {
        $e = self::requireEnrollment($user, $courseId);
        $qs = DB::table('course_placement_questions')->where('course_id', $courseId)->get();
        if ($qs->isEmpty()) {
            Err::fail('NO_PLACEMENT', "Bu kursda daraja testi yo'q. Darajani o'zingiz tanlang");
        }
        $ok = 0;
        foreach ($qs as $q) {
            if (isset($answers[$q->id]) && (int) $answers[$q->id] === (int) $q->correct_index) {
                $ok++;
            }
        }
        $pct = (int) round($ok / $qs->count() * 100);
        $level = $pct < 40 ? 'BEGINNER' : ($pct < 75 ? 'INTERMEDIATE' : 'ADVANCED');
        DB::table('course_enrollments')->where('id', $e->id)->update(['level' => $level, 'placement_score' => $pct]);
        return ['level' => $level, 'levelLabel' => self::LEVEL_LABELS[$level], 'percent' => $pct, 'correct' => $ok, 'total' => $qs->count()];
    }

    public static function setLevel(object $user, int $courseId, string $level): array
    {
        $e = self::requireEnrollment($user, $courseId);
        if (!in_array($level, self::LEVELS, true)) {
            Err::fail('BAD_LEVEL', "Daraja noto'g'ri");
        }
        DB::table('course_enrollments')->where('id', $e->id)->update(['level' => $level]);
        return self::enrollmentSummary(self::enrollment((int) $user->id, $courseId));
    }

    // ───────────────────────── O'rganish ─────────────────────────

    /** Foydalanuvchi darajasiga mos darslar (ALL + o'z darajasi), tartib bilan. */
    private static function visibleLessons(object $enrollment): array
    {
        if (!$enrollment->level) {
            return [];
        }
        return DB::table('course_lessons')->where('course_id', $enrollment->course_id)
            ->whereIn('level', ['ALL', $enrollment->level])->orderBy('position')->orderBy('id')->get()->all();
    }

    private static function doneIds(int $enrollmentId): array
    {
        return DB::table('lesson_progress')->where('enrollment_id', $enrollmentId)->whereNotNull('completed_at')->pluck('lesson_id')->map('intval')->all();
    }

    public static function enrollmentSummary(object $e): array
    {
        $lessons = self::visibleLessons($e);
        $done = array_intersect(array_map(fn ($l) => (int) $l->id, $lessons), self::doneIds((int) $e->id));
        $total = count($lessons);
        return [
            'courseId' => (int) $e->course_id, 'status' => $e->status, 'level' => $e->level,
            'levelLabel' => $e->level ? self::LEVEL_LABELS[$e->level] : null,
            'placementScore' => $e->placement_score !== null ? (int) $e->placement_score : null,
            'needsLevel' => $e->level === null,
            'lessonsTotal' => $total, 'lessonsDone' => count($done),
            'progress' => $total ? (int) round(count($done) / $total * 100) : 0,
        ];
    }

    public static function myCourses(object $user): array
    {
        $rows = DB::table('course_enrollments as e')->join('courses as c', 'c.id', '=', 'e.course_id')
            ->leftJoin('course_categories as cat', 'cat.id', '=', 'c.category_id')
            ->leftJoin('centers as ce', 'ce.id', '=', 'c.center_id')
            ->join('users as au', 'au.id', '=', 'c.author_id')
            ->where('e.user_id', $user->id)->whereNull('c.deleted_at')->orderByDesc('e.id')
            ->select('c.*', 'cat.name as category_name', 'ce.name as center_name', 'au.full_name as author_name',
                'e.id as e_id', 'e.course_id', 'e.level as e_level', 'e.placement_score', 'e.status as e_status')->get();
        return $rows->map(function ($r) {
            $e = (object) ['id' => $r->e_id, 'course_id' => $r->course_id, 'level' => $r->e_level, 'placement_score' => $r->placement_score, 'status' => $r->e_status];
            return self::card($r) + ['enrollment' => self::enrollmentSummary($e)];
        })->all();
    }

    /** Dars ro'yxati: har biri uchun holat (DONE|OPEN|LOCKED). */
    public static function learn(object $user, int $courseId): array
    {
        $e = self::requireEnrollment($user, $courseId);
        $c = DB::table('courses')->where('id', $courseId)->first();
        $lessons = self::visibleLessons($e);
        $done = self::doneIds((int) $e->id);
        $out = [];
        $blocked = false;
        foreach ($lessons as $l) {
            $isDone = in_array((int) $l->id, $done, true);
            $state = $isDone ? 'DONE' : ($blocked ? 'LOCKED' : 'OPEN');
            if (!$isDone) {
                $blocked = true;
            }
            $out[] = ['id' => (int) $l->id, 'title' => $l->title, 'level' => $l->level, 'state' => $state, 'isPreview' => (bool) $l->is_preview];
        }
        return [
            'course' => ['id' => (int) $c->id, 'title' => $c->title, 'passPercent' => (int) $c->pass_percent],
            'enrollment' => self::enrollmentSummary($e),
            'hasPlacement' => DB::table('course_placement_questions')->where('course_id', $courseId)->exists(),
            'lessons' => $out,
        ];
    }

    private static function lessonRow(int $lessonId): object
    {
        $l = DB::table('course_lessons')->where('id', $lessonId)->first();
        if (!$l) {
            Err::fail('NOT_FOUND', 'Dars topilmadi', 404);
        }
        return $l;
    }

    /** Darsni ochish: kirish huquqi + ketma-ketlik tekshiruvi. Qaytaradi [lesson, enrollment|null]. */
    private static function openLesson(object $user, int $lessonId): array
    {
        $l = self::lessonRow($lessonId);
        $c = DB::table('courses')->where('id', $l->course_id)->whereNull('deleted_at')->first();
        if (!$c) {
            Err::fail('NOT_FOUND', 'Dars topilmadi', 404);
        }
        $e = self::enrollment((int) $user->id, (int) $c->id);
        if (!$e) {
            // Yozilmaganlar: faqat nashr etilgan kursning "ochiq namuna" darslari; muallif/admin o'z kursini ko'ra oladi
            $preview = $c->status === 'PUBLISHED' && $l->is_preview && (!$c->center_id || SuperService::centerUsable((int) $c->center_id));
            if (!$preview && !self::canManage($user, $c)) {
                Err::fail('NOT_ENROLLED', 'Bu darsni ko\'rish uchun kursga yoziling', 403);
            }
            return [$l, $c, null];
        }
        if (!$e->level) {
            Err::fail('LEVEL_REQUIRED', 'Avval darajangizni aniqlang', 409);
        }
        $ids = array_map(fn ($x) => (int) $x->id, self::visibleLessons($e));
        $pos = array_search((int) $l->id, $ids, true);
        if ($pos === false) {
            Err::fail('NOT_FOUND', 'Bu dars sizning darajangiz uchun emas', 404);
        }
        $done = self::doneIds((int) $e->id);
        foreach (array_slice($ids, 0, $pos) as $prev) {
            if (!in_array($prev, $done, true)) {
                Err::fail('LESSON_LOCKED', 'Avval oldingi darsning topshiriqlarini bajaring', 403);
            }
        }
        return [$l, $c, $e];
    }

    public static function lesson(object $user, int $lessonId): array
    {
        [$l, $c, $e] = self::openLesson($user, $lessonId);
        $tasks = DB::table('lesson_tasks')->where('lesson_id', $lessonId)->orderBy('position')->orderBy('id')->get();
        $prog = $e ? DB::table('lesson_progress')->where('enrollment_id', $e->id)->where('lesson_id', $lessonId)->first() : null;
        return [
            'id' => (int) $l->id, 'courseId' => (int) $c->id, 'title' => $l->title, 'level' => $l->level,
            'content' => $l->content, 'videoUrl' => $l->video_url,
            'readOnly' => $e === null,
            'completed' => (bool) ($prog?->completed_at), 'bestScore' => $prog ? (int) $prog->score : null,
            'passPercent' => (int) $c->pass_percent,
            'tasks' => $tasks->map(fn ($t) => [
                'id' => (int) $t->id, 'kind' => $t->kind, 'prompt' => $t->prompt, 'options' => $t->options ? json_decode($t->options, true) : null,
            ])->all(),
        ];
    }

    /** @param array<int|string,int|string> $answers topshiriq id => javob */
    public static function submitLesson(object $user, int $lessonId, array $answers): array
    {
        [$l, $c, $e] = self::openLesson($user, $lessonId);
        if (!$e) {
            Err::fail('NOT_ENROLLED', 'Topshiriq topshirish uchun kursga yoziling', 403);
        }
        $tasks = DB::table('lesson_tasks')->where('lesson_id', $lessonId)->get();
        $quiz = 0;
        $right = 0;
        $textOk = true;
        $results = [];
        foreach ($tasks as $t) {
            $a = $answers[$t->id] ?? null;
            if ($t->kind === 'QUIZ') {
                $quiz++;
                $ok = $a !== null && $a !== '' && (int) $a === (int) $t->correct_index;
                $right += $ok ? 1 : 0;
                $results[] = ['taskId' => (int) $t->id, 'correct' => $ok, '_t' => $t];
            } else {
                $filled = is_string($a) && mb_strlen(trim($a)) >= 3;
                $textOk = $textOk && $filled;
                $results[] = ['taskId' => (int) $t->id, 'correct' => $filled, '_t' => $t];
            }
        }
        $score = $quiz ? (int) round($right / $quiz * 100) : 100;
        $passed = $textOk && $score >= (int) $c->pass_percent;

        // Faqat o'tgandan keyin to'g'ri javoblar ochiladi (topib olishni qiyinlashtirish)
        $results = array_map(function ($r) use ($passed) {
            $t = $r['_t'];
            unset($r['_t']);
            if ($passed && $t->kind === 'QUIZ') {
                $r['correctIndex'] = (int) $t->correct_index;
                $r['explanation'] = $t->explanation;
            }
            return $r;
        }, $results);

        $safe = [];
        foreach ($answers as $k => $v) {
            $safe[(string) $k] = is_string($v) ? mb_substr($v, 0, 4000) : (int) $v;
        }
        $now = DbUtil::nowStr();
        $prog = DB::table('lesson_progress')->where('enrollment_id', $e->id)->where('lesson_id', $lessonId)->first();
        if ($prog) {
            DB::table('lesson_progress')->where('id', $prog->id)->update([
                'score' => max((int) $prog->score, $score), 'answers' => DbUtil::json($safe), 'attempts' => $prog->attempts + 1,
                'completed_at' => $prog->completed_at ?: ($passed ? $now : null), 'updated_at' => $now,
            ]);
        } else {
            DB::table('lesson_progress')->insert([
                'enrollment_id' => $e->id, 'lesson_id' => $lessonId, 'score' => $score, 'answers' => DbUtil::json($safe),
                'attempts' => 1, 'completed_at' => $passed ? $now : null, 'updated_at' => $now,
            ]);
        }

        $next = null;
        $courseDone = false;
        if ($passed) {
            $ids = array_map(fn ($x) => (int) $x->id, self::visibleLessons($e));
            $done = self::doneIds((int) $e->id);
            foreach ($ids as $id) {
                if (!in_array($id, $done, true)) {
                    $next = $id;
                    break;
                }
            }
            if ($next === null && $e->status !== 'COMPLETED') {
                DB::table('course_enrollments')->where('id', $e->id)->update(['status' => 'COMPLETED', 'completed_at' => $now]);
                $courseDone = true;
            }
        }
        return ['score' => $score, 'passed' => $passed, 'passPercent' => (int) $c->pass_percent, 'results' => $results,
            'nextLessonId' => $next, 'courseCompleted' => $courseDone];
    }

    // ───────────────────────── Boshqaruv (admin / o'qituvchi) ─────────────────────────

    public static function canManage(object $user, object $course): bool
    {
        if (in_array($user->role, ['ADMIN', 'DIRECTOR'], true)) {
            return $user->center_id && (int) $course->center_id === (int) $user->center_id;
        }
        return $user->role === 'TEACHER' && (int) $course->author_id === (int) $user->id;
    }

    public static function own(object $user, int $courseId): object
    {
        $c = DB::table('courses')->where('id', $courseId)->whereNull('deleted_at')->first();
        if (!$c || !self::canManage($user, $c)) {
            Err::fail('NOT_FOUND', 'Kurs topilmadi', 404);
        }
        return $c;
    }

    public static function ownLesson(object $user, int $lessonId): object
    {
        $l = self::lessonRow($lessonId);
        self::own($user, (int) $l->course_id);
        return $l;
    }

    public static function manageList(object $user): array
    {
        $q = DB::table('courses as c')->leftJoin('course_categories as cat', 'cat.id', '=', 'c.category_id')->whereNull('c.deleted_at')
            ->select('c.*', 'cat.name as category_name')->orderByDesc('c.id');
        if (in_array($user->role, ['ADMIN', 'DIRECTOR'], true)) {
            $q->where('c.center_id', $user->center_id);
        } else {
            $q->where('c.author_id', $user->id);
        }
        return $q->get()->all();
    }

    private static function priceOf(mixed $v): int
    {
        $p = (int) preg_replace('/\D+/', '', (string) $v);
        if ($p > 100_000_000) {
            Err::fail('BAD_PRICE', 'Narx juda katta');
        }
        return $p;
    }

    public static function create(object $user, array $d): int
    {
        $price = ($d['pricing'] ?? 'free') === 'free' ? 0 : self::priceOf($d['price'] ?? 0);
        if (($d['pricing'] ?? 'free') === 'paid' && $price < 1000) {
            Err::fail('BAD_PRICE', "Pullik kurs narxi kamida 1 000 so'm bo'lsin");
        }
        $id = DbUtil::insert('courses', [
            'center_id' => $user->center_id ?: null, 'author_id' => $user->id,
            'category_id' => $d['category_id'] ?: null, 'title' => $d['title'], 'summary' => $d['summary'] ?? null,
            'description' => $d['description'] ?? null, 'level' => $d['level'] ?? 'ALL', 'price' => $price,
            'pass_percent' => (int) ($d['pass_percent'] ?? 60), 'status' => 'DRAFT', 'updated_at' => DbUtil::nowStr(),
        ]);
        if ($user->center_id) {
            DbUtil::audit((int) $user->center_id, (int) $user->id, 'COURSE_CREATED', 'Course', $id);
        }
        return $id;
    }

    public static function update(object $user, int $id, array $d): void
    {
        self::own($user, $id);
        $price = ($d['pricing'] ?? 'free') === 'free' ? 0 : self::priceOf($d['price'] ?? 0);
        if (($d['pricing'] ?? 'free') === 'paid' && $price < 1000) {
            Err::fail('BAD_PRICE', "Pullik kurs narxi kamida 1 000 so'm bo'lsin");
        }
        DB::table('courses')->where('id', $id)->update([
            'category_id' => $d['category_id'] ?: null, 'title' => $d['title'], 'summary' => $d['summary'] ?? null,
            'description' => $d['description'] ?? null, 'level' => $d['level'] ?? 'ALL', 'price' => $price,
            'pass_percent' => (int) ($d['pass_percent'] ?? 60), 'updated_at' => DbUtil::nowStr(),
        ]);
    }

    public static function setStatus(object $user, int $id, string $status): void
    {
        $c = self::own($user, $id);
        if (!in_array($status, ['DRAFT', 'PUBLISHED', 'HIDDEN'], true)) {
            Err::fail('BAD_STATUS', "Holat noto'g'ri");
        }
        if ($status === 'PUBLISHED' && !DB::table('course_lessons')->where('course_id', $id)->exists()) {
            Err::fail('NO_LESSONS', "Nashr qilish uchun kamida bitta dars qo'shing");
        }
        DB::table('courses')->where('id', $id)->update([
            'status' => $status, 'updated_at' => DbUtil::nowStr(),
            'published_at' => $status === 'PUBLISHED' ? ($c->published_at ?: DbUtil::nowStr()) : $c->published_at,
        ]);
    }

    public static function delete(object $user, int $id): void
    {
        self::own($user, $id);
        // Yozilganlar bo'lsa o'chirmaymiz — yashiramiz (o'quvchi progressi saqlanadi)
        if (DB::table('course_enrollments')->where('course_id', $id)->exists()) {
            Err::fail('HAS_STUDENTS', "Bu kursda o'quvchilar bor. O'chirish o'rniga \"Yashirish\" ni tanlang");
        }
        DB::table('courses')->where('id', $id)->update(['deleted_at' => DbUtil::nowStr(), 'status' => 'HIDDEN']);
    }

    private static function recount(int $courseId): void
    {
        DB::table('courses')->where('id', $courseId)->update(['lessons_count' => DB::table('course_lessons')->where('course_id', $courseId)->count()]);
    }

    private static function videoUrl(?string $u): ?string
    {
        $u = trim((string) $u);
        if ($u === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $u) || !filter_var($u, FILTER_VALIDATE_URL)) {
            Err::fail('BAD_URL', "Video havolasi http(s) bilan boshlansin");
        }
        return $u;
    }

    public static function addLesson(object $user, int $courseId, array $d): int
    {
        self::own($user, $courseId);
        $pos = (int) DB::table('course_lessons')->where('course_id', $courseId)->max('position') + 1;
        $id = DbUtil::insert('course_lessons', [
            'course_id' => $courseId, 'position' => $pos, 'title' => $d['title'], 'level' => $d['level'] ?? 'ALL',
            'content' => $d['content'] ?? null, 'video_url' => self::videoUrl($d['video_url'] ?? null),
            'is_preview' => !empty($d['is_preview']), 'created_at' => DbUtil::nowStr(),
        ]);
        self::recount($courseId);
        return $id;
    }

    public static function updateLesson(object $user, int $lessonId, array $d): void
    {
        $l = self::ownLesson($user, $lessonId);
        DB::table('course_lessons')->where('id', $lessonId)->update([
            'title' => $d['title'], 'level' => $d['level'] ?? 'ALL', 'content' => $d['content'] ?? null,
            'video_url' => self::videoUrl($d['video_url'] ?? null), 'is_preview' => !empty($d['is_preview']),
        ]);
    }

    public static function deleteLesson(object $user, int $lessonId): void
    {
        $l = self::ownLesson($user, $lessonId);
        if (DB::table('lesson_progress')->where('lesson_id', $lessonId)->exists()) {
            Err::fail('HAS_PROGRESS', "Bu darsni o'quvchilar o'tgan — o'chirib bo'lmaydi");
        }
        DB::transaction(function () use ($lessonId, $l) {
            DB::table('lesson_tasks')->where('lesson_id', $lessonId)->delete();
            DB::table('course_lessons')->where('id', $lessonId)->delete();
            self::recount((int) $l->course_id);
        });
    }

    /** Darsni bir pog'ona yuqoriga/pastga (position almashtirish). */
    public static function moveLesson(object $user, int $lessonId, int $dir): void
    {
        $l = self::ownLesson($user, $lessonId);
        $all = DB::table('course_lessons')->where('course_id', $l->course_id)->orderBy('position')->orderBy('id')->pluck('id')->map('intval')->all();
        $i = array_search((int) $lessonId, $all, true);
        $j = $i + ($dir < 0 ? -1 : 1);
        if ($i === false || !isset($all[$j])) {
            return;
        }
        [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
        DB::transaction(function () use ($all) {
            foreach ($all as $p => $id) {
                DB::table('course_lessons')->where('id', $id)->update(['position' => $p + 1]);
            }
        });
    }

    public static function lessonTasks(int $lessonId): array
    {
        return DB::table('lesson_tasks')->where('lesson_id', $lessonId)->orderBy('position')->orderBy('id')->get()->map(function ($t) {
            $t->options = $t->options ? json_decode($t->options, true) : [];
            return $t;
        })->all();
    }

    public static function addTask(object $user, int $lessonId, array $d): void
    {
        self::ownLesson($user, $lessonId);
        $pos = (int) DB::table('lesson_tasks')->where('lesson_id', $lessonId)->max('position') + 1;
        if (($d['kind'] ?? 'QUIZ') === 'TEXT') {
            DB::table('lesson_tasks')->insert(['lesson_id' => $lessonId, 'kind' => 'TEXT', 'prompt' => $d['prompt'], 'position' => $pos]);
            return;
        }
        $opts = array_values(array_filter(array_map('trim', (array) ($d['options'] ?? [])), fn ($o) => $o !== ''));
        $ci = (int) ($d['correct_index'] ?? -1);
        if (count($opts) < 2 || $ci < 0 || $ci >= count($opts)) {
            Err::fail('BAD_QUESTION', "Kamida 2 variant va to'g'ri javob kerak");
        }
        DB::table('lesson_tasks')->insert([
            'lesson_id' => $lessonId, 'kind' => 'QUIZ', 'prompt' => $d['prompt'], 'options' => DbUtil::json($opts),
            'correct_index' => $ci, 'explanation' => ($d['explanation'] ?? null) ?: null, 'position' => $pos,
        ]);
    }

    /** "Javob: B" formatidagi matndan ommaviy yuklash. @return array{added:int, errors:string[]} */
    public static function importTasks(object $user, int $lessonId, string $raw): array
    {
        self::ownLesson($user, $lessonId);
        $p = ExamService::parseBulk($raw);
        $pos = (int) DB::table('lesson_tasks')->where('lesson_id', $lessonId)->max('position');
        DB::transaction(function () use ($p, $lessonId, &$pos) {
            foreach ($p['questions'] as $q) {
                DB::table('lesson_tasks')->insert([
                    'lesson_id' => $lessonId, 'kind' => 'QUIZ', 'prompt' => $q['text'], 'options' => DbUtil::json($q['options']),
                    'correct_index' => $q['correct'], 'position' => ++$pos,
                ]);
            }
        });
        return ['added' => count($p['questions']), 'errors' => $p['errors']];
    }

    public static function deleteTask(object $user, int $lessonId, int $taskId): void
    {
        self::ownLesson($user, $lessonId);
        DB::table('lesson_tasks')->where('id', $taskId)->where('lesson_id', $lessonId)->delete();
    }

    public static function placementList(int $courseId): array
    {
        return DB::table('course_placement_questions')->where('course_id', $courseId)->orderBy('level')->orderBy('position')->orderBy('id')->get()
            ->map(function ($q) {
                $q->options = json_decode($q->options, true) ?: [];
                return $q;
            })->all();
    }

    public static function importPlacement(object $user, int $courseId, int $level, string $raw): array
    {
        self::own($user, $courseId);
        $level = max(1, min(3, $level));
        $p = ExamService::parseBulk($raw);
        $pos = (int) DB::table('course_placement_questions')->where('course_id', $courseId)->max('position');
        DB::transaction(function () use ($p, $courseId, $level, &$pos) {
            foreach ($p['questions'] as $q) {
                DB::table('course_placement_questions')->insert([
                    'course_id' => $courseId, 'level' => $level, 'question' => $q['text'], 'options' => DbUtil::json($q['options']),
                    'correct_index' => $q['correct'], 'position' => ++$pos,
                ]);
            }
        });
        return ['added' => count($p['questions']), 'errors' => $p['errors']];
    }

    public static function deletePlacement(object $user, int $courseId, int $qid): void
    {
        self::own($user, $courseId);
        DB::table('course_placement_questions')->where('id', $qid)->where('course_id', $courseId)->delete();
    }

    /** Kurs bo'yicha o'quvchilar (muallif/admin uchun). */
    public static function students(object $user, int $courseId): array
    {
        self::own($user, $courseId);
        $total = DB::table('course_lessons')->where('course_id', $courseId)->count();
        return DB::table('course_enrollments as e')->join('users as u', 'u.id', '=', 'e.user_id')->where('e.course_id', $courseId)
            ->selectRaw('u.full_name, e.level, e.status, e.paid_amount, e.created_at, (SELECT COUNT(*) FROM lesson_progress p WHERE p.enrollment_id = e.id AND p.completed_at IS NOT NULL) AS done')
            ->orderByDesc('e.id')->limit(300)->get()->map(function ($r) use ($total) {
                $r->total = $total;
                return $r;
            })->all();
    }
}
