// /local/scripts/clean_old_logs.php — запуск раз в сутки через cron
<?php
$_SERVER['DOCUMENT_ROOT'] = realpath(__DIR__ . '/../../');
require_once($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_before.php");

$logDir = $_SERVER['DOCUMENT_ROOT'] . '/local/logs/import_notifications.log';
$files = glob($logDir . 'import-notifications-*.log');
$cutoff = strtotime('-30 days');

foreach ($files as $file) {
    if (is_file($file) && filemtime($file) < $_cutoff) {
        unlink($file);
    }
}
