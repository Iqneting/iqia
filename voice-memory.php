<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/memory.php';
iqia_session();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function voice_json(array $out,int $status=200): never {http_response_code($status);echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')voice_json(['error'=>'Método no permitido'],405);
if(!isset($_SESSION['user_id'],$_SESSION['company_id'],$_SESSION['csrf']))voice_json(['error'=>'Inicia sesión'],401);
if(!hash_equals((string)$_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))voice_json(['error'=>'Sesión vencida'],403);
$uid=(int)$_SESSION['user_id'];$cid=(int)$_SESSION['company_id'];session_write_close();
try {
 $body=json_decode((string)file_get_contents('php://input',false,null,0,12000),true);
 if(!is_array($body))voice_json(['error'=>'Solicitud inválida'],400);
 $db=iqia_db();
 $q=$db->prepare('SELECT id FROM iqia_users WHERE id=? AND company_id=?');$q->execute([$uid,$cid]);
 if(!$q->fetchColumn())voice_json(['error'=>'Acceso no autorizado'],403);
 $db->exec("CREATE TABLE IF NOT EXISTS iqia_voice_facts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,source_message_id BIGINT UNSIGNED NOT NULL,subject VARCHAR(160) NOT NULL,predicate VARCHAR(80) NOT NULL,amount DECIMAL(16,2) NULL,currency CHAR(3) NOT NULL DEFAULT 'MXN',statement TEXT NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uniq_source(source_message_id,predicate),INDEX lookup_fact(company_id,user_id,subject,predicate)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $action=$body['action']??'';
 if($action==='diagnostic_report'){
  $db->exec("CREATE TABLE IF NOT EXISTS iqia_voice_diagnostics(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,session_id VARCHAR(90) NOT NULL,event VARCHAR(48) NOT NULL,connection_state VARCHAR(24) NOT NULL,channel_state VARCHAR(24) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX diag_lookup(company_id,user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $q=$db->prepare('SELECT session_id,event,connection_state,channel_state,created_at FROM iqia_voice_diagnostics WHERE company_id=? AND user_id=? ORDER BY id DESC LIMIT 100');
  $q->execute([$cid,$uid]);voice_json(['ok'=>true,'events'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
 }
 if($action==='diagnostic'){
  // Store only technical state, never audio, transcripts, tokens or message content.
  $session=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($body['session']??''));
  $event=preg_replace('/[^a-z_]/','',(string)($body['event']??''));
  $connection=preg_replace('/[^a-z]/','',(string)($body['connection']??''));
  $channel=preg_replace('/[^a-z]/','',(string)($body['channel']??''));
  if(strlen($session)<10||strlen($session)>90||strlen($event)<3||strlen($event)>48)voice_json(['error'=>'Diagnóstico inválido'],400);
  $db->exec("CREATE TABLE IF NOT EXISTS iqia_voice_diagnostics(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,session_id VARCHAR(90) NOT NULL,event VARCHAR(48) NOT NULL,connection_state VARCHAR(24) NOT NULL,channel_state VARCHAR(24) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX diag_lookup(company_id,user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $q=$db->prepare('INSERT INTO iqia_voice_diagnostics(company_id,user_id,session_id,event,connection_state,channel_state) VALUES(?,?,?,?,?,?)');
  $q->execute([$cid,$uid,$session,$event,substr($connection,0,24),substr($channel,0,24)]);
  voice_json(['ok'=>true]);
 }

 if($action==='recall'){
  $query=trim((string)($body['query']??''));
  if($query===''||strlen($query)>600)voice_json(['error'=>'Consulta inválida'],400);
  $terms=iqia_retrieval_terms($query,8);
  $facts=[];$names=array_values(array_filter($terms,static fn($term)=>mb_strlen($term,'UTF-8')>=4));
  // A generic question such as "¿cuánto me deben mis clientes?" has no client name.
  // Retrieve financial facts by predicate rather than requiring a name match.
  $debtIntent=(bool)preg_match('/\\b(?:deben|debe|deuda|deudas|cobrar|cobranza|pendiente|pendientes|clientes|adeudan|adeuda)\\b/iu',$query);
  if($debtIntent){
   $q=$db->prepare("SELECT subject,predicate,amount,currency,statement,created_at FROM iqia_voice_facts WHERE company_id=? AND user_id=? AND predicate='me_debe' ORDER BY id DESC LIMIT 35");
   $q->execute([$cid,$uid]);$facts=$q->fetchAll(PDO::FETCH_ASSOC);
  }

  if($names&&!$debtIntent){
   $parts=implode(' OR ',array_fill(0,count($names),'subject LIKE ?'));
   $q=$db->prepare("SELECT subject,predicate,amount,currency,statement,created_at FROM iqia_voice_facts WHERE company_id=? AND user_id=? AND (".$parts.") ORDER BY id DESC LIMIT 30");
   $params=[$cid,$uid];foreach($names as $name)$params[]='%'.$name.'%';$q->execute($params);$facts=$q->fetchAll(PDO::FETCH_ASSOC);
  }

  $rows=[];
  if($terms){
   $where=implode(' OR ',array_fill(0,count($terms),'m.content LIKE ?'));
   $sql="SELECT m.role,LEFT(m.content,1200) AS content,m.created_at FROM iqia_messages m JOIN iqia_conversations c ON c.id=m.conversation_id AND c.company_id=m.company_id WHERE m.company_id=? AND c.user_id=? AND (".$where.") ORDER BY m.id DESC LIMIT 35";
   $q=$db->prepare($sql);$params=[$cid,$uid];foreach($terms as $term)$params[]='%'.$term.'%';$q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
  }
  // Share the existing persistent learning engine with text chat; no new model request.
  $mem=iqia_memory_context($db,$cid,$uid,$query,8,true);
  $knowledge=[];try{$knowledge=iqia_learning_relevant($db,$cid,$uid,$query,10,true);}catch(Throwable $e){error_log('Voice learning retrieval: '.$e->getMessage());}
  voice_json(['facts'=>array_slice($facts,0,25),'items'=>array_slice($rows,0,12),'memories'=>array_map(static fn($m)=>['content'=>$m['content']],$mem),'knowledge'=>array_map(static fn($k)=>['key'=>$k['fact_key'],'fact'=>$k['fact'],'state'=>$k['state']],$knowledge)]);
 }
 if($action!=='save')voice_json(['error'=>'Acción inválida'],400);
 $role=$body['role']??'';$content=trim((string)($body['text']??''));$event=(string)($body['event_id']??'');
 if(!in_array($role,['user','assistant'],true)||$content===''||strlen($content)>8000||!preg_match('/^[a-zA-Z0-9_-]{8,120}$/D',$event))voice_json(['error'=>'Turno inválido'],400);
 $db->exec("CREATE TABLE IF NOT EXISTS iqia_voice_events(company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,event_id VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,message_id BIGINT UNSIGNED NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(company_id,user_id,event_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $db->beginTransaction();
 $q=$db->prepare('INSERT IGNORE INTO iqia_voice_events(company_id,user_id,event_id) VALUES (?,?,?)');$q->execute([$cid,$uid,$event]);
 if($q->rowCount()===0){$db->commit();voice_json(['ok'=>true,'duplicate'=>true]);}
 $q=$db->prepare('SELECT id FROM iqia_conversations WHERE company_id=? AND user_id=? ORDER BY id DESC LIMIT 1');$q->execute([$cid,$uid]);$conv=(int)$q->fetchColumn();
 if(!$conv){$q=$db->prepare('INSERT INTO iqia_conversations(company_id,user_id) VALUES (?,?)');$q->execute([$cid,$uid]);$conv=(int)$db->lastInsertId();}
 $q=$db->prepare("INSERT INTO iqia_messages(company_id,conversation_id,role,modality,content) VALUES (?,?,?,'voice',?)");$q->execute([$cid,$conv,$role,$content]);$mid=(int)$db->lastInsertId();
 $q=$db->prepare('UPDATE iqia_voice_events SET message_id=? WHERE company_id=? AND user_id=? AND event_id=?');$q->execute([$mid,$cid,$uid,$event]);
 if($role==='user'&&preg_match('/\b([\p{L}][\p{L} .-]{1,75}?)\s+me\s+debe\s+(?:\$\s*)?([0-9][0-9,]*(?:\.[0-9]{1,2})?)\s*(?:pesos|mxn)?\b/iu',$content,$match)){
  $subject=trim((string)$match[1]);$subject=preg_replace('/^.*?[.!?]\s*/u','',$subject);
  $subject=preg_replace('/^(?:oye|recuerda que|te cuento que|por cierto|mira|que|y|pues)\s+/iu','',$subject);
  if(mb_strlen($subject,'UTF-8')<=90&&mb_strlen($subject,'UTF-8')>=2){
   $amount=(float)str_replace(',','',$match[2]);
   $q=$db->prepare("INSERT IGNORE INTO iqia_voice_facts(company_id,user_id,source_message_id,subject,predicate,amount,currency,statement) VALUES (?,?,?,?,'me_debe',?,'MXN',?)");
   $q->execute([$cid,$uid,$mid,$subject,$amount,$content]);
  }
 }
 if($role==='user'&&preg_match('/\\b(?:recuerda|acu[eé]rdate|guarda en (?:tu )?memoria|memoriza|quiero que (?:me hables|te comportes|seas|tu personalidad sea|te llames)|(?:a partir de ahora|de ahora en adelante) (?:háblame|quiero que|llámate)|prefiero que (?:me hables|respondas|seas)|tu nombre (?:será|es)|te vas a llamar)\\b/iu',$content)){iqia_memory_capture($db,$cid,$uid,$mid,$content,true);}
 $db->commit();voice_json(['ok'=>true,'message_id'=>$mid]);
} catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('iqia_voice_memory: '.$e->getMessage());voice_json(['error'=>'No se pudo guardar o consultar la memoria de voz'],500);}
