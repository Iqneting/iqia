<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../pdf-jobs.php';
function ok(bool $x,string $s):void{if(!$x)throw new RuntimeException('FAIL '.$s);echo "OK $s\n";}
$dsn=getenv('IQIA_TEST_DSN');if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Isolated test DB required');
$db=new PDO($dsn,getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong DB');
$db->exec("ALTER TABLE iqia_messages ADD COLUMN IF NOT EXISTS modality VARCHAR(16) NOT NULL DEFAULT 'text'");
iqia_pdf_jobs_schema($db);
$msg='Investiga tacos de canasta y genera un PDF de una página';$key=str_repeat('a',32);$payload=['model'=>'fixture','instructions'=>'Base','input'=>[['role'=>'user','content'=>$msg]],'store'=>false];
$j=iqia_pdf_job_create($db,1,11,101,$msg,$key,$payload,iqia_pdf_resolve($msg,['semantic'=>true,'artifact'=>'pdf','pages'=>1]),true);$id=$j['id'];
ok($j['stage']==='research'&&$j['status']==='queued'&&$j['research_required']&&$j['pages_requested']===1,'request persists before provider');
ok(iqia_pdf_job_create($db,1,11,101,$msg,$key,$payload,iqia_pdf_resolve($msg,['semantic'=>true,'artifact'=>'pdf','pages'=>1]),true)['id']===$id,'idempotent request');
ok(iqia_pdf_job_get($db,2,21,$id)===null&&iqia_pdf_job_get($db,1,12,$id)===null,'private status');
$fixture=static fn($s,$a=[])=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$s,'annotations'=>$a]]]]];
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=> $fixture('Evidencia de México',[['type'=>'url_citation','url'=>'https://example.org/evidence','title'=>'Fuente de prueba']]));
ok($j['stage']==='design'&&$j['phase']==='design'&&$j['status']==='queued'&&$j['sources_count']===1,'research checkpoint');
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('response_transport_28'));
ok($j['status']==='queued'&&$j['stage']==='design'&&$j['retry_wait']>0,'transient transport automatically requeues without losing research');
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new LogicException('must respect delay'));ok($j['status']==='queued','backoff prevents immediate paid retry');
$db->exec("UPDATE iqia_pdf_jobs SET updated_at=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 10 SECOND) WHERE id=".$id);
$card=['heading'=>'Costos','body'=>'Estimación de ingredientes en México.'];$page=['heading'=>'Tacos de canasta','summary'=>'Análisis de operación','cards'=>[$card,$card],'takeaway'=>'Comprueba costos locales.','references'=>[1]];
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',function($k,$p)use($fixture,$page){$catalog=null;foreach($p['input'] as $m){$marker="\nFuentes numeradas: ";$pos=strpos($m['content']??'',$marker);if($pos!==false)$catalog=json_decode(substr($m['content'],$pos+strlen($marker)),true,512,JSON_THROW_ON_ERROR);}ok(!isset($p['tools'])&&($catalog[0]['url']??null)==='https://example.org/evidence','resume design without researching again');return $fixture(json_encode(['title'=>'Tacos de México','pages'=>[$page]],JSON_UNESCAPED_UNICODE));});
ok($j['status']==='queued'&&$j['phase']==='render'&&!isset($j['artifact']),'validated design checkpoint before render');
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('render must not call provider'));
ok($j['status']==='completed'&&isset($j['artifact']),'artifact committed without another AI call');
$q=$db->prepare('SELECT pdf FROM iqia_pdf_artifacts WHERE id=? AND company_id=1 AND user_id=11');$q->execute([$j['artifact']['id']]);$bytes=$q->fetchColumn();ok(str_starts_with($bytes,"%PDF-1.4\n%\xE2\xE3\xCF\xD3"),'binary PDF preserved in MariaDB');
$rows=iqia_pdf_job_history($db,1,11,[['id'=>$j['message_id']]]);ok($rows[0]['pdf_job']['artifact']['id']===$j['artifact']['id'],'reload restores download');
ok(iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('must not run'))['status']==='completed','completed job does not call provider again');

$msg2='Investiga detalladamente empresas y ubicaciones en CDMX';$payload2=$payload;$payload2['input']=[['role'=>'user','content'=>$msg2]];
$j=iqia_pdf_job_create($db,1,11,101,$msg2,str_repeat('b',32),$payload2,['output'=>'text','pages'=>0,'landscape'=>false,'batches_total'=>2],true);$id2=$j['id'];
ok($j['batches_total']===2&&$j['output']==='text','legacy explicitly configured batch count is preserved');
$j=iqia_pdf_job_step($db,1,11,$id2,'fixture',fn()=> $fixture('Primer hallazgo',[['type'=>'url_citation','url'=>'https://example.org/a','title'=>'A']]));
ok($j['stage']==='research'&&$j['batches_done']===1&&$j['sources_count']===1,'first evidence batch saved independently');
$j=iqia_pdf_job_step($db,1,11,$id2,'fixture',fn()=>throw new RuntimeException('response_transport_28'));
ok($j['status']==='queued'&&$j['batches_done']===1,'second batch timeout preserves first');
$db->exec("UPDATE iqia_pdf_jobs SET updated_at=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 10 SECOND) WHERE id=".$id2);
$j=iqia_pdf_job_step($db,1,11,$id2,'fixture',function($k,$p)use($fixture){ok($p['max_tool_calls']===2&&$p['store']===false,'bounded recovery without changing privacy');return $fixture('Segundo hallazgo',[['type'=>'url_citation','url'=>'https://example.org/b','title'=>'B']]);});
ok($j['stage']==='design'&&$j['sources_count']===2&&$j['batches_done']===2,'both evidence batches merged');
$j=iqia_pdf_job_step($db,1,11,$id2,'fixture',function($k,$p)use($fixture){ok(!isset($p['tools']),'synthesis does not repeat search');return $fixture('Respuesta investigada.');});
ok($j['status']==='completed'&&str_contains($j['result_text'],'https://example.org/b')&&!isset($j['artifact']),'durable text research completed and cited');
$j=iqia_pdf_job_create($db,1,11,101,$msg2,str_repeat('c',32),$payload2,['output'=>'text','pages'=>0,'landscape'=>false],true);
$j=iqia_pdf_job_step($db,1,11,$j['id'],'fixture',fn()=>throw new RuntimeException('response_http_429:insufficient_quota'));
ok($j['status']==='failed'&&$j['attempts']===1,'billing failures never auto-retry');

$msg3='Hazme un PDF de una página ilustrado con imágenes';$payload3=$payload;$payload3['input']=[['role'=>'user','content'=>$msg3]];
$j=iqia_pdf_job_create($db,1,11,101,$msg3,str_repeat('d',32),$payload3,iqia_pdf_resolve($msg3,['semantic'=>true,'artifact'=>'pdf','pages'=>1,'image_requested'=>true]),false);$id3=$j['id'];$noRef=$page;$noRef['references']=[];
$j=iqia_pdf_job_step($db,1,11,$id3,'fixture',fn()=> $fixture(json_encode(['title'=>'Informe visual','pages'=>[$noRef]],JSON_UNESCAPED_UNICODE)));
ok($j['phase']==='image'&&$j['status']==='queued','illustration separate from saved design');
$j=iqia_pdf_job_step($db,1,11,$id3,'fixture',fn()=>throw new LogicException('no text call'),fn()=> '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACADASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCQAIwAAAAAD//Z');
ok($j['phase']==='render'&&$j['status']==='queued','image saved before rendering');
$j=iqia_pdf_job_step($db,1,11,$id3,'fixture',fn()=>throw new LogicException('no model call'),fn()=>throw new LogicException('no repeat image'));
ok($j['status']==='completed','illustrated PDF saved');
$q->execute([$j['artifact']['id']]);ok(str_contains($q->fetchColumn(),'/Subtype /Image'),'image embedded in private artifact');

$msg4='Me ofrecieron participar en un negocio desconocido. Qué harías?';$p4=$payload;$p4['input']=[['role'=>'user','content'=>$msg4]];
$spec4=['output'=>'text','pages'=>0,'landscape'=>false,'adaptive_research'=>true,'research_subject'=>'Negocio público de prueba, México'];
$j=iqia_pdf_job_create($db,1,11,101,$msg4,str_repeat('e',32),$p4,$spec4,true);$id4=$j['id'];
$j=iqia_pdf_job_step($db,1,11,$id4,'fixture',fn()=> $fixture('Pista comercial',[['type'=>'url_citation','url'=>'https://example.org/pista','title'=>'Pista']]));
ok($j['stage']==='research'&&$j['batches_done']===1&&$j['sources_count']===1,'adaptive search persists before assessment');
$j=iqia_pdf_job_step($db,1,11,$id4,'fixture',function($k,$p)use($fixture){ok(!isset($p['tools'])&&is_string($p['input']),'assessment is public-only and does not repeat paid search');return $fixture(json_encode(['decision'=>'continue','next_subject'=>'Registro público del negocio de prueba','limitations'=>'Identidad sin confirmar']));});
ok($j['stage']==='research'&&$j['batches_done']===1,'model chooses additional round');
$j=iqia_pdf_job_step($db,1,11,$id4,'fixture',function($k,$p)use($fixture){ok($p['input'][0]['content']==='Registro público del negocio de prueba','model chooses next public query');return $fixture('Registro consultado',[['type'=>'url_citation','url'=>'https://example.org/registro','title'=>'Registro']]);});
$j=iqia_pdf_job_step($db,1,11,$id4,'fixture',fn()=> $fixture(json_encode(['decision'=>'blocked','next_subject'=>'','limitations'=>'No hay cuentas públicas verificadas'])));
ok($j['stage']==='design'&&$j['batches_done']===2,'model stops on public evidence limitation');
$j=iqia_pdf_job_step($db,1,11,$id4,'fixture',fn()=> $fixture('Resultado condicionado.'));
ok($j['status']==='completed'&&$j['sources_count']===2&&$j['batches_done']===2&&str_contains($j['result_text'],'No hay cuentas públicas verificadas'),'completed answer retains evidence count and limitation');
$j=iqia_pdf_job_create($db,1,11,101,$msg4,str_repeat('f',32),$p4,$spec4,true);$id5=$j['id'];
for($i=0;$i<3;$i++){
    $j=iqia_pdf_job_step($db,1,11,$id5,'fixture',fn()=> $fixture('Sin resultados citados'));
    $j=iqia_pdf_job_step($db,1,11,$id5,'fixture',fn()=> $fixture(json_encode(['decision'=>'continue','next_subject'=>'Otra consulta pública','limitations'=>'Evidencia incompleta'])));
}
ok($j['stage']==='design'&&$j['batches_done']===3,'hard bound prevents endless model loop');
$j=iqia_pdf_job_step($db,1,11,$id5,'fixture',fn()=> $fixture('No hay base verificable.'));
ok($j['status']==='completed'&&str_contains($j['result_text'],'presupuesto de búsqueda'),'bounded incomplete research clearly labeled');

require_once __DIR__.'/../background-worker.php';
$count=0;$v=iqia_background_drain(function()use(&$count){return ['status'=>++$count<4?'queued':'completed'];});
ok($count===4&&$v['status']==='completed','server drains successive checkpoints without browser');
$count=0;$waited=0;$v=iqia_background_drain(function()use(&$count){return ++$count===1?['status'=>'queued','retry_wait'=>8,'error'=>'temporary']:['status'=>'completed'];},12,240,function($n)use(&$waited){$waited+=$n;});
ok($count===2&&$waited===9&&$v['status']==='completed','background drain owns retry after backoff');
$count=0;$v=iqia_background_drain(function()use(&$count){$count++;return ['status'=>'queued','retry_wait'=>8];},12,1,fn()=>throw new LogicException('must preserve time budget'));
ok($count===1&&$v['retry_wait']===8,'background retry waits for another worker when deadline insufficient');
$count=0;$v=iqia_background_drain(function()use(&$count){$count++;return ['busy'=>true,'status'=>'running'];});
ok($count===1&&!empty($v['busy']),'background drain avoids competing worker');
$count=0;iqia_background_drain(function()use(&$count){$count++;return ['status'=>'queued'];},3);
ok($count===3,'background work budget bounded');
$bg=iqia_background_health($db);ok(is_bool($bg['cron_recent'])&&is_bool($bg['detach_supported']),'worker status explicit even without installed cron');

$j=iqia_pdf_job_create($db,1,11,101,$msg4,str_repeat('9',32),$p4,$spec4,true);
$called=0;$j=iqia_background_drain(function()use($db,$j,$fixture,&$called){
 return iqia_pdf_job_step($db,1,11,$j['id'],'fixture',function($key,$payload)use($fixture,&$called){
  $called++;
  if(isset($payload['tools']))return $fixture('Evidencia independiente',[['type'=>'url_citation','url'=>'https://example.org/worker','title'=>'Worker']]);
  if(($payload['text']['format']['name']??'')==='research_assessment')return $fixture(json_encode(['decision'=>'finish','next_subject'=>'','limitations'=>'']));
  return $fixture('Trabajo terminado sin navegador.');
 });
});
ok($j['status']==='completed'&&$called===3&&str_contains($j['result_text'],'sin navegador'),'full durable job completes via one server drain');

$bgLock=iqia_background_lock(1,11,$j['id'],'pdf');
$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$bgLock]);ok((int)$q->fetchColumn()===1,'fixture acquires job worker lock');
try{ok(iqia_background_job_health($db,1,11,$j['id'],'pdf')['job_worker_active'],'job worker active separately from cron heartbeat');}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$bgLock]);}
ok(!iqia_background_job_health($db,1,11,$j['id'],'pdf')['job_worker_active'],'job worker released');

$j=iqia_pdf_job_create($db,1,11,101,$msg4,str_repeat('8',32),$p4,$spec4,true);
$recoverId=$j['id'];$calls=0;$waited=0;
$j=iqia_background_drain(function()use($db,$recoverId,$fixture,&$calls){
    return iqia_pdf_job_step($db,1,11,$recoverId,'fixture',function($key,$payload)use($fixture,&$calls){
        if(++$calls===1)throw new RuntimeException('response_transport_28');
        if(isset($payload['tools']))return $fixture('Evidencia recuperada',[['type'=>'url_citation','url'=>'https://example.org/recovered','title'=>'Recovery']]);
        if(($payload['text']['format']['name']??'')==='research_assessment')return $fixture(json_encode(['decision'=>'finish','next_subject'=>'','limitations'=>'']));
        return $fixture('Investigación recuperada.');
    });
},12,240,function($n)use($db,$recoverId,&$waited){
    $waited+=$n;
    $db->prepare("UPDATE iqia_pdf_jobs SET updated_at=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 10 SECOND) WHERE id=?")->execute([$recoverId]);
});
ok($calls===4&&$waited>0&&$j['status']==='completed'&&str_contains($j['result_text'],'https://example.org/recovered'),'complete durable research recovers from timeout in one server drain');

$j=iqia_pdf_job_create($db,1,11,101,$msg4,str_repeat('7',32),$p4,$spec4,true);$orphan=$j['id'];
$j=iqia_pdf_job_step($db,1,11,$orphan,'fixture',fn()=> $fixture('Hallazgo persistido',[['type'=>'url_citation','url'=>'https://example.org/persisted','title'=>'Persisted']]));
ok($j['operation']==='assess'&&$j['sources_count']===1,'operation identifies assessment and saved evidence');
$db->prepare("UPDATE iqia_pdf_jobs SET status='running',attempts=1 WHERE id=?")->execute([$orphan]);
$j=iqia_pdf_job_step($db,1,11,$orphan,'fixture',fn()=> $fixture(json_encode(['decision'=>'finish','next_subject'=>'','limitations'=>''])));
ok($j['stage']==='design'&&$j['sources_count']===1,'orphaned read-only call recovers once without losing saved search');
$db->prepare("UPDATE iqia_pdf_jobs SET status='running',attempts=2 WHERE id=?")->execute([$orphan]);
$j=iqia_pdf_job_step($db,1,11,$orphan,'fixture',fn()=>throw new LogicException('no third charge'));
ok($j['status']==='failed'&&$j['sources_count']===1,'repeated orphan pauses and preserves evidence');

$lookup=['output'=>'text','pages'=>0,'landscape'=>false,'execution_profile'=>'lookup','research_subject'=>'Horarios de barberías públicas de Veracruz','adaptive_research'=>false];
$secretPayload=['model'=>'fixture','input'=>[['role'=>'user','content'=>'CONTEXTO_PRIVADO_FICTICIO']], 'instructions'=>'Private fixture'];
$j=iqia_pdf_job_create($db,1,11,101,'¿Qué está abierto?',str_repeat('6',32),$secretPayload,$lookup,true);
$lookupId=$j['id'];$n=0;
$j=iqia_background_drain(function()use($db,$lookupId,$fixture,&$n){
    return iqia_pdf_job_step($db,1,11,$lookupId,'fixture',function($key,$payload)use($fixture,&$n){
        $n++;ok($payload['reasoning']['effort']==='low'&&$payload['tools'][0]['search_context_size']==='low','proportionate web request');
        ok(!str_contains(json_encode($payload),'CONTEXTO_PRIVADO_FICTICIO'),'lookup transmits only public objective');
        return $fixture('Una opción local confirmada.',[['type'=>'url_citation','url'=>'https://example.org/horarios','title'=>'Horario']]);
    });
});
ok($n===1&&$j['status']==='completed'&&$j['execution_profile']==='lookup'&&str_contains($j['result_text'],'https://example.org/horarios'),'one paid execution after route, durable result with source');
$j=iqia_pdf_job_create($db,1,11,101,'¿Qué está abierto?',str_repeat('5',32),$secretPayload,$lookup,true);$lookupId=$j['id'];$n=0;
$j=iqia_background_drain(function()use($db,$lookupId,$fixture,&$n){
    return iqia_pdf_job_step($db,1,11,$lookupId,'fixture',function($key,$payload)use($fixture,&$n){
        $n++;
        if($n===1)return $fixture('No hay evidencia citada.');
        if(isset($payload['tools']))return $fixture('Fuente alternativa directa.',[['type'=>'url_citation','url'=>'https://example.org/alternative','title'=>'Alternativa']]);
        if(($payload['text']['format']['name']??'')==='research_assessment')return $fixture(json_encode(['decision'=>'finish','next_subject'=>'','limitations'=>'']));
        return $fixture('Resultado verificado tras profundizar.');
    });
});
ok($n===4&&$j['status']==='completed'&&$j['execution_profile']==='standard'&&str_contains($j['result_text'],'https://example.org/alternative'),'missing evidence escalates with persisted progress');

$lookup['no_auto_escalation']=true;
$j=iqia_pdf_job_create($db,1,11,101,'Consulta breve sin citas','20261206000000000000000000000009',$secretPayload,$lookup,true);$i=$j['id'];$n=0;
$j=iqia_background_drain(function()use($db,$i,$fixture,&$n){return iqia_pdf_job_step($db,1,11,$i,'fixture',function()use($fixture,&$n){$n++;return $fixture('Sin fuentes.');});});
ok($n===1&&$j['status']==='completed'&&$j['execution_profile']==='lookup','no automatic deep escalation for an ordinary lookup');
$targeted=array_replace($lookup,['execution_profile'=>'targeted','research_subject'=>'Dirección del establecimiento pendiente','adaptive_research'=>false]);
$j=iqia_pdf_job_create($db,1,11,101,'Direcciones faltantes','2026120600000000000000000000000b',$secretPayload,$targeted,true,['research'=>'Dirección conocida: calle de prueba 1','sources'=>[['title'=>'Anterior','url'=>'https://example.org/old']]]);$i=$j['id'];$n=0;
$j=iqia_background_drain(function()use($db,$i,$fixture,&$n){return iqia_pdf_job_step($db,1,11,$i,'fixture',function($k,$p)use($fixture,&$n){$n++;if(isset($p['tools'])){ok(!str_contains(json_encode($p),'CONTEXTO_PRIVADO_FICTICIO'),'targeted public call isolated');return $fixture('Calle nueva 2',[['type'=>'url_citation','title'=>'Nueva','url'=>'https://example.org/new']]);}ok(str_contains(json_encode($p),'Direcci')&&str_contains(json_encode($p),'Calle nueva 2'),'prior evidence and new fields merged');return $fixture('Dos direcciones: 1 y 2.');});});
ok($n===2&&$j['status']==='completed'&&$j['execution_profile']==='targeted'&&str_contains($j['result_text'],'https://example.org/old'),'one targeted search and private synthesis preserve both sources');
$j=iqia_pdf_job_create($db,1,11,101,'Cancelar antes de iniciar','2026120600000000000000000000000c',$secretPayload,$lookup,true);$i=$j['id'];
ok(!iqia_pdf_job_cancel($db,1,12,$i)&&!iqia_pdf_job_cancel($db,2,21,$i),'cancellation denied across tenant and owner');
ok(iqia_pdf_job_cancel($db,1,11,$i),'queued job cancelled');
$j=iqia_pdf_job_step($db,1,11,$i,'fixture',fn()=>throw new LogicException('cancelled job must not call provider'));
ok($j['status']==='cancelled'&&!iqia_pdf_job_retry($db,1,11,$i),'cancelled job never restarts or retries');
$j=iqia_pdf_job_create($db,1,11,101,'Cancelar durante síntesis','2026120600000000000000000000000d',$secretPayload,$lookup,true);$i=$j['id'];
$j=iqia_pdf_job_step($db,1,11,$i,'fixture',fn()=> $fixture('Avance previo',[['type'=>'url_citation','title'=>'Fuente','url'=>'https://example.org/stop']]));
ok($j['stage']==='design','paid evidence checkpoint before cancellation');
ok(iqia_pdf_job_cancel($db,1,11,$i),'stop before next checkpoint');
ok(iqia_pdf_job_get($db,1,11,$i)['sources_count']===1,'saved sources survive stop');
$db2=new PDO($dsn,getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$j=iqia_pdf_job_create($db,1,11,101,'Cancelar en proveedor','2026120600000000000000000000000e',$secretPayload,$targeted,true);$i=$j['id'];
$j=iqia_pdf_job_step($db,1,11,$i,'fixture',fn()=> $fixture('Hallazgo',[['type'=>'url_citation','title'=>'Fuente','url'=>'https://example.org/race']]));
$j=iqia_pdf_job_step($db,1,11,$i,'fixture',function()use($db2,$i,$fixture){ok(iqia_pdf_job_cancel($db2,1,11,$i),'concurrent cancel while provider executes');return $fixture('Resultado tardío no debe publicarse.');});
ok($j['status']==='cancelled'&&$j['sources_count']===1,'late provider answer cannot overwrite cancelled state');
