try{const R=document.documentElement,L=localStorage;R.dataset.theme=L.getItem('eco-theme')==='dark'?'dark':'light';if(L.getItem('eco-rail')!=='closed')R.classList.add('rail-open')}catch(e){document.documentElement.dataset.theme='light'}
(()=>{
const of=window.fetch.bind(window);
window.fetch=(u,o={})=>of(u,{...o,headers:{'X-Requested-With':'fetch',...(o.headers||{})}}).then(r=>{if(r.status===401&&!String(u).includes('auth.php'))location.href='../login.html';return r});
const svg=p=>`<svg class="i" viewBox="0 0 24 24" aria-hidden="true">${p}</svg>`;
const I={panel:'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',moon:'<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/>',sun:'<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.4 1.4M17.6 17.6 19 19M19 5l-1.4 1.4M6.4 17.6 5 19"/>',home:'<path d="M3 11 12 3l9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',car:'<path d="M5 16V11l2-5h10l2 5v5M3 16h18M7 19v-3M17 19v-3"/>',list:'<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',plane:'<path d="M10 14 3 11V9l7 1 3-6h2l-1 7 6 2v2l-6-1-1 5 2 1v1l-3-1-3 1v-1l2-1Z"/>',calc:'<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h2M14 12h2M8 16h2M14 16h2"/>',bars:'<path d="M5 20V10M12 20V4M19 20v-7"/>',gear:'<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/>',users:'<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5S15.5 16.5 15.5 20M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2 .6 3.5 2.2 3.5 5"/>',out:'<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>'};
// [page, label, icon, role-needed]; page null = not built yet
const links=[['dashboard.html','Dashboard','home'],[null,'Live Vehicle Monitor','car'],[null,'Vehicle Records','list'],['aircraft.html','Aircraft Management','plane'],['factors.html','Emission Calculator','calc'],[null,'Reports & Analytics','bars'],['account.html','Settings','gear'],['users.html','User Management','users','admin']];
const here=location.pathname.split('/').pop()||'dashboard.html';
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const pretty=s=>String(s).replace(/_/g,' ').replace(/\b\w/g,c=>c.toUpperCase());
let t;const toast=m=>{let e=document.getElementById('toast');if(!e){e=document.createElement('div');e.id='toast';e.className='toast';e.setAttribute('role','status');document.body.appendChild(e)}
 e.textContent=m;e.classList.add('show');clearTimeout(t);t=setTimeout(()=>e.classList.remove('show'),2400)};
document.body.insertAdjacentHTML('afterbegin','<svg style="position:absolute;width:0;height:0" aria-hidden="true"><symbol id="leaf" viewBox="0 0 64 64"><path d="M32 58C14 54 6 38 10 18c18 0 26 14 22 40Z" fill="#46d273"/><path d="M32 58c-2-22 8-36 26-38 2 20-8 34-26 38Z" fill="#1a9a4b"/><path d="M32 58C28 44 22 32 12 22M32 58c1-14 8-26 22-34" stroke="#fff" stroke-opacity=".6" stroke-width="1.6" fill="none"/></symbol></svg>');
document.addEventListener('click',e=>{if(e.target.closest('[data-soon]')){e.preventDefault();toast('Coming soon')}});
const U=window.U={esc,pretty,toast,role:null,user:null};
const a=l=>{const t=`title="${l[1]}" aria-label="${l[1]}"`;return l[0]?`<a href="${l[0]}" ${t}${l[0]===here?' class="on" aria-current="page"':''}>${svg(I[l[2]])}<span class="t">${l[1]}</span></a>`:`<a href="#" data-soon ${t}>${svg(I[l[2]])}<span class="t">${l[1]}</span></a>`};
U.me=fetch('../api/auth.php?action=me').then(r=>r.ok?r.json():(location.href='../login.html',new Promise(()=>{}))).then(m=>{
 U.user=m;U.role=m.role;
 const top=links.filter(l=>l[1]!=='Settings'&&(!l[3]||l[3]===m.role)),set=links.find(l=>l[1]==='Settings'),ini=m.name.trim().split(/\s+/).map(w=>w[0]).slice(0,2).join('').toUpperCase();
 document.getElementById('rail').innerHTML='<div class="brand"><i><img src="../assets/img/logo-mark.png" alt="EcoTrack-WCC logo"></i><b>EcoTrack-WCC</b></div><button class="tg" id="tg" type="button"></button>'+top.map(l=>a(l)).join('')+'<div class="sp"></div><button class="tg" id="th" type="button"></button>'+a(set)+'<a href="#" id="lo" title="Logout" aria-label="Logout">'+svg(I.out)+'<span class="t">Logout</span></a><a class="me" href="account.html" title="My account" aria-label="My account"><i>'+ini+'</i><span class="t">'+esc(m.name)+'</span></a>';
 const R=document.documentElement,sv=(k,v)=>{try{localStorage.setItem(k,v)}catch(e){}},tg=document.getElementById('tg'),th=document.getElementById('th');
 const lab=(b,t,ic)=>{b.title=t;b.setAttribute('aria-label',t);b.innerHTML=svg(I[ic])+'<span class="t">'+t+'</span>'};
 const sTg=()=>{const o=R.classList.contains('rail-open');lab(tg,o?'Collapse sidebar':'Expand sidebar','panel');tg.setAttribute('aria-expanded',o)};
 const sTh=()=>{const d=R.dataset.theme==='dark';lab(th,d?'Light mode':'Dark mode',d?'sun':'moon')};
 tg.onclick=()=>{R.classList.toggle('rail-open');sv('eco-rail',R.classList.contains('rail-open')?'open':'closed');sTg()};
 th.onclick=()=>{R.dataset.theme=R.dataset.theme==='dark'?'light':'dark';sv('eco-theme',R.dataset.theme);sTh()};
 sTg();sTh();
 document.getElementById('lo').onclick=async e=>{e.preventDefault();await fetch('../api/auth.php?action=logout',{method:'POST'});location.href='../login.html'};
 return m});
})();
