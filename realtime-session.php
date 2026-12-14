<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/ai-config.php';
iqia_session();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function fail_voice(string $message,int $status): never {http_response_code($status);echo json_encode(['error'=>$message],JSON_UNESCAPED_UNICODE);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')fail_voice('Método no permitido.',405);
if(!isset($_SESSION['user_id'],$_SESSION['company_id'],$_SESSION['csrf']))fail_voice('Inicia sesión.',401);
if(!hash_equals((string)$_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))fail_voice('Sesión vencida.',403);
$cid=(int)$_SESSION['company_id'];$uid=(int)$_SESSION['user_id'];
session_write_close();
try {
 $db=iqia_db();$stmt=$db->prepare('SELECT id FROM iqia_users WHERE id=? AND company_id=?');$stmt->execute([$uid,$cid]);
 if(!$stmt->fetchColumn())fail_voice('Acceso no autorizado.',403);
 $config=iqia_ai_config($cid);$key=trim((string)($config['openai_api_key']??''));
 if($key==='')fail_voice('Configura la API de OpenAI para activar llamadas reales.',409);
 if(!function_exists('curl_init'))fail_voice('El servidor requiere PHP cURL.',503);
 $payload=['session'=>['type'=>'realtime','model'=>'gpt-realtime','audio'=>['output'=>['voice'=>'marin']],'instructions'=>'Eres Straipy, asistente de IQneting. Habla en español mexicano natural, con respuestas breves, claras y cálidas. Escucha primero. No hagas resúmenes de conversaciones anteriores sin que te los pidan. Si no tienes acceso a una herramienta o dato, dilo sin inventar.']];
 $ch=curl_init('https://api.openai.com/v1/realtime/client_secrets');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>18,CURLOPT_CONNECTTIMEOUT=>8]);
 $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if(!is_string($body)||$code<200||$code>=300)fail_voice('No se pudo iniciar la sesión de voz con el proveedor. Verifica la API y su facturación.',502);
 $result=json_decode($body,true);$secret=$result['value']??$result['client_secret']['value']??null;
 if(!is_string($secret)||$secret==='')fail_voice('El proveedor no entregó una sesión de voz válida.',502);
 echo json_encode(['client_secret'=>$secret,'model'=>'gpt-realtime'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(Throwable $e){error_log('straipy_realtime_session: '.$e->getMessage());fail_voice('No fue posible iniciar la llamada. Intenta nuevamente.',500);}
