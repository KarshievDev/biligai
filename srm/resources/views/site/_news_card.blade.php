@php $big = $big ?? false; @endphp
<a class="news-card {{ $big ? 'lead-news' : '' }}" href="/yangiliklar/{{ $n['slug'] }}">
    @if ($big)
        <div class="side">
            <div class="when"><span class="tag price">{{ $n['tag'] }}</span><time datetime="{{ $n['date'] }}">{{ \App\Support\SiteNews::date($n['date']) }}</time></div>
            <h3>{{ $n['title'] }}</h3>
        </div>
        <div class="side"><p>{{ $n['summary'] }}</p><b>Batafsil o'qish →</b></div>
    @else
        <div class="when"><span class="tag">{{ $n['tag'] }}</span><time datetime="{{ $n['date'] }}">{{ \App\Support\SiteNews::date($n['date']) }}</time></div>
        <h3>{{ $n['title'] }}</h3>
        <p>{{ $n['summary'] }}</p>
        <b>Batafsil →</b>
    @endif
</a>
