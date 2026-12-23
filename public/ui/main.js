// Ishga tushish
(async()=>{
  if(!INIT){document.body.classList.add('nonav');app.innerHTML=none('plane','Telegram ichida oching','Bu sahifa faqat Tushdi boti orqali ochiladi.',`<a class="btn" href="https://t.me/${BOT}">Botni ochish</a>`);return}
  tg.start(back);const g=/^([a-z]+?)(\d*)$/.exec(new URLSearchParams(location.search).get('go')||'');
  try{ME=await api('boot');RULES=ME.rules;await setLang(ME.lang).catch(()=>{})}catch(e){document.body.classList.add('nonav');app.innerHTML=none('shield','Ochilmadi',esc(e.message),'<button class="btn" onclick="location.reload()">Qayta urinish</button>');return}
  const st=tgTry(()=>sessionStorage.getItem('tab'));cur=ME.terms?[TI(st)>=0&&!g?st:'home']:['terms'];
  if(g&&V[g[1]]&&g[1]!=='terms'&&(ME.terms||['claim','claims','offer','help'].includes(g[1]))){if(TI(g[1])<0)stack=[cur];cur=g[2]?[g[1],+g[2]]:[g[1]]}
  show()})();
window.addEventListener('pageshow',e=>{if(e.persisted)again()});
