<?php
/**
 * header.php — Haut de page + menus.
 * Variables attendues avant l'inclusion :
 *   $titre_page  (texte)
 *   $espace      ('site', 'auth', ou rien : déduit du rôle connecté)
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/nav.php';
i18n_demarrer();

$u = user();
if (!isset($espace)) {
    $espace = $u['role'] ?? 'auth';
}
$items = in_array($espace, ['auth'], true) ? [] : nav_items($espace);
$nom_univ = param('nom_universite', APP_NAME);
$sigle = param('sigle', APP_NAME);
// Version = empreinte du CONTENU (pas la date du fichier : sur Vercel toutes les dates sont identiques, le navigateur garderait un vieux CSS).
$css_v = substr((string)@md5_file(__DIR__ . '/../assets/style.css'), 0, 10);
$js_v = substr((string)@md5_file(__DIR__ . '/../assets/app.js'), 0, 10);
$ico_v = substr((string)@md5_file(__DIR__ . '/../assets/vendor/fa/iuwau-icons.css'), 0, 10);
$logo = logo_html();
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
  <meta name="theme-color" content="#1d3f9c">
  <script src="<?= e(url('assets/theme.js')) ?>?v=<?= e(substr((string)@md5_file(__DIR__ . '/../assets/theme.js'), 0, 10)) ?>"></script>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/favicon.svg')) ?>">
  <title><?= e(($titre_page ?? '') !== '' ? $titre_page . ' — ' . $sigle : $nom_univ) ?></title>
  <link rel="preload" href="<?= e(url('assets/fonts/poppins-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(url('assets/vendor/fa/iuwau-icons.css')) ?>?v=<?= e($ico_v) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>?v=<?= e($css_v) ?>">
  <?php if (langue() === 'en'): ?><script src="<?= e(url('assets/i18n_en.js')) ?>?v=<?= e($js_v) ?>" defer></script><?php endif; ?>
  <script src="<?= e(url('assets/app.js')) ?>?v=<?= e($js_v) ?>" defer></script>
  <?php if ($espace === 'site' || $espace === 'auth') echo style_couleur(); ?>
  <?php if (!empty($GLOBALS['refresh_secondes'])): ?><meta http-equiv="refresh" content="<?= (int)$GLOBALS['refresh_secondes'] ?>"><?php endif; ?>
  <meta name="robots" content="<?= $espace === 'site' ? 'index,follow' : 'noindex,nofollow' ?>">
</head>
<?php if ($espace === 'auth'): ?>
<body class="auth">
<a class="icon-btn lang-btn lang-flottant" href="<?= e(langue_lien()) ?>" title="<?= langue() === 'en' ? 'Passer en français' : 'Switch to English' ?>" aria-label="Langue / Language"><?= langue() === 'en' ? 'FR' : 'EN' ?></a>
<main class="auth-main <?= e($main_class ?? '') ?>">
  <?php foreach (flashes() as $f): ?>
    <div class="alert <?= $f['type'] === 'ok' ? 'alert-ok' : 'alert-err' ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
<?php elseif ($espace === 'site'): ?>
<body class="site">
<header class="site-header">
  <div class="wrap site-bar">
    <a class="brand" href="<?= e(url('site/accueil.php')) ?>"><?= $logo ?><span class="brand-txt"><b><?= e($sigle) ?></b><small><?= e($nom_univ) ?></small></span></a>
    <nav class="site-nav" aria-label="Menu du site">
      <?php foreach ($items as $it): if (!$it['desktop'] || $it['cta']) continue; ?>
        <a href="<?= e(url($it['href'])) ?>" class="<?= nav_actif($it) ? 'active' : '' ?>"><?= e($it['label']) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="site-actions">
      <a class="icon-btn lang-btn" href="<?= e(langue_lien()) ?>" title="<?= langue() === 'en' ? 'Passer en français' : 'Switch to English' ?>" aria-label="Langue / Language"><?= langue() === 'en' ? 'FR' : 'EN' ?></a>
      <a class="btn btn-wa btn-sm hide-sm" href="<?= e(param('whatsapp_url', '#')) ?>" target="_blank" rel="noopener"><?= icon('chat') ?> Communauté</a>
      <?php if (!$u): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('index.php')) ?>">Se connecter</a><?php endif; ?>
      <?php foreach ($items as $it): if ($it['cta']): ?>
        <a class="btn btn-sm hide-sm" href="<?= e(url($it['href'])) ?>"><?= icon($it['icon']) ?> <?= e($it['label']) ?></a>
      <?php endif; endforeach; ?>
    </div>
  </div>
</header>
<main class="site-main">
  <?php if ($f = flashes()): ?><div class="wrap" style="padding-top:16px"><?php foreach ($f as $m): ?>
    <div class="alert <?= $m['type'] === 'ok' ? 'alert-ok' : 'alert-err' ?>"><?= e($m['msg']) ?></div>
  <?php endforeach; ?></div><?php endif; ?>
<?php else: /* portail : étudiant, enseignant, admin */ ?>
<body class="portal esp-<?= e($espace) ?>">
<div class="shell">
  <aside class="sidebar">
    <a class="brand brand-side" href="<?= e(url(accueil_du_role($espace))) ?>"><?= $logo ?><span class="brand-txt"><b><?= e(APP_NAME) ?></b><small><?= e($sigle) ?> · <?= e(ROLES[$espace] ?? '') ?></small></span></a>
    <nav class="side-nav" aria-label="Menu principal">
      <?php $groupe_prec = null; foreach ($items as $it): if (!$it['desktop']) continue;
        if ($it['groupe'] !== '' && $it['groupe'] !== $groupe_prec): $groupe_prec = $it['groupe']; ?>
        <p class="side-title"><?= e($it['groupe']) ?></p>
      <?php endif; ?>
        <a href="<?= e(url($it['href'])) ?>" class="<?= nav_actif($it) ? 'active' : '' ?>"<?= nav_actif($it) ? ' aria-current="page"' : '' ?>><?= icon($it['icon']) ?><span class="side-label"><?= e($it['label']) ?></span>
          <?php if ($it['badge'] > 0): ?><em class="side-badge"><?= (int)$it['badge'] ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <a class="side-avatar" href="<?= e(url('profil.php')) ?>" title="Mon profil"><?= avatar($u) ?></a>
      <span class="side-user-txt"><b><?= e($u['prenom'] . ' ' . $u['nom']) ?></b><small><?= e(ROLES[$u['role']] ?? '') ?></small></span>
      <button type="button" class="theme-bascule side-theme" data-theme-bascule title="Mode clair / sombre" aria-label="Mode clair / sombre">🌙</button>
      <a class="side-logout" href="<?= e(url('logout.php')) ?>" data-confirm="Souhaitez-vous vraiment vous déconnecter ?" data-titre="Déconnexion ?" data-oui="Se déconnecter" title="Se déconnecter"><?= icon('log-out') ?></a>
    </div>
  </aside>
  <div class="main-col">
    <header class="topbar">
      <a class="brand" href="<?= e(url(accueil_du_role($espace))) ?>"><?= $logo ?><span class="brand-txt"><b><?= e(APP_NAME) ?></b><small><?= e(ROLES[$espace] ?? '') ?></small></span></a>
      <div class="topbar-actions">
        <a class="icon-btn lang-btn" href="<?= e(langue_lien()) ?>" title="<?= langue() === 'en' ? 'Passer en français' : 'Switch to English' ?>" aria-label="Langue / Language" hreflang="<?= langue() === 'en' ? 'fr' : 'en' ?>"><?= langue() === 'en' ? 'FR' : 'EN' ?></a>
        <button type="button" class="icon-btn theme-bascule" data-theme-bascule title="Mode clair / sombre">🌙</button>
        <a class="icon-btn bell" href="<?= e(url('notifications.php')) ?>" title="Notifications" aria-label="Notifications"><?= icon('bell') ?><?php if ($nb_notif = nb_notifications((int)$u['id'])): ?><em class="bell-n"><?= $nb_notif ?></em><?php endif; ?></a>
        <?php if (in_array($espace, ['etudiant', 'enseignant', 'secretaire'], true)): ?><a class="icon-btn" href="<?= e(url('parametres.php')) ?>" title="Paramètres" aria-label="Paramètres"><?= icon('sliders') ?></a><?php endif; ?>
        <a class="avatar-link" href="<?= e(url('profil.php')) ?>" title="Mon profil"><?= avatar($u) ?></a>
        <a class="icon-btn" href="<?= e(url('logout.php')) ?>" data-confirm="Souhaitez-vous vraiment vous déconnecter ?" data-titre="Déconnexion ?" data-oui="Se déconnecter" title="Se déconnecter" aria-label="Se déconnecter"><?= icon('log-out') ?></a>
      </div>
    </header>
    <main class="main">
      <div class="page-head"><h1><?= e($titre_page ?? '') ?></h1></div>
      <?php foreach (flashes() as $f): ?>
        <div class="alert <?= $f['type'] === 'ok' ? 'alert-ok' : 'alert-err' ?>"><?= e($f['msg']) ?></div>
      <?php endforeach; ?>
<?php endif; ?>
