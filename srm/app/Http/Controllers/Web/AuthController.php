<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\AuthController as ApiAuth;
use App\Http\Controllers\Controller;
use App\Services\AccountService;
use App\Services\SuperService;
use App\Support\DbUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public static function home(string $role): string
    {
        return match ($role) {
            'SUPERADMIN' => '/super', 'ADMIN', 'DIRECTOR' => '/admin', 'TEACHER' => '/teacher', 'PARENT' => '/parent', 'STUDENT' => '/student', default => '/unsupported',
        };
    }

    /** Mustaqil o'qituvchi kurslar paneliga, boshqalar o'z rolining bosh sahifasiga. */
    public static function homeFor(object $u): string
    {
        return $u->role === 'TEACHER' && !$u->center_id ? '/manage/courses' : self::home($u->role);
    }

    /** Kirgan foydalanuvchi o'z paneliga, mehmon sotuv saytiga tushadi. */
    public function root()
    {
        if (Auth::check()) {
            return redirect(self::homeFor(Auth::user()));
        }
        return view('site.home', [
            'news' => \App\Support\SiteNews::latest(4),
            'plans' => \App\Services\BillingService::plans(),
            'courses' => \App\Services\CourseService::search(['sort' => 'popular', 'limit' => 6])['items'],
        ]);
    }

    public function show(Request $r)
    {
        if (Auth::check()) {
            return redirect(self::homeFor(Auth::user()));
        }
        return view('login');
    }

    public function login(Request $r): RedirectResponse
    {
        $d = $r->validate(['phone' => 'required|string|max:32', 'password' => 'required|string|max:200']);
        $phone = DbUtil::normalizePhone($d['phone']);
        $key = 'weblogin:'.$phone.'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['phone' => 'Juda ko\'p urinish. Bir necha daqiqadan keyin qayta urining.'])->onlyInput('phone');
        }
        // Bir telefon bir nechta markazda bo'lishi mumkin: paroli mos barcha hisoblar
        $all = AccountService::matching($phone, $d['password']);
        if (!$all) {
            RateLimiter::hit($key, 300);
            return back()->withErrors(['phone' => 'Telefon yoki parol noto\'g\'ri'])->onlyInput('phone');
        }
        $usable = AccountService::usable($all);
        if (!$usable) {
            $state = SuperService::centerState($all[0]->center_id ? (int) $all[0]->center_id : null);
            $msg = $state === 'expired' ? "Markaz obunasi tugagan. Direktorga murojaat qiling." : "Markaz faoliyati to'xtatilgan. Administratorga murojaat qiling.";
            return back()->withErrors(['phone' => $msg])->onlyInput('phone');
        }
        RateLimiter::clear($key);
        $ids = array_map(fn ($u) => (int) $u->id, $usable);
        if (count($usable) === 1) {
            return $this->enter($r, $usable[0], $ids);
        }
        // Bir nechta hisob: markaz/rol tanlash sahifasi (parol allaqachon tekshirilgan, 5 daqiqa amal qiladi)
        $r->session()->put('login_choices', ['ids' => $ids, 'at' => time()]);
        return redirect('/login/choose');
    }

    public function choose(Request $r)
    {
        $c = $r->session()->get('login_choices');
        if (Auth::check() || !$c || time() - (int) $c['at'] > 300) {
            $r->session()->forget('login_choices');
            return redirect('/login');
        }
        return view('login_choose', ['accounts' => AccountService::describe($c['ids'])]);
    }

    public function chooseSubmit(Request $r): RedirectResponse
    {
        $c = $r->session()->get('login_choices');
        $uid = (int) $r->input('user_id');
        if (!$c || time() - (int) $c['at'] > 300 || !in_array($uid, $c['ids'], true)) {
            $r->session()->forget('login_choices');
            return redirect('/login')->withErrors(['phone' => 'Seans tugadi. Qayta kiring.']);
        }
        $u = $this->freshUsable($uid);
        if (!$u) {
            $r->session()->forget('login_choices');
            return redirect('/login')->withErrors(['phone' => 'Bu hisobga kirish mumkin emas.']);
        }
        $r->session()->forget('login_choices');
        return $this->enter($r, $u, $c['ids']);
    }

    /** Kirgan odamning boshqa markaz/rol hisobiga o'tish (login paytida parol tasdiqlangan hisoblar ichida). */
    public function switchAccount(Request $r): RedirectResponse
    {
        $linked = (array) $r->session()->get('linked_accounts', []);
        $uid = (int) $r->input('user_id');
        if (!in_array($uid, $linked, true) || $uid === (int) Auth::id()) {
            return back();
        }
        $u = $this->freshUsable($uid);
        if (!$u) {
            return back()->withErrors(['account' => 'Bu hisobga o\'tib bo\'lmaydi (markaz to\'xtatilgan yoki hisob bloklangan).']);
        }
        $this->dropWebToken($r);
        return $this->enter($r, $u, $linked);
    }

    private function freshUsable(int $uid): ?\App\Models\User
    {
        $u = \App\Models\User::query()->whereNull('deleted_at')->where('status', 'ACTIVE')->find($uid);
        return $u && AccountService::usable([$u]) ? $u : null;
    }

    /** @param int[] $linked bir xil telefon+parol bilan tasdiqlangan hisob id'lari */
    private function enter(Request $r, \App\Models\User $u, array $linked): RedirectResponse
    {
        Auth::login($u);
        $r->session()->regenerate();
        DB::table('users')->where('id', $u->id)->update(['last_login_at' => DbUtil::nowStr()]);
        $r->session()->put('linked_accounts', $linked);
        // Veb-panel JS (kamera, QR, monitor) shu token bilan API'ga murojaat qiladi
        $r->session()->put('api_token', ApiAuth::issueToken((int) $u->id, 'web')['token']);
        return redirect(self::homeFor($u));
    }

    private function dropWebToken(Request $r): void
    {
        if ($t = $r->session()->get('api_token')) {
            DB::table('api_tokens')->where('token_hash', hash('sha256', $t))->delete();
        }
    }

    public function logout(Request $r): RedirectResponse
    {
        if ($t = $r->session()->get('api_token')) {
            DB::table('api_tokens')->where('token_hash', hash('sha256', $t))->delete();
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login');
    }
}

