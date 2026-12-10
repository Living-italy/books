<?php
/*
 * Vaste pagina's: voorwaarden, privacy, colofon, disclaimer.
 * Zet de tekst als markdown in content/<taal>/pagina-<naam>.md. Zolang dat bestand
 * ontbreekt, toont de pagina een placeholder.
 */
$titel = t('pagina.' . $naam . '.titel');
$smal = true;
$bestand = APP_DIR . '/content/' . taal() . '/pagina-' . $naam . '.md';
if (!is_file($bestand)) {
    $bestand = APP_DIR . '/content/nl/pagina-' . $naam . '.md';
}
?>
<section class="blok tekst">
  <h1><?= e($titel) ?></h1>
  <?php if (is_file($bestand)):
      $pd = new Parsedown();
      $pd->setSafeMode(true);
      echo $pd->text((string) file_get_contents($bestand));
  else: ?>
    <p class="melding"><?= te('pagina.placeholder') ?></p>
  <?php endif; ?>
</section>
