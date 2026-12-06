/* IUWAU — thème clair / sombre. Chargé dans <head> (sans defer) pour éviter tout clignotement. */
(function () {
  var cle = 'iuwau_theme', d = document.documentElement;
  function choix() { try { return localStorage.getItem(cle) || 'auto'; } catch (x) { return 'auto'; } }
  function sombreSysteme() { return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches); }
  function appliquer() { var c = choix(); d.setAttribute('data-theme', c === 'sombre' || (c === 'auto' && sombreSysteme()) ? 'dark' : 'light'); majBoutons(); }
  function majBoutons() {
    var sombre = d.getAttribute('data-theme') === 'dark';
    var bs = document.querySelectorAll ? document.querySelectorAll('[data-theme-bascule]') : [];
    for (var i = 0; i < bs.length; i++) { bs[i].textContent = sombre ? '☀️' : '🌙'; bs[i].setAttribute('aria-label', sombre ? 'Passer en mode clair' : 'Passer en mode sombre'); }
    var rs = document.querySelectorAll ? document.querySelectorAll('input[name="theme"]') : [];
    for (var j = 0; j < rs.length; j++) rs[j].checked = rs[j].value === choix();
  }
  appliquer();
  try { window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { if (choix() === 'auto') appliquer(); }); } catch (x) {}
  window.addEventListener('storage', function (e) { if (e.key === cle) appliquer(); });
  document.addEventListener('DOMContentLoaded', majBoutons);
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-theme-bascule]');
    if (!b) return;
    try { localStorage.setItem(cle, d.getAttribute('data-theme') === 'dark' ? 'clair' : 'sombre'); } catch (x) {}
    appliquer();
  });
  document.addEventListener('change', function (ev) {
    var r = ev.target;
    if (r && r.name === 'theme' && r.matches('input[type=radio]')) { try { localStorage.setItem(cle, r.value); } catch (x) {} appliquer(); }
  });
})();
