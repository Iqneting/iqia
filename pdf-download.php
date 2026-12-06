<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
iqia_require_user();
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];session_write_close();
try{
    $id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
    if(!$id||$id<1){http_response_code(404);exit('Documento no disponible.');}
    $q=iqia_db()->prepare('SELECT pdf FROM iqia_pdf_artifacts WHERE id=? AND company_id=? AND user_id=?');$q->execute([$id,$cid,$uid]);$bytes=$q->fetchColumn();
    if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-')){http_response_code(404);exit('Documento no disponible.');}
    header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="Straipy-'.$id.'.pdf"');header('Content-Length: '.strlen($bytes));header('Cache-Control: private, no-store');echo $bytes;
}catch(Throwable $e){http_response_code(404);exit('Documento no disponible.');}
