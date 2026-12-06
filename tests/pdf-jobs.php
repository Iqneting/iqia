<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../pdf-jobs.php';
function ok(bool $x,string $s):void{if(!$x)throw new RuntimeException('FAIL '.$s);echo "OK $s\n";}
$dsn=getenv('IQIA_TEST_DSN');if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Isolated test DB required');
$db=new PDO($dsn,getenv('IQIA_TEST_USER'),getenv('IQIA_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong DB');
$db->exec("ALTER TABLE iqia_messages ADD COLUMN IF NOT EXISTS modality VARCHAR(16) NOT NULL DEFAULT 'text'");
iqia_pdf_jobs_schema($db);
$msg='Investiga tacos de canasta y genera un PDF de una página';$key=str_repeat('a',32);$payload=['model'=>'fixture','instructions'=>'Base','input'=>[['role'=>'user','content'=>$msg]],'store'=>false];
$j=iqia_pdf_job_create($db,1,11,101,$msg,$key,$payload,iqia_pdf_intent($msg),true);$id=$j['id'];
ok($j['stage']==='research'&&$j['status']==='queued'&&$j['research_required']&&$j['pages_requested']===1,'request persists before provider');
ok(iqia_pdf_job_create($db,1,11,101,$msg,$key,$payload,iqia_pdf_intent($msg),true)['id']===$id,'idempotent request');
ok(iqia_pdf_job_get($db,2,21,$id)===null&&iqia_pdf_job_get($db,1,12,$id)===null,'private status');
$fixture=static fn($s,$a=[])=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$s,'annotations'=>$a]]]]];
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=> $fixture('Evidencia de México',[['type'=>'url_citation','url'=>'https://example.org/evidence','title'=>'Fuente de prueba']]));
ok($j['stage']==='design'&&$j['phase']==='design'&&$j['status']==='queued'&&$j['sources_count']===1,'research checkpoint');
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('response_transport_28'));
ok($j['status']==='failed'&&$j['stage']==='design','transport error preserves completed research');
ok(iqia_pdf_job_retry($db,1,11,$id),'explicit retry');
$card=['heading'=>'Costos','body'=>'Estimación de ingredientes en México.'];$page=['heading'=>'Tacos de canasta','summary'=>'Análisis de operación','cards'=>[$card,$card],'takeaway'=>'Comprueba costos locales.','references'=>[1]];
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',function($k,$p)use($fixture,$page){$catalog=null;foreach($p['input'] as $m){$marker="\nFuentes numeradas: ";$pos=strpos($m['content']??'',$marker);if($pos!==false)$catalog=json_decode(substr($m['content'],$pos+strlen($marker)),true,512,JSON_THROW_ON_ERROR);}ok(!isset($p['tools'])&&($catalog[0]['url']??null)==='https://example.org/evidence','resume design without researching again');return $fixture(json_encode(['title'=>'Tacos de México','pages'=>[$page]],JSON_UNESCAPED_UNICODE));});
ok($j['status']==='queued'&&$j['phase']==='render'&&!isset($j['artifact']),'validated design checkpoint before render');
$j=iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('render must not call provider'));
ok($j['status']==='completed'&&isset($j['artifact']),'artifact committed without another AI call');
$q=$db->prepare('SELECT pdf FROM iqia_pdf_artifacts WHERE id=? AND company_id=1 AND user_id=11');$q->execute([$j['artifact']['id']]);$bytes=$q->fetchColumn();ok(str_starts_with($bytes,"%PDF-1.4\n%\xE2\xE3\xCF\xD3"),'binary PDF preserved in MariaDB');
$rows=iqia_pdf_job_history($db,1,11,[['id'=>$j['message_id']]]);ok($rows[0]['pdf_job']['artifact']['id']===$j['artifact']['id'],'reload restores download');
ok(iqia_pdf_job_step($db,1,11,$id,'fixture',fn()=>throw new RuntimeException('must not run'))['status']==='completed','completed job does not call provider again');
