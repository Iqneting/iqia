<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/db.php';
require_once __DIR__.'/ai-config.php';
require_once __DIR__.'/task-engine.php';
require_once __DIR__.'/evaluation.php';
require_once __DIR__.'/pdf-jobs.php';
require_once __DIR__.'/background-worker.php';
/** Hostinger cron entrypoint. No public trigger and no credentials in GitHub. */
try{
    $db=iqia_db();iqia_tasks_schema($db);iqia_learning_schema($db);iqia_eval_schema($db);iqia_pdf_jobs_schema($db);
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_worker_health (id TINYINT UNSIGNED PRIMARY KEY,last_started DATETIME NOT NULL,last_finished DATETIME NULL,last_errors INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB");
    $lock='iqia_scheduler_v1';$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)exit(0);
    $errors=0;$start=microtime(true);
    try{
        $db->exec("INSERT INTO iqia_worker_health(id,last_started) VALUES (1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE last_started=UTC_TIMESTAMP()");
        // Durable research and document requests share the same bounded worker.
        $q=$db->query("SELECT id,company_id,user_id FROM iqia_pdf_jobs WHERE status IN ('queued','running') ORDER BY updated_at,id LIMIT 5");
        foreach($q->fetchAll() as $j){
            try{$cid=(int)$j['company_id'];$config=iqia_ai_config($cid);if(empty($config['openai_api_key']))continue;
                $r=iqia_background_run($db,$cid,(int)$j['user_id'],(int)$j['id'],'pdf',$config['openai_api_key'],$config['openai_model']??'gpt-6.2-astra',170);
                if(($r['status']??'')==='failed')$errors++;
                if(empty($r['busy']))break;
            }catch(Throwable $e){$errors++;error_log('Straipy scheduler PDF: '.get_class($e));}
        }
        // One bounded step of each kind, prioritizing oldest work and avoiding unbounded runs.
        $q=$db->query("SELECT id,company_id,user_id FROM iqia_tasks WHERE status IN ('queued','running') ORDER BY updated_at,id LIMIT 10");
        foreach($q->fetchAll() as $t){
            if(microtime(true)-$start>=85)break;
            try{$cid=(int)$t['company_id'];$config=iqia_ai_config($cid);if(empty($config['openai_api_key']))continue;
                $r=iqia_background_run($db,$cid,(int)$t['user_id'],(int)$t['id'],'task',$config['openai_api_key'],$config['openai_model']??'gpt-6.2-astra',65);
                if(!empty($r['error_message']))$errors++;
                if(empty($r['busy']))break;
            }catch(Throwable $e){$errors++;error_log('IQIA scheduler task: '.get_class($e));}
        }
        $q=$db->query("SELECT c.company_id,c.user_id,MIN(m.id) oldest FROM iqia_messages m JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id LEFT JOIN iqia_learning_progress p ON p.company_id=c.company_id AND p.user_id=c.user_id WHERE m.role='user' AND m.id>COALESCE(p.last_message_id,0) GROUP BY c.company_id,c.user_id ORDER BY oldest LIMIT 10");
        foreach($q->fetchAll() as $t){
            if(microtime(true)-$start>=85)break;
            try{$cid=(int)$t['company_id'];$config=iqia_ai_config($cid);if(empty($config['openai_api_key']))continue;
                $r=iqia_learning_process($db,$cid,(int)$t['user_id'],$config['openai_api_key'],$config['openai_model']??'gpt-6.2-astra',1);
                if(empty($r['busy']))break;
            }catch(Throwable $e){$errors++;error_log('IQIA scheduler learning: '.get_class($e));}
        }
        // Real evaluations are limited to the development installation with exactly one company.
        if(microtime(true)-$start<90&&(int)$db->query('SELECT COUNT(*) FROM iqia_companies')->fetchColumn()===1){
            try{$cid=(int)$db->query('SELECT id FROM iqia_companies LIMIT 1')->fetchColumn();$config=iqia_ai_config($cid);
                if(!empty($config['openai_api_key'])){
                    $report=iqia_eval_report($db,$cid);
                    if($report['diagnostic_paused']){
                        $recovery=iqia_eval_recover($db,$cid,$config);
                        if(($recovery['status']??'')==='blocked')$errors++;
                    }else{
                        if($report['passed']===$report['total']){
                            $advanced=iqia_eval_report($db,$cid,IQIA_ADVANCED_SUITE);
                            if(!$advanced['diagnostic_paused']&&$advanced['done']<$advanced['total'])$advanced=iqia_eval_step($db,$cid,$config,null,IQIA_ADVANCED_SUITE);
                            if(!empty($advanced['diagnostic_paused']))$errors++;
                        }else{
                            $report=iqia_eval_step($db,$cid,$config);
                            if(!empty($report['diagnostic_paused']))$errors++;
                        }
                    }
                }
            }catch(Throwable $e){$errors++;error_log('IQIA scheduler evaluation: '.get_class($e));}
        }
    }finally{
        $q=$db->prepare('UPDATE iqia_worker_health SET last_finished=UTC_TIMESTAMP(),last_errors=? WHERE id=1');$q->execute([$errors]);
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
    }
    exit($errors?1:0);
}catch(Throwable $e){error_log('IQIA scheduler: '.get_class($e));exit(1);}
