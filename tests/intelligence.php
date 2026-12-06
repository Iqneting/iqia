<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../orchestrator.php';
require_once __DIR__.'/../cognition.php';
require_once __DIR__.'/../learning.php';
require_once __DIR__.'/../response-engine.php';
function check(bool $ok,string $name): void {if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "OK $name\n";}
$c=['openai_reasoning_effort'=>'high'];
check(iqia_route('Hola',$c)['mode']==='quick','greeting');
check(iqia_route('Muchas gracias',$c)['tools']===[],'no tools for greeting');
check(iqia_route('¿Vendo mi empresa?',$c)['effort']==='high','short substantive question stays high');
check(iqia_route('Investiga el mercado mexicano',$c)['mode']==='research','research route');
check(iqia_route('Investiga el mercado mexicano',$c)['tools'][0]['type']==='web_search','research tools');
check(iqia_learning_safe('Prefiero propuestas sin mencionar tecnologías.'),'business preference eligible');
check(!iqia_learning_safe('Mi contraseña es ejemplo'),'credential excluded');
check(!iqia_learning_safe('Mi diagnóstico es privado'),'health datum excluded');
check(iqia_route('Investiga profundamente el mercado',$c)['review']===true,'complex task review');
check(iqia_route('Hola',$c)['review']===false,'greeting no review');
check(iqia_result_text(['output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Primero'],['type'=>'output_text','text'=>'Segundo']]]]])==="Primero\n\nSegundo",'extract response');
check(iqia_route('¡Hola!',$c)['mode']==='quick','natural punctuation greeting');
check(iqia_route('Investiga el mercado sin internet',$c)['tools']===[],'explicit no web restriction');
check(iqia_route('Traduce este texto al inglés',$c)['mode']==='edit','editing mode');
check(iqia_route('Traduce este texto al inglés',$c)['tools']===[],'editing avoids external search');
check(iqia_route('¿Debo despedir al equipo?',$c)['effort']==='high','brief high stakes question stays high');
$h=[['id'=>9,'role'=>'assistant','content'=>str_repeat('á',50000)],['id'=>8,'role'=>'user','content'=>'Compara los ingresos recurrentes de mi empresa.'],['id'=>7,'role'=>'assistant','content'=>'Información anterior.']];
$recent=iqia_recent_context($h);
check(count($recent['input'])===3,'oversized answer does not erase dialogue');
check($recent['oldest']===7,'context boundary preserved');
check(strlen($recent['input'][2]['content'])<=16000&&preg_match('//u',$recent['input'][2]['content'])===1,'bounded valid UTF-8');
check(iqia_followup('Continúa con el siguiente paso'),'detects continuation');
check(iqia_followup('Hazlo más breve'),'detects revision');
check(iqia_followup('¿Por qué?'),'detects contextual why');
check(strpos(iqia_recall_query('Continúa',$h),'ingresos recurrentes')!==false,'followup uses prior topic for recall');
check(iqia_recall_query('¿Qué es una estrella?',$h)==='¿Qué es una estrella?','independent question does not inherit unrelated topic');
check(strpos(iqia_turn_policy('Continúa',$h,['mode'=>'reasoning']),'Retoma su objetivo')!==false,'continuity instruction');
require_once __DIR__.'/../auth.php';
check(iqia_login_destination('evaluation')==='evaluation-report.php','restore evaluation after authentication');
foreach([null,'https://example.com','//example.com','../settings.php',['evaluation']] as $invalid)
    check(iqia_login_destination($invalid)==='./','untrusted return destinations rejected');
check(iqia_route('Calcula el saldo de un proyecto de 15000 con anticipo de 7000',$c)['tools']===[],'internal arithmetic avoids web');
check(iqia_route('¿Cuál es el tipo de cambio vigente?',$c)['tools']!==[],'external current fact can use web');
check(iqia_chat_task_intent('Crea una tarea para revisar el presupuesto')==='revisar el presupuesto','explicit chat task intent');
check(iqia_chat_task_intent('Hazlo')===null&&iqia_chat_task_intent('Redacta una frase: crea una tarea para revisar')===null,'ordinary followup or quoted commands cannot create a task');
check(iqia_retrieval_terms('recuerda presupuesto Faro')===['presupuesto','faro'],'targeted recall terms');
check(count(iqia_context_rows([['fact'=>str_repeat('a',300)],['fact'=>'breve']],100,10))===1,'whole JSON records within budget');
echo "All unit checks passed.\n";

check(str_contains(iqia_turn_policy('¿Qué sigue?',$h,['mode'=>'reasoning']),'uno o dos párrafos compactos'),'concise conversational default');
check(str_contains(iqia_turn_policy('Explica detalladamente',$h,['mode'=>'reasoning']),'entrega todo lo necesario'),'requested detail preserved');

check(iqia_route('A ver búscame información de la empresa arte taco tacos de canasta',$c)['tools']!==[],'accented natural search');
check(iqia_route('Haz una investigación profunda',$c)['mode']==='research','research continuation recognized');
check(iqia_core_fallback_subject('Haz una investigación profunda',[])==='','missing subject is not a search');
check(str_contains(iqia_core_fallback_subject('Haz una investigación profunda',[['role'=>'user','content'=>'Busca información sobre Arte Taco']]),'Arte Taco'),'context retained in research fallback');
check(!iqia_core_safe_subject('Busca información de mi contraseña secreta'),'private subject blocked');
foreach(['coordinator','researcher','analyst','documentalist','verifier'] as $skill)check(strlen(iqia_skill($skill))>40,'versioned skill '.$skill);
$fixture=static fn($k,$p)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['external'=>true,'subject'=>'Arte Taco, tacos de canasta, México','clarify'=>false,'mode'=>'research','review'=>true])]]]]];
$intent=iqia_core_plan('fixture','fixture','Haz una investigación profunda',[],iqia_route('Haz una investigación profunda',$c),$fixture);
check($intent['external']&&str_contains($intent['subject'],'Arte Taco')&&!$intent['clarify'],'semantic coordination contract');
$no=iqia_core_plan('fixture','fixture','Investiga Arte Taco sin internet',[],iqia_route('Investiga Arte Taco sin internet',$c),$fixture);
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
$base=iqia_route('Investiga sin internet',$c);
check(!iqia_core_apply_plan($base,['external'=>true,'subject'=>'Tema publico','mode'=>'research','review'=>true],$c)['external'],'permission guard overrides planner');

$history=[['id'=>55,'role'=>'assistant','content'=>'Informe de mercado con datos y fuentes.'],['id'=>54,'role'=>'user','content'=>'Convierte el informe en dos páginas y resalta en amarillo.']];
$artifactPlan=['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'edit','review'=>false,'artifact'=>'pdf','document_request'=>'PDF de dos páginas. Resalta en amarillo la decisión y el presupuesto.','source_message_id'=>55,'reuse_source'=>true];
$resolved=iqia_core_plan('fixture','fixture','Hazlo',$history,iqia_route('Hazlo',$c),$semanticFixture($artifactPlan));
check($resolved['artifact']==='pdf'&&$resolved['source_message_id']===55&&$resolved['reuse_source'],'contextual confirmation routes to artifact tool');
require_once __DIR__.'/../pdf-engine.php';
$spec=iqia_pdf_resolve('Hazlo',$resolved);
check($spec['pages']===2&&$spec['highlight'],'contextual PDF retains page count and highlights');
check(iqia_pdf_resolve('Explícame qué es un PDF',['semantic'=>true,'artifact'=>'none'])===null,'PDF mention does not trigger document');
$resolved=iqia_core_plan('fixture','fixture','Hazlo sin internet',$history,iqia_route('Hazlo sin internet',$c),$semanticFixture($artifactPlan));
check($resolved['artifact']==='pdf'&&!$resolved['external'],'no-web does not disable local document creation');
