<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
iqia_require_user();
require_once __DIR__.'/saas.php';
$isMaster=iqia_saas_is_master(iqia_db(),(int)$_SESSION['company_id'],(string)$_SESSION['role']);
if($isMaster&&($_GET['workspace']??'')!=='1'){header('Location: saas-admin.php',true,303);exit;}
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
<meta name="theme-color" content="#f6f8f5">
<title>IQIA — Tu asistente inteligente</title>
<style>
:root{font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#202124;background:#fafaf9;color-scheme:light;--muted:#64676c;--line:#e5e5e5}
*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:flex;flex-direction:column}button,textarea{font:inherit}button{cursor:pointer}button:focus-visible,textarea:focus-visible{outline:3px solid #808bff;outline-offset:3px}
header{height:72px;padding:0 clamp(18px,4vw,48px);display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{font-size:22px;font-weight:750;letter-spacing:-1px}.brand span{color:#71717a}.status{font-size:12px;color:var(--muted);display:flex;align-items:center;gap:7px}.dot{width:7px;height:7px;border-radius:50%;background:#a16207}
main{flex:1;display:grid;grid-template-columns:minmax(0,1fr);min-width:0;width:100%;place-items:center;padding:20px 18px 90px}.center{width:100%;max-width:680px;min-width:0;text-align:center}.mark{width:60px;height:60px;margin:0 auto 26px;display:grid;place-items:center;border:1px solid var(--line);background:white;border-radius:20px;font-size:25px;font-weight:700;letter-spacing:-2px}h1{font-size:clamp(29px,5vw,43px);letter-spacing:-1.8px;line-height:1.12;margin:0 0 12px;font-weight:620}p{color:var(--muted);font-size:15px;line-height:1.6;margin:0 auto 30px}
.composer{width:100%;min-width:0;background:white;border:1px solid #dedede;border-radius:24px;box-shadow:0 6px 26px #00000008;padding:16px;text-align:left}textarea{border:0;resize:vertical;width:100%;min-height:62px;max-height:180px;background:transparent;color:inherit;padding:5px;display:block;outline:none}textarea:focus-visible{outline:none}.composer:focus-within{border-color:#a1a1aa}.actions{display:flex;justify-content:flex-end;align-items:center;gap:9px}.icon{display:grid;place-items:center;width:43px;height:43px;border:1px solid var(--line);border-radius:50%;background:white;color:#252525}.send{background:#222;color:white;border-color:#222}.icon svg{width:21px;height:21px}.note{font-size:12px;color:var(--muted);margin:14px auto 0;min-height:40px}.notice{font-size:14px;margin:10px auto 0;max-width:580px;color:#854d0e;min-height:24px;line-height:1.5}footer{text-align:center;color:var(--muted);font-size:12px;padding:16px 18px calc(16px + env(safe-area-inset-bottom))}@media(max-width:480px){header{height:64px}main{padding-bottom:60px}.mark{margin-bottom:20px}.composer{border-radius:20px}}
.thread{display:flex;flex-direction:column;width:100%;min-width:0;gap:18px;text-align:left;margin:0 0 22px;max-height:55dvh;overflow:auto;padding:8px 4px}.thread:empty{display:none}.message{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.6;font-size:15px;max-width:100%;padding:12px 15px}.message.user{align-self:flex-end;background:#e9e9e7;border-radius:18px;max-width:90%}.message.assistant{align-self:stretch}.message a{color:#166534}.busy{opacity:.65}button:disabled{opacity:.5;cursor:wait}main.active{align-items:start;padding-top:12px}.active .mark,.active h1,.active .intro{display:none}.active .composer{position:sticky;bottom:12px}.error{color:#991b1b}

.thinking[hidden]{display:none!important}.thinking{display:flex;align-items:center;gap:10px;align-self:stretch;padding:9px 15px;color:#64676c;font-size:13px;min-height:34px;line-height:1.5;text-align:left;flex:none}.thinking-mark{flex:none;display:grid;place-items:center;width:23px;height:23px;color:#166534}.thinking-mark svg{width:20px;height:20px;animation:iq-breathe 1.6s ease-in-out infinite}.thinking-sub{min-width:0;overflow-wrap:anywhere}.thinking-label{color:#414641;font-weight:550}.thinking-dots{display:flex;align-items:center;gap:3px;flex:none}.thinking-dots i{width:4px;height:4px;border-radius:50%;background:#639477;animation:iq-breathe 1.6s ease-in-out infinite}.thinking-dots i:nth-child(2){animation-delay:.18s}.thinking-dots i:nth-child(3){animation-delay:.36s}@keyframes iq-breathe{0%,100%{opacity:.45}50%{opacity:1}}@media(prefers-reduced-motion:reduce){.thinking-mark svg,.thinking-dots i{animation:none}}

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
.attachment-list{display:flex;flex-wrap:wrap;gap:7px;margin:8px 0}.attachment-list:empty{display:none}.attachment-chip{display:flex;align-items:center;gap:8px;border:1px solid #cde6d6;background:#eff9f2;color:#194b32;border-radius:12px;padding:8px 10px;font-size:12px;max-width:100%;overflow-wrap:anywhere}.attachment-chip button{background:none;border:0;font-size:18px;color:inherit}.attachment-preview{width:42px;height:42px;object-fit:cover;border-radius:7px}.message .attachment-list{margin-top:8px}.message.assistant,.research-body{min-width:0}.answer-body{white-space:normal;min-width:0;max-width:100%;font-size:15px;line-height:1.65;color:#202124}.answer-body>*+*{margin-top:12px}.answer-body p{margin:0;white-space:pre-wrap;font-size:inherit;color:inherit;line-height:inherit}.answer-body p+p,.answer-body h2+p,.answer-body h3+p{margin-top:10px}.answer-body h2,.answer-body h3,.answer-body h4{font-size:1.06em;font-weight:720;line-height:1.35;letter-spacing:-.012em;margin-bottom:6px}.answer-body h2{font-size:1.18em}.answer-body ul,.answer-body ol{padding-left:1.35em;margin-bottom:0}.answer-body li+li{margin-top:6px}.answer-body .answer-table-scroll{overflow-x:auto;overscroll-behavior-inline:contain;width:100%;min-width:0;max-width:100%;contain:inline-size;border:1px solid #e0e5e1;border-radius:12px;background:white}.answer-body table{border-collapse:collapse;width:100%;min-width:300px;font-size:14px;line-height:1.45}.answer-body th,.answer-body td{padding:11px 13px;vertical-align:top;border-bottom:1px solid #e8ebe8;overflow-wrap:normal}.answer-body th{background:#f2f6f3;font-weight:650;color:#234a35}.answer-body tr:last-child td{border-bottom:0}.answer-body tbody tr:nth-child(even){background:#fafbfa}.answer-body td:not(:first-child){min-width:90px}.answer-body td strong{font-weight:700}.answer-body pre{white-space:pre;overflow:auto;overscroll-behavior-inline:contain;width:100%;min-width:0;max-width:100%;contain:inline-size;padding:14px;background:#f4f5f4;border-radius:10px;font:13px/1.55 ui-monospace,monospace}.answer-body :not(pre)>code{font-size:.9em;background:#f0f1ef;border-radius:4px;padding:2px 4px;overflow-wrap:anywhere}.answer-body blockquote{border-left:3px solid #b5c9ba;margin-left:0;padding-left:12px;color:#515a53;white-space:pre-wrap}.answer-body hr{border:0;border-top:1px solid #e5e5e5}@media(max-width:480px){.message.assistant{padding:10px 5px}.answer-body table{font-size:13px}.answer-body th,.answer-body td{padding:9px 10px}}
/* Keep the app column within the actual viewport, regardless of response content. */
@media(max-width:600px),(max-width:900px) and (pointer:coarse){header{height:auto;min-height:60px;gap:8px;padding:10px 12px}header .brand{font-size:20px;flex:none}header>a{min-width:0;text-align:center;line-height:1.3;font-size:12px!important}header form{flex:none}header .icon{width:38px;height:38px}main{padding-inline:12px}.thread{padding-inline:2px}.message.assistant{padding:10px 5px}.answer-body{font-size:15px}.answer-body table{font-size:13px}.answer-body th,.answer-body td{padding:9px 10px}.answer-body .answer-table-scroll,.answer-body pre{scrollbar-width:thin}.active .composer{bottom:max(8px,env(safe-area-inset-bottom))}}
@media(max-width:360px){header{gap:6px;padding-inline:8px}header .brand{font-size:18px}header>a{font-size:11px!important}main{padding-inline:8px}}

/* Dedicated, readable call experience: no darkened chat or modal backdrop. */
.call-screen{position:fixed;inset:0;z-index:9000;background:#f9faf8;color:#17231c;display:flex;flex-direction:column;align-items:center;justify-content:space-between;padding:calc(env(safe-area-inset-top) + 38px) 24px calc(env(safe-area-inset-bottom) + 45px);text-align:center}
.call-screen[hidden]{display:none!important}.call-top{font-size:13px;font-weight:650;letter-spacing:.14em;text-transform:uppercase;color:#607568}
.call-avatar{width:150px;height:150px;border-radius:50%;display:grid;place-items:center;background:#e4efe6;border:2px solid #b9d5c1;box-shadow:0 0 0 16px #eaf3ec,0 0 0 33px #f0f6f1;color:#20643c;font-size:57px;font-weight:550}
.call-screen.speaking .call-avatar{animation:callPulse 1.5s ease-in-out infinite alternate}
@keyframes callPulse{from{transform:scale(.98);box-shadow:0 0 0 16px #eaf3ec,0 0 0 33px #f0f6f1}to{transform:scale(1.04);box-shadow:0 0 0 24px #e4f1e7,0 0 0 48px #f0f6f1}}
.call-name{font-size:31px;font-weight:700;letter-spacing:-.035em;margin:0}.call-state{font-size:16px;color:#526b59;margin:14px 0 0;min-height:28px}.call-timer{font-size:14px;color:#728276;margin-top:10px;font-variant-numeric:tabular-nums}.call-bottom{width:100%;max-width:380px}.call-controls{display:flex;justify-content:center;align-items:center;gap:32px}.call-control{width:68px;height:68px;border:0;border-radius:50%;background:#e6eee8;color:#244d32;display:grid;place-items:center;font-size:25px}.call-control[aria-pressed=true]{background:#cfe4d5}.call-control.hangup{background:#d93c42;color:white}.call-control svg{width:28px;height:28px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.call-hint{margin-top:25px;color:#6a786e;font-size:13px;line-height:1.5}
@media(prefers-reduced-motion:reduce){.call-screen.speaking .call-avatar{animation:none}}


.voice-result{position:absolute;z-index:2;left:12px;right:12px;top:65px;bottom:135px;background:#fff;border:1px solid #d7e6db;border-radius:22px;box-shadow:0 18px 65px #183b242a;display:flex;flex-direction:column;text-align:left;overflow:hidden}
.voice-result[hidden]{display:none!important}.voice-result-head{padding:16px 18px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #e6eee8}.voice-result-head strong{font-size:16px}.voice-result-head button{border:0;background:#eef4ef;border-radius:50%;width:32px;height:32px;font-size:19px}.voice-result-body{padding:18px;overflow:auto;white-space:pre-wrap;line-height:1.55;font-size:14px;flex:1}.voice-result-status{font-size:12px;color:#52755c;padding:8px 18px;background:#f3f9f4}.voice-result-body a{color:#146f41;word-break:break-word}


.call-screen.minimized{position:fixed!important;inset:auto 12px calc(12px + env(safe-area-inset-bottom)) auto!important;width:min(320px,calc(100vw - 24px))!important;height:auto!important;min-height:0!important;padding:12px 14px!important;border-radius:20px!important;box-shadow:0 8px 38px #1735263b!important;z-index:999!important;display:flex!important;flex-direction:row!important;align-items:center!important;gap:10px!important}
.call-screen.minimized .call-top,.call-screen.minimized .call-avatar,.call-screen.minimized .call-name,.call-screen.minimized .call-hint,.call-screen.minimized .voice-result{display:none!important}
.call-screen.minimized .call-state{font-size:12px!important;margin:0!important}.call-screen.minimized .call-timer{font-size:12px!important;margin:0!important}
.call-screen.minimized .call-bottom{position:static!important;padding:0!important;margin:0!important}.call-screen.minimized .call-controls{gap:8px!important}.call-screen.minimized .call-control{width:42px!important;height:42px!important}
.call-screen.minimized .call-expand{display:inline-flex!important}.call-expand{display:none}
.call-screen .call-minimize{position:absolute;top:14px;right:16px;border:1px solid #d5e6d9;background:#fff;border-radius:12px;padding:9px 13px;color:#23563c;z-index:4;font-weight:600}
.call-screen.minimized .call-minimize{display:none}
.voice-result-head .voice-chat-btn{border:0;background:#e8f2ec;border-radius:10px;width:auto;padding:8px 12px;font-size:12px;font-weight:600;color:#195838}

/* Straipy workspace refresh — responsive, calm and accessible. */
:root{--ink:#19251f;--muted:#66736b;--line:#e2e9e3;--surface:#fff;--accent:#16834b;--accent-soft:#eaf5ee;--shadow:0 16px 50px rgba(21,49,30,.07)}
html{scroll-behavior:smooth}
body{color:var(--ink);background:#f6f8f5;background-image:radial-gradient(ellipse 75% 45% at 50% 4%,rgba(212,233,218,.5),transparent 72%);background-attachment:fixed}
header{height:76px;flex-wrap:nowrap;justify-content:flex-end;border-bottom:1px solid rgba(221,231,222,.85);background:rgba(255,255,255,.84);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);position:relative;z-index:2}
header .brand{margin-right:auto;font-size:24px;letter-spacing:-1.35px;color:#173d29}header .brand span{color:#23965a}
header>a{padding:10px 13px;border-radius:12px;text-decoration:none!important;color:#476252!important;font-size:13px!important;font-weight:600;white-space:nowrap;transition:background .2s,color .2s}
header>a:hover{background:var(--accent-soft);color:#145d37!important}
header form .icon{width:40px;height:40px;background:#f2f6f2}
main{padding:30px 24px 70px;align-items:center;min-height:0}
.center{max-width:790px}
.mark{width:76px;height:76px;border:1px solid #cfe5d4;background:linear-gradient(145deg,#fff,#eaf6ed);border-radius:25px;box-shadow:0 12px 35px #1e7b3b12;color:#1d7446;font-size:31px;letter-spacing:-2px;animation:straipyEnter .65s cubic-bezier(.2,.8,.2,1) both}
h1{font-weight:720;font-size:clamp(31px,4vw,49px);letter-spacing:-2.1px;color:#193c29}
.intro{font-size:16px;color:#75847a;margin-bottom:32px}
.composer{border:1px solid #dce8df;border-radius:26px;padding:17px 18px 13px;background:rgba(255,255,255,.98);box-shadow:var(--shadow),0 2px 8px #143e1b08;transition:border-color .2s,box-shadow .2s,transform .2s}
.composer:focus-within{border-color:#73bd91;box-shadow:0 0 0 4px #1e995014,0 16px 44px #123b2114}
.composer textarea{min-height:72px;padding:8px 6px;font-size:16px;line-height:1.55;resize:vertical}
.composer textarea::placeholder{color:#98a59b}
.actions{gap:10px}.actions .icon{width:45px;height:45px;border:1px solid #e1ebe4;background:#f6f9f6;color:#365c43;transition:transform .18s,background .18s,box-shadow .18s}
.actions .icon:hover:not(:disabled){transform:translateY(-2px);background:#e9f4ed;box-shadow:0 5px 14px #173d2313}
.actions .send{background:#18834a;border-color:#18834a;color:#fff;box-shadow:0 5px 13px #18834a25}
.actions .send:hover:not(:disabled){background:#126d3d;box-shadow:0 7px 19px #18834a36}
.actions .icon:active:not(:disabled){transform:scale(.94)}
.thread{gap:18px;max-height:min(61dvh,780px);padding:10px 7px 16px;scrollbar-width:thin;scrollbar-color:#cbdccf transparent}
.message{font-size:15px;line-height:1.7;animation:straipyEnter .25s ease-out both}
.message.user{background:#e8f3ea;border:1px solid #dceadf;border-radius:19px 19px 6px 19px;max-width:min(85%,620px);padding:13px 17px}
.message.assistant{background:transparent;padding:13px 7px}
.active .center{display:flex;flex-direction:column;min-height:calc(100dvh - 180px)}
.active .thread{flex:1;max-height:none;min-height:0}
.active .composer{position:sticky;bottom:14px;z-index:3}
.active main,.active .center{min-width:0}
.notice{font-size:13px}.note{font-size:12px;color:#89958c;margin-top:16px}
footer{color:#97a59b}
.call-screen{background:#f5faf6;background-image:radial-gradient(circle at 50% 35%,#e0f1e5 0,transparent 50%);color:#173b27}
.call-avatar{background:linear-gradient(140deg,#f8fff9,#dcefe1);border-color:#b4d7c0;color:#187c47}
.call-control,.call-minimize{transition:transform .18s,box-shadow .18s,background .18s}
.call-control:hover,.call-minimize:hover{transform:translateY(-2px);box-shadow:0 8px 22px #174b2718}
.call-control:active{transform:scale(.95)}
@keyframes straipyEnter{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:760px){
 header{height:62px;padding:0 14px;gap:5px;overflow-x:auto;scrollbar-width:none}
 header::-webkit-scrollbar{display:none}
 header .brand{font-size:21px;position:sticky;left:0;background:rgba(255,255,255,.95);padding-right:8px;z-index:1}
 header>a{font-size:12px!important;padding:8px 9px}
 header form .icon{width:36px;height:36px}
 main{padding:20px 14px calc(35px + env(safe-area-inset-bottom))}
 .center{max-width:100%}.mark{width:66px;height:66px;border-radius:22px;margin-bottom:24px}
 h1{font-size:clamp(29px,7vw,38px);letter-spacing:-1.5px}
 .intro{font-size:14px;margin-bottom:24px}
 .composer{padding:12px 13px 10px;border-radius:22px}
 .composer textarea{min-height:65px;font-size:16px}
 .actions .icon{width:44px;height:44px}
 .thread{gap:11px;max-height:60dvh;padding:5px 1px 14px}
 .message{font-size:14px}.message.user{max-width:91%}
 .active .center{min-height:calc(100dvh - 140px)}
 .active .composer{bottom:max(8px,env(safe-area-inset-bottom))}
 .note{line-height:1.5;margin-top:12px}
 footer{padding:8px 12px calc(12px + env(safe-area-inset-bottom))}
 .call-screen{padding:calc(env(safe-area-inset-top) + 52px) 18px calc(env(safe-area-inset-bottom) + 34px)}
 .call-avatar{width:136px;height:136px;font-size:51px}
 .call-controls{gap:22px}
}
@media(max-width:390px){header .brand{font-size:19px}header>a{padding:7px 6px;font-size:11px!important}main{padding-inline:10px}.actions .icon{width:42px;height:42px}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}.mark,.message{animation:none}.composer,.actions .icon,.call-control,.call-minimize{transition:none}}
.voice-call-launch{background:#e6f4eb!important;border-color:#b9dec6!important;color:#167c45!important;box-shadow:0 3px 12px #17784216}.voice-call-launch:hover:not(:disabled){background:#d9f0e2!important;box-shadow:0 5px 18px #1778422a!important}.voice-call-launch.voice-active{background:#d9eee1!important;color:#126e3b!important}@media(prefers-reduced-motion:reduce){.voice-call-launch{transition:none}}

.live-board{position:absolute;z-index:3;left:clamp(12px,4vw,40px);right:clamp(12px,4vw,40px);top:clamp(90px,19dvh,180px);max-height:55dvh;overflow:hidden;background:#ffffffed;backdrop-filter:blur(18px);border:1px solid #d6e9dc;border-radius:25px;box-shadow:0 25px 70px #123b2530;text-align:left;display:flex;flex-direction:column;animation:straipyEnter .32s ease-out both}
.live-board[hidden]{display:none!important}.live-board-head{display:flex;justify-content:space-between;align-items:center;padding:17px 20px;border-bottom:1px solid #e8efe9}.live-board-eyebrow{font-size:10px;letter-spacing:.16em;color:#16834b;font-weight:750}.live-board-head h3{font-size:19px;margin:5px 0 0}.live-board-head button{border:0;border-radius:50%;width:34px;height:34px;background:#eff5f0;font-size:23px;color:#3d624b}
.live-board-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;overflow-y:auto;padding:16px}.live-card{padding:18px;border:1px solid #e1ebe3;border-radius:19px;background:linear-gradient(150deg,#fff,#f5faf6);animation:straipyEnter .3s ease both;min-width:0}.live-card-title{font-size:12px;font-weight:750;letter-spacing:.05em;text-transform:uppercase;color:#587261}.live-card-value{display:block;font-size:clamp(25px,4vw,40px);line-height:1.2;letter-spacing:-.045em;margin:12px 0;color:#173d28;overflow-wrap:anywhere}.live-card-subtitle{font-size:13px;color:#43594b}.live-card-source{font-size:11px;color:#829388;margin-top:12px}.live-board-foot{border-top:1px solid #e8efe9;padding:11px 19px;font-size:11px;color:#64806c;display:flex;gap:8px;align-items:center}.live-board-dot{width:7px;height:7px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 4px #16a34a18}
.call-screen.minimized .live-board{display:none!important}
@media(max-width:600px){.live-board{top:calc(env(safe-area-inset-top) + 90px);max-height:58dvh;border-radius:22px}.live-board-cards{grid-template-columns:1fr 1fr;padding:11px;gap:9px}.live-card{padding:13px;border-radius:15px}.live-card-value{font-size:clamp(22px,6vw,31px)}.live-board-head{padding:12px 15px}.live-board-head h3{font-size:16px}.live-board-foot{padding:9px 13px}}
@media(max-width:370px){.live-board-cards{grid-template-columns:1fr}}
@media(prefers-reduced-motion:reduce){.live-board,.live-card{animation:none}}
</style>
</head>
<body>
<header><div class="brand">IQ<span>IA</span></div><a href="tasks.php" style="font-size:13px;color:#166534;text-decoration:none">Tareas</a><?php if($isMaster): ?><a href="saas-admin.php" style="font-size:13px;color:#166534;text-decoration:none">Administración SaaS</a><a href="settings.php" style="font-size:13px;color:#166534;text-decoration:none">Configurar IA</a><a href="evaluation-report.php" style="font-size:13px;color:#166534;text-decoration:none">Evaluación</a><?php endif; ?><form method="post" action="login.php"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="logout"><button class="icon" type="submit" aria-label="Cerrar sesión" title="Cerrar sesión">↗</button></form></header>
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
<button class="icon voice-call-launch" type="button" id="voice" aria-label="Llamar a Straipy" title="Llamar a Straipy"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7l.6 3a2 2 0 0 1-.6 1.8L7.3 10a16 16 0 0 0 6.7 6.7l1.5-1.8a2 2 0 0 1 1.8-.6l3 .6a2 2 0 0 1 1.7 2Z"/></svg></button>
<button class="icon send" type="submit" aria-label="Enviar mensaje" title="Enviar mensaje"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>
</div></form>
<div id="notice" class="notice" role="status" aria-live="polite"></div>
<p class="note">Las conversaciones completadas se guardan en tu cuenta privada. Toca el teléfono para llamar a Straipy.</p>
</section></main>
<footer>IQIA · IQneting</footer>
<div class="thinking" id="thinking" hidden role="status" aria-live="polite">
<span class="thinking-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-3-2-6 0-6 3-3 0-4 4-2 6-2 3 0 6 3 6 1 3 4 3 5 1 1 2 4 2 5-1 3 0 5-3 3-6 2-2 1-6-2-6 0-3-3-5-6-3Z"/><path d="M12 3v16M6 6c0 2 1 3 3 3M18 6c0 2-1 3-3 3M7 18c0-2 1-3 3-3M17 18c0-2-1-3-3-3"/></svg></span>
<span class="thinking-sub" id="thinking-time">Preparando tu respuesta</span><span class="thinking-dots" aria-hidden="true"><i></i><i></i><i></i></span>
</div>

<dialog id="research-dialog" aria-labelledby="research-heading" aria-describedby="research-topic">
<div class="research-dialog-head"><div><h2 id="research-heading">Investigación completa</h2><p id="research-topic"></p></div><button type="button" id="research-close" class="research-close" aria-label="Cerrar investigación">×</button></div>
<div id="research-body" class="research-body"></div><div id="research-actions" class="research-actions"></div>
</dialog>

<section class="call-screen" id="call-screen" hidden role="dialog" aria-modal="true" aria-label="En llamada">
 <div class="call-top">En llamada</div><button type="button" class="call-minimize" id="call-minimize">Ver chat ↘</button><button type="button" class="call-expand" id="call-expand" aria-label="Ampliar llamada">↗</button>
 <div><div class="call-avatar" aria-hidden="true">S</div><div style="height:65px"></div><h2 class="call-name">En llamada</h2><p class="call-state" id="call-state" role="status">Conectando…</p><div class="call-timer" id="call-timer">00:00</div></div>
 <section class="live-board" id="live-board" hidden aria-label="Panel visual de llamada"><div class="live-board-head"><div><span class="live-board-eyebrow">STRAIPY · LIVE DISPLAY</span><h3>En tu pantalla</h3></div><button type="button" id="live-board-close" aria-label="Ocultar panel visual">×</button></div><div class="live-board-cards" id="live-board-cards" aria-live="polite"></div><div class="live-board-foot"><span class="live-board-dot"></span>La conversación continúa en tiempo real</div></section><aside class="voice-result" id="voice-result" hidden aria-label="Información de la llamada"><div class="voice-result-head"><strong id="voice-result-title">Investigación</strong><button type="button" class="voice-chat-btn" id="voice-chat-btn">Ver en chat</button><button type="button" id="voice-result-close" aria-label="Cerrar información">×</button></div><div class="voice-result-status" id="voice-result-status">Consultando…</div><div class="voice-result-body" id="voice-result-body"></div></aside><div class="call-bottom"><div class="call-controls">
  <button type="button" class="call-control" id="call-mute" aria-label="Silenciar micrófono" aria-pressed="false"><svg viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3m-3 0h6"/></svg></button>
  <button type="button" class="call-control hangup" id="call-hangup" aria-label="Colgar llamada"><svg viewBox="0 0 24 24"><path d="M3 15v-3c5-5 13-5 18 0v3l-4 2-2-4H9l-2 4z"/></svg></button>
 </div><p class="call-hint">Habla con naturalidad. Puedes interrumpir la respuesta.<br>Para regresar al chat, cuelga la llamada.</p></div>
</section>
<script>
'use strict';
const notice=document.getElementById('notice'),message=document.getElementById('message'),thread=document.getElementById('thread'),form=document.getElementById('composer'),send=form.querySelector('button[type=submit]');
const csrf=<?=json_encode($_SESSION['csrf'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
let pending=false;
const thinking=document.getElementById('thinking'),thinkingTime=document.getElementById('thinking-time');
function append(role,content,artifact=null,job=null,topic='',messageId=null){
  const el=document.createElement('div');el.className='message '+(role==='user'?'user':'assistant');
  const validId=Number.isSafeInteger(Number(messageId))&&Number(messageId)>0;
  if(validId)el.dataset.messageId=String(messageId);
  if(role==='user')el.textContent=content;
  else{
    el.dataset.topic=topic;
    if(artifact){renderAnswer(el,content);addPdfCard(el,job?.artifact||artifact);}
    else if(job)watchPdf(el,job,job.status!=='completed');
    else if(!showResearchCard(el,content,topic)){renderAnswer(el,content);if(content)addDocumentButton(el,content);}

  }
  thread.append(el);document.querySelector('main').classList.add('active');thread.scrollTop=thread.scrollHeight;return el;
}
function renderInline(el,text){
 const parts=String(text).split(/(\x60[^\x60\n]+\x60|\*\*[^*\n]+\*\*|\[[^\]\n]+\]\(https?:\/\/[^\s)]+\)|https?:\/\/[^\s<>]+|\*[^*\n]+\*)/g);
 for(const t of parts){
  if(!t)continue;
  const link=t.match(/^\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)$/);
  if(link||/^https?:\/\//i.test(t)){const a=document.createElement('a');a.href=link?link[2]:t;a.textContent=link?link[1]:t;a.target='_blank';a.rel='noopener noreferrer';el.append(a);}
  else if(t.startsWith('**')&&t.endsWith('**')&&t.length>4){const n=document.createElement('strong');n.textContent=t.slice(2,-2);el.append(n);}
  else if(t.startsWith('\x60')&&t.endsWith('\x60')&&t.length>2){const n=document.createElement('code');n.textContent=t.slice(1,-1);el.append(n);}
  else if(t.startsWith('*')&&t.endsWith('*')&&t.length>2){const n=document.createElement('em');n.textContent=t.slice(1,-1);el.append(n);}
  else el.append(document.createTextNode(t));
 }
}
function tableCells(line){
 const s=line.trim();if(!s.includes('|'))return null;
 const cells=s.replace(/^\|/,'').replace(/\|$/,'').split(/(?<!\\)\|/).map(v=>v.trim().replace(/\\\|/g,'|'));
 return cells.length>=2?cells:null;
}
function tableDivider(cells){return cells&&cells.every(v=>/^:?-{3,}:?$/.test(v));}
function renderAnswer(el,content){
 el.replaceChildren();const split=content.lastIndexOf('\n\nFuentes:');const refs=split>=0?content.slice(split+'\n\nFuentes:'.length):'';if(split>=0)content=content.slice(0,split);
 const body=document.createElement('div');body.className='answer-body';const lines=String(content).replace(/\r\n/g,'\n').split('\n');
 const block=(tag,txt)=>{const n=document.createElement(tag);renderInline(n,txt);body.append(n);return n;};
 const startsBlock=(s,i)=>!s.trim()||/^ {0,3}(#{1,6}\s|[-*+]\s|\d+[.)]\s|\x60{3}|>\s|---\s*$)/.test(s)||Boolean(tableCells(s)&&tableDivider(tableCells(lines[i+1]||'')));
 for(let i=0;i<lines.length;){
  const line=lines[i],trim=line.trim();
  if(!trim){i++;continue;}
  if(/^ {0,3}\x60{3}/.test(line)){const pre=document.createElement('pre'),code=document.createElement('code');const lang=trim.slice(3).trim();if(lang&&/^[\w+-]{1,24}$/.test(lang))code.dataset.language=lang;i++;const raw=[];while(i<lines.length&&!/^ {0,3}\x60{3}/.test(lines[i]))raw.push(lines[i++]);if(i<lines.length)i++;code.textContent=raw.join('\n');pre.append(code);body.append(pre);continue;}
  const header=tableCells(line),divider=tableCells(lines[i+1]||'');
  // Render only complete, structurally valid tables; do not change values or infer missing columns.
  if(header&&tableDivider(divider)&&header.length===divider.length){
   const wrap=document.createElement('div');wrap.className='answer-table-scroll';wrap.tabIndex=0;wrap.setAttribute('role','region');wrap.setAttribute('aria-label','Tabla de resultados, desplazamiento horizontal');
   const table=document.createElement('table'),thead=document.createElement('thead'),tbody=document.createElement('tbody'),headrow=document.createElement('tr');table.append(thead,tbody);thead.append(headrow);
   const align=divider.map(v=>v.endsWith(':')?(v.startsWith(':')?'center':'right'):'left');
   header.forEach((cell,k)=>{const th=document.createElement('th');th.scope='col';th.style.textAlign=align[k];renderInline(th,cell);headrow.append(th);});
   i+=2;
   while(i<lines.length){const cells=tableCells(lines[i]);if(!cells||cells.length!==header.length||tableDivider(cells))break;const tr=document.createElement('tr');cells.forEach((cell,k)=>{const td=document.createElement('td');td.style.textAlign=align[k];renderInline(td,cell);tr.append(td);});tbody.append(tr);i++;}
   wrap.append(table);body.append(wrap);continue;
  }
  const h=line.match(/^ {0,3}(#{1,6})\s+(.+)$/);if(h){block('h'+Math.min(4,h[1].length+1),h[2].replace(/\s+#+\s*$/,''));i++;continue;}
  if(/^ {0,3}---+\s*$/.test(line)){body.append(document.createElement('hr'));i++;continue;}
  const list=line.match(/^ {0,3}([-*+]|\d+[.)])\s+(.+)$/);
  if(list){const ordered=/^\d/.test(list[1]),group=document.createElement(ordered?'ol':'ul');if(ordered)group.start=parseInt(list[1],10);while(i<lines.length){const m=lines[i].match(/^ {0,3}([-*+]|\d+[.)])\s+(.+)$/);if(!m||/^\d/.test(m[1])!==ordered)break;const li=document.createElement('li');renderInline(li,m[2]);group.append(li);i++;}body.append(group);continue;}
  if(/^ {0,3}>\s?/.test(line)){const q=[];while(i<lines.length&&/^ {0,3}>\s?/.test(lines[i]))q.push(lines[i++].replace(/^ {0,3}>\s?/,''));block('blockquote',q.join('\n'));continue;}
  const para=[line];i++;while(i<lines.length&&!startsBlock(lines[i],i))para.push(lines[i++]);block('p',para.join('\n'));
 }
 if(body.childNodes.length)el.append(body);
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
function watchPdf(el,job,animate=true,onUpdate=null){
 const id=Number(job.id);if(!Number.isSafeInteger(id)||id<1)return;
 if(pdfWatchers.has(id)){const existing=pdfWatchers.get(id);existing.el=el;if(onUpdate)existing.onUpdate=onUpdate;return;}
 const w={el,job,active:false,stopped:false,timer:null,errors:0,lastView:'',polling:false,lastKick:0,wake:null,onUpdate,wasPending:job.status!=='completed'};pdfWatchers.set(id,w);
 function display(){
  const j=w.job,b=w.el;
  if(typeof w.onUpdate==='function'){try{w.onUpdate(j);}catch(e){console.warn('PDF progress observer:',e);}}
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
function addOfficeExports(el,messageId){
 const wrap=document.createElement('div');wrap.className='office-export-actions';
 for(const [format,label] of [['docx','Word'],['xlsx','Excel'],['pptx','PowerPoint']]){
  const link=document.createElement('a');link.href='document-export.php?message_id='+encodeURIComponent(messageId)+'&format='+format;link.textContent='Descargar '+label;link.setAttribute('download','');link.className='doc-action';link.style.display='inline-block';link.style.margin='6px 6px 0 0';wrap.append(link);
 }
 el.append(wrap);
}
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
 try{const data=await request();let topic='';for(const m of data.messages||[]){if(m.role==='user')topic=m.content;const node=append(m.role,m.content,m.artifact||null,m.pdf_job||null,topic,m.id);if(m.attachments)showAttachmentHistory(node,m.attachments);}/* Paid learning is owner-controlled and scheduled on the server. */}catch(e){showError(e);}finally{send.disabled=false;}
}
form.addEventListener('submit',async e=>{
 e.preventDefault();const typed=message.value.trim(),files=pendingFiles.slice(),text=typed||(files.length?'Analiza los archivos adjuntos y explica lo relevante.':'');if(!text||pending||send.disabled)return;
 pending=true;send.disabled=true;message.readOnly=true;notice.classList.remove('error');notice.textContent='Straipy está razonando…';
 attachButton.disabled=true;drawAttachments();const sent=append('user',text),started=Date.now();showAttachmentHistory(sent,files.map(f=>({filename:f.file.name})));message.value='';thinkingTime.textContent=files.length?'Adjuntando archivos…':'Preparando tu respuesta…';thread.append(thinking);thinking.hidden=false;thread.scrollTop=thread.scrollHeight;
 let stage=files.length?'Adjuntando archivos':'Preparando tu respuesta',draft='',bubble=null,paintPending=false;
 const timer=setInterval(()=>{const elapsed=Math.floor((Date.now()-started)/1000);notice.textContent=stage+' · '+elapsed+' s';},1000);
 try{
  const ids=await uploadSelected(files);
  stage='Preparando tu respuesta';thinkingTime.textContent=stage+'…';
  const data=await streamAnswer(text,d=>{
   if(d.type==='stage'){stage=d.text;thinkingTime.textContent=stage;if(d.text.includes('recuperando el borrador')&&bubble){bubble.textContent='Recuperando el borrador…';draft='';}}
   if(d.type==='delta'){thinking.hidden=true;if(!bubble)bubble=append('assistant','');draft+=d.text;if(!paintPending){paintPending=true;requestAnimationFrame(()=>{paintPending=false;if(pending&&bubble){renderAnswer(bubble,draft);thread.scrollTop=thread.scrollHeight;}});}stage='Redactando respuesta';}
  },ids);
  if(files.length){sent.querySelector('.attachment-list')?.remove();showAttachmentHistory(sent,files.map(f=>({id:f.id,filename:f.file.name})));}for(const f of files)if(f.preview)URL.revokeObjectURL(f.preview);pendingFiles=[];drawAttachments();
  thinking.hidden=true;if(!bubble)bubble=append('assistant','');bubble.dataset.topic=text;if(data.artifact){renderAnswer(bubble,data.answer);addPdfCard(bubble,data.artifact);}else if(data.pdf_job){if(data.background)data.pdf_job.background=data.background;watchPdf(bubble,data.pdf_job);}else if(!showResearchCard(bubble,data.answer,text,false,true)){renderAnswer(bubble,data.answer);addDocumentButton(bubble,data.answer);if(data.office_export&&/^document-export\\.php\\?artifact_id=[1-9][0-9]*&format=docx$/.test(data.office_export.url||'')){const download=workNode('a','work-download',data.office_export.label||'Descargar Word');download.href=data.office_export.url;download.setAttribute('download','');bubble.append(download);}}thread.scrollTop=thread.scrollHeight;retryText='';retryKey='';if(data.task_id){const a=document.createElement('a');a.href='tasks.php';a.textContent='Consultar tareas registradas';bubble.append(document.createElement('br'),a);}
  notice.textContent=data.pdf_job&&!data.artifact?'Solicitud guardada · Puedes seguir utilizando Straipy':'Conversación guardada · '+((Date.now()-started)/1000).toFixed(1)+' s';
  if(voiceActive){if(data.pdf_job&&!data.artifact){voiceSpeak('He registrado la generación del documento. Podemos continuar.');}else voiceSpeak(data.answer||'He guardado la respuesta.');}/* No implicit paid maintenance from the UI. */
 }catch(e){if(bubble){bubble.textContent=draft+'\n\n[Respuesta sin confirmación de guardado.]';}else sent.remove();message.value=typed;showError(e);}
 finally{clearInterval(timer);thinking.hidden=true;thinking.remove();pending=false;send.disabled=false;message.readOnly=false;attachButton.disabled=false;drawAttachments();if(!researchDialog.open&&!voiceActive)message.focus();}
});
message.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();form.requestSubmit();}});
// Genuine low-latency audio conversation through OpenAI Realtime WebRTC.
// Never expose the permanent API key: the server issues a short-lived client secret.
const voiceButton=document.getElementById('voice');
const callScreen=document.getElementById('call-screen'),callState=document.getElementById('call-state'),callTimer=document.getElementById('call-timer'),callMute=document.getElementById('call-mute'),callHangup=document.getElementById('call-hangup');
let callStartedAt=0,callClock=null;
let voiceRingContext=null,voiceRingTimer=null;
function voiceRingStop(){
 if(voiceRingTimer!==null){clearInterval(voiceRingTimer);voiceRingTimer=null;}
 if(voiceRingContext){const context=voiceRingContext;voiceRingContext=null;context.close().catch(()=>{});}
}
function voiceRingStart(){
 voiceRingStop();
 const AC=window.AudioContext||window.webkitAudioContext;if(!AC)return;
 try{
  const context=new AC();voiceRingContext=context;context.resume().catch(()=>{});
  const pulse=()=>{
   if(voiceRingContext!==context||context.state==='closed')return;
   const now=context.currentTime;
   for(const start of [0,.42])for(const hz of [440,480]){
    const oscillator=context.createOscillator(),gain=context.createGain();
    oscillator.type='sine';oscillator.frequency.value=hz;
    gain.gain.setValueAtTime(0,now+start);
    gain.gain.linearRampToValueAtTime(.022,now+start+.025);
    gain.gain.setValueAtTime(.022,now+start+.27);
    gain.gain.linearRampToValueAtTime(0,now+start+.31);
    oscillator.connect(gain);gain.connect(context.destination);
    oscillator.start(now+start);oscillator.stop(now+start+.32);
   }
  };
  pulse();voiceRingTimer=setInterval(pulse,2700);
 }catch(_){voiceRingStop();}
}

function callShow(){callScreen.classList.remove('minimized');callScreen.hidden=false;callState.textContent='Llamando…';callTimer.textContent='00:00';callScreen.classList.remove('speaking');}
function callHide(){liveBoard.hidden=true;liveBoardHidden=false;liveCards.clear();liveBoardCards.replaceChildren();voiceRestoreResult();callScreen.classList.remove('minimized');voiceResult.hidden=true;callScreen.hidden=true;callScreen.classList.remove('speaking');clearInterval(callClock);callClock=null;callStartedAt=0;callMute.setAttribute('aria-pressed','false');}
function callConnected(){voiceRingStop();callStartedAt=Date.now();clearInterval(callClock);callClock=setInterval(()=>{const sec=Math.floor((Date.now()-callStartedAt)/1000);callTimer.textContent=String(Math.floor(sec/60)).padStart(2,'0')+':'+String(sec%60).padStart(2,'0');},1000);}
document.getElementById('call-minimize').addEventListener('click',()=>{callScreen.classList.add('minimized');voiceRestoreResult();});
document.getElementById('call-expand').addEventListener('click',()=>{callScreen.classList.remove('minimized');if(liveCards.size&&!liveBoardHidden)liveBoard.hidden=false;voiceBringResult();});
document.getElementById('voice-chat-btn').addEventListener('click',()=>{callScreen.classList.add('minimized');voiceRestoreResult();document.getElementById('thread').scrollTop=document.getElementById('thread').scrollHeight;});
callHangup.addEventListener('click',()=>voiceStop());
callMute.addEventListener('click',()=>{const muted=callMute.getAttribute('aria-pressed')!=='true';voiceStream?.getAudioTracks().forEach(t=>t.enabled=!muted);callMute.setAttribute('aria-pressed',String(muted));callMute.setAttribute('aria-label',muted?'Activar micrófono':'Silenciar micrófono');callState.textContent=muted?'Micrófono silenciado':'En llamada · Te escucho';});

let voiceActive=false,voiceSpeaking=false,voiceConnection=null,voiceStream=null,voiceAudio=null,voiceChannel=null,voiceGeneration=0;
let voiceDisconnectTimer=null,voiceRecoveryAttempts=0,voiceAudioLastPlay=0,voiceAbortController=new AbortController();
function voiceClearDisconnect(){if(voiceDisconnectTimer!==null){clearTimeout(voiceDisconnectTimer);voiceDisconnectTimer=null;}}

const voiceResult=document.getElementById('voice-result'),voiceResultTitle=document.getElementById('voice-result-title'),voiceResultStatus=document.getElementById('voice-result-status'),voiceResultBody=document.getElementById('voice-result-body');
document.getElementById('voice-result-close').addEventListener('click',()=>{voiceResult.hidden=true;});

const liveBoard=document.getElementById('live-board'),liveBoardCards=document.getElementById('live-board-cards');
const liveCards=new Map();let liveBoardHidden=false;
document.getElementById('live-board-close').addEventListener('click',()=>{liveBoardHidden=true;liveBoard.hidden=true;});
function voiceDisplayCard(args){
 const title=String(args.title||'').trim().slice(0,80),raw=String(args.value||'').trim().slice(0,120);
 if(!title||!raw)return {ok:false,error:'Falta título o valor'};
 const kind=['money','text','number'].includes(args.kind)?args.kind:'text';
 let shown=raw;
 if(kind==='money'){
  const amount=Number(raw.replace(/[$,\\s]/g,''));
  if(!Number.isFinite(amount)||amount<0)return {ok:false,error:'Importe inválido'};
  shown=new Intl.NumberFormat('es-MX',{style:'currency',currency:'MXN',maximumFractionDigits:2}).format(amount);
 }
 const key=title.toLocaleLowerCase('es-MX');
 let card=liveCards.get(key);
 if(!card){card=document.createElement('article');card.className='live-card';liveCards.set(key,card);liveBoardCards.append(card);}
 card.replaceChildren();
 const heading=document.createElement('div');heading.className='live-card-title';heading.textContent=title;
 const value=document.createElement('strong');value.className='live-card-value';value.textContent=shown;
 const subtitle=document.createElement('div');subtitle.className='live-card-subtitle';subtitle.textContent=String(args.subtitle||'').slice(0,160);
 const source=document.createElement('div');source.className='live-card-source';source.textContent=String(args.source||'Información de la conversación').slice(0,160);
 card.append(heading,value,subtitle,source);
 liveBoardHidden=false;liveBoard.hidden=false;callScreen.classList.remove('minimized');
 card.scrollIntoView({block:'nearest',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
 // Mirror the visual result into the saved conversation without duplicating the audio transcript.
 voiceSave('assistant','[Panel visual] '+title+': '+shown+(subtitle.textContent?' · '+subtitle.textContent:'')+' · '+source.textContent,'live_'+crypto.randomUUID());
 return {ok:true,displayed:true,title,value:shown};
}
let voiceLiveBubble=null;
function voiceRestoreResult(){
 if(voiceLiveBubble&&voiceLiveBubble.parentElement===voiceResultBody){document.getElementById('thread').append(voiceLiveBubble);document.getElementById('thread').scrollTop=document.getElementById('thread').scrollHeight;}
}
function voiceBringResult(){
 if(voiceLiveBubble&&!callScreen.classList.contains('minimized')){voiceResultBody.replaceChildren(voiceLiveBubble);voiceResult.hidden=false;}
}
function voiceShowResult(title,status,content){voiceRestoreResult();voiceLiveBubble=null;
 voiceResult.hidden=false;voiceResultTitle.textContent=title;voiceResultStatus.textContent=status;voiceResultBody.replaceChildren();
 if(content){const p=document.createElement('div');p.textContent=content;voiceResultBody.append(p);}
}
function voiceToolOutput(callId,output){
 if(voiceChannel?.readyState!=='open')return;
 voiceQueueToolResult(callId,output);
}
async function voiceRunTool(name,callId,args){
 const isPdf=name==='create_pdf',query=String(isPdf?args.request:args.query||'').trim();
 if(!query){voiceToolOutput(callId,{error:'Solicitud vacía'});return;}
 const instruction=isPdf?( /\\bpdf\\b/i.test(query)?query:'Genera un documento PDF: '+query):query;
 voiceShowResult(isPdf?'Documento PDF':'Investigación',isPdf?'Preparando el documento…':'Consultando información…',null);
 const requestId=voiceSessionId+'_'+callId;
 if(!voiceRunTool.requests)voiceRunTool.requests=new Map();
 if(voiceRunTool.requests.has(requestId)){voiceToolOutput(callId,{status:'already_requested',message:'La solicitud ya fue registrada.'});return;}
 voiceRunTool.requests.set(requestId,true);
 try{
  // Exactly the same chat endpoint and PDF job engine used by written requests.
  const request_key=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(requestId)))).slice(0,16).map(v=>v.toString(16).padStart(2,'0')).join('');
  const r=await fetch('chat.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({message:instruction,stream:false,request_key})});
  const data=await r.json();if(!r.ok||data.error)throw Error(data.error||'No se pudo completar');
  const p=document.createElement('div');p.textContent=data.answer||'';voiceResultBody.replaceChildren();
  voiceLiveBubble=document.createElement('div');voiceLiveBubble.className='message assistant';voiceResultBody.append(voiceLiveBubble);
  if(data.artifact){
   voiceResultStatus.textContent='Documento listo';
   addPdfCard(voiceLiveBubble,data.artifact);
  }else if(data.pdf_job){
   voiceResultStatus.textContent='Generando documento…';
   if(data.background)data.pdf_job.background=data.background;
   let lastPhase='',completedNotified=false;
   const voiceJobId=Number(data.pdf_job.id);
   watchPdf(voiceLiveBubble,data.pdf_job,true,(job)=>{
    if(Number(job.id)!==voiceJobId)return;
    if(job.artifact||job.status==='completed'){
     voiceResultStatus.textContent=job.artifact?'Documento terminado · Listo para descargar':'Trabajo terminado';
     if(!completedNotified){completedNotified=true;notice.textContent='✓ Documento terminado y guardado. Puedes descargarlo desde el chat.';if(job.artifact)voiceNotifyJobDone(voiceJobId);}
    }else if(job.status==='failed'){voiceResultStatus.textContent='Generación interrumpida · Revisa el detalle';}
    else if(job.status==='cancelled'){voiceResultStatus.textContent='Trabajo detenido';}
    else{
     const phase=job.phase||job.stage||'';
     if(phase!==lastPhase){lastPhase=phase;const steps=pdfWorkflow(job),active=steps.find(x=>x.state==='active'||x.state==='queued');voiceResultStatus.textContent=active?'En proceso · '+active.name:'Generando documento…';}
    }
   });
   // The watcher displays the same progress, finished PDF card and download control as text chat.
  }else if(!isPdf){
   voiceResultStatus.textContent='Resultados disponibles';
   if(!showResearchCard(voiceLiveBubble,data.answer||'',query,false,true))renderAnswer(voiceLiveBubble,data.answer||'');
  }else{
   voiceResultStatus.textContent='Respuesta recibida';
   renderAnswer(voiceLiveBubble,data.answer||'');
  }
  // Never invent a link or report a pending PDF as completed.
  voiceToolOutput(callId,{status:data.artifact?'completed':data.pdf_job?'processing':'answered',answer:data.answer||'',pdf_job_id:data.pdf_job?.id||null,document_ready:!!data.artifact});
 }catch(e){voiceResultStatus.textContent='No se pudo completar';voiceResultBody.textContent=e.message;voiceToolOutput(callId,{status:'error',error:e.message});}
}

let voiceResponseBusy=false,voicePendingAnnouncements=[],voiceToolReplies=[],voiceUserSpeaking=false;
let voiceLastEventAt=0,voiceLastTurnAt=0,voiceHealthTimer=null,voiceErrorCount=0,voiceStallRecoveries=0,voiceRecoveryPending=false;
function voiceClearHealth(){if(voiceHealthTimer!==null){clearInterval(voiceHealthTimer);voiceHealthTimer=null;}}
let voiceDiagnosticLast=new Map();
function voiceDiagnostic(event){
 const now=Date.now();if(now-(voiceDiagnosticLast.get(event)||0)<10000)return;voiceDiagnosticLast.set(event,now);
 const session=voiceSessionId,connection=voiceConnection?.connectionState||'none',channel=voiceChannel?.readyState||'none';
 fetch('voice-memory.php',{method:'POST',credentials:'same-origin',cache:'no-store',keepalive:true,headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action:'diagnostic',session,event,connection,channel})}).catch(()=>{});
}

function voiceSendNextResponse(){
 if(!voiceActive||voiceChannel?.readyState!=='open'||voiceResponseBusy||voiceSpeaking||voiceUserSpeaking)return;
 if(voiceToolReplies.length){voiceResponseBusy=true;try{voiceChannel.send(JSON.stringify({type:'response.create'}));}catch(e){voiceResponseBusy=false;console.warn('Voice tool response',e);}return;}
 voiceFlushAnnouncements();
}
function voiceQueueToolResult(callId,output){
 if(voiceChannel?.readyState!=='open'||!voiceActive)return;
 try{voiceChannel.send(JSON.stringify({type:'conversation.item.create',item:{type:'function_call_output',call_id:callId,output:JSON.stringify(output)}}));voiceToolReplies.push(callId);voiceSendNextResponse();}
 catch(e){console.warn('Voice tool result',e);}
}

function voiceNotifyJobDone(jobId){
 const message='Notificación automática del sistema: el documento PDF con identificador '+Number(jobId)+' terminó de generarse y está listo para descargar en el chat. Informa al usuario de forma natural y muy breve. No atribuyas este mensaje al usuario.';
 voicePendingAnnouncements.push({session:voiceSessionId,generation:voiceGeneration,message});voiceFlushAnnouncements();
}
function voiceFlushAnnouncements(){
 if(voiceResponseBusy||voiceSpeaking||voiceUserSpeaking||voiceToolReplies.length||voiceChannel?.readyState!=='open'||!voiceActive)return;
 const item=voicePendingAnnouncements.shift();if(!item)return;
 if(item.session!==voiceSessionId||item.generation!==voiceGeneration){voiceFlushAnnouncements();return;}
 voiceResponseBusy=true;
 try{
  voiceChannel.send(JSON.stringify({type:'conversation.item.create',item:{type:'message',role:'user',content:[{type:'input_text',text:item.message}]}}));
  voiceChannel.send(JSON.stringify({type:'response.create'}));
 }catch(e){voiceResponseBusy=false;console.warn('Voice job completion notice:',e);}
}
let voiceSaveQueue=Promise.resolve(),voiceSessionId='',voiceSeenEvents=new Set(),voiceSaveFailures=0;
function voiceMemoryRequest(action,extra){
 return fetch('voice-memory.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action,...extra})}).then(async r=>{const d=await r.json();if(!r.ok)throw Error(d.error||'Error de memoria');return d;});
}
function voiceSave(role,text,itemId){
 const value=String(text||'').trim();if(!value)return;
 const key=voiceSessionId+'_'+role+'_'+String(itemId||crypto.randomUUID()).replace(/[^a-zA-Z0-9_-]/g,'').slice(0,65);
 if(voiceSeenEvents.has(key))return;voiceSeenEvents.add(key);
 voiceSaveQueue=voiceSaveQueue.then(async()=>{
  let data;
  try{data=await voiceMemoryRequest('save',{role,text:value,event_id:key});}
  catch(e){await new Promise(resolve=>setTimeout(resolve,500));data=await voiceMemoryRequest('save',{role,text:value,event_id:key});}
  if(data.ok&&!data.duplicate)append(role,value);
 }).catch(e=>{voiceSaveFailures++;console.warn('Voice memory save failed:',e.message);notice.textContent='Una parte de la llamada no se pudo guardar. Revisa la conexión.';});
}
async function voiceRecall(callId,query){
 let result;
 try{result=await voiceMemoryRequest('recall',{query:String(query||'').slice(0,600)});}
 catch(e){result={error:'No se pudo consultar la memoria: '+e.message};}
 if(voiceChannel?.readyState!=='open')return;
 voiceQueueToolResult(callId,result);
}

function voiceSpeak(_text){} // Text chat remains separate; realtime audio speaks through the remote track.
function voiceStop(){
 voiceBackgroundSince=0;voiceRingStop();voiceGeneration++;voiceClearHealth();voiceAbortController.abort();voiceAbortController=new AbortController();voiceActive=false;voiceSpeaking=false;voiceResponseBusy=false;voiceUserSpeaking=false;voiceRecoveryPending=false;voiceToolReplies=[];voicePendingAnnouncements=[];voiceRecoveryAttempts=0;voiceClearDisconnect();callHide();
 if(voiceSaveFailures)notice.textContent='Algunos turnos de voz no pudieron guardarse.';
 voiceButton.disabled=false;voiceButton.setAttribute('aria-pressed','false');
 voiceButton.title='Llamar a Straipy';voiceButton.classList.remove('voice-active');
 try{voiceChannel?.close();}catch(_){}
 try{voiceConnection?.close();}catch(_){}
 try{voiceStream?.getTracks().forEach(t=>t.stop());}catch(_){}
 try{voiceAudio?.pause();}catch(_){}
 if(voiceAudio){voiceAudio.srcObject=null;voiceAudio.remove();}
 voiceChannel=null;voiceConnection=null;voiceStream=null;voiceAudio=null;
 notice.textContent='Llamada finalizada';
}
async function voiceStart(){
 if(!window.RTCPeerConnection||!navigator.mediaDevices?.getUserMedia){notice.textContent='Tu navegador no permite llamadas WebRTC.';return;}
 const generation=++voiceGeneration;voiceSessionId='v'+crypto.randomUUID().replace(/-/g,'');voiceSeenEvents=new Set();voiceSaveFailures=0;voiceRecoveryAttempts=0;voiceToolReplies=[];voiceUserSpeaking=false;voiceLastEventAt=Date.now();voiceLastTurnAt=Date.now();voiceErrorCount=0;voiceStallRecoveries=0;voiceRecoveryPending=false;voiceButton.disabled=true;callShow();callState.textContent='Preparando llamada…';notice.textContent='Preparando conexión de voz…';
 let pc=null,stream=null,audio=null;
 try{
  const sessionAbort=new AbortController(),sessionTimeout=setTimeout(()=>sessionAbort.abort(),25000);
  let response;
  try{response=await fetch('realtime-session.php',{method:'POST',headers:{'X-CSRF-Token':csrf,'Content-Type':'application/json'},body:'{}',credentials:'same-origin',cache:'no-store',signal:sessionAbort.signal});}
  finally{clearTimeout(sessionTimeout);}
  const rawSession=await response.text();
  let session=null;
  try{session=rawSession?JSON.parse(rawSession):null;}catch(_){}
  if(!session||typeof session!=='object'){
   voiceDiagnostic('session_invalid_json');
   throw Error(response.status===401?'Tu sesión venció. Inicia sesión nuevamente.':response.status===403?'Tu sesión necesita renovarse. Recarga Straipy.':'El servidor de llamadas no respondió correctamente (HTTP '+response.status+'). Intenta de nuevo.');
  }
  if(!response.ok||!session.client_secret)throw Error(session.error||'No se pudo autenticar la llamada (HTTP '+response.status+').');
  if(generation!==voiceGeneration)return;
  callState.textContent='Activando micrófono…';
  stream=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true,channelCount:1},video:false});
  if(generation!==voiceGeneration){stream.getTracks().forEach(t=>t.stop());return;}
  pc=new RTCPeerConnection();voiceConnection=pc;voiceStream=stream;
  audio=document.createElement('audio');audio.autoplay=true;audio.playsInline=true;audio.preload='auto';audio.setAttribute('playsinline','');audio.style.display='none';document.body.appendChild(audio);voiceAudio=audio;
  // Playback stalls can occur on mobile even when the WebRTC peer is connected.
  audio.addEventListener('waiting',()=>{if(generation===voiceGeneration&&voiceActive){callState.textContent='Recuperando sonido…';}});
  audio.addEventListener('stalled',()=>{if(generation===voiceGeneration&&voiceActive){callState.textContent='Recuperando sonido…';}});
  audio.addEventListener('playing',()=>{if(generation===voiceGeneration&&voiceActive&&voiceSpeaking)callState.textContent='En llamada · Hablando…';});
  audio.addEventListener('pause',()=>{if(generation===voiceGeneration&&voiceActive&&audio.srcObject&&pc.connectionState==='connected')voiceResumeAudio();});
  document.addEventListener('visibilitychange',()=>{if(generation===voiceGeneration&&voiceActive&&!document.hidden)voiceResumeAudio();},{signal:voiceAbortController.signal});
  pc.ontrack=event=>{if(generation!==voiceGeneration)return;audio.srcObject=event.streams[0];voiceResumeAudio();};
  function voiceResumeAudio(){
   if(generation!==voiceGeneration||!audio?.srcObject)return;
   if(!audio.paused)return;
   const now=Date.now();if(now-voiceAudioLastPlay<700)return;voiceAudioLastPlay=now;
   audio.play().catch(()=>{if(generation===voiceGeneration)callState.textContent='Toca la pantalla para reactivar el sonido';});
  }
  stream.getAudioTracks().forEach(track=>{
   track.addEventListener('mute',()=>{if(generation===voiceGeneration&&voiceActive)callState.textContent='Micrófono interrumpido temporalmente…';});
   track.addEventListener('unmute',()=>{if(generation===voiceGeneration&&voiceActive)callState.textContent='En llamada · Te escucho';});
   track.addEventListener('ended',()=>{if(generation===voiceGeneration&&voiceActive)callState.textContent='El sistema cerró el micrófono. Vuelve a llamar.';});
  });
  pc.onconnectionstatechange=()=>{
   if(generation!==voiceGeneration)return;
   const state=pc.connectionState;
   if(state==='connected'){voiceDiagnostic('peer_connected');voiceClearDisconnect();voiceRecoveryAttempts=0;voiceResumeAudio();if(voiceActive)callState.textContent=voiceSpeaking?'En llamada · Hablando…':'En llamada · Te escucho';return;}
   if(state==='disconnected'){voiceDiagnostic('peer_disconnected');callState.textContent='Reconectando audio…';voiceClearDisconnect();try{pc.restartIce();}catch(_){}voiceDisconnectTimer=setTimeout(()=>{if(generation===voiceGeneration&&pc.connectionState==='disconnected'){voiceStop();notice.textContent='Se perdió la conexión. Vuelve a llamar.';}},25000);return;}
   if(state==='failed'){voiceDiagnostic('peer_failed');callState.textContent='Restableciendo conexión…';voiceRecoveryAttempts++;try{pc.restartIce();}catch(_){}voiceClearDisconnect();voiceDisconnectTimer=setTimeout(()=>{if(generation===voiceGeneration&&pc.connectionState!=='connected'){voiceStop();notice.textContent='No fue posible restablecer el audio.';}},20000);return;}
   if(state==='closed')voiceStop();
  };
  stream.getTracks().forEach(track=>pc.addTrack(track,stream));
  const dc=pc.createDataChannel('oai-events');voiceChannel=dc;
  dc.onopen=()=>{if(generation===voiceGeneration&&voiceActive){voiceRingStop();callConnected();callState.textContent='En llamada · Te escucho';voiceFlushAnnouncements();}};
  dc.onclose=()=>{if(generation===voiceGeneration&&voiceActive){voiceDiagnostic('data_channel_closed');callState.textContent='Canal de voz desconectado. Reconecta la llamada.';}};
  dc.onmessage=event=>{
   try{
    const data=JSON.parse(event.data);
    if(data.type==='conversation.item.input_audio_transcription.completed'&&data.transcript)voiceSave('user',data.transcript,data.item_id||data.event_id);
    if((data.type==='response.output_audio_transcript.done'||data.type==='response.audio_transcript.done')&&data.transcript)voiceSave('assistant',data.transcript,data.item_id||data.event_id);
    if(data.type==='response.function_call_arguments.done'&&data.name==='display_live_card'&&data.call_id){let args={};try{args=JSON.parse(data.arguments||'{}');}catch(_){}voiceToolOutput(data.call_id,voiceDisplayCard(args));}
    if(data.type==='response.function_call_arguments.done'&&['create_pdf','research'].includes(data.name)&&data.call_id){let args={};try{args=JSON.parse(data.arguments||'{}');}catch(_){}voiceRunTool(data.name,data.call_id,args);}
    if(data.type==='response.function_call_arguments.done'&&data.name==='recall_memory'&&data.call_id){
     let args={};try{args=JSON.parse(data.arguments||'{}');}catch(_){}
     voiceRecall(data.call_id,args.query||'');
    }
    voiceLastEventAt=Date.now();
    if(data.type==='error'){
     const code=String(data.error?.code||'');voiceErrorCount++;voiceDiagnostic('provider_error');
     if(code==='response_already_in_progress'||code==='conversation_already_has_active_response'){voiceResponseBusy=true;}
     else if(code==='response_cancel_not_active'){voiceResponseBusy=false;voiceLastEventAt=Date.now();if(voiceRecoveryPending){voiceRecoveryPending=false;voiceResponseBusy=true;try{voiceChannel.send(JSON.stringify({type:'response.create'}));}catch(e){voiceResponseBusy=false;}}else if(voiceToolReplies.length)voiceSendNextResponse();}
     else if(code==='invalid_request_error'||code==='server_error'){voiceResponseBusy=false;voiceToolReplies=[];}
     callState.textContent='Problema de audio: '+(data.error?.message||'Intenta nuevamente');
     console.warn('Realtime error',code,data.error?.message);
    }
    if(data.type==='input_audio_buffer.speech_started'){voiceUserSpeaking=true;voiceLastTurnAt=Date.now();if(!voiceResponseBusy&&!voiceSpeaking)callState.textContent='Te escucho…';}
    if(data.type==='input_audio_buffer.speech_stopped'||data.type==='input_audio_buffer.committed'){voiceUserSpeaking=false;voiceLastTurnAt=Date.now();}
    if(data.type==='response.created'){voiceToolReplies=[];voiceStallRecoveries=0;voiceRecoveryPending=false;}
    if(data.type==='response.created'){voiceResponseBusy=true;callState.textContent='En llamada · Respondiendo…';}
    if(data.type==='response.done'){
     const shouldRecover=voiceRecoveryPending;voiceRecoveryPending=false;
     voiceResponseBusy=false;voiceLastTurnAt=Date.now();
     if(data.response?.status==='failed')voiceDiagnostic('response_failed');
     if(data.response?.status==='failed')console.warn('Realtime response failed',data.response.status_details);
     if(!voiceSpeaking){
      callState.textContent='En llamada · Te escucho';
      callScreen.classList.remove('speaking');
      if(shouldRecover&&!voiceUserSpeaking&&voiceChannel?.readyState==='open'){
       voiceResponseBusy=true;try{voiceChannel.send(JSON.stringify({type:'response.create'}));voiceDiagnostic('response_recovery_resumed');}catch(e){voiceResponseBusy=false;console.warn('Recovery response',e);}
      }else voiceSendNextResponse();
     }
    }
    if(data.type==='output_audio_buffer.started'){
     voiceSpeaking=true;
     callState.textContent='En llamada · Hablando…';
     callScreen.classList.add('speaking');
     voiceResumeAudio();
    }
    if(data.type==='output_audio_buffer.stopped'||data.type==='output_audio_buffer.cleared'){
     voiceSpeaking=false;
     callScreen.classList.remove('speaking');
     if(!voiceResponseBusy){callState.textContent='En llamada · Te escucho';voiceSendNextResponse();}
    }
   }catch(_){}
  };
  callState.textContent='Estableciendo conexión…';
  const offer=await pc.createOffer();await pc.setLocalDescription(offer);
  const callAbort=new AbortController(),callTimeout=setTimeout(()=>callAbort.abort(),20000);
  let answer;
  try{answer=await fetch('https://api.openai.com/v1/realtime/calls',{method:'POST',headers:{Authorization:'Bearer '+session.client_secret,'Content-Type':'application/sdp'},body:offer.sdp,signal:callAbort.signal});}
  finally{clearTimeout(callTimeout);}
  if(!answer.ok)throw Error('El proveedor rechazó la conexión de audio ('+answer.status+').');
  await pc.setRemoteDescription({type:'answer',sdp:await answer.text()});
  if(generation!==voiceGeneration){voiceStop();return;}
  voiceActive=true;voiceDiagnostic('call_started');
  callState.textContent='Conectando audio…';voiceRingStart();
  voiceClearHealth();
  voiceHealthTimer=setInterval(()=>{
   if(generation!==voiceGeneration||!voiceActive)return;
   if(pc.connectionState==='connected'&&audio?.paused&&audio.srcObject)voiceResumeAudio();
   if(voiceChannel?.readyState!=='open'){voiceDiagnostic('channel_unavailable');callState.textContent='Canal de conversación desconectado';return;}
   // Recover a stale response lifecycle only when there is no incoming audio or active speech.
   if(voiceResponseBusy&&!voiceSpeaking&&!voiceUserSpeaking&&Date.now()-voiceLastEventAt>18000){
    voiceDiagnostic('response_stalled');
    console.warn('Realtime stalled response',{connection:pc.connectionState,channel:voiceChannel.readyState,errors:voiceErrorCount});
    if(voiceStallRecoveries>=2){
     voiceDiagnostic('response_recovery_exhausted');
     callState.textContent='La conversación dejó de responder. Finaliza y vuelve a iniciar la llamada.';
     return;
    }
    voiceStallRecoveries++;voiceRecoveryPending=true;voiceLastEventAt=Date.now();
    callState.textContent='Restableciendo conversación…';
    // Ask the provider to cancel only if a response is actually active; the next
    // response is requested after its done event. Never discard pending tool output.
    try{voiceChannel.send(JSON.stringify({type:'response.cancel'}));voiceDiagnostic('response_recovery_requested');}
    catch(e){console.warn('Realtime recovery failed',e);}

   }
  },4000);
  voiceButton.disabled=false;voiceButton.setAttribute('aria-pressed','true');
  voiceButton.title='Finalizar llamada';voiceButton.classList.add('voice-active');
  notice.textContent='En llamada · Te escucho';
 }catch(error){
  if(generation!==voiceGeneration)return;
  const msg=error?.name==='NotAllowedError'?'Permite el micrófono para llamar.':error?.name==='AbortError'?'La conexión tardó demasiado. Comprueba tu red e intenta nuevamente.':(error?.message||'No se pudo iniciar la llamada.');
  voiceStop();notice.textContent=msg;
 }
}
voiceButton.addEventListener('click',()=>{if(voiceActive){voiceStop();return;}if(!voiceButton.disabled)voiceStart();});
let voiceBackgroundSince=0;
document.addEventListener('visibilitychange',()=>{
 if(!voiceActive)return;
 if(document.hidden){
  voiceBackgroundSince=Date.now();
  voiceDiagnostic('app_backgrounded');
  return; // Keep WebRTC, microphone and remote audio alive while the browser permits it.
 }
 const awayMs=voiceBackgroundSince?Date.now()-voiceBackgroundSince:0;
 voiceBackgroundSince=0;
 voiceDiagnostic('app_foregrounded');
 if(voiceAudio?.paused&&voiceAudio?.srcObject)voiceAudio.play().catch(()=>{callState.textContent='Toca la pantalla para activar el audio';});
 if(voiceConnection?.connectionState==='disconnected'){try{voiceConnection.restartIce();}catch(_){}callState.textContent='Reconectando audio…';}
 else if(voiceChannel?.readyState==='open'){
  callState.textContent=awayMs>0?'En llamada · Te escucho':'En llamada · Te escucho';
  // A provider-visible, no-response context note allows Straipy to understand a return
  // without pretending the user spoke or interrupting a live answer.
  if(awayMs>1500){
   try{voiceChannel.send(JSON.stringify({type:'conversation.item.create',item:{type:'message',role:'user',content:[{type:'input_text',text:'[Evento de interfaz, no pronunciado por el usuario: regresó a Straipy después de '+Math.round(awayMs/1000)+' segundos en segundo plano. No saludes ni respondas a este evento; continúa escuchando normalmente.]'}]}}));}catch(e){console.warn('Voice foreground context',e);}
  }
 }
});
callScreen.addEventListener('pointerdown',()=>{if(voiceActive&&voiceAudio?.paused&&voiceAudio?.srcObject)voiceAudio.play().catch(()=>{});},{passive:true});
window.addEventListener('online',()=>{if(voiceActive&&voiceConnection?.connectionState==='disconnected'){try{voiceConnection.restartIce();}catch(_){}callState.textContent='Reconectando llamada…';}});
window.addEventListener('pagehide',()=>{if(voiceActive)voiceDiagnostic('page_unloading');});

load();
</script>
</body>
</html>
