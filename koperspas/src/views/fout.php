<?php
/* Foutpagina. $titel en $tekst komen uit de aanroep. */
$smal = true;
$noindex = true;
?>
<section class="blok">
  <h1><?= e($titel) ?></h1>
  <p><?= e($tekst) ?></p>
  <p><a class="knop" href="/"><?= te('fout.terug') ?></a></p>
</section>
