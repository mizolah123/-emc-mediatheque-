<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Garde-fou : les tests réinitialisent la base. Hors environnement « test », on refuse de
// démarrer, pour ne jamais vider la base de développement (incident réel du 1er décembre :
// APP_ENV=dev exporté par Docker avait pris le dessus).
if (($_SERVER['APP_ENV'] ?? null) !== 'test' || ($_ENV['APP_ENV'] ?? 'test') !== 'test') {
    fwrite(STDERR, "Refus : les tests doivent tourner avec APP_ENV=test.\n");
    exit(1);
}
