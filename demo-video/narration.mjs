// BiligAI demo video ssenariysi — yagona manba (ovoz, sahna vaqtlari, sound effektlar).
// Vaqt ifodalari (sahna ichida, soniya):  2.5 | "@n1" (cue boshi) | "@n1$" (cue oxiri) | "@n1*0.4" (cue ichida 40%) | "#ev" (hodisa) | "+0.3"/"-0.3" qo'shimcha
// Ovozlar: N — diktor (Sardor), A — AI Assistent (Madina), S — o'quvchi (Sardor, yoshroq ohang)

export const VOICES = {
  N: { voice: 'uz-UZ-SardorNeural', rate: '+12%', pitch: '+0Hz' },
  A: { voice: 'uz-UZ-MadinaNeural', rate: '+10%', pitch: '+0Hz' },
  S: { voice: 'uz-UZ-SardorNeural', rate: '+10%', pitch: '+22Hz' },
};

export const SCENES = [
  {
    id: 'intro', title: 'BiligAI', lead: 1.2, tail: 0.5,
    lines: [
      { key: 'n1', voice: 'N', text: "BiligAI — o'quv markazlari va xususiy maktablar uchun aqlli ta'lim platformasi: boshqaruv, dars nazorati va AI yordamchi bitta tizimda." },
    ],
    events: { logo: 0.35, word: 0.9, p1: '@n1*0.72', p2: '@n1*0.82', p3: '@n1*0.9' },
    sfx: [[0, 'riser', 0.4], ['#logo', 'impact', 0.6], ['#word', 'sparkle', 0.35], ['#p1', 'pop', 0.5], ['#p2', 'pop', 0.5], ['#p3', 'pop', 0.5]],
  },
  {
    id: 'crm', title: "O'quv markazi CRM paneli", lead: 0.7,
    lines: [
      { key: 'n1', voice: 'N', text: "Direktor panelida markazning butun faoliyati: o'quvchilar, guruhlar, jadval, davomat va to'lovlar — hisobotlar avtomatik tayyorlanadi." },
    ],
    events: { kpi: 0.6, chart: '@n1*0.28', click: '@n1*0.6', sched: '@n1*0.6+0.25' },
    sfx: [['#kpi', 'pop', 0.4], ['#kpi+0.15', 'pop', 0.35], ['#kpi+0.3', 'pop', 0.35], ['#kpi+0.45', 'pop', 0.35], ['#chart', 'swish', 0.3], ['#click', 'click', 0.7], ['#sched', 'swish', 0.3]],
  },
  {
    id: 'school', title: 'Xususiy maktab CRM paneli', lead: 0.6,
    lines: [
      { key: 'n1', voice: 'N', text: "Xususiy maktablar uchun — sinflar, chorak baholari va o'qituvchilar yuklamasi. Barcha filiallar bitta hisobdan boshqariladi." },
    ],
    events: { toggle: 0.3, classes: 0.7, grades: '@n1*0.35', click: '@n1*0.66', menu: '@n1*0.66+0.15' },
    sfx: [['#toggle', 'click', 0.6], ['#classes', 'pop', 0.35], ['#grades', 'swish', 0.3], ['#click', 'click', 0.7], ['#menu', 'pop', 0.4]],
  },
  {
    id: 'teacher', title: 'Ustoz profili', lead: 0.6,
    lines: [
      { key: 'n1', voice: 'N', text: "Ustoz profilida o'qituvchining fanlari, reytingi, guruhlari va bugungi darslari jamlangan." },
    ],
    events: { stars: '@n1*0.15', stats: '@n1*0.3', today: '@n1*0.48' },
    sfx: [['#stars', 'sparkle', 0.35], ['#stats', 'pop', 0.4], ['#today', 'swish', 0.3]],
  },
  {
    id: 'groups', title: 'Guruhlarim', lead: 0.5,
    lines: [
      { key: 'n1', voice: 'N', text: "Guruhlarim bo'limida har bir guruhning o'quvchilari, davomati, baholari, uyga vazifalari va guruh chati bor." },
    ],
    events: { cards: 0.3, click: '@n1*0.36', detail: '@n1*0.36+0.25', chat: '@n1*0.85' },
    sfx: [['#cards', 'pop', 0.35], ['#click', 'click', 0.7], ['#detail', 'swish', 0.35], ['#chat', 'notify', 0.45]],
  },
  {
    id: 'lesson', title: 'Jonli dars · QR davomat · Telefon fokus rejimi', lead: 0.6, gap: 0.5,
    lines: [
      { key: 'n1', voice: 'N', text: "Dars boshlanganda har yigirma soniyada yangilanadigan QR kod chiqadi. O'quvchi uni skanerlaydi — davomat belgilanadi va telefon dars tugaguncha fokus rejimiga o'tadi." },
      { key: 'n2', voice: 'N', text: "Ota-ona esa buni darhol bildirishnomada ko'radi." },
    ],
    events: { shutter: 0.15, qr: 0.7, scan: '@n1*0.52', beep: '@n1*0.6', lock: '@n1*0.86', parent: '@n2+0.2' },
    sfx: [['#shutter', 'shutter', 0.7], ['#qr', 'pop', 0.4], ['#scan', 'swish', 0.25], ['#beep', 'beep', 0.6], ['#beep+0.15', 'chime', 0.35], ['#lock', 'lock', 0.8], ['#parent', 'notify', 0.7]],
  },
  {
    id: 'darsxona', title: 'Darsxonam', lead: 0.5,
    lines: [
      { key: 'n1', voice: 'N', text: "Darsxonam — o'quvchining shaxsiy maydoni: markazdagi guruhlari, vazifalari, imtihonlari va onlayn kurslari bir joyda." },
    ],
    events: { c1: '@n1*0.3', c2: '@n1*0.45', c3: '@n1*0.6', c4: '@n1*0.75' },
    sfx: [['#c1', 'pop', 0.4], ['#c2', 'pop', 0.4], ['#c3', 'pop', 0.4], ['#c4', 'pop', 0.4]],
  },
  {
    id: 'courses', title: 'Onlayn kurslar katalogi', lead: 0.4,
    lines: [
      { key: 'n1', voice: 'N', text: "Katalogdan kursni tanlaysiz, daraja testini topshirasiz va darslar sizning darajangizga moslab, ketma-ket ochiladi." },
    ],
    events: { click: '@n1*0.22', test: '@n1*0.22+0.3', q1: '@n1*0.38', q2: '@n1*0.47', result: '@n1*0.6', lessons: '@n1*0.78', unlock: '@n1$+0.1' },
    sfx: [['#click', 'click', 0.7], ['#test', 'swish', 0.3], ['#q1', 'click', 0.5], ['#q2', 'click', 0.5], ['#result', 'chime', 0.5], ['#lessons', 'swish', 0.3], ['#unlock', 'unlock', 0.6]],
  },
  {
    id: 'ai', title: 'AI Assistent — eshitadi, gapiradi, tushuntiradi', lead: 0.4, gap: 0.45,
    lines: [
      { key: 'n1', voice: 'N', text: "Eng muhimi — ovozli AI Assistent. Tushunmaganingizni shunchaki so'rang." },
      { key: 's1', voice: 'S', text: "Kasrlarni qo'shishni tushunmadim. Ikkidan bir bilan uchdan birni qanday qo'shaman?", gap: 0.7 },
      { key: 'a1', voice: 'A', text: "Albatta! Avval maxrajlarni tenglashtiramiz: umumiy maxraj — olti. Ikkidan bir — oltidan uch, uchdan bir — oltidan ikki. Uch qo'shuv ikki — besh. Javob: oltidan besh.", gap: 0.6 },
      { key: 's2', voice: 'S', text: "Endi tushundim, rahmat!" },
      { key: 'a2', voice: 'A', text: "Barakalla! Endi keyingi misolni birga yechamiz." },
    ],
    events: { mic: '@s1-0.5', thinking: '@s1$+0.05', frac1: '@a1*0.28', frac2: '@a1*0.5', frac3: '@a1*0.8', mic2: '@s2-0.4' },
    sfx: [['#mic', 'micOn', 0.6], ['#thinking', 'sparkle', 0.45], ['#frac1', 'pop', 0.35], ['#frac2', 'pop', 0.35], ['#frac3', 'chime', 0.4], ['#mic2', 'micOn', 0.5], ['@a2', 'sparkle', 0.3]],
  },
  {
    id: 'features', title: 'Imkoniyatlar', lead: 0.4,
    lines: [
      { key: 'n1', voice: 'N', text: "Onlayn imtihonlar, guruh chati, ota-ona nazorati, to'lovlar, Android va iOS ilovalari — barchasi tayyor." },
    ],
    events: { f: 0.25 },
    sfx: [['#f', 'pop', 0.3], ['#f+0.35', 'pop', 0.3], ['#f+0.7', 'pop', 0.3], ['#f+1.05', 'pop', 0.3], ['#f+1.4', 'pop', 0.3], ['#f+1.75', 'pop', 0.3], ['#f+2.1', 'pop', 0.3], ['#f+2.45', 'pop', 0.3]],
  },
  {
    id: 'outro', title: 'BiligAI', lead: 0.5, tail: 1.6,
    lines: [
      { key: 'n1', voice: 'N', text: "BiligAI — diqqat darsda, bilim doim yoningizda. O'n to'rt kunlik bepul sinovni boshlang!" },
    ],
    events: { logo: 0.2, cta: '@n1*0.6' },
    sfx: [['#logo', 'impact', 0.6], ['#cta', 'chime', 0.5]],
  },
];

export const DEFAULTS = { lead: 0.6, gap: 0.4, tail: 0.7 };
