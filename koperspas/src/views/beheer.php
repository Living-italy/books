<?php
/*
 * Beheerpagina. $cijfers uit beheer_cijfers(), $omgeving uit omgeving_check(), $melding.
 */
$titel = t('beheer.titel');
$noindex = true;
?>
<section class="blok beheer">
  <div class="wrap">
    <div class="beheer-kop">
      <h1><?= te('beheer.titel') ?></h1>
      <form method="post" action="/beheer/uitloggen"><?= csrf_veld() ?><button class="knop knop-licht" type="submit"><?= te('beheer.uitloggen') ?></button></form>
    </div>

    <?php if ($melding): ?><p class="melding" role="status"><?= e($melding) ?></p><?php endif; ?>

    <div class="tellers">
      <div class="teller"><span class="getal"><?= (int) $cijfers['oprichters'] ?></span><span><?= te('beheer.oprichters') ?></span></div>
      <div class="teller"><span class="getal"><?= e(bedrag($cijfers['omzet'])) ?></span><span><?= te('beheer.omzet') ?></span></div>
      <div class="teller"><span class="getal"><?= (int) $cijfers['open'] ?></span><span><?= te('beheer.open') ?></span></div>
      <div class="teller"><span class="getal"><?= (int) $cijfers['terug']['aantal'] ?></span><span><?= te('beheer.terug') ?> (<?= e(bedrag((int) $cijfers['terug']['bedrag'])) ?>)</span></div>
    </div>
    <p class="hulp"><?= te('beheer.beslisnorm') ?></p>

    <p><a class="knop" href="/beheer/export.csv"><?= te('beheer.export') ?></a></p>

    <?php if ($cijfers['per_week']): ?>
      <h2><?= te('beheer.per_week') ?></h2>
      <table class="tabel">
        <thead><tr><th><?= te('beheer.week_vanaf') ?></th><th><?= te('beheer.aantal') ?></th><th><?= te('beheer.kol.bedrag') ?></th></tr></thead>
        <tbody>
        <?php foreach ($cijfers['per_week'] as $w): ?>
          <tr><td><?= e(datum($w['vanaf'])) ?></td><td><?= (int) $w['aantal'] ?></td><td><?= e(bedrag((int) $w['omzet'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <h2><?= te('beheer.betalingen') ?></h2>
    <?php if (!$cijfers['betalingen']): ?>
      <p><?= te('beheer.geen') ?></p>
    <?php else: ?>
      <div class="tabel-schuif">
      <table class="tabel">
        <thead><tr>
          <th><?= te('beheer.kol.datum') ?></th><th><?= te('beheer.kol.email') ?></th>
          <th><?= te('beheer.kol.bedrag') ?></th><th><?= te('beheer.kol.status') ?></th><th><?= te('beheer.kol.actie') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($cijfers['betalingen'] as $b): ?>
          <tr>
            <td><?= e(substr((string) ($b['paid_at'] ?? $b['created_at']), 0, 16)) ?></td>
            <td><?= e($b['email']) ?></td>
            <td><?= e(bedrag((int) $b['bedrag_cent'])) ?></td>
            <td><span class="status status-<?= e($b['status']) ?>"><?= te('status.' . $b['status']) ?></span><br><small><?= e($b['mollie_id']) ?></small></td>
            <td>
              <?php if ($b['pas_id'] && $b['pas_status'] !== 'terugbetaald'): ?>
                <form method="post" action="/beheer/terugbetaald" class="bevestig" data-vraag="<?= te('beheer.terug.vraag') ?>">
                  <?= csrf_veld() ?><input type="hidden" name="payment_id" value="<?= (int) $b['id'] ?>">
                  <button class="knop knop-klein" type="submit"><?= te('beheer.terug.knop') ?></button>
                </form>
              <?php elseif (!$b['paid_at'] && $b['status'] !== 'terugbetaald'): ?>
                <form method="post" action="/beheer/controleer">
                  <?= csrf_veld() ?><input type="hidden" name="mollie_id" value="<?= e($b['mollie_id']) ?>">
                  <button class="knop knop-klein knop-licht" type="submit"><?= te('beheer.controleer.knop') ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>

    <h2><?= te('beheer.omgeving') ?></h2>
    <table class="tabel">
      <tbody>
      <?php foreach ($omgeving as [$naam, $waarde, $ok]): ?>
        <tr><td><?= e($naam) ?></td><td><?= e($waarde) ?></td><td><?= $ok ? '✓' : '<strong class="rood">!</strong>' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<script src="/assets/js/beheer.js?v=1" defer></script>
