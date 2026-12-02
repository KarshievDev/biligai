<?php

namespace App\Console\Commands;

use App\Support\DbUtil;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Demo markaz: 300 o'quvchi, 300 ota-ona, 15 ustoz, 30 guruh.
 * Darslar haftada 3 kun (Du-Cho-Ju yoki Se-Pa-Sha) 2 soatdan; har bir guruh 2 haftada bir yakshanba kuni 2 soatlik
 * onlayn imtihon topshiradi (savollar database/seed-data/exam_bank.php dan yuklanadi).
 * Idempotent: qayta ishga tushirsa mavjudlarini o'tkazib yuboradi. Alohida "Demo" markaz yaratadi.
 */
class FocusSeedDemo extends Command
{
    protected $signature = 'focus:seed-demo {--password=Demo12345! : Demo foydalanuvchilar uchun umumiy parol} {--center=Demo O\'quv Markazi}
        {--for-phone= : Shu telefonli admin/direktorning MAVJUD markaziga yozadi (yangi markaz yaratmaydi)}
        {--fresh : Markazdagi eski ustoz/o\'quvchi/ota-ona/guruh/dars ma\'lumotlarini o\'chirib, qaytadan to\'ldiradi (admin/direktor qoladi)}';
    protected $description = "Demo markazni to'ldiradi: 300 o'quvchi, 300 ota-ona, 15 ustoz, 30 guruh, jadval, imtihonlar";

    private const SLOTS = [['09:00', '11:00'], ['11:15', '13:15'], ['14:00', '16:00'], ['16:15', '18:15']];
    /** Ustoz indeksi (0..14) -> fan indeksi (0..9) */
    private const TEACHER_SUBJECT = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 0, 1, 2, 3, 4];

    public function handle(): int
    {
        $name = (string) $this->option('center');
        $centerId = 0;
        if ($phone = $this->option('for-phone')) {
            $centerId = (int) DB::table('users')->where('phone', DbUtil::normalizePhone((string) $phone))->whereIn('role', ['ADMIN', 'DIRECTOR'])->whereNotNull('center_id')->value('center_id');
            if (!$centerId) {
                $this->error('Bu telefonli admin/direktor topilmadi');
                return self::FAILURE;
            }
            $name = (string) DB::table('centers')->where('id', $centerId)->value('name');
        } else {
            $centerId = (int) DB::table('centers')->where('name', $name)->value('id');
        }
        if ($this->option('fresh')) {
            if (!$centerId) {
                $this->error('--fresh uchun mavjud markaz kerak (--for-phone=...)');
                return self::FAILURE;
            }
            if (!$this->confirm("«{$name}» markazidagi barcha ustoz, o'quvchi, ota-ona, guruh, dars, imtihon va baholar O'CHIRILADI (admin/direktor qoladi). Davom etamizmi?", false)) {
                $this->warn('Bekor qilindi');
                return self::FAILURE;
            }
            $this->wipeCenter($centerId);
            $this->info('Eski ma\'lumotlar tozalandi');
        }
        if (!$centerId) {
            $pro = DB::table('plans')->where('code', 'pro')->value('id');
            $centerId = DbUtil::insert('centers', [
                'name' => $name, 'timezone' => 'Asia/Tashkent', 'status' => 'ACTIVE', 'plan_id' => $pro, 'is_trial' => false,
                'valid_until' => DbUtil::now()->addYear()->format('Y-m-d'), 'updated_at' => DbUtil::nowStr(),
            ]);
        }
        $tz = Settings::timezone($centerId);
        $now = DbUtil::nowStr();
        $passHash = Hash::make((string) $this->option('password'));
        $passEnc = Crypt::encryptString((string) $this->option('password'));
        $today = Carbon::now($tz)->startOfDay();

        $this->info('Foydalanuvchilar yaratilmoqda…');
        DB::transaction(function () use ($centerId, $tz, $now, $passHash, $passEnc, $today) {
            [$subjectIds, $roomIds] = $this->catalog($centerId);
            if (!DB::table('users')->where('center_id', $centerId)->where('phone', '+998909000001')->exists()) {
                DbUtil::insert('users', ['center_id' => $centerId, 'role' => 'DIRECTOR', 'full_name' => 'Demo Direktor', 'phone' => '+998909000001', 'password' => $passHash, 'updated_at' => $now]);
            }
            $teacherIds = $this->teachers($centerId, $now, $passHash, $passEnc);
            [$studentIds, $parentIds] = $this->studentsAndParents($centerId, $now, $passHash, $passEnc);
            $groups = $this->groups($centerId, $subjectIds, $roomIds, $teacherIds, $studentIds, $today, $now);
            $this->lessonsAndAttendance($centerId, $groups, $today, $tz, $now);
            $this->journal($centerId, $groups, $today, $now);
            $this->exams($centerId, $groups, $today, $tz, $now);
            $this->devicesAndContacts($studentIds, $parentIds, $now);
        });

        $c = fn (string $t, array $w = []) => DB::table($t)->where($w)->count();
        $this->info('Tayyor!');
        $this->line(sprintf('Markaz: %s | ustoz %d | o\'quvchi %d | ota-ona %d | guruh %d | dars %d | imtihon %d | savol %d',
            $name, $c('users', ['center_id' => $centerId, 'role' => 'TEACHER']), $c('users', ['center_id' => $centerId, 'role' => 'STUDENT']),
            $c('users', ['center_id' => $centerId, 'role' => 'PARENT']), $c('groups', ['center_id' => $centerId]), $c('lessons', ['center_id' => $centerId]),
            $c('exams', ['center_id' => $centerId]), DB::table('exam_questions')->whereIn('exam_id', DB::table('exams')->where('center_id', $centerId)->select('id'))->count()));
        $this->line('Parol (hamma demo foydalanuvchi): '.$this->option('password'));
        $this->line("Direktor: +998909000001 | Ustoz: +998909100001 | O'quvchi: +998909200001 | Ota-ona: +998909300001");
        return self::SUCCESS;
    }

    /** Markaz ma'lumotlarini (admin/direktor, to'lovlar va audit qoladi) tozalaydi. */
    private function wipeCenter(int $centerId): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($centerId) {
                $staff = DB::table('users')->where('center_id', $centerId)->whereIn('role', ['ADMIN', 'DIRECTOR'])->pluck('id')->all() ?: [0];
                $victims = DB::table('users')->where('center_id', $centerId)->whereNotIn('id', $staff)->select('id');
                $groups = DB::table('groups')->where('center_id', $centerId)->select('id');
                $lessons = DB::table('lessons')->where('center_id', $centerId)->select('id');
                $sessions = DB::table('lesson_sessions')->where('center_id', $centerId)->select('id');
                $exams = DB::table('exams')->where('center_id', $centerId)->select('id');
                $attempts = DB::table('exam_attempts')->whereIn('exam_id', $exams)->select('id');
                $homeworks = DB::table('homeworks')->where('center_id', $centerId)->select('id');
                $lockSessions = DB::table('lock_sessions')->whereIn('session_id', $sessions)->select('id');

                DB::table('exam_answers')->whereIn('attempt_id', $attempts)->delete();
                DB::table('exam_attempts')->whereIn('exam_id', $exams)->delete();
                DB::table('exam_questions')->whereIn('exam_id', $exams)->delete();
                DB::table('exams')->where('center_id', $centerId)->delete();
                DB::table('grades')->where('center_id', $centerId)->delete();
                DB::table('homework_submissions')->whereIn('homework_id', $homeworks)->delete();
                DB::table('homework_targets')->whereIn('homework_id', $homeworks)->delete();
                DB::table('homeworks')->where('center_id', $centerId)->delete();
                DB::table('attendance')->whereIn('lesson_id', $lessons)->delete();
                DB::table('qr_scan_attempts')->whereIn('session_id', $sessions)->delete();
                if (Schema::hasTable('lock_events') && Schema::hasColumn('lock_events', 'lock_session_id')) {
                    DB::table('lock_events')->whereIn('lock_session_id', $lockSessions)->delete();
                }
                DB::table('lock_sessions')->whereIn('session_id', $sessions)->delete();
                DB::table('lesson_start_photos')->whereIn('session_id', $sessions)->delete();
                DB::table('lesson_sessions')->where('center_id', $centerId)->delete();
                DB::table('lessons')->where('center_id', $centerId)->delete();
                DB::table('schedule_slots')->whereIn('group_id', $groups)->delete();
                DB::table('syllabus_topics')->whereIn('group_id', $groups)->delete();
                DB::table('materials')->where('center_id', $centerId)->delete();
                DB::table('chat_reads')->whereIn('group_id', $groups)->delete();
                DB::table('chat_messages')->where('center_id', $centerId)->delete();
                DB::table('group_student')->whereIn('group_id', $groups)->delete();
                DB::table('groups')->where('center_id', $centerId)->delete();
                DB::table('rooms')->where('center_id', $centerId)->delete();
                DB::table('subjects')->where('center_id', $centerId)->delete();
                DB::table('parent_student')->whereIn('student_id', $victims)->orWhereIn('parent_id', $victims)->delete();
                DB::table('whitelist_contacts')->whereIn('student_id', $victims)->delete();
                DB::table('devices')->whereIn('user_id', $victims)->delete();
                DB::table('notifications')->whereIn('user_id', $victims)->delete();
                DB::table('api_tokens')->whereIn('user_id', $victims)->delete();
                DB::table('users')->where('center_id', $centerId)->whereNotIn('id', $staff)->delete();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function catalog(int $centerId): array
    {
        $subjects = ['Matematika', 'Fizika', 'Ingliz tili (IELTS)', 'Kimyo', 'Biologiya', 'Tarix', 'Ona tili va adabiyot', 'Informatika va IT', 'Rus tili', 'Mental arifmetika'];
        $sid = [];
        foreach ($subjects as $n) {
            $id = DB::table('subjects')->where('center_id', $centerId)->where('name', $n)->value('id') ?: DB::table('subjects')->insertGetId(['center_id' => $centerId, 'name' => $n]);
            $sid[] = (int) $id;
        }
        $rid = [];
        foreach (['101-xona', '102-xona', '103-xona', '104-xona', '201-xona', '202-xona', '203-xona', '204-xona'] as $n) {
            $id = DB::table('rooms')->where('center_id', $centerId)->where('name', $n)->value('id') ?: DB::table('rooms')->insertGetId(['center_id' => $centerId, 'name' => $n, 'capacity' => 20]);
            $rid[] = (int) $id;
        }
        return [$sid, $rid];
    }

    private function teachers(int $centerId, string $now, string $hash, string $enc): array
    {
        $names = ['Akramov Dilshod', 'Karimova Nilufar', 'Sodiqov Jamshid', 'Muxtorova Gulnora', 'Rahmatullayev Sherzod', 'Yo\'ldosheva Madina', 'Qodirov Bekzod',
            'Ismoilova Shahlo', 'Normatov Anvar', 'Xasanova Dildora', 'Tojiboyev Sardor', 'Abdullayeva Zarina', 'Ergashev Otabek', 'Nazarova Feruza', 'Mirzayev Jahongir'];
        $phones = [];
        foreach ($names as $i => $n) {
            $phones[$i] = '+99890910'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
        }
        $have = DB::table('users')->where('center_id', $centerId)->whereIn('phone', $phones)->pluck('id', 'phone');
        $rows = [];
        foreach ($names as $i => $n) {
            if (!isset($have[$phones[$i]])) {
                $rows[] = ['center_id' => $centerId, 'role' => 'TEACHER', 'full_name' => $n, 'phone' => $phones[$i], 'password' => $hash, 'password_enc' => $enc, 'status' => 'ACTIVE', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('users')->insert($rows);
        $ids = DB::table('users')->where('center_id', $centerId)->whereIn('phone', $phones)->pluck('id', 'phone');
        return array_map(fn ($p) => (int) $ids[$p], $phones);
    }

    private function studentsAndParents(int $centerId, string $now, string $hash, string $enc): array
    {
        $m = ['Azizbek', 'Jasur', 'Sardor', 'Bobur', 'Doston', 'Shohruh', 'Behruz', 'Islom', 'Temur', 'Kamron', 'Umid', 'Firdavs', 'Muhammad', 'Sanjar', 'Otabek', 'Farrux', 'Javohir', 'Zafar', 'Akmal', 'Rustam'];
        $f = ['Madina', 'Malika', 'Sevara', 'Dilnoza', 'Zilola', 'Shahnoza', 'Mohira', 'Nigora', 'Guzal', 'Kamola', 'Munisa', 'Sabina', 'Ruxshona', 'Diyora', 'Parizoda', 'Rayhona', 'Asal', 'Laylo', 'Iroda', 'Umida'];
        $l = ['Karimov', 'Abdullayev', 'Toshmatov', 'Rahimov', 'Yusupov', 'Nazarov', 'Qodirov', 'Alimov', 'Ergashev', 'Xolmatov', 'Ismoilov', 'Sultonov', 'Mirzayev', 'Turgunov', 'Saidov', 'Hasanov', 'Usmonov', 'Raxmatov', 'Sharipov', 'Tursunov'];
        $sp = $pp = $sRows = $pRows = [];
        for ($i = 1; $i <= 300; $i++) {
            $girl = $i % 2 === 0;
            $ln = $l[intdiv($i - 1, 15) % 20];
            $fn = $girl ? $f[($i * 3) % 20] : $m[($i * 3) % 20];
            $sp[$i] = '+99890920'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $pp[$i] = '+99890930'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $mother = $i % 3 !== 0;
            $sRows[$sp[$i]] = ['center_id' => $centerId, 'role' => 'STUDENT', 'full_name' => ($girl ? $ln.'a' : $ln).' '.$fn, 'phone' => $sp[$i], 'password' => $hash, 'password_enc' => $enc,
                'status' => 'ACTIVE', 'student_code' => 'ST-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'created_at' => $now, 'updated_at' => $now];
            $pRows[$pp[$i]] = ['center_id' => $centerId, 'role' => 'PARENT', 'full_name' => ($mother ? $ln.'a' : $ln).' '.($mother ? $f[($i * 5 + 2) % 20] : $m[($i * 5 + 2) % 20]),
                'phone' => $pp[$i], 'password' => $hash, 'password_enc' => $enc, 'status' => 'ACTIVE', 'created_at' => $now, 'updated_at' => $now];
        }
        foreach ([$sRows, $pRows] as $set) {
            $have = DB::table('users')->where('center_id', $centerId)->whereIn('phone', array_keys($set))->pluck('id', 'phone');
            foreach (array_chunk(array_values(array_diff_key($set, $have->all())), 100) as $chunk) {
                DB::table('users')->insert($chunk);
            }
        }
        $sIds = DB::table('users')->where('center_id', $centerId)->whereIn('phone', array_values($sp))->pluck('id', 'phone');
        $pIds = DB::table('users')->where('center_id', $centerId)->whereIn('phone', array_values($pp))->pluck('id', 'phone');
        $students = $parents = $links = [];
        for ($i = 1; $i <= 300; $i++) {
            $students[] = (int) $sIds[$sp[$i]];
            $parents[] = (int) $pIds[$pp[$i]];
            $links[] = ['parent_id' => $parents[$i - 1], 'student_id' => $students[$i - 1], 'relation' => $i % 3 !== 0 ? 'MOTHER' : 'FATHER', 'is_primary' => true, 'can_approve_contacts' => true];
        }
        DB::table('parent_student')->upsert($links, ['parent_id', 'student_id'], ['relation']);
        return [$students, $parents];
    }

    /** 30 guruh: 0..14 — Du/Cho/Ju, 15..29 — Se/Pa/Sha. Har bir ustozda ikkita guruh (turli kunlarda). */
    private function groups(int $centerId, array $subjectIds, array $roomIds, array $teacherIds, array $studentIds, Carbon $today, string $now): array
    {
        $subjectNames = DB::table('subjects')->whereIn('id', $subjectIds)->pluck('name', 'id');
        $short = [0 => 'Matematika', 1 => 'Fizika', 2 => 'IELTS', 3 => 'Kimyo', 4 => 'Biologiya', 5 => 'Tarix', 6 => 'Adabiyot', 7 => 'IT', 8 => 'Rus tili', 9 => 'Mental'];
        $count = [];
        $out = [];
        $gm = [];
        foreach (DB::table('groups')->where('center_id', $centerId)->whereNull('deleted_at')->pluck('id', 'name') as $n => $id) {
            $gm[$n] = (int) $id;
        }
        for ($g = 0; $g < 30; $g++) {
            $pattern = $g < 15 ? 'A' : 'B';
            $t = $g % 15;
            $s = self::TEACHER_SUBJECT[$t];
            $count[$s] = ($count[$s] ?? 0) + 1;
            $name = $short[$s].'-'.$count[$s].($pattern === 'A' ? ' (Du-Cho-Ju)' : ' (Se-Pa-Sha)');
            $slot = $t % 4;
            $room = $roomIds[($pattern === 'A' ? 0 : 4) + intdiv($t, 4)];
            $gid = $gm[$name] ?? DbUtil::insert('groups', ['center_id' => $centerId, 'name' => $name, 'subject_id' => $subjectIds[$s], 'teacher_id' => $teacherIds[$t],
                'room_id' => $room, 'status' => 'ACTIVE', 'starts_on' => $today->copy()->subDays(42)->format('Y-m-d')]);
            $students = array_slice($studentIds, $g * 10, 10);
            DB::table('group_student')->upsert(array_map(fn ($sid) => ['group_id' => $gid, 'student_id' => $sid, 'joined_at' => $now, 'left_at' => null], $students), ['group_id', 'student_id'], ['left_at']);
            if (!DB::table('schedule_slots')->where('group_id', $gid)->exists()) {
                DB::table('schedule_slots')->insert(array_map(fn ($wd) => ['group_id' => $gid, 'weekday' => $wd, 'start_time' => self::SLOTS[$slot][0], 'end_time' => self::SLOTS[$slot][1],
                    'room_id' => $room, 'valid_from' => $today->copy()->subDays(42)->format('Y-m-d')], $pattern === 'A' ? [1, 3, 5] : [2, 4, 6]));
            }
            $out[] = ['id' => (int) $gid, 'name' => $name, 'idx' => $g, 'pattern' => $pattern, 'subject' => $s, 'subject_id' => $subjectIds[$s], 'teacher' => $teacherIds[$t],
                'room' => $room, 'slot' => $slot, 'students' => $students, 'subject_name' => $subjectNames[$subjectIds[$s]]];
        }
        return $out;
    }

    private function lessonsAndAttendance(int $centerId, array $groups, Carbon $today, string $tz, string $now): void
    {
        $this->info('Darslar va davomat yaratilmoqda…');
        foreach ($groups as $g) {
            $slots = DB::table('schedule_slots')->where('group_id', $g['id'])->get();
            $rows = [];
            for ($d = -42; $d <= 28; $d++) {
                $day = $today->copy()->addDays($d);
                foreach ($slots as $s) {
                    if ((int) $s->weekday !== $day->dayOfWeekIso) {
                        continue;
                    }
                    [$sh, $sm] = array_map('intval', explode(':', $s->start_time));
                    [$eh, $em] = array_map('intval', explode(':', $s->end_time));
                    $rows[] = ['center_id' => $centerId, 'group_id' => $g['id'], 'slot_id' => $s->id, 'teacher_id' => $g['teacher'], 'room_id' => $s->room_id ?? $g['room'],
                        'planned_start_at' => $day->copy()->setTime($sh, $sm)->utc()->format('Y-m-d H:i:s'), 'planned_end_at' => $day->copy()->setTime($eh, $em)->utc()->format('Y-m-d H:i:s'),
                        'status' => $d < 0 ? 'ENDED' : 'SCHEDULED', 'created_at' => $now];
                }
            }
            DB::table('lessons')->insertOrIgnore($rows);

            $att = [];
            $ended = DB::table('lessons')->where('group_id', $g['id'])->where('status', 'ENDED')->get(['id', 'planned_start_at']);
            foreach ($ended as $l) {
                foreach ($g['students'] as $sid) {
                    $h = crc32($l->id.'-'.$sid) % 100;
                    $st = $h < 86 ? 'PRESENT' : ($h < 94 ? 'LATE' : 'ABSENT');
                    $att[] = ['lesson_id' => $l->id, 'student_id' => $sid, 'status' => $st, 'source' => $st === 'ABSENT' ? 'SYSTEM' : 'QR', 'marked_by' => $g['teacher'], 'marked_at' => $l->planned_start_at];
                }
            }
            foreach (array_chunk($att, 500) as $chunk) {
                DB::table('attendance')->insertOrIgnore($chunk);
            }
        }
    }

    /** Mavzular, baholar, uyga vazifalar. */
    private function journal(int $centerId, array $groups, Carbon $today, string $now): void
    {
        $this->info('Mavzular, baholar va vazifalar…');
        foreach ($groups as $g) {
            if (!DB::table('syllabus_topics')->where('group_id', $g['id'])->exists()) {
                $topics = ['Kirish va asosiy tushunchalar', 'Asosiy nazariya', 'Amaliy mashqlar', 'Murakkab masalalar', 'Takrorlash', 'Oraliq nazorat tayyorgarligi'];
                DB::table('syllabus_topics')->insert(array_map(fn ($i, $t) => ['group_id' => $g['id'], 'order_no' => $i + 1, 'title' => $t, 'description' => null,
                    'status' => $i < 3 ? 'DONE' : 'PLANNED', 'done_at' => $i < 3 ? $now : null], array_keys($topics), $topics));
            }
            if (!DB::table('grades')->where('group_id', $g['id'])->where('kind', '!=', 'EXAM')->exists()) {
                $rows = [];
                foreach ($g['students'] as $p => $sid) {
                    $rows[] = ['center_id' => $centerId, 'student_id' => $sid, 'group_id' => $g['id'], 'kind' => 'ACTIVITY', 'score' => 6 + (crc32("a$sid") % 5), 'max_score' => 10,
                        'comment' => 'Darsdagi faollik', 'graded_by' => $g['teacher'], 'graded_at' => Carbon::now('UTC')->subDays(5)->format('Y-m-d H:i:s')];
                    $rows[] = ['center_id' => $centerId, 'student_id' => $sid, 'group_id' => $g['id'], 'kind' => 'HOMEWORK', 'score' => 5.5 + (crc32("h$sid") % 5), 'max_score' => 10,
                        'comment' => 'Uyga vazifa natijasi', 'graded_by' => $g['teacher'], 'graded_at' => Carbon::now('UTC')->subDays(2)->format('Y-m-d H:i:s')];
                }
                DB::table('grades')->insert($rows);
            }
            if (!DB::table('homeworks')->where('group_id', $g['id'])->exists()) {
                $hid = DB::table('homeworks')->insertGetId(['center_id' => $centerId, 'group_id' => $g['id'], 'teacher_id' => $g['teacher'], 'title' => $g['subject_name'].': amaliy topshiriq',
                    'description' => "Darslikdagi mavzuga oid 10 ta mashqni bajaring.", 'kind' => 'TEXT', 'due_at' => Carbon::now('UTC')->addDays(3)->format('Y-m-d H:i:s'),
                    'max_score' => 10, 'assign_mode' => 'GROUP', 'file_ids' => '[]', 'published_at' => $now]);
                DB::table('homework_submissions')->insertOrIgnore(array_map(fn ($p, $sid) => ['homework_id' => $hid, 'student_id' => $sid, 'text' => 'Mashqlar bajarildi.', 'file_ids' => '[]',
                    'status' => $p < 3 ? 'GRADED' : 'SUBMITTED', 'submitted_at' => Carbon::now('UTC')->subHours(4 + $p)->format('Y-m-d H:i:s')], array_keys(array_slice($g['students'], 0, 6)), array_slice($g['students'], 0, 6)));
            }
        }
    }

    /**
     * Imtihonlar: har bir guruh 2 haftada bir yakshanba kuni, 120 daqiqa. A guruhlar (Du-Cho-Ju) va B guruhlar (Se-Pa-Sha)
     * navbatma-navbat — har yakshanba yarim guruh topshiradi. O'tgan imtihonlarga o'quvchi natijalari ham yoziladi.
     */
    private function exams(int $centerId, array $groups, Carbon $today, string $tz, string $now): void
    {
        $this->info('Imtihonlar va savollar yuklanmoqda…');
        $bank = require base_path('database/seed-data/exam_bank.php');
        $sunday = $today->copy()->next(Carbon::SUNDAY);
        if ($today->dayOfWeekIso === 7) {
            $sunday = $today->copy();
        }
        $nowUtc = DbUtil::now();
        foreach ($groups as $g) {
            $offsets = $g['pattern'] === 'A' ? [-42, -28, -14, 0, 14, 28] : [-35, -21, -7, 7, 21, 35];
            foreach ($offsets as $k => $off) {
                $start = $sunday->copy()->addDays($off)->setTime($g['idx'] % 2 === 0 ? 10 : 14, 0)->utc();
                $sched = $start->format('Y-m-d H:i:s');
                $exam = DB::table('exams')->where('group_id', $g['id'])->where('scheduled_at', $sched)->first();
                if (!$exam) {
                    $eid = DB::table('exams')->insertGetId(['center_id' => $centerId, 'group_id' => $g['id'], 'subject_id' => $g['subject_id'],
                        'title' => $g['name'].' — '.($k + 1).'-nazorat', 'topics' => "{$g['subject_name']}: 1–".($k + 3).'-mavzular (test)', 'scheduled_at' => $sched, 'duration_min' => 120, 'max_score' => 100]);
                    $exam = DB::table('exams')->where('id', $eid)->first();
                }
                if (!DB::table('exam_questions')->where('exam_id', $exam->id)->exists()) {
                    $qs = $bank[$g['subject']];
                    $rows = [];
                    for ($i = 0; $i < 10; $i++) {
                        $item = $qs[(($k * 4) + $i) % count($qs)];
                        [$text, $opts, $ok] = $item;
                        $rows[] = ['exam_id' => $exam->id, 'order_no' => $i + 1, 'topic' => $item[3] ?? null, 'text' => $text, 'options' => json_encode($opts, JSON_UNESCAPED_UNICODE), 'correct_index' => $ok, 'points' => 1];
                    }
                    DB::table('exam_questions')->insert($rows);
                }
                if ($start->copy()->addMinutes(120)->lt($nowUtc) && !DB::table('exam_attempts')->where('exam_id', $exam->id)->exists()) {
                    $this->pastResults($exam, $g, $start);
                }
            }
        }
    }

    private function pastResults(object $exam, array $g, Carbon $start): void
    {
        $questions = DB::table('exam_questions')->where('exam_id', $exam->id)->orderBy('order_no')->get(['id', 'options', 'correct_index']);
        foreach ($g['students'] as $sid) {
            if (crc32("skip{$exam->id}-$sid") % 100 < 5) {
                continue; // ~5% topshirmagan
            }
            $ability = 45 + (crc32("ab$sid") % 50); // 45..94 foiz
            $startedAt = $start->copy()->addMinutes(crc32("st{$exam->id}-$sid") % 10);
            $aid = DB::table('exam_attempts')->insertGetId(['exam_id' => $exam->id, 'student_id' => $sid, 'started_at' => $startedAt->format('Y-m-d H:i:s'),
                'deadline_at' => $start->copy()->addMinutes(120)->format('Y-m-d H:i:s'), 'status' => 'IN_PROGRESS']);
            $answers = [];
            $correct = 0;
            foreach ($questions as $q) {
                $n = count(json_decode($q->options, true));
                $isRight = (crc32("q{$exam->id}-{$q->id}-$sid") % 100) < $ability;
                $choice = $isRight ? (int) $q->correct_index : ((int) $q->correct_index + 1 + (crc32("w{$q->id}-$sid") % ($n - 1))) % $n;
                $correct += $isRight ? 1 : 0;
                $answers[] = ['attempt_id' => $aid, 'question_id' => $q->id, 'choice' => $choice, 'is_correct' => $isRight];
            }
            DB::table('exam_answers')->insert($answers);
            $score = round($correct / max(1, count($questions)) * (float) $exam->max_score, 2);
            DB::table('exam_attempts')->where('id', $aid)->update(['status' => 'SUBMITTED', 'score' => $score, 'correct_count' => $correct, 'total_count' => count($questions),
                'submitted_at' => $startedAt->copy()->addMinutes(55 + crc32("sb{$exam->id}-$sid") % 50)->format('Y-m-d H:i:s')]);
            DB::table('grades')->insert(['center_id' => $exam->center_id, 'student_id' => $sid, 'group_id' => $exam->group_id, 'kind' => 'EXAM', 'score' => $score, 'max_score' => $exam->max_score,
                'comment' => $exam->title, 'exam_id' => $exam->id, 'graded_by' => $g['teacher'], 'graded_at' => $start->copy()->addMinutes(125)->format('Y-m-d H:i:s')]);
        }
    }

    private function devicesAndContacts(array $studentIds, array $parentIds, string $now): void
    {
        $models = [['ANDROID', 'Samsung Galaxy A54', '14', 'ANDROID_DEVICE_OWNER'], ['ANDROID', 'Xiaomi Redmi Note 13', '14', 'ANDROID_ACCESSIBILITY'], ['IOS', 'iPhone 14', '17.4', 'IOS_SCREENTIME'],
            ['IOS', 'iPhone 13', '17.2', 'IOS_MDM_SINGLE_APP'], ['ANDROID', 'Honor X8b', '13', 'ANDROID_ACCESSIBILITY']];
        $rows = [];
        foreach (array_slice($studentIds, 0, 255) as $i => $sid) {
            [$plat, $mod, $os, $mode] = $models[$i % 5];
            $rows[] = ['user_id' => $sid, 'platform' => $plat, 'device_uid' => 'demo-dev-'.$sid, 'model' => $mod, 'os_version' => $os, 'app_version' => '1.0.0', 'enforcement_mode' => $mode,
                'is_managed' => in_array($mode, ['ANDROID_DEVICE_OWNER', 'IOS_MDM_SINGLE_APP'], true), 'last_seen_at' => Carbon::now('UTC')->subMinutes($i % 30)->format('Y-m-d H:i:s'), 'created_at' => $now];
        }
        foreach (array_chunk($rows, 100) as $c) {
            DB::table('devices')->insertOrIgnore($c);
        }
        foreach (array_slice($studentIds, 0, 30) as $i => $sid) {
            $phone = '+99891400'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
            $hash = hash_hmac('sha256', $phone, (string) config('app.key'));
            if (DB::table('whitelist_contacts')->where('student_id', $sid)->where('phone_hash', $hash)->exists()) {
                continue;
            }
            $ok = $i >= 10;
            DbUtil::insert('whitelist_contacts', ['student_id' => $sid, 'label' => $i % 2 === 0 ? "Onam (qo'shimcha)" : 'Bobom', 'phone_enc' => Crypt::encryptString($phone), 'phone_hash' => $hash,
                'is_emergency' => false, 'status' => $ok ? 'APPROVED' : 'PENDING_PARENT', 'requested_by' => $sid, 'approved_by' => $ok ? $parentIds[$i] : null, 'approved_at' => $ok ? $now : null]);
        }
    }
}
