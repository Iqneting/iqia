<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/evaluation.php';
iqia_session();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
function eval_json(array $data,int $code=200): void {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!isset($_SESSION['user_id'],$_SESSION['company_id'],$_SESSION['csrf']))eval_json(['error'=>'Inicia sesión.'],401);
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];$csrf=$_SESSION['csrf'];session_write_close();
try{
    $db=iqia_db();$q=$db->prepare('SELECT role FROM iqia_users WHERE company_id=? AND id=?');$q->execute([$cid,$uid]);
    if($q->fetchColumn()!=='owner')eval_json(['error'=>'Acceso exclusivo del propietario.'],403);
    iqia_eval_schema($db);
    $suite=($_GET['suite']??'')==='advanced'?IQIA_ADVANCED_SUITE:IQIA_EVAL_SUITE;
    if($_SERVER['REQUEST_METHOD']==='GET'){
        $report=iqia_eval_report($db,$cid,$suite);
        if($suite===IQIA_ADVANCED_SUITE){$base=iqia_eval_report($db,$cid);$report['eligible']=$base['passed']===$base['total'];}
        if((int)$db->query('SELECT COUNT(*) FROM iqia_companies')->fetchColumn()===1){
            try{$health=$db->query("SELECT last_started,last_finished,last_errors FROM iqia_worker_health WHERE id=1")->fetch();$report['worker']=$health?:null;}catch(Throwable $e){$report['worker']=null;}
        }
        eval_json($report);
    }
    if($_SERVER['REQUEST_METHOD']!=='POST')eval_json(['error'=>'Método no permitido.'],405);
    if(!hash_equals($csrf,(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))eval_json(['error'=>'Sesión vencida.'],403);
    $v=json_decode((string)file_get_contents('php://input',false,null,0,4096),true);
    $manual=($v['manual']??false)===true;
    // Only the single-company development installation can auto-test by default.
    // Multi-tenant installations require an explicit owner action, avoiding unintended client charges.
    if(!$manual&&(int)$db->query('SELECT COUNT(*) FROM iqia_companies')->fetchColumn()!==1)eval_json(['disabled'=>true]);
    $config=iqia_ai_config($cid);
    if(empty($config['openai_api_key']))eval_json(['disabled'=>true]);
    ignore_user_abort(true);@set_time_limit(150);
    eval_json(iqia_eval_step($db,$cid,$config,null,$suite));
}catch(DomainException $e){eval_json(['error'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('IQIA eval endpoint: '.get_class($e).' / '.$e->getCode());eval_json(['error'=>'Evaluación temporalmente no disponible.'],503);}
