(function(){'use strict';
const p=window.HC_DEMO_PAGE;if(!p)return;const manifest=p.manifest||{},roles=p.roles||{};
const el=(tag,attrs={},content='')=>{const n=document.createElement(tag);for(const [k,v] of Object.entries(attrs)){if(k==='className')n.className=v;else n.setAttribute(k,v);}if(content)n.innerHTML=content;return n;};
const path=(role,key)=>'../'+role+'/'+key+'.html';
const close=()=>{panel.classList.remove('open');shade.classList.remove('open');document.body.style.removeProperty('overflow')};
let bar=el('div',{className:'hc-demo-banner','data-demo-ui':'1'});bar.innerHTML='<span style="color:#80d1d7;font-weight:700">DEMO</span><span style="font-size:11px">'+p.title+'</span>';
const openbtn=el('button',{'type':'button','aria-label':'فتح دليل صفحات الديمو'},'☷ المسارات');bar.append(openbtn);document.body.append(bar);
const shade=el('div',{className:'hc-navbackdrop','data-demo-ui':'1'}),panel=el('aside',{className:'hc-navpanel','data-demo-ui':'1',role:'dialog','aria-label':'التنقل بين شاشات العرض','aria-modal':'true'});document.body.append(shade,panel);
const hrefRole=(r)=>'../'+r+'/index.html';
const rolebuttons=Object.keys(roles).map(r=>'<a '+(p.role===r?'class="selected" ':'')+'href="'+hrefRole(r)+'">'+roles[r].title+'</a>').join('');
const items=roles[p.role].flow.map((key,i)=>{let info=manifest[p.role+'/'+key]||{};return '<a class="hc-navitem '+(p.key===key?'current':'')+'" href="'+path(p.role,key)+'"><span class="hc-navnum">'+(i+1)+'</span><span>'+info.title+'</span></a>'}).join('');
const flow=roles[p.role].flow;const ix=flow.indexOf(p.key);const back=ix>0?path(p.role,flow[ix-1]):hrefRole(p.role),next=ix<flow.length-1?path(p.role,flow[ix+1]):hrefRole(p.role);
panel.innerHTML='<div class="hc-navhead"><b>HomeCare · واجهات العرض</b><button type="button" aria-label="إغلاق">✕</button></div><h3 class="hc-navtitle">'+p.title+'</h3><p class="hc-navdesc">تصميم تفاعلي للمعاينة فقط — ليس نظامًا طبيًا أو ماليًا حيًا</p><div class="hc-navrole">'+rolebuttons+'</div><div>'+items+'</div><div class="hc-navfoot"><a class="secondary" href="'+back+'">السابق →</a><a href="'+next+'">التالي ←</a></div><p style="font-size:11px;color:#708398;margin:24px 0">الرجوع إلى <a href="../index.html" style="color:#146ca5;text-decoration:underline">فهرس الديمو الرئيسي</a></p>';
const open=()=>{panel.classList.add('open');shade.classList.add('open');document.body.style.overflow='hidden'};openbtn.addEventListener('click',open);panel.querySelector('button').addEventListener('click',close);shade.addEventListener('click',close);document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
const toast=(msg)=>{let t=document.getElementById('hc-demo-toast');if(!t){t=el('div',{id:'hc-demo-toast','data-demo-ui':'1'});t.style.cssText='position:fixed;bottom:65px;left:12px;z-index:2147483559;background:#173954;color:white;padding:12px 15px;border-radius:12px;max-width:350px;font-size:12px;line-height:1.75;direction:rtl;font-family:var(--font);box-shadow:0 10px 30px #05152980';document.body.append(t);}t.textContent=msg;t.hidden=false;clearTimeout(window.__hcToastT);window.__hcToastT=setTimeout(()=>t.hidden=true,4200)};
// Route only explicitly marked demo CTAs. Other Stitch controls remain as originally authored mock UI.
document.addEventListener('click',e=>{
 const btn=e.target.closest('[data-hc-demo-href]');if(btn){e.preventDefault();e.stopImmediatePropagation();const link=btn.getAttribute('data-hc-demo-href');window.location.assign(link);return;}
 const contact=e.target.closest('a[data-hc-demo-contact]');if(contact){e.preventDefault();e.stopImmediatePropagation();toast('دي معاينة تصميم فقط: تم تعطيل الاتصالات والروابط المباشرة لأرقام الطوارئ والأرقام التجريبية. في طوارئ حقيقية استخدم الهاتف مباشرة.');return;}
 // Existing action buttons with mock payment/SOS/clinical confirmation continue to show their static UI; do not simulate server success.
},true);
// Alert on demo SOS page, without faking emergency dispatch. Intercept prolonged SOS control before existing handlers.
if(p.role==='patient'&&p.key==='sos'){
 const sos=[...document.querySelectorAll('button')].find(b=>b.textContent.includes('SOS')&&b.textContent.includes('اضغط'));
 if(sos){['pointerdown','touchstart','mousedown','click'].forEach(ev=>sos.addEventListener(ev,e=>{e.preventDefault();e.stopImmediatePropagation();if(ev==='click')toast('نموذج SOS للعرض فقط — لا يُرسل أي استغاثة فعلية.');},true));}
}
})();