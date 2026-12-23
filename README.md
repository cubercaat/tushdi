# Tushdi

Kartaga pul tushishi bilan buyurtmani avtomatik tasdiqlaydigan Telegram bot. Humo va Uzcard. PHP 7.4+, SQLite, oddiy hostingda ishlaydi.

Tushdi pulni saqlamaydi va o'tkazmaydi. Pul to'g'ridan-to'g'ri sotuvchining kartasiga tushadi. Loyiha HUMO, Uzcard yoki biror bank bilan bog'liq emas.

## Qanday ishlaydi

1. Mijoz Humo yoki Uzcard'ni tanlaydi. Bot karta raqami va noyob summa beradi (50 000 o'rniga 50 037).
2. Mijoz o'z bank ilovasidan o'tkazadi.
3. @HUMOcardbot yoki @CardXabarBot xabari Telegram'ning Chat Automation (Business) ulanishi orqali botga keladi.
4. Summa, karta va vaqt mos kelsa, to'lov tasdiqlanadi.

Telegram kodi, parol yoki sessiya so'ralmaydi.

## Imkoniyatlar

- **Mini App kabinet**: kartalar, to'lovlar, havolalar, API, murojaatlar va sozlamalar bitta ilovada; botda faqat xabarlar
- Kodsiz to'lov havolasi va to'lov sahifasi (o'zbekcha, ruscha)
- API va imzolangan webhook; webhook'siz Telegram bot uchun `?a=paid`
- Bir nechta karta, navbat bilan almashtirish, kunlik chegara
- Muddati o'tgan yoki noto'g'ri summali to'lov: chek, admin tasdig'i, chat
- Pullik kanal va guruh (kirish yoki yozish pullik)
- Tariflar, sinov muddati, referal chegirmasi, yordamchi admin, kunlik hisobot

## Interfeys

`public/app.php` faqat qobiq. Qolgani `public/ui/` da, yig'ish (build) kerak emas:

| Fayl | Vazifasi |
|---|---|
| `tokens.css`, `app.css` | ranglar va shrift; komponentlar |
| `tg.js`, `api.js` | Telegram SDK; server bilan aloqa |
| `kit.js`, `router.js` | tugma, qator, oyna, xabar; ekranlar orasida yurish |
| `home.js`, `pays.js`, `cards.js`, `sell.js`, `claims.js`, `more.js`, `admin.js` | ekranlar |
| `img/` | 3D buyumlar, `design/render3d.py` bilan Blender'da chizilgan |

Shrift: Manrope (OFL). QR: qrcode-generator (MIT).

## O'rnatish

Kerak: HTTPS, PHP 7.4+ (`pdo_sqlite`, `curl`, `mbstring`, `fileinfo`), SQLite 3.24+, cron.

```
~/tushdi/app/                  <- app/
~/tushdi/setup.key             <- o'zingiz yaratasiz: openssl rand -hex 16 > setup.key
~/www/SAYT/tushdi/             <- public/
```

`app` va `data` veb-papkadan **tashqarida** bo'lishi shart. Boshqa joyda bo'lsa, `TUSHDI_ROOT` muhit o'zgaruvchisini bering.

1. @BotFather'da bot oching va Business Mode'ni yoqing.
2. `https://SAYT/tushdi/setup.php?key=KALIT` sahifasida token va Telegram ID kiriting. Kalit bir martalik.
3. Cron, har daqiqada: `wget -qO- https://SAYT/tushdi/cron.php`

Menyu tugmasi (Mini App) birinchi cron ishlaganda o'zi o'rnatiladi.

## Telegram botga ulash

Tayyor misol: [`examples/telegram_bot.py`](examples/telegram_bot.py). `__API__` o'rniga `https://SAYT/tushdi/api.php` yozing.

## Test

```
php tests/run.php
```

## Cheklovlar

- Uzcard (CardXabar) xabar formati haqiqiy xabarda to'liq tekshirilmagan, shuning uchun boshida admin tasdig'i bilan ishlaydi.
- Bank boti xabar formatini o'zgartirsa, `parseBank()` ni yangilash kerak.
- Faqat o'z nomingizdagi kartalar bilan ishlating. Soliq va litsenziya talablarini o'zingiz tekshiring.

## Xavfsizlik

`data/` papkasi, `config.php`, `setup.key` va bot tokenini hech qachon repoga qo'ymang.

## Avtomatik berish, donat va tillar

- Havolaga matn, bir martalik kodlar yoki fayl biriktiriladi, mijoz uni to'lov tasdiqlangan zahoti oladi (`app/extra.php`).
- `public/don.php?d=...` tomoshabin uchun donat sahifasi, `?o=...&v=alert|goal|top` OBS Browser Source oynalari.
- Interfeys o'zbekcha yoziladi. Ruscha va inglizcha lug'at `tools/ui.tsv` va `tools/srv.tsv` da, `python3 tools/lang.py` undan `public/ui/ru.js`, `en.js` va `app/lang.php` ni yaratadi.
