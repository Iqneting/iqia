<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
require_once __DIR__.'/saas.php';
function iqia_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE) return;
    ini_set('display_errors','0');
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_name('IQIASESSID');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if(isset($_SESSION['user_id']) && (time()-(int)($_SESSION['last_seen']??0)>43200)){
        $_SESSION=[]; session_regenerate_id(true);
    }
    if(isset($_SESSION['user_id'],$_SESSION['company_id'])){
        try{
            if(!iqia_saas_access_allowed(iqia_db(),(int)$_SESSION['company_id'])){
                $_SESSION=[];session_regenerate_id(true);
            }
        }catch(Throwable $e){http_response_code(503);exit('Servicio temporalmente no disponible.');}
    }
    if(isset($_SESSION['user_id'])) $_SESSION['last_seen']=time();
    if(!isset($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
}
function iqia_csrf_ok(): bool {
    return is_string($_POST['csrf']??null) && hash_equals($_SESSION['csrf'],$_POST['csrf']);
}
function iqia_login(array $user): void {
    session_regenerate_id(true);
    $_SESSION=['user_id'=>(int)$user['id'],'company_id'=>(int)$user['company_id'],'role'=>$user['role'],'last_seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];
}
/** Only explicitly allowed local pages may be restored after login. */
function iqia_login_destination($next): string {
    return $next==='evaluation'?'evaluation-report.php':'./';
}
/** Administrative landing page is distinct from the optional test workspace. */
function iqia_authenticated_destination(PDO $db,$next): string {
    $master=iqia_saas_is_master($db,(int)($_SESSION['company_id']??0),(string)($_SESSION['role']??''));
    if(!$master)return './';
    return $next==='evaluation'?'evaluation-report.php':'saas-admin.php';
}
function iqia_require_user(string $next=''): void {
    $login=$next==='evaluation'?'login.php?next=evaluation':'login.php';
    iqia_session();
    if(!isset($_SESSION['user_id'],$_SESSION['company_id'])){
        header('Location: '.$login,true,303); exit;
    }
    try {
        $q=iqia_db()->prepare('SELECT role FROM iqia_users WHERE id=? AND company_id=?');
        $q->execute([$_SESSION['user_id'],$_SESSION['company_id']]);
        $role=$q->fetchColumn();
        if($role===false){$_SESSION=[];session_regenerate_id(true);header('Location: '.$login,true,303);exit;}
        $_SESSION['role']=$role;
    } catch(Throwable $e) {http_response_code(503);exit('Servicio temporalmente no disponible.');}
}
function iqia_e(string $s): string {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
