@extends('layouts.app')
@section('title', $group->name . ' — BiligAI')
@section('crumb', 'Guruh: ' . $group->name)
@section('content')
@use('App\Support\Fmt')
@php
    $days = [1 => 'Dushanba', 2 => 'Seshanba', 3 => 'Chorshanba', 4 => 'Payshanba', 5 => 'Juma', 6 => 'Shanba', 7 => 'Yakshanba'];
    $statusMap = ['LIVE' => ['green', 'Jarayonda'], 'ENDED' => ['', 'Yakunlangan'], 'SCHEDULED' => ['blue', 'Rejalashtirilgan'], 'CANCELLED' => ['red', 'Bekor']];
@endphp
<a class="back-link" href="/admin/groups"><x-icon name="arrow-left" size="15" /> Guruhlarga qaytish</a>
<div class="page-head">
    <div>
        <h1>{{ $group->name }}</h1>
        <p class="sub">O'quvchilarni biriktirish, haftalik jadval slotlari va darslarni generatsiya qilish</p>
    </div>
    <div class="page-actions">
        <span class="badge brand plain"><x-icon name="users" size="13" /> {{ count($members) }} o'quvchi</span>
        <span class="badge plain"><x-icon name="calendar" size="13" /> {{ $slots->count() }} slot</span>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2><x-icon name="graduation-cap" size="18" /> Guruh va o'qituvchi</h2></div>
    <form method="post" action="/admin/groups/{{ $group->id }}" class="grid g4" style="align-items:end">
        @csrf
        <label>Guruh nomi<input name="name" value="{{ old('name', $group->name) }}" required></label>
        <label>O'qituvchi
            <select name="teacher_id" required>
                @foreach ($teachers as $t)<option value="{{ $t->id }}" @selected((int) $group->teacher_id === (int) $t->id)>{{ $t->full_name }}</option>@endforeach
            </select>
        </label>
        <label>Xona
            <select name="room_id"><option value="">—</option>@foreach ($rooms as $rm)<option value="{{ $rm->id }}" @selected((int) $group->room_id === (int) $rm->id)>{{ $rm->name }}</option>@endforeach</select>
        </label>
        <div><button class="btn" type="submit"><x-icon name="check" size="16" />Saqlash</button></div>
    </form>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="users" size="18" /> O'quvchilar (<span id="selCount">{{ count($members) }}</span>)</h2>
            <div style="display:flex;gap:6px">
                <button type="button" class="btn ghost sm" id="pickAll">Hammasi</button>
                <button type="button" class="btn ghost sm" id="pickNone">Tozalash</button>
            </div>
        </div>
        <div class="input-wrap has-left" style="margin-bottom:10px">
            <span class="input-ico-left"><x-icon name="search" size="15" /></span>
            <input type="text" id="studentFilter" placeholder="O'quvchini qidirish…">
        </div>
        <form method="post" action="/admin/groups/{{ $group->id }}/students">
            @csrf
            <div class="check-list" id="studentCheckList">
                @forelse ($allStudents as $s)
                    <label class="check-item" data-search="{{ mb_strtolower($s->full_name . ' ' . $s->phone) }}">
                        <input type="checkbox" name="students[]" value="{{ $s->id }}" @checked(in_array((int) $s->id, $members, true))>
                        <span style="flex:1">{{ $s->full_name }}</span>
                        <span class="muted num" style="font-size:12px">{{ $s->phone }}</span>
                    </label>
                @empty
                    <div class="empty" style="padding:20px">Avval o'quvchilarni qo'shing</div>
                @endforelse
            </div>
            <button class="btn" type="submit"><x-icon name="check" size="16" />Tarkibni saqlash</button>
        </form>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><x-icon name="clock" size="18" /> Haftalik jadval</h2>
        </div>
        <form method="post" action="/admin/groups/{{ $group->id }}/slots" class="grid g2" style="align-items:end;margin-bottom:14px">
            @csrf
            <div style="grid-column:1/-1">
                <div style="font-weight:600;font-size:13px;margin-bottom:6px">Hafta kunlari (bir nechtasini tanlash mumkin)</div>
                <div style="display:flex;flex-wrap:wrap;gap:8px">
                    @foreach ($days as $k => $v)
                        <label class="filter-pill" style="cursor:pointer;display:inline-flex;gap:6px;align-items:center;margin:0">
                            <input type="checkbox" name="days[]" value="{{ $k }}" style="width:auto;margin:0" @checked(in_array($k, (array) old('days', [])))> {{ $v }}
                        </label>
                    @endforeach
                </div>
            </div>
            <label>Boshlanish<input type="time" name="start_time" value="{{ old('start_time', '09:00') }}" required></label>
            <label>Tugash<input type="time" name="end_time" value="{{ old('end_time', '10:30') }}" required></label>
            <label>Amal qiladi (dan)<input type="date" name="valid_from" value="{{ old('valid_from', now()->format('Y-m-d')) }}" required></label>
            <label>Xona (bo'sh = guruh xonasi)
                <select name="room_id"><option value="">—</option>@foreach ($rooms as $rm)<option value="{{ $rm->id }}">{{ $rm->name }}</option>@endforeach</select>
            </label>
            <div style="grid-column:1/-1">
                <button class="btn" type="submit"><x-icon name="plus" size="16" />Jadvalga qo'shish</button>
            </div>
        </form>

        @if ($slots->isNotEmpty())
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px">
                @foreach ($slots as $s)
                    <form method="post" action="/admin/groups/{{ $group->id }}/slots/{{ $s->id }}/delete" style="display:inline" onsubmit="return confirm('Bu kunni jadvaldan olib tashlaysizmi? Kelajakdagi darslari o\'chadi.')">
                        @csrf
                        <span class="badge blue plain" style="padding:6px 8px 6px 12px;font-size:12.5px;display:inline-flex;align-items:center;gap:6px">
                            <x-icon name="calendar" size="13" />
                            {{ $days[$s->weekday] }} · {{ $s->start_time }}–{{ $s->end_time }}{{ $s->room_name ? ' · '.$s->room_name : '' }}
                            <button type="submit" class="icon-btn" style="width:22px;height:22px" title="Olib tashlash" aria-label="Olib tashlash"><x-icon name="x" size="13" /></button>
                        </span>
                    </form>
                @endforeach
            </div>
        @else
            <p class="muted" style="margin-bottom:16px">Hali haftalik slot qo'shilmagan.</p>
        @endif

        <div style="background:var(--bg);border:1px solid var(--line);border-radius:12px;padding:14px">
            <div style="font-weight:700;font-size:13.5px;margin-bottom:10px;display:flex;align-items:center;gap:6px">
                <x-icon name="sparkles" size="15" /> Jadvaldan darslar yaratish
            </div>
            <form method="post" action="/admin/groups/{{ $group->id }}/generate" class="grid g2" style="align-items:end">
                @csrf
                <label>Dan<input type="date" name="from" value="{{ now()->format('Y-m-d') }}" required></label>
                <label>Gacha<input type="date" name="to" value="{{ now()->addDays(14)->format('Y-m-d') }}" required></label>
                <div style="grid-column:1/-1">
                    <button class="btn soft" type="submit"><x-icon name="refresh" size="15" />Darslarni generatsiya qilish</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between">
        <h2 style="margin:0"><x-icon name="calendar" size="18" /> Yaratilgan darslar</h2>
        <span class="badge plain">{{ $lessons->count() }} ta</span>
    </div>
    @if ($lessons->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="calendar" size="22" /></div>
            <div><b>Darslar yo'q</b></div>
            <div class="muted">Haftalik slot qo'shib, yuqoridagi tugma orqali darslarni generatsiya qiling.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Boshlanish</th>
                        <th>Tugash</th>
                        <th>Holat</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($lessons as $l)
                    @php [$tone, $label] = $statusMap[$l->status] ?? ['', $l->status]; @endphp
                    <tr>
                        <td class="num">{{ Fmt::dt($l->planned_start_at) }}</td>
                        <td class="num">{{ Fmt::dt($l->planned_end_at) }}</td>
                        <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                        <td style="text-align:right">
                            @if ($l->status === 'SCHEDULED')
                                <form method="post" action="/admin/groups/{{ $group->id }}/lessons/{{ $l->id }}/cancel" onsubmit="return confirm('Bu darsni bekor qilasizmi?')">
                                    @csrf
                                    <button class="btn danger-soft sm" type="submit">Bekor qilish</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
@push('scripts')
<script>
(function(){
  const filter = document.getElementById('studentFilter');
  const list = document.getElementById('studentCheckList');
  const count = document.getElementById('selCount');
  const boxes = () => Array.from(list?.querySelectorAll('input[type="checkbox"]') || []);
  const syncCount = () => { if (count) count.textContent = boxes().filter(b => b.checked).length; };
  filter?.addEventListener('input', () => {
    const q = filter.value.trim().toLowerCase();
    list?.querySelectorAll('.check-item').forEach(el => {
      el.style.display = !q || (el.dataset.search || '').includes(q) ? '' : 'none';
    });
  });
  list?.addEventListener('change', syncCount);
  document.getElementById('pickAll')?.addEventListener('click', () => {
    list?.querySelectorAll('.check-item').forEach(el => { if (el.style.display !== 'none') el.querySelector('input').checked = true; });
    syncCount();
  });
  document.getElementById('pickNone')?.addEventListener('click', () => {
    boxes().forEach(b => b.checked = false);
    syncCount();
  });
})();
</script>
@endpush
