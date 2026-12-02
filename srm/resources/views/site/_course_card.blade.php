<a class="course" href="/kurslar/{{ $c['id'] }}">
    <div class="tags">
        <span class="tag price {{ $c['isFree'] ? 'free' : '' }}">{{ $c['isFree'] ? 'Bepul' : number_format($c['price'], 0, '', ' ')." so'm" }}</span>
        @if ($c['category'])<span class="tag">{{ $c['category']['name'] }}</span>@endif
    </div>
    <h3>{{ $c['title'] }}</h3>
    @if ($c['summary'])<p>{{ $c['summary'] }}</p>@endif
    <div class="meta">{{ $c['provider']['name'] }} · {{ $c['lessonsCount'] }} dars · {{ number_format($c['studentsCount'], 0, '', ' ') }} o'quvchi</div>
</a>
