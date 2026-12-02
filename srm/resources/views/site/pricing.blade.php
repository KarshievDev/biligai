@extends('site.layout')
@section('title', 'Tariflar — BiligAI')
@section('desc', "O'quv markazlari uchun tariflar. O'quvchilar soniga qarab, 14 kun bepul sinov.")
@section('content')
<section class="phead">
    <div class="wrap">
        <div class="kicker"><i></i> Tariflar</div>
        <h1>O'quvchilar soniga qarab to'laysiz.</h1>
        <p class="lead">Bu tariflar o'quv markazlari uchun. Mustaqil o'quvchilar faqat o'zi tanlagan pullik kurs uchun to'laydi.</p>
    </div>
</section>
<section class="sec tight">
    <div class="wrap">@include('site._plans')</div>
</section>
@endsection
