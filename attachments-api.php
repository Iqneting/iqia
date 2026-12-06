<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/attachments.php';
iqia_session();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
function attachment_json(array $d,int $status=200):void{http_response_code($status);echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!isset($_SESSION['company_id'],$_SESSION['user_id']))attachment_json(['error'=>'Inicia sesión nuevamente.'],401);
if($_SERVER['REQUEST_METHOD']!=='POST')attachment_json(['error'=>'Método no permitido.'],405);
if(!hash_equals((string)$_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))attachment_json(['error'=>'Sesión vencida.'],403);
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];session_write_close();
try{
    $f=$_FILES['file']??null;
    if(!is_array($f)||!is_int($f['error']??null)||$f['error']!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))throw new DomainException('No se recibió un archivo válido; comprueba el tamaño.');
    if((int)$f['size']>IQIA_ATTACHMENT_MAX)throw new DomainException('Máximo 4 MB por archivo.');
    $bytes=file_get_contents($f['tmp_name'],false,null,0,IQIA_ATTACHMENT_MAX+1);
    if(!is_string($bytes))throw new RuntimeException('attachment_read_failed');
    $db=iqia_db();iqia_attachment_schema($db);
    $q=$db->prepare('SELECT GET_LOCK(?,3)');$lock='iqia_upload_'.$cid.'_'.$uid;$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new DomainException('Otra carga en curso.');
    try{$out=iqia_attachment_upload($db,$cid,$uid,(string)$f['name'],$bytes);}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
    attachment_json(['attachment'=>$out]);
}catch(DomainException $e){attachment_json(['error'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('Straipy upload: '.get_class($e));attachment_json(['error'=>'No se pudo guardar el archivo privado.'],503);}
