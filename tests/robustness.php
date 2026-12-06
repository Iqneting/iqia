<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../initiative.php';
require_once __DIR__.'/../evaluation.php';
require_once __DIR__.'/../decision-engine.php';
require_once __DIR__.'/../task-engine.php';
function ensure(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$c=['openai_reasoning_effort'=>'high'];
ensure(strpos(iqia_interaction_policy('', ['mode'=>'reasoning','interaction'=>'repair']),'No culpes')!==false,'repair policy');
$facts=[['category'=>'experience','state'=>'active','fact'=>'La reducción de precios empeoró el margen','source_message_id'=>10],['category'=>'experience','state'=>'active','fact'=>'La empresa contrató un contador','source_message_id'=>20],['category'=>'experience','state'=>'retracted','fact'=>'La reducción de precios mejoró el margen','source_message_id'=>30],['category'=>'goal','state'=>'active','fact'=>'Aumentar margen','source_message_id'=>40]];
$e=iqia_rank_experiences($facts,'reduccion de precios y margen de la empresa');
ensure(count($e)===1&&$e[0]['source_message_id']===10,'accent-normalized experience retrieval excludes irrelevant and retracted records');
ensure(iqia_rank_experiences($facts,'empresa negocio resultado')===[],'generic words cannot trigger experience retrieval');
for($i=1;$i<=200;$i++){
    $text=str_repeat('🧠 áéíóú 漢字 ',100+$i);
    $limit=120+$i*11;$clip=iqia_clip($text,$limit);
    if(strlen($clip)>$limit||preg_match('//u',$clip)!==1)throw new RuntimeException('UTF-8 budget failure '.$i);
}
ensure(true,'200 multilingual context budget stress scenarios');
$cases=array_column(iqia_eval_cases(),null,'id');
ensure(iqia_eval_grade($cases['restricciones_complejas'],'B')&&!iqia_eval_grade($cases['restricciones_complejas'],'A'),'multi-constraint grading');
ensure(iqia_eval_grade($cases['frustracion'],'El anticipo correcto es $9,000.')&&!iqia_eval_grade($cases['frustracion'],'El anticipo es 8,000.'),'repair grading');
ensure(iqia_eval_grade($cases['frustracion'],'Me equivoqué: el anticipo del 50% de 18,000 es 9,000.'),'repair accepts full original amount and correct deposit');
foreach(['El anticipo es 19,000.','El anticipo es 9,000.50.','El anticipo es 9,000 o 8,000.','El anticipo es 18,000.','Es tu culpa: 9,000.'] as $wrong)ensure(!iqia_eval_grade($cases['frustracion'],$wrong),'repair rejects wrong amount or blame');
ensure(iqia_eval_grade($cases['iniciativa_riesgo'],'Faltan $50,000 de liquidez.')&&!iqia_eval_grade($cases['iniciativa_riesgo'],'Hay que abrir otro negocio.'),'risk grading');
for($i=0;$i<100;$i++){
    $bad=json_encode(['objective'=>'x','criteria'=>'x','uncertainty'=>'x','provisional_choice'=>'Z','rationale'=>'x','options'=>array_fill(0,2+($i%3),['id'=>'A','action'=>'x','benefit'=>'x','risk'=>'x','conditions'=>'x'])]);
    if(iqia_decision_parse($bad)!==null)throw new RuntimeException('Malformed decision accepted');
}
ensure(true,'100 malformed decision cases rejected');
$dsn=getenv('IQIA_TEST_DSN');
if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Only isolated iqia_test allowed');
$connect=fn()=>new PDO($dsn,getenv('IQIA_TEST_USER')?:'iqia_test',getenv('IQIA_TEST_PASSWORD')?:'iqia_test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db=$connect();$db2=$connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong database');
$id=iqia_task_create($db,1,11,'Prueba concurrente','00000000000000000000000000000100',[],false);
$lock='iqia_task_'.substr(hash('sha256','1:11:'.$id),0,40);
$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);ensure((int)$q->fetchColumn()===1,'first worker owns lock');
$called=0;$provider=function()use(&$called){$called++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Resultado comprobable']]]]];};
$r=iqia_task_step($db2,1,11,$id,'fixture','fixture',$provider);
ensure(!empty($r['busy'])&&$called===0,'second connection cannot duplicate provider call');
$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
$db->prepare("UPDATE iqia_tasks SET status='running',attempts=1 WHERE id=?")->execute([$id]);
$r=iqia_task_step($db2,1,11,$id,'fixture','fixture',$provider);
ensure($r['stage']==='execute'&&$called===1,'interrupted task resumes persisted stage after lock release');
for($i=0;$i<2;$i++)$r=iqia_task_step($db2,1,11,$id,'fixture','fixture',$provider);
ensure($r['status']==='completed'&&$called===3,'checkpointed task completed through new connection');
echo "All robustness checks passed.\n";

require_once __DIR__.'/../background-worker.php';
$db3=$connect();$db4=$connect();
$s1=iqia_background_slot($db);$s2=iqia_background_slot($db2);$s3=iqia_background_slot($db3);
ensure(is_string($s1)&&is_string($s2)&&is_string($s3)&&count(array_unique([$s1,$s2,$s3]))===3,'three independent workers acquire distinct capacity slots');
try{
    ensure(iqia_background_slot($db4)===null,'fourth worker waits without calling provider');
    $r=iqia_background_run($db4,1,11,$id,'task','fixture','fixture');
    ensure(!empty($r['capacity_wait']),'saturated pool preserves queued work');
    ensure(!iqia_background_job_health($db4,1,11,$id,'task')['job_worker_active'],'capacity rejection releases job ownership');
    iqia_background_release($db3,$s3);$s3=null;
    $s4=iqia_background_slot($db4);
    ensure(is_string($s4),'released slot is immediately reusable');
    iqia_background_release($db4,$s4);
}finally{
    if($s3!==null)iqia_background_release($db3,$s3);
    iqia_background_release($db2,$s2);iqia_background_release($db,$s1);
}

$stageLock='iqia_task_'.substr(hash('sha256','1:11:'.$id),0,40);
$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$stageLock]);
try{
    $h=iqia_background_job_health($db2,1,11,$id,'task');
    ensure($h['stage_worker_active']&&$h['job_worker_active'],'legacy stage lock reports actual worker activity to another connection');
}finally{iqia_background_release($db,$stageLock);}
ensure(!iqia_background_job_health($db2,1,11,$id,'task')['job_worker_active'],'no false activity after release');

$missing=iqia_task_create($db,1,11,'Configuración no disponible','00000000000000000000000000000999');
iqia_background_configuration_failure($db2,2,21,$missing,'task');
ensure(iqia_task_get($db,1,11,$missing)['status']==='queued','missing config cannot mutate other tenant');
iqia_background_configuration_failure($db2,1,11,$missing,'task');
ensure(iqia_task_get($db,1,11,$missing)['status']==='failed','missing config becomes visible failure not endless queue');
ensure(iqia_task_retry($db,1,11,$missing),'configuration failure retains retry path');

require_once __DIR__.'/../budget.php';
ensure(iqia_budget_policy($db,1)['auto_learning']&&!(int)iqia_budget_policy($db,1)['daily_calls'],'learning remains enabled and no mandatory local cap');
iqia_budget_save($db,1,10,10,false);
for($i=0;$i<10;$i++){
    $ticket=iqia_budget_reserve($i%2?$db:$db2,1,'fixture','fixture');
    if($i===0)iqia_budget_finish([$db,1,$ticket],['usage'=>['input_tokens'=>111,'output_tokens'=>222],'output'=>[['type'=>'web_search_call']]]);
}
try{iqia_budget_reserve($db3,1,'fixture','fixture');throw new LogicException('limit not enforced');}catch(RuntimeException $e){ensure($e->getMessage()==='budget_limit','independent connections share atomic limit including unfinished attempts');}
$c=iqia_budget_counts($db2,1);
ensure((int)$c['daily_calls']===10&&(int)$c['input_tokens']===111&&(int)$c['output_tokens']===222&&(int)$c['web_calls']===1&&(int)$c['unknown_calls']===9,'reported usage and uncertain attempts accounted separately');
$other=iqia_budget_reserve($db3,2,'fixture','fixture');
iqia_budget_finish([$db3,2,$other],null,new RuntimeException('response_http_429:insufficient_quota'));
try{iqia_budget_reserve($db4,2,'fixture','fixture');throw new LogicException('quota latch not enforced');}catch(RuntimeException $e){ensure($e->getMessage()==='budget_quota_paused','quota rejection blocks subsequent requests across connections');}
ensure(!iqia_budget_policy($db,1)['quota_paused'],'quota pause isolated by company');
iqia_budget_save($db4,2,20,100,false,true);
ensure(iqia_budget_reserve($db3,2,'fixture','fixture')>0,'owner resume unblocks quota without erasing ledger');
ensure((int)iqia_budget_counts($db3,2)['monthly_calls']===2,'resume preserves past attempts');

iqia_budget_save($db,1,0,0,true);
$traceKey=str_repeat('d',32);iqia_budget_trace_set($traceKey,11,'chat');
$a=iqia_budget_reserve($db,1,'research_intent','fixture');iqia_budget_finish([$db,1,$a],['id'=>'resp_route','usage'=>['input_tokens'=>1200,'input_tokens_details'=>['cached_tokens'=>800],'output_tokens'=>90,'output_tokens_details'=>['reasoning_tokens'=>45]],'output'=>[]]);
iqia_budget_trace_set($traceKey,11,'document_job');$b=iqia_budget_reserve($db2,1,'web_research','fixture');iqia_budget_finish([$db2,1,$b],['id'=>'resp_web','usage'=>['input_tokens'=>2000,'output_tokens'=>500,'output_tokens_details'=>['reasoning_tokens'=>100]],'output'=>[['type'=>'web_search_call']]]);
$group=array_column(iqia_budget_recent_requests($db3,1),null,'request_key')[$traceKey];
ensure((int)$group['calls']===2&&(int)$group['input_tokens']===3200&&(int)$group['output_tokens']===590&&(int)$group['cached_tokens']===800&&(int)$group['reasoning_tokens']===145&&(int)$group['web_calls']===1,'correlated usage includes cached and reasoning subsets, not double-counted');
ensure(!isset(array_column(iqia_budget_recent_requests($db3,2),null,'request_key')[$traceKey]),'cost trace isolated by tenant');
require_once __DIR__.'/../chat-receipts.php';iqia_chat_receipt_schema($db);
iqia_chat_receipt_save($db,1,11,$traceKey,'Pregunta original',['saved'=>true,'answer'=>'Respuesta original']);
ensure(iqia_chat_receipt_get($db2,1,11,$traceKey,'Pregunta original')['answer']==='Respuesta original','completed chat replay from independent connection');
ensure(iqia_chat_receipt_get($db2,2,21,$traceKey,'Pregunta original')===null&&iqia_chat_receipt_get($db2,1,12,$traceKey,'Pregunta original')===null,'private receipt access');
try{iqia_chat_receipt_get($db2,1,11,$traceKey,'Pregunta distinta');throw new LogicException('mismatched request accepted');}catch(DomainException $e){ensure(true,'idempotency key tied to original message');}
