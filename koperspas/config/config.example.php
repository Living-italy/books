<?php
/*
 * Koperspas Italië: configuratie.
 *
 * Kopieer dit bestand naar config.php (in dezelfde map) en vul de geheimen in.
 * config.php staat NIET in Git en hoort buiten de webroot (public_html).
 */
return [

    // Volledig adres van de site, zonder schuine streep aan het eind.
    'base_url' => 'https://koperspas.stefsmulders.nl',

    // 'ontwikkeling' toont foutmeldingen op het scherm, 'productie' alleen in storage/logs.
    'omgeving' => 'productie',

    'db' => [
        'host'     => 'localhost',
        'naam'     => 'GEBRUIKER_koperspas',
        'gebruiker'=> 'GEBRUIKER_koperspas',
        'wachtwoord' => '',
    ],

    'mollie' => [
        // test_... tijdens het testen, live_... voor echte verkoop.
        'api_key' => 'test_XXXXXXXXXXXXXXXXXXXXXXXXXXXXXX',
        'api_url' => 'https://api.mollie.com/v2',
        // Betaalmethodes per taal van de bestelling (fase 6: Duits anders).
        'methodes' => [
            'nl' => ['ideal', 'bancontact', 'creditcard'],
            'de' => ['creditcard', 'paypal', 'banktransfer'],
        ],
    ],

    'smtp' => [
        // 'smtp' verstuurt echt, 'log' schrijft de mail naar storage/logs/mail.log (om te testen).
        'modus'      => 'smtp',
        'host'       => 'mail.stefsmulders.nl',
        'poort'      => 465,
        'beveiliging'=> 'ssl',          // 'ssl' bij poort 465, 'tls' bij poort 587
        'gebruiker'  => 'koperspas@stefsmulders.nl',
        'wachtwoord' => '',
        'van_adres'  => 'koperspas@stefsmulders.nl',
        'van_naam'   => 'Stef Smulders',
        'antwoord_adres' => 'info@stefsmulders.nl',
        // Krijgt een kopie (bcc) van elke bevestiging. Leeg laten = geen kopie.
        'kopie_naar' => '',
    ],

    // Alle prijzen in centen.
    'prijzen' => [
        'oprichter'  => 5900,
        'standaard'  => 8900,
        'boek'       => 6900,
        'verlenging' => 2900,
    ],

    // Looptijd van een pas in maanden.
    'pas_maanden' => 24,

    'presale' => [
        // false = bestelformulier dicht, verkooppagina toont "pre-sale gesloten".
        'open' => true,
        // De 24 maanden van een oprichterspas gaan in op deze datum (of later,
        // als iemand na deze datum koopt). Zet op de beoogde lanceerdatum.
        'start_toegang' => '2027-03-01',
        // Uiterste leverdatum zoals beloofd op de verkooppagina.
        'levering_uiterlijk' => '2027-03-10',
        // Maximum aantal oprichterspassen. 0 = geen maximum.
        'maximum' => 0,
    ],

    // Talen die de interface kent, en talen waarin je nu een pas kunt kopen.
    'talen'            => ['nl', 'de'],
    'talen_bestelbaar' => ['nl'],
    'taal_standaard'   => 'nl',

    'beheer' => [
        // Maak een hash met: php scripts/maak_wachtwoord.php 'jouw wachtwoord'
        'wachtwoord_hash' => '',
    ],

    // Contactadres op de site (voettekst, upsell-knoppen).
    'contact_email' => 'info@stefsmulders.nl',

    // Optioneel, alleen op de verkooppagina, pas na toestemming via de cookiemelding.
    'ga4_id'     => '',   // bijvoorbeeld G-XXXXXXX
    'clarity_id' => '',

    // Fase 5 (nog niet in gebruik).
    'anthropic' => [
        'api_key' => '',
        'model'   => 'claude-sonnet-5-5',
        'max_vragen_per_dag' => 30,
    ],
];
