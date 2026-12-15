<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
require_once __DIR__.'/saas.php';
require_once __DIR__.'/efficiency.php';
/** A single ledger covers every billable HTTP attempt. No credentials or prompt contents stored. */
function iqia_budget_scope(int $cid,string $key): void {
    $GLOBALS['iqia_budget_scopes'][hash('sha256',$key)]=$cid;
}
function iqia_budget_purpose(string $purpose): void {
    $GLOBALS['iqia_budget_purpose']=$purpose;
}
function iqia_budget_trace_set(string $request,int $uid,string $kind):void {
    if(!preg_match('/^[a-f0-9]{32}$/D',$request)||!in_array($kind,['chat','document_job','task','learning','evaluation'],true))throw new LogicException('trace_invalid');
    $GLOBALS['iqia_budget_trace']=['request'=>$request,'user_id'=>$uid,'kind'=>$kind];
}
function iqia_budget_schema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_budget_policy(company_id BIGINT UNSIGNED PRIMARY KEY,daily_calls INT UNSIGNED NOT NULL DEFAULT 0,monthly_calls INT UNSIGNED NOT NULL DEFAULT 0,auto_learning TINYINT NOT NULL DEFAULT 1,quota_paused TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_budget_ledger(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,purpose VARCHAR(40) NOT NULL,model VARCHAR(100) NOT NULL,created_at DATETIME NOT NULL,finished_at DATETIME NULL,outcome VARCHAR(30) NOT NULL DEFAULT 'pending',input_tokens BIGINT UNSIGNED NULL,output_tokens BIGINT UNSIGNED NULL,web_calls INT UNSIGNED NULL,KEY ix_company_date(company_id,created_at)) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_budget_trace(ledger_id BIGINT UNSIGNED PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NULL,request_key CHAR(32) CHARACTER SET ascii NULL,kind VARCHAR(24) NOT NULL DEFAULT 'unattributed',cached_tokens BIGINT UNSIGNED NULL,reasoning_tokens BIGINT UNSIGNED NULL,provider_response VARCHAR(190) NULL,usage_json MEDIUMTEXT NULL,KEY ix_trace_request(company_id,request_key)) ENGINE=InnoDB");
}
function iqia_budget_policy(PDO $db,int $cid): array {
    iqia_budget_schema($db);
    $q=$db->prepare('SELECT * FROM iqia_budget_policy WHERE company_id=?');$q->execute([$cid]);return $q->fetch()?:['daily_calls'=>0,'monthly_calls'=>0,'auto_learning'=>1,'quota_paused'=>0];
}
function iqia_budget_counts(PDO $db,int $cid): array {
    $q=$db->prepare("SELECT COUNT(*) monthly_calls,COALESCE(SUM(created_at>=UTC_DATE()),0) daily_calls,COALESCE(SUM(input_tokens),0) input_tokens,COALESCE(SUM(output_tokens),0) output_tokens,COALESCE(SUM(web_calls),0) web_calls,COALESCE(SUM(outcome='pending' OR outcome='unknown'),0) unknown_calls FROM iqia_budget_ledger WHERE company_id=? AND created_at>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01')");
    $q->execute([$cid]);return $q->fetch();
}
function iqia_budget_lock(PDO $db,int $cid): string {
    $lock='iqia_budget_v1_'.$cid;$q=$db->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('budget_unavailable');return $lock;
}
function iqia_budget_unlock(PDO $db,string $lock): void {
    $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
}
function iqia_budget_check(PDO $db,int $cid): void {
    if(!iqia_saas_access_allowed($db,$cid))throw new RuntimeException('budget_quota_paused');
    $p=iqia_budget_policy($db,$cid);$c=iqia_budget_counts($db,$cid);
    if((int)$p['quota_paused'])throw new RuntimeException('budget_quota_paused');
    if(((int)$p['daily_calls']>0&&(int)$c['daily_calls']>=(int)$p['daily_calls'])||((int)$p['monthly_calls']>0&&(int)$c['monthly_calls']>=(int)$p['monthly_calls']))throw new RuntimeException('budget_limit');
}
function iqia_budget_breakdown(PDO $db,int $cid): array {
    $q=$db->prepare("SELECT purpose,model,COUNT(*) calls,COALESCE(SUM(input_tokens),0) input_tokens,COALESCE(SUM(output_tokens),0) output_tokens FROM iqia_budget_ledger WHERE company_id=? AND created_at>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01') GROUP BY purpose,model ORDER BY calls DESC,purpose");
    $q->execute([$cid]);return $q->fetchAll();
}
function iqia_budget_reserve(PDO $db,int $cid,string $purpose,string $model): int {
    iqia_budget_schema($db);$lock=iqia_budget_lock($db,$cid);
    try{
        iqia_budget_check($db,$cid);
        $q=$db->prepare('INSERT INTO iqia_budget_ledger(company_id,purpose,model,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');$q->execute([$cid,substr($purpose,0,40),substr($model,0,100)]);$id=(int)$db->lastInsertId();
        $trace=$GLOBALS['iqia_budget_trace']??[];
        $q=$db->prepare('INSERT INTO iqia_budget_trace(ledger_id,company_id,user_id,request_key,kind) VALUES (?,?,?,?,?)');
        $q->execute([$id,$cid,$trace['user_id']??null,$trace['request']??null,$trace['kind']??'unattributed']);return $id;
    }finally{iqia_budget_unlock($db,$lock);}
}
function iqia_budget_begin(string $key,string $purpose,string $model): array {
    $cid=$GLOBALS['iqia_budget_scopes'][hash('sha256',$key)]??0;
    if($cid<1)throw new RuntimeException('budget_unavailable');
    $db=iqia_db();$purpose=$GLOBALS['iqia_budget_purpose']??$purpose;
    return [$db,$cid,iqia_budget_reserve($db,$cid,$purpose,$model)];
}
function iqia_budget_finish(array $ticket,?array $response=null,?Throwable $error=null): void {
    [$db,$cid,$id]=$ticket;
    $u=$response['usage']??[];$web=null;
    if(isset($response['output'])){$web=0;foreach($response['output'] as $item)if(($item['type']??'')==='web_search_call')$web++;}
    $outcome=$error?'unknown':($response===null?'unknown':'completed');
    if($error&&preg_match('/^response_http_(?:400|401|403|404|429)(?::|$)/',$error->getMessage()))$outcome='rejected';
    try{
        if($error&&preg_match('/(?:insufficient_quota|billing_hard_limit_reached|project_spend_limit_exceeded|api_key_spend_limit_exceeded|organization_usage_limit_exceeded)/',$error->getMessage())){
            $lock=iqia_budget_lock($db,$cid);
            try{$q=$db->prepare('INSERT INTO iqia_budget_policy(company_id,daily_calls,monthly_calls,auto_learning,quota_paused) VALUES (?,0,0,1,1) ON DUPLICATE KEY UPDATE quota_paused=1');$q->execute([$cid]);}
            finally{iqia_budget_unlock($db,$lock);}
        }
        $q=$db->prepare('UPDATE iqia_budget_ledger SET finished_at=UTC_TIMESTAMP(),outcome=?,input_tokens=?,output_tokens=?,web_calls=? WHERE company_id=? AND id=?');
        $q->execute([$outcome,$u['input_tokens']??$u['prompt_tokens']??null,$u['output_tokens']??null,$web,$cid,$id]);
        $cached=$u['input_tokens_details']['cached_tokens']??$u['prompt_tokens_details']['cached_tokens']??null;
        $reason=$u['output_tokens_details']['reasoning_tokens']??null;
        $providerId=is_string($response['id']??null)&&preg_match('/^[A-Za-z0-9_-]{1,190}$/D',$response['id'])?$response['id']:null;
        // Retain numeric usage details only, not content or credentials.
        $numeric=[];foreach($u as $k=>$v){if(is_int($v)||is_float($v))$numeric[$k]=$v;elseif(is_array($v))$numeric[$k]=array_filter($v,static fn($n)=>is_int($n)||is_float($n));}
        $q=$db->prepare('UPDATE iqia_budget_trace SET cached_tokens=?,reasoning_tokens=?,provider_response=?,usage_json=? WHERE ledger_id=? AND company_id=?');
        $q->execute([is_numeric($cached)?(int)$cached:null,is_numeric($reason)?(int)$reason:null,$providerId,$numeric?json_encode($numeric,JSON_THROW_ON_ERROR):null,$id,$cid]);
    }catch(Throwable $e){error_log('Straipy budget ledger finalization failed');/* Reservation stays counted even if telemetry is lost. */}
}
function iqia_budget_save(PDO $db,int $cid,int $daily,int $monthly,bool $learning,bool $resume=false): void {
    if($daily<0||$daily>200||$monthly<0||($monthly>0&&$monthly<$daily)||$monthly>5000)throw new DomainException('Límite inválido: 0 significa sin límite local; máximo 200 diarias y 5,000 mensuales.');
    iqia_budget_schema($db);$lock=iqia_budget_lock($db,$cid);
    try{
        $q=$db->prepare('INSERT INTO iqia_budget_policy(company_id,daily_calls,monthly_calls,auto_learning,quota_paused) VALUES (?,?,?,?,0) ON DUPLICATE KEY UPDATE daily_calls=VALUES(daily_calls),monthly_calls=VALUES(monthly_calls),auto_learning=VALUES(auto_learning),quota_paused=IF(?=1,0,quota_paused)');
        $q->execute([$cid,$daily,$monthly,$learning?1:0,$resume?1:0]);
    }finally{iqia_budget_unlock($db,$lock);}
}
function iqia_budget_learning(int $cid): bool {
    return (bool)iqia_budget_policy(iqia_db(),$cid)['auto_learning'];
}
function iqia_budget_error(Throwable $e): bool {return in_array($e->getMessage(),['budget_limit','budget_quota_paused','budget_unavailable'],true);}

/** Per-request measurements, including worker stages, without claiming billing equivalence. */
function iqia_budget_recent_requests(PDO $db,int $cid): array {
    $q=$db->prepare("SELECT t.request_key,MIN(t.kind) kind,MIN(l.created_at) started,MAX(l.finished_at) finished,COUNT(*) calls,GROUP_CONCAT(DISTINCT l.purpose ORDER BY l.purpose) operations,GROUP_CONCAT(DISTINCT l.model ORDER BY l.model) models,COALESCE(SUM(l.input_tokens),0) input_tokens,COALESCE(SUM(l.output_tokens),0) output_tokens,COALESCE(SUM(t.cached_tokens),0) cached_tokens,COALESCE(SUM(t.reasoning_tokens),0) reasoning_tokens,COALESCE(SUM(l.web_calls),0) web_calls,SUM(l.outcome IN ('unknown','pending')) uncertain,SUM(l.input_tokens IS NULL AND l.output_tokens IS NULL) missing_usage FROM iqia_budget_ledger l JOIN iqia_budget_trace t ON t.ledger_id=l.id AND t.company_id=l.company_id WHERE l.company_id=? AND t.request_key IS NOT NULL AND l.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY) GROUP BY t.request_key ORDER BY MAX(l.id) DESC LIMIT 30");
    $q->execute([$cid]);return $q->fetchAll();
}

/** Billed-model breakdown within each request. No prompts, API keys or personal content. */
function iqia_budget_request_operations(PDO $db,int $cid): array {
    $q=$db->prepare("SELECT t.request_key,l.id,l.purpose,l.model,l.input_tokens,l.output_tokens,l.web_calls,l.outcome,t.cached_tokens,t.reasoning_tokens,t.usage_json FROM iqia_budget_trace t JOIN iqia_budget_ledger l ON l.company_id=t.company_id AND l.id=t.ledger_id WHERE t.company_id=? AND t.request_key IS NOT NULL AND l.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY) ORDER BY l.id DESC LIMIT 500");
    $q->execute([$cid]);$out=[];
    foreach($q->fetchAll() as $r){
        $usage=json_decode($r['usage_json']??'{}',true)?:[];
        $writes=(int)($usage['input_tokens_details']['cache_write_tokens']??0);
        $r['estimate_usd']=iqia_estimated_text_usd($r['model'],isset($r['input_tokens'])?(int)$r['input_tokens']:null,isset($r['output_tokens'])?(int)$r['output_tokens']:null,(int)$r['cached_tokens'],$writes);
        unset($r['usage_json']);$out[$r['request_key']][]=$r;
    }
    return $out;
}
