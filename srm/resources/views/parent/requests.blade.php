@extends('layouts.app')
@section('title', "Kontakt so'rovlari — BiligAI")
@section('crumb', "Kontakt so'rovlari")
@section('content')
<div class="page-head">
    <div>
        <h1>Kontakt so'rovlari</h1>
        <p class="sub">Farzandingiz dars paytida qo'ng'iroq qabul qila oladigan ishonchli raqamlar</p>
    </div>
    <span class="badge brand plain">{{ $reqs->count() }} ta so'rov</span>
</div>

<div class="card flush">
    @if ($reqs->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="phone-call" size="22" /></div>
            <div><b>Yangi so'rovlar yo'q</b></div>
            <div class="muted">Farzandingiz ruxsat etilgan raqam qo'shishni so'raganda shu yerda ko'rinadi.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Farzand</th>
                        <th>Kontakt nomi</th>
                        <th>Telefon raqami</th>
                        <th style="text-align:right">Qaror</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($reqs as $r)
                    <tr>
                        <td><b>{{ $names[$r->student_id] ?? '—' }}</b></td>
                        <td>{{ $r->label }}</td>
                        <td class="num">{{ $r->phone }}</td>
                        <td style="text-align:right;white-space:nowrap">
                            <div style="display:inline-flex;gap:6px">
                                <form method="post" action="/parent/requests/{{ $r->id }}/approve">
                                    @csrf
                                    <button class="btn sm" type="submit"><x-icon name="check" size="14" />Tasdiqlash</button>
                                </form>
                                <form method="post" action="/parent/requests/{{ $r->id }}/reject">
                                    @csrf
                                    <button class="btn danger-soft sm" type="submit"><x-icon name="x" size="14" />Rad etish</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
