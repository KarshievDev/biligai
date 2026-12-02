<?php

namespace App\Support;

/**
 * Saytdagi yangiliklar. Yangi yangilik qo'shish: ro'yxat BOSHIGA bitta element yozing.
 * Faqat haqiqatan bo'lgan o'zgarishlar yoziladi.
 */
final class SiteNews
{
    private const MONTHS = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];

    /** @return array<int, array{slug:string,date:string,tag:string,title:string,summary:string,body:string[]}> eng yangisi birinchi */
    public static function all(): array
    {
        return [
            [
                'slug' => 'yangi-nom-biligai', 'date' => '2026-12-02', 'tag' => 'Loyiha',
                'title' => 'Loyihamiz yangi nom oldi: BiligAI',
                'summary' => "«Bilig» qadimgi turkchada «bilim» degani. Nom bilan birga yangi logo ham paydo bo'ldi.",
                'body' => [
                    "«Bilig» so'zi Yusuf Xos Hojibning «Qutadg'u bilig» asaridan tanish. U qadimgi turkchada bilimni anglatadi.",
                    "Yangi logoda ochiq kitob va uning ustidagi yulduzcha tasvirlangan. Veb-sayt, boshqaruv paneli va mobil ilova yangi nomga o'tdi.",
                ],
            ],
            [
                'slug' => 'talim-ekotizimi', 'date' => '2026-12-02', 'tag' => 'Platforma',
                'title' => "BiligAI endi ta'lim ekotizimi: ochiq kurslar katalogi ishga tushdi",
                'summary' => "O'quv markazida o'qimaydigan odam ham ro'yxatdan o'tib, kurs tanlab, o'z darajasidan o'rganishi mumkin.",
                'body' => [
                    "BiligAI o'quv markazlarini boshqarish tizimi sifatida boshlangan edi. Endi unga ochiq kurslar katalogi qo'shildi: o'quv markazlari va mustaqil o'qituvchilar bepul yoki pullik kurs joylashi mumkin.",
                    "Kursga yozilgan o'quvchi daraja aniqlash testini ishlaydi. Darslar darajasiga mos ochiladi va keyingi darsga o'tish uchun topshiriqni bajarish kerak.",
                    "Pullik kurslar uchun onlayn to'lov hozircha sinov rejimida ishlaydi.",
                ],
            ],
            [
                'slug' => 'oqituvchi-arizalari', 'date' => '2026-12-02', 'tag' => "O'qituvchilar",
                'title' => "Mustaqil o'qituvchilar uchun ariza qabul qilinmoqda",
                'summary' => "Markazga bog'lanmagan o'qituvchi ariza yuboradi va tasdiqlangach o'z kursini yaratadi.",
                'body' => [
                    "Arizada ism, mutaxassislik va tajriba ko'rsatiladi. Platforma administratori arizani ko'rib chiqadi.",
                    "Tasdiqlangan o'qituvchi veb-panelda darslar, topshiriqlar va daraja testini yaratadi, narxni o'zi belgilaydi.",
                ],
            ],
            [
                'slug' => 'darsxonam', 'date' => '2026-12-02', 'tag' => "O'quvchilar",
                'title' => "Darsxonam: bir nechta markazdagi darslar bitta joyda",
                'summary' => "Ikki-uch o'quv markazida o'qiydiganlar har birining hisobini ulab, bitta ilovadan kuzatadi.",
                'body' => [
                    "Darsxonam bo'limida markazdagi o'quvchi hisobingizni telefon va parol bilan ulaysiz.",
                    "Shundan so'ng o'sha markazning jadvali, uyga vazifalari va baholariga bir bosishda o'tasiz. Mustaqil yozilgan kurslaringiz ham shu yerda turadi.",
                    "Mobil ilova hozir sinov bosqichida.",
                ],
            ],
            [
                'slug' => 'mobil-ilova-yangilandi', 'date' => '2026-12-02', 'tag' => 'Mobil ilova',
                'title' => 'Mobil ilova yangilandi',
                'summary' => "Yuklanish ko'rsatkichlari, yangilangan ko'rinish va o'zbekcha matnlar.",
                'body' => [
                    "Ro'yxatlar yuklanayotganda endi ko'rsatkich chiqadi, kurslar ro'yxati tezroq ishlaydi.",
                    "Texnik atamalar o'zbekchaga almashtirildi. Ilova hozir sinov bosqichida.",
                ],
            ],
        ];
    }

    public static function latest(int $n): array
    {
        return array_slice(self::all(), 0, $n);
    }

    public static function find(string $slug): ?array
    {
        foreach (self::all() as $item) {
            if ($item['slug'] === $slug) {
                return $item;
            }
        }
        return null;
    }

    public static function date(string $ymd): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $ymd));
        return $d.'-'.self::MONTHS[$m - 1].', '.$y;
    }
}
