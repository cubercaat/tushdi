// Server bilan aloqa. Kimligini faqat imzolangan initData aytadi, brauzerda hech qanday sir saqlanmaydi.
async function api(a,d={}){let r;
  try{r=await fetch('app.php',{method:'POST',headers:{'Content-Type':'application/json','X-Init':INIT},body:JSON.stringify({...d,a})})}catch{throw Error('Internet yo‘q. Qayta urinib ko‘ring')}
  if(a==='file'&&r.ok)return r.blob();
  const j=await r.json().catch(()=>({error:'Serverda xatolik. Birozdan keyin urinib ko‘ring'}));
  if(!r.ok)throw Error(j.error||'Xatolik');return j}
async function upload(file){let r;const f=new FormData;f.append('file',file);
  try{r=await fetch('app.php?up=1',{method:'POST',headers:{'X-Init':INIT},body:f})}catch{throw Error('Internet yo‘q. Qayta urinib ko‘ring')}
  const j=await r.json().catch(()=>({error:'Fayl juda katta yoki yuklanmadi'}));if(!r.ok)throw Error(j.error||'Xatolik');return j}
const pay=async(a,d)=>{location.href=(await api(a,d)).url};
