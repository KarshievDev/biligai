<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\DbUtil;
use App\Support\Fmt;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    private function cid(Request $r): int { return (int) $r->user()->center_id; }

    public function dashboard(Request $r)
    {
        $c = $this->cid($r);
        $counts = DB::table('users')->where('center_id', $c)->whereNull('deleted_at')->selectRaw('role, COUNT(*) n')->groupBy('role')->pluck('n', 'role');
        $groups = DB::table('groups')->where('center_id', $c)->whereNull('deleted_at')->count();
        return view('admin.dashboard', compact('counts', 'groups'));
    }

    // ---- foydalanuvchilar ----

    public function users(Request $r)
    {
        $c = $this->cid($r);
        $q = DB::table('users')->where('center_id', $c)->whereNull('deleted_at')->orderBy('full_name')->limit(300);
        if ($role = $r->query('role')) $q->where('role', $role);
        if ($s = trim((string) $r->query('q'))) $q->where(fn ($w) => $w->where('full_name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
        $users = $q->get();
        $passwords = [];
        foreach ($users as $u) {
            if (!in_array($u->role, ['ADMIN', 'DIRECTOR'], true) && !empty($u->password_enc)) {
                try {
                    $passwords[$u->id] = Crypt::decryptString($u->password_enc);
                } catch (\Throwable) {
                    $passwords[$u->id] = null;
                }
            }
        }
        return view('admin.users', [
            'users' => $users, 'passwords' => $passwords, 'role' => $role ?? '', 'search' => $s ?? '',
            'parents' => DB::table('users')->where('center_id', $c)->where('role', 'PARENT')->whereNull('deleted_at')->orderBy('full_name')->get(['id', 'full_name', 'phone']),
            'links' => DB::table('parent_student as p')->join('users as u', 'u.id', '=', 'p.parent_id')->whereIn('p.student_id', DB::table('users')->where('center_id', $c)->where('role', 'STUDENT')->select('id'))
                ->get(['p.student_id', 'u.full_name'])->groupBy('student_id'),
        ]);
    }

    public function storeUser(Request $r): RedirectResponse
    {
        $d = $r->validate([
            // DIRECTOR faqat superadmin tomonidan yaratiladi; ADMIN ni faqat direktor/admin qo'sha oladi
            'role' => 'required|in:ADMIN,TEACHER,STUDENT,PARENT', 'full_name' => 'required|string|max:255',
            'phone' => 'required|string|max:32', 'password' => 'required|string|min:8|max:200', 'student_code' => 'nullable|string|max:32',
        ]);
        $phone = DbUtil::normalizePhone($d['phone']);
        if (!preg_match('/^\+\d{9,15}$/', $phone)) return back()->withErrors(['phone' => 'Telefon raqami noto\'g\'ri'])->withInput();
        if (\App\Services\AccountService::phoneTaken($phone, $this->cid($r))) return back()->withErrors(['phone' => 'Bu telefon shu markazda allaqachon bor'])->withInput();
        if ($d['role'] === 'STUDENT') {
            try {
                \App\Services\BillingService::assertCanAddStudent($this->cid($r));
            } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
                return back()->withErrors(['err' => json_decode($e->getResponse()->getContent(), true)['error']['message']])->withInput();
            }
        }
        DbUtil::insert('users', [
            'center_id' => $this->cid($r), 'role' => $d['role'], 'full_name' => $d['full_name'], 'phone' => $phone,
            'password' => Hash::make($d['password']),
            'password_enc' => $d['role'] !== 'ADMIN' ? Crypt::encryptString($d['password']) : null,
            'student_code' => $d['role'] === 'STUDENT' ? ($d['student_code'] ?: null) : null,
            'updated_at' => DbUtil::nowStr(),
        ]);
        return back()->with('ok', 'Foydalanuvchi qo\'shildi');
    }

    public function resetPassword(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['password' => 'required|string|min:8|max:200']);
        $c = $this->cid($r);
        $u = DB::table('users')->where('id', $id)->where('center_id', $c)->whereNull('deleted_at')->first();
        abort_if(!$u || in_array($u->role, ['ADMIN', 'DIRECTOR'], true), 404);
        DB::table('users')->where('id', $id)->update([
            'password' => Hash::make($d['password']),
            'password_enc' => Crypt::encryptString($d['password']),
            'updated_at' => DbUtil::nowStr(),
        ]);
        DbUtil::audit($c, (int) $r->user()->id, 'PASSWORD_RESET', 'User', $id);
        return back()->with('ok', "{$u->full_name} paroli yangilandi");
    }

    public function toggleUser(Request $r, int $id): RedirectResponse
    {
        $u = DB::table('users')->where('id', $id)->where('center_id', $this->cid($r))->first();
        abort_if(!$u || (int) $u->id === (int) $r->user()->id, 404);
        abort_if($u->role === 'DIRECTOR' && $r->user()->role !== 'DIRECTOR', 403, "Direktorni faqat superadmin/direktor boshqaradi");
        DB::table('users')->where('id', $id)->update(['status' => $u->status === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE', 'updated_at' => DbUtil::nowStr()]);
        if ($u->status === 'ACTIVE') DB::table('api_tokens')->where('user_id', $id)->delete();
        return back();
    }

    public function linkParent(Request $r, int $studentId): RedirectResponse
    {
        $d = $r->validate(['parent_id' => 'required|integer', 'relation' => 'required|in:FATHER,MOTHER,GUARDIAN,OTHER']);
        $c = $this->cid($r);
        $ok = DB::table('users')->where('id', $studentId)->where('center_id', $c)->where('role', 'STUDENT')->exists()
            && DB::table('users')->where('id', $d['parent_id'])->where('center_id', $c)->where('role', 'PARENT')->exists();
        abort_if(!$ok, 404);
        DB::table('parent_student')->upsert([['parent_id' => $d['parent_id'], 'student_id' => $studentId, 'relation' => $d['relation'], 'is_primary' => false, 'can_approve_contacts' => true]],
            ['parent_id', 'student_id'], ['relation']);
        return back()->with('ok', 'Ota-ona bog\'landi');
    }

    public function studentProfile(Request $r, int $id)
    {
        $s = \App\Services\Access::staffStudent($r->user(), $id);
        return view('student.staff_profile', [
            'student' => $s, 'backUrl' => '/admin/users?role=STUDENT',
            'groups' => \App\Services\StudentService::groups($s),
            'parents' => \App\Services\StudentService::parents($s),
            'analytics' => \App\Services\StudentService::analytics($s),
        ]);
    }

    public function studentExam(Request $r, int $id, int $examId)
    {
        $s = \App\Services\Access::staffStudent($r->user(), $id);
        return view('student.result', \App\Services\ExamService::submittedResultForStudent((int) $s->id, (int) $s->center_id, $examId) + [
            'backUrl' => "/admin/students/{$id}", 'backLabel' => $s->full_name, 'profileUrl' => null,
        ]);
    }

    // ---- katalog ----

    public function catalog(Request $r)
    {
        $c = $this->cid($r);
        return view('admin.catalog', [
            'subjects' => DB::table('subjects')->where('center_id', $c)->orderBy('name')->get(),
            'rooms' => DB::table('rooms')->where('center_id', $c)->orderBy('name')->get(),
        ]);
    }

    public function storeSubject(Request $r): RedirectResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255']);
        DbUtil::insert('subjects', ['center_id' => $this->cid($r), 'name' => $d['name']]);
        return back();
    }

    public function storeRoom(Request $r): RedirectResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255']);
        DbUtil::insert('rooms', ['center_id' => $this->cid($r), 'name' => $d['name']]);
        return back();
    }

    // ---- guruhlar ----

    public function groups(Request $r)
    {
        $c = $this->cid($r);
        return view('admin.groups', [
            'groups' => DB::table('groups as g')->join('subjects as s', 's.id', '=', 'g.subject_id')->join('users as t', 't.id', '=', 'g.teacher_id')
                ->where('g.center_id', $c)->whereNull('g.deleted_at')
                ->selectRaw('g.id, g.name, s.name subject, t.full_name teacher, (SELECT COUNT(*) FROM group_student gs WHERE gs.group_id = g.id AND gs.left_at IS NULL) students')->get(),
            'subjects' => DB::table('subjects')->where('center_id', $c)->orderBy('name')->get(),
            'teachers' => DB::table('users')->where('center_id', $c)->where('role', 'TEACHER')->whereNull('deleted_at')->orderBy('full_name')->get(['id', 'full_name']),
            'rooms' => DB::table('rooms')->where('center_id', $c)->orderBy('name')->get(),
        ]);
    }

    /** Servis xatosini (JSON) formaga xabar qilib qaytaradi; muvaffaqiyatda $fn natijasi. */
    private function guard(callable $fn, Request $r, ?string $okMsg = null): RedirectResponse
    {
        try {
            $res = $fn();
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['err' => $msg])->withInput();
        }
        return $res instanceof RedirectResponse ? $res : back()->with('ok', $okMsg ?? 'Saqlandi');
    }

    /** Guruh + (ixtiyoriy) hafta kunlari jadvali + darslarni birdaniga yaratadi. */
    public function storeGroup(Request $r): RedirectResponse
    {
        $d = $r->validate([
            'name' => 'required|string|max:255', 'subject_id' => 'required|integer', 'teacher_id' => 'required|integer', 'room_id' => 'nullable|integer',
            'days' => 'nullable|array', 'days.*' => 'integer|between:1,7',
            'start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'end_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'valid_from' => 'nullable|date', 'weeks' => 'nullable|integer|between:1,16',
        ]);
        $c = $this->cid($r);
        $ok = DB::table('subjects')->where('id', $d['subject_id'])->where('center_id', $c)->exists()
            && DB::table('users')->where('id', $d['teacher_id'])->where('center_id', $c)->where('role', 'TEACHER')->where('status', 'ACTIVE')->whereNull('deleted_at')->exists()
            && (empty($d['room_id']) || DB::table('rooms')->where('id', $d['room_id'])->where('center_id', $c)->exists());
        if (!$ok) return back()->withErrors(['name' => 'Fan, o\'qituvchi yoki xona noto\'g\'ri'])->withInput();
        $days = $d['days'] ?? [];
        if ($days && (empty($d['start_time']) || empty($d['end_time']))) {
            return back()->withErrors(['start_time' => 'Dars boshlanish va tugash vaqtini kiriting'])->withInput();
        }

        $gid = null;
        $res = $this->guard(function () use ($d, $c, $days, &$gid) {
            DB::transaction(function () use ($d, $c, $days, &$gid) {
                $gid = DbUtil::insert('groups', ['center_id' => $c, 'name' => $d['name'], 'subject_id' => $d['subject_id'], 'teacher_id' => $d['teacher_id'], 'room_id' => $d['room_id'] ?: null]);
                if ($days) {
                    $from = $d['valid_from'] ?? now()->format('Y-m-d');
                    $g = DB::table('groups')->where('id', $gid)->first();
                    \App\Services\ScheduleService::addSlots($c, $g, $days, $d['start_time'], $d['end_time'], $from);
                    $to = \Carbon\Carbon::parse($from)->addWeeks((int) ($d['weeks'] ?? 4))->format('Y-m-d');
                    \App\Services\AdminService::generateLessons($c, $gid, $from, $to);
                }
            });
        }, $r);
        if ($gid === null) return $res;
        return redirect("/admin/groups/{$gid}")->with('ok', $days ? 'Guruh, jadval va darslar yaratildi' : 'Guruh yaratildi. Endi hafta kunlarini qo\'shing');
    }

    public function updateGroup(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'teacher_id' => 'required|integer', 'room_id' => 'nullable|integer']);
        return $this->guard(fn () => \App\Services\ScheduleService::updateGroup($this->cid($r), $id, $d['name'], (int) $d['teacher_id'], $d['room_id'] ? (int) $d['room_id'] : null), $r, 'Guruh yangilandi (kelajakdagi darslar ham yangi o\'qituvchiga o\'tdi)');
    }

    public function deleteSlot(Request $r, int $id, int $slot): RedirectResponse
    {
        return $this->guard(fn () => \App\Services\ScheduleService::deleteSlot($this->cid($r), $id, $slot), $r, 'Slot olib tashlandi');
    }

    public function cancelLesson(Request $r, int $id, int $lesson): RedirectResponse
    {
        $this->findGroup($r, $id);
        abort_if(!DB::table('lessons')->where('id', $lesson)->where('group_id', $id)->exists(), 404);
        return $this->guard(fn () => \App\Services\ScheduleService::cancelLesson($this->cid($r), $lesson), $r, 'Dars bekor qilindi');
    }

    private function findGroup(Request $r, int $id): object
    {
        $g = DB::table('groups')->where('id', $id)->where('center_id', $this->cid($r))->whereNull('deleted_at')->first();
        abort_if(!$g, 404);
        return $g;
    }

    public function group(Request $r, int $id)
    {
        $g = $this->findGroup($r, $id);
        $c = $this->cid($r);
        return view('admin.group', [
            'group' => $g,
            'allStudents' => DB::table('users')->where('center_id', $c)->where('role', 'STUDENT')->whereNull('deleted_at')->orderBy('full_name')->get(['id', 'full_name', 'phone']),
            'members' => DB::table('group_student')->where('group_id', $id)->whereNull('left_at')->pluck('student_id')->map(fn ($v) => (int) $v)->all(),
            'slots' => DB::table('schedule_slots as s')->leftJoin('rooms as rm', 'rm.id', '=', 's.room_id')->where('s.group_id', $id)
                ->where(fn ($q) => $q->whereNull('s.valid_to')->orWhere('s.valid_to', '>=', now()->format('Y-m-d')))
                ->orderBy('s.weekday')->orderBy('s.start_time')->get(['s.*', 'rm.name as room_name']),
            'lessons' => DB::table('lessons')->where('group_id', $id)->orderByDesc('planned_start_at')->limit(60)->get(),
            'teachers' => DB::table('users')->where('center_id', $c)->where('role', 'TEACHER')->where('status', 'ACTIVE')->whereNull('deleted_at')->orderBy('full_name')->get(['id', 'full_name']),
            'rooms' => DB::table('rooms')->where('center_id', $c)->orderBy('name')->get(),
        ]);
    }

    public function syncStudents(Request $r, int $id): RedirectResponse
    {
        $this->findGroup($r, $id);
        $ids = array_map('intval', (array) $r->input('students', []));
        $valid = DB::table('users')->where('center_id', $this->cid($r))->where('role', 'STUDENT')->whereIn('id', $ids ?: [0])->pluck('id')->map(fn ($v) => (int) $v)->all();
        DB::transaction(function () use ($id, $valid) {
            DB::table('group_student')->where('group_id', $id)->whereNull('left_at')->whereNotIn('student_id', $valid ?: [0])->update(['left_at' => DbUtil::nowStr()]);
            foreach ($valid as $sid) {
                DB::table('group_student')->upsert([['group_id' => $id, 'student_id' => $sid, 'joined_at' => DbUtil::nowStr(), 'left_at' => null]], ['group_id', 'student_id'], ['left_at']);
            }
        });
        return back()->with('ok', 'O\'quvchilar saqlandi ('.count($valid).')');
    }

    public function addSlot(Request $r, int $id): RedirectResponse
    {
        $g = $this->findGroup($r, $id);
        $d = $r->validate(['days' => 'required|array|min:1', 'days.*' => 'integer|between:1,7', 'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'valid_from' => 'required|date', 'room_id' => 'nullable|integer'],
            ['days.required' => 'Kamida bitta hafta kunini tanlang']);
        return $this->guard(fn () => \App\Services\ScheduleService::addSlots($this->cid($r), $g, $d['days'], $d['start_time'], $d['end_time'], $d['valid_from'], $d['room_id'] ? (int) $d['room_id'] : null), $r, 'Jadval qo\'shildi. Endi darslarni generatsiya qiling');
    }

    /** Slotlardan markaz vaqt zonasida darslar yaratadi (idempotent). */
    public function generate(Request $r, int $id): RedirectResponse
    {
        $g = $this->findGroup($r, $id);
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $tz = Settings::timezone($this->cid($r));
        $from = Carbon::parse($d['from'], $tz)->startOfDay();
        $to = Carbon::parse($d['to'], $tz)->endOfDay();
        if ($from->diffInDays($to) > 120) return back()->withErrors(['to' => 'Oraliq 120 kundan oshmasin']);
        $slots = DB::table('schedule_slots')->where('group_id', $id)->get();
        $rows = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            foreach ($slots as $s) {
                if ((int) $s->weekday !== $day->dayOfWeekIso) continue;
                $ds = $day->format('Y-m-d');
                if ($ds < $s->valid_from || ($s->valid_to && $ds > $s->valid_to)) continue;
                [$sh, $sm] = array_map('intval', explode(':', $s->start_time));
                [$eh, $em] = array_map('intval', explode(':', $s->end_time));
                $rows[] = [
                    'center_id' => $g->center_id, 'group_id' => $id, 'slot_id' => $s->id, 'teacher_id' => $g->teacher_id, 'room_id' => $s->room_id ?? $g->room_id,
                    'planned_start_at' => $day->copy()->setTime($sh, $sm)->utc()->format('Y-m-d H:i:s'),
                    'planned_end_at' => $day->copy()->setTime($eh, $em)->utc()->format('Y-m-d H:i:s'),
                    'created_at' => DbUtil::nowStr(),
                ];
            }
        }
        $n = $rows ? DB::table('lessons')->insertOrIgnore($rows) : 0;
        return back()->with('ok', "{$n} ta dars yaratildi");
    }

    // ---- dars jadvali (xonalar bo'yicha) ----

    public function schedule(Request $r)
    {
        $tz = Settings::timezone($this->cid($r));
        return view('admin.schedule', ['rooms' => \App\Services\ScheduleService::roomsOverview($this->cid($r), $tz)]);
    }

    public function room(Request $r, int $id)
    {
        $c = $this->cid($r);
        $room = DB::table('rooms')->where('id', $id)->where('center_id', $c)->first();
        abort_if(!$room, 404);
        $tz = Settings::timezone($c);
        $date = $r->query('date');
        $date = ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false) ? $date : Carbon::now($tz)->format('Y-m-d');
        return view('admin.room', [
            'room' => $room, 'week' => \App\Services\ScheduleService::roomWeek($c, $id),
            'date' => $date, 'day' => \App\Services\ScheduleService::roomDay($c, $id, $date, $tz),
            'todayIso' => Carbon::now($tz)->dayOfWeekIso,
        ]);
    }

    // ---- imtihonlar, qurilmalar ----

    public function exams(Request $r)
    {
        $c = $this->cid($r);
        return view('admin.exams', [
            'exams' => DB::table('exams as e')->join('groups as g', 'g.id', '=', 'e.group_id')->where('e.center_id', $c)->orderBy('e.scheduled_at')->get(['e.*', 'g.name as group_name']),
            'groups' => DB::table('groups')->where('center_id', $c)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeExam(Request $r): RedirectResponse
    {
        $d = $r->validate(['group_id' => 'required|integer', 'title' => 'required|string|max:255', 'topics' => 'nullable|string|max:2000',
            'scheduled_at' => 'required|date', 'duration_min' => 'required|integer|min:10|max:600']);
        $g = $this->findGroup($r, (int) $d['group_id']);
        DbUtil::insert('exams', ['center_id' => $g->center_id, 'group_id' => $g->id, 'subject_id' => $g->subject_id, 'title' => $d['title'],
            'topics' => $d['topics'] ?? null, 'scheduled_at' => Fmt::localToUtc($d['scheduled_at']), 'duration_min' => $d['duration_min']]);
        return back()->with('ok', 'Imtihon qo\'shildi');
    }

    public function devices(Request $r)
    {
        return view('admin.devices', ['devices' => DB::table('devices as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('u.center_id', $this->cid($r))->whereNull('d.revoked_at')->orderByDesc('d.last_seen_at')->limit(300)->get(['d.*', 'u.full_name'])]);
    }
}
