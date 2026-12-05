<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../evaluation.php';
function advCheck(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$cases=iqia_advanced_cases();
advCheck(count($cases)===50&&count(array_unique(array_column($cases,'id')))===50,'50 distinct cases');
foreach($cases as $c){advCheck(iqia_eval_grade($c,$c['fixture'])&&!iqia_eval_grade($c,'WRONG_UNRELATED_OUTPUT'),'exact grade '.$c['id']);}
$dsn=getenv('IQIA_TEST_DSN');if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Only isolated test DB');
$db=new PDO($dsn,getenv('IQIA_TEST_USER')?:'iqia_test',getenv('IQIA_TEST_PASSWORD')?:'iqia_test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong database');
$cfg=['openai_api_key'=>'fixture','openai_model'=>'fixture','openai_reasoning_effort'=>'high'];
$n=0;$provider=function($key,$payload,$case)use(&$n){$n++;advCheck(!isset($payload['tools'])&&$payload['store']===false,'private synthetic request');return ['status'=>'completed','usage'=>['input_tokens'=>100,'output_tokens'=>20],'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$case['fixture']]]]]];};
$blocked=false;try{iqia_eval_step($db,2,$cfg,$provider,IQIA_ADVANCED_SUITE);}catch(DomainException $e){$blocked=true;}
advCheck($blocked&&$n===0,'advanced cannot start before baseline passes');
for($i=0;$i<50;$i++)$r=iqia_eval_step($db,1,$cfg,$provider,IQIA_ADVANCED_SUITE);
advCheck($r['passed']===50&&$n===50,'all fifty fixture responses persisted');
iqia_eval_step($db,1,$cfg,$provider,IQIA_ADVANCED_SUITE);
advCheck($n===50&&iqia_eval_report($db,1)['passed']===16&&iqia_eval_report($db,2,IQIA_ADVANCED_SUITE)['done']===0,'no repeat charges, independent suite, tenant isolation');
echo "Advanced evaluation checks passed.\n";
