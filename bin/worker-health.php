<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../database.php';
$stamp = (int)@file_get_contents(LOG_PATH.'/worker.heartbeat');
if (!$stamp || time()-$stamp > 900 || $stamp > time()) {
    fwrite(STDERR, "Worker heartbeat missing or stale.\n");
    exit(1);
}
echo "Worker heartbeat current.\n";
