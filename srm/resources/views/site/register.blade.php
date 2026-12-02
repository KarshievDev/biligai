@extends('site.layout')
@section('title', "Markaz ochish — BiligAI")
@section('content')
<section class="reg">
    <div class="wrap">
        <div>
            <div class="kicker"><i></i> {{ $trialDays }} kun bepul</div>
            <h1>Markazingizni <em>bir daqiqada</em> oching.</h1>
            <p class="lead">Karta kerak emas. Ro'yxatdan o'tgach to'g'ridan-to'g'ri o'z panelingizga tushasiz.</p>
            <div class="steps">
                <div><span><b>Panel tayyor</b>Siz direktor sifatida kirasiz.</span></div>
                <div><span><b>Xona va fanlarni kiritasiz</b>Keyin ustoz va o'quvchilarni qo'shasiz.</span></div>
                <div><span><b>Guruh tuzib, kunlarni belgilaysiz</b>Darslar jadvalga qarab o'zi yaratiladi.</span></div>
            </div>
        </div>

        <form class="form" method="post" action="/register">
            @csrf
            @if ($errors->any())
                <div class="alert" role="alert">@foreach ($errors->all() as $e){{ $e }}@if (!$loop->last)<br>@endif @endforeach</div>
            @endif
            <label>O'quv markazi nomi<input type="text" name="center_name" value="{{ old('center_name') }}" placeholder="Masalan: Najot Ta'lim" required autofocus></label>
            <label>Direktorning ismi<input type="text" name="owner_name" value="{{ old('owner_name') }}" required></label>
            <label>Telefon raqam <span style="font-weight:400;color:var(--mute)">(tizimga kirish uchun)</span><input type="tel" name="phone" value="{{ old('phone') }}" placeholder="+998 90 123 45 67" inputmode="tel" required></label>
            <label>Parol <span style="font-weight:400;color:var(--mute)">(kamida 8 belgi)</span><input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
            <label>Parolni takrorlang<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></label>
            <label class="chk"><input type="checkbox" name="terms" value="1" required @checked(old('terms'))><span>Foydalanish shartlari va ma'lumotlarni qayta ishlash siyosatiga roziman</span></label>
            <button class="btn acc" type="submit">Sinovni boshlash →</button>
            <p class="alt-l">Akkauntingiz bormi? <a class="link" href="/login">Kirish</a></p>
        </form>
    </div>
</section>
@endsection
