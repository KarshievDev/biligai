<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\DbUtil;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Bearer token (api_tokens jadvali, hash bilan saqlanadi). Mobil ilova va veb-panel JS ishlatadi. */
class ApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = $request->bearerToken();
        if (!$raw) {
            return $this->deny();
        }
        $row = DB::table('api_tokens')->where('token_hash', hash('sha256', $raw))->first();
        if (!$row || DbUtil::ts($row->expires_at)->isPast()) {
            return $this->deny();
        }
        $user = User::query()->whereNull('deleted_at')->where('status', 'ACTIVE')->find($row->user_id);
        if (!$user) {
            return $this->deny();
        }
        if ($user->role !== 'SUPERADMIN' && !\App\Services\AccountService::isIndependent($user) && !\App\Services\SuperService::centerUsable($user->center_id ? (int) $user->center_id : null)) {
            return response()->json(['error' => ['code' => 'CENTER_SUSPENDED', 'message' => "Markaz faoliyati to'xtatilgan yoki obuna muddati tugagan"]], 403);
        }
        // last_used_at ni kamida 5 daqiqada bir yangilaymiz
        if (!$row->last_used_at || DbUtil::ts($row->last_used_at)->diffInMinutes(DbUtil::now()) >= 5) {
            DB::table('api_tokens')->where('id', $row->id)->update(['last_used_at' => DbUtil::nowStr()]);
        }
        $request->setUserResolver(fn () => $user);
        return $next($request);
    }

    /** Ommaviy (mehmon ham kira oladigan) so'rovlarda tokenli bo'lsa foydalanuvchini aniqlaydi, aks holda null. */
    public static function optionalUser(Request $request): ?User
    {
        $raw = $request->bearerToken();
        if (!$raw) {
            return null;
        }
        $row = DB::table('api_tokens')->where('token_hash', hash('sha256', $raw))->first();
        if (!$row || DbUtil::ts($row->expires_at)->isPast()) {
            return null;
        }
        return User::query()->whereNull('deleted_at')->where('status', 'ACTIVE')->find($row->user_id);
    }

    private function deny(): Response
    {
        return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Token yaroqsiz yoki muddati o\'tgan']], 401);
    }
}
