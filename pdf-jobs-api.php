<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/pdf-jobs.php';
require_once __DIR__.'/background-worker.php';
iqia_session();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
function pdf_json(array $a,int $s=200):void{http_response_code($s);echo json_encode($a,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!isset($_SESSION['company_id'],$_SESSION['user_id'],$_SESSION['csrf']))pdf_json(['error'=>'Inicia sesión.'],401);
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];$csrf=$_SESSION['csrf'];session_write_close();
try{
    $db=iqia_db();$q=$db->prepare('SELECT id FROM iqia_users WHERE company_id=? AND id=?');$q->execute([$cid,$uid]);if(!$q->fetchColumn())pdf_json(['error'=>'Acceso no autorizado.'],403);
    $id=(int)($_GET['id']??0);$job=$id>0?iqia_pdf_job_get($db,$cid,$uid,$id):null;if(!$job)pdf_json(['error'=>'Documento no disponible.'],404);
    if($_SERVER['REQUEST_METHOD']==='GET')pdf_json(['job'=>$job,'background'=>iqia_background_job_health($db,$cid,$uid,$id,'pdf')]);
    if($_SERVER['REQUEST_METHOD']!=='POST')pdf_json(['error'=>'Método no permitido.'],405);
    if(!hash_equals($csrf,(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))pdf_json(['error'=>'Sesión vencida.'],403);
    $v=json_decode((string)file_get_contents('php://input',false,null,0,2048),true);$action=$v['action']??'';
    if(!in_array($action,['retry','step','kick','cancel'],true))pdf_json(['error'=>'Acción inválida.'],400);
    if($action==='cancel'){iqia_pdf_job_cancel($db,$cid,$uid,$id);pdf_json(['job'=>iqia_pdf_job_get($db,$cid,$uid,$id)]);}
    if($action==='retry'){
        try{iqia_budget_check($db,$cid);}catch(Throwable $e){if(iqia_budget_error($e))pdf_json(['error'=>iqia_response_diagnostic($e)],409);throw $e;}
        if(!iqia_pdf_job_retry($db,$cid,$uid,$id))pdf_json(['error'=>'No hay más reintentos disponibles para esta etapa.'],409);
        $job=iqia_pdf_job_get($db,$cid,$uid,$id);
    }
    if(!in_array($job['status'],['queued','running'],true))pdf_json(['job'=>$job]);
    $config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';if(!is_string($key)||$key===''){iqia_background_configuration_failure($db,$cid,$uid,$id,'pdf');pdf_json(['job'=>iqia_pdf_job_get($db,$cid,$uid,$id),'background'=>iqia_background_job_health($db,$cid,$uid,$id,'pdf')]);}
    $finish=iqia_background_finish();
    if($action!=='step'&&$finish){
        if(iqia_background_job_health($db,$cid,$uid,$id,'pdf')['job_worker_active'])pdf_json(['job'=>$job,'background'=>iqia_background_job_health($db,$cid,$uid,$id,'pdf')]);
        $bg=iqia_background_health($db);$bg['detached_started']=true;
        ignore_user_abort(true);echo json_encode(['job'=>$job,'background'=>$bg],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);$finish();
        iqia_background_after_response($db,$cid,$uid,$id,'pdf',$key);exit;
    }
    if($action!=='step'){
        ignore_user_abort(true);@set_time_limit(330);
        iqia_background_run($db,$cid,$uid,$id,'pdf',$key);
        pdf_json(['job'=>iqia_pdf_job_get($db,$cid,$uid,$id),'background'=>iqia_background_job_health($db,$cid,$uid,$id,'pdf')]);
    }
    ignore_user_abort(true);@set_time_limit(145);
    // The durable state is also visible to independent GET polling and the CLI worker.
    pdf_json(['job'=>iqia_pdf_job_step($db,$cid,$uid,$id,$key)]);
}catch(Throwable $e){error_log('Straipy PDF API: '.get_class($e).' / '.$e->getCode());pdf_json(['error'=>'No se pudo consultar el documento. Tu avance guardado no se ha borrado.'],503);}
