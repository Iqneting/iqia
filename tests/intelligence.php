<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../orchestrator.php';
require_once __DIR__.'/../cognition.php';
require_once __DIR__.'/../learning.php';
require_once __DIR__.'/../response-engine.php';
function check(bool $ok,string $name): void {if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "OK $name\n";}
$c=['openai_reasoning_effort'=>'high'];
check(iqia_learning_safe('Prefiero propuestas sin mencionar tecnologías.'),'business preference eligible');
check(!iqia_learning_safe('Mi contraseña es ejemplo'),'credential excluded');
check(!iqia_learning_safe('Mi diagnóstico es privado'),'health datum excluded');
check(iqia_result_text(['output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Primero'],['type'=>'output_text','text'=>'Segundo']]]]])==="Primero\n\nSegundo",'extract response');
$h=[['id'=>9,'role'=>'assistant','content'=>str_repeat('á',50000)],['id'=>8,'role'=>'user','content'=>'Compara los ingresos recurrentes de mi empresa.'],['id'=>7,'role'=>'assistant','content'=>'Información anterior.']];
$recent=iqia_recent_context($h);
check(count($recent['input'])===3,'oversized answer does not erase dialogue');
check($recent['oldest']===7,'context boundary preserved');
check(strlen($recent['input'][2]['content'])<=16000&&preg_match('//u',$recent['input'][2]['content'])===1,'bounded valid UTF-8');
check(strpos(iqia_turn_policy('Continúa',$h,['mode'=>'reasoning']),'Retoma su objetivo')!==false,'continuity instruction');
require_once __DIR__.'/../auth.php';
check(iqia_login_destination('evaluation')==='evaluation-report.php','restore evaluation after authentication');
foreach([null,'https://example.com','//example.com','../settings.php',['evaluation']] as $invalid)
    check(iqia_login_destination($invalid)==='./','untrusted return destinations rejected');
check(iqia_retrieval_terms('recuerda presupuesto Faro')===['presupuesto','faro'],'targeted recall terms');
check(count(iqia_context_rows([['fact'=>str_repeat('a',300)],['fact'=>'breve']],100,10))===1,'whole JSON records within budget');
echo "All unit checks passed.\n";

check(str_contains(iqia_turn_policy('¿Qué sigue?',$h,['mode'=>'reasoning']),'uno o dos párrafos compactos'),'concise conversational default');
check(str_contains(iqia_turn_policy('Explica detalladamente',$h,['mode'=>'reasoning']),'entrega todo lo necesario'),'requested detail preserved');

check(!iqia_core_safe_subject('Busca información de mi contraseña secreta'),'private subject blocked');
foreach(['coordinator','researcher','analyst','documentalist','verifier'] as $skill)check(strlen(iqia_skill($skill))>40,'versioned skill '.$skill);
$fixture=static fn($k,$p)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['external'=>true,'subject'=>'Arte Taco, tacos de canasta, México','clarify'=>false,'mode'=>'research','review'=>true])]]]]];
$intent=iqia_core_plan('fixture','fixture','Haz una investigación profunda',[],iqia_route('Haz una investigación profunda',$c),$fixture);
check($intent['external']&&str_contains($intent['subject'],'Arte Taco')&&!$intent['clarify'],'semantic coordination contract');
$no=iqia_core_plan('fixture','fixture','Investiga Arte Taco sin internet',[],['no_web'=>true],$fixture);
check(!$no['external'],'explicit no-web wins');

$semanticFixture=static function(array $plan): callable {
    return static fn($k,$p)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($plan)]]]]];
};
$internal=$semanticFixture(['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'reasoning','review'=>true]);
$base=iqia_route('Investiga las causas en los datos que ya te di',$c);
$plan=iqia_core_plan('fixture','fixture','Investiga las causas en los datos que ya te di',[],$base,$internal);
$resolved=iqia_core_apply_plan($base,$plan,$c);
check(!$resolved['external']&&$resolved['tools']===[]&&$resolved['review'],'semantic internal objective overrides research keywords');
$base=iqia_route('Redacta una propuesta considerando las condiciones del mercado de esta semana',$c);
$external=$semanticFixture(['external'=>true,'subject'=>'Condiciones actuales del mercado mexicano','clarify'=>false,'mode'=>'research','review'=>true]);
$plan=iqia_core_plan('fixture','fixture','Redacta una propuesta considerando las condiciones del mercado de esta semana',[],$base,$external);
check(iqia_core_apply_plan($base,$plan,$c)['external'],'semantic tool choice can override editing route');
$base=iqia_route('Esto ya no da para mas, tu que harias',$c);
$decision=$semanticFixture(['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'decision','review'=>true]);
$plan=iqia_core_plan('fixture','fixture','Esto ya no da para mas, tu que harias',$h,$base,$decision);
check(iqia_core_apply_plan($base,$plan,$c)['decision'],'semantic decision without trigger phrase');
$base=iqia_route('Investiga mi empresa',$c);
$plan=iqia_core_plan('fixture','fixture','Investiga mi empresa',[],$base,static fn()=>['status'=>'incomplete']);
check(!iqia_core_apply_plan($base,$plan,$c)['external'],'failed planner does not release raw query');
$base=iqia_route('', $c+['no_web'=>true]);
check(!iqia_core_apply_plan($base,['external'=>true,'subject'=>'Tema publico','mode'=>'research','review'=>true],$c)['external'],'permission guard overrides planner');

$history=[['id'=>55,'role'=>'assistant','content'=>'Informe de mercado con datos y fuentes.'],['id'=>54,'role'=>'user','content'=>'Convierte el informe en dos páginas y resalta en amarillo.']];
$artifactPlan=['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'edit','review'=>false,'artifact'=>'pdf','document_request'=>'PDF de dos páginas. Resalta en amarillo la decisión y el presupuesto.','source_message_id'=>55,'reuse_source'=>true,'pages'=>2,'highlight'=>true];
$resolved=iqia_core_plan('fixture','fixture','Hazlo',$history,iqia_route('Hazlo',$c),$semanticFixture($artifactPlan));
check($resolved['artifact']==='pdf'&&$resolved['source_message_id']===55&&$resolved['reuse_source'],'contextual confirmation routes to artifact tool');
require_once __DIR__.'/../pdf-engine.php';
$spec=iqia_pdf_resolve('Hazlo',$resolved);
check($spec['pages']===2&&$spec['highlight'],'contextual PDF retains page count and highlights');
check(iqia_pdf_resolve('Explícame qué es un PDF',['semantic'=>true,'artifact'=>'none'])===null,'PDF mention does not trigger document');
$resolved=iqia_core_plan('fixture','fixture','Hazlo sin internet',$history,iqia_route('Hazlo sin internet',$c),$semanticFixture($artifactPlan));
check($resolved['artifact']==='pdf'&&!$resolved['external'],'no-web does not disable local document creation');

foreach(['vale','do it','que quede como acordamos','sí, por favor','me lo llevo a la junta','تمام'] as $phrase){
 $p=iqia_core_plan('fixture','fixture',$phrase,$history,iqia_route($phrase,$c),$semanticFixture($artifactPlan));
 check(iqia_pdf_resolve($phrase,$p)['pages']===2,'semantic contract independent of wording');
}
check(iqia_pdf_resolve('Genera PDF de 2 páginas',['semantic'=>false])===null,'unavailable planner cannot activate tool via keywords');

$lookupPlan=['external'=>true,'subject'=>'Horarios de comercios públicos cerca del hotel Ruiz Milán, Veracruz','clarify'=>false,'mode'=>'quick','review'=>false,'artifact'=>'none','execution_profile'=>'lookup','context_scope'=>'self_contained','reasoning_effort'=>'low'];
foreach(['¿Dónde me corto el pelo ahora?','A ver qué está abierto cerca','Recommend somewhere nearby'] as $phrase){
    $plan=iqia_core_plan('fixture','fixture',$phrase,[],iqia_route($phrase,$c),$semanticFixture($lookupPlan));
    $route=iqia_core_apply_plan(iqia_route($phrase,$c),$plan,$c);
    check($route['execution_profile']==='lookup'&&$route['effort']==='low'&&$route['tools'][0]['search_context_size']==='low','standalone public lookup semantic profile');
}
foreach([['review'=>true],['artifact'=>'pdf'],['existing_source_ids'=>[55]],['mode'=>'decision'],['task_objective'=>'Trabajo persistente']] as $contra){
    $v=array_replace($lookupPlan,$contra);
    check(iqia_core_apply_plan(iqia_route('',$c),$v,$c)['execution_profile']!=='lookup','lookup cannot discard required context or review');
}
$deep=array_replace($lookupPlan,['mode'=>'research','execution_profile'=>'deep','review'=>true,'context_scope'=>'extended','reasoning_effort'=>'low']);
$r=iqia_core_apply_plan(iqia_route('',$c),$deep,$c);
check($r['execution_profile']==='deep'&&$r['review']&&$r['tools'][0]['search_context_size']==='high','deep work preserves configured advanced capacity');

$catalog=[['id'=>str_repeat('a',32),'filename'=>'propuesta.pdf','analysis'=>'Importe de prueba 15080','current'=>true]];
$attachmentFixture=static function($key,$payload)use($catalog,$semanticFixture){
    $input=json_decode($payload['input'],true,512,JSON_THROW_ON_ERROR);
    check($input['private_sources']===$catalog,'coordinator receives complete private source catalog');
    $f=$semanticFixture(['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'edit','review'=>false,'attachment_ids'=>[$catalog[0]['id'],str_repeat('b',32)],'attachment_reread_ids'=>[$catalog[0]['id']]]);
    return $f($key,$payload);
};
$attachmentPlan=iqia_core_plan('fixture','fixture','Analiza esto',[],iqia_route('Analiza esto',$c),$attachmentFixture,$catalog);
check($attachmentPlan['attachment_ids']===[$catalog[0]['id']]&&$attachmentPlan['attachment_reread_ids']===[$catalog[0]['id']],'semantic references constrained to available private catalog');

$followHistory=[['id'=>201,'role'=>'assistant','content'=>'Fígaro: Benito Juárez 87. Nacho: Nicolás Bravo 802.']];
foreach(['Dame esas direcciones','¿Y dónde quedan?','Their addresses please'] as $phrase){
 $p=iqia_core_plan('fixture','fixture',$phrase,$followHistory,iqia_route($phrase,$c),$semanticFixture(array_replace($lookupPlan,['existing_source_ids'=>[201],'existing_evidence_sufficient'=>true,'context_scope'=>'recent'])));
 check(!$p['external']&&$p['existing_source_ids']===[201],'previous evidence sufficient, no public search');
}
$p=array_replace($lookupPlan,['context_scope'=>'recent','existing_source_ids'=>[201],'review'=>true]);
$r=iqia_core_apply_plan(iqia_route('',$c),$p,$c);
check($r['execution_profile']==='targeted'&&$r['tools'][0]['search_context_size']==='medium','contextual gap and review never force deep rounds');
$p=array_replace($lookupPlan,['context_scope'=>'relevant']);
check(iqia_core_apply_plan(iqia_route('',$c),$p,$c)['execution_profile']==='lookup','resolved public follow-up can use direct lookup');
$catalog=[['target'=>'pdf:12','objective'=>'Investigación previa','status'=>'running']];
$p=iqia_core_plan('fixture','fixture','Detén eso',[],iqia_route('Detén eso',$c),$semanticFixture(array_replace($lookupPlan,['cancel_targets'=>['pdf:12','task:666'],'delivery'=>'cancel_only'])),[],$catalog);
check($p['cancel_targets']===['pdf:12']&&!$p['external'],'semantic stop restricted to owner catalog and no web');

$ordinary=['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'reasoning','review'=>false,'task_objective'=>'Preparar listado de gastos','delivery'=>'conversation','background_authority'=>'none','background_message_id'=>0,'artifact'=>'none'];
$historyIntent=[['id'=>402,'role'=>'assistant','content'=>'Tarea #5 registrada: Preparar listado.'],['id'=>401,'role'=>'user','content'=>'Dame un listado cronológico.'],['id'=>400,'role'=>'user','content'=>'Déjalo trabajando independientemente.']];
foreach(['Quiero un listado cronológico de los gastos','Ordena las cifras','Haz un análisis exhaustivo','Please prepare a report here','Dame una propuesta creativa'] as $phrase){
 $p=iqia_core_plan('fixture','fixture',$phrase,$historyIntent,iqia_route($phrase,$c),$semanticFixture($ordinary));
 check(iqia_core_background_objective($p)===null&&$p['task_objective']==='','objective alone cannot authorize delegation');
}
foreach([['delivery'=>'background'],['delivery'=>'background','background_authority'=>'confirmed_prior_user','background_message_id'=>402],['delivery'=>'background','background_authority'=>'confirmed_prior_user','background_message_id'=>999]] as $change){
 $p=iqia_core_plan('fixture','fixture','Continuemos',$historyIntent,iqia_route('Continuemos',$c),$semanticFixture(array_replace($ordinary,$change)));
 check(iqia_core_background_objective($p)===null,'missing or invalid authority cannot create task');
}
foreach([['delivery'=>'background','background_authority'=>'current_user'],['delivery'=>'background','background_authority'=>'confirmed_prior_user','background_message_id'=>400]] as $change){
 $p=iqia_core_plan('fixture','fixture','De acuerdo',$historyIntent,iqia_route('De acuerdo',$c),$semanticFixture(array_replace($ordinary,$change)));
 check(iqia_core_background_objective($p)==='Preparar listado de gastos','authorized independent work preserved');
}
$p=iqia_core_plan('fixture','fixture','No es tarea, dame las direcciones aquí',$historyIntent,iqia_route('No es tarea, dame las direcciones aquí',$c),$semanticFixture(array_replace($lookupPlan,['delivery'=>'conversation','cancel_targets'=>['task:5'],'task_objective'=>'Listado'])),[],[['target'=>'task:5','status'=>'running']]);
check($p['external']&&$p['cancel_targets']===['task:5']&&iqia_core_background_objective($p)===null,'cancellation and requested new result are independent');

require_once __DIR__.'/../response-engine.php';
check(iqia_specialist_model('gpt-6.2-astra','research_intent',[])==='gpt-6-luna','efficient semantic coordinator default');
check(iqia_specialist_model('gpt-6.2-astra','learning_facts',[])==='gpt-6-luna','light batched learning');
check(iqia_specialist_model('gpt-6.2-astra','response',[])==='gpt-6.2-astra','main capability unchanged');
check(iqia_chat_model('gpt-6.2-astra',['mode'=>'quick','context_scope'=>'self_contained'],[])==='gpt-6.2-sol','simple independent response uses efficient model');
check(iqia_chat_model('gpt-6.2-astra',['mode'=>'decision','review'=>true],[])==='gpt-6.2-astra','complex reasoning remains flagship');
check(iqia_chat_model('gpt-6.2-astra',['mode'=>'quick','context_scope'=>'self_contained'],[],true)==='gpt-6.2-astra','private or document work retains flagship');
$h8=[];for($i=8;$i>0;$i--)$h8[]=['id'=>$i,'role'=>'user','content'=>'Mensaje '.$i];
check(count(iqia_recent_context($h8,18000,4)['input'])===4,'ordinary context window four messages');
check(count(iqia_recent_context($h8,64000,30)['input'])===8,'extended context retains history');
$cache=iqia_cache_payload(['instructions'=>iqia_conversation_policy().' Ajuste variable','input'=>[['role'=>'user','content'=>'Dato privado']]]);
check(!isset($cache['instructions'])&&$cache['input'][0]['role']==='developer'&&$cache['input'][0]['content']===iqia_conversation_policy()&&$cache['input'][2]['content']==='Dato privado','stable developer prefix before changing data');

check(iqia_chat_model('gpt-6.2-astra',['mode'=>'edit','context_scope'=>'recent','effort'=>'low'],[])==='gpt-6.2-sol','contextual editing uses Sol');
check(iqia_chat_model('gpt-6.2-astra',['mode'=>'reasoning','context_scope'=>'extended','effort'=>'medium'],[])==='gpt-6.2-sol','long memory is independent of model tier');
check(iqia_chat_model('gpt-6.2-astra',['mode'=>'reasoning','effort'=>'high'],[])==='gpt-6.2-astra','advanced reasoning retains Astra');
$large=[];for($i=30;$i>0;$i--)$large[]=['id'=>$i,'role'=>$i%2?'user':'assistant','content'=>str_repeat('Contexto de prueba 15080 MXN. ',250)];
$compact=iqia_plan_context($large);$expanded=iqia_plan_context($large,true);
check(count($compact)===30&&array_column($compact,'id')===array_column($large,'id'),'all addressable history IDs preserved in planner index');
check(strlen(json_encode($compact))<strlen(json_encode($expanded))*.55,'compact coordinator projection reduces repeated history');
check(abs(iqia_estimated_text_usd('gpt-6.2-sol',10000,1000,2000)-0.0262)<.000001,'per-model cache aware estimate');
check(iqia_estimated_text_usd('unknown',1000,1000)===null&&iqia_estimated_text_usd('gpt-6.2-sol',1000,1000,0,100)===null,'unknown cost is not reported as zero');

$directPlan=['semantic'=>true,'direct_answer'=>'Gracias por tu mensaje.','delivery'=>'conversation','context_scope'=>'self_contained','mode'=>'quick','reasoning_effort'=>'low','artifact'=>'none'];
check(iqia_direct_answer($directPlan,[])==='Gracias por tu mensaje.','generated single-pass social answer eligible');
foreach(['external'=>true,'review'=>true,'remember'=>true,'cancel_targets'=>['task:1'],'existing_source_ids'=>[1],'delivery'=>'background','context_scope'=>'recent','mode'=>'reasoning','reasoning_effort'=>'medium','artifact'=>'pdf'] as $f=>$value)check(iqia_direct_answer(array_replace($directPlan,[$f=>$value]),[])===null,'stateful or complex turn cannot bypass execution '.$f);
check(iqia_direct_answer($directPlan,[],true)===null,'private evidence cannot bypass normal execution');
