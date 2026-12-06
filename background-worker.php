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
function iqia_background_drain(callable $step,int $maxSteps=12,int $seconds=240,?callable $pause=null): array {
    $start=hrtime(true);$last=[];$budget=max(1,min(240,$seconds));$limit=max(1,min(12,$maxSteps));
    $pause=$pause??static fn(int $n)=>sleep($n);
    for($i=0;$i<$limit;$i++){
        if($i>0&&(hrtime(true)-$start)/1e9>=$budget)break;
        $last=$step();
        if(!empty($last['busy'])||($last['status']??'')!=='queued')break;
        $wait=(int)($last['retry_wait']??0);
        // A transient retry is owned by the same worker, not by the browser or the next cron.
        if($wait>0){
            $wait=min(9,$wait+1);
            if($i+1>=$limit||$budget-((hrtime(true)-$start)/1e9)<=$wait)break;
            $pause($wait);
            continue;
        }
        if(!empty($last['error'])||!empty($last['error_message']))break;
    }
    return $last;
}
function iqia_background_lock(int $cid,int $uid,int $id,string $kind): string {
    return 'iqia_bg_'.substr(hash('sha256',$kind.':'.$cid.':'.$uid.':'.$id),0,40);
}
function iqia_background_job_health(PDO $db,int $cid,int $uid,int $id,string $kind): array {
    $h=iqia_background_health($db);
    $q=$db->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([iqia_background_lock($cid,$uid,$id,$kind)]);
    $h['job_worker_active']=(int)$q->fetchColumn()===0;
    // A legacy individual step can also be alive without owning the drain lock.
    $stageLock=($kind==='pdf'?'iqia_pdf_':'iqia_task_').substr(hash('sha256',$cid.':'.$uid.':'.$id),0,40);
    $q->execute([$stageLock]);$h['stage_worker_active']=(int)$q->fetchColumn()===0;
    $h['job_worker_active']=$h['job_worker_active']||$h['stage_worker_active'];
    $free=0;for($i=1;$i<=3;$i++){$q->execute(['iqia_bg_slot_v1_'.$i]);if((int)$q->fetchColumn()===1)$free++;}
    $h['capacity_available']=$free>0;
    return $h;
}
/** Limit simultaneous long workers on shared hosting; DB connection loss releases slots. */
function iqia_background_slot(PDO $db): ?string {
    $q=$db->prepare('SELECT GET_LOCK(?,0)');
    for($i=1;$i<=3;$i++){
        $slot='iqia_bg_slot_v1_'.$i;$q->execute([$slot]);
        if((int)$q->fetchColumn()===1)return $slot;
    }
    return null;
}
function iqia_background_configuration_failure(PDO $db,int $cid,int $uid,int $id,string $kind): void {
    if(!in_array($kind,['pdf','task'],true))throw new LogicException('background_kind');
    $lock=iqia_background_lock($cid,$uid,$id,$kind);$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)return;
    try{
        $stageLock=($kind==='pdf'?'iqia_pdf_':'iqia_task_').substr(hash('sha256',$cid.':'.$uid.':'.$id),0,40);
        $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$stageLock]);
        if((int)$q->fetchColumn()!==1)return;
        try{
            $table=$kind==='pdf'?'iqia_pdf_jobs':'iqia_tasks';
            $q=$db->prepare("UPDATE $table SET status='failed',error_message='Configura la inteligencia y vuelve a intentar. El avance permanece guardado.' WHERE company_id=? AND user_id=? AND id=? AND status IN ('queued','running')");
            $q->execute([$cid,$uid,$id]);
        }finally{iqia_background_release($db,$stageLock);}
    }finally{iqia_background_release($db,$lock);}
}
function iqia_background_release(PDO $db,string $lock): void {
    $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
}
function iqia_background_run(PDO $db,int $cid,int $uid,int $id,string $kind,string $key,string $model='gpt-6.2-astra',int $seconds=240): array {
    if(!in_array($kind,['pdf','task'],true))throw new LogicException('background_kind');
    $step=$kind==='pdf'
      ?static fn()=>iqia_pdf_job_step($db,$cid,$uid,$id,$key)
      :static fn()=>iqia_task_step($db,$cid,$uid,$id,$key,$model);
    $lock=iqia_background_lock($cid,$uid,$id,$kind);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)return ['status'=>'running','busy'=>true];
    $slot=null;
    try{
        $slot=iqia_background_slot($db);
        if($slot===null)return ['status'=>'queued','busy'=>true,'capacity_wait'=>true];
        return iqia_background_drain($step,12,$seconds);
    }finally{
        try{if($slot!==null)iqia_background_release($db,$slot);}
        finally{iqia_background_release($db,$lock);}
    }
}
/** Only after authorization, HTTP response finalization and release of session/chat locks. */
function iqia_background_after_response(PDO $db,int $cid,int $uid,int $id,string $kind,string $key,string $model='gpt-6.2-astra'): void {
    ignore_user_abort(true);@set_time_limit(330);
    try{iqia_background_run($db,$cid,$uid,$id,$kind,$key,$model);}
    catch(Throwable $e){error_log('Straipy detached worker: '.get_class($e).' / '.$e->getCode());}
}
