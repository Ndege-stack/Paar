<?php
define('PAAR_RENEWAL', true);
require_once __DIR__.'/includes/auth_check.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{}');
}
if (!is_logged_in()) { http_response_code(401); exit('{}'); }
verify_csrf();
$_SESSION['last_active'] = time();
echo json_encode(['expires'=>$_SESSION['last_active']+SESSION_IDLE_SECONDS, 'now'=>time()]);
