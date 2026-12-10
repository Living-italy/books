#!/usr/bin/env bash
# Doorloopt fase 0 lokaal: bestellen, betalen (nep-Mollie), webhook dubbel, beheer.
# Vereist: draaiende MariaDB met schema, config.php met api_url naar de nep-Mollie,
# smtp.modus 'log', base_url http://127.0.0.1:8080 en beheerwachtwoord 'testwachtwoord123'.
set -eu  # geen pipefail: grep -q sluit de pijp vroeg af
cd "$(dirname "$0")/.."
SITE=http://127.0.0.1:8080
NEP=http://127.0.0.1:8099
JAR=$(mktemp); BJAR=$(mktemp)
rm -f "$(php -r 'echo sys_get_temp_dir();')/nep_mollie.json"
php -S 127.0.0.1:8099 tests/nep_mollie.php >/dev/null 2>&1 & P1=$!
php -S 127.0.0.1:8080 -t public public/router-dev.php >/dev/null 2>&1 & P2=$!
trap 'kill $P1 $P2 2>/dev/null; rm -f "$JAR" "$BJAR"' EXIT
sleep 1
ok() { echo "OK   $1"; }
fout() { echo "FOUT $1"; exit 1; }

csrf() { curl -s -c "$1" -b "$1" "$SITE$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }

# 1. Verkooppagina
curl -s "$SITE/" | grep -q 'Bestel je oprichterspas' && ok "verkooppagina toont formulier" || fout "verkooppagina"

# 2. Formulier met fouten
T=$(csrf "$JAR" /)
curl -s -c "$JAR" -b "$JAR" -o /dev/null -d "csrf=$T&email=geen-mail&taal=nl" "$SITE/bestellen"
curl -s -c "$JAR" -b "$JAR" "$SITE/" | grep -q 'Vul een geldig e-mailadres in' && ok "foutmelding bij ongeldig e-mailadres" || fout "validatie"

# 3. Zonder CSRF
CODE=$(curl -s -o /dev/null -w '%{http_code}' -d "email=a@b.nl&taal=nl&akkoord=1" "$SITE/bestellen")
[ "$CODE" = 400 ] && ok "bestellen zonder CSRF geweigerd" || fout "csrf ($CODE)"

# 4. Geldige bestelling -> doorsturen naar Mollie
T=$(csrf "$JAR" /)
LOC=$(curl -s -c "$JAR" -b "$JAR" -o /dev/null -w '%{redirect_url}' -d "csrf=$T&email=Koper@Voorbeeld.nl&taal=nl&akkoord=1" "$SITE/bestellen")
ID=$(echo "$LOC" | grep -o 'tr_[a-z0-9]*') || fout "geen checkout ($LOC)"
ok "doorgestuurd naar betaalpagina $LOC"
curl -s "$NEP/v2/payments/$ID" | grep -q '"value":"59.00"' && ok "Mollie kreeg 59.00 EUR" || fout "bedrag"
curl -s "$NEP/v2/payments/$ID" | grep -q '"ideal","bancontact","creditcard"' && ok "methodes iDEAL, Bancontact, creditcard" || fout "methodes"

# 5. Terug van Mollie, nog niet betaald
curl -s -b "$JAR" "$SITE/bedankt" | grep -q 'wachten nog' && ok "bedankpagina: wachten op betaling" || fout "bedankt open"

# 6. Webhook met vervalst/onbekend id
CODE=$(curl -s -o /dev/null -w '%{http_code}' -d "id=tr_bestaatniet" "$SITE/webhook/mollie"); [ "$CODE" = 200 ] && [ "$(mariadb -N koperspas -e "SELECT COUNT(*) FROM passes")" = 0 ] && ok "webhook onbekend id: 200, niets aangemaakt" || fout "webhook onbekend ($CODE)"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -d "id=../../etc" "$SITE/webhook/mollie"); [ "$CODE" = 400 ] && ok "webhook ongeldig id: 400" || fout "webhook ongeldig ($CODE)"

# 7. Betaald zetten en webhook drie keer (twee keer tegelijk)
curl -s -o /dev/null "$NEP/zet/$ID/paid"
curl -s -o /dev/null -d "id=$ID" "$SITE/webhook/mollie" &
curl -s -o /dev/null -d "id=$ID" "$SITE/webhook/mollie" &
wait %3 %4 2>/dev/null || true
sleep 1
curl -s -o /dev/null -d "id=$ID" "$SITE/webhook/mollie"
P=$(mariadb -N koperspas -e "SELECT COUNT(*) FROM passes ps JOIN payments p ON p.id=ps.payment_id WHERE p.mollie_id='$ID'")
U=$(mariadb -N koperspas -e "SELECT COUNT(*) FROM users WHERE email='koper@voorbeeld.nl'")
[ "$P" = 1 ] && [ "$U" = 1 ] && ok "webhook 3x: precies 1 pas en 1 gebruiker" || fout "dubbel: passen=$P users=$U"
M=$(grep -c "AAN: koper@voorbeeld.nl" storage/logs/mail.log)
[ "$M" = 1 ] && ok "precies 1 bevestigingsmail" || fout "mails: $M"
mariadb -N koperspas -e "SELECT type, prijs_cent, start_at, eind_at, status FROM passes"

# 8. Bedankpagina na betaling
curl -s -b "$JAR" "$SITE/bedankt" | grep -q 'Welkom, oprichter' && ok "bedankpagina: betaald" || fout "bedankt betaald"

# 9. Een mislukte betaling
T=$(csrf "$JAR" /)
LOC=$(curl -s -c "$JAR" -b "$JAR" -o /dev/null -w '%{redirect_url}' -d "csrf=$T&email=twee@voorbeeld.nl&taal=nl&akkoord=1" "$SITE/bestellen")
ID2=$(echo "$LOC" | grep -o 'tr_[a-z0-9]*')
curl -s -o /dev/null "$NEP/zet/$ID2/canceled"
curl -s -b "$JAR" "$SITE/bedankt" | grep -q 'niet gelukt' && ok "geannuleerde betaling: nette melding, geen pas" || fout "geannuleerd"

# 10. Beheer
CODE=$(curl -s -o /dev/null -w '%{http_code}' "$SITE/beheer"); [ "$CODE" = 303 ] && ok "beheer zonder login: doorverwezen" || fout "beheer open ($CODE)"
T=$(csrf "$BJAR" /beheer/inloggen)
CODE=$(curl -s -c "$BJAR" -b "$BJAR" -o /dev/null -w '%{http_code}' -d "csrf=$T&wachtwoord=fout" "$SITE/beheer/inloggen"); [ "$CODE" = 401 ] && ok "fout beheerwachtwoord geweigerd" || fout "beheer fout ww"
T=$(csrf "$BJAR" /beheer/inloggen)
curl -s -c "$BJAR" -b "$BJAR" -o /dev/null -d "csrf=$T&wachtwoord=testwachtwoord123" "$SITE/beheer/inloggen"
B=$(curl -s -b "$BJAR" "$SITE/beheer")
echo "$B" | grep -A0 'class="getal"' | head -2 | sed 's/<[^>]*>/ /g' | tr -s ' '
echo "$B" | grep -q '<span class="getal">1</span><span>Oprichterspassen' && ok "beheer telt 1 oprichterspas" || fout "telling"
curl -s -b "$BJAR" "$SITE/beheer/export.csv" | grep -q 'koper@voorbeeld.nl;nl;oprichter;59,00' && ok "CSV-export bevat koper" || fout "csv"

# 11. Markeer als terugbetaald, daarna webhook: blijft terugbetaald, telling 0
PID=$(mariadb -N koperspas -e "SELECT id FROM payments WHERE mollie_id='$ID'")
T=$(echo "$B" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -c "$BJAR" -b "$BJAR" -o /dev/null -d "csrf=$T&payment_id=$PID" "$SITE/beheer/terugbetaald"
curl -s -o /dev/null -d "id=$ID" "$SITE/webhook/mollie"
S=$(mariadb -N koperspas -e "SELECT ps.status FROM passes ps WHERE ps.payment_id=$PID")
[ "$S" = terugbetaald ] && ok "terugbetaald blijft staan na nieuwe webhook" || fout "terugbetaald ($S)"
curl -s -b "$BJAR" "$SITE/beheer" | grep -q '<span class="getal">0</span><span>Oprichterspassen' && ok "telling na terugbetaling: 0" || fout "telling na terug"

echo "Alle tests geslaagd."
