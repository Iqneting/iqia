<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/db.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/learning.php';
// Optional independent worker. Run from the hosting account's private cron.
try{
    $db=iqia_db();iqia_learning_schema($db);
    $q=$db->query("SELECT c.company_id,c.user_id,MIN(m.id) AS oldest FROM iqia_messages m JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id LEFT JOIN iqia_learning_progress p ON p.company_id=c.company_id AND p.user_id=c.user_id WHERE m.role='user' AND m.id>COALESCE(p.last_message_id,0) GROUP BY c.company_id,c.user_id ORDER BY oldest LIMIT 20");
    $failed=0;$started=microtime(true);
    foreach($q->fetchAll() as $row){
        if(microtime(true)-$started>90)break;
        try{
            $cid=(int)$row['company_id'];$uid=(int)$row['user_id'];$config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';
            if(!is_string($key)||$key===''||!iqia_budget_learning($cid))continue;
            iqia_learning_process($db,$cid,$uid,$key,$config['openai_model']??'gpt-6.2-astra',1);
        }catch(Throwable $e){$failed++;error_log('IQIA cron learning failure: '.get_class($e).' / '.$e->getCode());}
    }
    exit($failed?1:0);
}catch(Throwable $e){error_log('IQIA cron: '.get_class($e).' / '.$e->getCode());exit(1);}
