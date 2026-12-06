<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Compatibility entrypoint: shared capacity, locks and checkpoint policy. */
$argv[1]='--work-only';
require __DIR__.'/scheduler.php';
