// Bosh sahifa va Telegram ulanishi
const LVL={owner:'Egasi',trial:'Bepul sinov',intro:'Premium',full:'Premium',mini:'Mini'};
const initials=n=>esc((n||'?').trim().split(/\s+/).slice(0,2).map(w=>[...w][0]).join('').toUpperCase());
const avatar=()=>{const p=tg.photo();return `<span class="ava">${p?`<img src="${esc(p)}" alt="" referrerpolicy="no-referrer" onerror="this.outerHTML='<span>${initials(ME.name)}</span>'">`:`<span>${initials(ME.name)}</span>`}</span>`};
const header=()=>`<header class="head">${avatar()}<div class="t"><b>${esc(ME.name)}</b><div class="u">${ME.username?`<span>@${esc(ME.username)}</span>`:''}${ME.plan_id?`<span class="lvl">${I('crown')}${LVL[ME.plan_id]||''}</span>`:''}</div></div><button class="rb" aria-label="Murojaatlar${ME.claims?`, ${ME.claims} ta yangi`:''}" ${act('go','claims')}>${I('bell')}${ME.claims?`<em>${ME.claims}</em>`:''}</button><button class="rb" aria-label="Sozlamalar" ${act('go','set')}>${I('gear')}</button></header>`;
// Holat faqat serverdan: «Ulangan» Telegram tasdiqlagandan keyin chiqadi
const wait=v=>{try{if(v===undefined){const t=+sessionStorage.getItem('conn');return t&&Date.now()-t<6e5}v?sessionStorage.setItem('conn',Date.now()):sessionStorage.removeItem('conn')}catch{}};
const connState=()=>ME.biz?['Ulangan','']:wait()?['Ulanmoqda','w go']:ME.bizLost?['Xatolik','x']:['Ulanmagan','n'];
const connTag=()=>tag(...connState());
function connCard(){
  if(ME.biz&&ME.cards)return `<section class="box con">${D3('shield','p3')}<div class="t"><b>Telegram ulangan</b><p>${ME.bank?`Oxirgi bank xabari: ${ME.bank}`:'Bank xabari kelishini kutyapman'}</p><div class="f">${btn('Sinab ko‘rish',act('test'),'s','flask')}</div></div></section>`;
  if(ME.biz)return `<section class="box con">${D3('cards','p3')}<div class="t"><b>Endi karta qo‘shing</b><p>Mijozlar pulni shu kartaga o‘tkazadi.${ME.hasPlan?'':` ${ME.trial} kun bepul boshlanadi.`}</p><div class="f">${btn('Karta qo‘shish',act('cardAdd'),'s','plus')}</div></div></section>`;
  const w=wait(),[t]=connState();
  return `<section class="box con">${D3('plane','p3')}<div class="t"><b>Telegramni ulash</b><p>${t==='Xatolik'?'Ulanish uzilgan, yangi to‘lovlar tasdiqlanmaydi. Qayta ulang.':'Bot bank xabarini ko‘rib, pul tushganini biladi.'}</p><div class="f">${btn(w?'Davom etish':t==='Xatolik'?'Qayta ulash':'Ulash',act('go','connect'),'s')}${connTag()}</div></div></section>`}
const tile=(img,t,s,a)=>`<button class="tile" ${a}>${D3(img,'')}<b>${t}</b><small>${s}</small>${I('up')}</button>`;
V.home=async()=>{const h=await api('home');ME=h.me;if(ME.biz)wait(null);nav();const mx=Math.max(1,...h.bars.map(b=>b.s));
  return header()+(ME.claims?`<button class="alert" ${act('go','claims')}>${I('chat')}<span class="t">${ME.claims} ta murojaat javob kutyapti<small>Mijoz pul o‘tkazganini aytyapti</small></span>${I('next')}</button>`:'')+(!ME.planOk&&ME.hasPlan?`<button class="alert x" ${act('go','plan')}>${I('star')}<span class="t">Tarif tugagan<small>Yangi to‘lovlar ochilmaydi</small></span>${I('next')}</button>`:'')
  +`<section class="bal"><img class="w3" src="ui/img/wallet.webp" alt="" width="560" height="560" fetchpriority="high"><img class="c3" src="ui/img/coin1.webp" alt="" width="200" height="200"><span class="k">Bugun tushdi</span><p class="big num${h.today.s>=1e8?' l':''}">${som(h.today.s)} <small>so‘m</small></p><p class="mut">${h.today.n} ta to‘lov</p><div class="f">${connTag()}</div></section>`
  +connCard()+(h.month.n?`<section class="box week" style="margin-top:12px"><div><div class="v"><span class="mut sm">7 kun, ${h.week.n} ta</span><b class="num">${som(h.week.s)}</b></div><div class="v"><span class="mut sm">30 kun, ${h.month.n} ta</span><b class="num">${som(h.month.s)}</b></div></div><div class="bars" role="img" aria-label="Oxirgi 7 kunlik tushum: ${h.bars.map(b=>b.d+' '+som(b.s)).join(', ')}">${h.bars.map(b=>`<div><i style="height:${Math.round(b.s/mx*100)}%"></i>${b.d}</div>`).join('')}</div></section>`:'')
  +`<h2>Tezkor amallar</h2><div class="tiles">${tile('cards','Karta qo‘shish','To‘lov kartangizni ulang',act('cardAdd'))}${tile('plane','Telegram ulanishi','Bot bilan bog‘laning',act('go','connect'))}${tile('mega','Pullik kanal','Kanalga obuna soting',act('go','chans','channel'))}${tile('group','Pullik guruh','Guruhga kirish soting',act('go','chans','group'))}${tile('link','To‘lov havolasi','Havola yarating',act('linkAdd'))}${tile('gear','Sozlamalar','Ilova sozlamalari',act('go','set'))}</div>`
  +(h.last.length?`<h2>Oxirgi to‘lovlar<button ${act('tab','pays')}>Hammasi</button></h2><div class="box">${h.last.map(payLi).join('')}</div>`:'')
  +`<section class="promo"><b>Ko‘proq imkoniyatlar endi siz uchun!</b><p>Premium funksiyalar bilan tanishing.</p>${btn('Tariflarni ko‘rish',act('go','plan'),'s')}<img src="ui/img/gift.webp" alt="" width="560" height="560" loading="lazy"></section>`};
V.home.after=()=>{timer=setTimeout(function f(){if(!document.hidden&&!dlg.open)again();else timer=setTimeout(f,20000)},20000)};
A.test=()=>sheet('Sinov to‘lovi','<p class="mut">Keyingi sahifada karta turini tanlang va chiqqan summani (1 000 so‘mdan sal ko‘p) boshqa kartangizdan yoki Click, Payme orqali o‘tkazing. Pul o‘zingizda qoladi.</p>','Boshlash',async()=>{await pay('test');return 1});
V.connect=async()=>{ME={...ME,...await api('boot')};if(ME.biz)wait(null);else wait(1);const lost=ME.bizLost;
  return `<h1>Telegram ulanishi</h1>`+(ME.biz?`<div class="alert g">${I('ok')}<span class="t">Ulangan<small>${ME.bank?'Oxirgi bank xabari: '+ME.bank:'Pul tushsa, bot o‘zi biladi'}</small></span></div>`:`<div class="box con" style="margin:0 0 12px">${D3('plane','p3')}<div class="t"><b>Ulanishni kutyapman</b><p>${lost?'Ulanish uzilgan. Quyidagi qadamlarni qaytadan bajaring.':'Quyidagi qadamlarni bajaring, sahifa o‘zi yangilanadi.'}</p><div class="f">${connTag()}</div></div></div>`)
  +`<div class="alert g">${I('ok')}<span class="t">Telegram Premium kerak emas<small>«Telegram Business» bo‘limiga kirmang, u Premium so‘raydi</small></span></div><div class="box">${[
    ['Bank botini yoqing',`<p>Kartangiz turini bosing, <b class="in">Start</b> bosib, kartangizni ulang.</p><div class="two">${btn('Humo',act('tme','https://t.me/HUMOcardbot'),'alt s')}${btn('Uzcard',act('tme','https://t.me/CardXabarBot'),'alt s')}</div>`],
    ['Telegram’ni yangilang','<p>App Store yoki Play Market’dan. Eski versiyada kerakli bo‘lim ko‘rinmaydi.</p>'],
    ['Bot nomini nusxalang',btn('@'+esc(BOT),act('copy','@'+BOT),'alt s','copy')],
    ['Kerakli bo‘limni oching','<p>Telegram’da <b class="in">Sozlamalar → Chat avtomatlashtirish</b>.</p><p>Inglizcha: Chat Automation. Ruscha: Автоматизация чатов. Ko‘rinmasa, u profilni tahrirlash ichida.</p>'],
    ['Botni qo‘shing','<p>Nusxalangan nomni qo‘ying va chiqqan Tushdi botini qo‘shing.</p>'],
    ['Faqat bank botlarini tanlang','<p><b class="in">Faqat tanlangan chatlar</b>ni bosib, HUMO Card yoki CardXabar’ni belgilang. Boshqa chat kerak emas.</p><p>Javob yozish huquqini o‘chirib qo‘ying.</p>'],
    ['Shu yerga qayting','<p>Ulanganini bot o‘zi aytadi va sahifa yangilanadi.</p>']
  ].map(([t,h],i)=>`<div class="step"><i>${i+1}</i><div class="t"><b>${t}</b>${h}</div></div>`).join('')}</div>
  <div style="margin-top:12px">${btn('Qadamlarni chatimga yuborish',act('connSend'),'alt','send')}</div><h2>Ulanmadimi?</h2><div class="box faq">${[
    ['Premium so‘rayapti','Siz «Telegram Business»ga kirgansiz. Orqaga qaytib, «Chat avtomatlashtirish»ni oching.'],
    ['Bo‘lim ko‘rinmayapti','Telegram’ni yangilang va qayta oching. Keyin Sozlamalarda va profilni tahrirlash ichida qarang.'],
    ['Bot topilmayapti',`Nomni qo‘lda yozmang, 3-qadamdagi tugma bilan nusxalang: @${esc(BOT)}.`],
    ['Bank boti ro‘yxatda yo‘q','Avval 1-qadamdagi botni ochib, Start bosing. Keyin u chatlar orasida chiqadi.'],
    ['Ulandi, lekin pul ko‘rinmayapti','Bank boti sizga pul tushgani haqida xabar yozyaptimi, tekshiring. Tanlangan chatlarda aynan o‘sha bot turgan bo‘lsin.']
  ].map(([q,a])=>`<details><summary>${q}${I('next')}</summary><p>${a}</p></details>`).join('')}</div><div class="box con">${D3('shield','p3')}<div class="t"><b>Kod va parol so‘ralmaydi</b><p>Bot faqat siz tanlagan chatlarni ko‘radi. Istalgan payt Telegram sozlamalaridan uzasiz.</p></div></div>`};
A.connSend=async()=>{await api('conn_send');tg.buzz('success');toast('Bot chatiga yuborildi')};
V.connect.after=()=>{if(ME.biz)return;timer=setTimeout(async function p(){try{if((await api('boot')).biz){wait(null);tg.buzz('success');toast('Telegram ulandi');return A.tab('home')}}catch{}if(cur[0]==='connect')timer=setTimeout(p,4000)},4000)};
