<?php
/*
 * Maak een hash voor het beheerwachtwoord.
 * Gebruik: php scripts/maak_wachtwoord.php 'een lang wachtwoord'
 * Zet de uitkomst in config.php bij 'beheer' => ['wachtwoord_hash' => '...'].
 */
if (PHP_SAPI !== 'cli') { exit; }
$ww = $argv[1] ?? '';
if (strlen($ww) < 12) {
    fwrite(STDERR, "Kies een wachtwoord van minstens 12 tekens.\n");
    exit(1);
}
echo password_hash($ww, PASSWORD_DEFAULT), "\n";
