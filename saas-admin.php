<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/saas.php';
require_once __DIR__.'/budget.php';
iqia_require_user();
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$db=iqia_db();$master=iqia_saas_master_id($db);
if(!iqia_saas_is_master($db,(int)$_SESSION['company_id'],(string)$_SESSION['role'])){http_response_code(403);exit('Acceso exclusivo de IQneting.');}
iqia_budget_schema($db);
$error='';
try{
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok())throw new DomainException('Sesión vencida.');
        $cid=filter_var($_POST['company_id']??null,FILTER_VALIDATE_INT);
        $daily=filter_var($_POST['daily']??null,FILTER_VALIDATE_INT);
        $monthly=filter_var($_POST['monthly']??null,FILTER_VALIDATE_INT);
        if(!$cid||$cid===$master||$daily===false||$monthly===false||$daily<1||$monthly<$daily)throw new DomainException('Revisa la empresa y los límites.');
        $q=$db->prepare('SELECT id FROM iqia_companies WHERE id=?');$q->execute([$cid]);if(!$q->fetchColumn())throw new DomainException('Empresa no encontrada.');
        iqia_budget_save($db,$cid,$daily,$monthly,false,isset($_POST['resume']));
        $lock=iqia_budget_lock($db,$cid);
        try{$q=$db->prepare('UPDATE iqia_budget_policy SET quota_paused=1 WHERE company_id=?');if(isset($_POST['pause']))$q->execute([$cid]);}
        finally{iqia_budget_unlock($db,$lock);}
        header('Location: saas-admin.php',true,303);exit;
    }
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){$error='No se pudo guardar.';error_log('Straipy admin: '.get_class($e));}
$rows=$db->query("SELECT c.id,c.name,c.created_at,(SELECT MIN(u.email) FROM iqia_users u WHERE u.company_id=c.id AND u.role='owner') email,COALESCE(p.daily_calls,0) daily,COALESCE(p.monthly_calls,0) monthly,COALESCE(p.quota_paused,0) paused FROM iqia_companies c LEFT JOIN iqia_budget_policy p ON p.company_id=c.id ORDER BY c.id DESC")->fetchAll();
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Straipy · Administración SaaS</title><style>*{box-sizing:border-box}body{margin:0;background:#f5f6f3;color:#202822;font:15px system-ui}header,main{max-width:1100px;margin:auto;padding:24px}header{display:flex;justify-content:space-between;align-items:center}a{color:#166534}h1{font-size:36px;letter-spacing:-1px;margin:0}p,small{color:#626b64}.summary,article{background:white;border:1px solid #dfe5df;border-radius:18px;padding:20px;margin:16px 0}.summary strong{font-size:32px;display:block}article h2{margin:0;font-size:20px}article form{display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin-top:15px}label{display:block;font-size:12px}input[type=number]{display:block;width:100px;border:1px solid #ccd4ce;border-radius:8px;padding:9px;font:inherit}button{border:0;border-radius:8px;padding:10px 14px;background:#173e2b;color:white;cursor:pointer}.error{color:#991b1b}</style></head><body><header><strong>STRAIPY / IQNETING</strong><a href="./">Mi espacio de trabajo</a></header><main><h1>Administración SaaS</h1><p>Empresas registradas y consumo de inteligencia.</p><div class="summary"><small>Espacios registrados</small><strong><?=count($rows)?></strong></div><?php if($error!==''):?><p role="alert" class="error"><?=iqia_e($error)?></p><?php endif;?><?php foreach($rows as $r):$counts=iqia_budget_counts($db,(int)$r['id']);?><article><h2><?=iqia_e($r['name'])?></h2><p><?=iqia_e((string)$r['email'])?> · <?=iqia_e($r['created_at'])?> · <?=((int)$r['id']===$master)?'Cuenta maestra':((int)$r['paused']?'IA pausada':'IA activa')?></p><p><?=number_format((int)$counts['monthly_calls'])?> solicitudes este mes · <?=number_format((int)$counts['input_tokens'])?> tokens de entrada · <?=number_format((int)$counts['output_tokens'])?> de salida</p><?php if((int)$r['id']!==$master):?><form method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="company_id" value="<?=(int)$r['id']?>"><label>Tope diario<input type="number" name="daily" min="1" max="200" value="<?=max(1,(int)$r['daily'])?>" required></label><label>Tope mensual<input type="number" name="monthly" min="1" max="5000" value="<?=max(1,(int)$r['monthly'])?>" required></label><button name="save" value="1">Guardar</button><button name="pause" value="1">Pausar IA</button><button name="resume" value="1">Reactivar IA</button></form><?php endif;?></article><?php endforeach;?></main></body></html>
