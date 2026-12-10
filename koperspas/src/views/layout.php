<?php
/*
 * Standaardopmaak rond elke pagina.
 * Variabelen: $inhoud (de pagina), optioneel $titel, $meta, $meten (GA4/Clarity toegestaan), $smal.
 */
$paginatitel = isset($titel) && $titel !== '' ? $titel . ' | ' . t('site.naam') : t('verkoop.titel');
$meet = !empty($meten) && (config('ga4_id') || config('clarity_id'));
?><!DOCTYPE html>
<html lang="<?= e(taal()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($paginatitel) ?></title>
<?php if (!empty($meta)): ?><meta name="description" content="<?= e($meta) ?>"><?php endif; ?>
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/site.css?v=1">
<?php if ($meet): ?><script src="/assets/js/toestemming.js?v=1" defer data-ga4="<?= e((string) config('ga4_id')) ?>" data-clarity="<?= e((string) config('clarity_id')) ?>"></script><?php endif; ?>
</head>
<body>
<a class="skip" href="#inhoud"><?= te('site.skip') ?></a>
<header class="kop">
  <div class="wrap kop-binnen">
    <a class="logo" href="/"><?= te('site.naam') ?></a>
    <span class="kop-sub"><?= te('site.ondertitel') ?></span>
  </div>
</header>
<main id="inhoud" class="<?= !empty($smal) ? 'wrap smal' : '' ?>">
<?= $inhoud ?>
</main>
<footer class="voet">
  <div class="wrap">
    <p><?= te('voet.tekst') ?></p>
    <nav aria-label="Voettekst">
      <a href="/voorwaarden"><?= te('voet.voorwaarden') ?></a>
      <a href="/privacy"><?= te('voet.privacy') ?></a>
      <a href="/disclaimer"><?= te('voet.disclaimer') ?></a>
      <a href="/colofon"><?= te('voet.colofon') ?></a>
      <a href="mailto:<?= e((string) config('contact_email')) ?>"><?= te('voet.contact') ?></a>
    </nav>
  </div>
</footer>
<?php if ($meet): ?>
<div class="cookie" id="cookie" hidden role="dialog" aria-live="polite" aria-label="Cookies">
  <p><?= te('cookie.tekst') ?></p>
  <div class="cookie-knoppen">
    <button type="button" class="knop" data-toestemming="nee"><?= te('cookie.nee') ?></button>
    <button type="button" class="knop knop-licht" data-toestemming="ja"><?= te('cookie.ja') ?></button>
  </div>
</div>
<?php endif; ?>
</body>
</html>
