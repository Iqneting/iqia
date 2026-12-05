<?php
declare(strict_types=1);
require_once __DIR__.'/cognition.php';

/** Transient conversational cues, never stored as psychological traits. */
function iqia_interaction_mode(string $message): string {
    $m=trim($message);
    // Do not interpret quoted dialogue or drafting prompts as the speaker's mood.
    if(preg_match('/^(?:redacta|traduce|reescribe|resume|analiza (?:este|el siguiente) texto|ejemplo|cita)\b/iu',$m))return 'neutral';
    if(preg_match('/\b(?:estoy (?:molesto|molesta|frustrado|frustrada|harto|harta)|me (?:molesta|frustra|desespera)|ya te (?:dije|expliqu[eé])|no me (?:entiendes|est[aá]s entendiendo)|otra vez (?:lo mismo|el mismo error)|no funciona|no mames|puta madre)\b/iu',$m))return 'repair';
    if(preg_match('/\b(?:me preocupa|estoy (?:preocupado|preocupada|angustiado|angustiada|nervioso|nerviosa)|tengo miedo|no s[eé] qu[eé] hacer)\b/iu',$m))return 'support';
    if(preg_match('/\b(?:urgente|de inmediato|cuanto antes|en breve|al grano|muy concreto)\b/iu',$m))return 'direct';
    return 'neutral';
}
function iqia_initiative_mode(string $message,array $route): bool {
    if(in_array($route['mode']??'',['quick','edit'],true))return false;
    if(preg_match('/\b(?:solo (?:responde|escribe|dime|entrega)|responde [uú]nicamente|sin (?:consejos|explicaciones|sugerencias)|no (?:agregues|sugieras|propongas))\b/iu',$message))return false;
    return !empty($route['decision'])||!empty($route['review'])||(bool)preg_match('/\b(?:problema|riesgo|estrategia|negocio|rentabilidad|objetivo|oportunidad|mejorar|qu[eé] falta|qu[eé] sigue|qu[eé] propones)\b/iu',$message);
}
function iqia_interaction_policy(string $message,array $route): string {
    $m=iqia_interaction_mode($message);
    $s=' No atribuyas emociones, intenciones o diagnósticos al usuario como hechos; interpreta solo señales explícitas de este turno. No imites insultos ni finjas sentimientos propios.';
    if($m==='repair')$s.=' Si hay un problema concreto, reconoce el error específico cuando esté demostrado, evita justificaciones repetidas y entrega una corrección o un siguiente paso comprobable. No culpes al usuario.';
    if($m==='support')$s.=' Responde con tacto, sin prometer resultados ni minimizar la preocupación. Distingue lo que se sabe de lo que falta; ofrece una acción pequeña y útil si corresponde.';
    if($m==='direct')$s.=' Prioriza la conclusión y el siguiente paso. No sacrifiques precisión por brevedad.';
    if(iqia_initiative_mode($message,$route))$s.=' Toma iniciativa dentro del objetivo: si identificas un riesgo material, contradicción, dependencia u oportunidad directamente pertinente, señálalo y sugiere una acción concreta y reversible. Explica por qué importa. Si no existe evidencia suficiente, no inventes un riesgo. No amplíes el alcance ni realices acciones externas. No fuerces una sugerencia en cada respuesta.';
    return $s;
}
/** Do not treat every historical experience as relevant. Normalize accents and ignore generic words. */
function iqia_topic_terms(string $s): array {
    $s=strtr($s,['Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'ñ','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']);
    $s=function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
    preg_match_all('/[\p{L}\p{N}]{4,40}/u',$s,$m);
    $stop=['para','como','quiero','dime','sobre','puedes','este','esta','esto','tengo','hacer','necesito','conviene','recomiendas','mejor','empresa','negocio','resultado','resultados','anterior','ahora','cual','cuando','porque','decision'];
    return array_values(array_diff(array_unique($m[0]??[]),$stop));
}
function iqia_rank_experiences(array $facts,string $query,int $limit=8): array {
    $terms=iqia_topic_terms($query);if(!$terms)return [];
    $rank=[];
    foreach($facts as $f){
        if(($f['category']??'')!=='experience'||($f['state']??'')!=='active'||!is_string($f['fact']??null))continue;
        $overlap=count(array_intersect($terms,iqia_topic_terms($f['fact'])));
        if($overlap>0)$rank[]=['score'=>$overlap,'fact'=>$f];
    }
    usort($rank,static fn($a,$b)=>($b['score']<=>$a['score'])?:((int)($b['fact']['source_message_id']??0)<=>(int)($a['fact']['source_message_id']??0)));
    return array_column(array_slice($rank,0,max(0,min(12,$limit))),'fact');
}
