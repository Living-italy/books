<?php
/*
 * Nep-Mollie voor lokaal testen zonder Mollie-account.
 * Start: php -S 127.0.0.1:8099 tests/nep_mollie.php
 * Zet in config.php: 'api_url' => 'http://127.0.0.1:8099/v2'
 *
 * POST /v2/payments          maakt een betaling (status open)
 * GET  /v2/payments/{id}     geeft de betaling
 * GET  /zet/{id}/{status}    zet de status (paid, failed, canceled, expired)
 * GET  /checkout/{id}        nep-betaalpagina
 */
$bestand = sys_get_temp_dir() . '/nep_mollie.json';
$data = is_file($bestand) ? json_decode(file_get_contents($bestand), true) : [];
$pad = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if (!str_starts_with($_SERVER['HTTP_AUTHORIZATION'] ?? 'Bearer test_', 'Bearer test_') && str_starts_with($pad, '/v2')) {
    http_response_code(401); echo json_encode(['status' => 401, 'title' => 'Unauthorized']); exit;
}

if ($pad === '/v2/payments' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true);
    $id = 'tr_' . bin2hex(random_bytes(5));
    $data[$id] = [
        'resource' => 'payment', 'id' => $id, 'status' => 'open',
        'amount' => $in['amount'], 'description' => $in['description'],
        'redirectUrl' => $in['redirectUrl'], 'webhookUrl' => $in['webhookUrl'] ?? null,
        'method' => $in['method'] ?? null, 'metadata' => $in['metadata'] ?? null,
        '_links' => ['checkout' => ['href' => 'http://127.0.0.1:8099/checkout/' . $id]],
    ];
    file_put_contents($bestand, json_encode($data));
    http_response_code(201);
    echo json_encode($data[$id]);
    exit;
}
if (preg_match('#^/v2/payments/(tr_\w+)$#', $pad, $m)) {
    if (!isset($data[$m[1]])) { http_response_code(404); echo json_encode(['status' => 404, 'title' => 'Not Found']); exit; }
    echo json_encode($data[$m[1]]);
    exit;
}
if (preg_match('#^/zet/(tr_\w+)/(\w+)$#', $pad, $m) && isset($data[$m[1]])) {
    $data[$m[1]]['status'] = $m[2];
    file_put_contents($bestand, json_encode($data));
    echo json_encode($data[$m[1]]);
    exit;
}
if (preg_match('#^/checkout/(tr_\w+)$#', $pad, $m)) {
    header('Content-Type: text/html');
    echo 'Nep-betaalpagina voor ' . htmlspecialchars($m[1]);
    exit;
}
http_response_code(404);
echo '{}';
