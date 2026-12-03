/* VINYL UKRAINE — банер cookie і Google Analytics лише після згоди.
   Поки GA_ID порожній, аналітики немає, cookie не ставляться і банер не показується.
   Щоб увімкнути: вписати ідентифікатор вимірювання, наприклад 'G-XXXXXXXXXX'. */
(function(){
  var GA_ID = '';
  if(!GA_ID) return;
  var KEY = 'vu-consent', v = null;
  try{ v = localStorage.getItem(KEY); }catch(e){}
  function loadGA(){
    if(window.__vuGA) return; window.__vuGA = 1;
    var s = document.createElement('script'); s.async = true; s.src = 'https://www.googletagmanager.com/gtag/js?id=' + GA_ID; document.head.appendChild(s);
    window.dataLayer = window.dataLayer || []; function gtag(){ dataLayer.push(arguments); }
    gtag('js', new Date()); gtag('config', GA_ID, {anonymize_ip: true});
  }
  if(v === 'yes'){ loadGA(); return; }
  if(v === 'no') return;
  var b = document.createElement('div');
  b.setAttribute('role','dialog'); b.setAttribute('aria-label','Cookie');
  b.style.cssText = 'position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom,0px));z-index:50;max-width:620px;margin:0 auto;padding:14px 16px;border-radius:14px;background:var(--card-bg,#fff);color:var(--text,#1c1a17);border:1px solid var(--border,#e4ddd1);box-shadow:0 4px 20px rgba(0,0,0,.2);font:13.5px/1.45 -apple-system,Segoe UI,Roboto,Arial,sans-serif';
  b.innerHTML = '<div style="font-weight:700;margin-bottom:4px">Ми використовуємо файли cookie</div>'
    + '<div>Сайт використовує аналітику Google Analytics для статистики відвідувань. Вона вмикається лише за вашою згодою. Докладніше — у <a href="/konfidentsiinist/" style="color:var(--accent-dark,#8f3820)">Політиці конфіденційності</a>.</div>'
    + '<div style="display:flex;gap:8px;margin-top:10px"><button type="button" data-v="yes" style="flex:1;padding:9px;border:0;border-radius:10px;background:var(--accent,#b5482b);color:#fff;font:600 14px inherit;cursor:pointer">Прийняти</button>'
    + '<button type="button" data-v="no" style="flex:1;padding:9px;border:1px solid var(--border,#e4ddd1);border-radius:10px;background:transparent;color:inherit;font:14px inherit;cursor:pointer">Відхилити</button></div>';
  b.addEventListener('click', function(e){
    var t = e.target.closest('button[data-v]'); if(!t) return;
    var c = t.getAttribute('data-v'); try{ localStorage.setItem(KEY, c); }catch(x){}
    b.remove(); if(c === 'yes') loadGA();
  });
  document.body.appendChild(b);
})();
