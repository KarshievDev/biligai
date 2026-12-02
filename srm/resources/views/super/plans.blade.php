@extends('layouts.app')
@section('title', 'Tariflar — BiligAI')
@section('crumb', 'Tariflar')
@section('content')
<div class="page-head">
    <div>
        <h1>Tariflar</h1>
        <p class="sub">Sotuv saytidagi narxlar shu yerdan olinadi. O'zgartirish yangi to'lovlarga ta'sir qiladi.</p>
    </div>
</div>
<div class="grid g3">
@foreach ($plans as $p)
    <form method="post" action="/super/plans/{{ $p->id }}" class="card" style="display:grid;gap:12px">
        @csrf
        <div class="card-head"><h2>{{ $p->code }}</h2><span class="badge {{ $p->is_active ? 'green' : '' }}">{{ $p->is_active ? 'Faol' : 'Yashirin' }}</span></div>
        <label>Nomi<input name="name" value="{{ $p->name }}" required></label>
        <label>O'quvchi limiti (bo'sh = cheksiz)<input type="number" name="student_limit" value="{{ $p->student_limit }}" min="1"></label>
        <label>Oylik narx (so'm)<input type="number" name="price_month" value="{{ $p->price_month }}" min="0" required></label>
        <label>Imkoniyatlar (har qatorda bittadan)<textarea name="features" rows="5">{{ implode("\n", $p->features) }}</textarea></label>
        <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="is_active" value="1" style="width:auto" @checked($p->is_active)> Saytda ko'rsatilsin</label>
        <button class="btn" type="submit">Saqlash</button>
    </form>
@endforeach
</div>
@endsection
