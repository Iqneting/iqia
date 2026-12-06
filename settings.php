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
    $db=iqia_db();$policy=iqia_budget_policy($db,$cid);$counts=iqia_budget_counts($db,$cid);$breakdown=iqia_budget_breakdown($db,$cid);$recentRequests=iqia_budget_recent_requests($db,$cid);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok())throw new DomainException('Sesión vencida. Recarga la página.');
        if(($_POST['action']??'')==='budget'){
            iqia_budget_save($db,$cid,(int)($_POST['daily_calls']??0),(int)($_POST['monthly_calls']??0),isset($_POST['auto_learning']),isset($_POST['resume_quota']));
            $policy=iqia_budget_policy($db,$cid);$counts=iqia_budget_counts($db,$cid);$breakdown=iqia_budget_breakdown($db,$cid);$recentRequests=iqia_budget_recent_requests($db,$cid);$budgetSaved=true;
        }else{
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
    }
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){$error='No se pudo guardar la configuración privada. Revisa los permisos del servidor.';error_log('IQIA AI settings: '.get_class($e).' / '.$e->getCode());}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IQIA · Activar inteligencia</title><style>*{box-sizing:border-box}body{margin:0;background:#fafaf9;color:#202124;font:16px system-ui;min-height:100dvh;display:grid;place-items:center;padding:20px}main{width:min(100%,460px);background:white;border:1px solid #ddd;border-radius:24px;padding:28px}h1{margin:0 0 8px;font-size:25px}p{line-height:1.5;color:#52525b}label{display:block;font-size:14px;margin:14px 0 6px}input{width:100%;font:inherit;padding:12px;border:1px solid #ccc;border-radius:10px}button{width:100%;background:#166534;color:white;font:inherit;font-weight:600;border:0;padding:14px;border-radius:12px;margin-top:16px}a{color:#166534}.error{color:#991b1b}.ok{color:#166534}</style></head><body><main><h1>Activar inteligencia</h1><p>GPT-6.2 Astra · Razonamiento avanzado · Búsqueda web</p>
<?php if($error!==''):?><p class="error" role="alert"><?=iqia_e($error)?></p><?php endif;?>
<?php if($success):?><p class="ok" role="status">Clave guardada. OpenAI confirmó acceso al modelo. Prueba ahora una conversación para verificar consumo y respuesta.</p><?php elseif($configured):?><p class="ok">Existe una clave privada guardada.</p><?php endif;?>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><label for="api_key">Clave de API de OpenAI</label><input id="api_key" name="api_key" type="password" autocomplete="new-password" maxlength="515" required><button type="submit">Validar y activar</button></form><p>Se guarda fuera de la carpeta pública, nunca en GitHub. No se muestra nuevamente.</p><?php if(isset($policy,$counts)):?><hr><h2>Control de consumo</h2><p>Intentos hoy (UTC): <strong><?= (int)$counts['daily_calls'] ?> / <?= (int)$policy['daily_calls']?:'sin tope' ?></strong><br>Intentos este mes (UTC): <strong><?= (int)$counts['monthly_calls'] ?> / <?= (int)$policy['monthly_calls']?:'sin tope' ?></strong></p><p>Tokens reportados del mes: <?=number_format((int)$counts['input_tokens'])?> entrada · <?=number_format((int)$counts['output_tokens'])?> salida. Búsquedas reportadas: <?=(int)$counts['web_calls']?>. Intentos con consumo incierto: <?=(int)$counts['unknown_calls']?>.</p><?php if(!empty($breakdown)):?><details><summary>Desglose por operación y modelo</summary><?php foreach($breakdown as $row):?><p><strong><?=iqia_e($row['purpose'])?> · <?=iqia_e($row['model'])?></strong><br><?=(int)$row['calls']?> intentos · <?=number_format((int)$row['input_tokens'])?> entrada · <?=number_format((int)$row['output_tokens'])?> salida</p><?php endforeach;?></details><?php endif;?><?php if(!empty($recentRequests)):?><details open><summary>Consumo por solicitud · últimos 7 días</summary><p>Mediciones de la API, no cargos en dólares. Los tokens de razonamiento forman parte de los de salida; los de caché forman parte de los de entrada. Los intentos sin uso reportado no equivalen a consumo cero.</p><?php foreach($recentRequests as $r):?><p><strong><?=iqia_e(substr($r['request_key'],0,10))?> · <?=iqia_e($r['kind'])?></strong><br><?=iqia_e($r['started'])?> UTC · <?=(int)$r['calls']?> llamadas · <?=(int)$r['web_calls']?> búsquedas<br><?=iqia_e($r['operations'])?><br><?=iqia_e($r['models'])?><br><?=number_format((int)$r['input_tokens'])?> entrada (<?=number_format((int)$r['cached_tokens'])?> caché) · <?=number_format((int)$r['output_tokens'])?> salida (<?=number_format((int)$r['reasoning_tokens'])?> razonamiento)<br><?=(int)$r['uncertain']?> inciertas · <?=(int)$r['missing_usage']?> sin métricas</p><?php endforeach;?></details><?php endif;?><p>Los límites locales son opcionales; 0 significa sin tope. Se cuentan solicitudes, no pesos ni saldo del proveedor. Sólo incluyen actividad desde esta versión. <a href="https://platform.openai.com/usage" target="_blank" rel="noopener noreferrer">Consultar facturación real</a>.</p><?php if(!empty($budgetSaved)):?><p class="ok">Control guardado.</p><?php endif;?><?php if($policy['quota_paused']):?><p class="error">Cuota del proveedor pausada. Corrige facturación antes de reanudar.</p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="budget"><label>Límite diario de solicitudes</label><input name="daily_calls" type="number" min="0" max="200" value="<?=(int)$policy['daily_calls']?>" required><label>Límite mensual de solicitudes</label><input name="monthly_calls" type="number" min="0" max="5000" value="<?=(int)$policy['monthly_calls']?>" required><label><input style="width:auto" type="checkbox" name="auto_learning" <?=$policy['auto_learning']?'checked':''?>> Aprendizaje automático agrupado</label><?php if($policy['quota_paused']):?><label><input style="width:auto" type="checkbox" name="resume_quota"> Ya revisé la facturación; reanudar solicitudes</label><?php endif;?><button>Guardar control de consumo</button></form><?php endif;?><p><a href="evaluation-report.php">Ver evaluación de inteligencia (manual, consume API)</a></p><p><a href="./">Volver a conversar</a></p></main></body></html>
