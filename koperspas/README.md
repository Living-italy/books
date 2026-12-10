# Koperspas Italië

Besloten website bij het boek "Huis kopen in Italië": één betaalde pas van 24 maanden met werkplan, checklists, calculators, kennisbank en chatbot. Gewone PHP zonder framework, geen build-stap. Uitrol: zie `DEPLOY.md`.

**Stand: fase 0** (verkooppagina en pre-sale oprichterspas). Fase 1 en verder worden pas gebouwd na het besluit van Stef.

## Mappen

```
config/      config.php (geheimen, niet in Git) en config.example.php
content/     teksten als markdown; nu alleen de vaste pagina's (pagina-voorwaarden.md enz.)
lang/        alle interfaceteksten: nl.php (de.php volgt in fase 6)
public/      de webroot: index.php, .htaccess, css, js, lettertypen
src/         de PHP-code, één bestand per onderwerp; src/views/ bevat de pagina's
scripts/     hulpscripts voor de opdrachtregel
sql/         schema.sql: alle tabellen, ook die voor latere fasen
storage/     logbestanden (fout.log, betalingen.log, mail.log)
tests/       lokale test van fase 0 met een nep-Mollie
vendor/      PHPMailer en Parsedown (meegeleverd, geen Composer op de server nodig)
```

## Waar pas je wat aan

| Wat | Waar |
| --- | --- |
| Prijzen, lanceerdatum, uiterste leverdatum, pre-sale open/dicht, maximum | `config/config.php` |
| Alle teksten op de verkooppagina, in de mail en op de bedankpagina | `lang/nl.php` |
| Voorwaarden, privacy, colofon, disclaimer | `content/nl/pagina-<naam>.md` |
| Kleuren en lettergrootte | `public/assets/css/site.css` (bovenaan) |

## Hoe een betaling loopt

1. Koper vult e-mail in en vinkt de voorwaarden aan. De site maakt via cURL een betaling bij Mollie (iDEAL, Bancontact, creditcard) en zet die als `open` in `payments`.
2. Koper betaalt bij Mollie en komt terug op `/bedankt`.
3. Mollie roept `/webhook/mollie` aan met alleen het betaal-id. De site haalt de betaling **altijd opnieuw bij Mollie op**, vergrendelt de rij in de database en maakt bij `paid` één gebruiker, één pas en één bevestigingsmail. Een tweede of gelijktijdige webhook doet niets meer (en `passes.payment_id` is uniek als extra slot).
4. `/bedankt` doet dezelfde controle, zodat de koper ook zonder webhook direct de juiste melding ziet.
5. Terugbetalen: in het Mollie-dashboard. Daarna in `/beheer` op "Markeer als terugbetaald". Die status blijft staan, ook als Mollie later nog een webhook stuurt.

De 24 maanden van een oprichterspas gaan in op `presale.start_toegang` (of op de betaaldatum als die later is).

## Testlijst fase 0 (handmatig, met Mollie-testsleutel)

- [ ] Verkooppagina op telefoon en computer: tekst leesbaar, knoppen groot genoeg, formulier onderaan.
- [ ] Bestellen zonder e-mail of zonder vinkje geeft een duidelijke foutmelding, ingevulde e-mail blijft staan.
- [ ] Bestellen met geldig e-mailadres opent de Mollie-testbetaalpagina met € 59,00 en iDEAL, Bancontact en creditcard.
- [ ] Kies in Mollie "Paid": de bedankpagina zegt "Welkom, oprichter", de mail komt binnen (ook in ongewenste mail kijken).
- [ ] Kies in Mollie "Failed" of "Canceled": de bedankpagina zegt dat het niet gelukt is, er komt geen mail.
- [ ] In het Mollie-dashboard bij de betaling de webhook opnieuw laten versturen: in /beheer blijft het aantal gelijk, geen tweede mail.
- [ ] /beheer zonder inloggen stuurt door naar het inlogscherm; verkeerd wachtwoord wordt geweigerd.
- [ ] /beheer toont het juiste aantal oprichterspassen en de omzet; de CSV opent in Excel met de juiste e-mailadressen.
- [ ] "Markeer als terugbetaald" vraagt om bevestiging, daarna daalt de telling.
- [ ] Serveromgeving onderaan /beheer heeft overal een vinkje.
- [ ] `http://` wordt `https://`.
- [ ] `https://.../config/config.php` en `https://.../../koperspas/` geven geen inhoud.

## Automatische test (lokaal)

Met een lokale MariaDB en `config.php` volgens de kop van `tests/fase0.sh`:

```
bash tests/fase0.sh
```

Loopt bestellen, betalen via een nep-Mollie, de webhook drie keer (twee keer tegelijk), de bedankpagina, beheer, CSV-export en terugbetalen door.
