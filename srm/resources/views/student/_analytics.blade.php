@use('App\Support\Fmt')
@php
    $rank = $a['centerRank'];
    $exams = $a['exams'];
    $mastery = $a['mastery'];
    $att = $mastery['attendance'];
    $attC = $att['counts'] ?? [];
    $examUrlPrefix = $examUrlPrefix ?? (($canOpenExam ?? false) ? '/student/exams' : null);
    $barTone = fn (?float $p) => $p === null ? '' : ($p >= 80 ? 'green' : ($p >= 55 ? 'warn' : 'danger'));
    $badgeTone = fn (?float $p) => $p === null ? '' : ($p >= 80 ? 'green' : ($p >= 55 ? 'amber' : 'red'));
@endphp

<div class="grid g4" style="margin-bottom:20px">
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Markazdagi reyting</span>
            <span class="kpi-ico amber"><x-icon name="award" size="19" /></span>
        </div>
        <div class="stat">
            @if ($rank['rank'] !== null)
                #{{ $rank['rank'] }}<span style="font-size:18px;font-weight:600;color:var(--muted)"> / {{ $rank['rankedTotal'] }}</span>
            @else
                —
            @endif
        </div>
        <div class="kpi-foot" style="justify-content:space-between;flex-wrap:wrap;gap:6px">
            @if ($rank['rank'] !== null)
                <span class="badge brand plain">Top {{ $rank['topPercent'] }}%</span>
                <span class="num">{{ $rank['score'] }}% (o'rt: {{ $rank['centerAvg'] }}%)</span>
            @else
                <span>{{ $rank['centerTotal'] }} ta faol o'quvchi</span>
            @endif
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Umumiy o'zlashtirish</span>
            <span class="kpi-ico green"><x-icon name="sparkles" size="19" /></span>
        </div>
        <div class="stat">{{ $mastery['overallPercent'] !== null ? $mastery['overallPercent'].'%' : '—' }}</div>
        <div class="kpi-foot" style="justify-content:space-between;gap:6px">
            <span class="badge {{ $mastery['level']['tone'] ?: 'plain' }}">{{ $mastery['level']['label'] }}</span>
            @if ($mastery['gradesAvg'] !== null)
                <span class="num">Baholar: {{ $mastery['gradesAvg'] }}%</span>
            @endif
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Imtihonlar o'rtachasi</span>
            <span class="kpi-ico blue"><x-icon name="clipboard" size="19" /></span>
        </div>
        <div class="stat">{{ $exams['avgPercent'] !== null ? $exams['avgPercent'].'%' : '—' }}</div>
        <div class="kpi-foot" style="justify-content:space-between;gap:6px">
            <span>{{ $exams['count'] }} ta imtihon</span>
            @if ($exams['totalQuestions'] > 0)
                <span class="num">{{ $exams['totalCorrect'] }}/{{ $exams['totalQuestions'] }} to'g'ri</span>
            @endif
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Davomat</span>
            <span class="kpi-ico green"><x-icon name="check-circle" size="19" /></span>
        </div>
        <div class="stat">{{ $att['percent'] !== null ? $att['percent'].'%' : '—' }}</div>
        <div class="kpi-foot">
            <span class="num">{{ $attC['PRESENT'] ?? 0 }} keldi · {{ $attC['LATE'] ?? 0 }} kechikdi · {{ $attC['ABSENT'] ?? 0 }} qoldi</span>
        </div>
    </div>
</div>

<div class="grid g2" style="margin-bottom:20px">
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="alert" size="18" /> Qayta o'zlashtirish kerak bo'lgan mavzular</h2>
            @if (count($a['weakTopics']) > 0)
                <span class="badge red plain">{{ count($a['weakTopics']) }} ta mavzu</span>
            @endif
        </div>
        @if ($exams['count'] === 0)
            <div class="empty" style="padding:20px 10px">
                <div class="muted">Hali topshirilgan imtihonlar yo'q. Ilk imtihondan so'ng qaysi mavzularda ko'proq xato qilingani shu yerda ko'rinadi.</div>
            </div>
        @elseif (empty($a['weakTopics']))
            <div class="empty" style="padding:20px 10px">
                <div class="empty-ico" style="color:var(--green)"><x-icon name="check-circle" size="22" /></div>
                <div><b>Ajoyib natija!</b></div>
                <div class="muted">Oxirgi imtihonlarda 70% dan past o'zlashtirilgan mavzu aniqlanmadi.</div>
            </div>
        @else
            <p class="muted" style="margin:0 0 12px;font-size:13px">Imtihon javoblari asosida xato ulushi yuqori bo'lgan mavzular (avval eng ko'p xato qilinganlari):</p>
            <div style="display:grid;gap:12px">
                @foreach (array_slice($a['weakTopics'], 0, 8) as $t)
                    <div style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--bg-subtle)">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap">
                            <div>
                                <div style="font-weight:700">{{ $t->topic }}</div>
                                <div class="muted" style="font-size:12.5px">{{ $t->subject }} · <b style="color:var(--text)">{{ $t->wrong }} ta xato</b> / {{ $t->total }} ta savol</div>
                            </div>
                            <span class="badge {{ $t->tone }} num">{{ $t->accuracy }}% to'g'ri</span>
                        </div>
                        <div class="bar {{ $t->tone === 'red' ? 'danger' : 'warn' }}" style="margin:8px 0 6px"><i style="width:{{ $t->accuracy }}%"></i></div>
                        <div class="muted" style="font-size:12.5px">{{ $t->advice }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        @if (!empty($a['strongTopics']))
            <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line-soft)">
                <div style="font-weight:700;font-size:13px;margin-bottom:8px">Yaxshi o'zlashtirilgan mavzular</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px">
                    @foreach (array_slice($a['strongTopics'], 0, 8) as $st)
                        <span class="badge green plain num">{{ $st->topic }} · {{ $st->accuracy }}%</span>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="card flush">
        <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center">
            <h2 style="margin:0"><x-icon name="book" size="18" /> Fanlar bo'yicha o'zlashtirish</h2>
            @if ($exams['bestPercent'] !== null)
                <span class="badge green plain num">Eng yuqori imtihon: {{ $exams['bestPercent'] }}%</span>
            @endif
        </div>
        @if (empty($mastery['subjects']))
            <div class="empty"><div class="muted">Fan va baho ma'lumotlari hali yo'q</div></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Fan / Guruh</th><th>Imtihon</th><th>Baho</th><th>Davomat</th><th>O'zlashtirish</th></tr></thead>
                    <tbody>
                    @foreach ($mastery['subjects'] as $s)
                        <tr>
                            <td>
                                <b>{{ $s->subject }}</b>
                                <div class="muted" style="font-size:12px">{{ $s->group_name }}</div>
                            </td>
                            <td class="num">{{ $s->examAvg !== null ? $s->examAvg.'%' : '—' }}</td>
                            <td class="num">{{ $s->otherAvg !== null ? $s->otherAvg.'%' : '—' }}</td>
                            <td class="num">{{ $s->attendance !== null ? $s->attendance.'%' : '—' }}</td>
                            <td style="min-width:140px">
                                @if ($s->overall !== null)
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px">
                                        <b class="num">{{ $s->overall }}%</b>
                                        <span class="badge {{ $s->tone }} plain">{{ $s->level }}</span>
                                    </div>
                                    <div class="bar {{ $barTone($s->overall) }}"><i style="width:{{ $s->overall }}%"></i></div>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<div class="card flush" style="margin-bottom:20px">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h2 style="margin:0"><x-icon name="award" size="18" /> Avvalgi imtihonlar natijalari</h2>
        <span class="badge plain num">{{ $exams['count'] }} ta topshirilgan imtihon</span>
    </div>
    @if (empty($exams['rows']))
        <div class="empty"><div class="muted">Hali topshirilgan imtihonlar yo'q</div></div>
    @else
        <div class="table-wrap" style="max-height:420px;overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Sana</th>
                        <th>Imtihon</th>
                        <th>To'g'ri javob</th>
                        <th>Ball</th>
                        <th>Natija</th>
                        @if ($examUrlPrefix)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                @foreach ($exams['rows'] as $er)
                    <tr>
                        <td class="num muted" style="white-space:nowrap">{{ Fmt::dt($er->submitted_at) }}</td>
                        <td>
                            <b>{{ $er->title }}</b>
                            <div class="muted" style="font-size:12px">{{ $er->subject }} · {{ $er->group_name }}@if ($er->topics) · {{ $er->topics }}@endif</div>
                        </td>
                        <td class="num">{{ $er->correct_count }} / {{ $er->total_count }}</td>
                        <td class="num"><b>{{ $er->score + 0 }}</b> <span class="muted">/ {{ (int) $er->max_score }}</span></td>
                        <td><span class="badge {{ $badgeTone($er->percent) }} num">{{ $er->percent }}%</span></td>
                        @if ($examUrlPrefix)
                            <td style="text-align:right"><a class="btn ghost sm" href="{{ $examUrlPrefix }}/{{ $er->exam_id }}">Batafsil</a></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
