<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Compatibility entrypoint: no independent paid learning policy. */
$argv[1]='--maintenance-only';
require __DIR__.'/scheduler.php';
