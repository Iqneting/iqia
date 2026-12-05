<?php
declare(strict_types=1);

/** Credentials are loaded exclusively from outside the document root. */
function iqia_db(): PDO {
    $file = dirname(__DIR__) . '/iqia-config.php';
    if (!is_file($file) || !is_readable($file)) {
        throw new RuntimeException('configuration_missing');
    }
    $c = require $file;
    if (!is_array($c)) throw new RuntimeException('configuration_invalid');
    foreach (['host','database','username','password'] as $key) {
        if (!isset($c[$key]) || !is_string($c[$key]) || $c[$key] === '') {
            throw new RuntimeException('configuration_invalid');
        }
    }
    if (!preg_match('/^[a-zA-Z0-9_.:-]+$/D', $c['host']) ||
        !preg_match('/^[a-zA-Z0-9_]+$/D', $c['database'])) {
        throw new RuntimeException('configuration_invalid');
    }
    $port = filter_var($c['port'] ?? 3306, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
    if ($port === false) throw new RuntimeException('configuration_invalid');
    return new PDO(
        'mysql:host=' . $c['host'] . ';port=' . $port . ';dbname=' . $c['database'] . ';charset=utf8mb4',
        $c['username'], $c['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES=>false,
         PDO::ATTR_TIMEOUT=>5]
    );
}
