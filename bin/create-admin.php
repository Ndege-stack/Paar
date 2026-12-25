<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/auth_check.php';
$pdo = db();
if ($pdo->query("SELECT 1 FROM users WHERE role='admin' LIMIT 1")->fetchColumn()) {
    exit("An administrator already exists.\n");
}
$email = trim($argv[1] ?? '');
if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>100) {
    fwrite(STDERR,"Usage: php bin/create-admin.php admin@example.org\n");
    exit(1);
}
$password = 'A9a' . bin2hex(random_bytes(16));
$pdo->prepare("INSERT INTO users (name,email,password,role,status)
    VALUES ('Administrator',?,?,'admin','active')")->execute([$email,password_hash($password,PASSWORD_DEFAULT)]);
echo "Temporary password (change on first login): $password\n";
