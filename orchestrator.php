<?php
declare(strict_types=1);

/** Conservative routing: never downgrade a substantive question solely by length. */
function iqia_route(string $message,array $config): array {
    $m=trim($message);
    $max=$config['openai_reasoning_effort']??'high';
    if(!in_array($max,['low','medium','high','xhigh'],true))$max='high';
    $greeting=(bool)preg_match('/^(?:hola|buen(?:os|as)? (?:días|dias|tardes|noches)|gracias|muchas gracias|adiós|adios)[!¡.\s]*$/iu',$m);
    $research=(bool)preg_match('/\b(?:investiga|investigación|busca en internet|fuentes|verifica en internet|noticias|actualizado|actuales|estudio de mercado|competidores)\b/iu',$m);
    $mode=$greeting?'quick':($research?'research':'reasoning');
    $review=!$greeting&&(bool)preg_match('/\b(?:profundamente|exhaustiv[oa]|auditoría|audita|planifica|plan integral|estrategia integral|revisa críticamente|autocrítica|verifica los cálculos|analiza en profundidad)\b/iu',$m);
    return ['mode'=>$mode,'effort'=>$greeting?'low':$max,'tools'=>$greeting?[]:[['type'=>'web_search','search_context_size'=>$research?'high':'medium']],'max_output_tokens'=>$greeting?1200:12000,'review'=>$review];
}
function iqia_route_instructions(array $route): string {
    $base=' Adapta la extensión y profundidad a la tarea. Distingue evidencia, inferencias y supuestos. No adules al usuario; señala riesgos y desacuerdos pertinentes. Cuando la tarea sea compleja, comprueba cálculos, requisitos y coherencia del resultado antes de entregarlo. No reveles razonamiento privado ni afirmes haber revisado algo que no verificaste.';
    if($route['mode']==='research')$base.=' Investiga con varias consultas relevantes y fuentes independientes cuando sea posible; prioriza documentos primarios, fechas y contexto. Compara discrepancias, cita enlaces y declara limitaciones. No envíes secretos ni datos privados innecesarios a búsquedas externas.';
    if(!empty($route['review']))$base.=' Identifica objetivos, requisitos, dependencias y criterios de aceptación; organiza la tarea en etapas y verifica el resultado. No afirmes que ejecutaste acciones que no están disponibles.';
    return $base;
}
