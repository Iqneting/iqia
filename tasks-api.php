<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/task-engine.php';
require_once __DIR__.'/background-worker.php';
iqia_session();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
function task_json(array $data,int $code=200): void {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!isset($_SESSION['user_id'],$_SESSION['company_id'],$_SESSION['csrf']))task_json(['error'=>'Inicia sesión.'],401);
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];$csrf=$_SESSION['csrf'];session_write_close();
try{
    $db=iqia_db();$q=$db->prepare('SELECT id FROM iqia_users WHERE company_id=? AND id=?');$q->execute([$cid,$uid]);if(!$q->fetchColumn())task_json(['error'=>'Acceso no autorizado.'],403);
    iqia_tasks_schema($db);
    if($_SERVER['REQUEST_METHOD']==='GET'){
        $id=(int)($_GET['id']??0);
        if($id>0){$t=iqia_task_get($db,$cid,$uid,$id);if(!$t)task_json(['error'=>'Tarea no disponible.'],404);task_json(['task'=>$t,'background'=>iqia_background_job_health($db,$cid,$uid,$id,'task')]);}
        task_json(['tasks'=>iqia_task_list($db,$cid,$uid),'background'=>iqia_background_health($db)]);
    }
    if($_SERVER['REQUEST_METHOD']!=='POST')task_json(['error'=>'Método no permitido.'],405);
    if(!hash_equals($csrf,(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))task_json(['error'=>'Sesión vencida.'],403);
    $v=json_decode((string)file_get_contents('php://input',false,null,0,65536),true);
    if(!is_array($v))task_json(['error'=>'Solicitud inválida.'],400);
    $action=$v['action']??'';$id=(int)($v['id']??0);
    if($action==='cancel')task_json(['ok'=>iqia_task_cancel($db,$cid,$uid,$id)]);
    if($action==='retry'){try{iqia_budget_check($db,$cid);}catch(Throwable $e){if(iqia_budget_error($e))task_json(['error'=>iqia_response_diagnostic($e)],409);throw $e;}if(!iqia_task_retry($db,$cid,$uid,$id))task_json(['error'=>'No se pudo reintentar la tarea.'],409);$action='kick';}
    $config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';$model=$config['openai_model']??'gpt-6.2-astra';
    if(!is_string($key)||$key===''){
        if(in_array($action,['kick','step'],true)&&$id>0){if(!iqia_task_get($db,$cid,$uid,$id))task_json(['error'=>'Tarea no disponible.'],404);iqia_background_configuration_failure($db,$cid,$uid,$id,'task');task_json(['task'=>iqia_task_get($db,$cid,$uid,$id),'background'=>iqia_background_job_health($db,$cid,$uid,$id,'task')]);}
        task_json(['error'=>'Configura primero la inteligencia.'],422);
    }
    if($action==='create'){
        $id=iqia_task_create($db,$cid,$uid,is_string($v['objective']??null)?$v['objective']:'',is_string($v['request_key']??null)?$v['request_key']:'');
        // If hosting supports an early HTTP finish, work continues after the response.
        $finish=iqia_background_finish();
        if(!$finish)task_json(['id'=>$id,'detached'=>false,'background'=>iqia_background_health($db)]);
        ignore_user_abort(true);echo json_encode(['id'=>$id,'detached'=>true]);$finish();
        iqia_background_after_response($db,$cid,$uid,$id,'task',$key,$model);exit;
    }
    if($action==='kick'||$action==='step'){
        $t=iqia_task_get($db,$cid,$uid,$id);if(!$t)task_json(['error'=>'Tarea no disponible.'],404);
        if(!in_array($t['status'],['queued','running'],true))task_json(['task'=>$t]);
        $finish=iqia_background_finish();
        if($action==='kick'&&$finish){
            if(iqia_background_job_health($db,$cid,$uid,$id,'task')['job_worker_active'])task_json(['task'=>$t,'background'=>iqia_background_job_health($db,$cid,$uid,$id,'task')]);
            ignore_user_abort(true);echo json_encode(['task'=>$t,'detached'=>true]);$finish();
            iqia_background_after_response($db,$cid,$uid,$id,'task',$key,$model);exit;
        }
        if($action==='kick'){
            ignore_user_abort(true);@set_time_limit(330);
            iqia_background_run($db,$cid,$uid,$id,'task',$key,$model);
            task_json(['task'=>iqia_task_get($db,$cid,$uid,$id),'background'=>iqia_background_job_health($db,$cid,$uid,$id,'task')]);
        }
        ignore_user_abort(true);@set_time_limit(120);
        task_json(['task'=>iqia_task_step($db,$cid,$uid,$id,$key,$model)]);
    }
    task_json(['error'=>'Acción inválida.'],400);
}catch(DomainException $e){task_json(['error'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('IQIA tasks: '.get_class($e).' / '.$e->getCode());task_json(['error'=>'No fue posible completar la operación.'],503);}
