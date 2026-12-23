// Telegram Mini App SDK bilan ishlash. Eski klientlarda yo‘q usullar xato bermasin.
const TG=window.Telegram&&Telegram.WebApp,INIT=TG?TG.initData:'';
const tgTry=f=>{try{return f()}catch{}};
const tg={
  start(onBack){tgTry(()=>sessionStorage.setItem('tgapp','1'));TG.ready();TG.expand();document.body.classList.add('tg');tgTry(()=>TG.BackButton.onClick(onBack));tgTry(()=>TG.disableVerticalSwipes());tg.paint();tgTry(()=>TG.onEvent('themeChanged',tg.paint))},
  paint(){tgTry(()=>TG.setHeaderColor('#050909'));tgTry(()=>TG.setBackgroundColor('#050909'));tgTry(()=>TG.setBottomBarColor('#050909'))},
  back(on){tgTry(()=>TG.BackButton[on?'show':'hide']())},
  guard(on){tgTry(()=>TG[on?'enableClosingConfirmation':'disableClosingConfirmation']())}, // yozilayotgan forma yopilib ketmasin
  buzz(t){tgTry(()=>t==='tap'?TG.HapticFeedback.impactOccurred('light'):TG.HapticFeedback.notificationOccurred(t))},
  open(u){try{TG.openTelegramLink(u)}catch{open(u)}},
  link(u){try{TG.openLink(u)}catch{open(u)}},
  photo(){const p=tgTry(()=>TG.initDataUnsafe.user.photo_url);return /^https:\/\//.test(p||'')?p:''},
};
