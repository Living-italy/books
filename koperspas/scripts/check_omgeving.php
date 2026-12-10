<?php
/*
 * Controle van de serveromgeving vanaf de opdrachtregel.
 * Gebruik: php scripts/check_omgeving.php
 * Zonder SSH: log in op /beheer, daar staat dezelfde controle onderaan.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('APP_DIR', dirname(__DIR__));
require APP_DIR . '/vendor/autoload.php';
require APP_DIR . '/src/helpers.php';
require APP_DIR . '/src/db.php';
require APP_DIR . '/src/beheer.php';
foreach (omgeving_check() as [$naam, $waarde, $ok]) {
    printf("%-3s %-32s %s\n", $ok ? 'OK' : '!!', $naam, $waarde);
}
