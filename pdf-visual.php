<?php
declare(strict_types=1);
require_once __DIR__.'/response-engine.php';
function iqia_pdf_visual_spec(string $m): array {
    $real=(bool)preg_match('/\b(?:fotos|fotograf[ií]as|im[aá]genes)\s+(?:reales|documentales|de internet|originales)\b/iu',$m);
    $image=!$real&&(bool)preg_match('/\b(?:im[aá]genes?|ilustrad[oa]s?|ilustraciones?|fotograf[ií]as?|fotos?)\b/iu',$m)&&!preg_match('/\b(?:sin|no incluyas) (?:im[aá]genes|fotos|ilustraciones)\b/iu',$m);
    return ['visual'=>(bool)preg_match('/\b(?:visual|premium|presentaci[oó]n|infograf[ií]a|gr[aá]ficas?|gr[aá]ficos?|diseñ[oa]|ilustrad[oa])\b/iu',$m)||$image||$real,'image_requested'=>$image,'real_images_requested'=>$real];
}
function iqia_pdf_palette(string $name): array {
    return match($name){
        'warm'=>['0.24 0.12 0.08','0.88 0.43 0.16','0.99 0.96 0.92','0.96 0.87 0.77'],
        'tech'=>['0.09 0.13 0.27','0.36 0.43 0.94','0.96 0.97 1','0.88 0.90 0.99'],
        'luxury'=>['0.12 0.12 0.14','0.72 0.56 0.29','0.98 0.97 0.94','0.93 0.90 0.81'],
        default=>['0.07 0.17 0.20','0.10 0.52 0.43','0.97 0.98 0.98','0.88 0.94 0.92']
    };
}
function iqia_pdf_visual_validate(array $plan,array $sources): array {
    $plan['palette']=in_array($plan['palette']??'', ['editorial','warm','tech','luxury'],true)?$plan['palette']:'editorial';
    foreach($plan['pages'] as &$p){
        $v=$p['chart']??null;unset($p['chart']);
        if(!is_array($v)||($v['kind']??'none')==='none')continue;
        if(($v['kind']??'')!=='bar'||!in_array($v['basis']??'',['estimate','source','provided'],true)||!is_array($v['items']??null)||count($v['items'])<2||count($v['items'])>3)throw new RuntimeException('pdf_invalid_chart');
        $ref=$v['source_ref']??0;if(!is_int($ref)||$ref<0||$ref>count($sources)||($v['basis']==='source'&&($ref===0||!in_array($ref,$p['references'],true))))throw new RuntimeException('pdf_invalid_chart');
        $v['title']=iqia_pdf_field($v['title']??null,75);$v['unit']=iqia_pdf_field($v['unit']??null,18);
        foreach($v['items'] as &$item){$item['label']=iqia_pdf_field($item['label']??null,38);$n=$item['value']??null;if((!is_int($n)&&!is_float($n))||!is_finite((float)$n)||$n<0||$n>1e12)throw new RuntimeException('pdf_invalid_chart');}unset($item);
        if(max(array_column($v['items'],'value'))<=0)throw new RuntimeException('pdf_invalid_chart');
        $p['chart']=$v;
    }unset($p);
    return $plan;
}
function iqia_pdf_chart(float $h,float $x,float $y,float $w,float $area,array $v,string $accent): string {
    $basis=match($v['basis']){'estimate'=>'Estimación','provided'=>'Datos proporcionados',default=>'Fuente ['.$v['source_ref'].']'};
    $out=iqia_pdf_block($h,$x,$y,$w,24,$v['title'].' · '.$v['unit'].' · '.$basis,12,9,true);
    $max=max(array_column($v['items'],'value'));$label=min(118,$w*.25);$number=92;$bar=$w-$label-$number-12;$rh=($area-26)/count($v['items']);
    foreach($v['items'] as $i=>$r){
        $top=$y+25+$i*$rh;$out.=iqia_pdf_block($h,$x,$top,$label-4,$rh,$r['label'],10,8);
        $out.=iqia_pdf_rect($h,$x+$label,$top+4,$bar,8,'0.89 0.91 0.91');
        $out.=iqia_pdf_rect($h,$x+$label,$top+4,$bar*$r['value']/$max,8,$accent);
        $s=rtrim(rtrim(number_format((float)$r['value'],2,'.',','),'0'),'.');if(strpos($s,',')!==false&&str_ends_with($s,','))$s.='000'; // integer values retain all digits via decimal formatting
        $out.=iqia_pdf_block($h,$x+$label+$bar+6,$top,$number-6,$rh,$s,10,8,true);
    }
    return $out;
}
function iqia_pdf_jpeg(string $b64): array {
    if(strlen($b64)>2400000)throw new RuntimeException('pdf_image_invalid');
    $raw=base64_decode($b64,true);if($raw===false||strlen($raw)>1800000)throw new RuntimeException('pdf_image_invalid');
    $s=@getimagesizefromstring($raw);
    if(!$s||($s[2]??0)!==IMAGETYPE_JPEG||($s['channels']??3)!==3||$s[0]<1||$s[1]<1||$s[0]>2048||$s[1]>2048)throw new RuntimeException('pdf_image_invalid');
    return ['raw'=>$raw,'w'=>$s[0],'h'=>$s[1]];
}
function iqia_pdf_image_generate(string $key,string $title): string {
    $prompt='Crea una ilustración editorial conceptual de alta calidad para un documento profesional sobre este tema: '.$title.'. Fotografía conceptual o composición editorial limpia, sin texto, marcas ni logos. No retrates personas identificables ni simules una fotografía documental de una empresa o dirección real.';
    $payload=['model'=>'gpt-image-2','prompt'=>$prompt,'n'=>1,'size'=>'1536x1024','quality'=>'medium','output_format'=>'jpeg','output_compression'=>75];
    $ticket=iqia_budget_begin($key,'image','gpt-image-2');
    try{
    $ch=curl_init('https://api.openai.com/v1/images/generations');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>125,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)]);
    $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$errno=curl_errno($ch);curl_close($ch);
    if($raw===false)throw new RuntimeException('response_transport_'.$errno);
    if($http<200||$http>=300){$code=iqia_response_error_code((string)$raw);throw new RuntimeException('response_http_'.$http.($code!==''?':'.$code:''));}
    $r=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$b64=$r['data'][0]['b64_json']??null;if(!is_string($b64))throw new RuntimeException('pdf_image_invalid');iqia_pdf_jpeg($b64);
    }catch(Throwable $e){iqia_budget_finish($ticket,null,$e);throw $e;}
    iqia_budget_finish($ticket,$r);return $b64;
}
function iqia_pdf_image_draw(float $h,float $x,float $y,float $w,float $boxh,array $img): string {
    $scale=min($w/$img['w'],$boxh/$img['h']);$iw=$img['w']*$scale;$ih=$img['h']*$scale;
    return "q $iw 0 0 $ih ".($x+($w-$iw)/2).' '.($h-$y-$ih-($boxh-$ih)/2)." cm /Im1 Do Q\n";
}
