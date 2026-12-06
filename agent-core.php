<?php
declare(strict_types=1);
function iqia_skill(string $name): string {
    static $cache=[];
    if(!in_array($name,['coordinator','researcher','analyst','documentalist','verifier'],true))throw new LogicException('unknown_skill');
    if(isset($cache[$name]))return $cache[$name];
    $raw=file_get_contents(__DIR__.'/.agents/skills/'.$name.'/SKILL.md');
    if(!is_string($raw)||strlen($raw)>12000||!preg_match('/^---\R.*?\R---\R(.*)$/s',$raw,$m))throw new RuntimeException('skill_unavailable');
    return $cache[$name]=trim($m[1]);
}
function iqia_core_normalize(string $s): string {
    return strtolower(strtr($s,['Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']));
}
function iqia_core_external_hint(string $m): bool {
    $s=iqia_core_normalize($m);
    return (bool)preg_match('/\b(?:busca(?:r|me|lo|la)?|investig(?:a(?:r|me|lo|la)?|ues|acion(?:es)?)|averigua|indaga|localiza|encuentra|consulta|verifica)\b.{0,160}\b(?:informacion|datos|empresa|negocio|internet|web|google|redes|noticias|perfil|mercado|competencia|precio|fuentes|publicaciones|ubicacion)\b/isu',$s)
        ||(bool)preg_match('/^\s*[¿¡]?\s*(?:quien(?:es)? (?:es|son)|que sabes (?:de|sobre)|donde (?:esta|queda|se encuentra)|cuanto cuesta)\b/iu',$s);
}
function iqia_core_generic_research(string $m): bool {
    return (bool)preg_match('/^(?:(?:haz|realiza|hace|quiero|necesito|dame)\s+(?:me\s+)?(?:una\s+)?investigacion(?:\s+(?:mas\s+)?(?:profunda|detallada|exhaustiva|completa))?|(?:investiga|busca|amplia|profundiza)(?:\s+(?:mas|eso|lo anterior|a fondo))?)\s*[.!?]*$/iu',trim(iqia_core_normalize($m)));
}
function iqia_core_safe_subject(string $s): bool {
    return trim($s)!==''&&strlen($s)<=1800&&!preg_match('~https?://[^\s]*[?&](?:key|token|secret)=|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|\b(?:api[_ -]?key|contrase(?:ñ|n)a|password|secreto|bearer)\b|\b(?:\d[ .-]?){10,}\b~iu',$s);
}
function iqia_core_fallback_subject(string $msg,array $history): string {
    if(!iqia_core_generic_research($msg))return iqia_core_safe_subject($msg)?$msg:'';
    foreach(array_slice($history,0,8) as $row){
        if(($row['role']??'')!=='user'||!is_string($row['content']??null))continue;
        $s=trim($row['content']);
        if(iqia_core_generic_research($s))continue;
        return iqia_core_external_hint($s)&&iqia_core_safe_subject($s)?$s."\nAmpliación solicitada: ".$msg:'';
    }
    return '';
}
function iqia_core_plan(string $key,string $model,string $msg,array $history,array $route,?callable $provider=null): array {
    $default=['external'=>!empty($route['tools']),'subject'=>iqia_core_fallback_subject($msg,$history),'clarify'=>false];
    if(!empty($route['no_web'])||in_array($route['mode'],['quick','edit'],true))return ['external'=>false,'subject'=>'','clarify'=>false];
    // Keep explicit task and PDF permissions in the application, not in model output.
    $recent=[];foreach(array_slice($history,0,6) as $row){
        if(!in_array($row['role']??'',['user','assistant'],true)||!is_string($row['content']??null))continue;
        $recent[]=['role'=>$row['role'],'content'=>function_exists('mb_strcut')?mb_strcut($row['content'],0,1400,'UTF-8'):substr($row['content'],0,1400)];
    }
    $fields=['external'=>['type'=>'boolean'],'subject'=>['type'=>'string'],'clarify'=>['type'=>'boolean']];
    $p=['model'=>$model,'store'=>false,'reasoning'=>['effort'=>'low'],'max_output_tokens'=>1100,
        'instructions'=>iqia_skill('coordinator').' Devuelve únicamente el contrato JSON. external=true si requiere búsqueda pública; subject es el encargo público autocontenido, no la respuesta; clarify=true únicamente cuando falta un tema indispensable de investigación. Una explicación conceptual, cálculo o redacción con datos dados no necesita web. No autorices búsqueda si el usuario la prohibió.',
        'input'=>json_encode(['current'=>$msg,'recent_newest_first'=>$recent],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
        'text'=>['format'=>['type'=>'json_schema','name'=>'research_intent','strict'=>true,'schema'=>['type'=>'object','properties'=>$fields,'required'=>array_keys($fields),'additionalProperties'=>false]]]];
    try{
        $call=$provider??'iqia_response_call';$r=$call($key,$p,null,18);
        if(($r['status']??'')==='completed'){
            $v=json_decode(iqia_result_text($r),true);
            if(is_array($v)&&is_bool($v['external']??null)&&is_bool($v['clarify']??null)&&is_string($v['subject']??null)){
                $external=$v['external']||$default['external'];
                if(!$external)return ['external'=>false,'subject'=>'','clarify'=>false];
                $subject=iqia_core_safe_subject($v['subject'])?trim($v['subject']):$default['subject'];
                return ['external'=>true,'subject'=>$subject,'clarify'=>$v['clarify']||$subject===''];
            }
        }
    }catch(Throwable $e){if(iqia_response_terminal_error($e))throw $e;}
    $default['clarify']=$default['external']&&$default['subject']==='';
    return $default;
}
