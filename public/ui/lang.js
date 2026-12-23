// Til qatlami. Ekranlar o‘zbekcha yoziladi, ru/en lug‘ati (ui/ru.js, ui/en.js) tayyor sahifa ustidan qo‘llanadi.
// Kalit o‘zbekcha matn, {} o‘rnida istalgan qiymat turadi. Lug‘atda yo‘q matn o‘zbekcha qoladi.
const LANGS=[['uz','O‘zbekcha'],['ru','Русский'],['en','English']];
let DICT=null,TPL=[],TC=new Map();window.WORDS={};
const nrm=s=>s.replace(/[‘’]/g,"'").replace(/\u00a0/g,' '),lib=u=>new Promise((ok,no)=>{const s=document.createElement('script');s.src=u;s.onload=ok;s.onerror=()=>no(Error('Yuklanmadi, qayta bosing'));document.head.append(s)});
function T(s){if(!DICT)return s;const t=s.trim();if(!t||!/\p{L}/u.test(t))return s;let r=TC.get(t);if(r===undefined){r=look(nrm(t));if(r===null)(window.MISS??=new Set).add(nrm(t));TC.set(t,r)}return r===null?s:s.replace(t,()=>r)}
function look(n){if(DICT[n]!==undefined)return DICT[n];for(const[re,v]of TPL){const m=re.exec(n);if(m){let i=1;return v.replace(/\{\}/g,()=>{const p=m[i++]??'';return look(p)??p})}}return null}
// Qisqa birliklar («{} kod», «{} kun») faqat raqamga qo‘llanadi, mahsulot nomiga tegmaydi
const NOTR='.msg:not(.system),.key,[translate=no],textarea,script,style,svg';
function trNode(n){if(n.nodeType===3){const p=n.parentElement;if(!p||p.closest(NOTR))return;const v=T(n.data);if(v!==n.data)n.data=v;return}
  if(n.nodeType!==1||n.matches('script,style,svg'))return;const w=document.createTreeWalker(n,5);let x=n;do{if(x.nodeType===3)trNode(x);else for(const a of['placeholder','aria-label','alt'])if(x.hasAttribute(a)){const o=x.getAttribute(a),v=T(o);if(v!==o)x.setAttribute(a,v)}}while(x=w.nextNode())}
new MutationObserver(l=>{if(DICT)for(const m of l)m.type==='characterData'?trNode(m.target):m.addedNodes.forEach(trNode)}).observe(document.body,{childList:true,characterData:true,subtree:true});
async function setLang(l){document.documentElement.lang=l;if(l==='uz'){DICT=null;return}if(!WORDS[l])await lib(`ui/${l}.js?v=${LV[l]||0}`);DICT=WORDS[l];TC.clear();const q=s=>s.replace(/[.*+?^$()|[\]\\]/g,'\\$&'),one=k=>k.indexOf('{}')===k.lastIndexOf('{}');TPL=Object.keys(DICT).filter(k=>k.includes('{}')).sort((a,b)=>b.length-a.length).map(k=>[new RegExp('^'+q(k).replace(/\{\}/g,'(.+?)').replace(one(k)?/^\(\.\+\?\)(?=.{1,14}$)/:/$^/,'([+\\d].*?)')+'$','u'),DICT[k]])}
const langSet=async l=>{await api('set_lang',{l});ME.lang=l;await setLang(l);$('#nav').innerHTML='';tg.buzz('success');show()};
const langSeg=()=>seg(LANGS,ME.lang||'uz','lang');
