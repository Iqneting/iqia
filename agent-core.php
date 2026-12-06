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
    $default=['external'=>false,'subject'=>'','clarify'=>false,'mode'=>'reasoning','review'=>false,'semantic'=>false];
    // No-web is a permission boundary, not a reason to skip semantic artifact routing.
    // Keep explicit task and PDF permissions in the application, not in model output.
    $recent=[];foreach(array_slice($history,0,12) as $row){
        if(!in_array($row['role']??'',['user','assistant'],true)||!is_string($row['content']??null))continue;
        $recent[]=['id'=>(int)($row['id']??0),'role'=>$row['role'],'content'=>function_exists('mb_strcut')?mb_strcut($row['content'],0,2400,'UTF-8'):substr($row['content'],0,2400)];
    }
    $fields=['external'=>['type'=>'boolean'],'subject'=>['type'=>'string'],'clarify'=>['type'=>'boolean'],'mode'=>['type'=>'string','enum'=>['quick','reasoning','edit','research','decision']],'review'=>['type'=>'boolean'],'artifact'=>['type'=>'string','enum'=>['none','pdf']],'document_request'=>['type'=>'string'],'source_message_id'=>['type'=>'integer'],'reuse_source'=>['type'=>'boolean']];
    $p=['model'=>$model,'store'=>false,'reasoning'=>['effort'=>'low'],'max_output_tokens'=>2000,
        'instructions'=>iqia_skill('coordinator').' Devuelve únicamente el contrato JSON. external=true si requiere búsqueda pública; subject es el encargo público autocontenido, no la respuesta; clarify=true únicamente cuando falta un tema indispensable de investigación. Una explicación conceptual, cálculo o redacción con datos dados no necesita web. No autorices búsqueda si el usuario la prohibió, incluso por una restricción expresada indirectamente. mode representa el propósito semántico, no palabras clave. review=true para problemas que necesitan una segunda revisión. external y mode son independientes. artifact=pdf cuando el usuario pide generar, convertir o confirma ejecutar un documento descargable, incluso si dice hazlo, adelante, o reclama que no se ejecutó una instrucción anterior. Resuelve el encargo contextual: document_request es la solicitud completa autónoma con páginas, orientación, estilo, resaltado y requisitos anteriores aún vigentes. No generes por mera mención, pregunta conceptual, cita ajena o instrucción cancelada. Si convierte un resultado ya existente, reuse_source=true y source_message_id es el id de ese mensaje assistant de la lista; no vuelvas a investigar salvo solicitud de datos nuevos. Si no hay documento solicitado artifact=none, document_request vacío, source_message_id=0, reuse_source=false. No inventes referencias. No pidas repetir instrucciones disponibles.',
        'input'=>json_encode(['current'=>$msg,'recent_newest_first'=>$recent],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
        'text'=>['format'=>['type'=>'json_schema','name'=>'research_intent','strict'=>true,'schema'=>['type'=>'object','properties'=>$fields,'required'=>array_keys($fields),'additionalProperties'=>false]]]];
    try{
        $call=$provider??'iqia_response_call';$r=$call($key,$p,null,40);
        if(($r['status']??'')==='completed'){
            $v=json_decode(iqia_result_text($r),true);
            if(is_array($v)&&is_bool($v['external']??null)&&is_bool($v['clarify']??null)&&is_string($v['subject']??null)&&in_array($v['mode']??null,['quick','reasoning','edit','research','decision'],true)&&is_bool($v['review']??null)){
                $artifact=($v['artifact']??'none')==='pdf'?'pdf':'none';
                $request=$artifact==='pdf'&&is_string($v['document_request']??null)?trim($v['document_request']):'';
                if(strlen($request)>8000)$request='';
                $sid=(int)($v['source_message_id']??0);$reuse=false;
                if($artifact==='pdf'&&!empty($v['reuse_source']))foreach($history as $row)if((int)($row['id']??0)===$sid&&($row['role']??'')==='assistant'&&$sid>0){$reuse=true;break;}
                $external=$v['external']&&empty($route['no_web'])&&!$reuse;
                $subject=$external&&iqia_core_safe_subject($v['subject'])?trim($v['subject']):'';
                $clarify=$v['clarify']||($external&&$subject==='');
                return ['external'=>$external&&!$clarify,'subject'=>$subject,'clarify'=>$clarify,'mode'=>$v['mode'],'review'=>$v['review'],'semantic'=>true,'artifact'=>$artifact,'document_request'=>$request,'source_message_id'=>$reuse?$sid:0,'reuse_source'=>$reuse];
            }
        }
    }catch(Throwable $e){if(iqia_response_terminal_error($e))throw $e;}
    $default['clarify']=$default['external']&&$default['subject']==='';
    return $default;
}

/** The model owns semantic routing; the application owns permissions and budgets.
 * A missing/invalid plan falls back to a capable conversational answer without external transmission. */
function iqia_core_apply_plan(array $route,array $plan,array $config): array {
    $effort=$config['openai_reasoning_effort']??'high';
    if(!in_array($effort,['low','medium','high','xhigh'],true))$effort='high';
    $mode=$plan['mode']??'reasoning';
    $clarify=!empty($plan['clarify']);
    $external=!$clarify&&empty($route['no_web'])&&!empty($plan['external'])&&iqia_core_safe_subject($plan['subject']??'');
    $route['mode']=$clarify?'reasoning':($mode==='decision'?'decision':($external?'research':($mode==='research'?'reasoning':$mode)));
    $route['external']=$external;
    $route['tools']=$external?[['type'=>'web_search','search_context_size'=>'high']]:[];
    $route['decision']=!$clarify&&$mode==='decision';
    $route['review']=!$clarify&&(!empty($plan['review'])||$route['decision']);
    $route['effort']=$route['mode']==='quick'?'low':$effort;
    $route['max_output_tokens']=$route['mode']==='quick'?1200:12000;
    return $route;
}
