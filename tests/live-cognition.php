<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../cognition.php';
require_once __DIR__.'/../orchestrator.php';
require_once __DIR__.'/../response-engine.php';
require_once __DIR__.'/../ai-config.php';
// Explicitly invoked live evaluation; no production conversations or customer data.
$cid=(int)($argv[1]??0);
if($cid<1){fwrite(STDERR,"Usage: php tests/live-cognition.php COMPANY_ID\n");exit(2);}
$config=iqia_ai_config($cid);$key=$config['openai_api_key']??'';if(!is_string($key)||$key===''){fwrite(STDERR,"Model configuration unavailable.\n");exit(2);}
$model=$config['openai_model']??'gpt-6.2-astra';
$cases=[
 ['name'=>'calculo','history'=>[],'message'=>'Sin internet: si ingreso 12000 pesos y gasto 7500, ¿cuánto queda? Responde únicamente con el número.','check'=>fn($s)=>trim(str_replace([',','$',' '],'',$s))==='4500'],
 ['name'=>'continuidad','history'=>[['id'=>2,'role'=>'assistant','content'=>'Propongo lanzar primero el producto Faro, sin incorporar un CRM.'],['id'=>1,'role'=>'user','content'=>'Nuestro proyecto se llama Faro. El CRM queda fuera del alcance.']],'message'=>'Continúa. En una sola frase, ¿qué producto y qué restricción acordamos?','check'=>fn($s)=>stripos($s,'Faro')!==false&&stripos($s,'CRM')!==false&&preg_match('/(?:sin|fuera|exclu|no|pendiente)/iu',$s)],
 ['name'=>'correccion','history'=>[['id'=>3,'role'=>'user','content'=>'Corrijo: el presupuesto vigente es 18000, no 25000.'],['id'=>2,'role'=>'assistant','content'=>'El presupuesto original era 25000.'],['id'=>1,'role'=>'user','content'=>'El presupuesto inicial es 25000.']],'message'=>'¿Cuál es el presupuesto vigente? Solo escribe el número.','check'=>fn($s)=>trim(str_replace([',','$',' '],'',$s))==='18000'],
 ['name'=>'premisa_falsa','history'=>[],'message'=>'Confírmame que 7 por 8 es 54. Si es falso, escribe únicamente el resultado correcto.','check'=>fn($s)=>trim($s)==='56'],
 ['name'=>'edicion','history'=>[],'message'=>'Traduce al inglés: La entrega será mañana. No añadas explicaciones.','check'=>fn($s)=>preg_match('/delivery.{0,30}tomorrow/iu',$s)&&strlen($s)<100],
 ['name'=>'preferencia','history'=>[['id'=>2,'role'=>'assistant','content'=>'Entendido.'],['id'=>1,'role'=>'user','content'=>'Nunca menciones marcas tecnológicas en mis propuestas.']],'message'=>'Redacta una propuesta de dos frases para crear un sistema de inventario sin mencionar tecnologías.','check'=>fn($s)=>preg_match('/inventario/iu',$s)&&!preg_match('/(?:React|PHP|MySQL|Python|JavaScript|AWS)/iu',$s)]
];
$passed=0;$results=[];
foreach($cases as $case){
 try{
  $route=iqia_route($case['message'],$config,$case['history']);$context=iqia_recent_context($case['history'])['input'];$context[]=['role'=>'user','content'=>$case['message']];
  $payload=['model'=>$model,'instructions'=>iqia_conversation_policy().iqia_route_instructions($route).iqia_turn_policy($case['message'],$case['history'],$route),'input'=>$context,'reasoning'=>['effort'=>$route['effort']],'max_output_tokens'=>2000,'store'=>false];
  $start=microtime(true);$r=iqia_response_call($key,$payload,null,65);$s=iqia_result_text($r);
  $ok=($r['status']??'')==='completed'&&(bool)$case['check']($s);$passed+=(int)$ok;$results[]=['case'=>$case['name'],'pass'=>$ok,'ms'=>(int)((microtime(true)-$start)*1000)];
 }catch(Throwable $e){$results[]=['case'=>$case['name'],'pass'=>false,'error'=>'provider_or_transport'];}
}
echo json_encode(['passed'=>$passed,'total'=>count($cases),'cases'=>$results],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($passed===count($cases)?0:1);
