<?php

namespace App\Http\Middleware;

use App\Services\SuperService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ishlatilishi: ->middleware('role:ADMIN,TEACHER')
 * DIRECTOR markaz ichida ADMIN huquqlariga ega (ADMIN ruxsat etilgan joyga kiradi).
 * SUPERADMIN faqat 'role:SUPERADMIN' yo'llariga kiradi.
 * To'xtatilgan markazda hech kim ishlay olmaydi. Obuna tugagan markazda DIRECTOR/ADMIN faqat
 * 'ALLOW_EXPIRED' belgisi bor sahifalarga (obuna/to'lov) kiradi, qolganda /admin/billing ga yo'naltiriladi.
 */
class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $u = $request->user();
        $allowExpired = in_array('ALLOW_EXPIRED', $roles, true);
        if (in_array('ADMIN', $roles, true) && !in_array('DIRECTOR', $roles, true)) {
            $roles[] = 'DIRECTOR';
        }
        // Bloklangan/o'chirilgan foydalanuvchining ochiq veb-sessiyasi ham darhol to'xtaydi
        $deny = !$u || ($u->status ?? 'ACTIVE') !== 'ACTIVE' || !empty($u->deleted_at) || !in_array($u->role, $roles, true);
        $why = 'forbidden';
        if (!$deny && $u->role !== 'SUPERADMIN' && !\App\Services\AccountService::isIndependent($u)) {
            $state = SuperService::centerState($u->center_id ? (int) $u->center_id : null);
            if ($state === 'expired' && in_array($u->role, ['ADMIN', 'DIRECTOR'], true)) {
                if (!$allowExpired) {
                    if ($request->is('api/*') || $request->expectsJson()) {
                        $deny = true;
                        $why = 'expired';
                    } else {
                        return redirect('/admin/billing')->with('expired', true);
                    }
                }
            } elseif ($state !== 'ok') {
                $deny = true;
                $why = $state; // expired (boshqa rollar) | suspended | none
            }
        }
        if ($deny) {
            $msg = match ($why) {
                'suspended' => "Markaz faoliyati to'xtatilgan. Administratorga murojaat qiling",
                'expired' => "Markaz obunasi tugagan. Direktor obunani yangilashi kerak",
                'none' => "Markaz topilmadi",
                default => "Ruxsat yo'q",
            };
            if ($request->is('api/*') || $request->expectsJson()) {
                $code = in_array($why, ['suspended', 'expired'], true) ? 'CENTER_SUSPENDED' : 'FORBIDDEN';
                return response()->json(['error' => ['code' => $code, 'message' => $msg]], 403);
            }
            abort(403, $msg);
        }
        return $next($request);
    }
}
