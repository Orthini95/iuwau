/* IUWAU — service worker (v5.8) : notifications du téléphone + consultation hors connexion.
   Règle d'or : on ne touche QU'À une liste précise de pages de LECTURE et aux fichiers du site (css/js/polices).
   Tout le reste (messages, formulaires, paiements, connexion…) passe tel quel par le réseau. */
var PAGES = 'iuwau-pages-v1', STATIQUE = 'iuwau-static-v1';
var BASE = new URL(self.registration.scope).pathname;               // ex. "/" ou "/iuwau/"
var LISTE = /^(etudiant\/(accueil|emploi|notes|presences)|enseignant\/(accueil|emploi)|communiques|notifications)\.php$/;
var VIDER = /^(logout|login)\.php$/;

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (ks) {
    return Promise.all(ks.filter(function (k) { return k !== PAGES && k !== STATIQUE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function relatif(url) { var p = new URL(url).pathname; return p.indexOf(BASE) === 0 ? p.slice(BASE.length) : p.replace(/^\//, ''); }

function archiver(req, rep) {
  var ct = rep.headers.get('Content-Type') || '';
  if (!rep.ok || rep.redirected || rep.type !== 'basic' || ct.indexOf('text/html') !== 0) return Promise.resolve();
  var copie = rep.clone();
  return copie.text().then(function (txt) {
    var h = new Headers(); h.set('Content-Type', ct); h.set('x-cache-le', String(Date.now()));
    return caches.open(PAGES).then(function (c) { return c.put(req.url.split('#')[0], new Response(txt, { headers: h })); });
  });
}

function avecBandeau(rep) {
  var quand = parseInt(rep.headers.get('x-cache-le') || '0', 10);
  return rep.text().then(function (txt) {
    var d = quand ? new Date(quand).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '';
    var b = '<div class="hl-bandeau" role="status">📴 Hors connexion — version du ' + d + '. Reconnecte-toi pour mettre à jour.</div>';
    txt = txt.replace(/<body[^>]*>/i, function (m) { return m + b; });
    return new Response(txt, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  });
}

function pageHorsLigne() {
  var h = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hors connexion</title>'
    + '<body style="font-family:system-ui;padding:28px;text-align:center"><h2>📴 Tu es hors connexion</h2>'
    + '<p>Cette page n\'a pas encore été gardée sur ton téléphone.<br>Reconnecte-toi, ouvre ton accueil une fois, puis tes pages principales seront disponibles sans internet.</p>'
    + '<p><a href="' + BASE + '">Réessayer</a></p></body>';
  return new Response(h, { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var u = new URL(req.url);
  if (u.origin !== location.origin) return;
  var rel = relatif(req.url);

  // Connexion / déconnexion : on efface les pages gardées (un autre compte ne doit jamais les voir)
  if (req.mode === 'navigate' && VIDER.test(rel)) { e.waitUntil(caches.delete(PAGES)); return; }

  // Pages de lecture : réseau d'abord, copie gardée si le réseau échoue
  if (req.mode === 'navigate' && LISTE.test(rel)) {
    e.respondWith(
      new Promise(function (ok, ko) {
        var fini = false;
        var t = setTimeout(function () { if (!fini) ko(new Error('lent')); }, 9000);
        fetch(req).then(function (rep) { fini = true; clearTimeout(t); ok(rep); }, function (er) { fini = true; clearTimeout(t); ko(er); });
      }).then(function (rep) { e.waitUntil(archiver(req, rep.clone())); return rep; })
        .catch(function () {
          return caches.open(PAGES).then(function (c) { return c.match(req.url.split('#')[0]); }).then(function (m) { return m ? avecBandeau(m) : pageHorsLigne(); });
        })
    );
    return;
  }

  // Fichiers du site (versionnés) : copie locale d'abord
  if (/^assets\//.test(rel) && /\.(css|js|woff2?|svg|png)$/.test(rel)) {
    e.respondWith(caches.open(STATIQUE).then(function (c) {
      return c.match(req).then(function (m) {
        var reseau = fetch(req).then(function (rep) { if (rep.ok) c.put(req, rep.clone()); return rep; }).catch(function () { return m; });
        return m || reseau;
      });
    }));
  }
});

// Le site demande de garder des pages à l'avance (ouverture de l'application, connexion rapide)
self.addEventListener('message', function (e) {
  var d = e.data || {};
  if (d.type === 'garder' && Array.isArray(d.urls)) {
    e.waitUntil(Promise.all(d.urls.slice(0, 8).map(function (p) {
      if (!LISTE.test(relatif(new URL(p, location.href).href))) return null;
      var r = new Request(p, { credentials: 'same-origin' });
      return fetch(r).then(function (rep) { return archiver(r, rep); }).catch(function () {});
    })));
  } else if (d.type === 'vider') {
    e.waitUntil(caches.delete(PAGES));
  }
});

/* ---- Notifications du téléphone ---- */
self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data ? e.data.json() : {}; } catch (x) { d = { titre: 'IUWAU', corps: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.titre || 'IUWAU', {
    body: d.corps || '', icon: d.icone || undefined, badge: d.icone || undefined,
    data: { lien: d.lien || '/' }, tag: d.lien || 'iuwau', renotify: true
  }));
});

self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var lien = (e.notification.data && e.notification.data.lien) || '/';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (l) {
    for (var i = 0; i < l.length; i++) {
      if (l[i].url.split('#')[0] === lien && 'focus' in l[i]) return l[i].focus();
    }
    for (var j = 0; j < l.length; j++) {
      if ('navigate' in l[j] && 'focus' in l[j]) return l[j].navigate(lien).then(function (c) { return c && c.focus(); });
    }
    return self.clients.openWindow(lien);
  }));
});
