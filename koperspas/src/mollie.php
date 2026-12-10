<?php
/*
 * Mollie via kale cURL, zonder SDK.
 * Documentatie: https://docs.mollie.com/reference/create-payment
 */

/** Eén verzoek naar de Mollie API. Geeft de JSON als array, of gooit een RuntimeException. */
function mollie_verzoek(string $methode, string $pad, ?array $body = null): array
{
    $ch = curl_init(rtrim((string) config('mollie.api_url'), '/') . $pad);
    $headers = [
        'Authorization: Bearer ' . config('mollie.api_key'),
        'Accept: application/json',
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $methode,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $antwoord = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $fout = curl_error($ch);
    curl_close($ch);

    if ($antwoord === false) {
        throw new RuntimeException('Mollie onbereikbaar: ' . $fout);
    }
    $json = json_decode($antwoord, true);
    if ($code >= 400 || !is_array($json)) {
        $detail = is_array($json) ? ($json['detail'] ?? $json['title'] ?? '') : substr($antwoord, 0, 200);
        throw new RuntimeException('Mollie gaf ' . $code . ': ' . $detail, $code);
    }
    return $json;
}

/** Bedrag in centen naar het formaat dat Mollie wil: "59.00". */
function mollie_bedrag(int $centen): string
{
    return number_format($centen / 100, 2, '.', '');
}

/**
 * Maak een betaling aan en geef [mollie_id, checkout_url].
 * Een webhook kan Mollie niet bereiken op localhost; daar laten we hem weg
 * en controleert de bedankpagina de status zelf.
 */
function mollie_maak_betaling(int $centen, string $omschrijving, string $taal, array $metadata): array
{
    $body = [
        'amount'      => ['currency' => 'EUR', 'value' => mollie_bedrag($centen)],
        'description' => $omschrijving,
        'redirectUrl' => url('/bedankt'),
        'method'      => config('mollie.methodes.' . $taal, config('mollie.methodes.nl')),
        'locale'      => $taal === 'de' ? 'de_DE' : 'nl_NL',
        'metadata'    => $metadata,
    ];
    $host = (string) parse_url((string) config('base_url'), PHP_URL_HOST);
    if (!in_array($host, ['localhost', '127.0.0.1'], true)) {
        $body['webhookUrl'] = url('/webhook/mollie');
    }
    $betaling = mollie_verzoek('POST', '/payments', $body);
    $checkout = $betaling['_links']['checkout']['href'] ?? null;
    if (empty($betaling['id']) || !$checkout) {
        throw new RuntimeException('Mollie gaf geen betaal-id of checkout-adres terug.');
    }
    return [$betaling['id'], $checkout];
}

/** Haal een betaling opnieuw op bij Mollie. */
function mollie_haal_betaling(string $mollie_id): array
{
    if (!preg_match('/^tr_[A-Za-z0-9]+$/', $mollie_id)) {
        throw new InvalidArgumentException('Ongeldig Mollie-id.');
    }
    return mollie_verzoek('GET', '/payments/' . $mollie_id);
}
