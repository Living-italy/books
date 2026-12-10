/* Beheer: vraag om bevestiging voor "markeer als terugbetaald". */
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (f.classList && f.classList.contains('bevestig') && !window.confirm(f.getAttribute('data-vraag'))) {
    ev.preventDefault();
  }
});
