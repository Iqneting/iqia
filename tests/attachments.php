<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../attachments.php';
function acheck(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
function denied(callable $fn,string $name):void {try{$fn();}catch(DomainException $e){acheck(true,$name);return;}throw new RuntimeException('FAIL '.$name);}
$dsn=getenv('IQIA_TEST_DSN');if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('isolated DB required');
$db=new PDO($dsn,getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('wrong DB');
iqia_attachment_schema($db);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jV1sAAAAASUVORK5CYII=',true);
$pdf=file_get_contents('/tmp/straipy-test.pdf');
acheck(iqia_attachment_validate('captura.png',$png)['mime']==='image/png','real screenshot signature');
acheck(iqia_attachment_validate('informe.pdf',$pdf)['mime']==='application/pdf','real generated PDF signature');
denied(fn()=>iqia_attachment_validate('engaño.png','<?php echo 1;'),'fake image rejected');
denied(fn()=>iqia_attachment_validate('informe.pdf','%PDF-1.4'),'truncated PDF rejected');
denied(fn()=>iqia_attachment_validate('programa.php','<?php echo 1;'),'executable extension rejected');
denied(fn()=>iqia_attachment_validate('large.txt',str_repeat('x',IQIA_ATTACHMENT_MAX+1)),'oversized rejected');
denied(fn()=>iqia_attachment_validate('binary.txt',"abc\0def"),'binary disguised as text rejected');
denied(fn()=>iqia_attachment_ids(['no-id']),'malformed attachment identifier rejected');
denied(fn()=>iqia_attachment_ids(array_fill(0,4,str_repeat('a',32))),'too many attachments rejected');
if(!class_exists('ZipArchive'))throw new RuntimeException('zip extension required in CI');
foreach(['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'] as $ext=>$entry){
  $path=tempnam(sys_get_temp_dir(),'iqia-zip-');$z=new ZipArchive();$z->open($path,ZipArchive::OVERWRITE);$z->addFromString('[Content_Types].xml','<Types/>');$z->addFromString($entry,'<document/>');$z->close();
  $file=file_get_contents($path);unlink($path);
  acheck(str_starts_with(iqia_attachment_validate('document.'.$ext,$file)['mime'],'application/vnd.openxmlformats'),'Office container '.$ext);
}
denied(fn()=>iqia_attachment_validate('file.docx','not zip'),'invalid Office rejected');
$one=iqia_attachment_upload($db,1,11,'reglas.txt','Anticipo comercial 50%.');
$two=iqia_attachment_upload($db,1,11,'captura.png',$png);
denied(fn()=>iqia_attachment_load($db,2,21,[$one['id']]),'cross company rejected');
denied(fn()=>iqia_attachment_load($db,1,12,[$two['id']]),'cross user rejected');
$r=iqia_attachment_load($db,1,11,[$one['id']])[0];
$r=iqia_attachment_analyze($db,1,11,'fixture','fixture',$r,fn()=>throw new RuntimeException('local text must not consume API'));
acheck($r['analysis']==='Anticipo comercial 50%.','local text analysis');
$n=0;$provider=function($k,$p,$emit,$timeout)use(&$n){$n++;acheck($p['input'][0]['content'][1]['type']==='input_image'&&!isset($p['tools']),'private native image input without web');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'Observación visual de prueba.']]]]];};
$r=iqia_attachment_analyze($db,1,11,'fixture','fixture',iqia_attachment_load($db,1,11,[$two['id']])[0],$provider);
$r=iqia_attachment_analyze($db,1,11,'fixture','fixture',iqia_attachment_load($db,1,11,[$two['id']])[0],$provider);
$duplicate=iqia_attachment_upload($db,1,11,'misma.png',$png);
iqia_attachment_analyze($db,1,11,'fixture','fixture',iqia_attachment_load($db,1,11,[$duplicate['id']])[0],$provider);
acheck($n===1,'cache persists and identical content avoids duplicate API extraction');
$conv=101;$mid=(int)$db->query("SELECT id FROM iqia_messages WHERE company_id=1 AND conversation_id=101 AND role='user' ORDER BY id LIMIT 1")->fetchColumn();
acheck($mid>0,'source message fixture exists');
iqia_attachment_bind($db,1,11,$conv,$mid,[$one['id'],$two['id']]);
acheck(count(iqia_attachment_history($db,1,11,[['id'=>$mid]])[0]['attachments'])===2,'history source association');
$catalog=iqia_attachment_catalog($db,1,11,999,'anticipo');
acheck(in_array($one['id'],array_column($catalog,'id'),true),'recall from another conversation');
$payload=iqia_attachment_hydrate($db,1,11,['input'=>[['role'=>'user','content'=>'Pregunta']]],[$two['id']]);
acheck($payload['input'][1]['content'][2]['type']==='input_image','original hydrated only on selected private stage');
echo "Attachment checks passed.\n";
