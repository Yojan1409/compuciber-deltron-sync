(function(){'use strict';
const normalize=s=>(s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
function enhance(root){
  root.querySelectorAll('table.widefat').forEach(table=>{
    if(table.dataset.ccdsNoFilter!==undefined||table.dataset.ccdsFiltered||!table.tHead||table.tHead.rows.length!==1||table.tBodies.length!==1)return;
    const body=table.tBodies[0], rows=Array.from(body.rows), headers=Array.from(table.tHead.rows[0].cells);
    if(rows.length<2||headers.length<2||rows.some(r=>r.cells.length!==headers.length||r.querySelector('input,button,select,textarea')||Array.from(r.cells).some(c=>c.colSpan!==1||c.rowSpan!==1)))return;
    table.dataset.ccdsFiltered='1';const bar=document.createElement('div');bar.className='ccds-table-filter';
    const txt=document.createElement('input');txt.type='search';txt.placeholder='Buscar en filas cargadas';txt.setAttribute('aria-label','Buscar en filas cargadas');bar.append(txt);
    const selects=[]; headers.forEach((h,i)=>{
      const values=Array.from(new Set(rows.map(r=>r.cells[i].textContent.trim()))).sort((a,b)=>a.localeCompare(b,'es',{numeric:true}));
      if(values.length<2||values.length>50||values.some(v=>v.length>120))return;
      const s=document.createElement('select');s.setAttribute('aria-label','Filtrar '+h.textContent.trim());s.add(new Option(h.textContent.trim()+': todos',''));values.forEach(v=>{const o=new Option(v||'(vacío)',JSON.stringify(v));s.add(o);});bar.append(s);selects.push([i,s]);
    });
    const counter=document.createElement('span');counter.setAttribute('role','status');const clear=document.createElement('button');clear.type='button';clear.className='button';clear.textContent='Limpiar';bar.append(clear,counter);table.parentNode.insertBefore(bar,table);
    const apply=()=>{let count=0;rows.forEach(r=>{const ok=normalize(r.textContent).includes(normalize(txt.value))&&selects.every(([i,s])=>!s.value||r.cells[i].textContent.trim()===JSON.parse(s.value));r.hidden=!ok;r.style.display=ok?'':'none';if(ok)count++;});counter.textContent=`${count}/${rows.length} filas cargadas. No consulta API.`;};
    txt.addEventListener('input',apply);selects.forEach(([,s])=>s.addEventListener('change',apply));clear.addEventListener('click',()=>{txt.value='';selects.forEach(([,s])=>s.value='');apply();});apply();
  });
}
function init(){if(!document.body.classList.contains('ccds-admin-screen'))return;enhance(document);let pending=false;new MutationObserver(m=>{if(pending||!m.some(x=>Array.from(x.addedNodes).some(n=>n.nodeType===1&&(n.matches('table.widefat')||n.querySelector('table.widefat')))))return;pending=true;requestAnimationFrame(()=>{pending=false;enhance(document);});}).observe(document.body,{childList:true,subtree:true});}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
document.addEventListener('click',async e=>{
 const pick=e.target.closest('[data-explorer-select]');if(pick){const parent=pick.closest('[data-ccds-explorer-batch]');if(!parent||parent.querySelector('[data-explorer-verify]').disabled)return;const boxes=Array.from(parent.querySelectorAll('input[data-explorer-id]'));boxes.forEach(b=>b.checked=false);const selected=boxes.filter(b=>b.dataset.explorerCached==='missing').slice(0,5);selected.forEach(b=>b.checked=true);parent.querySelector('[data-explorer-status]').textContent=selected.length+' campañas sin detalle seleccionadas.';return;}
 const btn=e.target.closest('[data-explorer-verify]');if(!btn)return;const parent=btn.closest('[data-ccds-explorer-batch]');if(!parent||btn.disabled)return;
 const items=Array.from(parent.querySelectorAll('input[data-explorer-id]:checked'));const status=parent.querySelector('[data-explorer-status]');
 if(!items.length||items.length>5){status.textContent='Selecciona de 1 a 5 campañas.';return;}
 if(!window.confirm('Consultar '+items.length+' detalles como máximo, sujeto a cuotas. No se publicarán ofertas. ¿Continuar?'))return;
 btn.disabled=true;items.forEach(x=>x.disabled=true);let n=0;
 try{for(const box of items){status.textContent=`Consultando ${n+1}/${items.length}: ${box.dataset.explorerId}`;const data=new URLSearchParams({action:'ccds_explorer_probe',nonce:parent.dataset.nonce,run:parent.dataset.run,id:box.dataset.explorerId,sku:box.dataset.explorerSku});const response=await fetch(parent.dataset.url,{method:'POST',credentials:'same-origin',body:data});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.data?.message||'Consulta no confirmada');n++;box.checked=false;status.textContent=`${n}/${items.length}: ${result.data.message}`;}status.textContent=`${n}/${items.length} detalles listos. Pulsa Buscar para actualizar los resultados.`;}
 catch(err){status.textContent=`Detenido tras ${n} consultas confirmadas: ${err.message}. No se reintenta automáticamente.`;}finally{btn.disabled=false;items.forEach(x=>x.disabled=false);}
});})();
