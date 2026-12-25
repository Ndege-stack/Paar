<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require 'includes/security.php';
if (DB_NAME !== 'paar_test' || DB_HOST !== '127.0.0.1' || DB_PORT !== 33971) exit(1);
if (login_lockout_seconds('test@example.org') !== 0) exit(1);
for ($i=0; $i<5; $i++) record_login_attempt('lock@example.org', false);
if (login_lockout_seconds('lock@example.org') < 1) exit(1);
db()->exec("DELETE FROM login_attempts WHERE success=0");
$token = create_password_reset(2);
$other = create_password_reset(2);
if (!$token || !$other || !consume_password_reset($token,'NewFixture9!')
    || consume_password_reset($token,'ReuseFixture9!') || find_valid_password_reset($other)) exit(1);
for ($i=1; $i<=6; $i++) {
    if ((request_wait('reset','test@example.org') > 0) !== ($i===6)) exit(1);
}
$user = db()->query('SELECT * FROM users WHERE user_id=1')->fetch();
$_SESSION['challenge'] = [hash('sha256',$user['password'].'|'.$user['email']),password_hash('123456',PASSWORD_DEFAULT),time()+60];
if (admin_code($user,'123456') !== null || admin_code($user,'123456') === null) exit(1);
