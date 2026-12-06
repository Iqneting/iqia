<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../decision-engine.php';
require_once __DIR__.'/../orchestrator.php';
function checkDecision(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$c=['openai_reasoning_effort'=>'high'];
checkDecision(iqia_core_apply_plan(iqia_route('',$c),['mode'=>'decision'],$c)['decision'],'short consequential decision');
checkDecision(iqia_core_apply_plan(iqia_route('',$c),['mode'=>'decision'],$c)['decision'],'strategic question');
checkDecision(!iqia_core_apply_plan(iqia_route('',$c),['mode'=>'quick'],$c)['decision'],'no extra calls for greetings');
checkDecision(!iqia_core_apply_plan(iqia_route('',$c),['mode'=>'edit'],$c)['decision'],'no extra calls for translation');
checkDecision(iqia_route('Decide entre dos opciones sin internet',$c)['tools']===[],'no web restriction');
$fixture=['objective'=>'Mejorar rentabilidad','criteria'=>'Margen y flujo','uncertainty'=>'Falta conocer demanda','provisional_choice'=>'A','rationale'=>'Menor riesgo inicial','options'=>[['id'=>'A','action'=>'Mantener precios','benefit'=>'Conserva margen','risk'=>'Menos volumen','conditions'=>'Medir conversiones'],['id'=>'B','action'=>'Descuento limitado','benefit'=>'Prueba demanda','risk'=>'Reduce margen','conditions'=>'Definir límite']]];
checkDecision(iqia_decision_parse(json_encode($fixture))!==null,'valid alternatives');
$bad=$fixture;$bad['options'][1]['id']='A';
checkDecision(iqia_decision_parse(json_encode($bad))===null,'duplicate IDs rejected');
$bad=$fixture;$bad['provisional_choice']='C';
checkDecision(iqia_decision_parse(json_encode($bad))===null,'choice must correspond to candidate');
checkDecision(iqia_decision_parse('not JSON')===null,'malformed analysis rejected');
function decisionResult(string $s): array{return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$s]]]]];}
$p=['model'=>'fixture','instructions'=>'Base','input'=>[['role'=>'user','content'=>'Compara opciones.']],'max_output_tokens'=>12000,'store'=>false,'tools'=>[['type'=>'web_search']]];
$n=0;$events=[];
$r=iqia_decision_response('fixture',$p,function($d)use(&$events){$events[]=$d;},function($k,$payload,$emit,$timeout)use(&$n,$fixture){
    $n++;
    if($n===1){checkDecision(isset($payload['tools'])&&$payload['max_output_tokens']===7000,'bounded first pass');checkDecision(($payload['text']['format']['strict']??false)===true&&$payload['text']['format']['type']==='json_schema','structured machine-facing first pass');return decisionResult(json_encode($fixture));}
    checkDecision(!isset($payload['tools']),'no duplicate research');checkDecision(!isset($payload['text']['format']),'final output not constrained to internal JSON');
    checkDecision(count($payload['input'])===3,'review sees original and alternatives');
    return decisionResult('Recomiendo una prueba controlada de la opción B.');
});
checkDecision($n===2&&$r['_iqia_decision_status']==='compared','two actual provider calls');
checkDecision(strpos(iqia_result_text($r),'opción B')!==false,'review can overturn provisional choice');
checkDecision(count($events)===2,'stage events emitted');
$n=0;$r=iqia_decision_response('fixture',$p,null,function()use(&$n,$fixture){if(++$n===1)return decisionResult(json_encode($fixture));throw new RuntimeException('simulated');});
checkDecision($r['_iqia_decision_status']==='provisional'&&$r['_iqia_review_failed']&&strpos(iqia_result_text($r),'Recomendación provisional')!==false,'failed review returns clearly provisional alternatives');
$n=0;$r=iqia_decision_response('fixture',$p,null,function()use(&$n){if(++$n===1)throw new RuntimeException('simulated');return decisionResult('Respuesta directa.');});
checkDecision($n===2&&$r['_iqia_decision_status']==='single_pass','bounded fallback on provider failure');
// Quota/auth errors must not cause a second paid request.
foreach(['response_http_429:insufficient_quota','response_http_401:invalid_api_key','response_http_200:insufficient_quota'] as $error){
    $n=0;$caught=false;
    try{iqia_decision_response('fixture',$p,null,function()use(&$n,$error){$n++;throw new RuntimeException($error);});}
    catch(RuntimeException $e){$caught=$e->getMessage()===$error;}
    checkDecision($caught&&$n===1,'terminal provider error preserved without retry');
}
$n=0;$caught=false;
try{iqia_decision_response('fixture',$p,null,function()use(&$n,$fixture){if(++$n===1)return decisionResult(json_encode($fixture));throw new RuntimeException('response_http_429:insufficient_quota');},true);}
catch(RuntimeException $e){$caught=$e->getMessage()==='response_http_429:insufficient_quota';}
checkDecision($caught&&$n===2,'strict evaluation preserves review API diagnosis');
$n=0;$caught=false;
try{iqia_decision_response('fixture',$p,null,function()use(&$n){$n++;return decisionResult('invalid JSON');},true);}
catch(RuntimeException $e){$caught=$e->getMessage()==='decision_comparison_not_completed';}
checkDecision($caught&&$n===1,'strict comparison cannot pass a malformed first stage or spend a second request');
$facts=[['category'=>'experience','state'=>'active','fact'=>'Reducir precios disminuyó el margen','source_message_id'=>1],['category'=>'experience','state'=>'retracted','fact'=>'Reducir precios funcionó','source_message_id'=>2],['category'=>'preference','state'=>'active','fact'=>'Precios bajos','source_message_id'=>3]];
$e=iqia_experience_context($facts,'¿Conviene reducir precios?');
checkDecision(count($e)===1&&$e[0]['source_message_id']===1,'only active relevant reported experience');
echo "All decision engine checks passed.\n";
