<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../database.php';
require_once __DIR__.'/../includes/helpers.php';
if (!worker_current()) {
    fwrite(STDERR, "Worker heartbeat missing or stale.\n");
    exit(1);
}
echo "Worker heartbeat current.\n";
