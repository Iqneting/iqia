<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (!isset($_SESSION['iqia_setup_csrf'])) $_SESSION['iqia_setup_csrf'] = bin2hex(random_bytes(32));
$token = $_SESSION['iqia_setup_csrf'];
$status = 'No se pudo comprobar la conexión.';
$ready = false;
$connected = false;
$tables = [
"CREATE TABLE IF NOT EXISTS iqia_schema (version INT UNSIGNED PRIMARY KEY, installed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS iqia_companies (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS iqia_users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL, email VARCHAR(254) NOT NULL, password_hash VARCHAR(255) NOT NULL, role ENUM('owner','admin','member') NOT NULL DEFAULT 'member', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_user_email(company_id,email), UNIQUE KEY uq_user_tenant(company_id,id), FOREIGN KEY(company_id) REFERENCES iqia_companies(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS iqia_conversations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL DEFAULT 'Nueva conversación', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_conversation_tenant(company_id,id), FOREIGN KEY(company_id,user_id) REFERENCES iqia_users(company_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS iqia_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NOT NULL, role ENUM('user','assistant','tool') NOT NULL, modality ENUM('text','voice') NOT NULL DEFAULT 'text', content LONGTEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_message_tenant(company_id,id), KEY ix_messages(company_id,conversation_id,id), FOREIGN KEY(company_id,conversation_id) REFERENCES iqia_conversations(company_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS iqia_memories (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL, source_message_id BIGINT UNSIGNED NULL, category VARCHAR(64) NOT NULL, content TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY ix_memory(company_id,category), FOREIGN KEY(company_id) REFERENCES iqia_companies(id), FOREIGN KEY(company_id,source_message_id) REFERENCES iqia_messages(company_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];
$names=['iqia_schema','iqia_companies','iqia_users','iqia_conversations','iqia_messages','iqia_memories'];
function iqia_schema_ready(PDO $db, array $names): bool {
    $q=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN (".implode(',',array_fill(0,count($names),'?')).")");
    $q->execute($names);
    return (int)$q->fetchColumn()===count($names) &&
        (int)$db->query('SELECT COUNT(*) FROM iqia_schema WHERE version=1')->fetchColumn()===1;
}
try {
    $db=iqia_db();
    $connected=true;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!is_string($_POST['csrf']??null) || !hash_equals($token,$_POST['csrf'])) {
            http_response_code(403);
            throw new RuntimeException('request_invalid');
        }
        $lockName='iqia_schema_' . substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,32);
        $lock=$db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('migration_busy');
        try {
            if (!iqia_schema_ready($db,$names)) {
                foreach($tables as $sql) $db->exec($sql);
                $db->exec('INSERT IGNORE INTO iqia_schema(version) VALUES (1)');
            }
        } finally {
            $release=$db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
    $ready=iqia_schema_ready($db,$names);
    $status=$ready?'MariaDB conectada. Esquema inicial instalado.':'MariaDB conectada. Instalación pendiente.';
} catch(Throwable $e) {
    $status=$connected?'MariaDB conectada, pero no se pudo completar la comprobación o instalación.':'No se pudo conectar. Revisa la configuración privada y los permisos de MariaDB.';
    if (http_response_code()!==403) http_response_code(503);
    error_log('IQIA setup failure: '.get_class($e).' / '.(string)$e->getCode());
}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IQIA · Instalación</title><style>body{font:16px system-ui;background:#fafaf9;color:#202124;display:grid;place-items:center;min-height:90vh;margin:0;padding:20px;box-sizing:border-box}main{max-width:480px;width:100%;background:white;padding:24px;border:1px solid #ddd;border-radius:20px;box-sizing:border-box}h1{margin-top:0}p{line-height:1.5}button{background:#166534;color:white;border:0;border-radius:10px;padding:12px 20px;font:inherit;cursor:pointer}a{color:#166534}</style></head><body><main><h1>IQIA · Instalación</h1><p role="status"><?=htmlspecialchars($status,ENT_QUOTES,'UTF-8')?></p>
<?php if($connected && !$ready): ?><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($token,ENT_QUOTES,'UTF-8')?>"><button type="submit">Instalar tablas</button></form><?php endif; ?>
<?php if($ready): ?><p>Empresas, usuarios, conversaciones, mensajes y memoria: estructura disponible.</p><p>La cuenta maestra, autenticación y motor de IA aún no están habilitados.</p><?php endif; ?>
<p><a href="./">Volver a IQIA</a></p></main></body></html>
