<?php
// Gemeinsamer Start für alle Einstiegspunkte (api/*, admin/, cron/, tests/).
declare(strict_types=1);

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    exit("Abhängigkeiten fehlen: im Ordner server/ \"composer install\" ausführen.\n");
}
require $autoload;

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');

if (!defined('KK_CONFIG')) {
    $file = __DIR__ . '/config.php';
    if (!is_file($file) && getenv('KK_DOCKER')) {
        $file = __DIR__ . '/config.docker.php'; // lokale Docker-Umgebung
    }
    if (!is_file($file)) {
        http_response_code(500);
        exit("server/config.php fehlt (Vorlage: server/config.sample.php).\n");
    }
    define('KK_CONFIG', $file);
}
KK\Config::load(require KK_CONFIG);

error_reporting(E_ALL);
ini_set('display_errors', KK\Config::get('debug') ? '1' : '0');
ini_set('log_errors', '1');
