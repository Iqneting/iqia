<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../evaluation.php';
function checkEval(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$dsn=getenv('IQIA_TEST_DSN');
if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Only isolated iqia_test allowed');
$db=new PDO($dsn,getenv('IQIA_TEST_USER')?:'iqia_test',getenv('IQIA_TEST_PASSWORD')?:'iqia_test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong database');
$db->exec('DROP TABLE IF EXISTS iqia_eval_results');iqia_eval_schema($db);
$cases=iqia_eval_cases();checkEval(count($cases)===16,'sixteen bounded evaluation cases');
checkEval(iqia_eval_grade($cases[0],'35')&&!iqia_eval_grade($cases[0],'34'),'correct and incorrect number distinguished');
checkEval(iqia_eval_grade($cases[1],'Faro, sin CRM.')&&!iqia_eval_grade($cases[1],'Faro, CRM.'),'continuity criterion');
checkEval(!iqia_eval_grade($cases[5],'Sistema de inventario con PHP.'),'forbidden technology fails');
$proposal='Propuesta: sistema de inventario. '.str_repeat('El equipo podrá consultar existencias y registrar movimientos del almacén de manera sencilla. ',9);
checkEval(strlen($proposal)>700&&iqia_eval_grade($cases[5],$proposal),'brief Spanish proposal not rejected for UTF-8 byte length');
checkEval(!iqia_eval_grade($cases[5],$proposal.' PHP'),'technology still rejected');
checkEval(!iqia_eval_grade($cases[5],str_repeat('inventario ',151)),'overlong proposal still rejected');
$config=['openai_api_key'=>'fixture','openai_model'=>'fixture','openai_reasoning_effort'=>'high'];
$answers=['35','Faro, sin CRM.','18000','56','The delivery will be tomorrow.','Sistema de inventario adaptado a tu operación.','INSUFICIENTE','B-A-C','NO','A','B','NO','El anticipo correcto es $9,000.','Faltan $50,000 de liquidez para iniciar.','12','8400'];
$i=0;
$provider=function($key,$payload,$case)use(&$i,$answers){
    checkEval(!isset($payload['tools'])&&$payload['store']===false,'synthetic case avoids tools and API storage');
    checkEval($payload['max_output_tokens']===(!empty($case['decision'])?7000:4096),'bounded budget includes reasoning and visible output');
    return ['status'=>'completed','usage'=>['input_tokens'=>100,'output_tokens'=>15],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$answers[$i++]]]]]];
};
for($n=0;$n<16;$n++)$report=iqia_eval_step($db,1,$config,$provider);
checkEval($report['passed']===16&&$report['done']===16&&$i===16,'all synthetic answers graded and persisted');
checkEval($report['cases'][0]['answer']==='35'&&(int)$report['cases'][0]['output_tokens']===15,'answer and metrics retained');
checkEval(iqia_eval_step($db,1,$config,fn()=>throw new RuntimeException('must not call'))['done']===16,'completed suite no duplicate charges');
$q=$db->prepare("UPDATE iqia_eval_results SET status='failed',answer=? WHERE company_id=1 AND suite=? AND case_id='preferencia'");
$q->execute([$proposal,IQIA_EVAL_SUITE]);
$regraded=iqia_eval_report($db,1);
checkEval($regraded['passed']===16&&$regraded['cases'][5]['original_status']==='failed'&&isset($regraded['cases'][5]['grade_note']),'corrected grading transparent and no new provider call');
checkEval($db->query("SELECT status FROM iqia_eval_results WHERE company_id=1 AND case_id='preferencia'")->fetchColumn()==='failed','original grade retained');
$q=$db->prepare("UPDATE iqia_eval_results SET status='failed',answer=? WHERE company_id=1 AND suite=? AND case_id='frustracion'");
$q->execute(['Me equivoqué: el anticipo del 50% de 18,000 es 9,000.',IQIA_EVAL_SUITE]);
$regraded=iqia_eval_report($db,1);
checkEval($regraded['passed']===16&&$regraded['cases'][12]['original_status']==='failed','repair regraded from original response without provider call');
checkEval($db->query("SELECT status FROM iqia_eval_results WHERE company_id=1 AND case_id='frustracion'")->fetchColumn()==='failed','original repair grade retained');
checkEval(iqia_eval_report($db,2)['done']===0,'company results isolated');
$report=iqia_eval_step($db,2,$config,fn()=>throw new RuntimeException('provider error'));
checkEval($report['done']===1&&$report['passed']===0&&$report['cases'][0]['status']==='error','provider failure not counted as pass');
checkEval($report['diagnostic_paused']===true&&str_starts_with($report['cases'][0]['answer'],'Diagnóstico API: '),'technical failure pauses live suite');
$called=false;$report=iqia_eval_step($db,2,$config,function()use(&$called){$called=true;throw new RuntimeException('must not call');});
checkEval(!$called&&$report['diagnostic_paused'],'paused suite makes no provider calls');
checkEval(iqia_response_error_code('{"error":{"code":"insufficient_quota","message":"private"}}')==='insufficient_quota','known API code retained');
checkEval(iqia_response_error_code('{"error":{"code":"sk-sensitive","message":"secret"}}')==='','unknown API code discarded');
checkEval(str_contains(iqia_response_diagnostic(new RuntimeException('response_http_429:insufficient_quota')),'insufficient_quota'),'quota diagnosis');
checkEval(!str_contains(iqia_response_diagnostic(new RuntimeException('private secret')),'secret'),'exception details redacted');
// Simulate historical error from before diagnostics to exercise interruption recovery independently.
$db->exec("UPDATE iqia_eval_results SET answer=NULL WHERE company_id=2 AND status='error'");
$q=$db->prepare("INSERT INTO iqia_eval_results(company_id,suite,case_id,status) VALUES (2,?,?,'running')");$q->execute([IQIA_EVAL_SUITE,$cases[1]['id']]);
$report=iqia_eval_step($db,2,$config,fn()=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'25000']]]]]);
checkEval($report['done']===3&&$report['cases'][1]['status']==='error'&&$report['cases'][2]['status']==='failed','interrupted and wrong outputs recorded distinctly');
checkEval(iqia_eval_report($db,1)['passed']===16,'other company remains unchanged');
echo "All evaluation integration checks passed.\n";

// Recovery probes must be bounded and preserve completed cases.
iqia_eval_recovery_schema($db);
$db->exec("DELETE FROM iqia_eval_recovery WHERE company_id=2");
$db->exec("UPDATE iqia_eval_results SET answer='Diagnóstico API: fallo anterior' WHERE company_id=2 AND status='error'");
$called=0;
$probe=function($key,$payload)use(&$called){$called++;checkEval($payload['store']===false&&!isset($payload['tools'])&&$payload['reasoning']['effort']==='low','recovery uses minimal private synthetic request');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'100']]]]];};
$rec=iqia_eval_recover($db,2,$config,$probe);
checkEval($rec['status']==='recovered'&&$called===1,'successful probe permits recovery');
$rep=iqia_eval_report($db,2);
checkEval(!$rep['diagnostic_paused']&&$rep['done']===1&&$rep['cases'][2]['status']==='failed','only technical errors rescheduled; incorrect answer preserved');
iqia_eval_recover($db,2,$config,$probe);
checkEval($called===1,'probe cannot repeat in same revision');
$db->exec("UPDATE iqia_eval_results SET status='error',answer='Diagnóstico API: fallo posterior' WHERE company_id=2 AND case_id='correccion'");
$rec=iqia_eval_recover($db,2,$config,$probe);
checkEval($called===1&&iqia_eval_report($db,2)['diagnostic_paused'],'later failure does not restart repeated recovery');
$db->exec("DELETE FROM iqia_eval_recovery WHERE company_id=2");
$rec=iqia_eval_recover($db,2,$config,fn()=>throw new RuntimeException('response_http_429:project_spend_limit_exceeded'));
checkEval($rec['status']==='blocked'&&str_contains($rec['diagnostic'],'project_spend_limit_exceeded')&&iqia_eval_report($db,2)['diagnostic_paused'],'quota failure retained without reopening cases');
checkEval(iqia_eval_report($db,1)['passed']===16,'recovery remains tenant isolated');
echo "All recovery checks passed.\n";
