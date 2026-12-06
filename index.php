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

/* Persistent, compact workflow card. Only confirmed checkpoints are marked complete. */
.work-card{position:relative;white-space:normal;overflow:hidden;border:1px solid #dfe7e2;background:#fff;border-radius:20px;padding:17px;box-shadow:0 8px 26px #17382a08;animation:work-enter .24s ease-out}
.work-top{display:flex;align-items:center;gap:11px}.work-mark{width:40px;height:40px;border-radius:13px;display:grid;place-items:center;background:#e9f7ee;color:#166534;flex:none}.work-mark svg{width:23px;height:23px}.work-title{font-size:15px;font-weight:720;color:#172b21;line-height:1.35}.work-meta{font-size:12px;color:#68756e;margin-top:3px}.work-track{display:flex;gap:4px;margin:17px 0 15px}.work-segment{height:5px;flex:1;border-radius:8px;background:#e6ebe8;overflow:hidden;position:relative}.work-segment.done{background:#16a34a}.work-segment.active{background:#d8f1df}.work-segment.active:after{content:"";position:absolute;inset:0;width:45%;background:#35b867;border-radius:8px;animation:work-sweep 1.7s ease-in-out infinite}.work-segment.failed{background:#dba1a1}.work-list{list-style:none;padding:0;margin:0;display:grid;gap:0}.work-step{position:relative;display:flex;gap:10px;min-height:46px;align-items:flex-start;padding:2px 0 9px}.work-step:not(:last-child):before{content:"";position:absolute;left:10px;top:25px;bottom:0;width:1px;background:#dfe7e2}.work-dot{position:relative;z-index:1;display:grid;place-items:center;width:21px;height:21px;border:1px solid #d9dfdb;border-radius:50%;color:#88928d;background:white;font-size:11px;flex:none;line-height:1}.work-step.done .work-dot{background:#16a34a;color:white;border-color:#16a34a}.work-step.active .work-dot{border:2px solid #c6e7cf;border-top-color:#16a34a;animation:work-spin .95s linear infinite}.work-step.failed .work-dot{border-color:#be5555;color:#a33;background:#fff4f4}.work-step-text{min-width:0;flex:1}.work-step-name{font-size:13px;color:#7a837e;line-height:1.45}.work-step.done .work-step-name{color:#315443}.work-step.active .work-step-name{color:#166534;font-weight:700}.work-step.failed .work-step-name{color:#991b1b;font-weight:600}.work-step-note{font-size:11px;color:#68756e;line-height:1.4;margin-top:2px}.work-footer{display:flex;justify-content:space-between;align-items:center;gap:8px;border-top:1px solid #edf0ee;padding-top:10px;font-size:11px;color:#68756e}.work-footer strong{font-size:11px;color:#166534}.work-warning{color:#9a3412;font-size:12px;margin-top:8px;line-height:1.45}.work-complete{border-color:#b7dfc3;background:linear-gradient(135deg,#f6fcf7,#fff);animation:work-enter .3s ease-out}.work-file{display:flex;gap:12px;align-items:center;margin:13px 0}.work-file-icon{background:#e1f5e7;border-radius:11px;padding:11px;color:#166534;font-weight:800;font-size:11px;flex:none}.work-file-info{min-width:0;flex:1}.work-file-title{font-size:14px;font-weight:650;overflow-wrap:anywhere}.work-download{display:block!important;background:#166534;color:#fff!important;text-decoration:none;text-align:center;padding:11px;border-radius:10px;font-weight:650;font-size:13px}.work-download:hover{background:#14532d}.work-success-ring{animation:work-pop .45s ease-out}@keyframes work-enter{from{opacity:0;transform:translateY(5px)}to{opacity:1;transform:translateY(0)}}@keyframes work-spin{to{transform:rotate(360deg)}}@keyframes work-sweep{from{transform:translateX(-100%)}to{transform:translateX(320%)}}@keyframes work-pop{0%{transform:scale(.65)}65%{transform:scale(1.12)}100%{transform:scale(1)}}@media(prefers-reduced-motion:reduce){.work-card,.work-segment.active:after,.work-step.active .work-dot,.work-success-ring{animation:none}}


.research-card{position:relative;display:block;width:100%;padding:16px;text-align:left;overflow:hidden;white-space:normal;border:1px solid #b9dfc6;border-radius:18px;background:linear-gradient(115deg,#effaf3,#fff);color:#163d29;box-shadow:0 6px 20px #14532d0c;isolation:isolate}
.research-card:hover{border-color:#78bd90;box-shadow:0 8px 24px #14532d1a}.research-row{display:flex;align-items:center;gap:12px;position:relative;z-index:2}.research-symbol{display:grid;place-items:center;width:44px;height:44px;border-radius:13px;background:#dff3e7;color:#166534;font-size:26px;flex:none}.research-info{display:grid;gap:3px;flex:1;min-width:0}.research-kicker{font-size:11px;font-weight:700;color:#257044}.research-title{font-size:15px;font-weight:700;line-height:1.4;overflow-wrap:anywhere}.research-meta{font-size:12px;color:#65766a}.research-arrow{font-size:24px;color:#166534}.research-open-label{display:block;position:relative;z-index:2;margin:12px 0 0 56px;font-size:12px;font-weight:650;color:#166534}
.research-spark{position:absolute;right:38px;top:9px;color:#67b986;font-size:18px;opacity:.4;pointer-events:none}.research-spark.second{right:10px;top:45px;font-size:12px}.research-fresh{animation:research-enter .45s ease-out}.research-fresh:before{content:"";position:absolute;z-index:1;inset:-20% -40%;width:35%;background:linear-gradient(90deg,transparent,#ffffffde,transparent);transform:translateX(-150%) skewX(-18deg);pointer-events:none;animation:research-shine 2.6s ease-in-out 2}.research-fresh .research-spark{animation:research-twinkle 1.5s ease-in-out 3}.research-fresh .second{animation-delay:.35s}@keyframes research-enter{from{opacity:0;transform:translateY(6px) scale(.98)}to{opacity:1;transform:none}}@keyframes research-shine{0%,10%{transform:translateX(-150%) skewX(-18deg)}75%,100%{transform:translateX(450%) skewX(-18deg)}}@keyframes research-twinkle{0%,100%{opacity:.3;transform:scale(.8)}50%{opacity:1;transform:scale(1.15)}}
#research-dialog{border:1px solid #e2e9e4;border-radius:22px;padding:0;width:min(760px,calc(100% - 28px));max-width:100%;max-height:88dvh;background:#fff;color:#202923;overflow:hidden;box-shadow:0 24px 80px #14271d35}#research-dialog[open]{display:flex;flex-direction:column;animation:research-enter .2s ease-out}#research-dialog::backdrop{background:#10261c66;backdrop-filter:blur(4px)}.research-open{overflow:hidden}.research-dialog-head{display:flex;gap:12px;padding:18px 20px;background:#f4faf6;border-bottom:1px solid #e1ebe4;flex:none}.research-dialog-head>div{min-width:0;flex:1}.research-dialog-head h2{font-size:19px;margin:0 0 5px;color:#19392a}.research-dialog-head p{font-size:13px;margin:0;overflow-wrap:anywhere}.research-close{width:38px;height:38px;border:1px solid #dce8df;border-radius:50%;background:#fff;color:#28543c;font-size:23px;flex:none}.research-body{padding:20px;overflow:auto;overscroll-behavior:contain;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.7;font-size:15px;min-height:0;flex:1}.research-body a{color:#166534}.research-body details{margin-top:18px;border-top:1px solid #e1ebe4;padding-top:12px}.research-body summary{color:#166534;font-weight:650;cursor:pointer}.research-actions{display:flex;flex-wrap:wrap;gap:8px;padding:12px 20px calc(12px + env(safe-area-inset-bottom));border-top:1px solid #e1ebe4;flex:none}.research-actions .doc-action{margin:0}
@media(max-width:480px){#research-dialog{width:100%;max-width:100%;max-height:94dvh;margin:auto 0 0;border-radius:22px 22px 0 0}.research-card{padding:13px}.research-title{font-size:14px}.research-body{padding:16px}}
@media(prefers-reduced-motion:reduce){.research-fresh,.research-fresh:before,.research-fresh .research-spark,#research-dialog[open]{animation:none}}
.attachment-list{display:flex;flex-wrap:wrap;gap:7px;margin:8px 0}.attachment-list:empty{display:none}.attachment-chip{display:flex;align-items:center;gap:8px;border:1px solid #cde6d6;background:#eff9f2;color:#194b32;border-radius:12px;padding:8px 10px;font-size:12px;max-width:100%;overflow-wrap:anywhere}.attachment-chip button{background:none;border:0;font-size:18px;color:inherit}.attachment-preview{width:42px;height:42px;object-fit:cover;border-radius:7px}.message .attachment-list{margin-top:8px}</style>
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
<div id="attachments" class="attachment-list" aria-live="polite"></div><input id="attachment-input" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.docx,.xlsx,.pptx" hidden>
<div class="actions">
<button class="icon" type="button" id="attach" aria-label="Adjuntar archivos" title="Adjuntar archivos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 11.5l-9.5 9.5a5 5 0 01-7-7L15 3.5a3.5 3.5 0 015 5L9.5 19a1.5 1.5 0 01-2-2L17 7.5"/></svg></button>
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

<dialog id="research-dialog" aria-labelledby="research-heading" aria-describedby="research-topic">
<div class="research-dialog-head"><div><h2 id="research-heading">Investigación completa</h2><p id="research-topic"></p></div><button type="button" id="research-close" class="research-close" aria-label="Cerrar investigación">×</button></div>
<div id="research-body" class="research-body"></div><div id="research-actions" class="research-actions"></div>
</dialog>
<script>
'use strict';
const notice=document.getElementById('notice'),message=document.getElementById('message'),thread=document.getElementById('thread'),form=document.getElementById('composer'),send=form.querySelector('button[type=submit]');
const csrf=<?=json_encode($_SESSION['csrf'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
let pending=false,learning=false;
const canEvaluate=<?=json_encode($_SESSION['role']==='owner')?>;
let evaluating=false,evalFinished=false;
async function autoEvaluate(){
 if(!canEvaluate||evalFinished||evaluating||pending||learning||document.hidden||pdfWatchers.size>0)return;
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
function append(role,content,artifact=null,job=null,topic=''){
  const el=document.createElement('div');el.className='message '+(role==='user'?'user':'assistant');
  if(role==='user')el.textContent=content;else {el.dataset.topic=topic;if(artifact){renderAnswer(el,content);addPdfCard(el,job?.artifact||artifact);}else if(job)watchPdf(el,job,job.status!=='completed');else if(!showResearchCard(el,content,topic)){renderAnswer(el,content);if(content)addDocumentButton(el,content);}}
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
function workNode(tag,cls,text=''){const n=document.createElement(tag);n.className=cls;if(text)n.textContent=text;return n;}
// Research cards preserve the full saved response and collapse only sourced or completed research.
function researchMeta(content,topic='',confirmed=false){
 const full=typeof content==='string'?content:'',pos=full.lastIndexOf('\n\nFuentes:');
 const urls=new Set();
 if(pos>=0)for(const line of full.slice(pos+10).split('\n')){const m=line.match(/^\s*-\s+.*?(https?:\/\/[^\s<>]+)\s*$/i);if(m)try{urls.add(new URL(m[1]).href);}catch(e){}}
 if(!full.trim()||(!confirmed&&!urls.size))return null;
 const t=Array.from(String(topic||'').replace(/\s+/g,' ').trim());
 return {full,title:t.length>95?t.slice(0,92).join('')+'…':t.join('')||'Resultados de la consulta',count:urls.size,partial:/\[Respuesta parcial:|\[La revisión adicional no pudo completarse\.\]/i.test(full)};
}
const researchDialog=document.getElementById('research-dialog'),researchBody=document.getElementById('research-body'),researchClose=document.getElementById('research-close');
let researchTrigger=null;
researchClose.addEventListener('click',()=>researchDialog.close());
researchDialog.addEventListener('close',()=>{document.body.classList.remove('research-open');researchBody.replaceChildren();document.getElementById('research-actions').replaceChildren();if(researchTrigger?.isConnected)researchTrigger.focus({preventScroll:true});researchTrigger=null;});
function openResearch(meta,trigger){
 if(researchDialog.open)return;researchTrigger=trigger;
 document.getElementById('research-heading').textContent=meta.partial?'Resultado de la investigación':'Investigación completa';
 document.getElementById('research-topic').textContent=meta.title;renderAnswer(researchBody,meta.full);
 const details=researchBody.querySelector('details');if(details)details.open=true;
 const actions=document.getElementById('research-actions');actions.replaceChildren();
 const edit=workNode('button','doc-action','Editar como documento');edit.type='button';edit.onclick=()=>{sessionStorage.setItem('iqia-document-draft',meta.full);location.href='documents.php';};
 const copy=workNode('button','doc-action','Copiar texto');copy.type='button';copy.onclick=async()=>{try{await navigator.clipboard.writeText(meta.full);copy.textContent='Copiado';}catch(e){copy.textContent='No se pudo copiar';}};actions.append(edit,copy);
 researchDialog.showModal();document.body.classList.add('research-open');researchBody.scrollTop=0;researchClose.focus();
}
function showResearchCard(el,content,topic='',confirmed=false,animate=false){
 const meta=researchMeta(content,topic,confirmed);if(!meta)return false;
 const btn=workNode('button','research-card'+(animate?' research-fresh':''));btn.type='button';btn.setAttribute('aria-haspopup','dialog');
 const row=workNode('span','research-row'),symbol=workNode('span','research-symbol','✧'),info=workNode('span','research-info'),arrow=workNode('span','research-arrow','›');
 symbol.setAttribute('aria-hidden','true');arrow.setAttribute('aria-hidden','true');
 info.append(workNode('span','research-kicker',meta.partial?'Resultado parcial':'Investigación completada'),workNode('span','research-title',meta.title),workNode('span','research-meta',meta.count?meta.count+(meta.count===1?' fuente consultada':' fuentes consultadas'):'Resultado guardado'));
 row.append(symbol,info,arrow);const a=workNode('span','research-spark','✦'),b=workNode('span','research-spark second','✧');a.setAttribute('aria-hidden','true');b.setAttribute('aria-hidden','true');
 btn.append(row,workNode('span','research-open-label','Ver investigación completa'),a,b);btn.onclick=()=>openResearch(meta,btn);
 el.replaceChildren(btn);return true;
}
function workHeader(title,meta,complete=false){
 const top=workNode('div','work-top'),mark=workNode('div','work-mark'+(complete?' work-success-ring':''));
 mark.innerHTML=complete?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>':'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 5 14h6l-1 8 9-12h-7l1-8Z"/></svg>';
 const t=workNode('div','');t.append(workNode('div','work-title',title),workNode('div','work-meta',meta));top.append(mark,t);return top;
}
function addPdfCard(el,artifact){
 if(!artifact||!/^pdf-download\.php\?id=[1-9][0-9]*$/.test(artifact.url||''))return;
 const card=workNode('div','work-card work-complete');
 card.append(workHeader('Documento terminado','Archivo guardado y listo para descargar',true));
 const file=workNode('div','work-file'),info=workNode('div','work-file-info');info.append(workNode('div','work-file-title',artifact.title),workNode('div','work-meta','PDF · '+artifact.pages+(artifact.pages===1?' página':' páginas')));file.append(workNode('div','work-file-icon','PDF'),info);
 const a=workNode('a','work-download','Descargar PDF');a.href=artifact.url;card.append(file,a);if(artifact.notice)card.append(workNode('div','work-warning',artifact.notice));el.append(card);
}
const pdfWatchers=new Map();
async function pdfCall(id,action=null){
 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),action?350000:12000);
 try{
 const r=await fetch('pdf-jobs-api.php?id='+id,{method:action?'POST':'GET',cache:'no-store',credentials:'same-origin',signal:controller.signal,headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},...(action?{body:JSON.stringify({action}),keepalive:true}:{})});
 const d=await r.json();if(!r.ok||d.error)throw new Error(d.error||'No se pudo consultar el trabajo');if(d.background)d.job.background=d.background;return d.job;
 }finally{clearTimeout(timer);}
}
function pdfWorkflow(j){
 const phase=j.phase||j.stage,text=j.output==='text',steps=[{key:'request',name:'Solicitud registrada',note:'Objetivo guardado en tu conversación.'}];
 if(j.research_required||phase==='research')steps.push({key:'research',name:j.execution_profile==='deep'||j.adaptive_research?'Investigación y análisis':'Consulta de fuentes',note:(j.adaptive_research?(j.batches_done?j.batches_done+' rondas realizadas · ':''):(j.batches_total>1?j.batches_done+' de '+j.batches_total+' bloques de búsqueda · ':''))+(j.sources_count?j.sources_count+' referencias guardadas.':'Buscando información pertinente.')});
 if(text)steps.push({key:'design',name:'Síntesis y respuesta',note:'Contrastando hallazgos y redactando la respuesta.'});else steps.push({key:'design',name:'Diseño de la presentación',note:j.pages_requested?'Estructurando '+j.pages_requested+(j.pages_requested===1?' página.':' páginas.'):'Organizando el contenido y la presentación.'});
 if(!text){if(j.image_requested)steps.push({key:'image',name:'Ilustración con IA',note:'Creando una imagen conceptual.'});steps.push({key:'render',name:'Generación y guardado',note:'Construyendo el archivo PDF descargable.'});}
 const pos=steps.findIndex(s=>s.key===phase);
 return steps.map((s,i)=>({...s,state:j.status==='completed'||s.key==='request'||(pos>=0&&i<pos)?'done':s.key===phase?(j.status==='failed'?'failed':j.status==='running'&&j.background?.job_worker_active?'active':'queued'):'waiting'}));
}
function watchPdf(el,job,animate=true){
 const id=Number(job.id);if(!Number.isSafeInteger(id)||id<1)return;
 if(pdfWatchers.has(id)){pdfWatchers.get(id).el=el;return;}
 const w={el,job,active:false,stopped:false,timer:null,errors:0,lastView:'',polling:false,lastKick:0,wake:null,wasPending:job.status!=='completed'};pdfWatchers.set(id,w);
 function display(){
  const j=w.job,b=w.el;
  function completed(){if(w.wasPending){notice.classList.remove('error');notice.textContent=j.output==='text'?(j.execution_profile==='lookup'?'✓ Consulta completada y guardada.':'✓ Investigación terminada y guardada.'):'✓ Documento listo y guardado.';}w.stopped=true;clearTimeout(w.timer);pdfWatchers.delete(id);}
  if(j.status==='completed'&&j.output==='text'&&typeof j.result_text==='string'){if(j.execution_profile==='lookup'){renderAnswer(b,j.result_text);addDocumentButton(b,j.result_text);}else if(!showResearchCard(b,j.result_text,b.dataset.topic||'',true,animate))renderAnswer(b,j.result_text);completed();return;}
  if(j.status==='cancelled'){w.stopped=true;clearTimeout(w.timer);pdfWatchers.delete(id);b.replaceChildren();const c=workNode('div','work-card');c.append(workHeader('Trabajo detenido','Avance conservado'),workNode('div','work-meta','No se iniciarán más etapas. Una llamada ya enviada puede generar consumo.'));b.append(c);notice.textContent='Trabajo detenido.';return;}
  if(j.artifact){b.replaceChildren();addPdfCard(b,j.artifact);completed();return;}
  const signature=JSON.stringify([j.phase,j.stage,j.status,j.error,j.attempts,j.pages_requested,j.sources_count,j.batches_done,j.retry_wait>0,w.errors>0,j.background?.cron_recent,j.background?.detach_supported,j.background?.job_worker_active,j.background?.capacity_available,j.operation,Math.floor(Number(j.age_seconds||0)/5),Math.floor(Number(j.elapsed_seconds||0)/5)]);
  if(signature===w.lastView)return;w.lastView=signature;
  const steps=pdfWorkflow(j),done=steps.filter(s=>s.state==='done').length,card=workNode('div','work-card');
  card.setAttribute('aria-label',j.output==='text'?'Avance de investigación':'Avance del documento PDF');
  card.append(workHeader(j.status==='failed'?'Generación interrumpida':j.background?.job_worker_active?'Straipy está trabajando':'Straipy · encargo guardado',j.output==='text'?(j.execution_profile==='lookup'?'Consulta de información actual':j.execution_profile==='targeted'?'Consulta focalizada':'Investigación en internet'):j.pages_requested?'Documento PDF · '+j.pages_requested+(j.pages_requested===1?' página':' páginas'):'Documento PDF'));
  const track=workNode('div','work-track');track.setAttribute('aria-label',done+' de '+steps.length+' etapas completadas');
  const list=workNode('ol','work-list');
  for(const s of steps){
   track.append(workNode('span','work-segment '+s.state));
   const li=workNode('li','work-step '+s.state),dot=workNode('span','work-dot',s.state==='done'?'✓':s.state==='failed'?'!':'');
   dot.setAttribute('aria-hidden','true');const t=workNode('div','work-step-text');t.append(workNode('div','work-step-name',s.name));
   if(s.state!=='waiting')t.append(workNode('div','work-step-note',s.state==='queued'?(j.retry_wait?'Recuperando la conexión · '+s.note:'En cola · '+s.note):s.state==='failed'?'Etapa no completada':s.state==='done'?(s.key==='research'&&j.sources_count?s.note:'Completado'):s.note));
   li.append(dot,t);list.append(li);
  }
  const footer=workNode('div','work-footer');footer.append(workNode('strong','',done+' de '+steps.length+' etapas completadas'),workNode('span','','Avance guardado'));
  card.append(track,list,footer);
  if(j.status!=='failed'){
   const bg=j.background||{},age=Number(j.age_seconds||0),elapsed=Number(j.elapsed_seconds||0);
   const op={search:'Consultando fuentes',assess:'Evaluando evidencia guardada',synthesize:'Redactando respuesta',design:'Diseñando documento',image:'Creando ilustración',render:'Generando archivo'}[j.operation]||'Procesando';
   const state=bg.job_worker_active?(j.retry_wait?'Recuperando conexión':j.status==='running'?op:'Preparando siguiente etapa'):j.status==='running'?'Ejecución interrumpida · recuperando último avance':bg.capacity_available===false?'En cola · trabajadores ocupados':j.retry_wait?'En pausa breve antes del reintento':'En cola · esperando trabajador';
   card.append(workNode('div','work-meta',state+' · '+age+' s en este estado · '+elapsed+' s desde la solicitud.'));
   if(bg.job_worker_active&&j.status==='running'&&age>=45)card.append(workNode('div','work-meta','El proveedor aún no termina esta operación. Las referencias anteriores permanecen guardadas.'));
   if(!bg.job_worker_active&&!bg.cron_recent&&!bg.detach_supported)card.append(workNode('div','work-warning','La ejecución sin navegador aún no está confirmada.'));
  }
  if(['queued','running'].includes(j.status)){
   const stop=workNode('button','doc-action','■ Detener');stop.type='button';stop.setAttribute('aria-label','Detener trabajo');
   stop.onclick=async()=>{stop.disabled=true;try{w.job=await pdfCall(id,'cancel');display();}catch(e){stop.disabled=false;notice.textContent=e.message;}};
   card.append(stop);
  }
  if(j.status==='queued'&&j.error)card.append(workNode('div','work-warning',j.error));
  if(w.errors)card.append(workNode('div','work-warning','Conexión interrumpida. Consultando el último avance guardado…'));
  if(j.status==='failed'){
   w.stopped=true;clearTimeout(w.timer);pdfWatchers.delete(id);
   const state=workNode('div','work-warning',j.error||'No se completó la etapa.');card.append(state);
   if(j.attempts<3){const retry=workNode('button','doc-action','Continuar generación');retry.type='button';retry.onclick=async()=>{retry.disabled=true;try{watchPdf(b,await pdfCall(id,'retry'));}catch(e){state.textContent=e.message;retry.disabled=false;}};card.append(retry);}
  }
  b.replaceChildren(card);
 }
 async function tick(){
  if(w.stopped||w.polling)return;clearTimeout(w.timer);w.polling=true;
  try{
   const next=await pdfCall(id);if(w.stopped)return;w.job=next;w.errors=0;display();
   const bg=next.background||{},age=Number(next.age_seconds||0);
   const recover=!bg.job_worker_active&&bg.capacity_available!==false&&((next.status==='queued'&&age>=2)||(next.status==='running'&&age>=5));
   if(!document.hidden&&!w.stopped&&!w.active&&!next.retry_wait&&recover&&Date.now()-w.lastKick>=10000){
    w.active=true;w.lastKick=Date.now();
    void pdfCall(id,'kick').catch(()=>{if(!w.stopped){w.errors++;display();}}).finally(()=>{w.active=false;});
   }
  }catch(e){w.errors++;display();}finally{w.polling=false;}
  if(!w.stopped)w.timer=setTimeout(tick,document.hidden?15000:w.errors?Math.min(20000,3000*w.errors):2000);
 }
 w.wake=()=>{if(!w.stopped)void tick();};display();if(!w.stopped)void tick();
}
document.addEventListener('visibilitychange',()=>{if(!document.hidden)for(const w of pdfWatchers.values())w.wake?.();});
window.addEventListener('online',()=>{for(const w of pdfWatchers.values())w.wake?.();});
function addDocumentButton(el,content){
 const btn=document.createElement('button');btn.type='button';btn.className='doc-action';btn.textContent='Editar como documento';btn.addEventListener('click',()=>{sessionStorage.setItem('iqia-document-draft',content);location.href='documents.php';});el.append(document.createElement('br'),btn);
}
let retryText='',retryKey='';
function requestKey(text){if(retryText===text&&retryKey)return retryKey;retryText=text;retryKey=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');return retryKey;}
const picker=document.getElementById('attachment-input'),attachButton=document.getElementById('attach'),attachList=document.getElementById('attachments');
let pendingFiles=[];
function drawAttachments(){attachList.replaceChildren();for(const f of pendingFiles){const chip=document.createElement('div');chip.className='attachment-chip';if(f.preview){const im=document.createElement('img');im.className='attachment-preview';im.src=f.preview;im.alt='';chip.append(im);}chip.append(document.createTextNode(f.file.name+' · '+Math.ceil(f.file.size/1024)+' KB'));const b=document.createElement('button');b.type='button';b.setAttribute('aria-label','Quitar '+f.file.name);b.textContent='×';b.disabled=pending;b.onclick=()=>{if(f.preview)URL.revokeObjectURL(f.preview);pendingFiles=pendingFiles.filter(x=>x!==f);drawAttachments();};chip.append(b);attachList.append(chip);}}
function addFiles(list){if(pending)return;for(const file of list){if(pendingFiles.length>=3||file.size>4194304||file.size<1||pendingFiles.reduce((n,x)=>n+x.file.size,0)+file.size>6291456){notice.textContent='Hasta 3 archivos, 4 MB por archivo y 6 MB en total.';break;}pendingFiles.push({file,id:null,preview:file.type.startsWith('image/')?URL.createObjectURL(file):null});}drawAttachments();}
attachButton.onclick=()=>picker.click();picker.onchange=()=>{addFiles(picker.files);picker.value='';};
form.addEventListener('dragover',e=>{if(e.dataTransfer.types.includes('Files'))e.preventDefault();});
form.addEventListener('drop',e=>{if(e.dataTransfer.files.length){e.preventDefault();addFiles(e.dataTransfer.files);}});
message.addEventListener('paste',e=>{const files=Array.from(e.clipboardData?.files||[]);if(files.length){e.preventDefault();addFiles(files);}});
function showAttachmentHistory(el,files){if(!files.length)return;const row=document.createElement('div');row.className='attachment-list';for(const f of files){const chip=document.createElement('div');chip.className='attachment-chip';chip.textContent='📎 '+f.filename;if(f.id){const a=document.createElement('a');a.href='attachment-download.php?id='+encodeURIComponent(f.id);a.textContent='Descargar';a.setAttribute('download',f.filename);chip.append(a);}row.append(chip);}el.append(row);}
async function uploadSelected(files){for(const f of files){if(f.id)continue;const body=new FormData();body.append('file',f.file);const r=await fetch('attachments-api.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrf},body});const d=await r.json();if(!r.ok||!d.attachment)throw new Error(d.error||'No se pudo adjuntar el archivo.');f.id=d.attachment.id;}return files.map(f=>f.id);}
async function streamAnswer(text,onEvent,attachmentIds=[]){
 const r=await fetch('chat.php',{method:'POST',cache:'no-store',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({message:text,stream:true,request_key:requestKey(text+'|'+attachmentIds.join(',')),attachment_ids:attachmentIds})});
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
 try{const data=await request();let topic='';for(const m of data.messages||[]){if(m.role==='user')topic=m.content;const node=append(m.role,m.content,m.artifact||null,m.pdf_job||null,topic);if(m.attachments)showAttachmentHistory(node,m.attachments);}/* Paid learning is owner-controlled and scheduled on the server. */}catch(e){showError(e);}finally{send.disabled=false;}
}
form.addEventListener('submit',async e=>{
 e.preventDefault();const typed=message.value.trim(),files=pendingFiles.slice(),text=typed||(files.length?'Analiza los archivos adjuntos y explica lo relevante.':'');if(!text||pending||send.disabled)return;
 pending=true;send.disabled=true;message.readOnly=true;notice.classList.remove('error');notice.textContent='Straipy está razonando…';
 attachButton.disabled=true;drawAttachments();const sent=append('user',text),started=Date.now();showAttachmentHistory(sent,files.map(f=>({filename:f.file.name})));message.value='';thinkingTime.textContent='Preparando tu respuesta';thinking.hidden=false;
 let stage='Preparando tu respuesta',draft='',bubble=null;
 const timer=setInterval(()=>{const elapsed=Math.floor((Date.now()-started)/1000);thinkingTime.textContent=stage+' · '+elapsed+' s';notice.textContent=stage+' · '+elapsed+' s';},1000);
 try{
  const ids=await uploadSelected(files);
  const data=await streamAnswer(text,d=>{
   if(d.type==='stage'){stage=d.text;thinkingTime.textContent=stage;if(d.text.includes('recuperando el borrador')&&bubble){bubble.textContent='Recuperando el borrador…';draft='';}}
   if(d.type==='delta'){thinking.hidden=true;if(!bubble)bubble=append('assistant','');draft+=d.text;bubble.textContent=draft;thread.scrollTop=thread.scrollHeight;stage='Redactando respuesta';}
  },ids);
  if(files.length){sent.querySelector('.attachment-list')?.remove();showAttachmentHistory(sent,files.map(f=>({id:f.id,filename:f.file.name})));}for(const f of files)if(f.preview)URL.revokeObjectURL(f.preview);pendingFiles=[];drawAttachments();
  if(!bubble)bubble=append('assistant','');bubble.dataset.topic=text;if(data.artifact){renderAnswer(bubble,data.answer);addPdfCard(bubble,data.artifact);}else if(data.pdf_job){if(data.background)data.pdf_job.background=data.background;watchPdf(bubble,data.pdf_job);}else if(!showResearchCard(bubble,data.answer,text,false,true)){renderAnswer(bubble,data.answer);addDocumentButton(bubble,data.answer);}thread.scrollTop=thread.scrollHeight;retryText='';retryKey='';if(data.task_id){const a=document.createElement('a');a.href='tasks.php';a.textContent='Consultar tareas registradas';bubble.append(document.createElement('br'),a);}
  notice.textContent=data.pdf_job&&!data.artifact?'Solicitud guardada · Puedes seguir utilizando Straipy':'Conversación guardada · '+((Date.now()-started)/1000).toFixed(1)+' s';/* No implicit paid maintenance from the UI. */
 }catch(e){if(bubble){bubble.textContent=draft+'\n\n[Respuesta sin confirmación de guardado.]';}else sent.remove();message.value=typed;showError(e);}
 finally{clearInterval(timer);thinking.hidden=true;pending=false;send.disabled=false;message.readOnly=false;attachButton.disabled=false;drawAttachments();if(!researchDialog.open)message.focus();}
});
message.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();form.requestSubmit();}});
document.getElementById('voice').addEventListener('click',()=>{notice.classList.remove('error');notice.textContent='La conversación por voz todavía no está conectada.';});
load();
</script>
</body>
</html>
