@extends('layouts.app')
@section('title', $group->name . ' — BiligAI')
@section('crumb', 'Guruh: ' . $group->name)
@section('content')
@use('App\Support\Fmt')
@php
    $base = '/teacher/groups/'.$group->id;
    $tabs = [
        'students' => ["O'quvchilar", 'users'],
        'syllabus' => ['Ish reja', 'clipboard'],
        'grades' => ['Baholar', 'award'],
        'homework' => ['Uyga vazifa', 'file-text'],
    ];
    $kindLabels = ['ACTIVITY' => 'Faollik', 'HOMEWORK' => 'Uyga vazifa', 'EXAM' => 'Imtihon'];
    $subLabels = ['GRADED' => ['green', 'Baholandi'], 'LATE' => ['amber', 'Kechikib topshirildi'], 'SUBMITTED' => ['blue', 'Topshirildi']];
@endphp

<a class="back-link" href="/teacher/groups"><x-icon name="arrow-left" size="15" /> Guruhlarimga qaytish</a>
<div class="page-head">
    <div>
        <h1>{{ $group->name }}</h1>
        <p class="sub">Guruh ko'rsatkichlari, o'quv rejasi, baholash va uyga vazifalar</p>
    </div>
    @if (auth()->user()->role === 'TEACHER')
        <a class="btn soft" href="{{ $base }}/chat"><x-icon name="message-circle" size="16" /> Guruh chati</a>
    @endif
</div>

<div class="grid g3" style="margin-bottom:20px">
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">O'quvchilar</span>
            <span class="kpi-ico"><x-icon name="users" size="18" /></span>
        </div>
        <div class="stat">{{ $students->count() }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">O'rtacha ball</span>
            <span class="kpi-ico amber"><x-icon name="award" size="18" /></span>
        </div>
        <div class="stat">{{ $avg !== null ? number_format((float) $avg, 1) : '—' }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Umumiy davomat</span>
            <span class="kpi-ico green"><x-icon name="check-circle" size="18" /></span>
        </div>
        <div class="stat">{{ $attPercent !== null ? $attPercent.'%' : '—' }}</div>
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

@if ($tab === 'students')
    <div class="card flush">
        @if ($students->isEmpty())
            <div class="empty">
                <div class="empty-ico"><x-icon name="users" size="22" /></div>
                <div class="muted">Guruhda hali o'quvchilar yo'q</div>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>O'quvchi</th><th>Telefon</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($students as $s)
                        @php
                            $parts = preg_split('/\s+/u', trim((string) $s->full_name)) ?: ['O'];
                            $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
                        @endphp
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px">
                                    <div class="avatar sm teal">{{ $ini }}</div>
                                    <b>{{ $s->full_name }}</b>
                                </div>
                            </td>
                            <td class="num muted">{{ $s->phone }}</td>
                            <td style="text-align:right"><a class="btn ghost sm" href="/teacher/students/{{ $s->id }}">Profil va natija</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

@elseif ($tab === 'syllabus')
    @php
        $totalTopics = $topics->count();
        $doneTopics = $topics->where('status', 'DONE')->count();
        $pctTopics = $totalTopics ? (int) round($doneTopics / $totalTopics * 100) : 0;
    @endphp
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="clipboard" size="18" /> Mavzular rejasi</h2>
            @if ($totalTopics)
                <span class="badge green plain">{{ $doneTopics }}/{{ $totalTopics }} o'tildi ({{ $pctTopics }}%)</span>
            @endif
        </div>
        @if ($totalTopics)
            <div class="bar green" style="margin-bottom:16px"><i style="width:{{ $pctTopics }}%"></i></div>
        @endif
        <form method="post" action="{{ $base }}/topics" class="row" style="margin-bottom:18px">
            @csrf
            <label style="flex:1;min-width:200px">Mavzu nomi<input name="title" placeholder="Masalan: Kvadrat tenglamalar" required></label>
            <label style="flex:1;min-width:200px">Izoh (ixtiyoriy)<input name="description" placeholder="Darslik 45–48-betlar"></label>
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button>
        </form>

        @if ($topics->isEmpty())
            <div class="empty">
                <div class="empty-ico"><x-icon name="clipboard" size="22" /></div>
                <div class="muted">Mavzular rejasi bo'sh</div>
            </div>
        @else
            <div class="item-list">
                @foreach ($topics as $t)
                    <div class="item-row">
                        <div style="display:flex;align-items:flex-start;gap:12px">
                            <span class="badge plain num" style="margin-top:2px">{{ $t->order_no }}</span>
                            <div>
                                <div style="font-weight:700">{{ $t->title }}</div>
                                @if ($t->description)<div class="muted">{{ $t->description }}</div>@endif
                            </div>
                        </div>
                        <div class="row" style="align-items:center">
                            <span class="badge {{ $t->status === 'DONE' ? 'green' : ($t->status === 'SKIPPED' ? 'amber' : '') }}">
                                {{ ['DONE' => "O'tildi", 'SKIPPED' => "O'tkazildi", 'PLANNED' => 'Rejada'][$t->status] }}
                            </span>
                            <form method="post" action="{{ $base }}/topics/{{ $t->id }}/status">
                                @csrf
                                <input type="hidden" name="status" value="{{ $t->status === 'DONE' ? 'PLANNED' : 'DONE' }}">
                                <button class="btn ghost sm" type="submit">{{ $t->status === 'DONE' ? 'Qaytarish' : 'Bajarildi' }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

@elseif ($tab === 'grades')
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="award" size="18" /> Yangi baho qo'yish</h2>
        </div>
        <form method="post" action="{{ $base }}/grades" class="grid g4" style="align-items:end">
            @csrf
            <label>O'quvchi
                <select name="student_id" required>
                    <option value="">Tanlang…</option>
                    @foreach ($students as $s)<option value="{{ $s->id }}">{{ $s->full_name }}</option>@endforeach
                </select>
            </label>
            <label>Turi
                <select name="kind">
                    <option value="ACTIVITY">Faollik</option>
                    <option value="HOMEWORK">Uyga vazifa</option>
                    <option value="EXAM">Imtihon</option>
                </select>
            </label>
            <label>Ball<input type="number" name="score" min="0" step="0.5" placeholder="9" required></label>
            <label>Maksimal ball<input type="number" name="max_score" min="1" value="10" required></label>
            <label style="grid-column:1/-2">Izoh (ixtiyoriy)<input name="comment" placeholder="Darsda faol qatnashdi"></label>
            <div>
                <button class="btn" type="submit"><x-icon name="check" size="16" />Baho qo'yish</button>
            </div>
        </form>
    </div>

    <div class="card flush">
        @if ($grades->isEmpty())
            <div class="empty">
                <div class="empty-ico"><x-icon name="award" size="22" /></div>
                <div class="muted">Hali baholar qo'yilmagan</div>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Sana</th><th>O'quvchi</th><th>Turi</th><th>Ball</th><th>Izoh</th></tr></thead>
                    <tbody>
                    @foreach ($grades as $g)
                        @php $pct = $g->max_score > 0 ? ($g->score / $g->max_score * 100) : 0; @endphp
                        <tr>
                            <td class="num muted">{{ Fmt::dt($g->graded_at) }}</td>
                            <td><b>{{ $names[$g->student_id] ?? '—' }}</b></td>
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

@else
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="plus" size="18" /> Yangi uyga vazifa</h2>
        </div>
        <form method="post" action="{{ $base }}/homeworks" class="grid g4" style="align-items:end">
            @csrf
            <label>Sarlavha<input name="title" placeholder="Masalan: 12-mashq" required></label>
            <label>Muddat<input type="datetime-local" name="due_at" required></label>
            <label>Turi
                <select name="kind">
                    <option value="TEXT">Matn</option>
                    <option value="FILE">Fayl</option>
                </select>
            </label>
            <label>Maksimal ball<input type="number" name="max_score" value="10" min="1" required></label>
            <label style="grid-column:1/-1">Tavsif<textarea name="description" rows="2" placeholder="Vazifa shartlari va tushuntirish…"></textarea></label>
            <label style="grid-column:1/-1">Kimga (bo'sh qoldirsangiz — butun guruhga; Ctrl bilan bir nechtasini tanlang)
                <select name="student_ids[]" multiple style="height:105px">
                    @foreach ($students as $s)<option value="{{ $s->id }}">{{ $s->full_name }}</option>@endforeach
                </select>
            </label>
            <div>
                <button class="btn" type="submit"><x-icon name="check" size="16" />Vazifa berish</button>
            </div>
        </form>
    </div>

    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between">
            <h2 style="margin:0"><x-icon name="file-text" size="18" /> Vazifalar ro'yxati</h2>
            <span class="badge plain">{{ $homeworks->count() }} ta</span>
        </div>
        @if ($homeworks->isEmpty())
            <div class="empty">
                <div class="empty-ico"><x-icon name="file-text" size="22" /></div>
                <div class="muted">Uyga vazifalar berilmagan</div>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Vazifa</th><th>Muddat</th><th>Topshirilgan</th><th style="text-align:right"></th></tr></thead>
                    <tbody>
                    @foreach ($homeworks as $h)
                        <tr>
                            <td><b>{{ $h->title }}</b></td>
                            <td class="num muted">{{ Fmt::dt($h->due_at) }}</td>
                            <td><span class="badge {{ ($subCounts[$h->id] ?? 0) > 0 ? 'blue' : '' }} num">{{ $subCounts[$h->id] ?? 0 }}/{{ $students->count() }}</span></td>
                            <td style="text-align:right">
                                <a class="btn {{ $openHw === (int) $h->id ? 'soft' : 'ghost' }} sm" href="{{ $base }}?tab=homework&hw={{ $h->id }}">
                                    Tekshirish <x-icon name="arrow-right" size="14" />
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($openHw)
        <div class="card flush">
            <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between">
                <h2 style="margin:0"><x-icon name="check-circle" size="18" /> Topshirilgan ishlar</h2>
                <span class="badge brand plain">{{ $submissions->count() }} ta javob</span>
            </div>
            @if ($submissions->isEmpty())
                <div class="empty">
                    <div class="empty-ico"><x-icon name="file-text" size="22" /></div>
                    <div class="muted">Bu vazifa hali topshirilmagan</div>
                </div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>O'quvchi</th><th>Javob</th><th>Holat</th><th>Ball (maks {{ (float) $submissions->first()->max_score }})</th></tr></thead>
                        <tbody>
                        @foreach ($submissions as $s)
                            @php [$stTone, $stLabel] = $subLabels[$s->status] ?? ['blue', $s->status]; @endphp
                            <tr>
                                <td><b>{{ $names[$s->student_id] ?? '—' }}</b></td>
                                <td style="max-width:340px">{{ \Illuminate\Support\Str::limit($s->text ?: '(fayl)', 120) }}</td>
                                <td><span class="badge {{ $stTone }}">{{ $stLabel }}</span></td>
                                <td>
                                    <form method="post" action="{{ $base }}/submissions/{{ $s->id }}/grade" class="row" style="align-items:center">
                                        @csrf
                                        <input type="number" name="score" min="0" step="0.5" placeholder="Ball" style="width:92px;margin-top:0" required>
                                        <button class="btn soft sm" type="submit">Baholash</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
@endif
@endsection
