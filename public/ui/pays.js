// To‘lovlar tarixi
const ST={paid:['ok','','To‘langan'],pending:['clock','w','Kutilmoqda'],expired:['x','x','O‘tmagan'],cancelled:['x','x','Bekor qilingan'],new:['clock','w','Yangi']},FIL=[['','Hammasi'],['paid','To‘langan'],['pending','Kutilmoqda'],['bad','O‘tmagan']];
let PAYS={},PF='',PQ='';
const payLi=p=>{PAYS[p.id]=p;const[i,c,t]=ST[p.st];return li(i,esc(p.title||p.oname||`To‘lov №${p.id}`),esc([p.at,p.card].filter(Boolean).join(' · ')).replace(/ (?=\d\d:)/,'\u00a0'),act('pay',p.id),`${p.st==='paid'?'+':''}${som(p.sum)}<small>${t}</small>`,c,'')};
A.pay=id=>{const p=PAYS[id],o=p.st==='pending'||p.st==='new',[,c,t]=ST[p.st],r=(k,v)=>v?`<dt>${k}</dt><dd class="num">${v}</dd>`:'';
  sheet((p.st==='paid'?'+':'')+S(p.sum),tag(t,c)+`<dl class="dl">${r('Nomi',esc(p.title))}${r('To‘lov raqami','№'+p.id)}${r('Buyurtma',esc(p.ref))}${p.st==='paid'&&p.want!==p.sum?r('Kutilgan summa',S(p.want)):''}${r('Karta',esc(p.card))}${r('Boshlangan',p.made)}${r('Tasdiqlangan',p.done)}${p.owner?r('Sotuvchi',esc(p.oname)+' · '+p.owner):''}</dl>${o&&p.url?`<div class="go">${sbtn('To‘lov sahifasini nusxalash',act('copy',p.url),'alt','copy')}</div>`:''}`)};
const payEmpty=()=>PQ||PF?none('receipt','Hech narsa topilmadi',PQ?'Boshqa nom, summa yoki raqam bilan qidiring.':'Bu holatda to‘lov yo‘q.'):none('receipt','Hali to‘lov yo‘q','Mijoz to‘laganda shu yerda ko‘rinadi.',btn('To‘lov havolasi ochish',act('linkAdd'),'','plus'));
const payList=r=>r.list.length?`<div class="box" id="pl">${r.list.map(payLi).join('')}</div>${r.more?`<div style="margin-top:12px">${btn('Yana ko‘rsatish',act('more',r.list.at(-1).id),'alt')}</div>`:''}`:payEmpty();
V.pays=async()=>{const r=await api('pays',{f:PF,q:PQ});return `<h1>To‘lovlar</h1>`+find('pq','Nomi, summa yoki raqam',PQ)+seg(FIL,PF,'pf')+`<div id="pays">${payList(r)}</div><h2>Hisobot</h2><div class="box">${li('file','Excel fayl, 30 kun','Telegram chatingizga yuboriladi',act('csv'))}</div>`};
const payLoad=async()=>{const b=$('#pays');b.style.opacity=.5;try{const q=PQ,f=PF,r=await api('pays',{f,q});if(q!==PQ||f!==PF)return;PAYS={};b.innerHTML=payList(r)}finally{b.style.opacity=''}};
V.pays.after=()=>onFind('pq',q=>{PQ=q;payLoad().catch(e=>toast(e.message))});
A.pf=(k,_,b)=>{PF=k;b.parentNode.querySelectorAll('button').forEach(x=>{x.classList.toggle('a',x===b);x.setAttribute('aria-pressed',x===b)});return payLoad()};
A.more=async(id,_,b)=>{const r=await api('pays',{f:PF,q:PQ,before:+id});$('#pl').insertAdjacentHTML('beforeend',r.list.map(payLi).join(''));if(r.more)b.dataset.x0=r.list.at(-1).id;else b.remove()};
A.csv=async()=>{await api('csv');tg.buzz('success');toast('Telegram chatingizga yuborildi')};
