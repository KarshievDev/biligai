<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\AuthController as ApiAuth;
use App\Http\Controllers\Controller;
use App\Services\BillingService;
use App\Services\CourseService;
use App\Services\LearnerService;
use App\Support\SiteContent;
use App\Support\SiteNews;
use App\Services\SuperService;
use App\Support\DbUtil;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Ommaviy sotuv sayti: markaz o'zi ro'yxatdan o'tadi va sinov muddatini boshlaydi. */
class SiteController extends Controller
{
    public function page(string $slug)
    {
        return view('site.page', ['page' => SiteContent::page($slug)]);
    }

    public function courses(Request $r)
    {
        // Noto'g'ri parametr bo'lsa xato sahifasi emas, shunchaki e'tiborsiz qoldiriladi
        $f = array_filter($r->only('q', 'categoryId', 'price', 'level', 'sort', 'page'), fn ($v) => is_string($v) && $v !== '');
        return view('site.courses', ['f' => $f, 'res' => CourseService::search($f + ['limit' => 12]), 'categories' => CourseService::categories()]);
    }

    public function course(int $id)
    {
        try {
            $c = CourseService::detail($id, null);
        } catch (HttpResponseException) {
            abort(404);
        }
        return view('site.course', ['c' => $c]);
    }

    public function news()
    {
        return view('site.news', ['items' => SiteNews::all()]);
    }

    public function newsItem(string $slug)
    {
        $n = SiteNews::find($slug);
        abort_if(!$n, 404);
        return view('site.news_item', ['n' => $n]);
    }

    public function pricing()
    {
        return view('site.pricing', ['plans' => BillingService::plans()]);
    }

    public function faq()
    {
        return view('site.faq');
    }

    public function teacherForm()
    {
        return view('site.teacher_apply');
    }

    public function teacherApply(Request $r)
    {
        $d = $r->validate([
            'full_name' => 'required|string|min:3|max:120', 'phone' => 'required|string|max:32',
            'password' => 'required|string|min:8|max:200|confirmed', 'specialty' => 'required|string|max:150',
            'experience_years' => 'nullable|integer|min:0|max:60', 'about' => 'nullable|string|max:2000',
        ]);
        try {
            LearnerService::register($d + ['role' => 'TEACHER']);
        } catch (HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['phone' => $msg])->withInput($r->except('password', 'password_confirmation'));
        }
        return redirect('/oqituvchi-arizasi')->with('applied', true);
    }

    public function register()
    {
        return view('site.register', ['plans' => BillingService::plans(), 'trialDays' => BillingService::TRIAL_DAYS]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'center_name' => 'required|string|max:255', 'owner_name' => 'required|string|max:255',
            'phone' => 'required|string|max:32', 'password' => 'required|string|min:8|max:200|confirmed',
            'terms' => 'accepted',
        ], ['terms.accepted' => 'Foydalanish shartlariga rozilik bering']);

        try {
            $cid = SuperService::createCenter(null, [
                'name' => $d['center_name'], 'owner_role' => 'DIRECTOR', 'owner_name' => $d['owner_name'],
                'owner_phone' => $d['phone'], 'owner_password' => $d['password'],
            ]);
        } catch (HttpResponseException $e) {
            $msg = json_decode($e->getResponse()->getContent(), true)['error']['message'] ?? 'Xatolik';
            return back()->withErrors(['phone' => $msg])->withInput($r->except('password', 'password_confirmation'));
        }
        BillingService::startTrial($cid);

        $user = DB::table('users')->where('center_id', $cid)->where('role', 'DIRECTOR')->first();
        Auth::loginUsingId($user->id);
        $r->session()->regenerate();
        DB::table('users')->where('id', $user->id)->update(['last_login_at' => DbUtil::nowStr()]);
        $r->session()->put('api_token', ApiAuth::issueToken((int) $user->id, 'web')['token']);
        return redirect('/admin')->with('ok', "Xush kelibsiz! ".BillingService::TRIAL_DAYS." kunlik bepul sinov boshlandi.");
    }
}
