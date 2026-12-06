<?php
declare(strict_types=1);
require_once __DIR__.'/response-engine.php';

/** MVP: incremental vector index, private to each user and company. */
function iqia_embedding_allowed(string $s): bool {
    return strlen(trim($s))>=12 && !preg_match('/(?:sk-[a-z0-9_-]{20,}|-----BEGIN .*PRIVATE KEY-----|(?:contrase(?:ñ|n)a|password|api[\s_-]*key|secret|token)\s*[:=])/iu',$s);
}
function iqia_embed_batch(string $key,array $texts): array {
    $ticket=iqia_budget_begin($key,'embeddings','text-embedding-3-small');
    try{
    $ch=curl_init('https://api.openai.com/v1/embeddings');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['model'=>'text-embedding-3-small','dimensions'=>512,'input'=>array_values($texts),'encoding_format'=>'float'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)]);
    $raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($raw===false||$http!==200){$code=iqia_response_error_code((string)$raw);throw new RuntimeException('response_http_'.$http.($code!==''?':'.$code:''));}
    $r=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$vectors=[];
    foreach($r['data']??[] as $item){
        $i=$item['index']??null;$v=$item['embedding']??null;
        if(!is_int($i)||!is_array($v)||count($v)!==512)throw new RuntimeException('embedding_invalid');
        foreach($v as $n)if(!is_numeric($n)||!is_finite((float)$n))throw new RuntimeException('embedding_invalid');
        $vectors[$i]=$v;
    }
    if(count($vectors)!==count($texts))throw new RuntimeException('embedding_incomplete');
    }catch(Throwable $e){iqia_budget_finish($ticket,null,$e);throw $e;}
    iqia_budget_finish($ticket,$r);return $vectors;
}
function iqia_cosine(array $a,array $b): float {
    if(count($a)!==512||count($b)!==512)return -1.0;
    $dot=0.0;$aa=0.0;$bb=0.0;
    for($i=0;$i<512;$i++){$x=(float)$a[$i];$y=(float)$b[$i];$dot+=$x*$y;$aa+=$x*$x;$bb+=$y*$y;}
    return $aa>0&&$bb>0?$dot/sqrt($aa*$bb):-1.0;
}
function iqia_semantic_recall(PDO $db,int $cid,int $uid,string $key,string $msg,int $oldest,int $limit=3,float $threshold=0.42): array {
    if(!iqia_embedding_allowed($msg))return [];
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_message_vectors (
        company_id BIGINT UNSIGNED NOT NULL, message_id BIGINT UNSIGNED NOT NULL,
        vector_json MEDIUMTEXT NULL, indexed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY(company_id,message_id),
        FOREIGN KEY(company_id,message_id) REFERENCES iqia_messages(company_id,id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q=$db->prepare("SELECT m.id,LEFT(m.content,4000) AS content FROM iqia_messages m
        JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id
        LEFT JOIN iqia_message_vectors v ON v.company_id=m.company_id AND v.message_id=m.id
        WHERE m.company_id=? AND c.user_id=? AND m.role='user' AND v.message_id IS NULL
        ORDER BY m.id ASC LIMIT 12");
    $q->execute([$cid,$uid]);$batch=$q->fetchAll();
    $texts=[$msg];$ids=[];$skip=[];
    foreach($batch as $m){
        if(iqia_embedding_allowed($m['content'])){$ids[]=(int)$m['id'];$texts[]=$m['content'];}
        else $skip[]=(int)$m['id'];
    }
    $q=$db->prepare('SELECT 1 FROM iqia_message_vectors v JOIN iqia_messages m ON m.company_id=v.company_id AND m.id=v.message_id JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id WHERE v.company_id=? AND c.user_id=? AND m.id<? AND v.vector_json IS NOT NULL LIMIT 1');
    $q->execute([$cid,$uid,$oldest]);$hasOld=(bool)$q->fetchColumn();
    $insert=$db->prepare('INSERT IGNORE INTO iqia_message_vectors(company_id,message_id,vector_json) VALUES (?,?,?)');
    foreach($skip as $id)$insert->execute([$cid,$id,null]);
    if(!$ids&&!$hasOld)return [];
    $vectors=iqia_embed_batch($key,$texts);
    foreach($ids as $i=>$id)$insert->execute([$cid,$id,json_encode($vectors[$i+1],JSON_THROW_ON_ERROR)]);
    $q=$db->prepare("SELECT m.id,LEFT(m.content,1800) AS content,m.created_at,v.vector_json
        FROM iqia_message_vectors v JOIN iqia_messages m ON m.company_id=v.company_id AND m.id=v.message_id
        JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id
        WHERE v.company_id=? AND c.user_id=? AND m.id<? AND v.vector_json IS NOT NULL
        ORDER BY m.id DESC LIMIT 1000");
    $q->execute([$cid,$uid,$oldest]);$best=[];
    while($r=$q->fetch()){
        $v=json_decode($r['vector_json'],true);if(!is_array($v))continue;
        $score=iqia_cosine($vectors[0],$v);if($score<$threshold)continue;
        unset($r['vector_json']);$r['score']=$score;$best[]=$r;
        usort($best,static function($a,$b){return $b['score']<=>$a['score'];});
        if(count($best)>$limit)array_pop($best);
    }
    foreach($best as &$r)unset($r['score']);unset($r);
    return $best;
}
