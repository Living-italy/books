<?php
/*
 * Databaseverbinding. Altijd PDO met prepared statements.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', config('db.host'), config('db.naam'));
        $pdo = new PDO($dsn, (string) config('db.gebruiker'), (string) config('db.wachtwoord'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

/** Eén rij ophalen, of null. */
function db_rij(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $rij = $st->fetch();
    return $rij === false ? null : $rij;
}

/** Alle rijen ophalen. */
function db_alle(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Eén waarde ophalen. */
function db_waarde(string $sql, array $params = []): mixed
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
}

/** Een opdracht uitvoeren (INSERT, UPDATE, DELETE). Geeft het aantal geraakte rijen. */
function db_doe(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}
