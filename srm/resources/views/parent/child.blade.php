@extends('layouts.app')
@section('title', $name . ' — BiligAI')
@section('crumb', $name)
@section('content')
@use('App\Support\Fmt')
@php
    $base = '/parent/children/'.$id;
    $tabs = [
        'attendance' => ['Davomat', 'check-circle'],
        'profile' => ['O\'zlashtirish va reyting', 'award'],
        'grades' => ['Baholar', 'clipboard'],
        'homework' => ['Uyga vazifa', 'file-text'],
        'contacts' => ['Kontaktlar', 'phone-call'],
    ];
    $kindLabels = ['ACTIVITY' => 'Faollik', 'HOMEWORK' => 'Uyga vazifa', 'EXAM' => 'Imtihon'];
@endphp

<a class="back-link" href="/parent"><x-icon name="arrow-left" size="15" /> Farzandlarimga qaytish</a>
<div class="page-head">
    <div>
        <h1>{{ $name }}</h1>
        <p class="sub">Jonli dars holati, davomat, baholar va ruxsat etilgan kontaktlar</p>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2><x-icon name="radio" size="18" /> Hozirgi holat</h2>
        <span class="muted num" id="upd" style="font-size:12.5px">Yangilanmoqda…</span>
    </div>
    <div class="grid g3" id="status">
        <div class="step-item"><div class="muted">Yuklanmoqda…</div></div>
    </div>
</div>

<div class="tabs">
    @foreach ($tabs as $k => [$v, $ico])
        <a class="{{ $tab === $k ? 'on' : '' }}" href="{{ $base }}?tab={{ $k }}">
            <x-icon :name="$ico" size="15" />
            <span>{{ $v }}</span>
        </a>
    @endforeach
</div>

@if ($tab === 'attendance')
    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between">
            <h2 style="margin:0"><x-icon name="check-circle" size="18" /> Davomat tarixi</h2>
            @if ($summary['percent'] !== null)
                <span class="badge green plain num">{{ $summary['percent'] }}% ishtirok</span>
            @endif
        </div>
        @if ($rows->isEmpty())
            <div class="empty"><div class="empty-ico"><x-icon name="check-circle" size="22" /></div><div class="muted">Ma'lumot yo'q</div></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Sana</th><th>Guruh</th><th>Holat</th><th>Belgilangan vaqt</th><th>Manba</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td class="num">{{ Fmt::date($r->planned_start_at) }}</td>
                            <td><b>{{ $r->group_name }}</b></td>
                            <td>{!! Fmt::attendance($r->status) !!}</td>
                            <td class="num muted">{{ Fmt::dt($r->marked_at) }}</td>
                            <td><span class="badge plain">{{ ['QR' => 'QR skaner', 'MANUAL' => "O'qituvchi", 'SYSTEM' => 'Tizim'][$r->source] ?? $r->source }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@elseif ($tab === 'profile')
    @include('student._analytics', ['a' => $analytics, 'examUrlPrefix' => '/parent/children/'.$id.'/exams'])
@elseif ($tab === 'grades')
    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><h2 style="margin:0"><x-icon name="award" size="18" /> Baholar</h2></div>
        @if ($grades->isEmpty())
            <div class="empty"><div class="empty-ico"><x-icon name="award" size="22" /></div><div class="muted">Hali baholar yo'q</div></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Sana</th><th>Turi</th><th>Ball</th><th>Izoh</th></tr></thead>
                    <tbody>
                    @foreach ($grades as $g)
                        @php $pct = $g->max_score > 0 ? ($g->score / $g->max_score * 100) : 0; @endphp
                        <tr>
                            <td class="num muted">{{ Fmt::date($g->graded_at) }}</td>
                            <td><span class="badge plain">{{ $kindLabels[$g->kind] ?? $g->kind }}</span></td>
                            <td>
                                <span class="badge {{ $pct >= 80 ? 'green' : ($pct >= 50 ? 'amber' : 'red') }} num">
                                    {{ (float) $g->score }}/{{ (float) $g->max_score }}
                                </span>
                            </td>
                            <td class="muted">{{ $g->comment ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@elseif ($tab === 'homework')
    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line)"><h2 style="margin:0"><x-icon name="file-text" size="18" /> Uyga vazifalar</h2></div>
        @if (!count($homeworks))
            <div class="empty"><div class="empty-ico"><x-icon name="file-text" size="22" /></div><div class="muted">Vazifalar yo'q</div></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Vazifa</th><th>Muddat</th><th>Holat</th></tr></thead>
                    <tbody>
                    @foreach ($homeworks as $h)
                        @php $due = \Carbon\Carbon::parse($h['dueAt']); @endphp
                        <tr>
                            <td><b>{{ $h['title'] }}</b></td>
                            <td class="num muted">{{ Fmt::dt($due->format('Y-m-d H:i:s')) }}</td>
                            <td>
                                @if ($h['submission'])
                                    <span class="badge {{ $h['submission']['status'] === 'LATE' ? 'amber' : 'green' }}">
                                        {{ $h['submission']['status'] === 'LATE' ? 'Kechikib topshirdi' : 'Topshirdi' }}
                                    </span>
                                @elseif ($due->isPast())
                                    <span class="badge red">Bajarilmadi</span>
                                @else
                                    <span class="badge">Kutilmoqda</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@else
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="phone-call" size="18" /> Dars paytida ruxsat etilgan kontaktlar</h2>
            <a class="btn ghost sm" href="/parent/requests">So'rovlarni ko'rish <x-icon name="arrow-right" size="14" /></a>
        </div>
        <p class="muted" style="margin:0 0 14px">Raqamlar xavfsizlik uchun yashirilgan. Yangi so'rovlarni "Kontakt so'rovlari" bo'limida tasdiqlang.</p>
        @if ($contacts->isEmpty())
            <div class="empty" style="padding:20px"><div class="muted">Kontaktlar yo'q</div></div>
        @else
            <div class="item-list">
                @foreach ($contacts as $c)
                    <div class="item-row">
                        <span style="font-weight:600">{{ $c->label }}</span>
                        <span class="badge {{ $c->status === 'APPROVED' ? 'green' : ($c->status === 'PENDING_PARENT' ? 'amber' : 'red') }}">
                            {{ ['APPROVED' => 'Tasdiqlangan', 'PENDING_PARENT' => 'Kutilmoqda', 'REJECTED' => 'Rad etilgan'][$c->status] ?? $c->status }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endif
@endsection
@push('scripts')
<script>
async function refresh() {
  try {
    const r = await fetch('/parent/children/{{ $id }}/status.json', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (r.status === 401 || r.status === 419) { location.href = '/login'; return; }
    const s = await r.json();
    const full = s.lock && (s.lock.enforcementMode === 'ANDROID_DEVICE_OWNER' || s.lock.enforcementMode === 'IOS_MDM_SINGLE_APP');
    document.getElementById('status').innerHTML =
      `<div class="step-item" style="flex-direction:column;gap:8px">
        <div class="muted" style="font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.04em">Dars holati</div>
        <div>${s.inLesson ? App.badge('green', 'Darsda: ' + s.lessonGroup) : App.badge('', 'Darsda emas')}</div>
        ${s.inLesson && s.lessonPlannedEndAt ? '<div class="muted num" style="font-size:12.5px">Tugashi: ' + App.time(s.lessonPlannedEndAt) + '</div>' : ''}
      </div>` +
      `<div class="step-item" style="flex-direction:column;gap:8px">
        <div class="muted" style="font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.04em">Telefon</div>
        <div>${App.lock(s.lock ? s.lock.status : (s.inLesson ? null : 'UNLOCKED'))}</div>
        ${s.lock ? '<div class="muted" style="font-size:12.5px">' + (full ? "To'liq bloklangan" : "Qisman bloklangan — o'quvchi bloklashni o'chirishi mumkin") + '</div>' : ''}
      </div>` +
      `<div class="step-item" style="flex-direction:column;gap:8px">
        <div class="muted" style="font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.04em">Qurilma</div>
        <div>${s.device ? App.mode(s.device.enforcementMode) : App.badge('red', "Ro'yxatdan o'tmagan")}</div>
        <div class="muted" style="display:flex;align-items:center;gap:6px;font-size:12.5px">
          <span class="pulse-dot ${s.online ? '' : 'off'}"></span>
          <span>${s.online ? 'Onlayn' : 'Oflayn'}</span>
        </div>
      </div>`;
    document.getElementById('upd').textContent = 'Yangilandi: ' + new Date().toLocaleTimeString('uz-UZ', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
  } catch (e) {}
}
refresh();
setInterval(refresh, 10000);
</script>
@endpush
