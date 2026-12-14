<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/saas.php';
iqia_session();
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
if(isset($_SESSION['user_id'])){header('Location: ./',true,303);exit;}
$error='';
try{
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok())throw new DomainException('Sesión vencida. Recarga la página.');
        $get=static fn(string $k):string=>is_string($_POST[$k]??null)?$_POST[$k]:'';
        $user=iqia_saas_register(iqia_db(),$get('company'),$get('email'),$get('password'),(string)($_SERVER['REMOTE_ADDR']??'unknown'));
        iqia_login($user);header('Location: ./',true,303);exit;
    }
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='Registro temporalmente no disponible.';error_log('Straipy signup: '.get_class($e));}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Straipy · Crear cuenta</title><style>*{box-sizing:border-box}body{margin:0;background:#f5f6f3;color:#202822;font:16px system-ui;min-height:100dvh;display:grid;place-items:center;padding:20px}main{width:min(100%,440px);background:white;border:1px solid #dfe5df;border-radius:24px;padding:32px}small{color:#166534;font-weight:700;letter-spacing:.07em}h1{letter-spacing:-1px;margin:18px 0 8px;font-size:32px}p{color:#626b64;line-height:1.5}label{display:block;margin:18px 0 6px;font-size:14px;font-weight:600}input,button{width:100%;font:inherit;border:1px solid #ccd4ce;border-radius:12px;padding:13px}button{background:#173e2b;color:white;border:0;margin-top:24px;font-weight:700;cursor:pointer}a{color:#166534}.error{color:#991b1b}</style></head><body><main><small>STRAIPY / IQNETING</small><h1>Crea tu espacio.</h1><p>Tu inteligencia empresarial, desde una página en blanco.</p><?php if($error!==''):?><p role="alert" class="error"><?=iqia_e($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><label for="company">Nombre de tu espacio</label><input id="company" name="company" maxlength="190" required autocomplete="organization"><label for="email">Correo electrónico</label><input id="email" name="email" type="email" maxlength="254" required autocomplete="email"><label for="password">Contraseña</label><input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"><button>Crear mi espacio</button></form><p>¿Ya tienes cuenta? <a href="login.php">Iniciar sesión</a></p></main></body></html>
