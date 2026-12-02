@extends('site.layout')
@section('title', 'Yangiliklar — BiligAI')
@section('desc', "BiligAI ta'lim platformasidagi yangiliklar va yangilanishlar.")
@section('content')
<section class="phead">
    <div class="wrap">
        <div class="kicker"><i></i> Yangiliklar</div>
        <h1>Platformada nima o'zgardi.</h1>
    </div>
</section>
<section class="sec tight">
    <div class="wrap">
        <div class="news">
            @foreach ($items as $n)
                @include('site._news_card', ['n' => $n, 'big' => $loop->first])
            @endforeach
        </div>
    </div>
</section>
@endsection
