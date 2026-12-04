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
    if (u.pathname === location.pathname && u.search === location.search && u.hash) return false;  // simple ancre
    // Jamais en navigation rapide : déconnexion, fichiers, PDF, exports, impressions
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
      // Redirigé vers la connexion / l'accueil public (session finie) : on laisse le navigateur faire
      if (/\/(login|index)\.php$/.test(u.pathname) && !/\/(login|index)\.php$/.test(new URL(url).pathname)) { location.href = res.url; return; }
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
    fond.innerHTML = '<div class="dlg" role="alertdialog" aria-modal="true"><h3></h3><p></p><div class="dlg-btns"><button type="button" class="dlg-non">Non</button><button type="button" class="dlg-oui"></button></div></div>';
    fond.querySelector('h3').textContent = titre || 'Confirmer ?';
    fond.querySelector('p').textContent = texte;
    fond.querySelector('.dlg-oui').textContent = oui || 'Oui';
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
    msg.textContent = 'Préparation de la photo…';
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
        if (blob.size >= fichier.size && !heic) { msg.textContent = '✓ Photo prête (' + octets(fichier.size) + ').'; return; }
        var nom = (fichier.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
        var neuf = new File([blob], nom, { type: 'image/jpeg', lastModified: Date.now() });
        var dt = new DataTransfer(); dt.items.add(neuf);
        input.files = dt.files;
        msg.textContent = '✓ Photo réduite : ' + octets(fichier.size) + ' → ' + octets(blob.size) + '.';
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
  function initialiserChat() {
    clearTimeout(minuteurChat);
    var zone = document.querySelector('[data-chat]');
    if (!zone) return;
    var fil = document.getElementById('fil');
    var form = zone.querySelector('[data-chat-form]');
    var info = zone.querySelector('.chat-info');
    var base = zone.getAttribute('data-url');
    var enCours = false;

    function bas(force) {
      var proche = fil.scrollHeight - fil.scrollTop - fil.clientHeight < 140;
      if (force || proche) fil.scrollTop = fil.scrollHeight;
    }
    var MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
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
        var e = d.etats[id]; c.className = 'coches c' + e; c.textContent = e ? '✓✓' : '✓'; c.title = ['Envoyé', 'Reçu', 'Lu'][e];
      });
      var p = zone.querySelector('.chat-presence');
      if (p && d.presence) { p.textContent = d.presence; p.classList.toggle('on', d.presence === 'en ligne'); var av = zone.querySelector('.av-pres'); if (av) av.classList.toggle('on', d.presence === 'en ligne'); }
    }
    function actualiser() {
      clearTimeout(minuteurChat);
      if (!document.body.contains(fil)) return;
      if (enCours || document.hidden) { minuteurChat = setTimeout(actualiser, 5000); return; }
      enCours = true;
      fetch(base + '&json=1&apres=' + encodeURIComponent(fil.getAttribute('data-dernier') || 0), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) { if (ajouter(d.html, d.dernier)) bas(false); majLive(d); })
        .catch(function () {})
        .then(function () { enCours = false; minuteurChat = setTimeout(actualiser, 3500); });
    }

    separateurs();
    bas(true);
    minuteurChat = setTimeout(actualiser, 3500);

    // Signalement d'un message
    fil.addEventListener('click', function (e) {
      var b = e.target.closest('[data-signaler]');
      if (!b) return;
      document.getElementById('signaler-mid').value = b.getAttribute('data-signaler');
      demander('Signaler ce message ?', 'Il sera transmis à l\'administration.', 'Signaler', function () { document.getElementById('form-signaler').submit(); });
    });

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
      if (e.target.name === 'image' && info) { info.hidden = !e.target.files.length; info.textContent = e.target.files.length ? '📷 Photo prête — appuie sur envoyer.' : ''; }
    });
    form.addEventListener('submit', function (e) {
      if (!window.fetch || !window.FormData) return;            // sans JavaScript moderne : envoi classique
      e.preventDefault();
      if (form.dataset.envoi === '1') return;
      var texte = zoneTexte.value.trim(), photo = form.querySelector('input[type=file]');
      if (!texte && !(photo.files && photo.files.length)) { zoneTexte.value = '👍'; texte = '👍'; }
      form.dataset.envoi = '1'; form.classList.add('formulaire-envoi');
      function envoyer(nouvelEssai) {
        var fd = new FormData(form); fd.append('apres', fil.getAttribute('data-dernier') || 0);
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
      envoyer(true)
        .then(function (d) {
          if (!d.ok) { alert(d.erreur || 'Envoi impossible.'); return; }
          zoneTexte.value = ''; grandir(); etat(); var pe = form.querySelector('.chat-emojis'); if (pe) pe.remove(); photo.value = ''; if (info) { info.hidden = true; }
          ajouter(d.html, d.dernier); majLive(d); bas(true);
        })
        .catch(function () { alert('Message non envoyé. Vérifie ta connexion puis réessaie.'); })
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
    fond.innerHTML = '<div class="feuille" role="dialog" aria-modal="true"><div class="feuille-tete"><b>Réactions</b><button type="button" class="feuille-x" aria-label="Fermer">✕</button></div><div class="feuille-onglets"></div><div class="feuille-liste"><p class="vide">Chargement…</p></div></div>';
    function fermer() { fond.remove(); document.removeEventListener('keydown', touche); }
    function touche(e) { if (e.key === 'Escape') fermer(); }
    fond.addEventListener('click', function (e) { if (e.target === fond || e.target.classList.contains('feuille-x')) fermer(); });
    document.addEventListener('keydown', touche);
    document.body.appendChild(fond);
    fetch(RACINE + 'reacteurs.php?id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) {
        var liste = fond.querySelector('.feuille-liste'), onglets = fond.querySelector('.feuille-onglets');
        if (!d.items.length) { liste.innerHTML = '<p class="vide">Personne n\'a encore réagi.</p>'; return; }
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
