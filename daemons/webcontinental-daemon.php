<?php

require_once __DIR__ . '/../src/WebcontinentalScraper.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/TelegramClient.php';
require_once __DIR__ . '/../src/Models/WebcontinentalStateModel.php';
require_once __DIR__ . '/../src/Services/WebcontinentalService.php';

use Models\WebcontinentalStateModel;
use Services\WebcontinentalService;

$dbConfig      = require __DIR__ . '/../config/database.php';
$telConfig     = require __DIR__ . '/../config/telegram.php';
$webContConfig = require __DIR__ . '/../config/webcontinental.php';

date_default_timezone_set('America/Sao_Paulo');

$webcontScraper = new WebcontinentalScraper($webContConfig);
$telegramClient = new TelegramClient($telConfig + $webContConfig);

$db             = (new Database($dbConfig))->getConnection();
$model          = new WebcontinentalStateModel($db);
$service        = new WebcontinentalService($model, $telegramClient);

echo "[!] Iniciando Daemon da Webcontinental...\n";

while (true) {
    try {
        $db->query('SELECT 1');
    } catch (PDOException $e) {
        echo '[' . date('H:i:s') . "] Conexão com o banco perdida. Reconectando...\n";
        $db      = (new Database($dbConfig))->getConnection();
        $model   = new WebcontinentalStateModel($db);
        $service = new WebcontinentalService($model, $telegramClient);
    }

    echo '[' . date('H:i:s') . "] Consultando a primeira caixa da vitrine...\n";
    try {
        $box = $webcontScraper->fetchFeaturedBox();
        $service->processBox($box);
    } catch (Exception $e) {
        echo '[' . date('H:i:s') . '] [FALHA WEBCONTINENTAL] ' . $e->getMessage() . "\n";
    }

    $scanInterval = rand(2, 4);
    echo '[' . date('H:i:s') . "] Próxima consulta em {$scanInterval} segundos...\n----------------------\n";
    sleep($scanInterval);
}
