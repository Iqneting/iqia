<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/db.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/task-engine.php';
try{
    $db=iqia_db();iqia_tasks_schema($db);$start=microtime(true);$failed=0;
    $q=$db->query("SELECT id,company_id,user_id FROM iqia_tasks WHERE status IN ('queued','running') ORDER BY updated_at ASC,id ASC LIMIT 20");
    foreach($q->fetchAll() as $t){
        if(microtime(true)-$start>90)break;
        try{
            $cid=(int)$t['company_id'];$uid=(int)$t['user_id'];$config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';
            if(!is_string($key)||$key==='')continue;
            iqia_task_step($db,$cid,$uid,(int)$t['id'],$key,$config['openai_model']??'gpt-6.2-astra');
        }catch(Throwable $e){$failed++;error_log('IQIA task worker: '.get_class($e).' / '.$e->getCode());}
    }
    exit($failed?1:0);
}catch(Throwable $e){error_log('IQIA task worker: '.get_class($e).' / '.$e->getCode());exit(1);}
