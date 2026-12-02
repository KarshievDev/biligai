@extends('site.layout')
@section('content')
@php
    // Lavhadagi QR: ko'rinish uchun tasodifiy (deterministik) katakchalar, 3 ta burchak belgisi bilan
    mt_srand(11);
    $n = 25; $cells = [];
    $inFinder = fn ($x, $y) => ($x < 7 && $y < 7) || ($x >= $n - 7 && $y < 7) || ($x < 7 && $y >= $n - 7);
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if (!$inFinder($x, $y) && mt_rand(0, 100) < 48) $cells[] = [$x, $y];
    $trial = \App\Services\BillingService::TRIAL_DAYS;
@endphp

<section class="hero">
    <div class="wrap">
        <div>
            <div class="kicker"><i></i> Ta'lim ekotizimi</div>
            <h1>O'qish, o'qitish va boshqarish — <em>bitta platformada</em>.</h1>
            <p class="lead">BiligAI o'quv markazlari, o'quvchilar, o'qituvchilar va ota-onalarni birlashtiradi: dars jadvali va davomatdan tortib ochiq onlayn kurslargacha.</p>
            <div class="cta">
                <a class="btn acc" href="/register">{{ $trial }} kun bepul sinab ko'ring <span aria-hidden="true">→</span></a>
                <a class="btn line" href="/kurslar">Kurslarni ko'rish</a>
            </div>
            <p class="fine">Karta so'ramaymiz. Sinov tugagach o'zingiz tarif tanlaysiz.</p>
        </div>

        <div class="stage" aria-hidden="true">
            <div class="mock m-teacher">
                <div class="m-head"><span>Matematika-1 <small>· 09:00–11:00</small></span><span class="live">JONLI</span></div>
                <div class="m-body">
                    <div>
                        <div class="qr"><svg viewBox="0 0 {{ $n }} {{ $n }}" shape-rendering="crispEdges">
                            @foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy])
                                <rect x="{{ $fx }}" y="{{ $fy }}" width="7" height="7" fill="#111"/><rect x="{{ $fx + 1 }}" y="{{ $fy + 1 }}" width="5" height="5" fill="#fff"/><rect x="{{ $fx + 2 }}" y="{{ $fy + 2 }}" width="3" height="3" fill="#111"/>
                            @endforeach
                            @foreach ($cells as [$cx, $cy])<rect x="{{ $cx }}" y="{{ $cy }}" width="1" height="1" fill="#111"/>@endforeach
                        </svg></div>
                        <div class="qr-bar"><i></i></div>
                    </div>
                    <div class="stu">
                        <div><span>Karimova Madina</span><span class="dot g">keldi</span></div>
                        <div><span>Rahimov Jasur</span><span class="dot g">keldi</span></div>
                        <div><span>Nazarov Sardor</span><span class="dot a">kechikdi</span></div>
                        <div><span>Yusupova Malika</span><span class="dot g">keldi</span></div>
                        <div><span>Alimov Bobur</span><span class="dot r">kutilmoqda</span></div>
                        <div><span>Qodirova Sevara</span><span class="dot g">keldi</span></div>
                    </div>
                </div>
            </div>

            <div class="mock m-phone">
                <div class="st"><span>09:42</span><span>BiligAI</span></div>
                <div class="big">1:17:40</div>
                <div class="sub">dars tugashigacha</div>
                <div class="lockrow">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span>Dars davom etmoqda. Telefon fokus rejimida.</span>
                </div>
                <div class="left">Matematika-1 · 101-xona</div>
                <div class="bar"><i></i></div>
                <div class="sos">Favqulodda qo'ng'iroq 101 · 102 · 103</div>
            </div>

        </div>
    </div>
</section>

<section class="sec" id="loyiha">
    <div class="wrap about">
        <div>
            <div class="eyebrow">Loyiha haqida</div>
            <h2>Ta'lim jarayonidagi hamma bir-birini ko'radigan tizim.</h2>
            <div class="text" style="margin-top:22px">
                <p>O'quv markazida davomat daftarda, jadval alohida faylda, ota-ona bilan aloqa esa telefon qo'ng'irog'ida qoladi. Dars paytida o'quvchining diqqati telefonga ketadi. BiligAI shu muammolarni bitta tizimda hal qilish uchun yaratilmoqda.</p>
                <p>Endi u faqat markazlar uchun emas: markazda o'qimaydigan odam ham kurs topib o'rganadi, mustaqil o'qituvchi esa o'z kursini taklif qiladi.</p>
            </div>
        </div>
        <div class="points">
            <div>@include('site._icon', ['name' => 'building'])<span><b>Tartibli boshqaruv</b><span>Jadval, davomat, imtihon, vazifa va baholar bir joyda.</span></span></div>
            <div>@include('site._icon', ['name' => 'target'])<span><b>Darajaga mos o'rganish</b><span>Test darajani aniqlaydi, darslar bosqichma-bosqich ochiladi.</span></span></div>
            <div>@include('site._icon', ['name' => 'eye'])<span><b>Ota-ona uchun shaffoflik</b><span>Farzandning davomati va natijalari doim ko'rinib turadi.</span></span></div>
            <div>@include('site._icon', ['name' => 'shield'])<span><b>Halollik va xavfsizlik</b><span>Telefon o'zi ochiladi; himoya darajasi yashirilmaydi.</span></span></div>
        </div>
    </div>
</section>

<section class="sec alt" id="yangiliklar">
    <div class="wrap">
        <div class="row-head">
            <div><div class="eyebrow">Yangiliklar</div><h2>Platformada nima yangi</h2></div>
            <a class="btn line sm" href="/yangiliklar">Barcha yangiliklar →</a>
        </div>
        <div class="news">
            @foreach ($news as $n)
                @include('site._news_card', ['n' => $n, 'big' => $loop->first])
            @endforeach
        </div>
    </div>
</section>

<section class="sec tight">
    <div class="wrap">
        <div class="eyebrow">Bitta platforma, to'rt xil foydalanuvchi</div>
        <h2>Siz kimsiz?</h2>
        <div class="cards">
            <a class="card-f" href="/markazlar">@include('site._icon', ['name' => 'building'])<h3>O'quv markazi</h3><p>Jadval, davomat, imtihon, boshqaruv va onlayn kurs sotish.</p><b>Batafsil →</b></a>
            <a class="card-f" href="/oquvchilar">@include('site._icon', ['name' => 'cap'])<h3>O'quvchi</h3><p>Darajangizga mos kurslar va barcha markaz darslari Darsxonamda.</p><b>Batafsil →</b></a>
            <a class="card-f" href="/oqituvchilar">@include('site._icon', ['name' => 'edit'])<h3>O'qituvchi</h3><p>Mustaqil kurs yarating yoki markazda darslarni boshqaring.</p><b>Batafsil →</b></a>
            <a class="card-f" href="/ota-onalar">@include('site._icon', ['name' => 'users'])<h3>Ota-ona</h3><p>Davomat, baho, vazifa va telefon holatini kuzating.</p><b>Batafsil →</b></a>
        </div>
    </div>
</section>

@if (!empty($courses))
<section class="sec tight alt">
    <div class="wrap">
        <div class="eyebrow">Ochiq katalog</div>
        <h2>Ommabop kurslar</h2>
        <div class="courses">@foreach ($courses as $c) @include('site._course_card', ['c' => $c]) @endforeach</div>
        <p class="more"><a class="btn line" href="/kurslar">Barcha kurslar →</a></p>
    </div>
</section>
@endif

<section class="sec" id="dars">
    <div class="wrap day">
        <div>
            <div class="eyebrow">Bir dars, boshidan oxirigacha</div>
            <h2>Ustoz hech narsani qo'lda yozmaydi.</h2>
            <p class="intro">Eng ko'p vaqt olgan ish — davomat va ota-onalarga javob berish. Dars kuni shunday o'tadi:</p>
        </div>
        <div class="tl">
            <div class="it"><time>09:00</time><div><h3>Ustoz darsni boshlaydi</h3><p>Sinfning rasmini oladi (faqat jonli kameradan), ekranda QR chiqadi. Vaqt serverniki, telefon soatini o'zgartirib aldab bo'lmaydi.</p></div></div>
            <div class="it"><time>09:03</time><div><h3>O'quvchilar skanerlaydi</h3><p>Davomat yoziladi, telefon fokus rejimiga o'tadi. Kech kelganlar «kechikdi» deb belgilanadi, kelmaganlar o'zi «yo'q» bo'lib qoladi.</p></div></div>
            <div class="it"><time>09:40</time><div><h3>Ota-ona ko'radi</h3><p>Farzandi darsga kelgani, davomati va baholari ota-onaning telefonida. Qo'ng'iroq qilib so'rash shart emas.</p></div></div>
            <div class="it"><time>11:00</time><div><h3>Dars tugadi, telefonlar ochildi</h3><p>Ustoz tugmani bosmasa ham. Telefon hech qachon abadiy qulflanib qolmaydi — bu tizimning eng birinchi qoidasi.</p></div></div>
        </div>
    </div>
</section>

<section class="sec alt" id="imkoniyat">
    <div class="wrap">
        <div class="eyebrow">Nimalar bor</div>
        <h2>Markazni boshqarish uchun kerak bo'lganlar, ortiqchasi yo'q.</h2>
        <div class="feats">
            <div class="feat">
                <div><h3>Jadval va xonalar</h3><p>Haftaning kunlarini belgilaysiz — darslar o'zi yaratiladi. Ustoz yoki xona band bo'lsa, tizim saqlashdan oldin ogohlantiradi. Xonani bossangiz, soat nechada nima dars borligini ko'rasiz.</p></div>
                <div class="vis">
                    <div class="r"><b>Du · 09:00–11:00</b><span>Matematika-1</span></div>
                    <div class="r"><b>Cho · 09:00–11:00</b><span>Matematika-1</span></div>
                    <div class="r"><b>Ju · 09:00–11:00</b><span>Matematika-1</span></div>
                    <div class="warn">To'qnashuv: Dushanba 10:00, «Fizika-1» (xona band)</div>
                </div>
            </div>
            <div class="feat">
                <div><h3>Imtihon, qog'ozsiz</h3><p>Ustoz savollarni oddiy matn qilib yuklaydi. O'quvchi belgilangan vaqtda platformada yechadi, javoblar saqlanib boradi, ball jurnalga o'zi tushadi. To'g'ri javoblar o'quvchiga hech qachon yuborilmaydi.</p></div>
                <div class="vis">
                    <div class="tm"><span>3 / 10 savol</span><span>01:42:10 qoldi</span></div>
                    <div class="q">log₂ 8 nechiga teng?</div>
                    <div class="opt"><i></i>2</div><div class="opt on"><i></i>3</div><div class="opt"><i></i>4</div>
                </div>
            </div>
            <div class="feat">
                <div><h3>Ota-onalar uchun oyna</h3><p>Davomat, baholar, uyga vazifa, imtihon sanasi. Bolasining telefoniga yangi kontakt qo'shilsa, ota-ona tasdiqlamaguncha u ishlamaydi.</p></div>
                <div class="vis">
                    <div class="r"><b>Madina darsda</b><span>09:03 dan</span></div>
                    <div class="r"><b>Matematika · 9/10</b><span>kecha</span></div>
                    <div class="r"><b>Nazorat ishi</b><span>yakshanba, 10:00</span></div>
                </div>
            </div>
        </div>
        <p class="more"><a class="btn" href="/imkoniyatlar">Barcha imkoniyatlarni ko'rish →</a></p>
    </div>
</section>

<section class="sec">
    <div class="wrap honest">
        <blockquote>Shaxsiy telefonni to'liq bloklashni hech bir ilova kafolatlay olmaydi. Biz buni yashirmaymiz.</blockquote>
        <div>
            <p class="intro" style="margin:0 0 20px">Android va iOS buni cheklaydi, shuning uchun himoya darajasi qurilmaga bog'liq. Panelda har bir telefonning haqiqiy darajasi ko'rinib turadi:</p>
            <div class="lvl">
                <div><strong>To'liq</strong><span>Markaz bergan yoki boshqariladigan qurilma <em>(Device Owner, MDM)</em></span></div>
                <div><strong>Qisman</strong><span>Shaxsiy telefon: ilova ochilishini cheklaydi <em>(Accessibility, Screen Time)</em></span></div>
                <div><strong>Yo'q</strong><span>Ruxsat berilmagan telefon: faqat davomat yoziladi</span></div>
            </div>
        </div>
    </div>
</section>

<section class="sec alt" id="tarif">
    <div class="wrap">
        <div class="eyebrow">Tariflar</div>
        <h2>O'quvchilar soniga qarab to'laysiz.</h2>
        <p class="intro">Hammasi hamma tarifda bor, farqi faqat o'quvchi limitida. Narxlar oyiga, so'mda.</p>
        @include('site._plans')
    </div>
</section>

<section class="sec" id="savol">
    <div class="wrap">
        <div class="eyebrow">Savollar</div>
        <h2>Odatda so'rashadi.</h2>
        <div class="faq">
            <details><summary>Sinov paytida nimalar cheklangan?</summary><p>Hech narsa. {{ $trial }} kun davomida hamma imkoniyat ochiq, karta so'ralmaydi. Sinov tugagach tarif tanlaysiz yoki to'xtaysiz.</p></details>
            <details><summary>Obuna tugasa ma'lumotlarim yo'qoladimi?</summary><p>Yo'q. Direktor faqat to'lov sahifasiga kira oladi, qolganlar vaqtincha kira olmaydi. To'lov qilingach hammasi avvalgidek ochiladi.</p></details>
            <details><summary>O'quvchilar ilovani o'rnatishi shartmi?</summary><p>Imtihon va natijalar uchun brauzer yetarli. Dars paytida telefon fokus rejimi uchun esa mobil ilova kerak bo'ladi.</p></details>
            <details><summary>Ma'lumotlar xavfsizmi?</summary><p>Har bir markazning ma'lumoti boshqalardan ajratilgan. Dars rasmlari faqat ruxsati bor xodimlarga ochiq, o'quvchining qo'shimcha kontaktlari esa shifrlangan holda saqlanadi.</p></details>
                    </div>

        <p class="more"><a class="link" href="/savollar">Barcha savol va javoblar →</a></p>

        <div class="final">
            <div>
                <h2>Keyingi darsni <em>tinch</em> o'tkazing.</h2>
                <p>Bir daqiqada markaz oching, ustozlarni qo'shing va birinchi darsni boshlang.</p>
            </div>
            <a class="btn" href="/register">Bepul boshlash →</a>
        </div>
    </div>
</section>
@endsection
