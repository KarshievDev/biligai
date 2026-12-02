@extends('site.layout')
@section('title', $n['title'].' — BiligAI')
@section('desc', $n['summary'])
@section('content')
<section class="phead">
    <div class="wrap">
        <p style="margin-bottom:18px"><a class="link" href="/yangiliklar">← Barcha yangiliklar</a></p>
        <div class="tags"><span class="tag price">{{ $n['tag'] }}</span><span class="tag">{{ \App\Support\SiteNews::date($n['date']) }}</span></div>
        <h1 style="margin-top:16px">{{ $n['title'] }}</h1>
        <p class="lead">{{ $n['summary'] }}</p>
    </div>
</section>
<section class="sec tight">
    <div class="wrap">
        <div class="article">@foreach ($n['body'] as $para)<p>{{ $para }}</p>@endforeach</div>
    </div>
</section>
@endsection
