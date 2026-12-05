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
</style>
</head>
<body>
<header><div class="brand">IQ<span>IA</span></div><form method="post" action="login.php"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="logout"><button class="icon" type="submit" aria-label="Cerrar sesión" title="Cerrar sesión">↗</button></form></header>
<main><section class="center" aria-labelledby="welcome">
<div class="mark" aria-hidden="true">iq.</div>
<h1 id="welcome">¿En qué te puedo ayudar?</h1>
<p>Tu asistente inteligente de trabajo.</p>
<form class="composer" id="composer">
<textarea id="message" aria-label="Escribe una instrucción" placeholder="Escribe lo que necesitas..." maxlength="4000" rows="2"></textarea>
<div class="actions">
<button class="icon" type="button" id="voice" aria-label="Conversar por voz" title="Conversar por voz"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3m-3 0h6"/></svg></button>
<button class="icon send" type="submit" aria-label="Enviar mensaje" title="Enviar mensaje"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>
</div></form>
<div id="notice" class="notice" role="status" aria-live="polite"></div>
<p class="note">Interfaz de prueba. IA, voz y memoria pendientes de conexión. No se envían ni se guardan mensajes.</p>
</section></main>
<footer>IQIA · IQneting</footer>
<script>
'use strict';
const notice=document.getElementById('notice');
const message=document.getElementById('message');
document.getElementById('composer').addEventListener('submit',function(event){
 event.preventDefault();
 notice.textContent=message.value.trim()?'El motor de IA todavía no está conectado. Tu texto no se ha enviado.':'Escribe una instrucción para comenzar.';
});
document.getElementById('voice').addEventListener('click',function(){
 notice.textContent='La conversación por voz se habilitará cuando conectemos el motor de IA.';
});
</script>
</body>
</html>
