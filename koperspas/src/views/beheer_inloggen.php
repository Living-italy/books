<?php
$titel = t('beheer.titel');
$smal = true;
$noindex = true;
?>
<section class="blok">
  <h1><?= te('beheer.titel') ?></h1>
  <?php if ($geen_hash): ?><p class="melding"><?= te('beheer.geen_hash') ?></p><?php endif; ?>
  <?php if ($fout): ?><p class="fouten" role="alert"><?= te('beheer.fout') ?></p><?php endif; ?>
  <form method="post" action="/beheer/inloggen" class="formulier">
    <?= csrf_veld() ?>
    <div class="veld">
      <label for="wachtwoord"><?= te('beheer.wachtwoord') ?></label>
      <input type="password" id="wachtwoord" name="wachtwoord" required autocomplete="current-password">
    </div>
    <button class="knop" type="submit"><?= te('beheer.inloggen') ?></button>
  </form>
</section>
