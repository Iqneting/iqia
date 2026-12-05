<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
iqia_require_user();
if($_SESSION['role']!=='owner'){http_response_code(403);exit('Acceso exclusivo del propietario.');}
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$cid=(int)$_SESSION['company_id'];$error='';$success=false;$configured=false;
try {
    $configured=!empty(iqia_ai_config($cid)['openai_api_key']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok())throw new DomainException('Sesión vencida. Recarga la página.');
        $key=is_string($_POST['api_key']??null)?trim($_POST['api_key']):'';
        unset($_POST['api_key']);
        if(!preg_match('/^sk-[A-Za-z0-9_-]{20,512}$/D',$key))throw new DomainException('Revisa el formato de la clave.');
        if(!function_exists('curl_init'))throw new DomainException('PHP cURL no está habilitado.');
        $ch=curl_init('https://api.openai.com/v1/models/gpt-6.2-astra');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key]]);
        $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($raw===false||$http!==200)throw new DomainException('OpenAI no confirmó el acceso al modelo (HTTP '.$http.'). Revisa la clave y permisos del proyecto.');
        $model=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(($model['id']??'')!=='gpt-6.2-astra')throw new DomainException('No se pudo validar el modelo.');
        iqia_ai_save($cid,$key);
        unset($key);
        $configured=true;$success=true;
    }
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){$error='No se pudo guardar la configuración privada. Revisa los permisos del servidor.';error_log('IQIA AI settings: '.get_class($e).' / '.$e->getCode());}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IQIA · Activar inteligencia</title><style>*{box-sizing:border-box}body{margin:0;background:#fafaf9;color:#202124;font:16px system-ui;min-height:100dvh;display:grid;place-items:center;padding:20px}main{width:min(100%,460px);background:white;border:1px solid #ddd;border-radius:24px;padding:28px}h1{margin:0 0 8px;font-size:25px}p{line-height:1.5;color:#52525b}label{display:block;font-size:14px;margin:14px 0 6px}input{width:100%;font:inherit;padding:12px;border:1px solid #ccc;border-radius:10px}button{width:100%;background:#166534;color:white;font:inherit;font-weight:600;border:0;padding:14px;border-radius:12px;margin-top:16px}a{color:#166534}.error{color:#991b1b}.ok{color:#166534}</style></head><body><main><h1>Activar inteligencia</h1><p>GPT-6.2 Astra · Razonamiento avanzado · Búsqueda web</p>
<?php if($error!==''):?><p class="error" role="alert"><?=iqia_e($error)?></p><?php endif;?>
<?php if($success):?><p class="ok" role="status">Clave guardada. OpenAI confirmó acceso al modelo. Prueba ahora una conversación para verificar consumo y respuesta.</p><?php elseif($configured):?><p class="ok">Existe una clave privada guardada.</p><?php endif;?>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><label for="api_key">Clave de API de OpenAI</label><input id="api_key" name="api_key" type="password" autocomplete="new-password" maxlength="515" required><button type="submit">Validar y activar</button></form><p>Se guarda fuera de la carpeta pública, nunca en GitHub. No se muestra nuevamente.</p><p><a href="evaluation-report.php">Ver evaluación de inteligencia</a></p><p><a href="./">Volver a conversar</a></p></main></body></html>
