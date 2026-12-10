<?php
/*
 * Verkooppagina (/). Alle teksten staan in lang/xx.php onder 'verkoop.' en 'bestel.'.
 * Variabelen: $open (pre-sale open), $oud (eerder ingevulde waarden), $fouten.
 */
$titel = '';
$meta = t('verkoop.meta');
$meten = true;
$prijs = bedrag((int) config('prijzen.oprichter'));
$normaal = bedrag((int) config('prijzen.standaard'));
$levering = datum((string) config('presale.levering_uiterlijk'));
$talen = config('talen_bestelbaar', ['nl']);
$gekozen_taal = $oud['taal'] ?? taal();
?>
<section class="held">
  <div class="wrap">
    <h1><?= te('verkoop.kop') ?></h1>
    <p class="intro"><?= te('verkoop.intro') ?></p>
    <?php if ($open): ?>
      <a class="knop knop-groot" href="#bestellen"><?= te('verkoop.knop', ['prijs' => $prijs]) ?></a>
    <?php else: ?>
      <a class="knop knop-groot" href="mailto:<?= e((string) config('contact_email')) ?>"><?= te('verkoop.knop_dicht') ?></a>
    <?php endif; ?>
  </div>
</section>

<section class="blok">
  <div class="wrap smal">
    <h2><?= te('verkoop.probleem.kop') ?></h2>
    <p><?= te('verkoop.probleem.tekst') ?></p>
  </div>
</section>

<section class="blok blok-licht">
  <div class="wrap">
    <h2><?= te('verkoop.inhoud.kop') ?></h2>
    <ul class="kaarten">
      <?php for ($i = 1; $i <= 5; $i++): ?>
        <li class="kaart">
          <h3><?= te("verkoop.inhoud.$i.kop") ?></h3>
          <p><?= te("verkoop.inhoud.$i.tekst") ?></p>
        </li>
      <?php endfor; ?>
    </ul>
  </div>
</section>

<section class="blok">
  <div class="wrap smal">
    <h2><?= te('verkoop.wie.kop') ?></h2>
    <p><?= te('verkoop.wie.tekst') ?></p>
  </div>
</section>

<section class="blok blok-oprichter" id="bestellen">
  <div class="wrap smal">
    <h2><?= te('verkoop.oprichter.kop', ['prijs' => $prijs, 'normaal' => $normaal]) ?></h2>
    <p><?= te('verkoop.oprichter.tekst') ?></p>
    <ul class="vinken">
      <?php for ($i = 1; $i <= 4; $i++): ?>
        <li><?= te("verkoop.oprichter.punt$i", ['prijs' => $prijs, 'levering' => $levering]) ?></li>
      <?php endfor; ?>
    </ul>

    <?php if (!$open): ?>
      <p class="melding"><?= te('verkoop.gesloten') ?></p>
    <?php else: ?>
      <form class="formulier" method="post" action="/bestellen" novalidate>
        <h3><?= te('bestel.kop') ?></h3>
        <?= csrf_veld() ?>

        <?php if ($fouten): ?>
          <div class="fouten" role="alert" tabindex="-1" id="fouten">
            <p><strong><?= te('bestel.fout.kop') ?></strong></p>
            <ul><?php foreach ($fouten as $fout): ?><li><?= e($fout) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>

        <div class="veld<?= isset($fouten['email']) ? ' veld-fout' : '' ?>">
          <label for="email"><?= te('bestel.email') ?></label>
          <input type="email" id="email" name="email" required autocomplete="email" inputmode="email"
                 value="<?= e($oud['email'] ?? '') ?>" aria-describedby="email-hulp">
          <p class="hulp" id="email-hulp"><?= te('bestel.email.hulp') ?></p>
        </div>

        <?php if (count($talen) > 1): ?>
          <fieldset class="veld">
            <legend><?= te('bestel.taal') ?></legend>
            <?php foreach ($talen as $code): ?>
              <label class="keuze">
                <input type="radio" name="taal" value="<?= e($code) ?>" <?= $gekozen_taal === $code ? 'checked' : '' ?>>
                <?= te('bestel.taal.' . $code) ?>
              </label>
            <?php endforeach; ?>
          </fieldset>
        <?php else: ?>
          <input type="hidden" name="taal" value="<?= e($talen[0]) ?>">
        <?php endif; ?>

        <div class="verborgen" aria-hidden="true">
          <label for="website">Website</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="veld<?= isset($fouten['akkoord']) ? ' veld-fout' : '' ?>">
          <label class="keuze">
            <input type="checkbox" name="akkoord" value="1" required>
            <span><?= str_replace(
                ['{voorwaarden}', '{privacy}'],
                ['<a href="/voorwaarden" target="_blank">' . te('bestel.akkoord.voorwaarden') . '</a>',
                 '<a href="/privacy" target="_blank">' . te('bestel.akkoord.privacy') . '</a>'],
                te('bestel.akkoord')
            ) ?></span>
          </label>
        </div>

        <button type="submit" class="knop knop-groot"><?= te('bestel.knop', ['prijs' => $prijs]) ?></button>
        <p class="hulp"><?= te('bestel.methodes') ?></p>
      </form>
    <?php endif; ?>
  </div>
</section>

<section class="blok blok-licht">
  <div class="wrap smal">
    <h2><?= te('verkoop.over.kop') ?></h2>
    <p><?= te('verkoop.over.tekst') ?></p>
  </div>
</section>

<section class="blok">
  <div class="wrap smal">
    <h2><?= te('verkoop.vragen.kop') ?></h2>
    <?php for ($i = 1; $i <= 5; $i++): ?>
      <details class="vraag">
        <summary><?= te("verkoop.vraag.$i") ?></summary>
        <p><?= te("verkoop.antwoord.$i", ['levering' => $levering]) ?></p>
      </details>
    <?php endfor; ?>
  </div>
</section>
