# BiligAI — 2 daqiqalik demo video

Natija: `BiligAI-demo.mp4` (1920×1080, 30 fps, ~2:01, o'zbekcha ovoz + sound effektlar + fon musiqasi).

## Qanday ishlaydi
| Fayl | Vazifasi |
|---|---|
| `narration.mjs` | **Yagona manba:** ssenariy matni, ovozlar, sahna hodisalari, sound effekt vaqtlari |
| `build-voice.mjs` | Diktor (uz-UZ-Sardor), AI Assistent (uz-UZ-Madina) va o'quvchi ovozlarini Microsoft Edge TTS orqali yaratadi, `build/timeline.json` ni hisoblaydi |
| `audio.mjs` | Sound effektlar va fon musiqasini kodda sintez qiladi (tashqi audio yo'q), ovoz bilan miks qiladi, musiqa diktor gapirganda pasayadi → `build/mix.wav` |
| `index.html`, `style.css`, `app.js` | 11 ta animatsion sahna (BiligAI interfeysi uslubida). Brauzerda ochsangiz real vaqtda aylanadi; `?t=80` — aniq kadr |
| `render.mjs` | O'rnatilgan Edge orqali kadrma-kadr yozadi → `build/video.mp4` |
| `mux.mjs` | Video + ovoz → `BiligAI-demo.mp4` |

## Qayta yaratish (matnni o'zgartirgandan keyin)
```powershell
node build-voice.mjs
node audio.mjs
node render.mjs --workers 4
node mux.mjs
```
Bitta kadrni tekshirish: `node render.mjs --stills 15,53,97` → `build/stills/`.

## Eslatma
- Videodagi ma'lumotlar (ismlar, raqamlar, markazlar) — demo.
- **Ovozli AI Assistent hozircha kodda yo'q**: videoda konsepsiya sifatida ko'rsatilgan. Uni haqiqiy mahsulotga qo'shish alohida ish.
- Ovoz uchun matn Microsoft TTS serveriga yuboriladi (internet kerak); qolgan hammasi lokal.
