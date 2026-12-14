<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
iqia_require_user();
$cid=(int)$_SESSION['company_id']; $uid=(int)$_SESSION['user_id'];
session_write_close();
$id=filter_input(INPUT_GET,'message_id',FILTER_VALIDATE_INT);
$artifactId=filter_input(INPUT_GET,'artifact_id',FILTER_VALIDATE_INT);
$format=strtolower((string)($_GET['format']??''));
if((!$id&&!$artifactId)||!in_array($format,['docx','xlsx','pptx'],true)){http_response_code(400);exit('Solicitud inválida.');}
if(!class_exists('ZipArchive')){http_response_code(503);exit('El servidor necesita la extensión PHP ZipArchive.');}
$documentPlan=null;
if($artifactId){
 $q=iqia_db()->prepare("SELECT a.title,a.pdf,j.evidence_json FROM iqia_pdf_artifacts a LEFT JOIN iqia_pdf_jobs j ON j.artifact_id=a.id AND j.company_id=a.company_id AND j.user_id=a.user_id WHERE a.id=? AND a.company_id=? AND a.user_id=? ORDER BY j.id DESC LIMIT 1");
 $q->execute([$artifactId,$cid,$uid]);$record=$q->fetch(PDO::FETCH_ASSOC);
 $evidence=$record?json_decode((string)$record['evidence_json'],true):null;
 $documentPlan=is_array($evidence)?($evidence['plan']??null):null;
 if(!is_array($documentPlan)){
  // Historical PDFs were finalized before the editable plan was retained.
  // Recover actual visible text from the uncompressed native PDF content
  // rather than returning a broken download or inventing document content.
  $pdf=(string)($record['pdf']??'');
  $pages=[];
  $objects=[];
  if(preg_match_all('~(?:^|\n)(\d+)\s+0\s+obj\b(.*?)\bendobj~s',$pdf,$found,PREG_SET_ORDER)){
   foreach($found as $object)$objects[(int)$object[1]]=$object[2];
  }
  foreach($objects as $body){
   if(!preg_match('~/Type\s*/Page\b~',$body)||!preg_match('~/Contents\s+(\d+)\s+0\s+R~',$body,$ref))continue;
   $streamObject=$objects[(int)$ref[1]]??'';
   if(!preg_match('~\bstream\r?\n(.*?)\bendstream~s',$streamObject,$stream))continue;
   $parts=[];
   if(preg_match_all('~BT\s+/F[12]\s+([0-9.]+)\s+Tf.*?\(((?:\\\\.|[^\\\\)])*)\)\s+Tj\s+ET~s',$stream[1],$matches,PREG_SET_ORDER)){
    foreach($matches as $m){
     $raw=preg_replace_callback('/\\\\([\\\\()])/',static fn($x)=>$x[1],$m[2]);
     $decoded=function_exists('iconv')?iconv('Windows-1252','UTF-8//IGNORE',$raw):false;
     $parts[]=['text'=>$decoded!==false?$decoded:$raw,'size'=>(float)$m[1]];
    }
   }
   if($parts)$pages[]=$parts;
  }
  if(!$pages){http_response_code(422);exit('Este PDF histórico no conserva los datos necesarios para una conversión editable fiel. Regenera el PDF para exportarlo a Word.');}
  $documentPlan=['legacy_pdf_pages'=>$pages];
  $source=implode("\n",array_map(static fn($page)=>implode("\n",array_column($page,'text')),$pages));
 }
 if(isset($documentPlan['pages'])){
  $chunks=[(string)$record['title']];
  foreach($documentPlan['pages'] as $page){
   $chunks[]=(string)$page['heading'];$chunks[]=(string)$page['summary'];
   foreach($page['cards'] as $card){$chunks[]=(string)$card['heading'];$chunks[]=(string)$card['body'];}
   $chunks[]=(string)$page['takeaway'];
  }
  $source=implode("\n\n",$chunks);
 }
}else{
 $q=iqia_db()->prepare("SELECT m.content FROM iqia_messages m JOIN iqia_conversations c ON c.id=m.conversation_id AND c.company_id=m.company_id WHERE m.id=? AND m.company_id=? AND c.user_id=? AND m.role='assistant' LIMIT 1");
 $q->execute([$id,$cid,$uid]);$source=$q->fetchColumn();
}
if(!is_string($source)||trim($source)===''){http_response_code(404);exit('Contenido no disponible.');}
if(strlen($source)>1000000){http_response_code(413);exit('Documento demasiado grande.');}
$esc=static fn(string $s):string=>htmlspecialchars($s,ENT_XML1|ENT_QUOTES,'UTF-8');
$lines=preg_split('/\R/u',$source)?:[];
$files=[];$types=[];$rels='';
if($format==='docx'){
 $paragraphs='';
 if(isset($documentPlan['legacy_pdf_pages'])){
  foreach($documentPlan['legacy_pdf_pages'] as $pageIndex=>$page){
   if($pageIndex>0)$paragraphs.='<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
   foreach($page as $part){
    $size=max(8,min(26,(int)round($part['size'])));
    $paragraphs.='<w:p><w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr><w:r><w:rPr><w:sz w:val="'.($size*2).'"/>'.($size>=13?'<w:b/>':'').'</w:rPr><w:t xml:space="preserve">'.$esc($part['text']).'</w:t></w:r></w:p>';
   }
  }
 }elseif($documentPlan){
  // Reconstruct editable Word layout from the SAME retained design plan as the PDF.
  // Do not re-prompt a model or regenerate the original PDF artifact.
  $palette=(string)($documentPlan['palette']??'editorial');
  $colors=['editorial'=>['17253D','2B6F85','EDF3F5'],'warm'=>['49342D','B56B45','FAF0E7'],'tech'=>['14243C','1678B8','EAF4FB'],'luxury'=>['292335','9C8053','F7F2E9']];
  [$dark,$accent,$soft]=$colors[$palette]??$colors['editorial'];
  $pStyle=static fn(int $after=100):string=>'<w:pPr><w:spacing w:after="'.$after.'"/></w:pPr>';
  $run=static function(string $value,int $size=20,bool $bold=false,string $color='26354A')use($esc):string{
   return '<w:r><w:rPr><w:rFonts w:ascii="Aptos" w:hAnsi="Aptos"/><w:color w:val="'.$color.'"/><w:sz w:val="'.$size.'"/>'.($bold?'<w:b/>':'').'</w:rPr><w:t xml:space="preserve">'.$esc($value).'</w:t></w:r>';
  };
  $paragraphs.='<w:p>'.$pStyle(260).$run((string)($documentPlan['title']??$record['title']),36,true,$dark).'</w:p>';
  foreach($documentPlan['pages'] as $pageIndex=>$page){
   if($pageIndex>0)$paragraphs.='<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
   $paragraphs.='<w:p><w:pPr><w:shd w:fill="'.$dark.'"/><w:spacing w:before="120" w:after="180"/></w:pPr>'.$run((string)($page['heading']??''),30,true,'FFFFFF').'</w:p>';
   $paragraphs.='<w:p>'.$pStyle(180).$run((string)($page['summary']??''),21,false,$dark).'</w:p>';
   foreach(($page['cards']??[]) as $card){
    $paragraphs.='<w:p><w:pPr><w:shd w:fill="'.$soft.'"/><w:spacing w:before="130" w:after="60"/><w:keepNext/></w:pPr>'.$run((string)($card['heading']??''),23,true,$accent).'</w:p>';
    $paragraphs.='<w:p><w:pPr><w:shd w:fill="'.$soft.'"/><w:spacing w:after="180"/></w:pPr>'.$run((string)($card['body']??''),19,false,$dark).'</w:p>';
   }
   if(!empty($page['chart']['items'])&&($page['chart']['kind']??'')==='bar'){
    $paragraphs.='<w:p>'.$pStyle(90).$run((string)($page['chart']['title']??'Gráfica'),23,true,$accent).'</w:p>';
    $items=$page['chart']['items'];$max=0;
    foreach($items as $item)$max=max($max,(float)($item['value']??0));
    foreach($items as $item){
     $value=(float)($item['value']??0);$blocks=$max>0?(int)round(18*max(0,$value)/$max):0;
     $paragraphs.='<w:p>'.$pStyle(50).$run((string)($item['label']??'').': '.(string)($item['value']??0).' '.(string)($page['chart']['unit']??''),18,false,$dark).$run(' '.str_repeat('▮',$blocks),18,true,$accent).'</w:p>';
    }
   }
   $paragraphs.='<w:p><w:pPr><w:shd w:fill="'.$soft.'"/><w:spacing w:before="140" w:after="100"/></w:pPr>'.$run('Conclusión  ',20,true,$accent).$run((string)($page['takeaway']??''),19,false,$dark).'</w:p>';
   $paragraphs.='<w:p>'.$pStyle(80).$run('Página '.($pageIndex+1).' de '.count($documentPlan['pages']),15,false,'777777').'</w:p>';
  }
 }else foreach($lines as $line)$paragraphs.='<w:p><w:r><w:t xml:space="preserve">'.$esc($line).'</w:t></w:r></w:p>';
 $files['word/document.xml']='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$paragraphs.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="850" w:right="850" w:bottom="850" w:left="850"/></w:sectPr></w:body></w:document>';
 $types='<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>';
 $rels='<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>';
}elseif($format==='xlsx'){
 $rows='';$i=0;$maxCols=1;
 foreach($lines as $line){
  $line=trim($line);
  if($line==='')continue;
  $cells=[$line];
  if(str_contains($line,"\t"))$cells=explode("\t",$line);
  elseif(preg_match('/^\\|.*\\|$/u',$line)){
   $cells=array_map('trim',explode('|',trim($line,'|')));
   if(count($cells)>1&&count(array_filter($cells,static fn($v)=>preg_match('/^:?-{3,}:?$/',$v)))===count($cells))continue;
  }
  $i++;$maxCols=max($maxCols,min(count($cells),50));$rowCells='';
  foreach(array_slice($cells,0,50) as $j=>$cell){
   $col='';$n=$j+1;while($n>0){$n--;$col=chr(65+$n%26).$col;$n=intdiv($n,26);}
   $ref=$col.$i;
   $cell=(string)$cell;
   if(preg_match('/^[=+@\\-]/u',ltrim($cell))){$cell="'".$cell;}
   $rowCells.='<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$esc($cell).'</t></is></c>';
  }
  $rows.='<row r="'.$i.'">'.$rowCells.'</row>';
 }
 $files['xl/workbook.xml']='<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Contenido" sheetId="1" r:id="rId1"/></sheets></workbook>';
 $files['xl/_rels/workbook.xml.rels']='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
 $files['xl/worksheets/sheet1.xml']='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>';
 $types='<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
 $rels='<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
}else{
 $slideLines=array_values(array_filter($lines,static fn($v)=>trim((string)$v)!==''));
 $groups=array_chunk($slideLines,8);
 if(!$groups)$groups=[['Sin contenido']];
 if(count($groups)>125){http_response_code(413);exit('Presentación demasiado extensa.');}
 $ids='';$slideRels='';$types='<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>';
 foreach($groups as $index=>$group){
  $n=$index+1;$paras='';
  foreach($group as $line){
   $line=trim((string)$line);
   $isTitle=(bool)preg_match('/^#{1,3}\\s+/u',$line);
   $line=preg_replace('/^#{1,3}\\s+/u','',$line);
   $size=$isTitle?'2600':'1700';
   $paras.='<a:p><a:pPr/><a:r><a:rPr lang="es-MX" sz="'.$size.'"'.($isTitle?' b="1"':'').'/><a:t>'.$esc($line).'</a:t></a:r><a:endParaRPr lang="es-MX"/></a:p>';
  }
  $files['ppt/slides/slide'.$n.'.xml']='<?xml version="1.0" encoding="UTF-8"?><p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/><p:sp><p:nvSpPr><p:cNvPr id="2" name="Contenido"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="500000" y="450000"/><a:ext cx="11100000" cy="5900000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr><p:txBody><a:bodyPr wrap="square" lIns="90000" tIns="90000" rIns="90000" bIns="90000"/><a:lstStyle/>'.$paras.'</p:txBody></p:sp></p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
  $ids.='<p:sldId id="'.(255+$n).'" r:id="rId'.$n.'"/>';
  $slideRels.='<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$n.'.xml"/>';
  $types.='<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
 }
 $files['ppt/presentation.xml']='<?xml version="1.0" encoding="UTF-8"?><p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><p:sldIdLst>'.$ids.'</p:sldIdLst><p:sldSz cx="12192000" cy="6858000"/><p:notesSz cx="6858000" cy="9144000"/></p:presentation>';
 $files['ppt/_rels/presentation.xml.rels']='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$slideRels.'</Relationships>';
 $rels='<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>';
}
$files['[Content_Types].xml']='<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'.$types.'</Types>';
$files['_rels/.rels']='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
$tmp=tempnam(sys_get_temp_dir(),'iqiadoc_');if($tmp===false){http_response_code(503);exit('No se pudo crear el documento.');}
$zip=new ZipArchive();
try{
 if($zip->open($tmp,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('zip_open_failed');
 foreach($files as $name=>$xml)if(!$zip->addFromString($name,$xml))throw new RuntimeException('zip_write_failed');
 if(!$zip->close())throw new RuntimeException('zip_close_failed');
 $mime=['docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
 header('Content-Type: '.$mime[$format]);header('Content-Disposition: attachment; filename="straipy-'.$id.'.'.$format.'"');header('Content-Length: '.filesize($tmp));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($tmp);
}finally{if(is_file($tmp))unlink($tmp);}
