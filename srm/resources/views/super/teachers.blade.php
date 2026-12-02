@extends('layouts.app')
@section('title', "O'qituvchi arizalari — BiligAI")
@section('crumb', "O'qituvchi arizalari")
@section('content')
<div class="page-head">
    <div>
        <h1>O'qituvchi arizalari</h1>
        <p class="sub">Markazga bog'lanmagan o'qituvchilar ro'yxatdan o'tganda shu yerda tasdiqlanadi. Tasdiqlangach hisob faollashadi va kurs yarata oladi.</p>
    </div>
    <div style="display:flex;gap:8px">
        <a class="btn {{ $tab === 'pending' ? '' : 'ghost' }}" href="/super/teachers">Kutilmoqda ({{ $pendingCount }})</a>
        <a class="btn {{ $tab === 'done' ? '' : 'ghost' }}" href="/super/teachers?tab=done">Ko'rib chiqilgan</a>
    </div>
</div>
<div class="card flush">
    @if (!count($items))
        <div class="empty"><div class="empty-ico"><x-icon name="users" size="22" /></div><div><b>Arizalar yo'q</b></div></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Ism</th><th>Telefon</th><th>Yo'nalish</th><th>Tajriba</th><th>Haqida</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $a)
            <tr>
                <td><b>{{ $a->full_name }}</b><div class="muted">{{ \App\Support\Fmt::dt($a->created_at) }}</div></td>
                <td class="num">{{ $a->phone }}</td>
                <td>{{ $a->specialty }}</td>
                <td class="num">{{ $a->experience_years }} yil</td>
                <td class="muted" style="max-width:320px">{{ $a->about ?: '—' }}</td>
                <td>
                    @if ($a->status === 'PENDING')
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <form method="post" action="/super/teachers/{{ $a->id }}/approve">@csrf<button class="btn" type="submit">Tasdiqlash</button></form>
                            <form method="post" action="/super/teachers/{{ $a->id }}/reject" style="display:flex;gap:4px">@csrf<input name="note" placeholder="Sabab (ixtiyoriy)" maxlength="500"><button class="btn ghost" type="submit">Rad etish</button></form>
                        </div>
                    @else
                        <span class="badge {{ $a->status === 'APPROVED' ? 'green' : '' }} plain">{{ $a->status === 'APPROVED' ? 'Tasdiqlangan' : 'Rad etilgan' }}</span>
                        @if ($a->note)<div class="muted">{{ $a->note }}</div>@endif
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
