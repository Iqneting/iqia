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
echo "All unit checks passed.\n";
