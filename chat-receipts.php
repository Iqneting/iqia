<?php
declare(strict_types=1);
/** Durable, tenant-scoped replay receipts. No provider call is needed for a completed request. */
function iqia_chat_receipt_schema(PDO $db):void{
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_chat_receipts(company_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,request_hash CHAR(64) CHARACTER SET ascii NOT NULL,response_json MEDIUMTEXT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(company_id,user_id,request_key),KEY ix_receipt_date(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function iqia_chat_receipt_get(PDO $db,int $cid,int $uid,string $key,string $msg):?array{
    $q=$db->prepare('SELECT request_hash,response_json FROM iqia_chat_receipts WHERE company_id=? AND user_id=? AND request_key=?');$q->execute([$cid,$uid,$key]);$r=$q->fetch();if(!$r)return null;
    if(!hash_equals($r['request_hash'],hash('sha256',$msg)))throw new DomainException('La solicitud no coincide con la original.');
    return json_decode($r['response_json'],true,512,JSON_THROW_ON_ERROR);
}
function iqia_chat_receipt_save(PDO $db,int $cid,int $uid,string $key,string $msg,array $out):void{
    if(empty($out['saved']))throw new LogicException('receipt_not_saved');
    $q=$db->prepare('INSERT INTO iqia_chat_receipts(company_id,user_id,request_key,request_hash,response_json) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE request_key=VALUES(request_key)');
    $q->execute([$cid,$uid,$key,hash('sha256',$msg),json_encode($out,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE)]);
}
