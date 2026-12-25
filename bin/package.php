<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
if (!is_file('vendor/autoload.php')) throw new RuntimeException('Install locked dependencies first');
$zip = new ZipArchive();
if ($zip->open($argv[1] ?? '../release.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Use a new output filename');
}
$files = ['config.php','database.php','cron.php','forgot_password.php','health.php','index.php','login.php',
    'logout.php','privacy.php','register.php','renew_session.php','reset_password.php'];
foreach (['admin','patient','includes','assets','vendor'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getFilename() === 'get_oauth_token.php') continue;
        if ($file->isFile() && !$file->isLink() && in_array($file->getExtension(), ['php','css','js','otf','svg','md','json','txt',''],true)) {
            $files[] = str_replace('\\','/', $file->getPathname());
        }
    }
}
sort($files);
foreach ($files as $file) {
    if (!is_file($file) || !$zip->addFile($file,$file)) throw new RuntimeException($file);
}
if (!$zip->close()) exit(1);
echo count($files)." files packaged.\n";
