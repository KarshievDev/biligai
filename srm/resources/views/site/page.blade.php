@extends('site.layout')
@section('title', $page['title'])
@section('desc', $page['desc'])
@section('content')
<section class="phead">
    <div class="wrap">
        <div class="kicker"><i></i> {{ $page['kicker'] }}</div>
        <h1>{{ $page['h1'] }}</h1>
        <p class="lead">{{ $page['lead'] }}</p>
        <div class="cta">
            @foreach ($page['cta'] as [$label, $href])
                <a class="btn {{ $loop->first ? 'acc' : 'line' }}" href="{{ $href }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</section>

@if (!empty($page['steps']))
<section class="sec alt">
    <div class="wrap">
        <div class="eyebrow">Qanday boshlanadi</div>
        <div class="flow">
            @foreach ($page['steps'] as [$name, $text])
                <div><span>{{ $loop->iteration }}</span><h3>{{ $name }}</h3><p>{{ $text }}</p></div>
            @endforeach
        </div>
    </div>
</section>
@endif

@foreach ($page['groups'] as [$heading, $note, $items])
<section class="sec tight {{ $loop->even ? 'alt' : '' }}">
    <div class="wrap">
        <h2>{{ $heading }}</h2>
        @if ($note)<p class="intro">{{ $note }}</p>@endif
        <div class="cards">
            @foreach ($items as [$icon, $name, $text])
                <article class="card-f">@include('site._icon', ['name' => $icon])<h3>{{ $name }}</h3><p>{{ $text }}</p></article>
            @endforeach
        </div>
    </div>
</section>
@endforeach

<div class="wrap">
    <div class="final">
        <div>
            <h2>Bugun <em>boshlang</em>.</h2>
            <p>Markazingiz uchun 14 kun bepul sinov yoki ochiq kurslar katalogi.</p>
        </div>
        <a class="btn" href="{{ $page['cta'][0][1] }}">{{ $page['cta'][0][0] }} →</a>
    </div>
</div>
@endsection
