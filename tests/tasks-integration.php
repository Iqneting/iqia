<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../task-engine.php';
$dsn=getenv('IQIA_TEST_DSN');
if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Only iqia_test is allowed');
$db=new PDO($dsn,getenv('IQIA_TEST_USER')?:'iqia_test',getenv('IQIA_TEST_PASSWORD')?:'iqia_test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong database');
// Run after learning-integration.php, which creates isolated tenants and users.
$db->exec('DROP TABLE IF EXISTS iqia_tasks');iqia_tasks_schema($db);
function checkTask(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$id=iqia_task_create($db,1,11,'Investiga el mercado de software.','00000000000000000000000000000001',[],false);
checkTask($id>0,'task persisted');
checkTask(iqia_task_create($db,1,11,'Investiga el mercado de software.','00000000000000000000000000000001',[],false)===$id,'idempotent creation');
checkTask(iqia_task_get($db,2,21,$id)===null&&iqia_task_get($db,1,12,$id)===null,'task tenant and user isolation');
checkTask(!iqia_task_cancel($db,2,21,$id)&&!iqia_task_retry($db,1,12,$id),'unauthorized task writes rejected');
$provider=static function($key,$payload,$stage){
    $in=json_decode($payload['input'],true);
    if($stage==='execute')checkTask($in['plan']==='Plan de prueba','execute receives saved plan');
    if($stage==='review')checkTask($in['draft']==='Borrador de prueba','review receives saved draft');
    $body=['plan'=>'Plan de prueba','execute'=>'Borrador de prueba','review'=>'Resultado final'][$stage];
    $part=['type'=>'output_text','text'=>$body];
    if($stage==='execute')$part['annotations']=[['type'=>'url_citation','url'=>'https://example.com/research','title'=>'Fuente de prueba']];
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[$part]]]];
};
$t=iqia_task_step($db,1,11,$id,'unused','fixture',$provider);
checkTask($t['stage']==='execute'&&$t['status']==='queued'&&$t['plan']==='Plan de prueba','planning checkpoint');
$t=iqia_task_step($db,1,11,$id,'unused','fixture',$provider);
checkTask($t['stage']==='review'&&$t['status']==='queued','execution checkpoint');
$t=iqia_task_step($db,1,11,$id,'unused','fixture',$provider);
checkTask($t['stage']==='done'&&$t['status']==='completed'&&strpos($t['result'],'Resultado final')===0,'verified output persisted');
checkTask(strpos($t['result'],'https://example.com/research')!==false,'source annotations retained');
checkTask(iqia_task_step($db,1,11,$id,'unused','fixture',fn()=>throw new RuntimeException('unexpected'))['status']==='completed','completed task not executed again');
$id2=iqia_task_create($db,1,11,'Prueba de recuperación','00000000000000000000000000000002',[],false);
iqia_task_step($db,1,11,$id2,'unused','fixture',$provider);
for($i=0;$i<3;$i++)iqia_task_step($db,1,11,$id2,'unused','fixture',fn()=>throw new RuntimeException('simulated failure'));
$t=iqia_task_get($db,1,11,$id2);
checkTask($t['status']==='failed'&&$t['stage']==='execute'&&$t['attempts']==3,'bounded retries keep checkpoint');
checkTask(iqia_task_retry($db,1,11,$id2),'manual retry');
$t=iqia_task_step($db,1,11,$id2,'unused','fixture',$provider);
checkTask($t['stage']==='review'&&$t['attempts']==0,'retry resumes stage not whole task');
checkTask(iqia_task_cancel($db,1,11,$id2),'cancel task');
checkTask(iqia_task_step($db,1,11,$id2,'unused','fixture',$provider)['status']==='cancelled','cancelled task not executed');
$id3=iqia_task_create($db,1,11,'Prueba de cancelación en curso','00000000000000000000000000000003',[],false);
$t=iqia_task_step($db,1,11,$id3,'unused','fixture',function()use($db,$id3,$provider){iqia_task_cancel($db,1,11,$id3);return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Resultado tardío']]]]];});
checkTask($t['status']==='cancelled'&&$t['plan']===null,'late result cannot overwrite cancellation');
$id4=iqia_task_create($db,1,11,'Revisar presupuesto interno','00000000000000000000000000000004',[['role'=>'user','content'=>'Presupuesto Faro: 15000.']]);
$t=iqia_task_step($db,1,11,$id4,'unused','fixture',function($key,$payload,$stage){$in=json_decode($payload['input'],true);checkTask(($in['context']['recent'][0]['content']??'')==='Presupuesto Faro: 15000.','conversation context retained');throw new RuntimeException('response_http_429:insufficient_quota');});
checkTask($t['status']==='failed'&&$t['attempts']===1,'quota failure stops without repeated paid attempts');
echo "All MariaDB task integration checks passed.\n";

$id5=iqia_task_create($db,1,11,'Me proponen una alianza con un negocio público. Resuelve si conviene.','00000000000000000000000000000005',[['role'=>'user','content'=>'Dato privado interno de prueba']]);
$steps=[];$p5=static function($k,$p,$stage)use(&$steps){
    $steps[]=$stage;$a=[];
    if($stage==='route')$body=json_encode(['external'=>true,'subject'=>'Negocio público de prueba México','clarify'=>false,'mode'=>'decision','review'=>true,'execution_profile'=>'deep']);
    elseif($stage==='research'){checkTask(!str_contains(json_encode($p),'Dato privado interno de prueba'),'task research omits private context');$body='Evidencia pública';$a=[['type'=>'url_citation','url'=>'https://example.org/public','title'=>'Fuente pública']];}
    elseif($stage==='assess'){$body=json_encode(['decision'=>'blocked','next_subject'=>'','limitations'=>'Identidad no confirmada']);}
    else{$body=$stage==='plan'?'Plan adaptativo':($stage==='execute'?'Borrador con evidencia':'Resultado revisado');if($stage==='execute')checkTask(!isset($p['tools'])&&str_contains($p['input'],'Evidencia pública'),'task synthesis uses saved evidence without another search');}
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$body,'annotations'=>$a]]]]];
};
for($i=0;$i<6;$i++)$t=iqia_task_step($db,1,11,$id5,'fixture','fixture',$p5);
checkTask($steps===['plan','route','research','assess','execute','review']&&$t['status']==='completed','new task uses shared autonomous checkpoints');
checkTask(str_contains($t['result'],'Identidad no confirmada')&&str_contains($t['result'],'https://example.org/public'),'task keeps citations and limits');

require_once __DIR__.'/../background-worker.php';
$id6=iqia_task_create($db,1,11,'Prueba de demora temporal','00000000000000000000000000000006');
$calls=0;$waited=0;
$t=iqia_background_drain(function()use($db,$id6,&$calls){
    return iqia_task_step($db,1,11,$id6,'fixture','fixture',function()use(&$calls){
        if(++$calls===1)throw new RuntimeException('response_transport_28');
        return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Plan conservado']]]]];
    });
},2,240,function($n)use($db,$id6,&$waited){
    $waited+=$n;
    $db->prepare("UPDATE iqia_tasks SET updated_at=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 10 SECOND) WHERE id=?")->execute([$id6]);
});
checkTask($calls===2&&$waited>0&&$t['stage']==='execute'&&$t['status']==='queued','adaptive task recovers temporary failure within same drain');

$id7=iqia_task_create($db,1,11,'Prueba de caída de trabajador','00000000000000000000000000000007');
$db->prepare("UPDATE iqia_tasks SET status='running',attempts=1 WHERE id=?")->execute([$id7]);
$t=iqia_task_step($db,1,11,$id7,'fixture','fixture',fn()=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Plan recuperado']]]]]);
checkTask($t['stage']==='execute'&&$t['status']==='queued','adaptive read-only task recovers one lost worker');
$db->prepare("UPDATE iqia_tasks SET status='running',attempts=2 WHERE id=?")->execute([$id7]);
$t=iqia_task_step($db,1,11,$id7,'fixture','fixture',fn()=>throw new LogicException('no third charge'));
checkTask($t['status']==='failed'&&$t['plan']==='Plan recuperado','repeated crash pauses with checkpoint intact');

$id8=iqia_task_create($db,1,11,'Localiza el domicilio público de prueba','00000000000000000000000000000008');
$steps=[];$target=static function($k,$p,$stage)use(&$steps){
    $steps[]=$stage;$a=[];
    if($stage==='route')$body=json_encode(['external'=>true,'subject'=>'Domicilio de comercio de prueba México','clarify'=>false,'mode'=>'quick','review'=>false,'execution_profile'=>'lookup']);
    elseif($stage==='research'){$body='Domicilio comprobado';$a=[['type'=>'url_citation','url'=>'https://example.org/address','title'=>'Domicilio']];}
    else $body=$stage==='plan'?'Plan':($stage==='execute'?'Domicilio con evidencia':'Resultado revisado');
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$body,'annotations'=>$a]]]]];
};
for($i=0;$i<5;$i++)$t=iqia_task_step($db,1,11,$id8,'fixture','fixture',$target);
checkTask($steps===['plan','route','research','execute','review']&&$t['status']==='completed','task public lookup avoids redundant assessment');

// Same delegated objective, same provider responses, with and without the chat checkpoint.
$objective='Localiza el domicilio público de prueba';
$plan=['semantic'=>true,'delivery'=>'background','background_authority'=>'current_user',
       'task_objective'=>$objective,'external'=>true,'subject'=>'Domicilio de comercio de prueba México','execution_profile'=>'lookup'];
foreach(['original'=>null,'optimized'=>$plan] as $variant=>$checkpoint){
    $steps=[];
    $tokens=['input'=>0,'output'=>0];
    $meter=function($key,$payload,$stage)use($target,&$tokens){
        $reply=$target($key,$payload,$stage);
        // Deterministic simulated token accounting. Includes schema and instructions.
        $tokens['input']+=(int)ceil(strlen(json_encode($payload,JSON_UNESCAPED_UNICODE))/4);
        $tokens['output']+=(int)ceil(strlen(iqia_result_text($reply))/4);
        return $reply;
    };
    $job=iqia_task_create($db,1,11,$objective,bin2hex(random_bytes(16)),[],true,'',[],$checkpoint);
    for($i=0;$i<8;$i++){
        $result=iqia_task_step($db,1,11,$job,'fixture','fixture',$meter);
        if($result['status']==='completed')break;
    }
    checkTask($result['status']==='completed'&&str_contains($result['result'],'https://example.org/address'),'economic fixture completed '.$variant);
    $report[$variant]=['steps'=>$steps,'tokens'=>$tokens,'result'=>$result['result']];
}
checkTask($report['original']['result']===$report['optimized']['result'] &&
    $report['original']['steps']===['plan','route','research','execute','review'] &&
    $report['optimized']['steps']===['plan','research','execute','review'] &&
    $report['optimized']['tokens']['input']<$report['original']['tokens']['input'],'same reviewed output and evidence with one fewer paid operation');
echo 'ECONOMY_FIXTURE '.json_encode($report,JSON_UNESCAPED_UNICODE).PHP_EOL;
