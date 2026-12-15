<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
function iqia_saas_master_id(PDO $db): int {
    $config=require dirname(__DIR__).'/iqia-config.php';
    $id=(int)($config['saas_master_company_id']??0);
    if($id>0)return $id;
    return (int)$db->query('SELECT MIN(id) FROM iqia_companies')->fetchColumn();
}
function iqia_saas_is_master(PDO $db,int $cid,string $role): bool {
    return $role==='owner'&&$cid>0&&$cid===iqia_saas_master_id($db);
}
function iqia_saas_schema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_saas_registration_limits (bucket CHAR(64) PRIMARY KEY, window_start BIGINT UNSIGNED NOT NULL, attempts INT UNSIGNED NOT NULL) ENGINE=InnoDB");
}
function iqia_saas_access_schema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS iqia_saas_access (company_id BIGINT UNSIGNED PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 1, expires_on DATE NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
}
function iqia_saas_today(): string {
    return (new DateTimeImmutable('now',new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
}
function iqia_saas_access_allowed(PDO $db,int $cid): bool {
    if($cid<1)return false;
    iqia_saas_access_schema($db);
    $q=$db->prepare('SELECT enabled,expires_on FROM iqia_saas_access WHERE company_id=?');
    $q->execute([$cid]);$r=$q->fetch();
    return !$r||((int)$r['enabled']===1&&($r['expires_on']===null||$r['expires_on']>=iqia_saas_today()));
}
function iqia_saas_access_save(PDO $db,int $cid,bool $enabled,?string $expires): void {
    if($cid<1||$cid===iqia_saas_master_id($db))throw new DomainException('No se puede modificar el acceso maestro.');
    if($expires!==null){
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$expires);
        if(!$d||$d->format('Y-m-d')!==$expires||$expires<'1000-01-01')throw new DomainException('Fecha de vencimiento inválida.');
    }
    $q=$db->prepare('SELECT id FROM iqia_companies WHERE id=?');$q->execute([$cid]);
    if(!$q->fetchColumn())throw new DomainException('Empresa no encontrada.');
    iqia_saas_access_schema($db);
    $q=$db->prepare('INSERT INTO iqia_saas_access(company_id,enabled,expires_on) VALUES (?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),expires_on=VALUES(expires_on)');
    $q->execute([$cid,$enabled?1:0,$expires]);
}
function iqia_saas_register(PDO $db,string $name,string $email,string $password,string $ip): array {
    $name=trim($name);$email=strtolower(trim($email));
    if($name===''||strlen($name)>190||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12||strlen($password)>72)throw new DomainException('Revisa tus datos. La contraseña debe tener de 12 a 72 caracteres.');
    iqia_saas_schema($db);
    iqia_saas_access_schema($db);
    require_once __DIR__.'/budget.php';
    iqia_budget_schema($db);
    $bucket=hash('sha256',$ip);$window=intdiv(time(),3600)*3600;
    $q=$db->prepare('INSERT INTO iqia_saas_registration_limits VALUES (?,?,1) ON DUPLICATE KEY UPDATE attempts=IF(window_start=VALUES(window_start),attempts+1,1),window_start=VALUES(window_start)');
    $q->execute([$bucket,$window]);$q=$db->prepare('SELECT attempts FROM iqia_saas_registration_limits WHERE bucket=?');$q->execute([$bucket]);
    if((int)$q->fetchColumn()>5)throw new DomainException('Demasiados intentos. Intenta más tarde.');
    $lock='iqia_saas_signup_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,32);
    $q=$db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)throw new DomainException('Registro ocupado. Intenta nuevamente.');
    try{
        if(iqia_saas_master_id($db)<1)throw new DomainException('La plataforma todavía no está configurada.');
        $db->beginTransaction();
        $q=$db->prepare('SELECT id FROM iqia_users WHERE email=? LIMIT 1');$q->execute([$email]);
        if($q->fetchColumn())throw new DomainException('No se pudo crear la cuenta. Si ya tienes acceso, inicia sesión.');
        $q=$db->prepare('INSERT INTO iqia_companies(name) VALUES (?)');$q->execute([$name]);$cid=(int)$db->lastInsertId();
        $q=$db->prepare("INSERT INTO iqia_users(company_id,email,password_hash,role) VALUES (?,?,?,'owner')");
        $q->execute([$cid,$email,password_hash($password,PASSWORD_DEFAULT)]);$uid=(int)$db->lastInsertId();
        // Conservative trial limits, adjustable exclusively by the platform administrator.
        $q=$db->prepare('INSERT INTO iqia_budget_policy(company_id,daily_calls,monthly_calls,auto_learning,quota_paused) VALUES (?,30,150,0,0)');$q->execute([$cid]);
        $expires=(new DateTimeImmutable(iqia_saas_today()))->modify('+6 days')->format('Y-m-d');
        $q=$db->prepare('INSERT INTO iqia_saas_access(company_id,enabled,expires_on) VALUES (?,1,?)');$q->execute([$cid,$expires]);
        $db->commit();return ['id'=>$uid,'company_id'=>$cid,'role'=>'owner'];
    }finally{
        if($db->inTransaction())$db->rollBack();
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
    }
}
