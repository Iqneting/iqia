<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/learning.php';
iqia_session();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
if(!isset($_SESSION['user_id'],$_SESSION['company_id'],$_SESSION['csrf'])){http_response_code(401);exit;}
if(!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(403);exit;}
$uid=(int)$_SESSION['user_id'];$cid=(int)$_SESSION['company_id'];session_write_close();
$db=null;
try{
    $db=iqia_db();
    $q=$db->prepare('SELECT id FROM iqia_users WHERE id=? AND company_id=?');$q->execute([$uid,$cid]);
    if(!$q->fetchColumn()){http_response_code(403);exit;}
    $config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';
    if(!is_string($key)||trim($key)===''){http_response_code(422);exit;}
    if(!iqia_budget_learning($cid)){echo '{"ok":true,"disabled":true}';exit;}
    @set_time_limit(85);ignore_user_abort(true);
    echo json_encode(iqia_learning_process($db,$cid,$uid,$key,$config['openai_model']??'gpt-6.2-astra',2));
}catch(Throwable $e){http_response_code(503);echo '{"ok":false}';error_log('IQIA learn worker: '.get_class($e).' / '.$e->getCode());}
finally{
    if($db instanceof PDO){
        if($db->inTransaction())$db->rollBack();
    }
}
