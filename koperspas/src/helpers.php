<?php
/*
 * Kleine hulpfuncties die overal gebruikt worden:
 * configuratie, vertalingen, escapen, CSRF, bedragen en datums, views, logboek.
 */

/** Haal een waarde uit config.php, bijvoorbeeld config('prijzen.oprichter'). */
function config(string $sleutel, mixed $standaard = null): mixed
{
    static $config = null;
    if ($config === null) {
        $bestand = APP_DIR . '/config/config.php';
        if (!is_file($bestand)) {
            http_response_code(500);
            exit('config/config.php ontbreekt. Kopieer config.example.php en vul het in.');
        }
        $config = require $bestand;
    }
    $waarde = $config;
    foreach (explode('.', $sleutel) as $deel) {
        if (!is_array($waarde) || !array_key_exists($deel, $waarde)) {
            return $standaard;
        }
        $waarde = $waarde[$deel];
    }
    return $waarde;
}

/** De huidige interfacetaal. */
function taal(?string $nieuw = null): string
{
    static $taal = null;
    if ($nieuw !== null && in_array($nieuw, config('talen', ['nl']), true)) {
        $taal = $nieuw;
    }
    return $taal ?? config('taal_standaard', 'nl');
}

/**
 * Vertaal een sleutel uit lang/xx.php. Ontbreekt de sleutel in de gekozen taal,
 * dan de Nederlandse tekst; ontbreekt die ook, dan de sleutel zelf (valt op bij testen).
 * Vervangingen: t('mail.bedrag', ['bedrag' => '€ 59']) vult {bedrag} in.
 */
function t(string $sleutel, array $vervang = []): string
{
    static $teksten = [];
    foreach ([taal(), 'nl'] as $code) {
        if (!isset($teksten[$code])) {
            $bestand = APP_DIR . '/lang/' . $code . '.php';
            $teksten[$code] = is_file($bestand) ? require $bestand : [];
        }
        if (isset($teksten[$code][$sleutel])) {
            $tekst = $teksten[$code][$sleutel];
            foreach ($vervang as $k => $v) {
                $tekst = str_replace('{' . $k . '}', (string) $v, $tekst);
            }
            return $tekst;
        }
    }
    return $sleutel;
}

/** Escapen voor HTML. Gebruik dit bij alle uitvoer. */
function e(?string $tekst): string
{
    return htmlspecialchars((string) $tekst, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Vertaling, meteen geëscapet. */
function te(string $sleutel, array $vervang = []): string
{
    return e(t($sleutel, $vervang));
}

/** Bedrag in centen netjes per taal: € 59 of € 59,50 (nl), 59 € of 59,50 € (de). */
function bedrag(int $centen, ?string $code = null): string
{
    $code ??= taal();
    $getal = ($centen % 100 === 0)
        ? number_format($centen / 100, 0, ',', '.')
        : number_format($centen / 100, 2, ',', '.');
    return $code === 'de' ? $getal . "\u{00A0}€" : "€\u{00A0}" . $getal;
}

/** Datum per taal: 9 december 2026 / 9. Dezember 2026. */
function datum(string|DateTimeInterface|null $wanneer, ?string $code = null): string
{
    if ($wanneer === null || $wanneer === '') {
        return '';
    }
    $code ??= taal();
    $d = $wanneer instanceof DateTimeInterface ? $wanneer : new DateTimeImmutable($wanneer);
    $maanden = [
        'nl' => ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'],
        'de' => ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'],
    ];
    $m = $maanden[$code] ?? $maanden['nl'];
    $dag = (int) $d->format('j');
    return ($code === 'de' ? $dag . '.' : $dag) . ' ' . $m[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
}

/** Huidige tijd als DATETIME-tekst voor de database. */
function nu(): string
{
    return date('Y-m-d H:i:s');
}

/** Volledig adres binnen de site. */
function url(string $pad = '/'): string
{
    return rtrim((string) config('base_url'), '/') . $pad;
}

function redirect(string $pad, int $code = 303): never
{
    header('Location: ' . (str_starts_with($pad, 'http') ? $pad : url($pad)), true, $code);
    exit;
}

/** Toon een view uit src/views binnen de standaardopmaak. */
function view(string $naam, array $data = [], int $status = 200, string $layout = 'layout'): never
{
    http_response_code($status);
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/src/views/' . $naam . '.php';
    $inhoud = ob_get_clean();
    require APP_DIR . '/src/views/' . $layout . '.php';
    exit;
}

/* ---------- Sessie en CSRF ---------- */

function start_sessie(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = str_starts_with((string) config('base_url'), 'https://');
    session_name('kp_sessie');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    start_sessie();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_veld(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function controleer_csrf(): void
{
    start_sessie();
    $gestuurd = (string) ($_POST['csrf'] ?? '');
    if ($gestuurd === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $gestuurd)) {
        view('fout', ['titel' => t('fout.csrf.titel'), 'tekst' => t('fout.csrf.tekst')], 400);
    }
}

/* ---------- Rate limiting ---------- */

/**
 * true als er nog ruimte is. Telt pogingen van één soort per sleutel (e-mail, IP)
 * binnen een venster in seconden, en registreert meteen deze poging.
 */
function binnen_limiet(string $soort, string $sleutel, int $max, int $venster): bool
{
    $hash = hash('sha256', strtolower($sleutel));
    $sinds = date('Y-m-d H:i:s', time() - $venster);
    $st = db()->prepare('SELECT COUNT(*) FROM pogingen WHERE soort = ? AND sleutel = ? AND created_at > ?');
    $st->execute([$soort, $hash, $sinds]);
    $aantal = (int) $st->fetchColumn();
    db()->prepare('INSERT INTO pogingen (soort, sleutel, created_at) VALUES (?, ?, ?)')->execute([$soort, $hash, nu()]);
    if (random_int(1, 50) === 1) {
        db()->prepare('DELETE FROM pogingen WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400 * 2)]);
    }
    return $aantal < $max;
}

function ip_adres(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/* ---------- Logboek ---------- */

/** Schrijf een regel naar storage/logs/<bestand>.log. Nooit geheimen of volledige kaartgegevens loggen. */
function logboek(string $bestand, string $regel): void
{
    $map = APP_DIR . '/storage/logs';
    if (!is_dir($map)) {
        @mkdir($map, 0750, true);
    }
    @file_put_contents($map . '/' . $bestand . '.log', '[' . nu() . '] ' . $regel . PHP_EOL, FILE_APPEND | LOCK_EX);
}
