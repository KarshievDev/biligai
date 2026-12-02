<?php

/**
 * Demo kurslar (focus:seed-learning-demo). Har bir kurs: 4 dars (1-dars hamma daraja uchun, qolgani
 * BEGINNER / INTERMEDIATE / ADVANCED) va 6 ta daraja aniqlash savoli (daraja bo'yicha 2 tadan).
 * Savol formati: [matn, [variantlar], to'g'ri indeks, izoh?]
 * provider: ['T', n] = mustaqil o'qituvchi (n-chi), ['C', n] = o'quv markazi (n-chi)
 */
return [
    'teachers' => [
        ['phone' => '+998909500001', 'name' => 'Dilnoza Karimova', 'specialty' => 'Ingliz tili, IELTS', 'years' => 7, 'about' => "CELTA sertifikatli o'qituvchi. 7 yildan beri umumiy ingliz tili va IELTS o'rgataman."],
        ['phone' => '+998909500002', 'name' => 'Bobur Rahimov', 'specialty' => 'Matematika', 'years' => 10, 'about' => "Maktab va DTM uchun matematika. 300+ o'quvchi universitetga kirgan."],
        ['phone' => '+998909500003', 'name' => 'Jasur Aliyev', 'specialty' => 'Dasturlash (Python, Web)', 'years' => 6, 'about' => "Senior dasturchi, 6 yillik tajriba. Amaliy loyihalar orqali o'rgataman."],
    ],
    'pending_teachers' => [
        ['phone' => '+998909500011', 'name' => 'Malika Yusupova', 'specialty' => 'Rus tili', 'years' => 4, 'about' => "Rus tili filologiyasi bitiruvchisi, onlayn dars berish tajribasi bor."],
        ['phone' => '+998909500012', 'name' => 'Sardor Nazarov', 'specialty' => 'Grafik dizayn', 'years' => 3, 'about' => "Figma va Photoshop bo'yicha freelancer."],
    ],
    'centers' => [
        ['name' => "Demo O'quv Markazi", 'address' => "Toshkent, Chilonzor 9-kvartal", 'director' => null],
        ['name' => 'Najot Demo Academy', 'address' => "Toshkent, Yunusobod", 'director' => ['phone' => '+998909010001', 'name' => 'Aziz Najotov']],
        ['name' => 'IT Demo School', 'address' => "Samarqand, Registon ko'chasi", 'director' => ['phone' => '+998909010002', 'name' => 'Nodir Ismoilov']],
        ['name' => 'Til Markazi Demo', 'address' => "Buxoro, Mustaqillik ko'chasi", 'director' => ['phone' => '+998909010003', 'name' => 'Gulnora Saidova']],
    ],
    'courses' => [
        [
            'title' => "Ingliz tili: noldan A2 gacha", 'cat' => 'ingliz-tili', 'price' => 0, 'provider' => ['T', 0], 'students' => 1840,
            'summary' => "Alifbodan kundalik suhbatgacha — boshlovchilar uchun bosqichma-bosqich kurs.",
            'description' => "Kurs davomida siz o'zingizni tanishtirish, kundalik savollar, vaqt zamonlari va oddiy matnlarni tushunishni o'rganasiz. Har dars oxirida test topshiriqlari bor.",
            'lessons' => [
                ['Kirish: ingliz tili qanday o\'rganiladi', 'ALL', "Til o'rganishda muntazamlik eng muhim. Kuniga 20 daqiqa — haftasiga 2 soat. Bu kursda har darsda: yangi so'zlar, qoida, mashq va test bo'ladi.", [["Til o'rganishda eng muhim omil nima?", ["Muntazamlik", "Faqat grammatika", "Faqat lug'at"], 0, "Kam bo'lsa ham har kuni shug'ullaning."], ["Kurs davomida har dars oxirida nima bo'ladi?", ["Test topshiriqlari", "Imtihon yo'q", "Faqat video"], 0]]],
                ['Salomlashish va tanishish', 'BEGINNER', "Hello! — Salom. My name is Ali. — Mening ismim Ali. Nice to meet you. — Tanishganimdan xursandman. How are you? — Ishlaringiz qalay? I'm fine, thank you. — Yaxshi, rahmat.", [["«My name is Ali» nimani anglatadi?", ["Mening ismim Ali", "Men Alining do'stiman", "Ali kelmadi"], 0], ["«How are you?» ga to'g'ri javob:", ["I'm fine, thank you", "My name is Ali", "Good night"], 0]]],
                ['Present Simple zamoni', 'INTERMEDIATE', "Present Simple odatiy harakatlarni bildiradi: I work every day. He works every day. 3-shaxs birlikda fe'lga -s qo'shiladi. Inkor: doesn't + fe'l, so'roq: Does he work?", [["She ___ to school every day.", ["go", "goes", "going"], 1, "3-shaxs birlikda -es/-s qo'shiladi."], ["«He doesn't like tea» — bu qaysi shakl?", ["Inkor", "So'roq", "Tasdiq"], 0]]],
                ['Present Perfect va tajriba', 'ADVANCED', "Present Perfect: have/has + V3. U natija yoki hayotiy tajribani bildiradi: I have visited London. Have you ever eaten sushi? Belgilar: ever, never, already, yet, just.", [["I ___ never ___ sushi.", ["have / eaten", "has / eat", "did / ate"], 0], ["Qaysi gap Present Perfect?", ["She has finished her homework", "She finished yesterday", "She is finishing"], 0]]],
            ],
            'placement' => [
                ["«Book» so'zining tarjimasi?", ["Kitob", "Qalam", "Stol"], 0, 1], ["«I ___ a student.»", ["am", "is", "are"], 0, 1],
                ["He ___ football on Sundays.", ["play", "plays", "playing"], 1, 2], ["«Yesterday I ___ to the market.»", ["go", "went", "gone"], 1, 2],
                ["She has lived here ___ 2015.", ["for", "since", "from"], 1, 3], ["If I ___ rich, I would travel the world.", ["am", "were", "will be"], 1, 3],
            ],
        ],
        [
            'title' => "IELTS Speaking va Writing intensiv", 'cat' => 'ielts-cefr', 'price' => 450000, 'provider' => ['C', 0], 'students' => 612,
            'summary' => "6.5+ band uchun strategiyalar, namunaviy javoblar va haftalik tekshiruv.",
            'description' => "Speaking 3 qismi va Writing Task 1/2 bo'yicha amaliy strategiyalar. Band descriptorlar tahlili, xatolar ustida ishlash va tayyor shablonlar.",
            'lessons' => [
                ['IELTS tuzilishi va ballar', 'ALL', "IELTS 4 qismdan iborat: Listening, Reading, Writing, Speaking. Umumiy band 4 ta qism o'rtachasi 0.5 ga yaxlitlanadi. Akademik va General Training farqi Reading/Writing'da.", [["IELTS nechta qismdan iborat?", ["4", "3", "5"], 0], ["Speaking va Listening qaysi turlarda bir xil?", ["Ikkala turda (Academic/General)", "Faqat Academic", "Faqat General"], 0]]],
                ['Speaking Part 1: oddiy savollar', 'BEGINNER', "Part 1 da shaxsiy mavzular so'raladi: hometown, work, hobbies. Javobni 2-3 gapda bering: javob + sabab + misol.", [["Part 1 javobi qancha bo'lishi kerak?", ["2-3 gap", "1 so'z", "5 daqiqa"], 0], ["Part 1 qanday mavzularni qamrab oladi?", ["Shaxsiy mavzular", "Faqat siyosat", "Faqat ilm-fan"], 0]]],
                ['Writing Task 2: essay tuzilmasi', 'INTERMEDIATE', "4 abzats: kirish, 2 ta asosiy abzats, xulosa. Kirishda mavzuni parafraz qiling va tezisingizni yozing. Har abzatsda bitta g'oya + misol.", [["Essay'da nechta asosiy abzats tavsiya etiladi?", ["2", "5", "1"], 0], ["Kirishda nima qilinadi?", ["Mavzu parafraz qilinadi va tezis beriladi", "Faqat xulosa yoziladi", "Misollar keltiriladi"], 0]]],
                ['Band 7+: leksika va grammatika', 'ADVANCED', "Yuqori band uchun kam uchraydigan so'zlar (less common lexical items), murakkab gaplar va collocationlarni aniq ishlating. Xatosiz oddiy gap — xatoli murakkab gapdan yaxshi.", [["Yuqori band uchun nimaga e'tibor beriladi?", ["Aniq collocation va murakkab gaplar", "Faqat qisqa gaplar", "Faqat tezlik"], 0], ["Qaysi biri yaxshiroq?", ["Xatosiz oddiy gap", "Ko'p xatoli murakkab gap", "Ikkalasi teng"], 0]]],
            ],
            'placement' => [
                ["«Nice to meet you» qachon aytiladi?", ["Tanishganda", "Xayrlashganda", "Uzr so'raganda"], 0, 1], ["Qaysi biri to'g'ri?", ["She is a doctor", "She are a doctor", "She am a doctor"], 0, 1],
                ["I ___ in Tashkent since 2018.", ["live", "have lived", "am living"], 1, 2], ["«Although» qaysi ma'noda?", ["Garchi", "Shuning uchun", "Va"], 0, 2],
                ["Choose the formal word: «kids»", ["children", "guys", "kiddos"], 0, 3], ["Not only ___ late, but he also forgot the documents.", ["he was", "was he", "he were"], 1, 3],
            ],
        ],
        [
            'title' => "Algebra asoslari (7–9-sinf)", 'cat' => 'matematika', 'price' => 0, 'provider' => ['T', 1], 'students' => 957,
            'summary' => "Tenglamalar, tengsizliklar va funksiyalar — maktab dasturi bo'yicha tushunarli tushuntirish.",
            'description' => "Har bir mavzu qoida, yechilgan misollar va mustaqil topshiriqlardan iborat. Daraja testi sizga mos boshlanish nuqtasini topadi.",
            'lessons' => [
                ['Algebraga kirish: o\'zgaruvchilar', 'ALL', "O'zgaruvchi — qiymati o'zgarishi mumkin bo'lgan harf (x, y). Ifoda: 3x + 5. x = 2 bo'lsa, 3·2 + 5 = 11.", [["x = 4 bo'lsa, 2x + 1 nechiga teng?", ["9", "8", "10"], 0], ["O'zgaruvchi nima?", ["Qiymati o'zgaradigan harf", "Doimiy son", "Amal belgisi"], 0]]],
                ['Chiziqli tenglamalar', 'BEGINNER', "ax + b = c ko'rinishidagi tenglama. 2x + 6 = 14 → 2x = 8 → x = 4. Hadni narigi tomonga o'tkazganda ishorasi o'zgaradi.", [["2x + 6 = 14 tenglamaning ildizi?", ["4", "5", "10"], 0], ["Hadni tenglikning narigi tomoniga o'tkazganda...", ["Ishorasi o'zgaradi", "O'zgarmaydi", "Nolga aylanadi"], 0]]],
                ['Kvadrat tenglamalar', 'INTERMEDIATE', "ax² + bx + c = 0. Diskriminant D = b² − 4ac. D > 0 — ikkita ildiz, D = 0 — bitta, D < 0 — ildiz yo'q. x = (−b ± √D) / 2a.", [["x² − 5x + 6 = 0 ildizlari?", ["2 va 3", "1 va 6", "−2 va −3"], 0, "D = 25 − 24 = 1; x = (5 ± 1)/2."], ["D < 0 bo'lsa nima bo'ladi?", ["Haqiqiy ildiz yo'q", "Ikkita ildiz", "Bitta ildiz"], 0]]],
                ['Funksiya va grafik', 'ADVANCED', "Chiziqli funksiya y = kx + b to'g'ri chiziq. k — qiyalik, b — Oy o'qini kesish nuqtasi. Kvadrat funksiya parabola; uchi x₀ = −b / 2a.", [["y = 2x + 3 grafigi Oy o'qini qayerda kesadi?", ["(0; 3)", "(3; 0)", "(0; 2)"], 0], ["y = x² − 4x parabolasining uchi x₀ =", ["2", "4", "−2"], 0]]],
            ],
            'placement' => [
                ["5 + 3·2 = ?", ["11", "16", "13"], 0, 1], ["x + 7 = 10 bo'lsa, x = ?", ["3", "17", "7"], 0, 1],
                ["3x − 5 = 10 bo'lsa, x = ?", ["5", "15", "3"], 0, 2], ["(a + b)² = ?", ["a² + 2ab + b²", "a² + b²", "2a + 2b"], 0, 2],
                ["x² − 9 = 0 ildizlari?", ["±3", "3", "9"], 0, 3], ["y = −x² + 4 parabolasi qaysi tomonga ochiq?", ["Pastga", "Yuqoriga", "O'ngga"], 0, 3],
            ],
        ],
        [
            'title' => "DTM matematika: to'liq tayyorgarlik", 'cat' => 'matematika', 'price' => 300000, 'provider' => ['C', 1], 'students' => 428,
            'summary' => "DTM test tuzilmasi bo'yicha mavzular, tezkor yechish usullari va sinov testlari.",
            'description' => "Mavzular bo'yicha nazariya, 1000+ test va tezkor hisoblash usullari. Har hafta sinov testi va xatolar tahlili.",
            'lessons' => [
                ['DTM test tuzilmasi', 'ALL', "Matematika bloki 30 ta savoldan iborat: 1-30 oddiy testlar. Vaqtni taqsimlash: oson savollarga ~1 daqiqa, qiyinlariga keyin qaytiladi.", [["Qiyin savolga duch kelsangiz nima qilasiz?", ["Keyinga qoldirib, oson savollarni yechasiz", "Hammasini qoldirasiz", "Taxminan belgilaysiz"], 0], ["Vaqtni to'g'ri taqsimlash nimaga yordam beradi?", ["Ko'proq ball to'plashga", "Hech narsaga", "Savollarni o'zgartirishga"], 0]]],
                ['Foizlar va nisbatlar', 'BEGINNER', "A sonining p foizi = A · p / 100. 200 ning 15% i = 30. Nisbat a : b — a ning b ga bo'linmasi.", [["80 ning 25% i?", ["20", "25", "30"], 0], ["200 ning 15% i?", ["30", "15", "20"], 0]]],
                ['Logarifm va daraja', 'INTERMEDIATE', "log_a(b) = c ⇔ a^c = b. log₂8 = 3. Xossalar: log(ab) = log a + log b.", [["log₂ 8 = ?", ["3", "4", "2"], 0], ["log₁₀ 100 = ?", ["2", "10", "1"], 0]]],
                ['Planimetriya: uchburchak va doira', 'ADVANCED', "Uchburchak yuzi S = ½·a·h. To'g'ri burchakli uchburchakda a² + b² = c². Doira yuzi S = πr², aylana uzunligi 2πr.", [["Katetlari 3 va 4 bo'lgan to'g'ri burchakli uchburchak gipotenuzasi?", ["5", "6", "7"], 0], ["r = 2 bo'lgan doira yuzi?", ["4π", "2π", "8π"], 0]]],
            ],
            'placement' => [
                ["12 · 5 = ?", ["60", "50", "65"], 0, 1], ["1/2 + 1/4 = ?", ["3/4", "2/6", "1/6"], 0, 1],
                ["50 ning 10% i?", ["5", "10", "50"], 0, 2], ["2³ = ?", ["8", "6", "9"], 0, 2],
                ["√144 = ?", ["12", "14", "16"], 0, 3], ["log₃ 27 = ?", ["3", "9", "27"], 0, 3],
            ],
        ],
        [
            'title' => "Python dasturlash: noldan", 'cat' => 'dasturlash', 'price' => 199000, 'provider' => ['T', 2], 'students' => 1320,
            'summary' => "O'zgaruvchilar, sikllar, funksiyalar va OOP — kichik loyihalar bilan.",
            'description' => "Dasturlashni hech qachon o'rganmaganlar uchun. Har darsda kod namunalari va mashqlar. Oxirida mini-loyiha: Telegram bot.",
            'lessons' => [
                ['Python nima va qanday o\'rnatiladi', 'ALL', "Python — oddiy sintaksisli dasturlash tili. python.org dan o'rnating, birinchi dastur: print('Salom, dunyo!'). Kodni .py faylga yozib, python fayl.py bilan ishga tushiring.", [["Ekranga matn chiqarish funksiyasi?", ["print()", "echo()", "write()"], 0], ["Python fayllari qaysi kengaytma bilan saqlanadi?", [".py", ".pt", ".python"], 0]]],
                ['O\'zgaruvchilar va ma\'lumot turlari', 'BEGINNER', "age = 20 (int), name = 'Ali' (str), price = 9.99 (float), ok = True (bool). type(x) turini ko'rsatadi.", [["name = 'Ali' qaysi tur?", ["str", "int", "bool"], 0], ["x = 5; type(x) nimani qaytaradi?", ["int", "str", "float"], 0]]],
                ['Sikllar va shartlar', 'INTERMEDIATE', "if / elif / else — shart. for i in range(5): — 0 dan 4 gacha takrorlaydi. while shart: — shart to'g'ri bo'lguncha. break siklni to'xtatadi.", [["range(3) qaysi qiymatlarni beradi?", ["0, 1, 2", "1, 2, 3", "0, 1, 2, 3"], 0], ["Siklni to'xtatish uchun qaysi kalit so'z?", ["break", "stop", "exit"], 0]]],
                ['Funksiyalar va OOP', 'ADVANCED', "def salom(ism): return 'Salom, ' + ism. Sinf: class Talaba: def __init__(self, ism): self.ism = ism. Obyekt: t = Talaba('Ali').", [["Funksiya qaysi kalit so'z bilan e'lon qilinadi?", ["def", "func", "function"], 0], ["__init__ metodi qachon chaqiriladi?", ["Obyekt yaratilganda", "Dastur tugaganda", "Hech qachon"], 0]]],
            ],
            'placement' => [
                ["print(2 + 3) nima chiqaradi?", ["5", "23", "Xato"], 0, 1], ["Qaysi biri izoh (comment)?", ["# izoh", "// izoh", "<!-- izoh -->"], 0, 1],
                ["len([1, 2, 3]) = ?", ["3", "2", "4"], 0, 2], ["Ro'yxatga element qo'shish metodi?", ["append()", "add()", "push()"], 0, 2],
                ["[x*2 for x in range(3)] natijasi?", ["[0, 2, 4]", "[2, 4, 6]", "[0, 1, 2]"], 0, 3], ["Qaysi biri o'zgarmas (immutable) tur?", ["tuple", "list", "dict"], 0, 3],
            ],
        ],
        [
            'title' => "Web dasturlash: HTML va CSS", 'cat' => 'dasturlash', 'price' => 350000, 'provider' => ['C', 2], 'students' => 774,
            'summary' => "Birinchi veb-saytingizni noldan yarating: tuzilma, dizayn va moslashuvchan maket.",
            'description' => "HTML5 semantikasi, CSS Flexbox/Grid va responsiv dizayn. Kurs oxirida portfolio sayt yaratasiz.",
            'lessons' => [
                ['Veb qanday ishlaydi', 'ALL', "Brauzer serverga so'rov yuboradi, server HTML qaytaradi, brauzer uni ko'rsatadi. HTML — tuzilma, CSS — ko'rinish, JavaScript — xatti-harakat.", [["Sahifa tuzilmasi uchun qaysi til?", ["HTML", "CSS", "SQL"], 0], ["Ko'rinish (rang, shrift) uchun qaysi til?", ["CSS", "HTML", "Python"], 0]]],
                ['HTML asoslari', 'BEGINNER', "<h1>Sarlavha</h1>, <p>Matn</p>, <a href=\"...\">Havola</a>, <img src=\"...\">. Teglar ochiladi va yopiladi.", [["Havola yaratuvchi teg?", ["<a>", "<link>", "<url>"], 0], ["Eng katta sarlavha tegi?", ["<h1>", "<h6>", "<head>"], 0]]],
                ['CSS: ranglar va Flexbox', 'INTERMEDIATE', "p { color: red; } — selektor va xususiyat. display: flex; konteyner ichidagi elementlarni qatorga joylaydi. justify-content gorizontal tekislaydi.", [["Elementlarni qatorga joylash uchun?", ["display: flex", "float: none", "position: fixed"], 0], ["Matn rangini belgilovchi xususiyat?", ["color", "font", "background-size"], 0]]],
                ['Responsiv dizayn va Grid', 'ADVANCED', "@media (max-width: 600px) { ... } — kichik ekran uchun qoidalar. display: grid; grid-template-columns: repeat(3, 1fr); — 3 ustunli to'r.", [["Kichik ekran uchun qoida qaysi?", ["@media", "@import", "@font-face"], 0], ["repeat(3, 1fr) nimani bildiradi?", ["3 teng ustun", "3 piksel", "3 qator"], 0]]],
            ],
            'placement' => [
                ["Qaysi biri HTML teg?", ["<div>", "{div}", "[div]"], 0, 1], ["CSS nima uchun?", ["Ko'rinish", "Ma'lumotlar bazasi", "Server"], 0, 1],
                ["Rasm qo'shish tegi?", ["<img>", "<picture-add>", "<src>"], 0, 2], ["CSS da sinfga murojaat?", [".class", "#class", "*class"], 0, 2],
                ["z-index nimani boshqaradi?", ["Qatlam tartibini", "Shriftni", "Burchakni"], 0, 3], ["flex-wrap: wrap nima qiladi?", ["Sig'masa keyingi qatorga o'tkazadi", "Elementlarni yashiradi", "Rangni o'zgartiradi"], 0, 3],
            ],
        ],
        [
            'title' => "Rus tili: boshlang'ich kurs", 'cat' => 'rus-tili', 'price' => 0, 'provider' => ['C', 3], 'students' => 503,
            'summary' => "Alifbo, o'qish, asosiy so'zlar va kundalik iboralar — noldan.",
            'description' => "Rus alifbosini o'rganing, oddiy gaplar tuzing va kundalik vaziyatlarda muloqot qiling.",
            'lessons' => [
                ['Rus alifbosi', 'ALL', "Rus alifbosida 33 ta harf bor: А, Б, В, Г, Д... Unlilar: а, е, ё, и, о, у, ы, э, ю, я. «ь» va «ъ» belgilari alohida tovush bermaydi.", [["Rus alifbosida nechta harf bor?", ["33", "26", "30"], 0], ["«ь» qanday belgi?", ["Yumshatish belgisi", "Unli", "Undosh"], 0]]],
                ['Salomlashish', 'BEGINNER', "Здравствуйте — Assalomu alaykum. Привет — Salom (norasmiy). Спасибо — Rahmat. Пожалуйста — Marhamat. До свидания — Xayr.", [["«Спасибо» ma'nosi?", ["Rahmat", "Xayr", "Salom"], 0], ["Rasmiy salom?", ["Здравствуйте", "Пока", "Привет"], 0]]],
                ['Fe\'l: hozirgi zamon', 'INTERMEDIATE', "Я читаю, ты читаешь, он читает, мы читаем, вы читаете, они читают. Fe'l shaxs va songa qarab o'zgaradi (спряжение).", [["«Мы ___» (читать)", ["читаем", "читаю", "читает"], 0], ["«Он читает» — qaysi shaxs?", ["3-shaxs birlik", "1-shaxs ko'plik", "2-shaxs birlik"], 0]]],
                ['Otlarning kelishiklari', 'ADVANCED', "Rus tilida 6 ta kelishik bor: именительный, родительный, дательный, винительный, творительный, предложный. Misol: Я вижу книгу (винительный).", [["Rus tilida nechta kelishik bor?", ["6", "3", "5"], 0], ["«Я вижу книгу» da «книгу» qaysi kelishikda?", ["Винительный", "Родительный", "Предложный"], 0]]],
            ],
            'placement' => [
                ["«Да» nima degani?", ["Ha", "Yo'q", "Rahmat"], 0, 1], ["«Книга» nima?", ["Kitob", "Qalam", "Daftar"], 0, 1],
                ["«Я ___ студент» (быть, hozirgi)", ["—(tushirib qoldiriladi)", "есть", "буду"], 0, 2], ["«Они читают» nima degani?", ["Ular o'qiydi", "Biz o'qiymiz", "U o'qiydi"], 0, 2],
                ["«У меня нет книги» da «книги» qaysi kelishik?", ["Родительный", "Винительный", "Дательный"], 0, 3], ["«Дом» ning ko'plik shakli?", ["дома", "домы", "домов"], 0, 3],
            ],
        ],
        [
            'title' => "UI/UX dizayn: Figma bilan", 'cat' => 'dizayn', 'price' => 250000, 'provider' => ['C', 2], 'students' => 389,
            'summary' => "Foydalanuvchi tajribasi asoslari, wireframe'dan tayyor maketgacha.",
            'description' => "UX tadqiqot, wireframe, ranglar va tipografiya, Figma komponentlari va Auto Layout. Kurs oxirida mobil ilova maketi.",
            'lessons' => [
                ['UI va UX: farqi nimada', 'ALL', "UX — foydalanuvchi tajribasi (qulaylik, mantiq). UI — ko'rinish (ranglar, tugmalar). Yaxshi dizayn avval muammoni tushunishdan boshlanadi.", [["UX nimani anglatadi?", ["Foydalanuvchi tajribasi", "Foydalanuvchi ismi", "Ekran o'lchami"], 0], ["Tugma rangi qaysi yo'nalishga tegishli?", ["UI", "UX tadqiqot", "Backend"], 0]]],
                ['Figma interfeysi va asosiy vositalar', 'BEGINNER', "Frame (F) — ekran, Rectangle (R), Text (T). Layers paneli elementlar tartibini ko'rsatadi. Ctrl+D — nusxa.", [["Frame yaratish tezkor tugmasi?", ["F", "R", "T"], 0], ["Layers paneli nimani ko'rsatadi?", ["Elementlar tartibini", "Rang paletini", "Shriftlarni"], 0]]],
                ['Rang, tipografiya va to\'r', 'INTERMEDIATE', "60-30-10 qoidasi: 60% asosiy, 30% ikkinchi, 10% urg'u rang. Matn va fon kontrasti kamida 4.5:1 bo'lsin. 8 px to'r intervallar uchun qulay.", [["60-30-10 qoidasida urg'u rang ulushi?", ["10%", "30%", "60%"], 0], ["Matn kontrasti uchun minimal nisbat?", ["4.5:1", "1:1", "2:1"], 0]]],
                ['Komponentlar va Auto Layout', 'ADVANCED', "Component — qayta ishlatiladigan element. Variants — holatlar (hover, disabled). Auto Layout elementlar o'lchamini mazmunga qarab moslaydi (Shift+A).", [["Auto Layout tezkor tugmasi?", ["Shift+A", "Ctrl+A", "Alt+A"], 0], ["Variants nima uchun?", ["Komponent holatlari uchun", "Rasm eksporti uchun", "Izoh qoldirish uchun"], 0]]],
            ],
            'placement' => [
                ["Wireframe nima?", ["Sahifaning dastlabki sxemasi", "Tayyor dizayn", "Kod"], 0, 1], ["Qaysi biri dizayn dasturi?", ["Figma", "Excel", "Python"], 0, 1],
                ["Padding nima?", ["Ichki masofa", "Tashqi masofa", "Rang"], 0, 2], ["Qaysi shrift turi (serifsiz)?", ["Sans-serif", "Serif", "Monospace"], 0, 2],
                ["Gestalt prinsipida yaqin elementlar...", ["Bir guruh deb qabul qilinadi", "Bir-biridan farqlanadi", "Yashiriladi"], 0, 3], ["Design token nima?", ["Qayta ishlatiladigan dizayn qiymati (rang, o'lcham)", "Parol", "Rasm formati"], 0, 3],
            ],
        ],
    ],
];
