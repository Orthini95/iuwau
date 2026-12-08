/*
 * IUWAU — app.js : le socle JavaScript du site (léger, sans bibliothèque, sans rien d'extérieur).
 *
 * Principe : « amélioration progressive ». Sans JavaScript, le site marche exactement comme avant ;
 * avec JavaScript, il devient plus rapide et plus agréable. Cinq fonctions :
 *   1. Navigation rapide : les liens ne rechargent plus tout (ni polices, ni CSS) ; la page suivante
 *      est même préchargée dès que le doigt ou la souris touche le lien.
 *   2. Barre de chargement en haut de l'écran.
 *   3. Réduction des photos AVANT l'envoi (résout les photos trop lourdes et les HEIC d'iPhone).
 *   4. Anti double-clic sur les boutons d'envoi.
 *   5. Petits plus : messages qui disparaissent seuls, recherche en direct dans les tableaux.
 *
 * Sécurité : aucun code n'est exécuté depuis les pages reçues (elles sont lues avec DOMParser, jamais
 * évaluées) ; tout reste sur la même origine ; la politique CSP n'autorise que ce fichier.
 */
/* Traduction de l'interface : en anglais, assets/i18n_en.js fournit le dictionnaire (chargé avant ce fichier) */
(function () { var a = window.alert; window.alert = function (m) { return a.call(window, th(String(m))); }; })();
function th(t) {
  var d = window.IUWAU_EN; if (!d || typeof t !== 'string') return t;
  if (d[t]) return d[t];
  var cles = window.IUWAU_EN_CLES || (window.IUWAU_EN_CLES = Object.keys(d).sort(function (a, b) { return b.length - a.length; }));
  for (var i = 0; i < cles.length; i++) if (t.indexOf(cles[i]) !== -1) t = t.split(cles[i]).join(d[cles[i]]);
  return t;
}
(function () {
  'use strict';

  var racine = document.documentElement;
  var RACINE = (document.currentScript && document.currentScript.src ? document.currentScript.src : location.href).replace(/assets\/app\.js.*$/, '');
  var prefereMoinsDeMouvement = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var economieData = navigator.connection && navigator.connection.saveData;

  /* ---------- 2. Barre de chargement ---------- */
  var barre = document.createElement('div');
  barre.id = 'barre-chargement';
  barre.setAttribute('aria-hidden', 'true');
  racine.appendChild(barre);
  var minuteurBarre = null;

  function barreDebut() {
    clearInterval(minuteurBarre);
    var p = 8;
    barre.style.transition = 'none';
    barre.style.opacity = '1';
    barre.style.width = p + '%';
    void barre.offsetWidth;
    barre.style.transition = 'width .3s ease, opacity .3s ease';
    minuteurBarre = setInterval(function () {
      p += (92 - p) * 0.12;          // ralentit en approchant de la fin
      barre.style.width = p + '%';
    }, 250);
  }
  function barreFin() {
    clearInterval(minuteurBarre);
    barre.style.width = '100%';
    setTimeout(function () { barre.style.opacity = '0'; }, 220);
    setTimeout(function () { barre.style.width = '0'; }, 560);
  }

  /* ---------- 1. Navigation rapide ---------- */
  var cache = new Map();          // adresse -> { t: heure, p: promesse du texte HTML }
  var DUREE_CACHE = 20000;        // 20 s : une page préchargée reste valable un instant seulement
  var navigationEnCours = 0;

  function memeOrigine(url) { return url.origin === location.origin; }

  function lienEligible(a, e) {
    if (!a || !a.href) return false;
    if (a.target && a.target !== '_self') return false;
    if (a.hasAttribute('download') || a.hasAttribute('data-dur')) return false;
    if (e && (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) return false;
    var u;
    try { u = new URL(a.href, location.href); } catch (x) { return false; }
    if (!/^https?:$/.test(u.protocol) || !memeOrigine(u)) return false;
    if (/\/(parametres|profil)\.php$/.test(u.pathname)) return false;   // ces pages démarrent leurs réglages (économie de données, notifications) au chargement complet
    if (u.pathname === location.pathname && u.search === location.search && u.hash) return false;  // simple ancre
    // Jamais en navigation rapide : déconnexion, fichiers, PDF, exports, impressions
    if (/(^|[?&])lang=/.test(u.search)) return false;   // changement de langue : navigation complète, jamais de préchargement
    if (/\/(logout|fichier|fichier_preuve|salle_qr)\.php$/.test(u.pathname)) return false;
    if (/\/pdf\//.test(u.pathname) || /(^|[?&])(export|pdf|imprimer|telecharger)=/.test(u.search)) return false;
    if (/\.(pdf|zip|csv|png|jpe?g|webp|gif|svg|docx?|xlsx?)$/i.test(u.pathname)) return false;
    return true;
  }

  function chercher(url) {
    var c = cache.get(url);
    if (c && Date.now() - c.t < DUREE_CACHE) return c.p;
    var p = fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-nav', 'Accept': 'text/html' } })
      .then(function (r) {
        var type = r.headers.get('content-type') || '';
        if (!r.ok || type.indexOf('text/html') === -1) throw new Error('non-html');
        return r.text().then(function (texte) { return { texte: texte, url: r.url }; });
      })
      .then(function (res) {
        // Un résultat « page de connexion » (session momentanément introuvable) ne doit JAMAIS être gardé : il serait affiché au clic suivant
        if (/\/(login|index)\.php$/.test(new URL(res.url).pathname) && !/\/(login|index)\.php$/.test(new URL(url).pathname)) cache.delete(url);
        return res;
      });
    cache.set(url, { t: Date.now(), p: p });
    p.catch(function () { cache.delete(url); });
    return p;
  }

  function styleInline(doc) {
    var s = '';
    doc.querySelectorAll('head style').forEach(function (n) { s += n.textContent; });
    return s;
  }

  function afficher(resultat, pousser) {
    var doc = new DOMParser().parseFromString(resultat.texte, 'text/html');
    var nouveauCorps = doc.body;
    // Même « famille » de page ? (portail / site / connexion + même couleur) sinon on charge normalement
    var memeFamille = nouveauCorps && nouveauCorps.className.split(' ')[0] === document.body.className.split(' ')[0]
      && (nouveauCorps.className.match(/esp-\w+/) || [''])[0] === (document.body.className.match(/esp-\w+/) || [''])[0]
      && styleInline(doc) === styleInline(document)
      && !doc.querySelector('meta[http-equiv="refresh"]');
    if (!memeFamille) return false;

    document.title = doc.title;
    document.body.className = nouveauCorps.className;
    document.body.innerHTML = nouveauCorps.innerHTML;
    if (pousser) history.pushState({ iuwau: 1 }, '', resultat.url);
    window.scrollTo(0, 0);
    document.body.classList.add('page-entree');
    if (!prefereMoinsDeMouvement) setTimeout(function () { document.body.classList.remove('page-entree'); }, 400);
    initialiser();
    return true;
  }

  function aller(url, pousser) {
    var numero = ++navigationEnCours;
    barreDebut();
    chercher(url).then(function (res) {
      if (numero !== navigationEnCours) return;                       // l'utilisateur a cliqué ailleurs entre-temps
      var u = new URL(res.url);
      if (/\/(parametres|profil)\.php$/.test(u.pathname)) { location.href = res.url; return; }
      // Redirigé vers la connexion / l'accueil public (session finie) : on laisse le navigateur faire
      if (/\/(login|index)\.php$/.test(u.pathname) && !/\/(login|index)\.php$/.test(new URL(url).pathname)) {
        // Avant de croire que la session est finie : une vraie navigation vers la page demandée (une seule fois par page)
        var cle = 'iuwau_essai_' + url, deja = null;
        try { deja = sessionStorage.getItem(cle); sessionStorage.setItem(cle, String(Date.now())); } catch (x) {}
        if (!deja || Date.now() - parseInt(deja, 10) > 15000) { cache.delete(url); location.href = url; return; }
        location.href = res.url; return;
      }
      if (!afficher(res, pousser)) { location.href = url; return; }
      barreFin();
    }).catch(function () { if (numero === navigationEnCours) location.href = url; });
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a');
    if (!lienEligible(a, e)) return;
    if (!window.history || !window.fetch || !window.DOMParser) return;
    e.preventDefault();
    aller(new URL(a.href, location.href).href, true);
  });

  window.addEventListener('popstate', function () { aller(location.href, false); });

  // Préchargement : dès que le doigt ou la souris approche un lien
  function precharger(e) {
    if (economieData) return;
    var a = e.target.closest && e.target.closest('a');
    if (!lienEligible(a, null)) return;
    var u = new URL(a.href, location.href).href;
    if (u === location.href) return;
    chercher(u).catch(function () {});
  }
  document.addEventListener('touchstart', precharger, { passive: true });
  document.addEventListener('mouseover', precharger, { passive: true });

  /* Confirmation avant une action : <button|a data-confirm="Question ?" data-titre="Titre" data-oui="Oui"> — fenêtre façon Facebook */
  function demander(titre, texte, oui, suite) {
    var fond = document.createElement('div');
    fond.className = 'dlg-fond';
    fond.innerHTML = th('<div class="dlg" role="alertdialog" aria-modal="true"><h3></h3><p></p><div class="dlg-btns"><button type="button" class="dlg-non">Non</button><button type="button" class="dlg-oui"></button></div></div>');
    fond.querySelector('h3').textContent = th(titre || 'Confirmer ?');
    fond.querySelector('p').textContent = th(texte);
    fond.querySelector('.dlg-oui').textContent = th(oui || 'Oui');
    function fermer() { fond.remove(); document.removeEventListener('keydown', touche); }
    function touche(e) { if (e.key === 'Escape') fermer(); }
    fond.addEventListener('click', function (e) { if (e.target === fond || e.target.classList.contains('dlg-non')) fermer(); });
    fond.querySelector('.dlg-oui').addEventListener('click', function () { fermer(); suite(); });
    document.addEventListener('keydown', touche);
    document.body.appendChild(fond);
    fond.querySelector('.dlg-non').focus();
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-confirm]');
    if (!b || b.dataset.confirme === '1') return;
    e.preventDefault(); e.stopPropagation();
    demander(b.getAttribute('data-titre'), b.getAttribute('data-confirm'), b.getAttribute('data-oui'), function () {
      if (b.tagName === 'A') { location.href = b.href; return; }
      b.dataset.confirme = '1';
      if (b.form && b.form.requestSubmit) b.form.requestSubmit(b); else b.click();
      setTimeout(function () { delete b.dataset.confirme; }, 300);
    });
  }, true);

  /* ---------- 4. Anti double-clic + barre pour les envois de formulaires ---------- */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!(f instanceof HTMLFormElement) || f.hasAttribute('data-libre')) return;
    if (f.dataset.envoi === '1') { e.preventDefault(); return; }      // déjà envoyé : on ignore le 2e clic
    f.dataset.envoi = '1';
    barreDebut();
    // « setTimeout 0 » : le formulaire est déjà lu ; on peut griser les boutons sans perdre leur valeur
    setTimeout(function () {
      f.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
        b.classList.add('envoi-en-cours'); b.setAttribute('aria-busy', 'true');
      });
      f.classList.add('formulaire-envoi');
    }, 0);
  });
  // Retour arrière (cache du navigateur) : on remet les boutons en état
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) {
      document.querySelectorAll('form').forEach(function (f) { delete f.dataset.envoi; f.classList.remove('formulaire-envoi'); });
      document.querySelectorAll('.envoi-en-cours').forEach(function (b) { b.classList.remove('envoi-en-cours'); b.removeAttribute('aria-busy'); });
      barreFin();
    }
  });

  /* ---------- 3. Réduction des photos avant l'envoi ---------- */
  function octets(n) { return n > 1048576 ? (n / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'; }

  function lireImage(fichier) {
    if (window.createImageBitmap) {
      return createImageBitmap(fichier, { imageOrientation: 'from-image' }).catch(function () { return chargerImg(fichier); });
    }
    return chargerImg(fichier);
  }
  function chargerImg(fichier) {
    return new Promise(function (ok, ko) {
      var img = new Image(), url = URL.createObjectURL(fichier);
      img.onload = function () { URL.revokeObjectURL(url); ok(img); };
      img.onerror = function () { URL.revokeObjectURL(url); ko(new Error('illisible')); };
      img.src = url;
    });
  }

  function reduirePhoto(input) {
    var fichier = input.files && input.files[0];
    var note = input.parentNode.querySelector('.note-reduction');
    if (note) note.remove();
    if (!fichier || !window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) return;
    var estImage = /^image\//.test(fichier.type) || /\.(heic|heif|jpe?g|png|webp|gif|bmp|avif)$/i.test(fichier.name);
    if (!estImage || fichier.type === 'image/gif') return;            // PDF et GIF animés : inchangés
    var max = parseInt(input.getAttribute('data-max') || '1600', 10);
    var msg = document.createElement('small');
    msg.className = 'aide note-reduction';
    msg.textContent = th('Préparation de la photo…');
    input.insertAdjacentElement('afterend', msg);

    lireImage(fichier).then(function (img) {
      var l = img.width, h = img.height, ratio = Math.min(1, max / Math.max(l, h));
      var c = document.createElement('canvas');
      c.width = Math.round(l * ratio); c.height = Math.round(h * ratio);
      var g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);      // fond blanc (PNG transparents)
      g.drawImage(img, 0, 0, c.width, c.height);
      if (img.close) img.close();
      c.toBlob(function (blob) {
        if (!blob) { msg.remove(); return; }
        // On remplace seulement si c'est utile : plus léger, ou format que le serveur ne lit pas (HEIC)
        var heic = /hei[cf]/i.test(fichier.type + fichier.name);
        if (blob.size >= fichier.size && !heic) { msg.textContent = th('✓ Photo prête (') + octets(fichier.size) + ').'; return; }
        var nom = (fichier.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
        var neuf = new File([blob], nom, { type: 'image/jpeg', lastModified: Date.now() });
        var dt = new DataTransfer(); dt.items.add(neuf);
        input.files = dt.files;
        msg.textContent = th('✓ Photo réduite : ') + octets(fichier.size) + ' → ' + octets(blob.size) + '.';
      }, 'image/jpeg', 0.86);
    }).catch(function () { msg.remove(); });                           // format illisible ici : le serveur décidera
  }

  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t && t.matches && t.matches('input[type="file"]') && /image/.test(t.getAttribute('accept') || '')) reduirePhoto(t);
  });

  /* ---------- 5. Petits plus ---------- */
  /* ---------- 6. Messagerie : envoi sans recharger + nouveaux messages en direct ---------- */
  var minuteurChat = null;

  /* La discussion occupe exactement la hauteur VISIBLE de l'écran (barre d'adresse, clavier) : la saisie ne disparaît plus. */
  function ajusterChat() {
    var c = document.querySelector('.chat'); if (!c) return;
    if (window.innerWidth > 760) { c.style.height = ''; return; }
    var h = (window.visualViewport && window.visualViewport.height) || window.innerHeight;
    c.style.height = Math.round(h) + 'px';
    c.style.bottom = 'auto';
    var f = document.getElementById('fil'); if (f && f.scrollHeight - f.scrollTop - f.clientHeight < 200) f.scrollTop = f.scrollHeight;
  }
  window.addEventListener('resize', ajusterChat);
  window.addEventListener('orientationchange', ajusterChat);
  if (window.visualViewport) { window.visualViewport.addEventListener('resize', ajusterChat); window.visualViewport.addEventListener('scroll', function () { var c = document.querySelector('.chat'); if (c && window.innerWidth <= 760) window.scrollTo(0, 0); }); }

  function initialiserChat() {
    ajusterChat();
    clearTimeout(minuteurChat);
    var zone = document.querySelector('[data-chat]');
    if (!zone) return;
    var fil = document.getElementById('fil');
    // Photo de profil : seulement sous le DERNIER message d'une série du même auteur (refait à chaque ouverture de page et à chaque nouveau message)
    (function () {
      var chat = fil && fil.closest('.chat'), occupe = false;
      if (!chat) return;
      function marquer() {
        if (occupe) return; occupe = true;
        var l = fil.querySelectorAll('.bulle-ligne');
        for (var i = 0; i < l.length; i++) {
          var n = l[i].nextElementSibling;
          var meme = n && n.classList.contains('bulle-ligne') && n.getAttribute('data-au') === l[i].getAttribute('data-au');
          l[i].classList.toggle('fin-serie', !meme);
        }
        chat.classList.add('js-series');
        occupe = false;
      }
      marquer();
      if (window.MutationObserver) new MutationObserver(marquer).observe(fil, { childList: true });
    })();
    var form = zone.querySelector('[data-chat-form]');
    var info = zone.querySelector('.chat-info');
    var base = zone.getAttribute('data-url');
    var enCours = false;

    function bas(force) {
      var proche = fil.scrollHeight - fil.scrollTop - fil.clientHeight < 140;
      if (force || proche) fil.scrollTop = fil.scrollHeight;
    }
    var MOIS = window.IUWAU_EN ? ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] : ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    function jour(t) { return t.slice(0, 10); }
    function libelleJour(t) {
      var d = new Date(); var aj = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
      d.setDate(d.getDate() - 1); var hi = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
      var h = t.slice(11, 16), j = jour(t);
      if (j === aj) return h; if (j === hi) return 'HIER, ' + h;
      return parseInt(t.slice(8, 10), 10) + ' ' + MOIS[parseInt(t.slice(5, 7), 10) - 1].toUpperCase() + ', ' + h;
    }
    function separateurs() {
      var prec = '';
      fil.querySelectorAll('.bulle-ligne').forEach(function (l) {
        var t = l.getAttribute('data-t') || ''; if (!t) return;
        var av = l.previousElementSibling;
        var aSep = av && av.classList.contains('chat-jour');
        if (jour(t) !== prec) { if (!aSep) { var s = document.createElement('div'); s.className = 'chat-jour'; s.textContent = libelleJour(t); fil.insertBefore(s, l); } prec = jour(t); }
        else if (aSep) av.remove();
      });
    }
    function ajouter(html, dernier) {
      if (dernier) fil.setAttribute('data-dernier', dernier);
      if (!html) return false;
      var vide = document.getElementById('fil-vide'); if (vide) vide.remove();
      var t = document.createElement('div'); t.innerHTML = html;
      var neuf = false;
      while (t.firstChild) {
        var n = t.firstChild;
        if (n.nodeType === 1 && n.getAttribute('data-mid') && fil.querySelector('[data-mid="' + n.getAttribute('data-mid') + '"]')) { t.removeChild(n); continue; }
        fil.appendChild(n); neuf = true;
      }
      separateurs();
      return neuf;
    }
    function majLive(d) {
      if (d.etats) Object.keys(d.etats).forEach(function (id) {
        var c = fil.querySelector('[data-mid="' + id + '"] [data-coches]'); if (!c) return;
        var e = d.etats[id]; c.className = 'coches c' + e; c.textContent = e ? '✓✓' : '✓'; c.title = th(['Envoyé', 'Reçu', 'Lu'][e]);
      });
      var p = zone.querySelector('.chat-presence');
      if (p && d.presence) { p.textContent = d.presence; p.classList.toggle('on', d.presence === 'en ligne'); var av = zone.querySelector('.av-pres'); if (av) av.classList.toggle('on', d.presence === 'en ligne'); }
    }
    function remplacer(html) {
      var t = document.createElement('div'); t.innerHTML = html;
      Array.prototype.slice.call(t.children).forEach(function (n) {
        var id = n.getAttribute('data-mid'), ex = id && fil.querySelector('[data-mid="' + id + '"]');
        if (ex) ex.replaceWith(n);
      });
    }
    var echecs = 0, bandeau = null;
    function etatReseau(ok) {
      if (ok) { echecs = 0; if (bandeau) { bandeau.remove(); bandeau = null; } return; }
      if (++echecs >= 3 && !bandeau) { bandeau = document.createElement('div'); bandeau.className = 'chat-reseau'; bandeau.textContent = 'Connexion faible… nouvel essai automatique'; zone.insertBefore(bandeau, fil); }
    }
    function actualiser(vite) {
      clearTimeout(minuteurChat);
      if (!document.body.contains(fil)) return;
      if (enCours) { minuteurChat = setTimeout(actualiser, 1500); return; }
      if (document.hidden && !vite) { minuteurChat = setTimeout(actualiser, 6000); return; }
      enCours = true;
      var url = base + '&json=1&apres=' + encodeURIComponent(fil.getAttribute('data-dernier') || 0) + '&depuis=' + encodeURIComponent(fil.getAttribute('data-depuis') || '');
      fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
        .then(function (r) { if (r.redirected) { location.reload(); throw new Error('redirige'); } if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) {
          if (d.maj && d.maj.length) remplacer(d.maj.join(''));
          if (d.now) fil.setAttribute('data-depuis', d.now);
          if (ajouter(d.html, d.dernier)) bas(false);
          majLive(d); etatReseau(true);
        })
        .catch(function () { etatReseau(false); })
        .then(function () { enCours = false; minuteurChat = setTimeout(actualiser, document.hidden ? 6000 : (echecs ? 6000 : 2500)); });
    }
    // Retour sur l'onglet / l'application ou retour du réseau : on interroge tout de suite
    function reveil() { if (document.body.contains(fil)) actualiser(true); }
    document.addEventListener('visibilitychange', function () { if (!document.hidden) reveil(); });
    window.addEventListener('online', reveil);
    window.addEventListener('focus', reveil);
    window.addEventListener('pageshow', reveil);

    separateurs();
    bas(true);
    minuteurChat = setTimeout(actualiser, 2500);

    // Signalement d'un message
    function signalerMessage(mid) {
      document.getElementById('signaler-mid').value = mid;
      demander(th('Signaler ce message ?'), th('Il sera transmis à l\'administration.'), th('Signaler'), function () { document.getElementById('form-signaler').submit(); });
    }
    function csrfDuForm() { var i = document.querySelector('[data-chat-form] input[name="csrf"]') || document.querySelector('#form-signaler input[name="csrf"]'); return i ? i.value : ''; }
    function copier(texte) {
      if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(texte).catch(function () {}); return; }
      var t = document.createElement('textarea'); t.value = texte; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (e) {} t.remove();
    }
    // Mise à jour IMMÉDIATE de la réaction à l'écran (le serveur confirme ensuite) : l'action paraît instantanée
    function reactionOptimiste(mid, emoji) {
      var lg = fil.querySelector('[data-mid="' + mid + '"]'); if (!lg) return null;
      var sauve = lg.outerHTML, zone = lg.querySelector('.bulle-reacs');
      function nb(ch) { var i = ch.querySelector('i'); return i ? parseInt(i.textContent, 10) || 1 : 1; }
      function fixer(ch, n) { ch.innerHTML = ch.getAttribute('data-reac') + (n > 1 ? ' <i>' + n + '</i>' : ''); }
      var mienne = zone && zone.querySelector('.bulle-reac.mienne');
      if (mienne) { var n0 = nb(mienne) - 1; if (n0 <= 0) mienne.remove(); else { fixer(mienne, n0); mienne.classList.remove('mienne'); } }
      if (!(mienne && mienne.getAttribute('data-reac') === emoji)) {
        if (!zone) { zone = document.createElement('span'); zone.className = 'bulle-reacs'; (lg.querySelector('.bulle-meta') || lg.querySelector('.bulle') || lg).insertAdjacentElement('afterend', zone); }
        var ex = zone.querySelector('.bulle-reac[data-reac="' + emoji + '"]');
        if (ex) { fixer(ex, nb(ex) + 1); ex.classList.add('mienne'); }
        else { var b = document.createElement('button'); b.type = 'button'; b.className = 'bulle-reac mienne'; b.setAttribute('data-reac', emoji); b.textContent = emoji; zone.appendChild(b); }
      }
      return sauve;
    }
    function reagir(mid, emoji) {
      var sauve = reactionOptimiste(mid, emoji);
      var fd = new FormData(); fd.append('csrf', csrfDuForm()); fd.append('action', 'reagir'); fd.append('mid', mid); fd.append('emoji', emoji);
      function tenter(n) {
        return fetch(base, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-chat', 'Accept': 'application/json' } })
          .then(function (r) { if (r.status === 419 || r.redirected) throw new Error('session'); return r.json(); })
          .catch(function (err) { if (n < 2) return new Promise(function (ok) { setTimeout(ok, 600); }).then(function () { return tenter(n + 1); }); throw err; });
      }
      tenter(0)
        .then(function (d) { if (d.ok) remplacer(d.html); else { if (sauve) { var t = document.createElement('div'); t.innerHTML = sauve; remplacer(t.innerHTML); } alert(d.erreur || th('Réaction impossible.')); } })
        .catch(function () { if (sauve) { var t = document.createElement('div'); t.innerHTML = sauve; remplacer(t.innerHTML); } });
    }
    function supprimerMessage(mid) {
      var lgs = fil.querySelector('[data-mid="' + mid + '"]'); if (lgs) lgs.style.opacity = '.4';
      var fd = new FormData(); fd.append('csrf', csrfDuForm()); fd.append('action', 'supprimer'); fd.append('mid', mid);
      fetch(base, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-chat', 'Accept': 'application/json' } })
        .then(function (r) { if (r.status === 419 || r.redirected) throw new Error('session'); return r.json(); })
        .then(function (d) { if (d.ok) remplacer(d.html); else alert(d.erreur || 'Suppression impossible.'); })
        .catch(function () { alert(th('Suppression impossible pour le moment. Vérifie ta connexion puis réessaie.')); });
    }
    var modifMid = null;
    function quitterModif() {
      modifMid = null;
      if (!form) return;
      form.classList.remove('en-modif'); var z = form.querySelector('textarea'); if (z) { z.value = ''; z.style.height = 'auto'; }
      var bm = zone.querySelector('.chat-modif'); if (bm) bm.remove();
      form.classList.remove('a-texte');
    }
    function commencerModif(ligne) {
      if (!form) return;
      modifMid = ligne.getAttribute('data-mid');
      var z = form.querySelector('textarea'); z.value = ligne.getAttribute('data-brut') || '';
      z.dispatchEvent(new Event('input'));
      form.classList.add('en-modif', 'a-texte');
      var bm = zone.querySelector('.chat-modif');
      if (!bm) { bm = document.createElement('div'); bm.className = 'chat-modif'; bm.innerHTML = th('<span>✏️ Modification du message</span><button type="button">Annuler</button>'); zone.insertBefore(bm, form); bm.querySelector('button').addEventListener('click', quitterModif); }
      z.focus();
    }
    // ----- Répondre à un message (comme WhatsApp) -----
    var repMid = null;
    function quitterReponse() {
      repMid = null;
      var b = zone.querySelector('.chat-reponse'); if (b) b.remove();
      var h = form && form.querySelector('input[name="reponse"]'); if (h) h.remove();
    }
    function commencerReponse(ligne) {
      if (!form || modifMid) return;
      quitterReponse();
      repMid = ligne.getAttribute('data-mid');
      var nom = ligne.classList.contains('moi') ? 'Toi' : (ligne.getAttribute('data-nom') || '');
      var txt = ligne.getAttribute('data-brut') || (ligne.querySelector('.bulle-img') ? th('📷 Photo') : 'Message');
      if (txt.length > 90) txt = txt.slice(0, 90) + '…';
      var h = document.createElement('input'); h.type = 'hidden'; h.name = 'reponse'; h.value = repMid; form.appendChild(h);
      var b = document.createElement('div'); b.className = 'chat-reponse';
      var c = document.createElement('div'); c.className = 'chat-reponse-txt';
      var n = document.createElement('b'); n.textContent = '↩️ ' + nom; var t = document.createElement('span'); t.textContent = txt;
      c.appendChild(n); c.appendChild(t);
      var x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', th('Annuler la réponse')); x.textContent = '✕'; x.addEventListener('click', quitterReponse);
      b.appendChild(c); b.appendChild(x); zone.insertBefore(b, form);
      form.querySelector('textarea').focus();
    }
    function allerAuMessage(mid) {
      var l = fil.querySelector('.bulle-ligne[data-mid="' + mid + '"]'); if (!l) return;
      l.scrollIntoView({ block: 'center', behavior: 'smooth' });
      l.classList.add('flash'); setTimeout(function () { l.classList.remove('flash'); }, 1600);
    }
    // Glisser un message vers la droite = répondre
    (function () {
      var x0 = 0, y0 = 0, ligne = null, fait = false;
      fil.addEventListener('touchstart', function (e) {
        var t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; fait = false;
        ligne = e.target.closest('.bulle-ligne'); if (ligne && ligne.classList.contains('supprime')) ligne = null;
      }, { passive: true });
      fil.addEventListener('touchmove', function (e) {
        if (!ligne || fait) return;
        var t = e.touches[0], dx = t.clientX - x0, dy = Math.abs(t.clientY - y0);
        if (dx > 0 && dy < 30) ligne.style.transform = 'translateX(' + Math.min(dx, 70) + 'px)';
        if (dx > 64 && dy < 30) { fait = true; ligne.style.transform = ''; if (navigator.vibrate) navigator.vibrate(15); commencerReponse(ligne); }
      }, { passive: true });
      fil.addEventListener('touchend', function () { if (ligne) ligne.style.transform = ''; ligne = null; }, { passive: true });
    })();
    function ouvrirActions(ligne) {
      var mien = ligne.classList.contains('moi'), mid = ligne.getAttribute('data-mid');
      var texte = ligne.getAttribute('data-brut') || '';
      var fond = document.createElement('div'); fond.className = 'feuille-fond';
      var h = '<div class="feuille feuille-actions" role="dialog" aria-modal="true"><div class="feuille-liste">';
      var miennes = {}; ligne.querySelectorAll('.bulle-reac.mienne').forEach(function (x) { miennes[x.getAttribute('data-reac')] = 1; });
      h += '<div class="feuille-emojis">';
      ['👍', '❤️', '😂', '😮', '😢', '🙏'].forEach(function (x) { h += '<button type="button" class="feuille-emo' + (miennes[x] ? ' choisi' : '') + '" data-emo="' + x + '" aria-label="Réagir ' + x + '">' + x + '</button>'; });
      h += '</div>';
      h += th('<button type="button" class="feuille-act" data-a="repondre">↩️ Répondre</button>');
      if (texte) h += th('<button type="button" class="feuille-act" data-a="copier">📋 Copier le texte</button>');
      if (mien && ligne.getAttribute('data-modifiable') === '1') h += th('<button type="button" class="feuille-act" data-a="modifier">✏️ Modifier</button>');
      if (mien) h += th('<button type="button" class="feuille-act danger" data-a="supprimer">🗑️ Supprimer pour tous</button>');
      if (!mien) h += th('<button type="button" class="feuille-act danger" data-a="signaler">⚠️ Signaler</button>');
      h += th('<button type="button" class="feuille-act" data-a="fermer">Annuler</button></div></div>');
      fond.innerHTML = h;
      function fermer() { fond.remove(); document.removeEventListener('keydown', touche); }
      function touche(e) { if (e.key === 'Escape') fermer(); }
      document.addEventListener('keydown', touche);
      var ouvertA = Date.now();
      fond.addEventListener('click', function (e) {
        if (Date.now() - ouvertA < 450) return;                       // le doigt de l'appui long ne doit pas refermer la feuille
        if (e.target === fond) { fermer(); return; }
        var em = e.target.closest('[data-emo]');
        if (em) { fermer(); reagir(mid, em.getAttribute('data-emo')); return; }
        var b = e.target.closest('[data-a]'); if (!b) return;
        var a = b.getAttribute('data-a'); fermer();
        if (a === 'repondre') commencerReponse(ligne);
        else if (a === 'copier') copier(texte);
        else if (a === 'modifier') commencerModif(ligne);
        else if (a === 'supprimer') demander(th('Supprimer ce message ?'), th('Il sera supprimé pour tous les membres de la discussion.'), 'Supprimer', function () { supprimerMessage(mid); });
        else if (a === 'signaler') signalerMessage(mid);
      });
      document.body.appendChild(fond);
    }
    fil.addEventListener('click', function (e) {
      var ct = e.target.closest('[data-cite]');
      if (ct) { allerAuMessage(ct.getAttribute('data-cite')); return; }
      var sg = e.target.closest('[data-signaler]');
      if (sg) { signalerMessage(sg.getAttribute('data-signaler')); return; }
      var rc = e.target.closest('[data-reac]');
      if (rc) { var lg = rc.closest('.bulle-ligne'); if (lg) reagir(lg.getAttribute('data-mid'), rc.getAttribute('data-reac')); return; }
    });
    // Appui long (téléphone) ou clic droit / appui prolongé (ordinateur) = menu du message
    (function () {
      var minuteur = null, derniere = 0;
      function ouvrir(ligne) { if (!ligne || ligne.classList.contains('supprime') || Date.now() - derniere < 700) return; derniere = Date.now(); if (navigator.vibrate) navigator.vibrate(12); ouvrirActions(ligne); }
      function armer(e, ms) {
        var cible = e.target; if (cible.closest && cible.closest('a, [data-cite], [data-reac], [data-signaler]')) return;
        var ligne = cible.closest && cible.closest('.bulle-ligne'); if (!ligne || !cible.closest('.bulle')) return;
        clearTimeout(minuteur); minuteur = setTimeout(function () { ouvrir(ligne); }, ms);
      }
      function annuler() { clearTimeout(minuteur); }
      var x0 = 0, y0 = 0;
      fil.addEventListener('touchstart', function (e) { var t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; armer(e, 450); }, { passive: true });
      fil.addEventListener('touchmove', function (e) { var t = e.touches[0]; if (Math.abs(t.clientX - x0) > 10 || Math.abs(t.clientY - y0) > 10) annuler(); }, { passive: true });
      fil.addEventListener('touchend', annuler, { passive: true });
      fil.addEventListener('touchcancel', annuler, { passive: true });
      fil.addEventListener('mousedown', function (e) { if (e.button === 0) armer(e, 550); });
      fil.addEventListener('mouseup', annuler); fil.addEventListener('mouseleave', annuler);
      fil.addEventListener('contextmenu', function (e) {
        var ligne = e.target.closest && e.target.closest('.bulle-ligne');
        if (ligne && e.target.closest('.bulle')) { e.preventDefault(); annuler(); ouvrir(ligne); }
      });
    })();
    // Groupe : afficher la liste des membres à la place de la discussion (téléphone)
    var bm0 = document.querySelector('[data-membres]'), br0 = document.querySelector('[data-retour-chat]');
    if (bm0) bm0.addEventListener('click', function (e) { e.preventDefault(); document.body.classList.add('voir-membres'); window.scrollTo(0, 0); });
    if (br0) br0.addEventListener('click', function (e) { e.preventDefault(); document.body.classList.remove('voir-membres'); });

    if (!form) return;
    var zoneTexte = form.querySelector('textarea');
    function grandir() { zoneTexte.style.height = 'auto'; var h = Math.min(zoneTexte.scrollHeight, 130); zoneTexte.style.height = h + 'px'; zoneTexte.style.overflowY = zoneTexte.scrollHeight > 130 ? 'auto' : 'hidden'; }
    function etat() { form.classList.toggle('a-texte', zoneTexte.value.trim() !== '' || !!(form.querySelector('input[type=file]').files || []).length); }
    zoneTexte.addEventListener('input', function () { grandir(); etat(); });
    var bEmo = form.querySelector('.chat-emoji');
    if (bEmo) {
      var pan = null;
      bEmo.addEventListener('click', function () {
        if (pan) { pan.remove(); pan = null; return; }
        pan = document.createElement('div'); pan.className = 'chat-emojis';
        '😀 😂 🥰 😍 😘 😊 😉 😎 🤗 🤔 😢 😭 😡 😮 🙏 👍 👏 🙌 💪 ❤️ 🔥 🎉 ✅ 😅'.split(' ').forEach(function (x) {
          var b = document.createElement('button'); b.type = 'button'; b.textContent = x;
          b.addEventListener('click', function () { zoneTexte.value += x; grandir(); etat(); zoneTexte.focus(); });
          pan.appendChild(b);
        });
        form.appendChild(pan);
      });
    }
    // Entrée = retour à la ligne (envoi avec le bouton uniquement)
    form.addEventListener('change', function (e) {
      etat();
      if (e.target.name === 'image' && info) { info.hidden = !e.target.files.length; info.textContent = e.target.files.length ? th('📷 Photo prête — appuie sur envoyer.') : ''; }
    });
    form.addEventListener('submit', function (e) {
      if (!window.fetch || !window.FormData) return;            // sans JavaScript moderne : envoi classique
      e.preventDefault();
      if (form.dataset.envoi === '1') return;
      var texte = zoneTexte.value.trim(), photo = form.querySelector('input[type=file]');
      if (!modifMid && !texte && !(photo.files && photo.files.length)) { zoneTexte.value = '👍'; texte = '👍'; }
      form.dataset.envoi = '1'; form.classList.add('formulaire-envoi');
      var cidEnvoi = Date.now().toString(36) + Math.random().toString(36).slice(2, 10);   // identifiant unique : un renvoi ne crée jamais de doublon
      function envoyer(nouvelEssai) {
        var fd = new FormData(form); fd.append('apres', fil.getAttribute('data-dernier') || 0); fd.append('cid', cidEnvoi);
        if (modifMid) { fd.set('action', 'modifier'); fd.set('mid', modifMid); fd.delete('image'); }
        return fetch(base, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-chat', 'Accept': 'application/json' } })
          .then(function (r) { if (r.status === 419 || r.redirected) throw new Error('session'); return r.json(); })
          .catch(function (err) {
            if (!nouvelEssai || err.message !== 'session') throw err;   // on ne renvoie que si le serveur a REFUSÉ (jamais en cas de doute : pas de doublon)
            // Jeton périmé ou session perdue : on récupère un jeton neuf puis on renvoie UNE fois, sans rien faire perdre à l'utilisateur
            return fetch(base, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
              .then(function (r) { return r.text(); })
              .then(function (t) {
                var m = /name="csrf" value="([a-f0-9]+)"/.exec(t); if (!m) throw err;
                form.querySelector('input[name="csrf"]').value = m[1];
                return envoyer(false);
              });
          });
      }
      function essai(n) {
        return envoyer(true).catch(function (err) {
          if (n >= 3) throw err;
          return new Promise(function (ok) { setTimeout(ok, [600, 1500, 3000][n]); }).then(function () { return essai(n + 1); });   // réseau instable : on réessaie sans déranger l'utilisateur
        });
      }
      essai(0)
        .then(function (d) {
          if (!d.ok) { alert(d.erreur || th('Envoi impossible.')); return; }
          if (modifMid) { remplacer(d.html); quitterModif(); return; }
          quitterReponse();
          zoneTexte.value = ''; grandir(); etat(); var pe = form.querySelector('.chat-emojis'); if (pe) pe.remove(); photo.value = ''; if (info) { info.hidden = true; }
          ajouter(d.html, d.dernier); majLive(d); bas(true);
        })
        .catch(function () {
          if (modifMid) { alert(th('Modification impossible pour le moment. Réessaie.')); return; }
          // Réponse illisible : le message est peut-être parti. On vérifie avant de dire « non envoyé » (évite aussi les doublons).
          var avant = parseInt(fil.getAttribute('data-dernier') || '0', 10), envoye = texte;
          return new Promise(function (ok) { setTimeout(ok, 1200); }).then(function () { enCours = false; actualiser(true); return new Promise(function (ok) { setTimeout(ok, 1500); }); }).then(function () {
            var mes = fil.querySelectorAll('.bulle-ligne.moi'), dern = mes[mes.length - 1];
            var parti = dern && parseInt(dern.getAttribute('data-mid'), 10) > avant && (dern.getAttribute('data-brut') || '') === envoye;
            if (parti) { zoneTexte.value = ''; grandir(); etat(); photo.value = ''; if (info) info.hidden = true; bas(true); }
            else alert(th('Message non envoyé. Vérifie ta connexion puis réessaie.'));
          });
        })
        .then(function () { delete form.dataset.envoi; form.classList.remove('formulaire-envoi'); zoneTexte.focus(); });
    });
  }

  /* ---------- 7. Fil d'actualité : réactions sans recharger, réponses, note photo ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-reagir]');
    if (b && !b.disabled && window.fetch && window.FormData) {
      e.preventDefault();
      var zone = b.closest('[data-post]');
      var jeton = document.querySelector('input[name="csrf"]');
      if (!jeton) return;
      var fd = new FormData();
      fd.append(jeton.name, jeton.value); fd.append('action', 'reagir'); fd.append('id', zone.getAttribute('data-post')); fd.append('type', b.getAttribute('data-reagir'));
      b.classList.add('actif-attente');
      fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-fil', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.ok) return;
          var art = b.closest('.fil-post') || document;
          var emos = {};
          art.querySelectorAll('.fil-picker [data-reagir]').forEach(function (x) {
            var t = x.getAttribute('data-reagir'), n = d.compteurs[t] || 0;
            x.querySelector('span').textContent = n || '';
            x.classList.toggle('actif', d.moi === t);
            emos[t] = x.getAttribute('data-emo');
          });
          var tot = 0, liste = [];
          Object.keys(d.compteurs).forEach(function (t) { tot += d.compteurs[t]; liste.push([t, d.compteurs[t]]); });
          liste.sort(function (a, b) { return b[1] - a[1]; });
          var re = art.querySelector('.fil-resume');
          if (re) { re.querySelector('.fil-emos').innerHTML = liste.filter(function (x) { return x[1] > 0; }).slice(0, 3).map(function (x) { return '<i>' + emos[x[0]] + '</i>'; }).join(''); re.querySelector('.fil-total').textContent = tot || ''; }
          var aime = art.querySelector('.fil-aime');
          if (aime) { aime.classList.toggle('actif', !!d.moi); aime.setAttribute('data-reagir', d.moi || 'like'); aime.querySelector('i').textContent = d.moi ? emos[d.moi] : '👍'; }
          var pk = art.querySelector('.fil-picker'); if (pk) pk.hidden = true;
        }).catch(function () {}).then(function () { b.classList.remove('actif-attente'); });
      return;
    }
    var qui = e.target.closest && e.target.closest('[data-qui]');
    if (qui) { ouvrirReacteurs(qui.getAttribute('data-qui')); return; }
    var pb = e.target.closest && e.target.closest('[data-picker]');
    if (pb) { var pk2 = pb.closest('.fil-post').querySelector('.fil-picker'); pk2.hidden = !pk2.hidden; return; }
    var r = e.target.closest && e.target.closest('[data-repondre]');
    if (r) {
      var f = document.getElementById('form-com'); if (!f) return;
      document.getElementById('parent-id').value = r.getAttribute('data-repondre');
      document.getElementById('repond-a').hidden = false;
      f.querySelector('textarea').focus(); f.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (e.target.id === 'annuler-rep') { document.getElementById('parent-id').value = '0'; document.getElementById('repond-a').hidden = true; }
  });


  /* Fenêtre « Réactions » : qui a réagi, par type (façon Facebook) */
  function ouvrirReacteurs(id) {
    var fond = document.createElement('div');
    fond.className = 'feuille-fond';
    fond.innerHTML = th('<div class="feuille" role="dialog" aria-modal="true"><div class="feuille-tete"><b>Réactions</b><button type="button" class="feuille-x" aria-label="Fermer">✕</button></div><div class="feuille-onglets"></div><div class="feuille-liste"><p class="vide">Chargement…</p></div></div>');
    function fermer() { fond.remove(); document.removeEventListener('keydown', touche); }
    function touche(e) { if (e.key === 'Escape') fermer(); }
    fond.addEventListener('click', function (e) { if (e.target === fond || e.target.classList.contains('feuille-x')) fermer(); });
    document.addEventListener('keydown', touche);
    document.body.appendChild(fond);
    fetch(RACINE + 'reacteurs.php?id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) {
        var liste = fond.querySelector('.feuille-liste'), onglets = fond.querySelector('.feuille-onglets');
        if (!d.items.length) { liste.innerHTML = th('<p class="vide">Personne n\'a encore réagi.</p>'); return; }
        var comptes = {}; d.items.forEach(function (x) { comptes[x.type] = (comptes[x.type] || 0) + 1; });
        function afficherListe(type) {
          liste.innerHTML = '';
          d.items.filter(function (x) { return !type || x.type === type; }).forEach(function (x) {
            var a = document.createElement('a'); a.className = 'feuille-ligne'; a.href = x.lien;
            a.innerHTML = '<span class="feuille-av">' + x.avatar + '<i></i></span><span class="feuille-nom"></span>';
            a.querySelector('i').textContent = x.emo;
            a.querySelector('.feuille-nom').textContent = x.nom + (x.role ? ' · ' + x.role : '');
            liste.appendChild(a);
          });
          onglets.querySelectorAll('button').forEach(function (b) { b.classList.toggle('actif', (b.getAttribute('data-t') || '') === (type || '')); });
        }
        var h = '<button type="button" data-t="" class="actif">Tous ' + d.items.length + '</button>';
        Object.keys(comptes).forEach(function (t) { h += '<button type="button" data-t="' + t + '">' + d.types[t] + ' ' + comptes[t] + '</button>'; });
        onglets.innerHTML = h;
        onglets.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) afficherListe(b.getAttribute('data-t')); });
        afficherListe('');
      }).catch(function () { fond.querySelector('.feuille-liste').innerHTML = '<p class="vide">Impossible de charger la liste.</p>'; });
  }

  /* Réactions au survol (ordinateur) : le panneau d'émojis apparaît au-dessus de « J'aime » */
  if (window.matchMedia && window.matchMedia('(hover: hover)').matches) {
    var minHover = null;
    document.addEventListener('mouseover', function (e) {
      var bas = e.target.closest && e.target.closest('.fil-bas'); if (!bas) return;
      clearTimeout(minHover);
      if (e.target.closest('.fil-aime') || e.target.closest('.fil-picker')) {
        minHover = setTimeout(function () { var pk = bas.querySelector('.fil-picker'); if (pk) pk.hidden = false; }, 350);
      }
    });
    document.addEventListener('mouseout', function (e) {
      var bas = e.target.closest && e.target.closest('.fil-bas'); if (!bas) return;
      clearTimeout(minHover);
      minHover = setTimeout(function () { if (!bas.matches(':hover')) { var pk = bas.querySelector('.fil-picker'); if (pk) pk.hidden = true; } }, 450);
    });
  }

  /* ---------- 9. Liste des messages : se met à jour toute seule (invitations, non-lus, présence) ---------- */
  var minuteurListe = null;
  function initialiserListe() {
    clearTimeout(minuteurListe);
    var zone = document.querySelector('[data-auto-liste]');
    if (!zone) return;
    function tour() {
      if (!document.body.contains(zone)) return;
      var actif = document.activeElement, occupe = actif && (actif.tagName === 'INPUT' || actif.tagName === 'TEXTAREA') || zone.querySelector('details[open]');
      if (document.hidden || occupe || navigationEnCours === -1) { minuteurListe = setTimeout(tour, 8000); return; }
      fetch(location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'iuwau-nav', 'Accept': 'text/html' } })
        .then(function (r) { if (!r.ok || r.redirected) throw new Error('x'); return r.text(); })
        .then(function (t) {
          var doc = new DOMParser().parseFromString(t, 'text/html');
          var neuve = doc.querySelector('[data-auto-liste]');
          if (neuve && document.body.contains(zone) && !(document.activeElement && document.activeElement.tagName === 'INPUT') && !zone.querySelector('details[open]')) {
            zone.querySelectorAll('.msgr-bande, .msgr-section, .msgr-liste').forEach(function (n) { n.remove(); });
            var fin = zone.querySelector('.msgr-groupe');
            Array.prototype.forEach.call(neuve.children, function (n) { if (n.matches('.msgr-bande, .msgr-section, .msgr-liste')) zone.insertBefore(n, fin); });
          }
        }).catch(function () {}).then(function () { minuteurListe = setTimeout(tour, 10000); });
    }
    minuteurListe = setTimeout(tour, 10000);
  }

  function initialiser() {
    initialiserChat();
    initialiserListe();
    // Messages de confirmation qui disparaissent seuls (les erreurs restent)
    document.querySelectorAll('.alert-ok').forEach(function (m) {
      if (m.dataset.auto) return; m.dataset.auto = '1';
      setTimeout(function () { m.classList.add('alert-masque'); }, 6000);
    });
    // Recherche en direct : <input data-filtre="#id-du-tableau">  (filtre les lignes affichées)
    document.querySelectorAll('input[data-filtre]').forEach(function (champ) {
      if (champ.dataset.lie) return; champ.dataset.lie = '1';
      champ.addEventListener('input', function () {
        var cible = document.querySelector(champ.getAttribute('data-filtre'));
        if (!cible) return;
        var q = champ.value.trim().toLowerCase();
        cible.querySelectorAll('tbody tr, [data-ligne]').forEach(function (l) {
          l.style.display = !q || l.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
        });
      });
    });
  }

  /* ---------- 8. « Je suis toujours là » : évite la déconnexion pendant qu'on travaille ---------- */
  var derniereAction = Date.now(), dernierPing = Date.now();
  ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) {
    window.addEventListener(ev, function () { derniereAction = Date.now(); }, { passive: true });
  });
  setInterval(function () {
    var maintenant = Date.now();
    // actif depuis le dernier ping, et dernier ping vieux de 4 min
    if (document.getElementById('barre-chargement') && derniereAction > dernierPing && maintenant - dernierPing > 240000 && !document.hidden) {
      dernierPing = maintenant;
      fetch(RACINE + 'ping.php', { credentials: 'same-origin' }).catch(function () {});
    }
  }, 60000);

  barreFin();
  initialiser();
  racine.classList.add('js');
})();

/* Bouton « Imprimer / Enregistrer en PDF » (liste des étudiants) */
document.addEventListener('click', function (ev) {
  var b = ev.target.closest && ev.target.closest('[data-imprimer]');
  if (b) { ev.preventDefault(); window.print(); }
});

/* Clavier ouvert : on cache la barre du bas (elle remontait au-dessus du clavier) */
(function () {
  var champ = /^(INPUT|TEXTAREA|SELECT)$/;
  function ouvert(el) {
    if (!el || !champ.test(el.tagName)) return false;
    return !/^(checkbox|radio|button|submit|file|range|color)$/i.test(el.type || '');
  }
  var t;
  function maj(on) { clearTimeout(t); t = setTimeout(function () { document.body.classList.toggle('clavier', on); }, on ? 0 : 120); }
  document.addEventListener('focusin', function (e) { if (ouvert(e.target)) maj(true); });
  document.addEventListener('focusout', function () { maj(false); });
  if (window.visualViewport) {
    var h0 = window.innerHeight;
    window.visualViewport.addEventListener('resize', function () {
      if (window.visualViewport.height > h0 * 0.85) { h0 = Math.max(h0, window.visualViewport.height); if (!ouvert(document.activeElement)) maj(false); }
    });
  }
})();

/* Notifications sur le téléphone (Web Push) */
(function () {
  var RAC = (document.currentScript && document.currentScript.src ? document.currentScript.src : location.href).replace(/assets\/app\.js.*$/, '');
  var connecte = !!document.querySelector('.bell');
  var ok = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  function u8(b64) { var p = '='.repeat((4 - b64.length % 4) % 4), s = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
  function b64(buf) { var s = ''; new Uint8Array(buf).forEach(function (c) { s += String.fromCharCode(c); }); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function info() { return fetch(RAC + 'push.php', { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('indispo'); return r.json(); }); }
  function post(champs, jeton) { var fd = new FormData(); fd.append('csrf', jeton); for (var k in champs) fd.append(k, champs[k]); return fetch(RAC + 'push.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function reg() { return navigator.serviceWorker.register(RAC + 'sw.js').then(function () { return navigator.serviceWorker.ready; }); }

  function enregistrer(sub, jeton) { var j = sub.toJSON(); return post({ action: 'abonner', endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth }, jeton); }

  function activer() {
    if (!ok) return Promise.reject(new Error('non-supporte'));
    return Notification.requestPermission().then(function (p) {
      if (p !== 'granted') throw new Error('refuse');
      return Promise.all([reg(), info()]);
    }).then(function (r) {
      var rg = r[0], inf = r[1];
      return rg.pushManager.getSubscription().then(function (s) {
        if (s) return s.unsubscribe().then(function () { return null; });
        return null;
      }).then(function () { return rg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(inf.cle) }); })
        .then(function (sub) { return enregistrer(sub, inf.csrf); });
    });
  }
  function desactiver() {
    return navigator.serviceWorker.getRegistration(RAC + 'sw.js').then(function (rg) { return rg ? rg.pushManager.getSubscription() : null; }).then(function (s) {
      return info().then(function (inf) { var ep = s ? s.endpoint : ''; return (s ? s.unsubscribe() : Promise.resolve()).then(function () { return post({ action: 'desabonner', endpoint: ep }, inf.csrf); }); });
    });
  }
  function etat() {
    if (!ok) return Promise.resolve('non-supporte');
    if (Notification.permission === 'denied') return Promise.resolve('bloque');
    if (Notification.permission !== 'granted') return Promise.resolve('inactif');
    return navigator.serviceWorker.getRegistration(RAC + 'sw.js').then(function (rg) { return rg ? rg.pushManager.getSubscription() : null; }).then(function (s) { return s ? 'actif' : 'inactif'; });
  }
  var MSG = {
    'non-supporte': th('Ce navigateur ne gère pas les notifications. Sur iPhone : ouvre le site dans Safari, « Partager » puis « Sur l’écran d’accueil », et ouvre l’app depuis l’icône. Sous Brave : réglages du navigateur → « Utiliser les services Google pour les messages push ».'),
    'bloque': th('Les notifications sont bloquées pour ce site. Autorise-les dans les réglages du navigateur (cadenas à côté de l’adresse), puis reviens ici.'),
    'inactif': th('Les notifications sont désactivées sur cet appareil.'),
    'actif': th('✅ Les notifications sont activées sur cet appareil.')
  };

  // Carte du profil
  var zone = document.querySelector('[data-push-zone]');
  if (zone && connecte) {
    var txt = zone.querySelector('[data-push-etat]'), bA = zone.querySelector('[data-push-activer]'), bD = zone.querySelector('[data-push-desactiver]'), bT = zone.querySelector('[data-push-test]');
    var maj = function () { etat().then(function (e) { txt.textContent = MSG[e]; bA.hidden = e === 'actif' || e === 'non-supporte' || e === 'bloque'; bD.hidden = bT.hidden = e !== 'actif'; }); };
    bA.addEventListener('click', function () { bA.disabled = true; activer().then(function (r) { if (r && r.ok === false) throw new Error(r.erreur || 'echec'); }).catch(function (e) { txt.textContent = e.message === 'refuse' ? th('Tu as refusé : autorise les notifications pour ce site si tu changes d’avis.') : 'Impossible d’activer (' + e.message + ').'; }).then(function () { bA.disabled = false; maj(); }); });
    bD.addEventListener('click', function () { desactiver().then(maj); });
    bT.addEventListener('click', function () { bT.disabled = true; info().then(function (inf) { return post({ action: 'tester' }, inf.csrf); }).then(function (r) { txt.textContent = r.ok ? th('Notification envoyée : regarde ton téléphone (quelques secondes).') : (r.erreur || th('Échec de l’envoi.')); }).catch(function () { txt.textContent = th('Échec de l’envoi.'); }).then(function () { bT.disabled = false; }); });
    maj();
  }

  // Invitation (une fois) et resynchronisation silencieuse
  if (connecte && ok && !zone) {
    var refus = false; try { refus = localStorage.getItem('iuwau_push_non') === '1'; } catch (x) {}
    if (Notification.permission === 'granted') {
      try { if (!sessionStorage.getItem('iuwau_push_sync')) { sessionStorage.setItem('iuwau_push_sync', '1'); reg().then(function (rg) { return rg.pushManager.getSubscription(); }).then(function (s) { if (s) return info().then(function (inf) { return enregistrer(s, inf.csrf); }); }).catch(function () {}); } } catch (x) {}
    } else if (Notification.permission === 'default' && !refus && /\/(etudiant|enseignant|admin|secretaire)\/accueil\.php/.test(location.pathname)) {
      var main = document.querySelector('main') || document.querySelector('.content') || document.body;
      var b = document.createElement('div'); b.className = 'card push-invite';
      b.innerHTML = th('<p><b>🔔 Reçois tes messages et annonces sur ton téléphone</b><br><span class="muted">Même quand le site est fermé. Tu peux couper quand tu veux dans « Mon profil ».</span></p><div class="btn-row"><button type="button" class="btn" data-oui>Activer</button><button type="button" class="btn btn-gris" data-non>Plus tard</button></div>');
      main.insertBefore(b, main.firstChild);
      b.querySelector('[data-oui]').addEventListener('click', function () { activer().catch(function () {}).then(function () { b.remove(); }); });
      b.querySelector('[data-non]').addEventListener('click', function () { try { localStorage.setItem('iuwau_push_non', '1'); } catch (x) {} b.remove(); });
    }
  }
})();

/* Aperçu du fond choisi pour une publication */
document.addEventListener('change', function (ev) {
  var r = ev.target;
  if (!r.matches || !r.matches('.fond-choix input')) return;
  var f = r.closest('form'), t = f && f.querySelector('textarea');
  if (!t) return;
  t.className = t.className.replace(/\s*(apercu-fond|bgf-\d)/g, '');
  if (r.value !== '0') t.className += ' apercu-fond bgf-' + (parseInt(r.value, 10) - 1);
});

/* Photo agrandie : un clic sur une photo (profil, publication) l'ouvre en grand */
document.addEventListener('click', function (ev) {
  var a = ev.target.closest && ev.target.closest('[data-zoom]');
  if (!a) return;
  ev.preventDefault();
  var src = a.getAttribute('data-zoom');
  var o = document.createElement('div');
  o.className = 'zoom-photo'; o.setAttribute('role', 'dialog'); o.setAttribute('aria-label', th('Photo agrandie'));
  var im = document.createElement('img'); im.src = src; im.alt = '';
  var x = document.createElement('button'); x.type = 'button'; x.className = 'zoom-fermer'; x.setAttribute('aria-label', th('Fermer')); x.textContent = '✕';
  o.appendChild(im); o.appendChild(x); document.body.appendChild(o);
  function fermer() { o.remove(); document.removeEventListener('keydown', clavier); }
  function clavier(e) { if (e.key === 'Escape') fermer(); }
  o.addEventListener('click', fermer); document.addEventListener('keydown', clavier);
});

/* Hors connexion + économie de données */
(function () {
  var RAC = (document.currentScript && document.currentScript.src ? document.currentScript.src : location.href).replace(/assets\/app\.js.*$/, '');
  var m = /\besp-(etudiant|enseignant|admin|secretaire)\b/.exec(document.body.className);
  var connecte = !!m && !!document.querySelector('.bell');

  // 1) Service worker + pages gardées à l'avance (étudiants et enseignants, 1 fois toutes les 6 h)
  if (connecte && 'serviceWorker' in navigator && (m[1] === 'etudiant' || m[1] === 'enseignant')) {
    navigator.serviceWorker.register(RAC + 'sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (rg) {
      var dernier = 0; try { dernier = parseInt(localStorage.getItem('iuwau_garde') || '0', 10); } catch (x) {}
      if (!navigator.onLine || Date.now() - dernier < 6 * 3600 * 1000 || !rg.active) return;
      var liste = m[1] === 'etudiant'
        ? ['etudiant/accueil.php', 'etudiant/emploi.php', 'etudiant/notes.php', 'etudiant/presences.php', 'communiques.php', 'notifications.php']
        : ['enseignant/accueil.php', 'enseignant/emploi.php', 'communiques.php', 'notifications.php'];
      rg.active.postMessage({ type: 'garder', urls: liste.map(function (p) { return RAC + p; }) });
      try { localStorage.setItem('iuwau_garde', String(Date.now())); } catch (x) {}
    }).catch(function () {});
  }
  // Déconnexion : on vide aussi les pages gardées
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f && f.action && /logout\.php/.test(f.action) && navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage({ type: 'vider' });
    try { if (f && f.action && /logout\.php/.test(f.action)) localStorage.removeItem('iuwau_garde'); } catch (x) {}
  });

  // 2) Mode économie de données : les photos des publications se chargent à la demande
  var eco = false; try { eco = localStorage.getItem('iuwau_eco') === '1'; } catch (x) {}
  var pix = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  function economiser(racine) {
    if (!eco) return;
    (racine || document).querySelectorAll('img.fil-img:not([data-eco]), .membre-grille img:not([data-eco])').forEach(function (im) {
      im.setAttribute('data-eco', '1'); var src = im.getAttribute('src'); im.setAttribute('data-src', src); im.setAttribute('src', pix);
      var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-light eco-btn'; b.textContent = th('📷 Afficher la photo');
      b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); im.src = im.getAttribute('data-src'); b.remove(); });
      im.parentNode.insertBefore(b, im);
    });
  }
  economiser();
  var zone = document.querySelector('[data-eco-zone]');
  if (zone) {
    var c = zone.querySelector('input[type=checkbox]'); c.checked = eco;
    c.addEventListener('change', function () { try { localStorage.setItem('iuwau_eco', c.checked ? '1' : '0'); } catch (x) {} zone.querySelector('[data-eco-etat]').textContent = c.checked ? th('Activé : les photos s\'affichent à la demande.') : th('Désactivé.'); });
    zone.querySelector('[data-eco-etat]').textContent = eco ? th('Activé : les photos s\'affichent à la demande.') : th('Désactivé.');
  }
})();

/* Relances WhatsApp : on note la relance quand on clique sur le bouton */
document.addEventListener('click', function (ev) {
  var a = ev.target.closest && ev.target.closest('[data-relance]');
  if (!a) return;
  var f = document.getElementById('rel-form'); if (!f) return;
  var fd = new FormData(f); fd.append('action', 'marquer'); fd.append('etudiant', a.getAttribute('data-relance'));
  fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).then(function () {
    var s = document.querySelector('[data-rel-etat="' + a.getAttribute('data-relance') + '"]');
    if (s) s.textContent = th('À l\'instant ✔');
  }).catch(function () {});
});


