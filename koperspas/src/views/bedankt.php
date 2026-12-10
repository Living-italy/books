<?php
/*
 * Bedankpagina na Mollie. $betaling is de rij uit payments, of null.
 */
$titel = t('bedankt.titel');
$smal = true;
$noindex = true;
$status = $betaling['status'] ?? null;
?>
<section class="blok">
<?php if ($status === 'paid'): ?>
  <h1><?= te('bedankt.betaald.kop') ?></h1>
  <p><?= te('bedankt.betaald.tekst', ['bedrag' => bedrag((int) $betaling['bedrag_cent']), 'email' => $betaling['email']]) ?></p>
  <p><?= te('bedankt.betaald.verder', ['levering' => datum((string) config('presale.levering_uiterlijk'))]) ?></p>
  <p><a class="knop" href="/"><?= te('bedankt.terug') ?></a></p>
<?php elseif (in_array($status, ['open', 'pending', 'authorized'], true)): ?>
  <h1><?= te('bedankt.open.kop') ?></h1>
  <p><?= te('bedankt.open.tekst') ?></p>
  <p><a class="knop" href="/bedankt"><?= te('bedankt.opnieuw') ?></a></p>
<?php elseif (in_array($status, ['failed', 'canceled', 'expired'], true)): ?>
  <h1><?= te('bedankt.mislukt.kop') ?></h1>
  <p><?= te('bedankt.mislukt.tekst') ?></p>
  <p><a class="knop" href="/#bestellen"><?= te('bedankt.opnieuw') ?></a></p>
<?php else: ?>
  <h1><?= te('bedankt.onbekend.kop') ?></h1>
  <p><?= te('bedankt.onbekend.tekst') ?> <a href="mailto:<?= e((string) config('contact_email')) ?>"><?= e((string) config('contact_email')) ?></a></p>
  <p><a class="knop" href="/"><?= te('bedankt.terug') ?></a></p>
<?php endif; ?>
</section>
