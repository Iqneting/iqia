<?php
declare(strict_types=1);
require_once __DIR__.'/pdf-jobs.php';
require_once __DIR__.'/task-engine.php';
function iqia_background_finish(): ?string {
    foreach(['fastcgi_finish_request','litespeed_finish_request'] as $fn)if(function_exists($fn))return $fn;
    return null;
}
function iqia_background_health(PDO $db): array {
    $age=null;
    try{
        $v=$db->query("SELECT TIMESTAMPDIFF(SECOND,GREATEST(last_started,COALESCE(last_finished,last_started)),UTC_TIMESTAMP()) FROM iqia_worker_health WHERE id=1")->fetchColumn();
        if($v!==false&&$v!==null)$age=max(0,(int)$v);
    }catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1146)error_log('Straipy worker heartbeat unavailable');}
    return ['cron_recent'=>$age!==null&&$age<=420,'cron_age_seconds'=>$age,'detach_supported'=>iqia_background_finish()!==null];
}
/** Successive durable checkpoints, using existing per-job locks and bounded calls. */
function iqia_background_drain(callable $step,int $maxSteps=12,int $seconds=170): array {
    $start=microtime(true);$last=[];
    for($i=0;$i<max(1,min(12,$maxSteps));$i++){
        if($i>0&&microtime(true)-$start>=max(1,min(240,$seconds)))break;
        $last=$step();
        if(!empty($last['busy'])||($last['status']??'')!=='queued'||!empty($last['retry_wait'])||!empty($last['error'])||!empty($last['error_message']))break;
    }
    return $last;
}
function iqia_background_run(PDO $db,int $cid,int $uid,int $id,string $kind,string $key,string $model='gpt-6.2-astra',int $seconds=170): array {
    if(!in_array($kind,['pdf','task'],true))throw new LogicException('background_kind');
    $step=$kind==='pdf'
      ?static fn()=>iqia_pdf_job_step($db,$cid,$uid,$id,$key)
      :static fn()=>iqia_task_step($db,$cid,$uid,$id,$key,$model);
    return iqia_background_drain($step,12,$seconds);
}
/** Only after authorization, HTTP response finalization and release of session/chat locks. */
function iqia_background_after_response(PDO $db,int $cid,int $uid,int $id,string $kind,string $key,string $model='gpt-6.2-astra'): void {
    ignore_user_abort(true);@set_time_limit(330);
    try{iqia_background_run($db,$cid,$uid,$id,$kind,$key,$model);}
    catch(Throwable $e){error_log('Straipy detached worker: '.get_class($e).' / '.$e->getCode());}
}
