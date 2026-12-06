<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../pdf-engine.php';
function pdfCheck(bool $v,string $name):void{if(!$v)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$msg='Muy bien quiero que busques el internet o me investigues oficinas virtuales operadas con empleos digitales busca información realmente relevante en 2026 en Ciudad de México y hazme una presentación sumamente visual en formato pdf de tres páginas';
$spec=iqia_pdf_resolve($msg,['semantic'=>true,'artifact'=>'pdf','pages'=>3,'landscape'=>true]);$route=iqia_core_apply_plan(iqia_route('',[]),['external'=>true,'subject'=>'Oficinas virtuales en CDMX','mode'=>'research'],[]);
pdfCheck($spec['pages']===3&&$spec['landscape']&&count($route['tools'])===1,'real reported request routes to three-page research PDF');
pdfCheck(iqia_pdf_resolve('Genera PDF',['semantic'=>true,'artifact'=>'none'])===null,'semantic non-action never creates artifact');
$card=['heading'=>'Hallazgo principal','body'=>str_repeat('La operación de México incluye información útil y costos verificados. ',4)];
$page=['heading'=>'Operación digital en México','summary'=>'Comparación de alternativas con evidencia y alcance confirmado.','cards'=>[$card,$card],'takeaway'=>'Validar los requisitos antes de contratar.','references'=>[1]];
$plan=['title'=>'Oficinas digitales en México','pages'=>[$page,$page,$page]];
$fixture=static function(string $text,array $ann=[]):array{return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$text,'annotations'=>$ann]]]]];};
$n=0;
$provider=function($key,$payload,$emit,$timeout)use(&$n,$fixture,$plan){
    $n++;
    if($n===1){pdfCheck(isset($payload['tools'])&&!isset($payload['text']['format']),'research uses actual tool route');return $fixture('Hallazgos citados.',[['type'=>'url_citation','url'=>'https://example.org/evidence','title'=>'Fuente sintética']]);}
    pdfCheck(!isset($payload['tools'])&&$payload['text']['format']['strict']===true&&$emit===null,'internal plan not streamed');
    return $fixture(json_encode($plan,JSON_UNESCAPED_UNICODE));
};
$file=iqia_pdf_generate('fixture',['instructions'=>'Base','input'=>[['role'=>'user','content'=>$msg]],'model'=>'fixture','store'=>false],$route,$spec,null,$provider);
pdfCheck($n===2&&$file['pages']===3&&str_starts_with($file['pdf'],'%PDF-1.4'),'two bounded calls create actual PDF bytes');
pdfCheck(substr_count($file['pdf'],'/Type /Page /Parent')===3&&str_contains($file['pdf'],'/URI (https://example.org/evidence)'),'exact pages and linked sources');
$bad=$plan;$bad['pages'][0]['references']=[99];$caught=false;try{iqia_pdf_validate($bad,3,[['url'=>'https://example.org']]);}catch(RuntimeException $e){$caught=true;}pdfCheck($caught,'invented reference rejected');
$target=getenv('IQIA_PDF_TEST_OUTPUT');if($target)file_put_contents($target,$file['pdf']);
$portrait=iqia_pdf_render($plan,[['url'=>'https://example.org/evidence']],false);pdfCheck(substr_count($portrait,'/Type /Page /Parent')===3,'portrait preserves pages');
echo "PDF generation checks passed.\n";

$visual=$plan;$visual['palette']='warm';$visual['pages'][0]['chart']=['kind'=>'bar','title'=>'Ventas por día','unit'=>'MXN','basis'=>'estimate','source_ref'=>0,'items'=>[['label'=>'Escenario A','value'=>100],['label'=>'Escenario B','value'=>250]]];
foreach($visual['pages'][0]['cards'] as &$vcard)$vcard['body']='Costos estimados para comparar alternativas.';unset($vcard);
$visual=iqia_pdf_validate($visual,3,[['url'=>'https://example.org/evidence']]);
$image='/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACADASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCQAIwAAAAAD//Z';
$premium=iqia_pdf_render($visual,[['url'=>'https://example.org/evidence']],true,$image);
pdfCheck(str_contains($premium,'/Subtype /Image')&&str_contains($premium,'/Im1 Do')&&str_contains($premium,'250'),'embedded JPEG and vector chart');
$portraitPremium=iqia_pdf_render($visual,[['url'=>'https://example.org/evidence']],false,$image);
pdfCheck(substr_count($portraitPremium,'/Type /Page /Parent')===3,'premium portrait exact pages');
if($target)file_put_contents($target.'.premium.pdf',$premium);
