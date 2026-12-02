<?php

namespace App\Services;

use App\Support\DbUtil;
use App\Support\Err;
use Illuminate\Support\Facades\DB;

/**
 * Obuna va to'lovlar.
 * TODO(payments): haqiqiy Click/Payme merchant API ulanganda `confirmPayment()` ni ularning
 * callback (prepare/complete) handler'lariga bog'lang. Hozir faqat demo rejim (config focus.billing_demo).
 */
final class BillingService
{
    public const TRIAL_DAYS = 14;
    public const PROVIDERS = ['CLICK', 'PAYME'];

    public static function demoEnabled(): bool
    {
        return (bool) config('focus.billing_demo');
    }

    public static function plans(bool $onlyActive = true): array
    {
        $q = DB::table('plans')->orderBy('sort');
        if ($onlyActive) {
            $q->where('is_active', true);
        }
        return $q->get()->map(function ($p) {
            $p->features = $p->features ? (json_decode($p->features, true) ?: []) : [];
            return $p;
        })->all();
    }

    public static function plan(int $id): object
    {
        $p = DB::table('plans')->where('id', $id)->first();
        if (!$p) {
            Err::fail('NOT_FOUND', 'Tarif topilmadi', 404);
        }
        return $p;
    }

    public static function studentCount(int $centerId): int
    {
        return DB::table('users')->where('center_id', $centerId)->where('role', 'STUDENT')->whereNull('deleted_at')->count();
    }

    /** Markaz obuna holati: trial|active|expired|suspended|none */
    public static function state(object $center): string
    {
        if ($center->status !== 'ACTIVE') {
            return 'suspended';
        }
        if ($center->valid_until && $center->valid_until < DbUtil::now()->format('Y-m-d')) {
            return 'expired';
        }
        return $center->is_trial ? 'trial' : 'active';
    }

    public static function daysLeft(object $center): ?int
    {
        if (!$center->valid_until) {
            return null;
        }
        return (int) DbUtil::now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($center->valid_until, 'UTC')->startOfDay(), false);
    }

    /** Yangi markazga sinov muddati (eng yuqori ommabop tarif limiti bilan). */
    public static function startTrial(int $centerId): void
    {
        $plan = DB::table('plans')->where('code', 'standard')->first() ?? DB::table('plans')->orderBy('sort')->first();
        DB::table('centers')->where('id', $centerId)->update([
            'plan_id' => $plan?->id, 'is_trial' => true,
            'valid_until' => DbUtil::now()->addDays(self::TRIAL_DAYS)->format('Y-m-d'),
            'updated_at' => DbUtil::nowStr(),
        ]);
    }

    /** O'quvchi qo'shishdan oldin tarif limitini tekshiradi. */
    public static function assertCanAddStudent(int $centerId): void
    {
        $limit = DB::table('centers as c')->leftJoin('plans as p', 'p.id', '=', 'c.plan_id')->where('c.id', $centerId)->value('p.student_limit');
        if ($limit !== null && self::studentCount($centerId) >= (int) $limit) {
            Err::fail('PLAN_LIMIT', "Tarif limiti ({$limit} o'quvchi) to'ldi. Obuna bo'limidan yuqoriroq tarifni tanlang.", 422);
        }
    }

    public static function createPayment(int $centerId, int $planId, int $months, string $provider, bool $demo = false): int
    {
        $plan = self::plan($planId);
        if (!$plan->is_active || !in_array($months, [1, 3, 6, 12], true) || !in_array($provider, [...self::PROVIDERS, 'MANUAL'], true)) {
            Err::fail('BAD_INPUT', "Tarif, muddat yoki to'lov turi noto'g'ri");
        }
        // 3/6/12 oylik to'lovga chegirma: 5% / 10% / 15%
        $discount = [1 => 0, 3 => 5, 6 => 10, 12 => 15][$months];
        $amount = (int) round($plan->price_month * $months * (100 - $discount) / 100);
        return DbUtil::insert('payments', [
            'center_id' => $centerId, 'plan_id' => $planId, 'provider' => $provider, 'is_demo' => $demo,
            'months' => $months, 'amount' => $amount, 'status' => 'PENDING',
            'external_id' => ($demo ? 'DEMO-' : '').strtoupper(bin2hex(random_bytes(6))),
            'meta' => DbUtil::json(['discount' => $discount]),
        ]);
    }

    /** To'lovni tasdiqlaydi va obunani uzaytiradi. Idempotent: faqat PENDING holatdan. */
    public static function confirmPayment(int $paymentId, ?int $actorId = null): object
    {
        return DB::transaction(function () use ($paymentId, $actorId) {
            $p = DB::table('payments')->where('id', $paymentId)->lockForUpdate()->first();
            if (!$p) {
                Err::fail('NOT_FOUND', "To'lov topilmadi", 404);
            }
            if ($p->status === 'PAID') {
                return $p;
            }
            if ($p->status !== 'PENDING') {
                Err::fail('BAD_STATE', "To'lov bekor qilingan");
            }
            $c = DB::table('centers')->where('id', $p->center_id)->lockForUpdate()->first();
            $today = DbUtil::now()->startOfDay();
            // Sinov tugamagan bo'lsa ham to'lov muddati bugundan; faol obunada mavjud muddatga qo'shiladi
            $base = (!$c->is_trial && $c->valid_until && $c->valid_until >= $today->format('Y-m-d'))
                ? \Carbon\Carbon::parse($c->valid_until, 'UTC')->startOfDay() : $today;
            DB::table('centers')->where('id', $c->id)->update([
                'plan_id' => $p->plan_id, 'is_trial' => false, 'status' => 'ACTIVE',
                'valid_until' => $base->addMonthsNoOverflow((int) $p->months)->format('Y-m-d'),
                'updated_at' => DbUtil::nowStr(),
            ]);
            DB::table('payments')->where('id', $p->id)->update(['status' => 'PAID', 'paid_at' => DbUtil::nowStr()]);
            DbUtil::audit((int) $c->id, $actorId, 'PAYMENT_PAID', 'Payment', $p->id, ['provider' => $p->provider, 'amount' => $p->amount, 'demo' => (bool) $p->is_demo]);
            return DB::table('payments')->where('id', $p->id)->first();
        });
    }

    public static function payments(int $centerId, int $limit = 50): array
    {
        return DB::table('payments as pm')->join('plans as pl', 'pl.id', '=', 'pm.plan_id')
            ->where('pm.center_id', $centerId)->orderByDesc('pm.id')->limit($limit)
            ->get(['pm.*', 'pl.name as plan_name'])->all();
    }
}
