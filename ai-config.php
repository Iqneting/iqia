<?php
declare(strict_types=1);
require_once __DIR__.'/budget.php';
require_once __DIR__.'/saas.php';
function iqia_ai_path(int $company): string {
    if($company<1)throw new RuntimeException('invalid_company');
    return dirname(__DIR__).'/iqia-ai-company-'.$company.'.json';
}
function iqia_ai_config(int $company): array {
    $master=iqia_saas_master_id(iqia_db());
    $path=iqia_ai_path($master);
    if(!is_file($path))return [];
    $raw=file_get_contents($path);
    if($raw===false)throw new RuntimeException('private_config_unreadable');
    $config=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($config))throw new RuntimeException('private_config_invalid');
    if(is_string($config['openai_api_key']??null)&&$config['openai_api_key']!=='')iqia_budget_scope($company,$config['openai_api_key']);
    return $config;
}
function iqia_ai_save(int $company,string $key): void {
    if($company!==iqia_saas_master_id(iqia_db()))throw new DomainException('Configuración exclusiva de IQneting.');
    $path=iqia_ai_path($company);
    $dir=dirname($path);
    if(!is_writable($dir))throw new DomainException('Hostinger no permite escribir fuera de public_html. Se requieren permisos de escritura en la carpeta privada.');
    $temp=$dir.'/.iqia-ai-'.bin2hex(random_bytes(20));
    $old=umask(0077);
    try {
        $fp=fopen($temp,'x');
        if(!$fp)throw new RuntimeException('private_file_create_failed');
        try {
            $config=iqia_ai_config($company)+['openai_model'=>'gpt-6.2-astra','openai_reasoning_effort'=>'high'];
            $config['openai_api_key']=$key;
            $data=json_encode($config,JSON_THROW_ON_ERROR);
            if(fwrite($fp,$data)!==strlen($data)||!fflush($fp))throw new RuntimeException('private_file_write_failed');
        } finally {fclose($fp);}
        if(!chmod($temp,0600)||!rename($temp,$path))throw new RuntimeException('private_file_save_failed');
    } finally {
        umask($old);
        if(is_file($temp))unlink($temp);
    }
}
