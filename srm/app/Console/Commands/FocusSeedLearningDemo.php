<?php

namespace App\Console\Commands;

use App\Support\DbUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ta'lim ekotizimi demo ma'lumotlari: mustaqil o'qituvchilar (faol va tasdiq kutayotgan), o'quvchilar,
 * 4 ta o'quv markazi, 8 ta kurs (pullik/bepul), darslar, topshiriqlar, daraja testlari, yozilishlar va progress.
 * Idempotent: mavjud yozuvlarni qayta yaratmaydi. Ma'lumotlar database/seed-data/learning_demo.php da.
 */
class FocusSeedLearningDemo extends Command
{
    protected $signature = 'focus:seed-learning-demo {--password=Demo12345! : Demo foydalanuvchilar paroli}';
    protected $description = "Kurslar katalogi, mustaqil o'qituvchi/o'quvchi va markaz kurslari demo ma'lumotlari";

    public function handle(): int
    {
        $data = require database_path('seed-data/learning_demo.php');
        $pass = (string) $this->option('password');
        $hash = Hash::make($pass);
        $now = DbUtil::nowStr();

        DB::transaction(function () use ($data, $hash, $now) {
            $cats = DB::table('course_categories')->pluck('id', 'slug')->all();
            $pro = DB::table('plans')->where('code', 'pro')->value('id');

            // Mustaqil o'qituvchilar (faol) va kutayotganlar
            $teachers = [];
            foreach ($data['teachers'] as $i => $t) {
                $teachers[$i] = $this->independent($t, 'TEACHER', 'ACTIVE', $hash, $now);
                $this->application($teachers[$i], $t, 'APPROVED', $now);
            }
            foreach ($data['pending_teachers'] as $t) {
                $uid = $this->independent($t, 'TEACHER', 'PENDING', $hash, $now);
                $this->application($uid, $t, 'PENDING', $now);
            }

            // Markazlar va ularning direktorlari (kurs muallifi)
            $authors = [];
            foreach ($data['centers'] as $i => $c) {
                $cid = (int) DB::table('centers')->where('name', $c['name'])->value('id');
                if (!$cid) {
                    $cid = DbUtil::insert('centers', [
                        'name' => $c['name'], 'timezone' => 'Asia/Tashkent', 'status' => 'ACTIVE', 'address' => $c['address'],
                        'plan_id' => $pro, 'is_trial' => false, 'valid_until' => DbUtil::now()->addYear()->format('Y-m-d'), 'updated_at' => $now,
                    ]);
                } elseif (!DB::table('centers')->where('id', $cid)->value('address')) {
                    DB::table('centers')->where('id', $cid)->update(['address' => $c['address']]);
                }
                $dir = $c['director'] ?? ['phone' => '+998909000001', 'name' => 'Demo Direktor'];
                $uid = (int) DB::table('users')->where('center_id', $cid)->where('phone', $dir['phone'])->value('id');
                if (!$uid) {
                    $uid = DbUtil::insert('users', ['center_id' => $cid, 'role' => 'DIRECTOR', 'full_name' => $dir['name'], 'phone' => $dir['phone'], 'password' => $hash, 'updated_at' => $now]);
                }
                $authors[$i] = ['center' => $cid, 'user' => $uid];
            }

            // O'quvchilar (markazsiz)
            $learner = $this->independent(['phone' => '+998909400001', 'name' => "Demo O'quvchi"], 'LEARNER', 'ACTIVE', $hash, $now);
            $this->independent(['phone' => '+998909400002', 'name' => 'Yangi Foydalanuvchi'], 'LEARNER', 'ACTIVE', $hash, $now);

            // Kurslar
            $courseIds = [];
            foreach ($data['courses'] as $k => $c) {
                [$type, $n] = $c['provider'];
                $centerId = $type === 'C' ? $authors[$n]['center'] : null;
                $authorId = $type === 'C' ? $authors[$n]['user'] : $teachers[$n];
                $existing = (int) DB::table('courses')->where('author_id', $authorId)->where('title', $c['title'])->whereNull('deleted_at')->value('id');
                if ($existing) {
                    $courseIds[$k] = $existing;
                    continue;
                }
                $cid = DbUtil::insert('courses', [
                    'center_id' => $centerId, 'author_id' => $authorId, 'category_id' => $cats[$c['cat']] ?? null,
                    'title' => $c['title'], 'summary' => $c['summary'], 'description' => $c['description'], 'level' => 'ALL',
                    'price' => $c['price'], 'status' => 'PUBLISHED', 'pass_percent' => 60, 'lessons_count' => count($c['lessons']),
                    'students_count' => $c['students'], 'published_at' => DbUtil::now()->subDays(40 - $k * 4)->format('Y-m-d H:i:s'), 'updated_at' => $now,
                ]);
                $courseIds[$k] = $cid;
                foreach ($c['lessons'] as $pos => [$title, $level, $content, $tasks]) {
                    $lid = DbUtil::insert('course_lessons', [
                        'course_id' => $cid, 'position' => $pos + 1, 'title' => $title, 'level' => $level, 'content' => $content,
                        'is_preview' => $pos === 0, 'created_at' => $now,
                    ]);
                    foreach ($tasks as $tp => $q) {
                        DB::table('lesson_tasks')->insert([
                            'lesson_id' => $lid, 'kind' => 'QUIZ', 'prompt' => $q[0], 'options' => DbUtil::json($q[1]), 'correct_index' => $q[2],
                            'explanation' => $q[3] ?? null, 'position' => $tp + 1,
                        ]);
                    }
                    // Bitta darsda erkin javobli topshiriq namunasi
                    if ($level === 'INTERMEDIATE') {
                        DB::table('lesson_tasks')->insert(['lesson_id' => $lid, 'kind' => 'TEXT', 'prompt' => "Shu mavzuni o'z so'zlaringiz bilan 2-3 gapda tushuntiring.", 'position' => count($tasks) + 1]);
                    }
                }
                foreach ($c['placement'] as $pp => [$q, $opts, $correct, $lvl]) {
                    DB::table('course_placement_questions')->insert([
                        'course_id' => $cid, 'level' => $lvl, 'question' => $q, 'options' => DbUtil::json($opts), 'correct_index' => $correct, 'position' => $pp + 1,
                    ]);
                }
            }

            // Demo o'quvchining yozilishlari va progressi
            $this->enroll($learner, $courseIds[0], $data['courses'][0], 'INTERMEDIATE', 67, 1, false, $now);   // Ingliz tili: 1 dars tugagan, 2-darsda davom etadi
            $this->enroll($learner, $courseIds[2], $data['courses'][2], 'BEGINNER', 33, 3, false, $now);       // Algebra: tugatilgan
            $this->enroll($learner, $courseIds[4], $data['courses'][4], 'BEGINNER', null, 1, true, $now);      // Python (pullik): 1 dars
            $this->enroll($learner, $courseIds[1], $data['courses'][1], null, null, 0, true, $now);            // IELTS (pullik): daraja testi kutmoqda

            // Darsxonam: demo markazdagi o'quvchi hisobini ulash
            $center0 = $authors[0]['center'];
            $stu = (int) DB::table('users')->where('center_id', $center0)->where('role', 'STUDENT')->where('phone', '+998909200001')->value('id');
            if ($stu) {
                DB::table('account_links')->insertOrIgnore(['owner_id' => $learner, 'linked_user_id' => $stu, 'created_at' => $now]);
            }
        });

        $this->info('Tayyor!');
        $this->line('Parol (hamma demo hisob): '.$pass);
        $this->table(['Rol', 'Telefon', 'Izoh'], [
            ["O'quvchi (mustaqil)", '+998909400001', "Demo O'quvchi: 4 ta kursga yozilgan, markaz hisobi ulangan (Darsxonam)"],
            ["O'quvchi (yangi)", '+998909400002', "Hech narsaga yozilmagan — katalogni ko'rish uchun"],
            ["O'qituvchi (faol)", '+998909500001', 'Dilnoza Karimova — Ingliz tili (veb: /manage/courses)'],
            ["O'qituvchi (faol)", '+998909500002', 'Bobur Rahimov — Matematika'],
            ["O'qituvchi (faol)", '+998909500003', 'Jasur Aliyev — Dasturlash'],
            ["O'qituvchi (kutmoqda)", '+998909500011 / 012', "Superadmin /super/teachers da tasdiqlaydi"],
            ['Direktorlar', '+998909000001, 010001-010003', 'Markaz kurslarini /manage/courses da boshqaradi'],
        ]);
        return self::SUCCESS;
    }

    private function independent(array $u, string $role, string $status, string $hash, string $now): int
    {
        $id = (int) DB::table('users')->where('phone', $u['phone'])->whereNull('center_id')->value('id');
        if ($id) {
            return $id;
        }
        return DbUtil::insert('users', [
            'center_id' => null, 'role' => $role, 'full_name' => $u['name'], 'phone' => $u['phone'],
            'password' => $hash, 'status' => $status, 'updated_at' => $now,
        ]);
    }

    private function application(int $userId, array $t, string $status, string $now): void
    {
        if (DB::table('teacher_applications')->where('user_id', $userId)->exists()) {
            return;
        }
        DB::table('teacher_applications')->insert([
            'user_id' => $userId, 'specialty' => $t['specialty'], 'about' => $t['about'] ?? null, 'experience_years' => $t['years'] ?? 0,
            'status' => $status, 'reviewed_at' => $status === 'APPROVED' ? $now : null, 'created_at' => $now,
        ]);
    }

    /** Yozilish + (pullik bo'lsa) to'langan buyurtma + birinchi $done ta ko'rinadigan dars bajarilgan. */
    private function enroll(int $userId, int $courseId, array $c, ?string $level, ?int $score, int $done, bool $paid, string $now): void
    {
        if (DB::table('course_enrollments')->where('user_id', $userId)->where('course_id', $courseId)->exists()) {
            return;
        }
        $orderId = null;
        $amount = 0;
        if ($paid && $c['price'] > 0) {
            $amount = (int) $c['price'];
            $orderId = DbUtil::insert('course_orders', ['user_id' => $userId, 'course_id' => $courseId, 'amount' => $amount, 'provider' => 'DEMO', 'status' => 'PAID', 'paid_at' => $now]);
        }
        $lessons = $level
            ? DB::table('course_lessons')->where('course_id', $courseId)->whereIn('level', ['ALL', $level])->orderBy('position')->pluck('id')->all()
            : [];
        $complete = $level && $done >= count($lessons);
        $eid = DB::table('course_enrollments')->insertGetId([
            'course_id' => $courseId, 'user_id' => $userId, 'level' => $level, 'placement_score' => $score,
            'status' => $complete ? 'COMPLETED' : 'ACTIVE', 'order_id' => $orderId, 'paid_amount' => $amount,
            'created_at' => $now, 'completed_at' => $complete ? $now : null,
        ]);
        foreach (array_slice($lessons, 0, $done) as $lid) {
            DB::table('lesson_progress')->insert(['enrollment_id' => $eid, 'lesson_id' => $lid, 'score' => 100, 'attempts' => 1, 'completed_at' => $now, 'updated_at' => $now]);
        }
        DB::table('courses')->where('id', $courseId)->increment('students_count');
    }
}
