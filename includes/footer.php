<?php if(isSuperAdmin()): ?>
  </div><!-- end .s-page -->
</div><!-- end .s-main -->
</div><!-- end .app-shell -->
<?php else: ?>
</div><!-- end .nav-page -->
</div><!-- end .nav-layout -->
<?php endif; ?>

<div class="toast" id="toastEl"><div class="toast-box" id="toastBox"></div></div>

<script>
const BASE='<?=BASE_URL?>';

/* ── Sidebar JS (admin only) ── */
const sidebar   = document.getElementById('sidebar');
const sOverlay  = document.getElementById('s-mob-overlay');
const sMobBtn   = document.getElementById('sMobBtn');
const sToggle   = document.getElementById('sidebarToggle');
if(sidebar && sToggle){
  sToggle.onclick = () => {
    if(window.innerWidth<=768){
      sidebar.classList.remove('mob-open');
      if(sOverlay) sOverlay.classList.remove('show');
    } else {
      sidebar.classList.toggle('collapsed');
    }
  };
}
if(sMobBtn){
  sMobBtn.onclick = () => {
    sidebar.classList.add('mob-open');
    if(sOverlay) sOverlay.classList.add('show');
  };
}
if(sOverlay){
  sOverlay.onclick = () => {
    sidebar.classList.remove('mob-open');
    sOverlay.classList.remove('show');
  };
}

/* ── Shared utils ── */
function toast(msg,t='ok'){
  const e=document.getElementById('toastEl'),b=document.getElementById('toastBox');
  b.textContent=msg;
  b.style.background=t==='err'?'#ef4444':t==='info'?'#2563eb':t==='warn'?'#d97706':'#16a34a';
  e.classList.add('on');setTimeout(()=>e.classList.remove('on'),3000);
}
function openM(id){const m=document.getElementById(id);if(m)m.classList.add('on');}
function closeM(id){const m=document.getElementById(id);if(m)m.classList.remove('on');}
document.addEventListener('click',e=>{if(e.target.classList.contains('mdl'))e.target.classList.remove('on');});
function xcsv(tid,fn){
  const t=document.getElementById(tid);if(!t)return;
  let c='';t.querySelectorAll('tr').forEach(r=>{c+=[...r.querySelectorAll('th,td')].map(x=>'"'+x.innerText.replace(/"/g,'""')+'"').join(',')+'\n';});
  const a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['\uFEFF'+c],{type:'text/csv'}));a.download=fn;a.click();toast('Exported!');
}
function setClock(){const e=document.getElementById('lc');if(e)e.textContent=new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});}
setInterval(setClock,1000);setClock();
function startCD(iso){
  const h=document.getElementById('cd-h'),m=document.getElementById('cd-m'),s=document.getElementById('cd-s');
  if(!h)return;
  const tgt=new Date(iso).getTime();
  const tick=()=>{
    const d=tgt-Date.now();
    if(d<=0){h.textContent=m.textContent=s.textContent='00';return;}
    const p=n=>String(Math.floor(n)).padStart(2,'0');
    h.textContent=p(d/3600000);m.textContent=p((d%3600000)/60000);s.textContent=p((d%60000)/1000);
  };setInterval(tick,1000);tick();
}
function makeQR(id,url,sz){const el=document.getElementById(id);if(!el||!url)return;el.innerHTML='';new QRCode(el,{text:url,width:sz||200,height:sz||200,colorDark:'#000',colorLight:'#fff',correctLevel:QRCode.CorrectLevel.H});}
function dlQR(id){const c=document.querySelector('#'+id+' canvas');if(!c){toast('Generate first','err');return;}const a=document.createElement('a');a.download='qr.png';a.href=c.toDataURL();a.click();toast('Downloaded!');}
function handleLogout(e){
  if(e)e.preventDefault();
  const ol=document.getElementById('logout-overlay');
  ol.style.display='flex';
  setTimeout(()=>ol.style.opacity='1',10);
  setTimeout(()=>window.location.href=BASE+'/logout.php',1000);
}
</script>
</body></html>
