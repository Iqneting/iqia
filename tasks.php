<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';iqia_require_user();
header('Content-Type: text/html; charset=UTF-8');
?><!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Tareas · IQIA</title>
<style>*{box-sizing:border-box}body{font:16px system-ui;background:#fafaf9;color:#26262a;margin:0;padding:20px}main{max-width:800px;margin:auto}header{display:flex;justify-content:space-between;align-items:center;gap:12px}h1{font-size:25px}a{color:#166534}p,small{color:#68686f}textarea,button{font:inherit}textarea{width:100%;min-height:110px;resize:vertical;border:1px solid #ddd;border-radius:14px;padding:14px}button{background:white;border:1px solid #ddd;border-radius:12px;padding:10px 14px;cursor:pointer}button:disabled{opacity:.5;cursor:wait}.primary{background:#166534;color:white;border-color:#166534}.task{display:block;width:100%;text-align:left;margin:8px 0;overflow-wrap:anywhere}.task strong{display:block}.panel{margin-top:22px;padding:20px;border:1px solid #ddd;border-radius:18px;background:white}.actions{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin:12px 0}.steps span{font-size:12px;padding:8px;text-align:center;border-radius:8px;background:#eee}.steps .active{background:#166534;color:white}.steps .done{background:#dcfce7;color:#166534}.body{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.55}#status{min-height:24px}[hidden]{display:none!important}</style></head>
<body><main><header><a href="index.php">← Conversación</a><h1>Tareas IQIA</h1></header>
<p>Para investigaciones, análisis y trabajos complejos. Cada etapa queda guardada.</p><form id="new"><textarea id="objective" maxlength="4000" required placeholder="Describe el objetivo, requisitos y resultado que necesitas…"></textarea><div class="actions"><button class="primary" id="create">Iniciar tarea</button></div></form>
<p id="status" role="status"></p><div id="detail" class="panel" hidden><strong id="name"></strong><div class="steps" id="steps"></div><p id="state"></p><div class="actions"><button id="cancel" hidden>Cancelar</button><button id="retry" hidden>Reintentar</button><button id="document" hidden>Editar como documento</button></div><details id="plan-box" hidden><summary>Plan de trabajo</summary><div class="body" id="plan"></div></details><div id="result" class="body"></div></div>
<h2 style="font-size:18px">Mis tareas</h2><div id="list"></div></main>
<script>
const $=id=>document.getElementById(id),csrf=<?=json_encode($_SESSION['csrf'],JSON_HEX_TAG)?>;
let current=0,task=null,working=false,polling=false,creating=false,requestKey=null,requestText='',lastKick=0;
const labels={queued:'Pendiente',running:'En ejecución',completed:'Completada',failed:'Requiere reintento',cancelled:'Cancelada'},stages=['plan','execute','review'],titles=['Planificación','Ejecución','Revisión'];
async function api(action=null,body={},id=0){
 const r=await fetch('tasks-api.php'+(!action&&id?'?id='+id:''),{cache:'no-store',credentials:'same-origin',...(action?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action,...body})}:{})});
 if(r.status===401){location.href='login.php';throw new Error('Inicia sesión.');}
 const d=await r.json();if(!r.ok||d.error)throw new Error(d.error||'No se completó la operación.');return d;
}
function show(t){task=t;$('detail').hidden=false;$('name').textContent=t.objective;$('state').textContent=labels[t.status]||t.status;
 $('steps').replaceChildren();stages.forEach((s,i)=>{const el=document.createElement('span');el.textContent=titles[i];if(t.stage==='done'||stages.indexOf(t.stage)>i)el.className='done';else if(t.stage===s&&['queued','running'].includes(t.status))el.className='active';$('steps').append(el);});
 $('plan-box').hidden=!t.plan;$('plan').textContent=t.plan||'';$('result').textContent=t.result||'';$('cancel').hidden=!['queued','running'].includes(t.status);$('retry').hidden=t.status!=='failed';$('document').hidden=t.status!=='completed';
 if(t.error_message)$('state').textContent+=' · '+t.error_message;
}
async function refreshList(){const d=await api();$('list').replaceChildren();for(const t of d.tasks){const b=document.createElement('button');b.className='task';const title=document.createElement('strong');title.textContent=t.objective.length>120?t.objective.slice(0,120)+'…':t.objective;const s=document.createElement('small');s.textContent=labels[t.status]||t.status;b.append(title,s);b.onclick=()=>select(Number(t.id));$('list').append(b);}return d.tasks;}
async function select(id){current=id;history.replaceState(null,'','tasks.php?id='+id);await poll();}
async function poll(){
 if(polling||!current)return;polling=true;const id=current;
 try{const d=await api(null,{},id);if(current!==id)return;show(d.task);
 const bg=d.background||{},age=Number(d.task.age_seconds||0);
 if(!bg.job_worker_active&&bg.capacity_available!==false&&!d.task.retry_wait&&((d.task.status==='queued'&&age>=2)||(d.task.status==='running'&&age>=5))&&!working&&!document.hidden&&Date.now()-lastKick>=10000){
    working=true;lastKick=Date.now();api('kick',{id}).catch(e=>{$('status').textContent=e.message;}).finally(()=>{working=false;});
 }
 }catch(e){$('status').textContent=e.message;}finally{polling=false;}
}
$('new').onsubmit=async e=>{e.preventDefault();if(creating)return;creating=true;$('create').disabled=true;try{const objective=$('objective').value.trim();if(!requestKey||requestText!==objective){requestText=objective;requestKey=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');}const d=await api('create',{objective,request_key:requestKey});requestKey=null;$('objective').value='';$('status').textContent=d.detached?'Tarea registrada; el servidor intentará continuar independientemente de esta pantalla.':'Tarea registrada. Puedes regresar a ella si se interrumpe.';await select(Number(d.id));await refreshList();}catch(e){$('status').textContent=e.message;}finally{creating=false;$('create').disabled=false;}};
$('cancel').onclick=async()=>{if(!current)return;try{await api('cancel',{id:current});await poll();await refreshList();}catch(e){$('status').textContent=e.message;}};
$('retry').onclick=async()=>{try{await api('retry',{id:current});await poll();}catch(e){$('status').textContent=e.message;}};
$('document').onclick=()=>{if(task?.result){sessionStorage.setItem('iqia-document-draft',task.result);location.href='documents.php';}};
(async()=>{try{const rows=await refreshList();const id=Number(new URLSearchParams(location.search).get('id'))||Number(rows.find(t=>['queued','running'].includes(t.status))?.id)||0;if(id)await select(id);}catch(e){$('status').textContent=e.message;}})();
document.addEventListener('visibilitychange',()=>{if(!document.hidden){void poll();void refreshList().catch(()=>{});}});
window.addEventListener('online',()=>{void poll();});
setInterval(()=>{if(!document.hidden)void poll();},3000);setInterval(()=>{if(!document.hidden)void refreshList().catch(()=>{});},15000);
</script></body></html>
