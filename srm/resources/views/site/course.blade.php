@extends('site.layout')
@section('title', $c['title'].' — BiligAI')
@section('desc', $c['summary'] ?: $c['title'])
@section('content')
<section class="phead">
    <div class="wrap">
        <p><a class="link" href="/kurslar">← Barcha kurslar</a></p>
        <h1>{{ $c['title'] }}</h1>
        @if ($c['summary'])<p class="lead">{{ $c['summary'] }}</p>@endif
        <div class="tags">
            <span class="tag price {{ $c['isFree'] ? 'free' : '' }}">{{ $c['isFree'] ? 'Bepul' : number_format($c['price'], 0, '', ' ')." so'm" }}</span>
            @if ($c['category'])<span class="tag">{{ $c['category']['name'] }}</span>@endif
            <span class="tag">{{ $c['levelLabel'] }}</span>
            <span class="tag">{{ $c['provider']['type'] === 'CENTER' ? "O'quv markazi" : "O'qituvchi" }}: {{ $c['provider']['name'] }}</span>
        </div>
    </div>
</section>

<section class="sec tight">
    <div class="wrap two">
        <div>
            @if ($c['description'])<h2>Kurs haqida</h2><p class="intro">{{ $c['description'] }}</p>@endif
            <h2 class="mt">Darslar ({{ count($c['lessons']) }})</h2>
            <ol class="lessons">
                @foreach ($c['lessons'] as $l)
                    <li><span>{{ $l['title'] }}</span><small>{{ \App\Services\CourseService::LEVEL_LABELS[$l['level']] ?? $l['level'] }} · {{ $l['tasks'] }} topshiriq @if ($l['isPreview']) · ochiq namuna @endif</small></li>
                @endforeach
            </ol>
        </div>
        <aside class="aside">
            <h3>Qanday o'rganiladi</h3>
            <p>Kursga mobil ilova orqali yozilasiz. Ilova hozir sinov bosqichida.</p>
            <ul>
                <li>{{ $c['hasPlacement'] ? 'Avval daraja aniqlash testi' : "Darajangizni o'zingiz tanlaysiz" }}</li>
                <li>Topshiriqdan kamida {{ $c['passPercent'] }}% olsangiz keyingi dars ochiladi</li>
                @unless ($c['isFree'])<li>Onlayn to'lov hozir sinov rejimida</li>@endunless
            </ul>
            <a class="btn line sm" href="/oquvchilar">Batafsil</a>
        </aside>
    </div>
</section>
@endsection
