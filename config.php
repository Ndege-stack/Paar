<?php
if (!defined('PAAR_BOOTSTRAP_OK')) {
    http_response_code(404);
    exit;
}
define('BASE_PATH', __DIR__);
$local = is_file(__DIR__.'/config.local.php') ? require __DIR__.'/config.local.php' : [];
if (!is_array($local)) throw new RuntimeException('Expected an array in config.local.php');
$defaults = [
    'CLINIC_NAME'=>'', 'SUPPORT_EMAIL'=>'', 'SITE_NAME'=>'PAAR', 'SITE_TAGLINE'=>'Patient Adherence and Appointment Reminder System',
    'SITE_URL'=>'http://localhost/paar', 'TIMEZONE'=>'Africa/Nairobi',
    'DB_HOST'=>'127.0.0.1','DB_PORT'=>3306,'DB_NAME'=>'paar_db','DB_USER'=>'paar_app',
    'DB_PASS'=>'','DB_CHARSET'=>'utf8mb4','SESSION_NAME'=>'PAARSESSID','CSRF_TOKEN_KEY'=>'csrf_token',
    'MIN_PASSWORD_LENGTH'=>8, 'DEBUG'=>false, 'ADMIN_EMAIL_OTP'=>false,
    'LOG_PATH'=>__DIR__.'/logs', 'DOSE_GRACE_MINUTES'=>60, 'MEDICATION_WINDOW_MINUTES'=>60,
    'MAIL_HOST'=>'','MAIL_PORT'=>587,'MAIL_USERNAME'=>'','MAIL_PASSWORD'=>'',
    'MAIL_ENCRYPTION'=>'tls','MAIL_FROM'=>'','MAIL_FROM_NAME'=>'PAAR Reminders',
];
foreach ($defaults as $key=>$default) {
    $value = getenv($key);
    if ($value === false) $value = $local[$key] ?? $default;
    if ($key === 'SITE_URL') {
        $value = rtrim($value, '/');
        $parts = parse_url($value);
        if (!filter_var($value, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', ['http','https'], true)
            || array_intersect(['user','pass','query','fragment'], array_keys($parts))) {
            throw new RuntimeException('Invalid SITE_URL');
        }
        $loopback = in_array(strtolower($parts['host']), ['localhost','127.0.0.1','[::1]'], true);
        if (!$loopback) {
            $value = preg_replace('#^http://#', 'https://', $value);
        }
        if (PHP_SAPI !== 'cli' && !$loopback) {
            if ((empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') && ($_SERVER['SERVER_PORT'] ?? 0) != 443) {
                if (in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
                    header('Location: '.$value.'/login.php', true, 302);
                } else {
                    http_response_code(403);
                }
                exit;
            }
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
    if (is_int($default)) {
        $value = filter_var($value, FILTER_VALIDATE_INT);
        if ($value === false || $value < 0) throw new RuntimeException("Invalid setting $key");
    } elseif (is_bool($default)) {
        $value = filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        if ($value === null) throw new RuntimeException("Invalid setting $key");
    }
    define($key,$value);
}
unset($local,$defaults,$key,$default,$value);
date_default_timezone_set(TIMEZONE);
if (!is_dir(LOG_PATH) && !@mkdir(LOG_PATH,0700,true) && !is_dir(LOG_PATH)) {
    error_log('PAAR log directory unavailable');
}
