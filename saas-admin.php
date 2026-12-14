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
iqia_budget_schema($db);iqia_saas_access_schema($db);
$error='';
try{
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok())throw new DomainException('Sesión vencida.');
        $cid=filter_var($_POST['company_id']??null,FILTER_VALIDATE_INT);
        if(($_POST['action']??'')==='access'){
            if(!$cid||$cid===$master)throw new DomainException('Empresa inválida.');
            $expires=is_string($_POST['expires_on']??null)?trim($_POST['expires_on']):'';
            iqia_saas_access_save($db,$cid,($_POST['enabled']??'')==='1',$expires===''?null:$expires);
            header('Location: saas-admin.php',true,303);exit;
        }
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
$rows=$db->query("SELECT c.id,c.name,c.created_at,(SELECT MIN(u.email) FROM iqia_users u WHERE u.company_id=c.id AND u.role='owner') email,COALESCE(p.daily_calls,0) daily,COALESCE(p.monthly_calls,0) monthly,COALESCE(p.quota_paused,0) paused,COALESCE(a.enabled,1) enabled,a.expires_on FROM iqia_companies c LEFT JOIN iqia_budget_policy p ON p.company_id=c.id LEFT JOIN iqia_saas_access a ON a.company_id=c.id ORDER BY c.id DESC")->fetchAll();
$today=iqia_saas_today();$soon=(new DateTimeImmutable($today))->modify('+3 days')->format('Y-m-d');
$totals=['active'=>0,'disabled'=>0,'expired'=>0,'soon'=>0];$search=is_string($_GET['q']??null)?trim($_GET['q']):'';
foreach($rows as &$r){
    $r['state']=!(int)$r['enabled']?'disabled':($r['expires_on']!==null&&$r['expires_on']<$today?'expired':'active');
    $totals[$r['state']]++;
    if($r['state']==='active'&&$r['expires_on']!==null&&$r['expires_on']<=$soon)$totals['soon']++;
}unset($r);
$visible=array_filter($rows,static fn($r)=>$search===''||stripos($r['name'].' '.$r['email'],$search)!==false);
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Straipy · Administración SaaS</title><style>*{box-sizing:border-box}body{margin:0;background:#f5f6f3;color:#202822;font:15px system-ui}header,main{max-width:1100px;margin:auto;padding:24px}header{display:flex;justify-content:space-between;align-items:center}a{color:#166534}h1{font-size:36px;letter-spacing:-1px;margin:0}p,small{color:#626b64}.summary,article{background:white;border:1px solid #dfe5df;border-radius:18px;padding:20px;margin:16px 0}.summary strong{font-size:32px;display:block}article h2{margin:0;font-size:20px}article form{display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin-top:15px}label{display:block;font-size:12px}input[type=number]{display:block;width:100px;border:1px solid #ccd4ce;border-radius:8px;padding:9px;font:inherit}button{border:0;border-radius:8px;padding:10px 14px;background:#173e2b;color:white;cursor:pointer}.error{color:#991b1b}.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:12px}.metric{background:#fff;border:1px solid #dfe5df;border-radius:16px;padding:18px}.metric strong{display:block;font-size:32px;letter-spacing:-1px}.metric.active strong{color:#166534}.metric.disabled strong,.metric.expired strong{color:#991b1b}.metric.soon strong{color:#a16207}.state{display:inline-block;border-radius:99px;padding:5px 10px;font-size:12px;font-weight:700}.state.active{background:#e2f4e7;color:#166534}.state.disabled,.state.expired{background:#fee2e2;color:#991b1b}.search{display:flex;gap:8px;flex-wrap:wrap;margin:24px 0}.search input,select,input[type=date]{border:1px solid #ccd4ce;padding:10px;border-radius:9px;font:inherit;background:white}.search input{flex:1;min-width:140px}article h2{display:flex;align-items:center;gap:10px;flex-wrap:wrap}article .access{border-top:1px solid #e7ebe7;padding-top:14px}article form label{font-weight:600}article form input[type=date],article form select{display:block;margin-top:4px}.access button{background:#173e2b}.usage{display:flex;gap:12px;flex-wrap:wrap}.usage div{background:#f5f7f5;border-radius:10px;padding:10px 14px;flex:1;min-width:105px}.usage strong{display:block;font-size:21px}@media(max-width:480px){header,main{padding:16px}h1{font-size:29px}article{padding:16px}}</style></head><body><header><strong>STRAIPY / IQNETING</strong><a href="./">Mi espacio de trabajo</a></header><main><h1>Administración SaaS</h1><p>Empresas registradas y consumo de inteligencia.</p><section class="metrics"><div class="metric"><small>Empresas registradas</small><strong><?=count($rows)?></strong></div><div class="metric active"><small>Activas</small><strong><?=$totals['active']?></strong></div><div class="metric disabled"><small>Suspendidas</small><strong><?=$totals['disabled']?></strong></div><div class="metric expired"><small>Vencidas</small><strong><?=$totals['expired']?></strong></div><div class="metric soon"><small>Vencen en 3 días</small><strong><?=$totals['soon']?></strong></div></section><form class="search" method="get"><input type="search" name="q" value="<?=iqia_e($search)?>" placeholder="Buscar empresa o correo"><button>Buscar</button><a href="saas-admin.php">Ver todas</a></form><?php if($error!==''):?><p role="alert" class="error"><?=iqia_e($error)?></p><?php endif;?><?php foreach($visible as $r):$counts=iqia_budget_counts($db,(int)$r['id']);?><article><h2><?=iqia_e($r['name'])?> <span class="state <?=iqia_e($r['state'])?>"><?=(['active'=>'Activa','disabled'=>'Suspendida','expired'=>'Vencida'])[$r['state']]?></span></h2><p><?=iqia_e((string)$r['email'])?> · <?=iqia_e($r['created_at'])?> · <?=((int)$r['id']===$master)?'Cuenta maestra':((int)$r['paused']?'IA pausada':'IA activa')?></p><p>Vencimiento: <?=iqia_e($r['expires_on']??'Sin vencimiento')?> · Hora de Ciudad de México</p><div class="usage"><div><small>Solicitudes / mes</small><strong><?=number_format((int)$counts['monthly_calls'])?></strong></div><div><small>Tokens entrada</small><strong><?=number_format((int)$counts['input_tokens'])?></strong></div><div><small>Tokens salida</small><strong><?=number_format((int)$counts['output_tokens'])?></strong></div></div><?php if((int)$r['id']!==$master):?><form class="access" method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="company_id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="access"><label>Acceso<select name="enabled"><option value="1" <?=((int)$r['enabled']===1?'selected':'')?>>Activa</option><option value="0" <?=((int)$r['enabled']===0?'selected':'')?>>Suspendida</option></select></label><label>Fecha de vencimiento<input type="date" name="expires_on" value="<?=iqia_e($r['expires_on']??'')?>"></label><button>Guardar acceso</button><small>Fecha vacía = sin vencimiento</small></form><form method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>"><input type="hidden" name="company_id" value="<?=(int)$r['id']?>"><label>Tope diario<input type="number" name="daily" min="1" max="200" value="<?=max(1,(int)$r['daily'])?>" required></label><label>Tope mensual<input type="number" name="monthly" min="1" max="5000" value="<?=max(1,(int)$r['monthly'])?>" required></label><button name="save" value="1">Guardar</button><button name="pause" value="1">Pausar IA</button><button name="resume" value="1">Reactivar IA</button></form><?php endif;?></article><?php endforeach;?></main></body></html>
