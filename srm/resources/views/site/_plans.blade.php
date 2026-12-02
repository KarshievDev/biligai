@php $trial = \App\Services\BillingService::TRIAL_DAYS; @endphp
<div class="plans">
    @foreach ($plans as $p)
        @php $hot = $p->code === 'standard'; @endphp
        <div class="plan {{ $hot ? 'hot' : '' }}">
            @if ($hot)<div class="rec" aria-hidden="true"><svg viewBox="0 0 34 30"><path d="M3 4c9-2 19 3 24 20M21 18l7 7 3-10"/></svg>ko'pchilik shuni oladi</div>@endif
            <h3>{{ $p->name }}</h3>
            <div class="lim">{{ $p->student_limit ? $p->student_limit." tagacha o'quvchi" : "O'quvchi soni cheksiz" }}</div>
            <div class="price">{{ number_format((int) $p->price_month, 0, '', ' ') }}<small>so'm / oy</small></div>
            <ul>@foreach ($p->features as $f)<li>{{ $f }}</li>@endforeach</ul>
            <a class="btn" href="/register?plan={{ $p->id }}">{{ $trial }} kun bepul</a>
        </div>
    @endforeach
</div>
<p class="disc"><b>Oldindan to'lasangiz arzonroq:</b> 3 oyga −5%, 6 oyga −10%, 12 oyga −15%. Onlayn to'lov (Click, Payme) hozir sinov rejimida.</p>
