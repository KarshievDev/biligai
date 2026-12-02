@extends('site.layout')
@section('title', "O'qituvchi arizasi — BiligAI")
@section('content')
<section class="reg">
    <div class="wrap">
        <div>
            <h1>O'qituvchi <em>arizasi</em></h1>
            <p class="lead">Arizangiz administrator tomonidan tasdiqlangach shu telefon va parol bilan kirasiz va kurs yaratasiz.</p>
        </div>
        @if (session('applied'))
            <div class="form"><b>Arizangiz qabul qilindi.</b><span>Tasdiqlangandan keyin «Kirish» sahifasidan kiring.</span><a class="btn" href="/">Bosh sahifa</a></div>
        @else
            <form class="form" method="post" action="/oqituvchi-arizasi">
                @csrf
                @if ($errors->any())<div class="alert">{{ $errors->first() }}</div>@endif
                <label>Ism familiya<input type="text" name="full_name" value="{{ old('full_name') }}" required minlength="3" maxlength="120"></label>
                <label>Telefon<input type="tel" name="phone" value="{{ old('phone', '+998') }}" required maxlength="32"></label>
                <label>Parol (kamida 8 belgi)<input type="password" name="password" required minlength="8"></label>
                <label>Parolni takrorlang<input type="password" name="password_confirmation" required minlength="8"></label>
                <label>Mutaxassislik<input type="text" name="specialty" value="{{ old('specialty') }}" required maxlength="150" placeholder="Masalan: Matematika"></label>
                <label>Tajriba (yil)<input type="text" name="experience_years" value="{{ old('experience_years') }}" inputmode="numeric" maxlength="2"></label>
                <label>O'zingiz haqingizda<input type="text" name="about" value="{{ old('about') }}" maxlength="2000"></label>
                <button class="btn acc" type="submit">Ariza yuborish</button>
            </form>
        @endif
    </div>
</section>
@endsection
