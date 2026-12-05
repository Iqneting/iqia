<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../decision-engine.php';
require_once __DIR__.'/../orchestrator.php';
function checkDecision(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$c=['openai_reasoning_effort'=>'high'];
checkDecision(iqia_route('¿Vendo mi empresa?',$c)['decision'],'short consequential decision');
checkDecision(iqia_route('¿Qué me recomiendas para mejorar los ingresos?',$c)['decision'],'strategic question');
checkDecision(!iqia_route('Hola',$c)['decision'],'no extra calls for greetings');
checkDecision(!iqia_route('Traduce este texto',$c)['decision'],'no extra calls for translation');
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
    if($n===1){checkDecision(isset($payload['tools'])&&$payload['max_output_tokens']===7000,'bounded first pass');return decisionResult(json_encode($fixture));}
    checkDecision(!isset($payload['tools']),'no duplicate research');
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
$facts=[['category'=>'experience','state'=>'active','fact'=>'Reducir precios disminuyó el margen','source_message_id'=>1],['category'=>'experience','state'=>'retracted','fact'=>'Reducir precios funcionó','source_message_id'=>2],['category'=>'preference','state'=>'active','fact'=>'Precios bajos','source_message_id'=>3]];
$e=iqia_experience_context($facts,'¿Conviene reducir precios?');
checkDecision(count($e)===1&&$e[0]['source_message_id']===1,'only active relevant reported experience');
echo "All decision engine checks passed.\n";
