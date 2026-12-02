<?php

namespace App\Support;

/**
 * Ommaviy sayt sahifalari matni. Faqat tizimda haqiqatan bor imkoniyatlar yoziladi;
 * hali to'liq bo'lmaganlari "tez orada" / "sinov bosqichida" deb halol belgilanadi.
 *
 * Sahifa: title, desc, kicker, h1, lead, cta [[matn, havola]], groups [[sarlavha, izoh, [[belgi, nom, matn]]]], steps (ixtiyoriy).
 */
final class SiteContent
{
    public static function slugs(): array
    {
        return array_keys(self::pages());
    }

    public static function page(string $slug): array
    {
        return self::pages()[$slug];
    }

    private static function pages(): array
    {
        return [
            'imkoniyatlar' => [
                'title' => 'Barcha imkoniyatlar — BiligAI',
                'desc' => "BiligAI ta'lim platformasining barcha imkoniyatlari: davomat, jadval, imtihon, chat, onlayn kurslar, ota-ona nazorati va telefon fokus rejimi.",
                'kicker' => 'Barcha imkoniyatlar',
                'h1' => "Ta'limning butun kuni bitta joyda.",
                'lead' => "O'quv markazini boshqarishdan tortib onlayn kurs o'rganishgacha. Quyida tizimda hozir mavjud bo'lgan hamma narsa.",
                'cta' => [["Markaz ochish", '/register'], ["Kurslarni ko'rish", '/kurslar']],
                'groups' => [
                    ['Dars va davomat', "Dars boshlanishidan tugashigacha.", [
                        ['camera', 'Jonli rasm bilan boshlash', "Ustoz darsni faqat jonli kameradan olingan rasm bilan boshlaydi, vaqt serverniki."],
                        ['qr', 'Yangilanadigan QR davomat', "QR kod har 20 soniyada almashadi, skrinshot bilan aldab bo'lmaydi."],
                        ['check', 'Davomat jurnali', "Keldi, kechikdi, kelmadi holatlari; ustoz qo'lda ham o'zgartira oladi."],
                        ['pulse', 'Jonli kuzatuv', "Kim skanerlagani va telefon holati dars davomida ko'rinib turadi."],
                    ]],
                    ['Telefon fokus rejimi', "Dars paytida chalg'itmaslik uchun.", [
                        ['lock', 'Fokus rejimi', "QR skanerlangach telefon fokus rejimiga o'tadi. Himoya darajasi qurilmaga bog'liq."],
                        ['clock', 'Avtomatik ochilish', "Dars tugasa yoki belgilangan muddat o'tsa telefon o'zi ochiladi."],
                        ['phone', "Favqulodda qo'ng'iroqlar", "101, 102, 103 va ota-ona tasdiqlagan raqamlar ochiq qoladi."],
                        ['key', 'Oflayn ochish kodi', "Internet bo'lmasa ham ustoz yoki ota-ona bergan kod bilan ochiladi."],
                    ]],
                    ["O'quv jarayoni", "Reja, vazifa, baho va imtihon.", [
                        ['calendar', 'Jadval va xonalar', "Darslar avtomatik yaratiladi, ustoz va xona to'qnashuvi oldindan ko'rsatiladi."],
                        ['list', 'Ish reja', "Guruh mavzulari va qaysi biri o'tilgani."],
                        ['edit', 'Uyga vazifa', "Matn yoki fayl topshirish, ustoz tekshirib baholaydi."],
                        ['award', 'Baholar', "Faollik, uyga vazifa va imtihon baholari bitta jurnalda."],
                        ['monitor', 'Onlayn imtihon', "Savollar matndan yuklanadi, server avtomatik baholaydi, to'g'ri javoblar yuborilmaydi."],
                        ['chat', 'Guruh suhbati', "Ustoz va o'quvchilar uchun matn, rasm, video, ovozli xabar va fayl."],
                    ]],
                    ["Onlayn kurslar", "Markazda o'qimaydiganlar uchun ham.", [
                        ['search', 'Katalog va qidiruv', "Yo'nalish, narx, daraja bo'yicha filtr."],
                        ['target', 'Daraja aniqlash testi', "Boshlang'ich, o'rta yoki yuqori — darslar darajaga mos ochiladi."],
                        ['steps', "Bosqichma-bosqich darslar", "Topshiriqni bajarmaguncha keyingi dars ochilmaydi."],
                        ['card', 'Pullik va bepul kurslar', "Narxni muallif belgilaydi. Onlayn to'lov hozir sinov rejimida."],
                        ['cap', 'Darsxonam', "Bir nechta o'quv markazdagi darslar va o'z kurslaringiz bitta hisobda."],
                    ]],
                    ['Boshqaruv', "Direktor va administrator uchun.", [
                        ['users', 'Foydalanuvchilar', "O'quvchi, ustoz, ota-ona hisoblari va ota-onani farzandga bog'lash."],
                        ['mobile', 'Qurilmalar', "Har bir telefonning haqiqiy himoya darajasi."],
                        ['file', 'Harakatlar jurnali', "Muhim amallar kim va qachon bajargani bilan saqlanadi."],
                        ['swap', "Bir telefon, bir nechta markaz", "Bir odam turli markaz va rollarga bitta raqam bilan kiradi."],
                    ]],
                ],
            ],
            'markazlar' => [
                'title' => "O'quv markazlari uchun — BiligAI",
                'desc' => "O'quv markazini boshqarish: jadval, davomat, imtihon, ota-onalar paneli va onlayn kurs sotish.",
                'kicker' => "O'quv markazlari uchun",
                'h1' => "Markazingizni tartibga soling va kurslaringizni soting.",
                'lead' => "Kundalik boshqaruvni avtomatlashtiring, ota-onalarga shaffoflik bering va kurslaringizni ochiq katalogda taklif qiling.",
                'cta' => [["14 kun bepul boshlash", '/register'], ['Tariflar', '/tariflar']],
                'steps' => [
                    ["Ro'yxatdan o'ting", "Markaz nomi va telefon yetarli. 14 kunlik sinov darhol boshlanadi."],
                    ['Jamoani qo\'shing', "Ustozlar, o'quvchilar va ota-onalarni kiriting."],
                    ['Jadval tuzing', "Guruh, xona va hafta kunlarini belgilang, darslar o'zi yaratiladi."],
                    ['Kurs joylang', "Onlayn kurs yarating, bepul yoki pullik qilib nashr eting."],
                ],
                'groups' => [
                    ['Kundalik ish', null, [
                        ['calendar', 'Jadval', "To'qnashuvlarsiz dars jadvali va xona bandligi."],
                        ['check', 'Davomat', "QR orqali, qo'lda yozmasdan."],
                        ['award', 'Imtihon va baho', "Onlayn imtihon, avtomatik natija."],
                        ['mobile', 'Ota-ona bilan aloqa', "Davomat va baholar ota-onaning telefonida."],
                    ]],
                    ["Qo'shimcha daromad", null, [
                        ['book', 'Onlayn kurslar', "Dars, video havola, topshiriq va daraja testini veb-panelda yarating."],
                        ['card', 'Narx siyosati', "Har bir kursni bepul yoki pullik qiling. Onlayn to'lov hozir sinov rejimida."],
                        ['globe', 'Ochiq katalog', "Kurslaringiz markazingiz nomi bilan hammaga ko'rinadi."],
                        ['chart', "O'quvchi progressi", "Kim yozilgani va qaysi darsga yetgani."],
                    ]],
                ],
            ],
            'oquvchilar' => [
                'title' => "O'quvchilar uchun — BiligAI",
                'desc' => "Kurs tanlang, darajangizni aniqlang va bosqichma-bosqich o'rganing. O'quv markazida o'qimasangiz ham.",
                'kicker' => "O'quvchilar uchun",
                'h1' => "O'z darajangizdan boshlang.",
                'lead' => "O'quv markazida o'qisangiz ham, mustaqil o'rgansangiz ham: darslar, vazifalar va natijalar bitta ilovada. Mobil ilova hozir sinov bosqichida.",
                'cta' => [["Kurslarni ko'rish", '/kurslar']],
                'steps' => [
                    ["Ro'yxatdan o'ting", "Mobil ilovada telefon raqami bilan. Markazga bog'lanish shart emas."],
                    ['Kurs tanlang', "Qiziqqan sohangizni qidiring."],
                    ['Test ishlang', "Darajangiz aniqlanadi yoki o'zingiz tanlaysiz."],
                    ["O'rganing", "Dars, topshiriq, keyingi dars."],
                ],
                'groups' => [
                    ['Mustaqil o\'rganish', null, [
                        ['eye', 'Namuna darslar', "Sotib olishdan oldin ochiq darsni ko'ring."],
                        ['target', 'Daraja testi', "Bilganingizni takrorlamaysiz."],
                        ['bulb', 'Izohli topshiriqlar', "Topshiriqdan o'tgach to'g'ri javob va izoh ochiladi."],
                        ['chart', 'Progress', "Nechta dars qolganini ko'ring."],
                    ]],
                    ["Markazda o'qiydiganlar", null, [
                        ['cap', 'Darsxonam', "2–3 ta markaz hisobingizni ulab, hammasiga bitta joydan kiring."],
                        ['edit', 'Vazifa topshirish', "Matn yoki fayl yuboring."],
                        ['calendar', 'Jadval va imtihon', "Qachon dars, qachon imtihon."],
                        ['chat', 'Guruh suhbati', "Ustoz va guruhdoshlar bilan."],
                    ]],
                ],
            ],
            'oqituvchilar' => [
                'title' => "O'qituvchilar uchun — BiligAI",
                'desc' => "Mustaqil o'qituvchi sifatida kurs yarating va tarqating, yoki markazda darslarni qulay boshqaring.",
                'kicker' => "O'qituvchilar uchun",
                'h1' => "Bilimingizni kursga aylantiring.",
                'lead' => "Markazga bog'lanmagan holda ham ro'yxatdan o'ting. Arizangiz tasdiqlangach kurs yaratib, bepul yoki pullik taklif qilasiz.",
                'cta' => [["Ariza yuborish", '/oqituvchi-arizasi'], ['Kirish', '/login']],
                'steps' => [
                    ['Ariza yuboring', "Ismingiz, mutaxassisligingiz va tajribangiz."],
                    ['Tasdiqlanishni kuting', "Platforma administratori arizani ko'rib chiqadi."],
                    ['Kurs yarating', "Darslar, topshiriqlar va daraja testi."],
                    ['Nashr qiling', "Kursingiz ochiq katalogda paydo bo'ladi."],
                ],
                'groups' => [
                    ['Mustaqil o\'qituvchi', null, [
                        ['edit', 'Kurs muharriri', "Dars matni, video havola, tartibni o'zgartirish."],
                        ['upload', "Ommaviy savol yuklash", "Oddiy matndan: savol, variantlar, «Javob: B»."],
                        ['wallet', 'Narx', "Bepul yoki pullik — o'zingiz tanlaysiz."],
                        ['users', "O'quvchilar ro'yxati", "Darajasi va progressi bilan."],
                    ]],
                    ['Markazda ishlaydigan ustoz', null, [
                        ['camera', 'Darsni boshlash', "Rasm, QR va jonli kuzatuv."],
                        ['list', 'Ish reja va jurnal', "Mavzular, baholar, davomat."],
                        ['monitor', 'Imtihon', "Savol yuklang, natija avtomatik."],
                        ['chat', 'Guruh suhbati', "Material va ovozli xabarlar."],
                    ]],
                ],
            ],
            'ota-onalar' => [
                'title' => 'Ota-onalar uchun — BiligAI',
                'desc' => "Farzandingizning davomati, baholari, vazifalari va dars paytidagi telefon holatini kuzating.",
                'kicker' => 'Ota-onalar uchun',
                'h1' => "Qo'ng'iroq qilmasdan biling.",
                'lead' => "Farzandingiz darsga keldimi, qanday baho oldi, vazifani topshirdimi — hammasi ko'rinib turadi. Hisobni o'quv markazi ochib beradi.",
                'cta' => [['Kirish', '/login']],
                'groups' => [
                    ['Nimani ko\'rasiz', null, [
                        ['check', 'Davomat', "Darsga kelgani, kechikkani yoki kelmagani."],
                        ['award', 'Baholar', "So'nggi baholar va imtihon natijalari."],
                        ['edit', 'Uyga vazifalar', "Topshirilgan va kutilayotganlar."],
                        ['calendar', 'Imtihon sanalari', "Oldindan tayyorlanish uchun."],
                    ]],
                    ['Xavfsizlik va nazorat', null, [
                        ['mobile', 'Telefon holati', "Dars paytida fokus rejimi yoqilganmi."],
                        ['user-check', 'Kontaktlarni tasdiqlash', "Dars paytida qo'ng'iroq qila oladigan raqamni siz tasdiqlaysiz."],
                        ['key', 'Favqulodda ochish', "Zarur bo'lsa oflayn kod bilan telefonni ochishga yordam bering."],
                        ['bell', 'Bildirishnomalar', "Muhim hodisalar haqida xabar."],
                    ]],
                ],
            ],
            'xavfsizlik' => [
                'title' => 'Xavfsizlik va maxfiylik — BiligAI',
                'desc' => "BiligAI ma'lumotlarni qanday himoya qiladi va telefon fokus rejimining haqiqiy chegaralari.",
                'kicker' => 'Xavfsizlik va halollik',
                'h1' => "Va'da qilganimizdan ortig'ini aytmaymiz.",
                'lead' => "Shaxsiy telefonni to'liq bloklashni hech bir ilova kafolatlay olmaydi. Himoya darajasi qurilma va berilgan ruxsatlarga bog'liq, panelda u ochiq ko'rsatiladi.",
                'cta' => [['Savollar', '/savollar']],
                'groups' => [
                    ["Ma'lumotlar himoyasi", null, [
                        ['building', 'Markazlar ajratilgan', "Bir markaz boshqasining ma'lumotini ko'rmaydi."],
                        ['shield', 'Shifrlash', "Qo'shimcha kontakt telefonlari shifrlangan holda saqlanadi, parollar xeshlanadi."],
                        ['folder', 'Yopiq fayllar', "Dars rasmlari va fayllar faqat ruxsati borlarga ochiladi."],
                        ['file', 'Imzolangan qoidalar', "Bloklash buyrug'i serverda imzolanadi, soxtalashtirib bo'lmaydi."],
                    ]],
                    ['Xavfsiz ochilish', "Telefon abadiy qulflanib qolmasligi — eng birinchi qoida.", [
                        ['clock', 'Vaqt chegarasi', "Har bir bloklashning aniq tugash muddati bor."],
                        ['buoy', 'Xatoda ochilish', "Ilovada nosozlik bo'lsa tizim ochilish tomonga ishlaydi."],
                        ['phone', "Favqulodda qo'ng'iroq", "Har doim mavjud."],
                        ['user-check', 'Ustoz ruxsati', "Istalgan payt bir o'quvchini yoki butun guruhni ochish."],
                    ]],
                ],
            ],
        ];
    }
}
