<?php
declare(strict_types=1);
require_once __DIR__.'/agent-core.php';

/** Neutral application capabilities. No natural-language classification here. */
function iqia_route(string $message,array $config,array $history=[]): array {
    $effort=$config['openai_reasoning_effort']??'high';
    return ['mode'=>'reasoning','effort'=>$effort,'tools'=>[],'max_output_tokens'=>12000,'review'=>false,'no_web'=>!empty($config['no_web']),'decision'=>false,'external'=>false];
}
function iqia_route_instructions(array $route): string {
    $base=' Adapta la extensión y profundidad a la tarea. Distingue evidencia, inferencias y supuestos. No adules al usuario; señala riesgos y desacuerdos pertinentes. Cuando la tarea sea compleja, comprueba cálculos, requisitos y coherencia del resultado antes de entregarlo. No reveles razonamiento privado ni afirmes haber revisado algo que no verificaste.';
    if($route['mode']==='research'&&($route['execution_profile']??'')!=='lookup')$base.=' Investiga con varias consultas relevantes y fuentes independientes cuando sea posible; prioriza documentos primarios, fechas de publicación y de los hechos y evidencia pertinente. Compara discrepancias y declara limitaciones. Cita enlaces discretamente, evita repetir las fuentes en el cuerpo y no conviertas una respuesta directa en un informe extenso salvo que el usuario lo pida. No envíes secretos ni datos privados innecesarios a búsquedas externas.';
    if(!empty($route['review']))$base.=' Identifica objetivos, requisitos, dependencias y criterios de aceptación; organiza la tarea en etapas y verifica el resultado. No afirmes que ejecutaste acciones que no están disponibles.';
    if(!empty($route['decision']))$base.=' Considera criterios, restricciones, alternativas y consecuencias. Prioriza la calidad de la decisión frente a complacer al usuario. Cuando detectes una oportunidad o riesgo relevante, señálalo sin desviar el objetivo.';
    return $base;
}
