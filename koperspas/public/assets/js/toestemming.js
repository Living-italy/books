/*
 * Cookiemelding. Standaard: alleen noodzakelijk. GA4 en Clarity laden pas na "Meten toestaan".
 * De keuze wordt 180 dagen in localStorage bewaard.
 */
(function () {
  var script = document.currentScript;
  var ga4 = script.getAttribute('data-ga4');
  var clarity = script.getAttribute('data-clarity');
  var SLEUTEL = 'kp_toestemming';

  function laadMeten() {
    if (ga4) {
      var s = document.createElement('script');
      s.async = true;
      s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga4);
      document.head.appendChild(s);
      window.dataLayer = window.dataLayer || [];
      window.gtag = function () { window.dataLayer.push(arguments); };
      window.gtag('js', new Date());
      window.gtag('config', ga4, { anonymize_ip: true });
    }
    if (clarity) {
      window.clarity = window.clarity || function () { (window.clarity.q = window.clarity.q || []).push(arguments); };
      var c = document.createElement('script');
      c.async = true;
      c.src = 'https://www.clarity.ms/tag/' + encodeURIComponent(clarity);
      document.head.appendChild(c);
    }
  }

  function bewaard() {
    try {
      var w = JSON.parse(localStorage.getItem(SLEUTEL) || 'null');
      if (w && w.tot > Date.now()) { return w.keuze; }
    } catch (e) {}
    return null;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var keuze = bewaard();
    if (keuze === 'ja') { laadMeten(); return; }
    if (keuze === 'nee') { return; }
    var melding = document.getElementById('cookie');
    if (!melding) { return; }
    melding.hidden = false;
    melding.addEventListener('click', function (ev) {
      var k = ev.target.getAttribute('data-toestemming');
      if (!k) { return; }
      try { localStorage.setItem(SLEUTEL, JSON.stringify({ keuze: k, tot: Date.now() + 180 * 864e5 })); } catch (e) {}
      melding.hidden = true;
      if (k === 'ja') { laadMeten(); }
    });
  });
})();
