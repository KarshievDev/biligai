<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\BillingService;
use App\Services\LearnerService;
use App\Services\SuperService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** SUPERADMIN paneli: o'quv markazlari (tenant) boshqaruvi. */
class SuperController extends Controller
{
    /** SuperService xatosini (JSON) veb formaga xabar qilib qaytaradi. */
    private function run(callable $fn, string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['err' => $msg])->withInput();
        }
        return back()->with('ok', $ok);
    }

    public function index(Request $r)
    {
        $search = trim((string) $r->query('q'));
        $centers = SuperService::centers($search);
        return view('super.centers', [
            'centers' => $centers, 'search' => $search,
            'totals' => [
                'centers' => count($centers),
                'active' => count(array_filter($centers, fn ($c) => $c->status === 'ACTIVE')),
                'students' => array_sum(array_map(fn ($c) => (int) $c->students, $centers)),
                'teachers' => array_sum(array_map(fn ($c) => (int) $c->teachers, $centers)),
            ],
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $r->validate([
            'name' => 'required|string|max:255', 'timezone' => 'required|timezone', 'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255', 'valid_until' => 'nullable|date', 'note' => 'nullable|string|max:1000',
            'owner_role' => 'required|in:DIRECTOR,ADMIN', 'owner_name' => 'required|string|max:255',
            'owner_phone' => 'required|string|max:32', 'owner_password' => 'required|string|min:8|max:200',
        ]);
        $id = null;
        $res = $this->run(function () use ($r, $d, &$id) {
            $id = SuperService::createCenter((int) $r->user()->id, $d);
        }, "Markaz qo'shildi");
        return $id ? redirect("/super/centers/{$id}")->with('ok', "Markaz qo'shildi") : $res;
    }

    public function show(int $id)
    {
        return view('super.center', [
            'c' => SuperService::center($id), 'staff' => SuperService::centerUsers($id), 'counts' => SuperService::counts($id),
            'usable' => SuperService::centerUsable($id),
            'plans' => BillingService::plans(false), 'payments' => BillingService::payments($id, 20),
            'plan' => ($p = SuperService::center($id)->plan_id) ? DB::table('plans')->where('id', $p)->first() : null,
        ]);
    }

    // ───── Mustaqil o'qituvchi arizalari ─────

    public function teachers(Request $r)
    {
        $tab = $r->query('tab') === 'done' ? 'done' : 'pending';
        $items = $tab === 'pending'
            ? LearnerService::applications('PENDING')
            : array_merge(LearnerService::applications('APPROVED'), LearnerService::applications('REJECTED'));
        return view('super.teachers', ['items' => $items, 'tab' => $tab, 'pendingCount' => LearnerService::pendingCount()]);
    }

    public function approveTeacher(Request $r, int $id): RedirectResponse
    {
        return $this->run(fn () => LearnerService::decide((int) $r->user()->id, $id, true), "O'qituvchi tasdiqlandi — hisobi faollashdi");
    }

    public function rejectTeacher(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['note' => 'nullable|string|max:500']);
        return $this->run(fn () => LearnerService::decide((int) $r->user()->id, $id, false, $d['note'] ?? null), 'Ariza rad etildi');
    }

    public function plans()
    {
        return view('super.plans', ['plans' => BillingService::plans(false)]);
    }

    public function updatePlan(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate([
            'name' => 'required|string|max:100', 'student_limit' => 'nullable|integer|min:1|max:100000',
            'price_month' => 'required|integer|min:0|max:1000000000', 'features' => 'nullable|string|max:1000',
        ]);
        abort_if(!DB::table('plans')->where('id', $id)->exists(), 404);
        $features = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['features'] ?? '')))));
        DB::table('plans')->where('id', $id)->update([
            'name' => $d['name'], 'student_limit' => $d['student_limit'] ?: null, 'price_month' => $d['price_month'],
            'features' => json_encode($features, JSON_UNESCAPED_UNICODE), 'is_active' => $r->boolean('is_active'),
        ]);
        return back()->with('ok', 'Tarif saqlandi');
    }

    /** Qo'lda to'lov (naqd/hisob-raqam): to'lov yozuvi MANUAL bilan yaratilib, darhol tasdiqlanadi. */
    public function manualPay(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['plan_id' => 'required|integer', 'months' => 'required|integer|in:1,3,6,12']);
        return $this->run(function () use ($r, $id, $d) {
            SuperService::center($id);
            $pid = BillingService::createPayment($id, (int) $d['plan_id'], (int) $d['months'], 'MANUAL', false);
            BillingService::confirmPayment($pid, (int) $r->user()->id);
        }, "Obuna uzaytirildi");
    }

    public function update(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate([
            'name' => 'required|string|max:255', 'timezone' => 'required|timezone', 'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255', 'valid_until' => 'nullable|date', 'note' => 'nullable|string|max:1000',
        ]);
        return $this->run(fn () => SuperService::updateCenter((int) $r->user()->id, $id, $d), 'Saqlandi');
    }

    public function toggle(Request $r, int $id): RedirectResponse
    {
        return $this->run(fn () => SuperService::toggleCenter((int) $r->user()->id, $id), 'Markaz holati o\'zgardi');
    }

    public function addStaff(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate([
            'role' => 'required|in:DIRECTOR,ADMIN', 'full_name' => 'required|string|max:255',
            'phone' => 'required|string|max:32', 'password' => 'required|string|min:8|max:200',
        ]);
        return $this->run(fn () => SuperService::addStaff((int) $r->user()->id, $id, $d), 'Xodim qo\'shildi');
    }

    public function resetPassword(Request $r, int $id, int $userId): RedirectResponse
    {
        $d = $r->validate(['password' => 'required|string|min:8|max:200']);
        return $this->run(fn () => SuperService::resetStaffPassword((int) $r->user()->id, $id, $userId, $d['password']), 'Parol yangilandi');
    }
}
