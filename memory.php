<?php
declare(strict_types=1);
require_once __DIR__.'/cognition.php';
require_once __DIR__.'/learning.php';

/** Explicitly requested memories, scoped by original author and company. */
function iqia_memory_capture(PDO $db,int $cid,int $uid,int $mid,string $msg): bool {
    if(!preg_match('/\b(?:recuerda|recuerdes|memoriza|no olvides|guarda (?:en (?:tu )?memoria|este dato|esta información)|ten (?:siempre )?presente)\b/iu',$msg)) return false;
    // Credentials should never be promoted to durable memory.
    if(preg_match('/\b(?:contrase(?:ñ|n)a|password|api[\s_-]*key|token de acceso|clave secreta|sk-(?:proj-)?[a-z0-9_-]{12,})\b/iu',$msg)) return false;
    if(strlen($msg)>8000||!iqia_learning_safe($msg))return false;
    $q=$db->prepare("INSERT INTO iqia_memories(company_id,source_message_id,category,content)
        SELECT m.company_id,m.id,'explicit',m.content FROM iqia_messages m
        JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id
        WHERE m.company_id=? AND c.user_id=? AND m.id=? AND m.role='user'
        AND NOT EXISTS (SELECT 1 FROM iqia_memories x WHERE x.company_id=m.company_id AND x.source_message_id=m.id AND x.category='explicit')");
    $q->execute([$cid,$uid,$mid]);
    return $q->rowCount()===1;
}
function iqia_memory_backfill(PDO $db,int $cid,int $uid): void {
    $q=$db->prepare("SELECT m.id,m.content FROM iqia_messages m
      JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id
      WHERE m.company_id=? AND c.user_id=? AND m.role='user'
      AND (m.content LIKE '%recuerd%' OR m.content LIKE '%memoriza%' OR m.content LIKE '%no olvides%' OR m.content LIKE '%memoria%' OR m.content LIKE '%presente%')
      AND NOT EXISTS (SELECT 1 FROM iqia_memories x WHERE x.company_id=m.company_id AND x.source_message_id=m.id AND x.category='explicit')
      ORDER BY m.id DESC LIMIT 100");
    $q->execute([$cid,$uid]);
    foreach($q->fetchAll() as $m)iqia_memory_capture($db,$cid,$uid,(int)$m['id'],$m['content']);
}
function iqia_memory_context(PDO $db,int $cid,int $uid,string $query=''): array {
    $q=$db->prepare("SELECT x.id,LEFT(x.content,2000) AS content,x.created_at
      FROM iqia_memories x JOIN iqia_messages m ON m.company_id=x.company_id AND m.id=x.source_message_id
      JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id
      WHERE x.company_id=? AND c.user_id=? AND x.category='explicit' ORDER BY x.id DESC LIMIT 40");
    $q->execute([$cid,$uid]);$recent=$q->fetchAll();
    $terms=iqia_retrieval_terms($query);if(!$terms)return array_reverse($recent);
    $where=implode(' OR ',array_fill(0,count($terms),'x.content LIKE ?'));
    $q=$db->prepare("SELECT x.id,LEFT(x.content,2000) AS content,x.created_at FROM iqia_memories x JOIN iqia_messages m ON m.company_id=x.company_id AND m.id=x.source_message_id JOIN iqia_conversations c ON c.company_id=m.company_id AND c.id=m.conversation_id WHERE x.company_id=? AND c.user_id=? AND x.category='explicit' AND (".$where.") ORDER BY x.id DESC LIMIT 30");
    $args=[$cid,$uid];foreach($terms as $term)$args[]='%'.$term.'%';$q->execute($args);
    $unique=array_column(array_merge($q->fetchAll(),array_slice($recent,0,10)),null,'id');
    $selected=iqia_context_rows(array_values($unique),10000,20);usort($selected,static fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);return $selected;
}
