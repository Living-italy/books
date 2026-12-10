<?php
/*
 * Koperspas Italië: front controller. Elk verzoek komt hier binnen (zie .htaccess).
 *
 * APP_DIR is de map met config/, src/, lang/, content/, vendor/ en storage/.
 * Lokaal is dat de map boven public/. Op de server staat de app in een map
 * "koperspas" naast public_html (zie DEPLOY.md); die wordt hieronder vanzelf gevonden.
 */

declare(strict_types=1);

$app = dirname(__DIR__);
if (!is_dir($app . '/src')) {
    $app = dirname(__DIR__) . '/koperspas';
}
define('APP_DIR', $app);

require APP_DIR . '/vendor/autoload.php';
require APP_DIR . '/src/helpers.php';
require APP_DIR . '/src/db.php';
require APP_DIR . '/src/mollie.php';
require APP_DIR . '/src/mail.php';
require APP_DIR . '/src/bestelling.php';
require APP_DIR . '/src/beheer.php';

date_default_timezone_set('Europe/Rome');
$ontwikkeling = config('omgeving') === 'ontwikkeling';
ini_set('display_errors', $ontwikkeling ? '1' : '0');
error_reporting(E_ALL);

// Veiligheidskoppen. GA4/Clarity alleen toegestaan als ze in config staan.
$extra_script = [];
$extra_connect = [];
if (config('ga4_id')) {
    $extra_script[] = 'https://www.googletagmanager.com';
    $extra_connect[] = 'https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com';
}
if (config('clarity_id')) {
    $extra_script[] = 'https://www.clarity.ms https://*.clarity.ms';
    $extra_connect[] = 'https://*.clarity.ms';
}
header("Content-Security-Policy: default-src 'self'; script-src 'self' " . implode(' ', $extra_script)
    . "; style-src 'self'; img-src 'self' data: https:; font-src 'self'; connect-src 'self' " . implode(' ', $extra_connect)
    . "; frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://www.mollie.com");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');

set_exception_handler(function (Throwable $fout) use ($ontwikkeling) {
    logboek('fout', get_class($fout) . ': ' . $fout->getMessage() . ' in ' . $fout->getFile() . ':' . $fout->getLine());
    if (headers_sent()) {
        return;
    }
    if ($ontwikkeling) {
        http_response_code(500);
        echo '<pre>' . e((string) $fout) . '</pre>';
        return;
    }
    view('fout', ['titel' => t('fout.algemeen.titel'), 'tekst' => t('fout.algemeen.tekst')], 500);
});

// Taal: ?taal=de zet de interfacetaal voor deze sessie.
start_sessie();
if (isset($_GET['taal']) && in_array($_GET['taal'], config('talen', ['nl']), true)) {
    $_SESSION['taal'] = $_GET['taal'];
}
taal($_SESSION['taal'] ?? config('taal_standaard', 'nl'));

$pad = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

switch (true) {

    /* ---------- Verkoop ---------- */

    case $pad === '/' && $methode === 'GET':
        $oud = $_SESSION['bestel_oud'] ?? [];
        $fouten = $_SESSION['bestel_fouten'] ?? [];
        unset($_SESSION['bestel_oud'], $_SESSION['bestel_fouten']);
        view('verkoop', ['open' => presale_open(), 'oud' => $oud, 'fouten' => $fouten]);

    case $pad === '/bestellen' && $methode === 'POST':
        controleer_csrf();
        [$checkout, $fouten] = start_bestelling($_POST);
        if ($checkout) {
            redirect($checkout);
        }
        $_SESSION['bestel_fouten'] = $fouten;
        $_SESSION['bestel_oud'] = ['email' => (string) ($_POST['email'] ?? ''), 'taal' => (string) ($_POST['taal'] ?? '')];
        redirect('/#bestellen');

    case $pad === '/bedankt' && $methode === 'GET':
        // De koper komt terug van Mollie. We kijken zelf bij Mollie wat de status is,
        // zodat dit ook werkt als de webhook (nog) niet is binnengekomen.
        $mollie_id = (string) ($_SESSION['laatste_betaling'] ?? '');
        $betaling = null;
        if ($mollie_id !== '') {
            try {
                $betaling = verwerk_betaling($mollie_id);
            } catch (Throwable $f) {
                logboek('fout', 'Bedankpagina: ' . $f->getMessage());
                $betaling = db_rij('SELECT * FROM payments WHERE mollie_id = ?', [$mollie_id]);
            }
        }
        view('bedankt', ['betaling' => $betaling]);

    case $pad === '/webhook/mollie' && $methode === 'POST':
        // Mollie stuurt alleen het id. Al het andere halen we zelf op.
        $id = (string) ($_POST['id'] ?? '');
        try {
            // Ook bij een onbekend id 200: zo leert niemand iets door te raden.
            verwerk_betaling($id);
            http_response_code(200);
        } catch (InvalidArgumentException $f) {
            http_response_code(400);
        } catch (Throwable $f) {
            logboek('fout', 'Webhook ' . $id . ': ' . $f->getMessage());
            http_response_code(500); // Mollie probeert het later opnieuw
        }
        exit;

    /* ---------- Vaste pagina's (teksten levert Stef) ---------- */

    case in_array($pad, ['/voorwaarden', '/privacy', '/colofon', '/disclaimer'], true) && $methode === 'GET':
        $naam = ltrim($pad, '/');
        view('pagina', ['naam' => $naam]);

    /* ---------- Beheer ---------- */

    case $pad === '/beheer/inloggen' && $methode === 'GET':
        view('beheer_inloggen', ['fout' => false, 'geen_hash' => config('beheer.wachtwoord_hash') === '']);

    case $pad === '/beheer/inloggen' && $methode === 'POST':
        controleer_csrf();
        if (beheer_inloggen((string) ($_POST['wachtwoord'] ?? ''))) {
            redirect('/beheer');
        }
        view('beheer_inloggen', ['fout' => true, 'geen_hash' => config('beheer.wachtwoord_hash') === ''], 401);

    case $pad === '/beheer/uitloggen' && $methode === 'POST':
        controleer_csrf();
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('/beheer/inloggen');

    case $pad === '/beheer' && $methode === 'GET':
        vereis_beheer();
        $melding = $_SESSION['beheer_melding'] ?? '';
        unset($_SESSION['beheer_melding']);
        view('beheer', ['cijfers' => beheer_cijfers(), 'omgeving' => omgeving_check(), 'melding' => $melding]);

    case $pad === '/beheer/export.csv' && $methode === 'GET':
        vereis_beheer();
        beheer_export_csv();

    case $pad === '/beheer/terugbetaald' && $methode === 'POST':
        vereis_beheer();
        controleer_csrf();
        $ok = beheer_markeer_terugbetaald((int) ($_POST['payment_id'] ?? 0));
        $_SESSION['beheer_melding'] = $ok ? t('beheer.terug.gedaan') : t('beheer.terug.niets');
        redirect('/beheer');

    case $pad === '/beheer/controleer' && $methode === 'POST':
        // Status van één betaling opnieuw bij Mollie ophalen (handig als een webhook gemist is).
        vereis_beheer();
        controleer_csrf();
        try {
            verwerk_betaling((string) ($_POST['mollie_id'] ?? ''));
            $_SESSION['beheer_melding'] = t('beheer.controleer.gedaan');
        } catch (Throwable $f) {
            $_SESSION['beheer_melding'] = t('beheer.controleer.mislukt');
            logboek('fout', 'Beheer controleer: ' . $f->getMessage());
        }
        redirect('/beheer');

    default:
        view('fout', ['titel' => t('fout.404.titel'), 'tekst' => t('fout.404.tekst')], 404);
}
