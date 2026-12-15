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
      stage ENUM('research','design','done') NOT NULL,status ENUM('queued','running','completed','failed','cancelled') NOT NULL DEFAULT 'queued',
      attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,error_message VARCHAR(255) NULL,artifact_id BIGINT UNSIGNED NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_request(company_id,user_id,request_key),KEY ix_pending(status,updated_at),KEY ix_message(company_id,user_id,message_id),
      FOREIGN KEY(company_id,user_id) REFERENCES iqia_users(company_id,id),
      FOREIGN KEY(company_id,message_id) REFERENCES iqia_messages(company_id,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $col=$db->query("SHOW COLUMNS FROM iqia_pdf_jobs LIKE 'status'")->fetch();
    if($col&&!str_contains((string)($col['Type']??$col[1]??''),"'cancelled'"))$db->exec("ALTER TABLE iqia_pdf_jobs MODIFY status ENUM('queued','running','completed','failed','cancelled') NOT NULL DEFAULT 'queued'");
}
function iqia_work_retryable(Throwable $e): bool {
    if(iqia_response_terminal_error($e))return false;
    return (bool)preg_match('/^response_transport_(?:6|7|18|28|52|55|56)$/D',$e->getMessage())
        ||(bool)preg_match('/^response_http_(?:408|425|500|502|503|504)(?::[a-z_]+)?$/D',$e->getMessage())
        ||in_array($e->getMessage(),['response_incomplete_transport','research_evidence_incomplete','research_assessment_incomplete','research_answer_incomplete','pdf_plan_incomplete'],true);
}
function iqia_pdf_job_get(PDO $db,int $cid,int $uid,int $id): ?array {
    $q=$db->prepare('SELECT j.id,j.message_id,j.stage,j.status,j.error_message,j.attempts,j.spec_json,j.created_at,j.updated_at,TIMESTAMPDIFF(SECOND,j.updated_at,CURRENT_TIMESTAMP) age_seconds,CASE WHEN j.evidence_json IS NOT NULL THEN JSON_CONTAINS_PATH(j.evidence_json,\'one\',\'$.plan\') ELSE 0 END has_plan,CASE WHEN j.evidence_json IS NOT NULL THEN JSON_CONTAINS_PATH(j.evidence_json,\'one\',\'$.image_done\') ELSE 0 END has_image_done,CASE WHEN j.evidence_json IS NOT NULL THEN COALESCE(JSON_LENGTH(j.evidence_json,\'$.sources\'),0) ELSE 0 END source_count,COALESCE(JSON_EXTRACT(j.evidence_json,\'$.batches_done\'),0) batches_done,CASE WHEN j.evidence_json IS NOT NULL THEN COALESCE(JSON_EXTRACT(j.evidence_json,\'$.awaiting_assessment\')=true,0) ELSE 0 END awaiting_assessment,TIMESTAMPDIFF(SECOND,j.created_at,CURRENT_TIMESTAMP) elapsed_seconds,a.id artifact_id,a.title,a.page_count FROM iqia_pdf_jobs j LEFT JOIN iqia_pdf_artifacts a ON a.id=j.artifact_id AND a.company_id=j.company_id AND a.user_id=j.user_id WHERE j.company_id=? AND j.user_id=? AND j.id=?');$q->execute([$cid,$uid,$id]);$r=$q->fetch();
    if(!$r)return null;
    $out=['id'=>(int)$r['id'],'message_id'=>(int)$r['message_id'],'stage'=>$r['stage'],'status'=>$r['status'],'error'=>$r['error_message'],'attempts'=>(int)$r['attempts']];
    $spec=json_decode($r['spec_json'],true)?:[];
    $out['image_requested']=!empty($spec['image_requested']);
    $out['phase']=$r['stage']==='design'&&(int)$r['has_plan']===1?($out['image_requested']&&!(int)$r['has_image_done']?'image':'render'):$r['stage'];
    $out['research_required']=array_key_exists('research_required',$spec)?(bool)$spec['research_required']:($r['stage']==='research'||(int)$r['source_count']>0);
    $out['sources_count']=(int)($spec['sources_final']??$r['source_count']);
    $out['pages_requested']=(int)($spec['pages']??0);
    $out['output']=$spec['output']??'pdf';$out['execution_profile']=$spec['execution_profile']??'standard';
    $out['batches_done']=(int)($spec['batches_final']??$r['batches_done']);$out['batches_total']=(int)($spec['batches_total']??1);$out['adaptive_research']=!empty($spec['adaptive_research']);
    $out['age_seconds']=max(0,(int)$r['age_seconds']);
    $out['elapsed_seconds']=max(0,(int)$r['elapsed_seconds']);
    $out['operation']=$r['stage']==='research'?((int)$r['awaiting_assessment']===1?'assess':'search'):($out['output']==='text'?'synthesize':$out['phase']);
    $out['retry_wait']=$r['status']==='queued'&&$r['error_message']?max(0,8-(int)$r['age_seconds']):0;
    if($out['output']==='text'&&$r['status']==='completed'){
        $q=$db->prepare("SELECT content FROM iqia_messages WHERE company_id=? AND id=? AND role='assistant'");$q->execute([$cid,$r['message_id']]);$out['result_text']=(string)$q->fetchColumn();
    }
    if($r['artifact_id']){
        $out['artifact']=iqia_pdf_public(['id'=>$r['artifact_id'],'title'=>$r['title'],'page_count'=>$r['page_count']]);
        $out['artifact']['notice']=$spec['image_notice']??'';
    }
    return $out;
}
function iqia_pdf_job_create(PDO $db,int $cid,int $uid,int $conv,string $msg,string $requestKey,array $payload,array $spec,bool $research,array $initialEvidence=[],array $attachmentIds=[]): array {
    $q=$db->prepare('SELECT id,request_hash FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND request_key=?');$q->execute([$cid,$uid,$requestKey]);$r=$q->fetch();
    if($r){if(!hash_equals($r['request_hash'],hash('sha256',$msg)))throw new DomainException('Solicitud distinta.');return iqia_pdf_job_get($db,$cid,$uid,(int)$r['id']);}
    $spec['research_required']=$research;
    $spec['execution_profile']=$research&&($spec['output']??'pdf')==='text'&&($spec['execution_profile']??'')==='lookup'&&iqia_core_safe_subject($spec['research_subject']??'')?'lookup':(in_array($spec['execution_profile']??'',['deep','targeted'],true)?$spec['execution_profile']:'standard');
    if($spec['execution_profile']==='lookup'){$spec['adaptive_research']=false;$spec['batches_total']=1;}
    $spec['adaptive_research']=$research&&!empty($spec['adaptive_research'])&&iqia_core_safe_subject($spec['research_subject']??'');
    $spec['batches_total']=$research?($spec['adaptive_research']?3:max(1,min(3,(int)($spec['batches_total']??iqia_research_batch_count($msg,(int)($spec['pages']??0)))))):0;
    $ownsTransaction=!$db->inTransaction();
    if($ownsTransaction)$db->beginTransaction();
    try{
        $q=$db->prepare("INSERT INTO iqia_messages(company_id,conversation_id,role,modality,content) VALUES (?,?,?,'text',?)");
        $q->execute([$cid,$conv,'user',$msg]);if($attachmentIds){require_once __DIR__.'/attachments.php';iqia_attachment_bind($db,$cid,$uid,$conv,(int)$db->lastInsertId(),$attachmentIds);}$q->execute([$cid,$conv,'assistant',($spec['output']??'pdf')==='text'?(($spec['execution_profile']??'')==='lookup'?'Consultando información actual.':'Investigación en preparación.'):'Documento PDF en preparación.']);$mid=(int)$db->lastInsertId();
        $q=$db->prepare('INSERT INTO iqia_pdf_jobs(company_id,user_id,message_id,request_key,request_hash,payload_json,spec_json,stage,evidence_json) VALUES (?,?,?,?,?,?,?,?,?)');
        $q->execute([$cid,$uid,$mid,$requestKey,hash('sha256',$msg),json_encode($payload,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),json_encode($spec,JSON_THROW_ON_ERROR),$research?'research':'design',$initialEvidence?json_encode($initialEvidence,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE):null]);$id=(int)$db->lastInsertId();if($ownsTransaction)$db->commit();
        return iqia_pdf_job_get($db,$cid,$uid,$id);
    }catch(Throwable $e){if($ownsTransaction&&$db->inTransaction())$db->rollBack();throw $e;}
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
    if(iqia_budget_error($e))return iqia_response_diagnostic($e);
    if($e instanceof DomainException)return $e->getMessage();
    if($e->getMessage()==='response_transport_28')return 'El proveedor tardó demasiado en responder. Tu avance está guardado.';
    if(str_starts_with($e->getMessage(),'response_'))return iqia_response_diagnostic($e);
    if($e instanceof PDOException)return 'No se pudo guardar el archivo. Se conservó el avance anterior.';
    return match($e->getMessage()){
        'research_evidence_incomplete'=>'La búsqueda no devolvió evidencia completa y citada.',
        'research_answer_incomplete'=>'No se completó la síntesis de investigación.',
        'research_assessment_incomplete'=>'No se completó la revisión de evidencia; los hallazgos previos siguen guardados.',
        'pdf_plan_incomplete'=>'El proveedor no terminó el diseño.',
        'pdf_text_overflow','pdf_invalid_content','pdf_invalid_cards','pdf_page_count','pdf_invalid_refs','pdf_invalid_chart'=>'El diseño no cumplió las condiciones del PDF. Puedes reintentar esta etapa.',
        default=>'No se completó la etapa del documento. Puedes reintentar.'
    };
}
function iqia_pdf_job_step(PDO $db,int $cid,int $uid,int $id,string $key,?callable $provider=null,?callable $imageProvider=null): array {
    $lock='iqia_pdf_'.substr(hash('sha256',$cid.':'.$uid.':'.$id),0,40);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)return (iqia_pdf_job_get($db,$cid,$uid,$id)??[])+['busy'=>true];
    try{
        $q=$db->prepare('SELECT * FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND id=?');$q->execute([$cid,$uid,$id]);$j=$q->fetch();if(!$j)throw new DomainException('Documento no disponible.');
        if(!in_array($j['status'],['queued','running'],true))return iqia_pdf_job_get($db,$cid,$uid,$id);
        iqia_budget_trace_set($j['request_key'],$uid,'document_job');
        // Owning this stage lock proves no previous connection still owns the call.
        // Read-only search/text may recover once; image generation and other uncertain paid effects remain paused.
        if($j['status']==='running'){
            $spec=json_decode($j['spec_json'],true)?:[];
            $safe=$j['stage']==='research'||($j['stage']==='design'&&($spec['output']??'pdf')==='text');
            if(!$safe||(int)$j['attempts']>=2){
                $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='failed',error_message='La etapa anterior se interrumpió. Reintenta para continuar.' WHERE id=? AND company_id=? AND user_id=? AND status='running'");$q->execute([$id,$cid,$uid]);return iqia_pdf_job_get($db,$cid,$uid,$id);
            }
            $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='queued',error_message=NULL WHERE id=? AND company_id=? AND user_id=? AND status='running'");
            $q->execute([$id,$cid,$uid]);$j['status']='queued';$j['error_message']=null;
        }
        if($j['error_message']&&$j['status']==='queued'){
            $now=$db->prepare('SELECT TIMESTAMPDIFF(SECOND,updated_at,CURRENT_TIMESTAMP) FROM iqia_pdf_jobs WHERE id=? AND company_id=? AND user_id=?');$now->execute([$id,$cid,$uid]);if((int)$now->fetchColumn()<8)return iqia_pdf_job_get($db,$cid,$uid,$id);
        }
        $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='running',attempts=attempts+1,error_message=NULL WHERE id=? AND company_id=? AND user_id=? AND status='queued'");$q->execute([$id,$cid,$uid]);if(!$q->rowCount())return iqia_pdf_job_get($db,$cid,$uid,$id);
        try{
            $payload=json_decode($j['payload_json'],true,512,JSON_THROW_ON_ERROR);$spec=json_decode($j['spec_json'],true,512,JSON_THROW_ON_ERROR);
            if($j['stage']==='research'){
                $prior=json_decode($j['evidence_json']??'{}',true,512,JSON_THROW_ON_ERROR);
                if(($spec['execution_profile']??'')==='lookup'&&($spec['output']??'')==='text'){
                    $e=iqia_public_lookup($key,$payload,(string)$spec['research_subject'],$provider);$next='design';
                    if(empty($e['sources'])&&empty($spec['no_auto_escalation'])){
                        // No evidence: escalate to a distinct research strategy, preserving the paid attempt.
                        $spec['execution_profile']='standard';$spec['adaptive_research']=true;$spec['batches_total']=3;
                        unset($e['lookup_answer']);
                        $e['assessment']=['decision'=>'continue','next_subject'=>iqia_clip($spec['research_subject'],1250).' Contrasta fuentes directas u oficiales, comprueba vigencia y resuelve vacíos de la consulta inicial.','limitations'=>'La consulta inicial no devolvió fuentes citadas.'];
                        $e['awaiting_assessment']=false;$next='research';
                    }
                }elseif(($spec['execution_profile']??'')==='targeted'){
                    $part=iqia_public_lookup($key,$payload,(string)$spec['research_subject'],$provider);
                    $e=iqia_research_merge($prior,$part);$next='design';
                }elseif(!empty($spec['adaptive_research'])){
                    $step=iqia_research_advance($key,$payload,(string)$spec['research_subject'],$prior,(int)$j['attempts']+1,(int)($spec['batches_total']??3),$provider);
                    $e=$step['evidence'];$next=$step['ready']?'design':'research';
                }else{
                    $part=iqia_pdf_research($key,$payload,$provider,(int)($prior['batches_done']??0),$prior,(int)$j['attempts']+1,(string)($spec['research_subject']??''));
                    $e=iqia_research_merge($prior,$part);
                    $next=$e['batches_done']>=($spec['batches_total']??1)?'design':'research';
                }
                $q=$db->prepare("UPDATE iqia_pdf_jobs SET evidence_json=?,spec_json=?,stage=?,status='queued',attempts=0 WHERE id=? AND company_id=? AND user_id=? AND stage='research' AND status='running'");
                $q->execute([json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),json_encode($spec,JSON_THROW_ON_ERROR),$next,$id,$cid,$uid]);
            }elseif($j['stage']==='design'){
                $e=json_decode($j['evidence_json']??'{}',true,512,JSON_THROW_ON_ERROR);
                if(($spec['output']??'pdf')==='text'){
                    if(!empty($spec['attachment_reread_ids'])){require_once __DIR__.'/attachments.php';$payload=iqia_attachment_hydrate($db,$cid,$uid,$payload,$spec['attachment_reread_ids']);}
                    $answer=($spec['execution_profile']??'')==='lookup'&&is_string($e['lookup_answer']??null)?$e['lookup_answer']:iqia_research_answer($key,$payload,$e,$provider);
                    $db->beginTransaction();
                    if(!iqia_pdf_job_running_lock($db,$cid,$uid,$id)){$db->rollBack();return iqia_pdf_job_get($db,$cid,$uid,$id);}
                    $q=$db->prepare("UPDATE iqia_messages SET content=? WHERE company_id=? AND id=? AND role='assistant'");$q->execute([$answer,$cid,$j['message_id']]);
                    $spec['sources_final']=count($e['sources']??[]);$spec['batches_final']=(int)($e['batches_done']??0);
                    $q=$db->prepare("UPDATE iqia_pdf_jobs SET stage='done',status='completed',error_message=NULL,payload_json='{}',evidence_json=NULL,spec_json=? WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");$q->execute([json_encode($spec,JSON_THROW_ON_ERROR),$id,$cid,$uid]);$db->commit();
                    return iqia_pdf_job_get($db,$cid,$uid,$id);
                }
                if(!isset($e['plan'])){
                    if(!empty($spec['attachment_reread_ids'])){require_once __DIR__.'/attachments.php';$payload=iqia_attachment_hydrate($db,$cid,$uid,$payload,$spec['attachment_reread_ids']);}
                    $e['plan']=iqia_pdf_plan($key,$payload,$spec,$e,$provider);
                    // Confirm that the layout fits before marking design complete. Failed plans remain retryable.
                    iqia_pdf_render($e['plan'],$e['sources']??[],(bool)$spec['landscape']);
                    $q=$db->prepare("UPDATE iqia_pdf_jobs SET evidence_json=?,status='queued',attempts=0 WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");
                    $q->execute([json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$id,$cid,$uid]);
                    return iqia_pdf_job_get($db,$cid,$uid,$id);
                }
                if(!empty($spec['image_requested'])&&!isset($e['image_done'])){
                    // Optional illustration has an independent checkpoint. Never repeat a paid image automatically.
                    try{$make=$imageProvider??'iqia_pdf_image_generate';$e['image']=$make($key,$e['plan']['title']);iqia_pdf_jpeg($e['image']);iqia_pdf_render($e['plan'],$e['sources']??[],(bool)$spec['landscape'],$e['image']);}
                    catch(Throwable $imageError){unset($e['image']);$e['image_notice']='Ilustración no disponible; se conserva el informe.';error_log('Straipy image: '.get_class($imageError));}
                    $e['image_done']=true;
                    $q=$db->prepare("UPDATE iqia_pdf_jobs SET evidence_json=?,status='queued',attempts=0 WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");$q->execute([json_encode($e,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$id,$cid,$uid]);
                    return iqia_pdf_job_get($db,$cid,$uid,$id);
                }
                $plan=iqia_pdf_validate($e['plan'],(int)$spec['pages'],$e['sources']??[]);
                $imageNotice=$e['image_notice']??(!empty($spec['real_images_requested'])?'Fotografías documentales no disponibles.':'');
                $image=$e['image']??null;
                $f=['title'=>$plan['title'],'pages'=>(int)$spec['pages'],'pdf'=>iqia_pdf_render($plan,$e['sources']??[],(bool)$spec['landscape'],$image,$imageNotice)];
                $db->beginTransaction();
                if(!iqia_pdf_job_running_lock($db,$cid,$uid,$id)){$db->rollBack();return iqia_pdf_job_get($db,$cid,$uid,$id);}
                $q=$db->prepare('INSERT INTO iqia_pdf_artifacts(company_id,user_id,message_id,request_key,request_hash,title,page_count,pdf) VALUES (?,?,?,?,?,?,?,?)');
                // Bind binary PDF as a LOB, not connection-encoded text.
                $args=[$cid,$uid,(int)$j['message_id'],$j['request_key'],$j['request_hash'],$f['title'],$f['pages']];
                foreach($args as $i=>$v)$q->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
                $q->bindValue(8,$f['pdf'],PDO::PARAM_LOB);$q->execute();$aid=(int)$db->lastInsertId();
                $q=$db->prepare("UPDATE iqia_messages SET content=? WHERE company_id=? AND id=? AND role='assistant'");$q->execute(['PDF listo: '.$f['title'].'.'.($imageNotice!==''?' '.$imageNotice:''),$cid,$j['message_id']]);
                if($imageNotice!=='')$spec['image_notice']=$imageNotice;
                $spec['sources_final']=count($e['sources']??[]);$spec['batches_final']=(int)($e['batches_done']??0);
                $q=$db->prepare("UPDATE iqia_pdf_jobs SET artifact_id=?,spec_json=?,stage='done',status='completed',error_message=NULL,payload_json='{}',evidence_json=? WHERE id=? AND company_id=? AND user_id=? AND stage='design' AND status='running'");$q->execute([$aid,json_encode($spec,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),json_encode(['plan'=>$e['plan']],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$id,$cid,$uid]);$db->commit();
            }else throw new RuntimeException('pdf_invalid_stage');
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            error_log('Straipy PDF stage '.$j['stage'].': '.get_class($e).' / '.(preg_match('/^(?:pdf_|response_)[a-z0-9_:]+$/D',$e->getMessage())?$e->getMessage():$e->getCode()));
            // One automatic recovery per stage/batch; subsequent retries require a human.
            // Unknown in-flight interruptions remain paused to avoid duplicate charges.
            $retry=iqia_work_retryable($e)&&(int)$j['attempts']===0;
            $error=$retry?'Respuesta demorada. Reintentando esta etapa sin perder el avance.':iqia_pdf_job_error($e);
            $q=$db->prepare("UPDATE iqia_pdf_jobs SET status=?,error_message=? WHERE id=? AND company_id=? AND user_id=? AND status='running'");$q->execute([$retry?'queued':'failed',$error,$id,$cid,$uid]);
        }
        return iqia_pdf_job_get($db,$cid,$uid,$id);
    }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
}
function iqia_pdf_job_retry(PDO $db,int $cid,int $uid,int $id): bool {
    $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='queued',error_message=NULL WHERE company_id=? AND user_id=? AND id=? AND status='failed' AND attempts<3");$q->execute([$cid,$uid,$id]);return $q->rowCount()===1;
}

function iqia_pdf_job_running_lock(PDO $db,int $cid,int $uid,int $id):bool{
    $q=$db->prepare('SELECT status FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND id=? FOR UPDATE');$q->execute([$cid,$uid,$id]);return $q->fetchColumn()==='running';
}
function iqia_pdf_job_cancel(PDO $db,int $cid,int $uid,int $id):bool{
    iqia_pdf_jobs_schema($db);
    $db->beginTransaction();
    try{
        $q=$db->prepare("SELECT message_id,status FROM iqia_pdf_jobs WHERE company_id=? AND user_id=? AND id=? FOR UPDATE");$q->execute([$cid,$uid,$id]);$r=$q->fetch();
        if(!$r||!in_array($r['status'],['queued','running'],true)){$db->rollBack();return false;}
        $q=$db->prepare("UPDATE iqia_pdf_jobs SET status='cancelled',error_message=NULL WHERE company_id=? AND user_id=? AND id=?");$q->execute([$cid,$uid,$id]);
        $q=$db->prepare("UPDATE iqia_messages SET content='Trabajo detenido. El avance anterior permanece guardado.' WHERE company_id=? AND id=? AND role='assistant'");$q->execute([$cid,$r['message_id']]);
        $db->commit();return true;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function iqia_active_work(PDO $db,int $cid,int $uid,int $conv):array{
    iqia_pdf_jobs_schema($db);iqia_tasks_schema($db);
    $q=$db->prepare("SELECT j.id,j.status,j.stage,LEFT(j.spec_json,1800) spec FROM iqia_pdf_jobs j JOIN iqia_messages m ON m.company_id=j.company_id AND m.id=j.message_id WHERE j.company_id=? AND j.user_id=? AND m.conversation_id=? AND j.status IN ('queued','running') ORDER BY j.id DESC LIMIT 20");$q->execute([$cid,$uid,$conv]);$out=[];
    foreach($q->fetchAll() as $r){$spec=json_decode($r['spec'],true)?:[];$out[]=['target'=>'pdf:'.$r['id'],'objective'=>$spec['research_subject']??'Documento PDF','status'=>$r['status'],'stage'=>$r['stage']];}
    $q=$db->prepare("SELECT id,status,stage,LEFT(objective,900) objective FROM iqia_tasks WHERE company_id=? AND user_id=? AND status IN ('queued','running') ORDER BY id DESC LIMIT 20");$q->execute([$cid,$uid]);
    foreach($q->fetchAll() as $r)$out[]=['target'=>'task:'.$r['id'],'objective'=>$r['objective'],'status'=>$r['status'],'stage'=>$r['stage']];
    return $out;
}
function iqia_cancel_targets(PDO $db,int $cid,int $uid,array $targets,array $catalog):array{
    $out=[];foreach(array_intersect(array_unique($targets),array_column($catalog,'target')) as $t){
        if(!preg_match('/^(pdf|task):([1-9][0-9]*)$/D',$t,$m))continue;
        $ok=$m[1]==='pdf'?iqia_pdf_job_cancel($db,$cid,$uid,(int)$m[2]):iqia_task_cancel($db,$cid,$uid,(int)$m[2]);
        if($ok)$out[]=$t;
    }return $out;
}
