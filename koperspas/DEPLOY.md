# Uitrol naar mijn.host (DirectAdmin)

## Eenmalig inrichten

1. **Subdomein**: maak in DirectAdmin een (sub)domein aan, bijvoorbeeld `koperspas.stefsmulders.nl`, als eigen domein (Domeinbeheer, "Domein toevoegen"). Dan krijgt het een eigen map `domains/koperspas.stefsmulders.nl/` met daarin `public_html/`. Zet SSL aan (Let's Encrypt) en vink "Forceer SSL" aan.
2. **Database**: maak via MySQL-beheer een database en gebruiker aan. Open phpMyAdmin, kies de database, tabblad Importeren, en lees `sql/schema.sql` in.
3. **Bestanden** (via Bestandsbeheer, FTP of Git):
   - Inhoud van `public/` (ook `.htaccess`) naar `domains/koperspas.stefsmulders.nl/public_html/`.
   - Al het andere (`config/`, `src/`, `lang/`, `content/`, `vendor/`, `storage/`, `scripts/`, `sql/`) naar een nieuwe map `domains/koperspas.stefsmulders.nl/koperspas/`, dus **naast** public_html, niet erin.
   - `index.php` vindt die map vanzelf. Lokaal staat alles in één map; dat werkt ook.
   - `router-dev.php` en de map `tests/` hoeven niet mee.
4. **Config**: kopieer `koperspas/config/config.example.php` naar `config.php` in dezelfde map en vul in: `base_url`, databasegegevens, Mollie-sleutel (eerst `test_`), SMTP-gegevens van de mailbox, en `beheer.wachtwoord_hash`.
   - Wachtwoordhash maken zonder SSH: lokaal `php scripts/maak_wachtwoord.php 'lang wachtwoord'`, of tijdelijk op een andere PHP-installatie.
5. **Schrijfrechten**: `koperspas/storage/logs/` moet schrijfbaar zijn voor PHP (meestal al zo; anders rechten 755 of 775).
6. **Controle**: ga naar `https://koperspas.stefsmulders.nl/beheer`, log in, en kijk onderaan bij "Serveromgeving". Alles moet een vinkje hebben (behalve "Mollie-sleutel: test" tijdens het testen).
7. **Mollie**: in het Mollie-dashboard bij het websiteprofiel iDEAL, Bancontact en creditcard aanzetten. De webhook hoeft niet in het dashboard; de site geeft hem per betaling mee (`/webhook/mollie`).

## Live zetten

1. Testlijst in README.md aflopen met de `test_`-sleutel.
2. Voorwaarden, privacyverklaring, colofon en disclaimer als markdown zetten in `koperspas/content/nl/pagina-voorwaarden.md`, `pagina-privacy.md`, `pagina-colofon.md`, `pagina-disclaimer.md`.
3. In `config.php` de `live_`-sleutel invullen en `smtp.modus` op `smtp`.
4. Eén echte betaling doen en die in /beheer als terugbetaald markeren (en terugstorten in Mollie).

## Bijwerken

Alleen de gewijzigde bestanden opnieuw uploaden. `config.php` en `storage/` nooit overschrijven. Bij een nieuwe versie van `sql/schema.sql` staat in de commit welke regels je in phpMyAdmin moet uitvoeren.

## Met Git

Wie SSH heeft: clone de repository in `domains/koperspas.stefsmulders.nl/repo/`, en maak `public_html` een symbolische link naar `repo/koperspas/public` (`ln -s`). Dan staat de app al naast de webroot en werkt `git pull` als uitrol. Zonder SSH: FTP zoals hierboven.
