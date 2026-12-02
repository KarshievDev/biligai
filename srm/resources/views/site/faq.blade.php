@extends('site.layout')
@section('title', 'Savol va javoblar — BiligAI')
@section('content')
@php
    $trial = \App\Services\BillingService::TRIAL_DAYS;
    $groups = [
        'Umumiy' => [
            ["BiligAI nima?", "O'quv markazlarini boshqarish, dars paytida telefon fokus rejimi va onlayn kurslarni birlashtirgan ta'lim platformasi."],
            ["Mobil ilova bormi?", "Android va iOS uchun ilova ishlab chiqilmoqda va hozir sinov bosqichida. Veb-panel brauzerda ishlaydi."],
        ],
        "O'quv markazlari" => [
            ["Sinov paytida nimalar cheklangan?", "Hech narsa. {$trial} kun davomida hamma imkoniyat ochiq, karta so'ralmaydi."],
            ["Obuna tugasa ma'lumotlarim yo'qoladimi?", "Yo'q. Direktor to'lov sahifasiga kira oladi, qolganlar vaqtincha kira olmaydi. To'lovdan keyin hammasi ochiladi."],
            ["Ma'lumotlar xavfsizmi?", "Har bir markazning ma'lumoti boshqalardan ajratilgan, fayllar faqat ruxsati borlarga ochiq."],
        ],
        "O'quvchi va ota-onalar" => [
            ["O'quv markazida o'qimasam ham ro'yxatdan o'ta olamanmi?", "Ha. Mobil ilovada o'quvchi sifatida ro'yxatdan o'tib, katalogdagi kurslarni o'rganasiz."],
            ["Ikki-uch markazda o'qiyman, nima qilaman?", "Darsxonam bo'limida har bir markaz hisobingizni telefon va parol bilan ulaysiz."],
            ["Telefonim qulflanib qoladimi?", "Yo'q. Dars tugashi yoki muddat o'tishi bilan u o'zi ochiladi, favqulodda qo'ng'iroqlar doim mavjud."],
        ],
        "O'qituvchilar va kurslar" => [
            ["Mustaqil o'qituvchi qanday qo'shiladi?", "Ariza yuboradi, platforma administratori tasdiqlagach hisobi faollashadi."],
            ["Kursni pullik qilsam bo'ladimi?", "Ha, narxni muallif belgilaydi. Haqiqiy onlayn to'lov hali ulanmagan, hozir sinov rejimida."],
            ["Keyingi darsga qanday o'tiladi?", "Joriy darsning topshiriqlaridan belgilangan foizni olish kerak."],
        ],
    ];
@endphp
<section class="phead">
    <div class="wrap">
        <div class="kicker"><i></i> Savollar</div>
        <h1>Odatda so'rashadi.</h1>
    </div>
</section>
@foreach ($groups as $name => $items)
<section class="sec tight {{ $loop->even ? 'alt' : '' }}">
    <div class="wrap">
        <h2>{{ $name }}</h2>
        <div class="faq">
            @foreach ($items as [$q, $a])<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach
        </div>
    </div>
</section>
@endforeach
@endsection
