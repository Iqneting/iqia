<?php
declare(strict_types=1);
require_once __DIR__.'/agent-core.php';

/** Conservative routing: never downgrade a substantive question solely by length. */
function iqia_route(string $message,array $config,array $history=[]): array {
    $m=trim($message);
    $max=$config['openai_reasoning_effort']??'high';
    if(!in_array($max,['low','medium','high','xhigh'],true))$max='high';
    $greeting=(bool)preg_match('/^[¡!¿?\s]*(?:hola|buen(?:os|as)? (?:días|dias|tardes|noches)|gracias|muchas gracias|adiós|adios)[!¡.\s]*$/iu',$m);
    $noWeb=(bool)preg_match('/\b(?:sin (?:usar |consultar |buscar en )?(?:internet|la web)|no (?:busques|consultes|investigues) (?:en )?(?:internet|la web)|no uses (?:internet|la web)|solo (?:con|usa) (?:el texto|la información proporcionada))\b/iu',$m);
    $research=!$noWeb&&(bool)preg_match('/\b(?:investiga(?:r|me|ues|ci[oó]n)?|busca(?:r|me)? (?:en (?:el )?internet|informaci[oó]n)|busques (?:en )?(?:el )?internet|fuentes|verifica en internet|noticias|actualizado|actuales|estudio de mercado|competidores|precio actual|a día de hoy)\b/iu',$m);
    $research=$research||(!$noWeb&&(iqia_core_external_hint($m)||iqia_core_generic_research($m)));
    $edit=!$research&&(bool)preg_match('/^(?:traduce|reescribe|redacta|corrige (?:la ortograf[ií]a|el texto)|resume (?:este texto|lo anterior)|hazlo m[aá]s (?:corto|formal|breve)|ponlo en formato)\b/iu',$m);
    $review=!$greeting&&!$edit&&(bool)preg_match('/\b(?:profundamente|exhaustiv[oa]|auditoría|audita|planifica|plan integral|estrategia integral|revisa críticamente|autocrítica|verifica los cálculos|analiza en profundidad)\b/iu',$m);
    $decision=!$greeting&&!$edit&&(bool)preg_match('/\b(?:qu[eé] (?:me conviene|decisi[oó]n|me recomiendas|har[ií]as)|cu[aá]l (?:conviene|elegir[ií]as|es mejor|es la mejor opci[oó]n)|debo (?:invertir|contratar|despedir|vender|comprar|cerrar|cambiar)|(?:vendo|compro|contrato|invierto|despido) (?:mi|a|el|la|en)|toma una decisi[oó]n|decide entre|elige entre|compara (?:las )?alternativas|eval[uú]a (?:las )?opciones|estrategia (?:integral|rentable|comercial)|recomienda una estrategia)\b/iu',$m);
    if($decision)$review=true;
    $mode=$greeting?'quick':($decision?'decision':($research?'research':($edit?'edit':'reasoning')));
    // Do not infer low effort from short questions. Only explicit trivial or editing requests use lighter budgets.
    $effort=$greeting?'low':$max;
    if($edit&&in_array($max,['high','xhigh'],true)&&strlen($m)<500)$effort='medium';
    // Internal calculations, supplied data and business planning normally need no external calls.
    $external=$research||(bool)preg_match('/\b(?:actualmente|hoy en d[ií]a|vigente|vigentes|últimas noticias|cotizaci[oó]n actual|tipo de cambio|clima|pron[oó]stico|legislaci[oó]n|normativa|ley|reglamento|precio de mercado|versi[oó]n actual|enlace oficial|proveedores cerca|qu[ií]en es el (?:presidente|director))\b/iu',$m);
    $tools=($greeting||$noWeb||$edit||!$external)?[]:[['type'=>'web_search','search_context_size'=>$research?'high':'medium']];
    // Keep high reasoning for consequential and ambiguous requests; only clear transformations use a smaller output ceiling.
    $budget=$greeting?1200:($edit&&strlen($m)<500?4096:12000);
    return ['mode'=>$mode,'effort'=>$effort,'tools'=>$tools,'max_output_tokens'=>$budget,'review'=>$review,'no_web'=>$noWeb,'decision'=>$decision,'external'=>$external];
}
function iqia_route_instructions(array $route): string {
    $base=' Adapta la extensión y profundidad a la tarea. Distingue evidencia, inferencias y supuestos. No adules al usuario; señala riesgos y desacuerdos pertinentes. Cuando la tarea sea compleja, comprueba cálculos, requisitos y coherencia del resultado antes de entregarlo. No reveles razonamiento privado ni afirmes haber revisado algo que no verificaste.';
    if($route['mode']==='research')$base.=' Investiga con varias consultas relevantes y fuentes independientes cuando sea posible; prioriza documentos primarios, fechas de publicación y de los hechos y evidencia pertinente. Compara discrepancias y declara limitaciones. Cita enlaces discretamente, evita repetir las fuentes en el cuerpo y no conviertas una respuesta directa en un informe extenso salvo que el usuario lo pida. No envíes secretos ni datos privados innecesarios a búsquedas externas.';
    if(!empty($route['review']))$base.=' Identifica objetivos, requisitos, dependencias y criterios de aceptación; organiza la tarea en etapas y verifica el resultado. No afirmes que ejecutaste acciones que no están disponibles.';
    if(!empty($route['decision']))$base.=' Considera criterios, restricciones, alternativas y consecuencias. Prioriza la calidad de la decisión frente a complacer al usuario. Cuando detectes una oportunidad o riesgo relevante, señálalo sin desviar el objetivo.';
    return $base;
}
