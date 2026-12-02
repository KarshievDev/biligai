@extends('layouts.app')
@section('title', 'Fanlar va xonalar — BiligAI')
@section('crumb', 'Fanlar va xonalar')
@section('content')
<div class="page-head">
    <div>
        <h1>Fanlar va xonalar</h1>
        <p class="sub">Guruhlar yaratishda ishlatiladigan o'quv fanlari va sinfxonalar katalogi</p>
    </div>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="book" size="18" /> Fanlar</h2>
            <span class="badge brand plain">{{ $subjects->count() }} ta</span>
        </div>
        <form method="post" action="/admin/subjects" class="row" style="margin-bottom:16px">
            @csrf
            <input name="name" placeholder="Masalan: Matematika" required style="flex:1;margin-top:0">
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button>
        </form>
        @if ($subjects->isEmpty())
            <div class="empty" style="padding:24px">
                <div class="empty-ico"><x-icon name="book" size="20" /></div>
                <div class="muted">Hali fanlar qo'shilmagan</div>
            </div>
        @else
            <div class="item-list">
                @foreach ($subjects as $s)
                    <div class="item-row">
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="kpi-ico" style="width:30px;height:30px;border-radius:8px"><x-icon name="book" size="15" /></span>
                            <span style="font-weight:600">{{ $s->name }}</span>
                        </div>
                        <span class="badge plain">#{{ $s->id }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-head">
            <h2><x-icon name="door" size="18" /> Xonalar</h2>
            <span class="badge blue plain">{{ $rooms->count() }} ta</span>
        </div>
        <form method="post" action="/admin/rooms" class="row" style="margin-bottom:16px">
            @csrf
            <input name="name" placeholder="Masalan: 101-xona" required style="flex:1;margin-top:0">
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button>
        </form>
        @if ($rooms->isEmpty())
            <div class="empty" style="padding:24px">
                <div class="empty-ico"><x-icon name="door" size="20" /></div>
                <div class="muted">Hali xonalar qo'shilmagan</div>
            </div>
        @else
            <div class="item-list">
                @foreach ($rooms as $s)
                    <div class="item-row">
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="kpi-ico blue" style="width:30px;height:30px;border-radius:8px"><x-icon name="door" size="15" /></span>
                            <span style="font-weight:600">{{ $s->name }}</span>
                        </div>
                        <span class="badge plain">#{{ $s->id }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
