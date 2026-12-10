<?php
/*
 * /beheer: alleen voor Stef. Afgeschermd met het wachtwoord uit config (als hash).
 */

function beheer_ingelogd(): bool
{
    start_sessie();
    return !empty($_SESSION['beheer']) && ($_SESSION['beheer_tot'] ?? 0) > time();
}

function vereis_beheer(): void
{
    if (!beheer_ingelogd()) {
        redirect('/beheer/inloggen');
    }
    $_SESSION['beheer_tot'] = time() + 4 * 3600;
}

function beheer_inloggen(string $wachtwoord): bool
{
    $hash = (string) config('beheer.wachtwoord_hash');
    if ($hash === '' || !binnen_limiet('beheer', ip_adres(), 10, 3600)) {
        return false;
    }
    if (!password_verify($wachtwoord, $hash)) {
        sleep(1);
        return false;
    }
    start_sessie();
    session_regenerate_id(true);
    $_SESSION['beheer'] = true;
    $_SESSION['beheer_tot'] = time() + 4 * 3600;
    return true;
}

/** Cijfers voor de beheerpagina. */
function beheer_cijfers(): array
{
    $per_type = db_alle(
        "SELECT type, COUNT(*) AS aantal, SUM(prijs_cent) AS omzet
         FROM passes WHERE status <> 'terugbetaald' GROUP BY type"
    );
    $per_week = db_alle(
        "SELECT YEARWEEK(p.paid_at, 3) AS week, MIN(DATE(p.paid_at)) AS vanaf, COUNT(*) AS aantal, SUM(p.bedrag_cent) AS omzet
         FROM payments p WHERE p.paid_at IS NOT NULL AND p.status <> 'terugbetaald'
         GROUP BY YEARWEEK(p.paid_at, 3) ORDER BY week DESC LIMIT 12"
    );
    $betalingen = db_alle(
        'SELECT p.*, ps.id AS pas_id, ps.status AS pas_status
         FROM payments p LEFT JOIN passes ps ON ps.payment_id = p.id
         ORDER BY p.created_at DESC LIMIT 200'
    );
    $open = (int) db_waarde("SELECT COUNT(*) FROM payments WHERE paid_at IS NULL AND status IN ('open','pending','authorized')");
    $terug = db_rij("SELECT COUNT(*) AS aantal, COALESCE(SUM(prijs_cent),0) AS bedrag FROM passes WHERE status = 'terugbetaald'");

    return [
        'oprichters'  => aantal_oprichters(),
        'omzet'       => (int) db_waarde("SELECT COALESCE(SUM(prijs_cent),0) FROM passes WHERE status <> 'terugbetaald'"),
        'per_type'    => $per_type,
        'per_week'    => $per_week,
        'betalingen'  => $betalingen,
        'open'        => $open,
        'terug'       => $terug,
    ];
}

/** CSV met betaalde bestellingen (e-mailadres, type, bedrag, datum, status). */
function beheer_export_csv(): never
{
    $rijen = db_alle(
        "SELECT p.email, p.taal, p.pass_type, p.bedrag_cent, p.paid_at, p.mollie_id, ps.status, ps.start_at, ps.eind_at
         FROM payments p JOIN passes ps ON ps.payment_id = p.id
         ORDER BY p.paid_at"
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="koperspas-kopers-' . date('Y-m-d') . '.csv"');
    $uit = fopen('php://output', 'w');
    fwrite($uit, "\xEF\xBB\xBF"); // BOM, zodat Excel de accenten goed toont
    fputcsv($uit, ['email', 'taal', 'type', 'bedrag', 'betaald_op', 'mollie_id', 'status', 'start', 'eind'], ';');
    foreach ($rijen as $r) {
        fputcsv($uit, [
            $r['email'], $r['taal'], $r['pass_type'],
            number_format($r['bedrag_cent'] / 100, 2, ',', ''),
            $r['paid_at'], $r['mollie_id'], $r['status'], $r['start_at'], $r['eind_at'],
        ], ';');
    }
    fclose($uit);
    exit;
}

/**
 * Markeer een betaling als terugbetaald. Het geld zelf gaat terug via het Mollie-dashboard;
 * dit zet alleen pas en betaling op 'terugbetaald' zodat de telling klopt en de toegang vervalt.
 */
function beheer_markeer_terugbetaald(int $payment_id): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    $n = db_doe("UPDATE passes SET status = 'terugbetaald' WHERE payment_id = ? AND status <> 'terugbetaald'", [$payment_id]);
    db_doe("UPDATE payments SET status = 'terugbetaald' WHERE id = ? AND paid_at IS NOT NULL", [$payment_id]);
    $pdo->commit();
    logboek('betalingen', "betaling $payment_id handmatig als terugbetaald gemarkeerd");
    return $n > 0;
}

/** Controle van de serveromgeving (punt 1 van de werkwijze). */
function omgeving_check(): array
{
    $r = [];
    $r[] = ['PHP-versie', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>=')];
    foreach (['pdo_mysql', 'curl', 'openssl', 'mbstring', 'json'] as $ext) {
        $r[] = ['PHP-extensie ' . $ext, extension_loaded($ext) ? 'aanwezig' : 'ontbreekt', extension_loaded($ext)];
    }
    try {
        $versie = (string) db_waarde('SELECT VERSION()');
        $ok = (stripos($versie, 'mariadb') !== false && version_compare($versie, '10.3', '>='))
            || version_compare($versie, '5.7', '>=');
        $r[] = ['MySQL/MariaDB', $versie, $ok];
        $ft = (int) db_waarde("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_TYPE = 'FULLTEXT'");
        $r[] = ['FULLTEXT-index (fase 2)', $ft > 0 ? 'werkt' : 'niet gevonden', $ft > 0];
    } catch (Throwable $f) {
        $r[] = ['MySQL/MariaDB', 'geen verbinding', false];
    }
    if (function_exists('curl_version')) {
        $cv = curl_version();
        $r[] = ['cURL / SSL', $cv['version'] . ' / ' . $cv['ssl_version'], true];
    }
    $docroot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
    $config  = realpath(APP_DIR . '/config/config.php') ?: '';
    $buiten  = $docroot !== '' && $config !== '' && !str_starts_with($config, $docroot . DIRECTORY_SEPARATOR);
    $r[] = ['config.php buiten de webroot', $buiten ? 'ja' : 'NEE, verplaatsen', $buiten];
    $schrijf = is_writable(APP_DIR . '/storage/logs');
    $r[] = ['storage/logs schrijfbaar', $schrijf ? 'ja' : 'nee', $schrijf];
    $https = str_starts_with((string) config('base_url'), 'https://');
    $r[] = ['base_url met https', (string) config('base_url'), $https];
    $live = str_starts_with((string) config('mollie.api_key'), 'live_');
    $r[] = ['Mollie-sleutel', $live ? 'LIVE' : 'test', true];
    $r[] = ['Mail', config('smtp.modus') === 'log' ? 'alleen logbestand (test)' : 'SMTP ' . config('smtp.host'), config('smtp.modus') !== 'log'];
    return $r;
}
