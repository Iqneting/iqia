<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../learning.php';
function check(bool $ok,string $name): void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "OK $name\n";}
$dsn=getenv('IQIA_TEST_DSN');
if(!$dsn||!preg_match('/(?:^|;)dbname=iqia_test(?:;|$)/',$dsn))throw new RuntimeException('Only isolated iqia_test database is allowed');
$db=new PDO($dsn,getenv('IQIA_TEST_USER')?:'iqia_test',getenv('IQIA_TEST_PASSWORD')?:'iqia_test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='iqia_test')throw new RuntimeException('Wrong database');
foreach(['iqia_learning_facts','iqia_learning_progress','iqia_messages','iqia_conversations','iqia_users','iqia_companies'] as $table)$db->exec('DROP TABLE IF EXISTS '.$table);
$db->exec('CREATE TABLE iqia_companies(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
$db->exec('CREATE TABLE iqia_users(id BIGINT UNSIGNED PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,UNIQUE KEY uq_user_tenant(company_id,id),FOREIGN KEY(company_id) REFERENCES iqia_companies(id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE iqia_conversations(id BIGINT UNSIGNED PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,UNIQUE KEY uq_conversation_tenant(company_id,id),FOREIGN KEY(company_id,user_id) REFERENCES iqia_users(company_id,id)) ENGINE=InnoDB');
$db->exec("CREATE TABLE iqia_messages(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NOT NULL,role ENUM('user','assistant','tool') NOT NULL,content LONGTEXT NOT NULL,UNIQUE KEY uq_message_tenant(company_id,id),KEY ix_messages(company_id,conversation_id,id),FOREIGN KEY(company_id,conversation_id) REFERENCES iqia_conversations(company_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec('INSERT INTO iqia_companies VALUES (1),(2)');
$db->exec('INSERT INTO iqia_users VALUES (11,1),(12,1),(21,2)');
$db->exec('INSERT INTO iqia_conversations VALUES (101,1,11),(102,1,12),(201,2,21)');
iqia_learning_schema($db);
function msg(PDO $db,int $c,int $conv,string $body,string $role='user'): int {
    $q=$db->prepare('INSERT INTO iqia_messages(company_id,conversation_id,role,content) VALUES (?,?,?,?)');$q->execute([$c,$conv,$role,$body]);return (int)$db->lastInsertId();
}
function fact(int $source,string $key,string $value,string $evidence,string $state='active'): array {
    return ['source'=>$source,'key'=>$key,'category'=>'process','fact'=>$value,'evidence'=>$evidence,'state'=>$state];
}
$a=msg($db,1,101,'Solicitamos 50% de anticipo.');
$b=msg($db,1,101,'Ahora solicitamos 60% de anticipo.');
$c=msg($db,1,101,'Ya no aplicamos una regla fija de anticipo.');
$d=msg($db,1,101,'Mi contraseña es secreta.');
$e=msg($db,2,201,'Solicitamos 80% de anticipo.');
$f=msg($db,1,102,'Solicitamos 20% de anticipo.');
$g=msg($db,1,101,'Somos fabricantes de software.');
$h=msg($db,1,101,'El anticipo es 100%.','assistant');
check(iqia_learning_pending($db,1,11),'durable backlog exists');
$extractor=function($key,$model,$rows,$known)use($a,$b,$c,$d,$e,$f,$g,$h){
    check(array_column($rows,'id')===[$a,$b,$c,$g],'only own user messages, no credentials or assistant text');
    return [
      fact($c,'anticipo','','Ya no aplicamos una regla fija de anticipo.','retracted'),
      fact($b,'anticipo','60%','Ahora solicitamos 60% de anticipo.'),
      fact($a,'anticipo','50%','Solicitamos 50% de anticipo.'),
      fact($d,'clave','secreta','Mi contraseña es secreta.'),
      fact($e,'foreign','80%','Solicitamos 80% de anticipo.'),
      fact($f,'foreign2','20%','Solicitamos 20% de anticipo.'),
      fact($g,'fabricacion','software','Somos fabricantes de software.'),
      fact($g,'inventado','otro','No aparece en el mensaje'),
      fact($h,'assistant','100%','El anticipo es 100%.')
    ];
};
check(iqia_learning_run($db,1,11,'unused','fixture',$extractor)===4,'stores valid revisions and rejects foreign or fabricated evidence');
$ctx=array_column(iqia_learning_context($db,1,11),null,'fact_key');
check(count($ctx)===2&&$ctx['anticipo']['state']==='retracted'&&$ctx['anticipo']['fact']===''&&$ctx['fabricacion']['fact']==='software','latest retraction wins within same batch');
check(iqia_learning_context($db,1,12)===[]&&iqia_learning_context($db,2,21)===[],'tenant and user isolation');
check(!iqia_learning_pending($db,1,11),'cursor cleared');
check(iqia_learning_run($db,1,11,'unused','fixture',function(){throw new RuntimeException('unexpected extraction');})===0,'idempotent reprocessing');
$i=msg($db,1,101,'Desde hoy solicitamos 65% de anticipo.');
try{iqia_learning_run($db,1,11,'unused','fixture',function(){throw new RuntimeException('temporary failure');});throw new LogicException('expected exception');}catch(RuntimeException $err){check($err->getMessage()==='temporary failure','provider failure propagated');}
check(iqia_learning_pending($db,1,11),'failed extraction does not advance cursor');
check(iqia_learning_run($db,1,11,'unused','fixture',fn()=>[fact($i,'anticipo','65%','Desde hoy solicitamos 65% de anticipo.')])===1,'retry persists new value');
$ctx=array_column(iqia_learning_context($db,1,11),null,'fact_key');
check($ctx['anticipo']['fact']==='65%'&&$ctx['anticipo']['state']==='active','relearning after retraction');
$j=msg($db,1,101,'Confirmo que solicitamos 65% de anticipo.');
check(iqia_learning_run($db,1,11,'unused','fixture',fn()=>[fact($j,'anticipo','65%','Confirmo que solicitamos 65% de anticipo.')])===0,'unchanged fact deduplicated');
check(!iqia_learning_pending($db,1,11),'duplicate still advances cursor');
check(iqia_learning_pending($db,1,12)&&iqia_learning_pending($db,2,21),'other accounts retain independent backlog');
// A fact older than the default 60-record history remains discoverable.
$old=msg($db,1,101,'El proyecto Orquidea tiene garantía de 18 meses.');
$q=$db->prepare("INSERT INTO iqia_learning_facts(company_id,user_id,source_message_id,fact_key,category,fact,evidence,state) VALUES (1,11,?,?,'process',?,?,'active')");
$q->execute([$old,'orquidea_garantia','Garantía de Orquidea: 18 meses','El proyecto Orquidea tiene garantía de 18 meses.']);
for($n=0;$n<65;$n++){$mid=msg($db,1,101,'Registro ficticio '.$n);$q->execute([$mid,'registro_'.$n,'Registro '.$n,'Registro ficticio '.$n]);}
check(!isset(array_column(iqia_learning_context($db,1,11),null,'fact_key')['orquidea_garantia']),'old fact outside recent window');
check(isset(array_column(iqia_learning_relevant($db,1,11,'garantía Orquidea'),null,'fact_key')['orquidea_garantia']),'old relevant fact retrieved');
check(iqia_learning_relevant($db,2,21,'garantía Orquidea')===[],'relevant recall tenant isolated');
echo "All MariaDB learning integration checks passed.\n";
