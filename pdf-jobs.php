<?php
declare(strict_types=1);
require_once __DIR__.'/pdf-engine.php';
function iqia_pdf_jobs_schema(PDO $db): void {
    iqia_pdf_schema($db);
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_pdf_jobs (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,
      message_id BIGINT UNSIGNED NOT NULL,request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      payload_json MEDIUMTEXT NOT NULL,spec_json TEXT NOT NULL,evidence_json MEDIUMTEXT NULL,
      stage ENUM('research','design','done') NOT NULL,status ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
      attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,error_message VARCHAR(255) NULL,artifact_id BIGINT UNSIGNED NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_request(company_id,user_id,request_key),KEY ix_pending(status,updated_at),KEY ix_message(company_id,user_id,message_id),
      FOREIGN KEY(company_id,user_id) REFERENCES iqia_users(company_id,id),
      FOREIGN KEY(company_id,message_id) REFERENCES iqia_messages(company_id,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function iqia_pdf_job_get(PDO $db,int $cid,int $uid,int $id): ?array {
    $q=$db->prepare('SELECT j.id,j.message_id,j.stage,j.status,j.error_message,j.attempts,j.spec_json,j.created_at,j.updated_at,CASE WHEN j.evidence_json IS NOT NULL THEN JSON_CONTAINS_PATH(j.evidence_json,\'one\',\'$.plan\') ELSE 0 END has_plan,CASE WHEN j.evidence_json IS NOT NULL THEN COALESCE(JSON_LENGTH(j.evidence_json,\'$.sources\'),0) ELSE 0 END source_count,a.id artifact_id,a.title,a.page_count FROM iqia_pdf_jobs j LEFT JOIN iqia_pdf_artifacts a ON a.id=j.artifact_id AND a.company_id=j.company_id AND a.user_id=j.user_id WHERE j.company_id=? AND j.user_id=? AND j.id=?');$q->execute([$cid,$uid,$id]);$r=$q->fetch();
    if(!$r)return null;
    $out=['id'=>(int)$r['id'],'message_id'=>(int)$r['message_id'],'stage'=>$r['stage'],'status'=>$r['status'],'error'=>$r['error_message'],'attempts'=>(int)$r['attempts']];
    $spec=json_decode($r['spec_json'],true)?:[];
    $out['phase']=$r['stage']==='design'&&(int)$r['has_plan']===1?'render':$r['stage'];
    $out['research_required']=array_key_exists('research_required',$spec)?(bool)$spec['research_required']:($r['stage']==='research'||(int)$r['source_count']>0);
    $out['sources_count']=(int)$r['source_count'];
    $out['pages_requested']=(int)($spec['pages']??0);
    if($r['artifact_id'])$out['artifact']=iqia_pdf_public(['id'=>$r['artifact_id'],'title'=>$r['title'],'page_count'=>$r['page_count']]);
    return $out;
}
function iqia_pdf_job_create(PDO $db,int $cid,int $uid,int $conv,string $msg,string $requestKey,array $payload,array $spec,bool $research): array {
    $q=$db->prepare('SELECT id,request_hash FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND request_key=?');$q->execute([$cid,$uid,$requestKey]);$r=$q->fetch();
    if($r){if(!hash_equals($r['request_hash'],hash('sha256',$msg)))throw new DomainException('Solicitud distinta.');return iqia_pdf_job_get($db,$cid,$uid,(int)$r['id']);}
    $spec['research_required']=$research;
    $db->beginTransaction();
    try{
        $q=$db->prepare("INSERT INTO iqia_messages(company_id,conversation_id,role,modality,content) VALUES (?,?,?,'text',?)");
        $q->execute([$cid,$conv,'user',$msg]);$q->execute([$cid,$conv,'assistant','Documento PDF en preparación.']);$mid=(int)$db->lastInsertId();
        $q=$db->prepare('INSERT INTO iqia_pdf_jobs(company_id,user_id,message_id,request_key,request_hash,payload_json,spec_json,stage) VALUES (?,?,?,?,?,?,?,?)');
        $q->execute([$cid,$uid,$mid,$requestKey,hash('sha256',$msg),json_encode($payload,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),json_encode($spec,JSON_THROW_ON_ERROR),$research?'research':'design']);$id=(int)$db->lastInsertId();$db->commit();
        return iqia_pdf_job_get($db,$cid,$uid,$id);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function iqia_pdf_job_history(PDO $db,int $cid,int $uid,array $messages): array {
    if(!$messages)return $messages;
    try{
        $ids=array_map('intval',array_column($messages,'id'));
        $q=$db->prepare('SELECT id,message_id FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND message_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $q->execute(array_merge([$cid,$uid],$ids));$map=array_column($q->fetchAll(),'id','message_id');
        foreach($messages as &$m)if(isset($map[$m['id']]))$m['pdf_job']=iqia_pdf_job_get($db,$cid,$uid,(int)$map[$m['id']]);unset($m);
    }catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1146)throw $e;}
    return $messages;
}
function iqia_pdf_job_error(Throwable $e): string {
    if($e instanceof DomainException)return $e->getMessage();
    if(str_starts_with($e->getMessage(),'response_'))return iqia_response_diagnostic($e);
    if($e instanceof PDOException)return 'No se pudo guardar el archivo. Se conservó el avance anterior.';
    return match($e->getMessage()){
        'pdf_plan_incomplete'=>'El proveedor no terminó el diseño.',
        'pdf_text_overflow','pdf_invalid_content','pdf_invalid_cards','pdf_page_count','pdf_invalid_refs'=>'El diseño no cumplió las condiciones del PDF. Puedes reintentar esta etapa.',
        default=>'No se completó la etapa del documento. Puedes reintentar.'
    };
}
function iqia_pdf_job_step(PDO $db,int $cid,int $uid,int $id,string $key,?callable $provider=null): array {
    $lock='iqia_pdf_'.substr(hash('sha256',$cid.':'.$uid.':'.$id),0,40);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)return (iqia_pdf_job_get($db,$cid,$uid,$id)??[])+['busy'=>true];
    try{
        $q=$db->prepare('SELECT * FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND id=?');$q->execute([$cid,$uid,$id]);$j=$q->fetch();if(!$j)throw new DomainException('Documento no disponible.');
        if(!in_array($j['status'],['queued','running'],true))return iqia_pdf_job_get($db,$cid,$uid,$id);
        // A previous crashed request may have incurred charges: stop rather than silently repeat it.
        if($j['status']==='running'){
            $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='failed',error_message='La etapa anterior se interrumpió. Reintenta para continuar.' WHERE id=? AND company_id=? AND user_id=?");$q->execute([$id,$cid,$uid]);return iqia_pdf_job_get($db,$cid,$uid,$id);
        }
        $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='running',attempts=attempts+1,error_message=NULL WHERE id=? AND company_id=? AND user_id=? AND status='queued'");$q->execute([$id,$cid,$uid]);
        try{
            $payload=json_decode($j['payload_json'],true,512,JSON_THROW_ON_ERROR);$spec=json_decode($j['spec_json'],true,512,JSON_THROW_ON_ERROR);
            if($j['stage']==='research'){
                $e=iqia_pdf_research($key,$payload,$provider);
                $q=$db->prepare("UPDATE iqia_pdf_jobs SET evidence_json=?,stage='design',status='queued',attempts=0 WHERE id=? AND company_id=? AND user_id=? AND stage='research' AND status='running'");
                $q->execute([json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$id,$cid,$uid]);
            }elseif($j['stage']==='design'){
                $e=json_decode($j['evidence_json']??'{}',true,512,JSON_THROW_ON_ERROR);
                if(!isset($e['plan'])){
                    $e['plan']=iqia_pdf_plan($key,$payload,$spec,$e,$provider);
                    // Confirm that the layout fits before marking design complete. Failed plans remain retryable.
                    iqia_pdf_render($e['plan'],$e['sources']??[],(bool)$spec['landscape']);
                    $q=$db->prepare("UPDATE iqia_pdf_jobs SET evidence_json=?,status='queued',attempts=0 WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");
                    $q->execute([json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$id,$cid,$uid]);
                    return iqia_pdf_job_get($db,$cid,$uid,$id);
                }
                $plan=iqia_pdf_validate($e['plan'],(int)$spec['pages'],$e['sources']??[]);
                $f=['title'=>$plan['title'],'pages'=>(int)$spec['pages'],'pdf'=>iqia_pdf_render($plan,$e['sources']??[],(bool)$spec['landscape'])];
                $db->beginTransaction();
                $q=$db->prepare('INSERT INTO iqia_pdf_artifacts(company_id,user_id,message_id,request_key,request_hash,title,page_count,pdf) VALUES (?,?,?,?,?,?,?,?)');
                // Bind binary PDF as a LOB, not connection-encoded text.
                $args=[$cid,$uid,(int)$j['message_id'],$j['request_key'],$j['request_hash'],$f['title'],$f['pages']];
                foreach($args as $i=>$v)$q->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
                $q->bindValue(8,$f['pdf'],PDO::PARAM_LOB);$q->execute();$aid=(int)$db->lastInsertId();
                $q=$db->prepare("UPDATE iqia_messages SET content=? WHERE company_id=? AND id=? AND role='assistant'");$q->execute(['PDF listo: '.$f['title'].'.',$cid,$j['message_id']]);
                $q=$db->prepare("UPDATE iqia_pdf_jobs SET artifact_id=?,stage='done',status='completed',error_message=NULL,payload_json='{}',evidence_json=NULL WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");$q->execute([$aid,$id,$cid,$uid]);$db->commit();
            }else throw new RuntimeException('pdf_invalid_stage');
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            error_log('Straipy PDF stage '.$j['stage'].': '.get_class($e).' / '.(preg_match('/^(?:pdf_|response_)[a-z0-9_:]+$/D',$e->getMessage())?$e->getMessage():$e->getCode()));
            $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='failed',error_message=? WHERE id=? AND company_id=? AND user_id=? AND status='running'");$q->execute([iqia_pdf_job_error($e),$id,$cid,$uid]);
        }
        return iqia_pdf_job_get($db,$cid,$uid,$id);
    }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
}
function iqia_pdf_job_retry(PDO $db,int $cid,int $uid,int $id): bool {
    $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='queued',error_message=NULL WHERE company_id=? AND user_id=? AND id=? AND status='failed' AND attempts<3");$q->execute([$cid,$uid,$id]);return $q->rowCount()===1;
}
