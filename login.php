<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
iqia_session();
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$error='';$initial=false;$available=false;$configured=false;
$next=$_GET['next']??null;
try {
    $db=iqia_db();
    $initial=(int)$db->query('SELECT COUNT(*) FROM iqia_users')->fetchColumn()===0;
    $available=true;
    if($initial){
        $c=require dirname(__DIR__).'/iqia-config.php';
        $key=$c['setup_key']??'';
        $configured=is_string($key)&&strlen($key)>=32;
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!iqia_csrf_ok()) throw new DomainException('Sesión vencida. Recarga la página.');
        if(($_POST['action']??'')==='logout'){
            $_SESSION=[];session_regenerate_id(true);header('Location: login.php',true,303);exit;
        }
        $email=is_string($_POST['email']??null)?strtolower(trim($_POST['email'])):'';
        $password=is_string($_POST['password']??null)?$_POST['password']:'';
        if(strlen($email)>254||strlen($password)>72||!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('Revisa tus datos.');
        if($initial){
            $provided=is_string($_POST['setup_key']??null)?$_POST['setup_key']:'';
            if(!$configured||!hash_equals($key,$provided)) throw new DomainException('Clave de instalación incorrecta o no configurada.');
            if(strlen($password)<12) throw new DomainException('Usa una contraseña de al menos 12 caracteres.');
            $name=is_string($_POST['company']??null)?trim($_POST['company']):'';
            if($name===''||strlen($name)>190) throw new DomainException('Ingresa el nombre de la empresa.');
            $lock='iqia_owner_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,32);
            $q=$db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
            if((int)$q->fetchColumn()!==1) throw new DomainException('Instalación ocupada. Intenta otra vez.');
            try {
                if((int)$db->query('SELECT COUNT(*) FROM iqia_users')->fetchColumn()!==0) throw new DomainException('El propietario ya existe.');
                $db->exec('CREATE TABLE IF NOT EXISTS iqia_auth_limits (bucket CHAR(64) PRIMARY KEY, window_start BIGINT UNSIGNED NOT NULL, attempts INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                $db->beginTransaction();
                $q=$db->prepare('INSERT INTO iqia_companies(name) VALUES (?)');$q->execute([$name]);$company=(int)$db->lastInsertId();
                $q=$db->prepare("INSERT INTO iqia_users(company_id,email,password_hash,role) VALUES (?,?,?,'owner')");
                $q->execute([$company,$email,password_hash($password,PASSWORD_DEFAULT)]);$id=(int)$db->lastInsertId();
                $db->commit();
                iqia_login(['id'=>$id,'company_id'=>$company,'role'=>'owner']);
            } finally {
                if($db->inTransaction())$db->rollBack();
                $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
            }
        }else{
            $bucket=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
            $now=time();$window=intdiv($now,900)*900;
            $q=$db->prepare('INSERT INTO iqia_auth_limits(bucket,window_start,attempts) VALUES (?,?,1) ON DUPLICATE KEY UPDATE attempts=IF(window_start=VALUES(window_start),attempts+1,1),window_start=VALUES(window_start)');
            $q->execute([$bucket,$window]);
            $q=$db->prepare('SELECT attempts FROM iqia_auth_limits WHERE bucket=?');$q->execute([$bucket]);
            if((int)$q->fetchColumn()>10){http_response_code(429);throw new DomainException('Demasiados intentos. Intenta en 15 minutos.');}
            $q=$db->prepare('SELECT id,company_id,password_hash,role FROM iqia_users WHERE email=? LIMIT 2');$q->execute([$email]);$rows=$q->fetchAll();
            $hash=count($rows)===1?$rows[0]['password_hash']:'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $valid=password_verify($password,$hash);
            if(!$valid||count($rows)!==1)throw new DomainException('Correo o contraseña incorrectos.');
            if(!iqia_saas_access_allowed($db,(int)$rows[0]['company_id']))throw new DomainException('Cuenta suspendida o prueba vencida. Contacta a IQneting.');
            iqia_login($rows[0]);
        }
        header('Location: '.iqia_authenticated_destination($db,$next),true,303);exit;
    }
    if(isset($_SESSION['user_id'])){header('Location: '.iqia_authenticated_destination($db,$next),true,303);exit;}
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='No se pudo completar la operación. Revisa la instalación.';error_log('IQIA auth: '.get_class($e).' / '.$e->getCode());}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IQIA · Acceso</title><style>*{box-sizing:border-box}body{margin:0;background:#fafaf9;color:#202124;font:16px system-ui;min-height:100dvh;display:grid;place-items:center;padding:20px}main{width:min(100%,420px);background:white;border:1px solid #ddd;border-radius:24px;padding:28px}h1{margin:0 0 8px}p{line-height:1.5;color:#52525b}label{display:block;font-size:14px;margin:14px 0 6px}input{width:100%;font:inherit;padding:12px;border:1px solid #ccc;border-radius:10px}button{width:100%;background:#166534;color:white;font:inherit;font-weight:600;border:0;padding:14px;border-radius:12px;margin-top:20px}.error{color:#991b1b}</style></head><body><main><h1>IQIA</h1><p><?= $initial?'Configura tu cuenta maestra':'Accede a tu asistente inteligente' ?></p>
<?php if($error!==''):?><p class="error" role="alert"><?=iqia_e($error)?></p><?php endif;?>
<?php if($available&&(!$initial||$configured)):?><form method="post"><input type="hidden" name="csrf" value="<?=iqia_e($_SESSION['csrf'])?>">
<?php if($initial):?><label for="company">Empresa</label><input id="company" name="company" value="IQneting" required maxlength="190"><label for="key">Clave privada de instalación</label><input id="key" name="setup_key" type="password" autocomplete="off" required><?php endif;?>
<label for="email">Correo</label><input id="email" name="email" type="email" autocomplete="username" maxlength="254" required><label for="pw">Contraseña</label><input id="pw" name="password" type="password" autocomplete="<?=$initial?'new-password':'current-password'?>" <?=$initial?'minlength="12"':''?> maxlength="72" required><button type="submit"><?=$initial?'Crear cuenta maestra':'Iniciar sesión'?></button></form>
<?php elseif($initial):?><p>Configura la clave privada de instalación en el archivo de configuración del servidor.</p><?php endif;?><?php if($available&&!$initial):?><p>¿Nuevo en Straipy? <a href="register.php">Crea tu espacio</a></p><?php endif;?></main></body></html>
