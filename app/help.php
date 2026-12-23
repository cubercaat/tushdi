<?php
declare(strict_types=1);
// Qisqa qo'llanma: yo'nalish -> ichki mavzu. Har biri bitta ekranga sig'adi.
function helpTopics(): array {
    $bot = '@' . cfg('bot_username'); $days = setting('trial_days');
    return [
        'how' => ['💡 Qanday ishlaydi?', "1. Mijoz to'lovni ochadi va Humo yoki Uzcard'ni tanlaydi.\n2. Bot karta raqami va <b>aniq summani</b> beradi, masalan 50 037 so'm.\n3. Mijoz o'z bank ilovasidan o'tkazadi.\n4. Pul tushishi bilan to'lov o'zi tasdiqlanadi.\n\nSumma nega g'alati? Kim to'laganini bot aynan shu summadan biladi.\nPul to'g'ridan-to'g'ri <b>sizning kartangizga</b> tushadi.", []],
        'begin' => ['🚀 Boshlash: 3 qadam', "1. <b>Telegram ulash</b>: bot HUMO va CardXabar xabarini ko'radi.\n2. <b>Karta qo'shish</b>: pul shu kartaga tushadi.\n3. <b>Sinov</b>: o'zingizga 1 000 so'm o'tkazib ko'ring.\n\nKarta qo'shsangiz, $days kun bepul boshlanadi.", [[['🔌 Telegram ulash', 'connect']], [['💳 Karta qo\'shish', 'card+'], ['🧪 Sinov', 'test']]]],
        'shop' => ['🛍 Instagram yoki Telegramda sotaman', "Sayt va dasturchi kerak emas.\n\n1. «Havola yaratish»ni bosing, nomi va narxini yozing.\n2. Havolani mijozga yuboring.\n3. Pul tushsa, bot sizga xabar beradi, mahsulotni jo'nating.\n\n💡 Bitta havola ko'p mijozga yaraydi. Mijoz izohga ismini yozadi.", [[['➕ Havola yaratish', 'link+']], [['🔗 Havolalarim', 'go:havolasi']]]],
        'bot' => ['🤖 Telegram botim bor', "Botingiz mijoz balansini o'zi to'ldiradi.\n\n1. «Do'kon ochish»ni bosing, <b>API kalit</b> olasiz.\n2. «Kod namunalari»dagi tayyor kodni botingizga qo'ying.\n3. Tamom: mijoz to'laydi, balans o'zi to'ladi.\n\n🔒 Kalitni hech kimga ko'rsatmang.\nDasturchi yo'qmi? «To'lov havolasi»ni ishlating.", [[['➕ Do\'kon ochish', 'shop+']], [['📖 Kod namunalari', 'docs']]]],
        'site' => ['🌐 Saytim bor', "<b>Oson yo'l:</b> to'lov havolasini saytga tugma qilib qo'ying, kod kerak emas.\n\n<b>To'liq yo'l:</b> API ulang, buyurtma saytda o'zi «to'landi» bo'ladi.\n\nXaridorga Telegram kerak emas, hammasi sahifada.", [[['➕ Havola yaratish', 'link+'], ['➕ API ulash', 'shop+']], [['📖 Kod namunalari', 'docs']]]],
        'chan' => ['📢 Pullik kanalim bor', "Bot to'laganni o'zi qo'shadi, muddati tugaganni o'zi chiqaradi.\n\n1. $bot ni kanalga <b>admin</b> qiling («odam qo'shish» va «bloklash» huquqi bilan).\n2. «Kanal va guruh»da muddat va narxni tanlang.\n3. Yoqing va sotuv havolasini tarqating.\n\nMuddat tugashidan oldin a'zoga eslatma boradi.", [[['📢 Kanal va guruh', 'go:Kanal']]]],
        'group' => ['👥 Pullik guruhim bor', "Ikki xil bo'ladi:\n• <b>Kirish pullik</b>: faqat to'lagan kiradi.\n• <b>Yozish pullik</b>: hamma o'qiydi, to'lagan yozadi. E'lon guruhiga qulay.\n\n1. $bot ni guruhga <b>admin</b> qiling (xabar o'chirish va a'zolarni cheklash huquqi bilan).\n2. Turini tanlang.\n3. Narxini qo'ying: kunlik yoki e'lon soniga.\n4. Yoqing.", [[['📢 Kanal va guruh', 'go:Kanal']]]],
        'cards' => ['💳 Kartalar va navbat', "Bir nechta Humo va Uzcard ulash mumkin.\n\n• <b>Almashtirish</b>: har 5 yoki 10 to'lovdan keyin keyingi kartaga o'tadi. Humo va Uzcard alohida navbatda.\n• <b>Kunlik chegara</b>: karta to'lsa, bugun navbatdan chiqadi.\n• <b>To'xtatish</b>: kartani vaqtincha o'chirib turasiz.\n\nFaqat o'z nomingizdagi kartalar.", [[['💳 Kartalarim', 'go:Kartalarim']]]],
        'prob' => ['🆘 To\'lov tasdiqlanmasa', "Mijoz kech yoki boshqa summa o'tkazsa:\n\n1. Mijozga «Chekni yuborish» tugmasi chiqadi.\n2. Sizga chek va kartaga tushgan mos pullar keladi.\n3. <b>Qabul qilish</b>, <b>Rad etish</b> yoki <b>Chat</b>ni bosasiz.\n\n⚠️ «Mos tushum topilmadi» deb chiqsa, chek soxta bo'lishi mumkin. Avval bank ilovangizni tekshiring.", [[['🆘 Murojaatlar', 'go:Murojaatlar'], ['🤝 Yordamchi admin', 'staff+']]]],
        'price' => ['⭐ Narxlar va chegirma', "• $days kun — bepul\n• Birinchi oy — " . som(setting('intro_price')) . " so'm\n• Keyin tushumga qarab, oyiga " . som(tiers()[0][1]) . " so'mdan\n• Faqat bitta kanal yoki guruh — " . som(setting('mini_price')) . " so'm\n\nSavdodan foiz olinmaydi.\n👥 Har faol do'st uchun −" . setting('ref_full') . "%, eng ko'pi −" . setting('ref_max') . "%.", [[['⭐ Tariflar', 'go:Tarif'], ['👥 Do\'st taklif', "go:Do'st"]]]],
        'safe' => ['🔒 Xavfsizmi?', "• Telegram kodi va parol <b>hech qachon</b> so'ralmaydi.\n• Kartaning muddati va SMS kodi ham so'ralmaydi. So'rashsa, bu firibgar.\n• Bot faqat siz ruxsat bergan chatlarni ko'radi: HUMO va CardXabar'ni tanlang.\n• Pulingizni bot yecha olmaydi.\n• Istalgan payt Telegram sozlamalaridan uzasiz.", []],
    ];
}
function helpHome(int $id, ?array $cb = null): void {
    $t = helpTopics(); $b = fn(string $k) => b($t[$k][0], "h:$k");
    $k = kb([[$b('begin')], [$b('how')], [$b('shop')], [$b('bot')], [$b('site')], [$b('chan')], [$b('group')], [$b('cards')], [$b('prob')], [$b('price'), $b('safe')], [bu('💬 Savol berish', 'https://t.me/' . (cfg('support') ?: 'zafarx'))]]);
    $s = "❓ <b>Qisqa qo'llanma</b>\n\nYangi bo'lsangiz «Boshlash»dan, keyin o'z yo'nalishingizni tanlang 👇";
    $cb ? edit($cb, $s, $k) : say($id, $s, $k);
}
function helpShow(int $id, string $key, array $cb): void {
    $t = helpTopics()[$key] ?? null; if (!$t) { helpHome($id, $cb); return; }
    $terms = (bool)(user($id)['terms'] ?? 0); $k = [];
    if ($terms) foreach ($t[2] as $r) $k[] = array_map(fn($x) => $x[1] === 'docs' ? bu($x[0], baseUrl() . '/docs.php') : b($x[0], $x[1]), $r);
    else $k[] = [b('✅ Roziman, boshlaymiz', 'terms')];
    $k[] = [b('⬅️ Orqaga', 'h:')];
    edit($cb, "<b>{$t[0]}</b>\n\n{$t[1]}", kb($k));
}
