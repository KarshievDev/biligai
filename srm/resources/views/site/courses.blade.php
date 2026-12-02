@extends('site.layout')
@section('title', 'Kurslar katalogi — BiligAI')
@section('desc', "O'quv markazlari va mustaqil o'qituvchilarning bepul va pullik kurslari.")
@section('content')
<section class="phead">
    <div class="wrap">
        <div class="kicker"><i></i> Katalog</div>
        <h1>Kurs toping.</h1>
        <form class="filters" method="get" action="/kurslar">
            <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Kurs, markaz yoki o'qituvchi…" aria-label="Qidiruv" maxlength="100">
            <select name="categoryId" aria-label="Yo'nalish">
                <option value="">Barcha yo'nalishlar</option>
                @foreach ($categories as $cat)<option value="{{ $cat['id'] }}" @selected(($f['categoryId'] ?? '') == $cat['id'])>{{ $cat['name'] }}</option>@endforeach
            </select>
            <select name="price" aria-label="Narx">
                <option value="">Har qanday narx</option>
                <option value="free" @selected(($f['price'] ?? '') === 'free')>Bepul</option>
                <option value="paid" @selected(($f['price'] ?? '') === 'paid')>Pullik</option>
            </select>
            <select name="level" aria-label="Daraja">
                <option value="">Har qanday daraja</option>
                <option value="BEGINNER" @selected(($f['level'] ?? '') === 'BEGINNER')>Boshlang'ich</option>
                <option value="INTERMEDIATE" @selected(($f['level'] ?? '') === 'INTERMEDIATE')>O'rta</option>
                <option value="ADVANCED" @selected(($f['level'] ?? '') === 'ADVANCED')>Yuqori</option>
            </select>
            <select name="sort" aria-label="Saralash">
                <option value="new" @selected(($f['sort'] ?? 'new') === 'new')>Yangi</option>
                <option value="popular" @selected(($f['sort'] ?? '') === 'popular')>Ommabop</option>
                <option value="price_asc" @selected(($f['sort'] ?? '') === 'price_asc')>Avval arzon</option>
                <option value="price_desc" @selected(($f['sort'] ?? '') === 'price_desc')>Avval qimmat</option>
            </select>
            <button class="btn sm" type="submit">Qidirish</button>
        </form>
    </div>
</section>

<section class="sec tight">
    <div class="wrap">
        <p class="count">{{ $res['total'] }} ta kurs</p>
        @if ($res['items'])
            <div class="courses">@foreach ($res['items'] as $c) @include('site._course_card', ['c' => $c]) @endforeach</div>
        @else
            <div class="empty-site"><b>Hech narsa topilmadi.</b> Qidiruv so'zi yoki filtrlarni o'zgartiring. <a class="link" href="/kurslar">Filtrlarni tozalash</a></div>
        @endif
        @php $last = (int) ceil($res['total'] / $res['limit']); @endphp
        @if ($last > 1)
            <div class="pager">
                @if ($res['page'] > 1)<a class="btn line sm" href="{{ request()->fullUrlWithQuery(['page' => $res['page'] - 1]) }}">← Oldingi</a>@endif
                <span>{{ $res['page'] }} / {{ $last }}</span>
                @if ($res['page'] < $last)<a class="btn line sm" href="{{ request()->fullUrlWithQuery(['page' => $res['page'] + 1]) }}">Keyingi →</a>@endif
            </div>
        @endif
    </div>
</section>
@endsection
