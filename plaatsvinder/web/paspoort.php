<?php
declare(strict_types=1);
/*
 * Gemeentepaspoort op aanvraag.
 *  GET  paspoort.php?istat=018036          -> {"klaar": bool, "url": "...", "aangevraagd": n}
 *  POST paspoort.php  {"istat": "018036"}  -> legt een anonieme aanvraag vast (data/aanvragen/paspoort.jsonl)
 * De paspoorten zelf maakt de pipeline (pipeline/paspoort_aanvragen.py) en komen in data/paspoort/<istat>.html.
 */
require __DIR__ . '/lib/data.php';
require __DIR__ . '/lib/statistiek.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
const AANVRAAG_DIR = __DIR__ . '/data/aanvragen';

function aanvragen(): array
{
    $n = [];
    foreach (@file(AANVRAAG_DIR . '/paspoort.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $r) {
        $r = json_decode($r, true);
        if (isset($r['istat'])) {
            $n[$r['istat']] = ($n[$r['istat']] ?? 0) + 1;
        }
    }
    return $n;
}

$istat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 500), true);
    $istat = (string)($in['istat'] ?? '');
} else {
    $istat = (string)($_GET['istat'] ?? '');
}
if (!preg_match('/^\d{6}$/', $istat) || !gemeente($istat)) {
    http_response_code(400);
    echo json_encode(['fout' => 'onbekende gemeente']);
    exit;
}
$klaar = is_file(__DIR__ . "/data/paspoort/$istat.html");
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$klaar) {
    if (!is_dir(AANVRAAG_DIR)) {
        @mkdir(AANVRAAG_DIR, 0775, true);
        @file_put_contents(AANVRAAG_DIR . '/.htaccess', "Require all denied\n");
    }
    $pad = AANVRAAG_DIR . '/paspoort.jsonl';
    if (!is_file($pad) || filesize($pad) < 20 * 1024 * 1024) {
        @file_put_contents($pad, json_encode(['t' => gmdate('Y-m-d\TH'), 'istat' => $istat]) . "\n", FILE_APPEND | LOCK_EX);
    }
}
echo json_encode(['klaar' => $klaar, 'url' => $klaar ? "data/paspoort/$istat.html" : null, 'aangevraagd' => aanvragen()[$istat] ?? 0]);
