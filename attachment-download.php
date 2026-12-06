<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/attachments.php';
iqia_session();
if(!isset($_SESSION['company_id'],$_SESSION['user_id'])){http_response_code(401);exit;}
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];session_write_close();
$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)){http_response_code(404);exit;}
try{
    $db=iqia_db();iqia_attachment_schema($db);$r=iqia_attachment_load($db,$cid,$uid,[$id])[0];
    header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="archivo"; filename*=UTF-8\'\''.rawurlencode($r['filename']));
    header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Length: '.strlen($r['bytes']));echo $r['bytes'];
}catch(DomainException $e){http_response_code(404);}
catch(Throwable $e){http_response_code(503);}
