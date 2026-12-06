<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
iqia_require_user();
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#fafaf9">
<title>IQIA — Tu asistente inteligente</title>
<style>
:root{font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#202124;background:#fafaf9;color-scheme:light;--muted:#64676c;--line:#e5e5e5}
*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:flex;flex-direction:column}button,textarea{font:inherit}button{cursor:pointer}button:focus-visible,textarea:focus-visible{outline:3px solid #808bff;outline-offset:3px}
header{height:72px;padding:0 clamp(18px,4vw,48px);display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{font-size:22px;font-weight:750;letter-spacing:-1px}.brand span{color:#71717a}.status{font-size:12px;color:var(--muted);display:flex;align-items:center;gap:7px}.dot{width:7px;height:7px;border-radius:50%;background:#a16207}
main{flex:1;display:grid;place-items:center;padding:20px 18px 90px}.center{width:min(100%,680px);text-align:center}.mark{width:60px;height:60px;margin:0 auto 26px;display:grid;place-items:center;border:1px solid var(--line);background:white;border-radius:20px;font-size:25px;font-weight:700;letter-spacing:-2px}h1{font-size:clamp(29px,5vw,43px);letter-spacing:-1.8px;line-height:1.12;margin:0 0 12px;font-weight:620}p{color:var(--muted);font-size:15px;line-height:1.6;margin:0 auto 30px}
.composer{background:white;border:1px solid #dedede;border-radius:24px;box-shadow:0 6px 26px #00000008;padding:16px;text-align:left}textarea{border:0;resize:vertical;width:100%;min-height:62px;max-height:180px;background:transparent;color:inherit;padding:5px;display:block;outline:none}textarea:focus-visible{outline:none}.composer:focus-within{border-color:#a1a1aa}.actions{display:flex;justify-content:flex-end;align-items:center;gap:9px}.icon{display:grid;place-items:center;width:43px;height:43px;border:1px solid var(--line);border-radius:50%;background:white;color:#252525}.send{background:#222;color:white;border-color:#222}.icon svg{width:21px;height:21px}.note{font-size:12px;color:var(--muted);margin:14px auto 0;min-height:40px}.notice{font-size:14px;margin:10px auto 0;max-width:580px;color:#854d0e;min-height:24px;line-height:1.5}footer{text-align:center;color:var(--muted);font-size:12px;padding:16px 18px calc(16px + env(safe-area-inset-bottom))}@media(max-width:480px){header{height:64px}main{padding-bottom:60px}.mark{margin-bottom:20px}.composer{border-radius:20px}}
.thread{display:flex;flex-direction:column;gap:18px;text-align:left;margin:0 0 22px;max-height:55dvh;overflow:auto;padding:8px 4px}.thread:empty{display:none}.message{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.6;font-size:15px;max-width:100%;padding:12px 15px}.message.user{align-self:flex-end;background:#e9e9e7;border-radius:18px;max-width:90%}.message.assistant{align-self:stretch}.message a{color:#166534}.busy{opacity:.65}button:disabled{opacity:.5;cursor:wait}main.active{align-items:start;padding-top:12px}.active .mark,.active h1,.active .intro{display:none}.active .composer{position:sticky;bottom:12px}.error{color:#991b1b}

.thinking[hidden]{display:none!important}.thinking{position:fixed;inset:0;z-index:50;display:grid;place-items:center;background:rgba(250,248,253,.80);backdrop-filter:blur(5px);pointer-events:none;text-align:center;padding:16px}.thinking-inner{width:min(90vw,420px);display:grid;justify-items:center;animation:iq-enter .25s ease-out}.brain-art{width:min(65vw,270px);max-height:40dvh;overflow:visible;filter:drop-shadow(0 0 28px #d7a5ff66)}.brain-float{animation:iq-float 3.1s ease-in-out infinite;transform-origin:50% 50%}.brain-eyes{transform-box:fill-box;transform-origin:center;animation:iq-blink 5s infinite}.brain-orbit{stroke-dasharray:11 260;animation:iq-orbit 2.5s linear infinite}.brain-star{transform-box:fill-box;transform-origin:center;animation:iq-spark 2s ease-in-out infinite}.brain-star.second{animation-delay:.8s}.thinking-title{font-size:clamp(19px,4.5vw,27px);font-weight:720;color:#56327b;letter-spacing:-.6px;margin-top:8px}.thinking-sub{color:#77648b;font-size:14px;margin:8px 0 0}.thinking-dots{display:flex;gap:9px;margin:20px auto 0}.thinking-dots i{width:8px;height:8px;border-radius:50%;background:#b780ea;animation:iq-spark 1.3s infinite}.thinking-dots i:nth-child(2){animation-delay:.2s}.thinking-dots i:nth-child(3){animation-delay:.4s}@keyframes iq-enter{from{opacity:0;transform:scale(.96)}to{opacity:1;transform:scale(1)}}@keyframes iq-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-9px)}}@keyframes iq-blink{0%,44%,49%,100%{transform:scaleY(1)}46%,47%{transform:scaleY(.09)}}@keyframes iq-orbit{to{stroke-dashoffset:-271}}@keyframes iq-spark{0%,100%{opacity:.42;transform:scale(.8)}50%{opacity:1;transform:scale(1.18)}}@media(prefers-reduced-motion:reduce){.thinking-inner,.brain-float,.brain-eyes,.brain-orbit,.brain-star,.thinking-dots i{animation:none}}

.doc-action{margin-top:12px;padding:7px 12px;border-radius:10px;border:1px solid #d8d8df;background:white;font-size:12px;color:#56516a}
</style>
</head>
<body>
<header><div class="brand">IQ<span>IA</span></div><a href="tasks.php" style="font-size:13px;color:#166534;text-decoration:none">Tareas</a><?php if($_SESSION['role']==='owner'): ?><a href="settings.php" style="font-size:13px;color:#166534;text-decoration:none">Configurar IA</a><a href="evaluation-report.php" style="font-size:13px;color:#166534;text-decoration:none">Evaluación</a><?php endif; ?><form method="post" action="login.php"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="logout"><button class="icon" type="submit" aria-label="Cerrar sesión" title="Cerrar sesión">↗</button></form></header>
<main><section class="center" aria-labelledby="welcome">
<div class="mark" aria-hidden="true">iq.</div>
<h1 id="welcome">¿En qué te puedo ayudar?</h1>
<p class="intro">Tu asistente inteligente de trabajo.</p>
<div class="thread" id="thread" role="log" aria-live="polite"></div>
<form class="composer" id="composer">
<textarea id="message" aria-label="Escribe una instrucción" placeholder="Escribe lo que necesitas..." maxlength="4000" rows="2"></textarea>
<div class="actions">
<button class="icon" type="button" id="voice" aria-label="Conversar por voz" title="Conversar por voz"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3m-3 0h6"/></svg></button>
<button class="icon send" type="submit" aria-label="Enviar mensaje" title="Enviar mensaje"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>
</div></form>
<div id="notice" class="notice" role="status" aria-live="polite"></div>
<p class="note">Las conversaciones completadas se guardan en tu cuenta privada. La voz se habilitará después.</p>
</section></main>
<footer>IQIA · IQneting</footer>
<div class="thinking" id="thinking" hidden aria-hidden="true">
<div class="thinking-inner">
<svg class="brain-art" viewBox="0 0 280 245" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<defs>
<linearGradient id="iq-brain" x1="0" y1="0" x2=".9" y2="1"><stop stop-color="#ffd7e8"/><stop offset=".48" stop-color="#f49bc6"/><stop offset="1" stop-color="#d87ab9"/></linearGradient>
<linearGradient id="iq-lobe" x1="0" y1="0" x2=".9" y2="1"><stop stop-color="#ffe8f3"/><stop offset="1" stop-color="#e88ac0"/></linearGradient>
<radialGradient id="iq-glow"><stop stop-color="#e2b4ff" stop-opacity=".56"/><stop offset="1" stop-color="#e2b4ff" stop-opacity="0"/></radialGradient>
<linearGradient id="iq-ring"><stop stop-color="#fff4cb"/><stop offset="1" stop-color="#cb95ff"/></linearGradient>
</defs>
<ellipse cx="140" cy="115" rx="138" ry="106" fill="url(#iq-glow)"/>
<ellipse cx="140" cy="218" rx="64" ry="9" fill="#9e6cbe" opacity=".13"/>
<g class="brain-float">
<path d="M18 136C-1 94 91 60 169 74s119 48 81 80" fill="none" stroke="url(#iq-ring)" stroke-width="3" opacity=".8"/>
<path d="M117 172q0 24 20 29q15-8 16-28" fill="#da87b9" stroke="#c16ba5" stroke-width="2"/>
<path d="M138 43C123 22 96 29 87 43C61 37 44 55 46 75C25 84 21 104 32 122C23 145 39 164 60 164C71 188 96 193 117 178Q140 197 162 179C187 194 209 180 217 164C243 161 254 143 245 124C259 100 246 80 230 74C230 53 210 39 190 44C176 24 153 27 138 43Z" fill="url(#iq-brain)" stroke="#d183b7" stroke-width="2.5"/>
<g fill="url(#iq-lobe)" stroke="#d68aba" stroke-width="2">
<path d="M138 43C119 27 99 34 91 53C70 43 49 58 53 80Q30 95 43 116Q30 146 59 157Q73 177 94 165Q119 185 139 166Z"/>
<path d="M140 43C157 29 179 33 188 53C210 44 231 57 226 81Q248 93 237 116Q249 144 219 157Q207 177 185 165Q161 184 141 166Z"/>
</g>
<g fill="none" stroke="#c977ae" stroke-width="3.2" stroke-linecap="round" opacity=".64">
<path d="M91 53Q82 66 88 78M53 80Q64 78 70 89M43 116Q54 109 65 115M59 157Q74 155 79 143M94 165Q103 152 100 146M119 45Q107 57 112 74M188 53Q200 66 193 78M226 81Q216 78 209 89M237 116Q227 110 219 115M219 157Q204 155 199 143M185 165Q175 153 179 146M161 45Q174 56 168 72M139 43Q133 62 140 78"/>
</g>
<ellipse cx="79" cy="134" rx="16" ry="8" fill="#f781aa" opacity=".42"/><ellipse cx="201" cy="134" rx="16" ry="8" fill="#f781aa" opacity=".42"/>
<g fill="#fff" fill-opacity=".27" stroke="#8654b4" stroke-width="4"><circle cx="105" cy="105" r="28"/><circle cx="175" cy="105" r="28"/><path d="M133 104Q140 96 147 104" fill="none"/><path d="M77 101L60 94M203 101L220 94" fill="none" stroke-linecap="round"/></g>
<g class="brain-eyes"><ellipse cx="105" cy="106" rx="12" ry="16" fill="#49265f"/><ellipse cx="175" cy="106" rx="12" ry="16" fill="#49265f"/><circle cx="109" cy="101" r="4" fill="white"/><circle cx="179" cy="101" r="4" fill="white"/></g>
<path d="M126 142Q140 149 154 142Q150 160 140 161Q130 160 126 142Z" fill="#7e345e"/><path d="M131 155Q140 150 149 155Q144 162 140 162Q136 161 131 155" fill="#ffadbc"/>
<path d="M18 136C37 184 182 192 250 154" fill="none" stroke="url(#iq-ring)" stroke-width="4" stroke-linecap="round"/>
<path class="brain-orbit" d="M18 136C37 184 182 192 250 154C286 109 196 64 114 75C41 84 5 105 18 136" pathLength="271" fill="none" stroke="#fff" stroke-width="5.5" stroke-linecap="round"/>
<path class="brain-star" d="M37 33Q39 44 49 46Q39 48 37 59Q35 48 25 46Q35 44 37 33" fill="#ffdc8d"/>
<path class="brain-star second" d="M247 39Q249 51 261 53Q249 55 247 67Q245 55 233 53Q245 51 247 39" fill="#d7a1ff"/>
</g></svg>
<div class="thinking-title">IQIA está razonando…</div>
<div class="thinking-sub" id="thinking-time">Preparando tu respuesta</div>
<div class="thinking-dots"><i></i><i></i><i></i></div>
</div></div>

<script>
'use strict';
const notice=document.getElementById('notice'),message=document.getElementById('message'),thread=document.getElementById('thread'),form=document.getElementById('composer'),send=form.querySelector('button[type=submit]');
const csrf=<?=json_encode($_SESSION['csrf'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
let pending=false,learning=false;
const canEvaluate=<?=json_encode($_SESSION['role']==='owner')?>;
let evaluating=false,evalFinished=false;
async function autoEvaluate(){
 if(!canEvaluate||evalFinished||evaluating||pending||learning||document.hidden)return;
 evaluating=true;
 try{
  const r=await fetch('evaluation-api.php',{method:'POST',cache:'no-store',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:'{}',keepalive:true});
  if(r.status===401||r.status===403){evalFinished=true;return;}
  if(!r.ok){evalFinished=true;return;}
  const d=await r.json();if(d.disabled||d.diagnostic_paused||d.done===d.total&&!d.busy)evalFinished=true;
 }catch(e){evalFinished=true;}finally{evaluating=false;}
}
if(canEvaluate){setTimeout(()=>void autoEvaluate(),20000);setInterval(()=>void autoEvaluate(),30000);}
const thinking=document.getElementById('thinking'),thinkingTime=document.getElementById('thinking-time');
async function learn(){
 if(learning)return;learning=true;
 try{await fetch('learn-worker.php',{method:'POST',cache:'no-store',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},keepalive:true});}catch(e){}finally{learning=false;}
}
function append(role,content,artifact=null,job=null){
  const el=document.createElement('div');el.className='message '+(role==='user'?'user':'assistant');
  if(role==='user')el.textContent=content;else {renderAnswer(el,content);if(artifact)addPdfCard(el,artifact);else if(job)watchPdf(el,job);else if(content)addDocumentButton(el,content);}
  thread.append(el);document.querySelector('main').classList.add('active');thread.scrollTop=thread.scrollHeight;return el;
}
function renderAnswer(el,content){
 el.replaceChildren();const split=content.lastIndexOf('\n\nFuentes:');const refs=split>=0?content.slice(split+'\n\nFuentes:'.length):'';if(split>=0)content=content.slice(0,split);
 const tokens=content.split(/(\*\*[^*\n]+\*\*|\[[^\]\n]+\]\(https?:\/\/[^\s)]+\)|https?:\/\/[^\s<>]+)/g);
 for(const t of tokens){
   if(t.startsWith('**')&&t.endsWith('**')){const s=document.createElement('strong');s.textContent=t.slice(2,-2);el.append(s);continue;}
   const m=t.match(/^\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)$/);
   if(m||/^https?:\/\//i.test(t)){const a=document.createElement('a');a.href=m?m[2]:t;a.textContent=m?m[1]:t;a.target='_blank';a.rel='noopener noreferrer';el.append(a);}
   else el.append(document.createTextNode(t));
 }
 if(refs){const details=document.createElement('details'),summary=document.createElement('summary'),links=document.createElement('div');summary.textContent='Fuentes consultadas';summary.style.fontSize='13px';details.append(summary,links);for(const line of refs.split('\n')){const match=line.match(/https?:\/\/[^\s<>]+/);if(!match)continue;const a=document.createElement('a');a.href=match[0];a.textContent=line.replace(/^\s*-\s*/,'').replace(match[0],'').replace(/:\s*$/,'').trim()||match[0];a.target='_blank';a.rel='noopener noreferrer';links.append(a,document.createElement('br'));}el.append(details);}
}
function addPdfCard(el,artifact){if(!artifact||!/^pdf-download\.php\?id=[1-9][0-9]*$/.test(artifact.url||''))return;const card=document.createElement('div');card.style.cssText='margin-top:12px;padding:15px;border:1px solid #d7e5df;border-radius:14px;background:#f0f7f4;display:flex;flex-direction:column;gap:8px';const title=document.createElement('strong');title.textContent=artifact.title;const meta=document.createElement('small');meta.textContent='PDF · '+artifact.pages+' páginas';const a=document.createElement('a');a.href=artifact.url;a.textContent='Descargar PDF';a.style.cssText='display:block;background:#166534;color:white;text-decoration:none;text-align:center;padding:11px;border-radius:9px;font-weight:600';card.append(title,meta,a);el.append(card);}
const pdfWatchers=new Map();
async function pdfCall(id,action=null){
 const r=await fetch('pdf-jobs-api.php?id='+id,{method:action?'POST':'GET',cache:'no-store',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},...(action?{body:JSON.stringify({action}),keepalive:true}:{})});
 const d=await r.json();if(!r.ok||d.error)throw new Error(d.error||'No se pudo consultar el PDF');return d.job;
}
function watchPdf(el,job){
 const id=Number(job.id);if(!Number.isSafeInteger(id)||id<1)return;
 if(pdfWatchers.has(id)){pdfWatchers.get(id).el=el;return;}
 const w={el,job,active:false,stopped:false,timer:null,errors:0};pdfWatchers.set(id,w);
 function display(){
  const j=w.job,b=w.el;
  if(j.artifact){renderAnswer(b,'PDF listo.');addPdfCard(b,j.artifact);w.stopped=true;clearTimeout(w.timer);pdfWatchers.delete(id);return;}
  b.replaceChildren();const title=document.createElement('strong');title.textContent='Documento PDF';const state=document.createElement('div');state.style.cssText='margin-top:8px;color:#166534;font-size:14px';
  state.textContent=j.status==='failed'?(j.error||'No se completó la etapa.'):w.errors?'Conexión interrumpida. Recuperando el avance guardado…':j.stage==='research'?'Investigando fuentes…':'Preparando el diseño y el archivo…';b.append(title,state);
  if(j.status==='failed'){
   w.stopped=true;clearTimeout(w.timer);pdfWatchers.delete(id);
   if(j.attempts<3){const retry=document.createElement('button');retry.className='doc-action';retry.textContent='Continuar generación';retry.onclick=async()=>{retry.disabled=true;try{watchPdf(b,await pdfCall(id,'retry'));}catch(e){state.textContent=e.message;retry.disabled=false;}};b.append(retry);}
  }
 }
 async function tick(){
  if(w.stopped)return;
  try{
   const next=await pdfCall(id);w.job=next;w.errors=0;display();
   if(!w.stopped&&!w.active&&(next.status==='queued'||next.status==='running')){
    w.active=true;void pdfCall(id,'step').then(j=>{w.job=j;w.errors=0;display();}).catch(()=>{w.errors++;display();}).finally(()=>{w.active=false;});
   }
  }catch(e){w.errors++;display();}
  if(!w.stopped)w.timer=setTimeout(tick,w.errors?Math.min(20000,3000*w.errors):2500);
 }
 display();if(!w.stopped)void tick();
}
function addDocumentButton(el,content){
 const btn=document.createElement('button');btn.type='button';btn.className='doc-action';btn.textContent='Editar como documento';btn.addEventListener('click',()=>{sessionStorage.setItem('iqia-document-draft',content);location.href='documents.php';});el.append(document.createElement('br'),btn);
}
let retryText='',retryKey='';
function requestKey(text){if(retryText===text&&retryKey)return retryKey;retryText=text;retryKey=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');return retryKey;}
async function streamAnswer(text,onEvent){
 const r=await fetch('chat.php',{method:'POST',cache:'no-store',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({message:text,stream:true,request_key:requestKey(text)})});
 if(r.status===401){location.href='login.php';throw new Error('Inicia sesión nuevamente.');}
 if(!r.ok||!r.headers.get('content-type')?.includes('application/x-ndjson')){const d=await r.json();if(!r.ok||d.error)throw new Error(d.error||'Error de conexión');return d;}
 const reader=r.body.getReader(),decoder=new TextDecoder();let buf='',final=null;
 const handle=line=>{if(!line.trim())return;const d=JSON.parse(line);if(d.type==='error')throw new Error(d.error||'No se completó la respuesta.');if(d.type==='done')final=d;else onEvent(d);};
 try{while(true){const {done,value}=await reader.read();if(done)break;buf+=decoder.decode(value,{stream:true});let n;while((n=buf.indexOf('\n'))>=0){handle(buf.slice(0,n));buf=buf.slice(n+1);}}buf+=decoder.decode();if(buf.trim())handle(buf);}finally{reader.releaseLock();}
 if(!final)throw new Error('La conexión terminó antes de confirmar el guardado. Recarga para comprobar el historial.');return final;
}
async function request(options={}){
 const r=await fetch('chat.php',{cache:'no-store',credentials:'same-origin',...options});
 if(r.status===401){location.href='login.php';throw new Error('Inicia sesión nuevamente.');}
 const data=await r.json();if(!r.ok||data.error)throw new Error(data.error||'No se pudo completar la solicitud.');return data;
}
function showError(e){notice.textContent=e.message||'Error de conexión.';notice.classList.add('error');}
async function load(){
 send.disabled=true;
 try{const data=await request();for(const m of data.messages||[])append(m.role,m.content,m.artifact||null,m.pdf_job||null);if((data.messages||[]).length)void learn();}catch(e){showError(e);}finally{send.disabled=false;}
}
form.addEventListener('submit',async e=>{
 e.preventDefault();const text=message.value.trim();if(!text||pending||send.disabled)return;
 pending=true;send.disabled=true;message.readOnly=true;notice.classList.remove('error');notice.textContent='Straipy está razonando…';
 const sent=append('user',text),started=Date.now();message.value='';thinkingTime.textContent='Preparando tu respuesta';thinking.hidden=false;
 let stage='Preparando tu respuesta',draft='',bubble=null;
 const timer=setInterval(()=>{const elapsed=Math.floor((Date.now()-started)/1000);thinkingTime.textContent=stage+' · '+elapsed+' s';notice.textContent=stage+' · '+elapsed+' s';},1000);
 try{
  const data=await streamAnswer(text,d=>{
   if(d.type==='stage'){stage=d.text;thinkingTime.textContent=stage;if(d.text.includes('recuperando el borrador')&&bubble){bubble.textContent='Recuperando el borrador…';draft='';}}
   if(d.type==='delta'){thinking.hidden=true;if(!bubble)bubble=append('assistant','');draft+=d.text;bubble.textContent=draft;thread.scrollTop=thread.scrollHeight;stage='Redactando respuesta';}
  });
  if(!bubble)bubble=append('assistant','');renderAnswer(bubble,data.answer);if(data.artifact)addPdfCard(bubble,data.artifact);else if(data.pdf_job)watchPdf(bubble,data.pdf_job);else addDocumentButton(bubble,data.answer);retryText='';retryKey='';if(data.task_id){const a=document.createElement('a');a.href='tasks.php';a.textContent='Consultar tareas registradas';bubble.append(document.createElement('br'),a);}
  notice.textContent='Conversación guardada · '+((Date.now()-started)/1000).toFixed(1)+' s';if(data.learning_pending)void learn();
 }catch(e){if(bubble){bubble.textContent=draft+'\n\n[Respuesta sin confirmación de guardado.]';}else sent.remove();message.value=text;showError(e);}
 finally{clearInterval(timer);thinking.hidden=true;pending=false;send.disabled=false;message.readOnly=false;message.focus();}
});
message.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();form.requestSubmit();}});
document.getElementById('voice').addEventListener('click',()=>{notice.classList.remove('error');notice.textContent='La conversación por voz todavía no está conectada.';});
load();
</script>
</body>
</html>
