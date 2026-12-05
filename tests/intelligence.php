<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../orchestrator.php';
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
echo "All unit checks passed.\n";
