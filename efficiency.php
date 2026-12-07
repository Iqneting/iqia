<?php
declare(strict_types=1);
require_once __DIR__.'/cognition.php';
/** Execution policy is independent of history size, delivery channel and output length.
 * No keyword routing. A semantic plan determines effort and permissions. */
function iqia_efficient_model(string $main,array $config,string $tier='standard'): string {
    if($main!=='gpt-6.2-astra')return $main;
    return match($tier){
        'advanced'=>$main,
        'focused'=>(string)($config['openai_focused_model']??'gpt-6-luna'),
        default=>(string)($config['openai_fast_model']??'gpt-6.2-sol')
    };
}
function iqia_plan_context(array $history,bool $expanded=false): array {
    $out=[];
    foreach($history as $row){
        if(!in_array($row['role']??'',['user','assistant'],true)||!is_string($row['content']??null))continue;
        $i=count($out);if($i>=30)break;
        $cap=$expanded?($i<12?2000:480):($i<4?1100:160);
        $out[]=['id'=>(int)($row['id']??0),'role'=>$row['role'],'content'=>iqia_clip($row['content'],$cap)];
    }
    return $out;
}
function iqia_plan_sources(array $catalog,bool $expanded=false): array {
    if($expanded)return $catalog;
    return array_map(static function($r){if(is_string($r['analysis']??null))$r['analysis']=iqia_clip($r['analysis'],!empty($r['current'])?700:250);return $r;},$catalog);
}
function iqia_execution_tier(array $route): string {
    if(!empty($route['decision'])||!empty($route['review'])||($route['execution_profile']??'')==='deep'||in_array($route['effort']??'', ['high','xhigh'],true))return 'advanced';
    return 'standard';
}
/** Scope limits automatic context, not the source content selected for the task. */
function iqia_context_profile(string $scope): array {
    return match($scope){
        'self_contained'=>[0,0,0],
        'recent'=>[10000,4,3],
        'relevant'=>[16000,6,3],
        default=>[64000,30,20]
    };
}
function iqia_estimated_text_usd(string $model,?int $input,?int $output,int $cached=0,int $writes=0): ?float {
    // Standard short-context list rates, USD/1M tokens, 2026-12-06.
    $prices=['gpt-6.2-astra'=>[8.0,.4,40.0],'gpt-6.2-sol'=>[2.0,.1,10.0],'gpt-6.1-terra'=>[1.0,.05,5.0],'gpt-6-luna'=>[.1,.01,.5]];
    if(!isset($prices[$model])||$input===null||$output===null||$input>272000)return null;
    [$in,$read,$out]=$prices[$model];$cached=min($input,max(0,$cached));
    // Cache writes have lifetime-dependent prices: do not guess if charged writes were reported.
    if($writes>0)return null;
    return (($input-$cached)*$in+$cached*$read+$output*$out)/1000000;
}

/** Direct answer is model-generated, never a keyword rule or fixed response.
 * All stateful, sensitive and tool-bearing routes must take the normal executor. */
function iqia_direct_answer(array $plan,array $route,bool $private=false): ?string {
    $answer=$plan['direct_answer']??'';
    if($private||empty($plan['semantic'])||!is_string($answer)||trim($answer)===''||strlen($answer)>1600)return null;
    if(($plan['delivery']??'')!=='conversation'||($plan['context_scope']??'')!=='self_contained'||($plan['mode']??'')!=='quick'||($plan['reasoning_effort']??'')!=='low'||($plan['artifact']??'none')!=='none')return null;
    foreach(['external','clarify','review','remember','task_objective','cancel_targets','existing_source_ids','attachment_ids','attachment_reread_ids'] as $flag)if(!empty($plan[$flag]))return null;
    if(!empty($route['decision'])||!empty($route['tools'])||!empty($route['review']))return null;
    return trim($answer);
}
