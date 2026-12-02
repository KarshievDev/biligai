<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\BillingService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Markaz direktori/admini: obuna holati, tarif tanlash va (demo) to'lov. */
class BillingController extends Controller
{
    private function cid(Request $r): int { return (int) $r->user()->center_id; }

    private function own(Request $r, int $id): object
    {
        $p = DB::table('payments as pm')->join('plans as pl', 'pl.id', '=', 'pm.plan_id')
            ->where('pm.id', $id)->where('pm.center_id', $this->cid($r))->first(['pm.*', 'pl.name as plan_name']);
        abort_if(!$p, 404);
        return $p;
    }

    private function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['err' => $msg]);
        }
    }

    public function index(Request $r)
    {
        $c = DB::table('centers')->where('id', $this->cid($r))->first();
        $plan = $c->plan_id ? DB::table('plans')->where('id', $c->plan_id)->first() : null;
        return view('admin.billing', [
            'c' => $c, 'plan' => $plan, 'state' => BillingService::state($c), 'daysLeft' => BillingService::daysLeft($c),
            'students' => BillingService::studentCount((int) $c->id), 'plans' => BillingService::plans(),
            'payments' => BillingService::payments((int) $c->id), 'demo' => BillingService::demoEnabled(),
            'preselect' => (int) $r->query('plan'),
        ]);
    }

    public function checkout(Request $r)
    {
        $d = $r->validate(['plan_id' => 'required|integer', 'months' => 'required|integer|in:1,3,6,12', 'provider' => 'required|in:CLICK,PAYME']);
        if (!BillingService::demoEnabled()) {
            return back()->withErrors(['err' => "Onlayn to'lov hali ulanmagan. Superadmin bilan bog'laning"]);
        }
        $id = null;
        $res = $this->guard(function () use ($r, $d, &$id) {
            $id = BillingService::createPayment($this->cid($r), (int) $d['plan_id'], (int) $d['months'], $d['provider'], true);
        });
        return $id ? redirect("/admin/billing/pay/{$id}") : $res;
    }

    /** Click/Payme sahifasi imitatsiyasi (faqat demo rejimda). */
    public function pay(Request $r, int $id)
    {
        abort_if(!BillingService::demoEnabled(), 404);
        $p = $this->own($r, $id);
        if ($p->status !== 'PENDING') {
            return redirect('/admin/billing');
        }
        return view('admin.pay_demo', ['p' => $p, 'center' => DB::table('centers')->where('id', $p->center_id)->value('name')]);
    }

    public function confirm(Request $r, int $id): RedirectResponse
    {
        abort_if(!BillingService::demoEnabled(), 404);
        $this->own($r, $id);
        $res = $this->guard(fn () => BillingService::confirmPayment($id, (int) $r->user()->id));
        return $res instanceof RedirectResponse ? $res : redirect('/admin')->with('ok', "To'lov qabul qilindi (demo). Obuna faollashtirildi.");
    }

    public function cancel(Request $r, int $id): RedirectResponse
    {
        $p = $this->own($r, $id);
        if ($p->status === 'PENDING') {
            DB::table('payments')->where('id', $id)->update(['status' => 'CANCELLED']);
        }
        return redirect('/admin/billing')->with('ok', "To'lov bekor qilindi");
    }
}
