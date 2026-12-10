<?php
/*
 * Bestellen en betalingen verwerken (fase 0: alleen de oprichterspas).
 *
 * Het belangrijkste stuk is verwerk_betaling(): die haalt de status altijd
 * opnieuw bij Mollie op en is idempotent. Twee keer (of tegelijk) aanroepen
 * maakt nooit twee gebruikers, twee passen of twee mails.
 */

/** Aantal betaalde oprichterspassen (exclusief terugbetaald). */
function aantal_oprichters(): int
{
    return (int) db_waarde("SELECT COUNT(*) FROM passes WHERE type = 'oprichter' AND status <> 'terugbetaald'");
}

/** Is de pre-sale open? Dicht als config zegt dicht, of als het maximum bereikt is. */
function presale_open(): bool
{
    if (!config('presale.open')) {
        return false;
    }
    $max = (int) config('presale.maximum', 0);
    return $max === 0 || aantal_oprichters() < $max;
}

/**
 * Verwerk het bestelformulier. Geeft een checkout-adres van Mollie,
 * of een lijst met foutmeldingen voor het formulier.
 *
 * @return array{0: ?string, 1: array<string,string>}
 */
function start_bestelling(array $invoer): array
{
    $fouten = [];
    $email = strtolower(trim((string) ($invoer['email'] ?? '')));
    $taal  = (string) ($invoer['taal'] ?? config('taal_standaard'));

    if (!presale_open()) {
        return [null, ['algemeen' => t('bestel.fout.gesloten')]];
    }
    // Honeypot: een verborgen veld dat mensen niet zien, bots wel invullen.
    if (!empty($invoer['website'])) {
        return [null, ['algemeen' => t('bestel.fout.algemeen')]];
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $fouten['email'] = t('bestel.fout.email');
    }
    if (!in_array($taal, config('talen_bestelbaar', ['nl']), true)) {
        $fouten['taal'] = t('bestel.fout.taal');
    }
    if (empty($invoer['akkoord'])) {
        $fouten['akkoord'] = t('bestel.fout.akkoord');
    }
    if ($fouten) {
        return [null, $fouten];
    }
    if (!binnen_limiet('bestellen', ip_adres(), 10, 3600) || !binnen_limiet('bestellen_mail', $email, 5, 3600)) {
        return [null, ['algemeen' => t('bestel.fout.te_vaak')]];
    }

    $type  = 'oprichter';
    $prijs = (int) config('prijzen.' . $type);

    try {
        [$mollie_id, $checkout] = mollie_maak_betaling(
            $prijs,
            t('bestel.omschrijving.' . $type),
            $taal,
            ['pass_type' => $type, 'taal' => $taal]
        );
    } catch (Throwable $fout) {
        logboek('fout', 'Betaling aanmaken mislukt: ' . $fout->getMessage());
        return [null, ['algemeen' => t('bestel.fout.mollie')]];
    }

    db_doe(
        'INSERT INTO payments (mollie_id, bedrag_cent, status, pass_type, email, taal, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$mollie_id, $prijs, 'open', $type, $email, $taal, nu()]
    );

    start_sessie();
    $_SESSION['laatste_betaling'] = $mollie_id;
    logboek('betalingen', "aangemaakt $mollie_id voor $type");
    return [$checkout, []];
}

/**
 * Haal de betaling bij Mollie op en zet alles in de database goed.
 * Geeft de bijgewerkte rij uit payments, of null als die onbekend is.
 */
function verwerk_betaling(string $mollie_id): ?array
{
    // 1. Altijd opnieuw ophalen bij Mollie. De inhoud van de webhook zelf vertrouwen we niet.
    try {
        $mollie = mollie_haal_betaling($mollie_id);
    } catch (RuntimeException $fout) {
        if ($fout->getCode() === 404) {
            logboek('betalingen', "onbekend bij Mollie: $mollie_id");
            return null;
        }
        throw $fout;
    }
    $status = (string) ($mollie['status'] ?? '');

    $pdo = db();
    $mail_sturen = false;
    $pdo->beginTransaction();
    try {
        // 2. De rij vergrendelen: een tweede webhook die tegelijk binnenkomt, wacht hier.
        $st = $pdo->prepare('SELECT * FROM payments WHERE mollie_id = ? FOR UPDATE');
        $st->execute([$mollie_id]);
        $betaling = $st->fetch();
        if (!$betaling) {
            $pdo->rollBack();
            logboek('betalingen', "onbekende betaling $mollie_id");
            return null;
        }

        // Controle: bedrag bij Mollie moet gelijk zijn aan wat wij vroegen.
        $bedrag_mollie = (int) round(((float) ($mollie['amount']['value'] ?? 0)) * 100);
        if ($bedrag_mollie !== (int) $betaling['bedrag_cent']) {
            $pdo->rollBack();
            logboek('fout', "bedrag klopt niet bij $mollie_id: $bedrag_mollie vs {$betaling['bedrag_cent']}");
            return $betaling;
        }

        // Handmatig als terugbetaald gemarkeerd: die status blijft staan.
        if ($betaling['status'] === 'terugbetaald') {
            $pdo->commit();
            return $betaling;
        }

        if ($status === 'paid' && $betaling['paid_at'] === null) {
            // 3. Eerste keer betaald: gebruiker en pas aanmaken.
            $user_id = zoek_of_maak_gebruiker($betaling['email'], $betaling['taal']);
            [$start, $eind] = pas_periode($betaling['pass_type']);
            $pdo->prepare(
                'INSERT INTO passes (user_id, payment_id, type, prijs_cent, start_at, eind_at, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$user_id, $betaling['id'], $betaling['pass_type'], $betaling['bedrag_cent'], $start, $eind, 'actief']);
            $pdo->prepare('UPDATE payments SET status = ?, user_id = ?, paid_at = ? WHERE id = ?')
                ->execute(['paid', $user_id, nu(), $betaling['id']]);
            $mail_sturen = true;
            logboek('betalingen', "betaald $mollie_id, pas aangemaakt voor gebruiker $user_id");
        } elseif ($betaling['paid_at'] === null && $status !== '' && $status !== $betaling['status']) {
            // Nog niet betaald: alleen de status bijwerken (open, failed, canceled, expired ...).
            $pdo->prepare('UPDATE payments SET status = ? WHERE id = ?')->execute([$status, $betaling['id']]);
            logboek('betalingen', "status $mollie_id: $status");
        }
        $pdo->commit();
    } catch (Throwable $fout) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $fout;
    }

    $betaling = db_rij('SELECT * FROM payments WHERE mollie_id = ?', [$mollie_id]);
    // 4. Mail pas na de commit, en alleen bij de eerste keer 'betaald'.
    if ($mail_sturen && $betaling) {
        stuur_bevestiging($betaling);
    }
    return $betaling;
}

function zoek_of_maak_gebruiker(string $email, string $taal): int
{
    $id = db_waarde('SELECT id FROM users WHERE email = ?', [$email]);
    if ($id) {
        return (int) $id;
    }
    db_doe('INSERT INTO users (email, taal, created_at) VALUES (?, ?, ?)', [$email, $taal, nu()]);
    return (int) db()->lastInsertId();
}

/**
 * Start- en einddatum van een nieuwe pas.
 * Oprichterspas: de looptijd gaat in op de lanceerdatum (of nu, als die al voorbij is).
 */
function pas_periode(string $type): array
{
    $start = new DateTimeImmutable('now');
    if ($type === 'oprichter') {
        $lancering = new DateTimeImmutable((string) config('presale.start_toegang', 'now'));
        if ($lancering > $start) {
            $start = $lancering;
        }
    }
    $eind = $start->modify('+' . (int) config('pas_maanden', 24) . ' months');
    return [$start->format('Y-m-d H:i:s'), $eind->format('Y-m-d H:i:s')];
}

/** Bevestigingsmail na betaling, in de taal van de bestelling. */
function stuur_bevestiging(array $betaling): void
{
    $oude_taal = taal();
    taal($betaling['taal']);
    $pas = db_rij('SELECT * FROM passes WHERE payment_id = ?', [$betaling['id']]);

    $vars = [
        'bedrag'    => bedrag((int) $betaling['bedrag_cent']),
        'levering'  => datum((string) config('presale.levering_uiterlijk')),
        'start'     => $pas ? datum($pas['start_at']) : '',
        'eind'      => $pas ? datum($pas['eind_at']) : '',
        'kenmerk'   => $betaling['mollie_id'],
        'contact'   => (string) config('contact_email'),
        'site'      => url('/'),
    ];
    $onderwerp = t('mail.bevestiging.onderwerp');
    $tekst = t('mail.bevestiging.tekst', $vars);
    $html = '<div style="font-family:Arial,sans-serif;font-size:17px;line-height:1.6;color:#2B2622;max-width:560px">'
        . nl2br(e($tekst)) . '</div>';

    stuur_mail($betaling['email'], $onderwerp, $tekst, $html);
    taal($oude_taal);
}
